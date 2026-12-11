"""
El-3awatleya - Unified ML Inference Engine
Loads both trained models once and serves predictions for:
  1. Fake Job & Scam Detection (LinearSVC)
  2. Candidate Market Segmentation (TF-IDF + SVD + K-Means)
"""

from pathlib import Path
from collections import Counter
import html
import json
import re
import sys
import urllib.parse
import urllib.request
import warnings
import numpy as np
import pandas as pd
import joblib
from scipy.sparse import hstack
from sklearn.metrics.pairwise import cosine_similarity
from sklearn.preprocessing import normalize
from sklearn.exceptions import InconsistentVersionWarning

warnings.filterwarnings("ignore", category=InconsistentVersionWarning)

BASE_DIR = Path(__file__).resolve().parent.parent
FAKE_JOB_DIR = Path(__file__).resolve().parent / "fake_job"
SEGMENTATION_MODEL_PATH = Path(__file__).resolve().parent / "models" / "candidate_segmentation_model.joblib"
MATCHER_MODEL_PATH = Path(__file__).resolve().parent / "models" / "cv_job_matcher_model.joblib"
PROFILES_CSV_PATH = Path(__file__).resolve().parent / "models" / "cluster_profiles.csv"
SKILL_RULES_MODEL_PATH = Path(__file__).resolve().parent / "models" / "skill_cooccurrence_model.joblib"
SALARY_MODEL_PATH = Path(__file__).resolve().parent / "models" / "salary_model.joblib"
HIRING_MATCH_MODEL_PATH = Path(__file__).resolve().parent / "models" / "hiring_match_model.joblib"

if str(FAKE_JOB_DIR) not in sys.path:
    sys.path.insert(0, str(FAKE_JOB_DIR))
if str(Path(__file__).resolve().parent) not in sys.path:
    sys.path.insert(0, str(Path(__file__).resolve().parent))

from predict import load_model_components as load_fake_job_components, predict_job as raw_predict_job
import salary_utils

_SKILL_RULES_BUNDLE = None
_SALARY_BUNDLE = None
_FAKE_JOB_COMPONENTS = None
_SEGMENTATION_BUNDLE = None
_MATCHER_BUNDLE = None
_HIRING_MATCH_BUNDLE = None
_CRAWL_CACHE: dict[str, dict] = {}


def get_hiring_match_bundle():
    global _HIRING_MATCH_BUNDLE
    if _HIRING_MATCH_BUNDLE is None:
        if not HIRING_MATCH_MODEL_PATH.exists():
            raise FileNotFoundError(
                f"Hiring Match model not found at {HIRING_MATCH_MODEL_PATH}. Run ml/train_hiring_match.py first."
            )
        _HIRING_MATCH_BUNDLE = joblib.load(HIRING_MATCH_MODEL_PATH)
    return _HIRING_MATCH_BUNDLE


def get_matcher_bundle():
    global _MATCHER_BUNDLE
    if _MATCHER_BUNDLE is None:
        if not MATCHER_MODEL_PATH.exists():
            raise FileNotFoundError(
                f"CV-Job Matcher model not found at {MATCHER_MODEL_PATH}. Run ml/train_enhancer.py first."
            )
        _MATCHER_BUNDLE = joblib.load(MATCHER_MODEL_PATH)
    return _MATCHER_BUNDLE


def get_fake_job_components():
    global _FAKE_JOB_COMPONENTS
    if _FAKE_JOB_COMPONENTS is None:
        _FAKE_JOB_COMPONENTS = load_fake_job_components()
    return _FAKE_JOB_COMPONENTS


def get_segmentation_bundle():
    global _SEGMENTATION_BUNDLE
    if _SEGMENTATION_BUNDLE is None:
        if not SEGMENTATION_MODEL_PATH.exists():
            raise FileNotFoundError(
                f"Segmentation model not found at {SEGMENTATION_MODEL_PATH}. Run ml/train_segmentation.py first."
            )
        _SEGMENTATION_BUNDLE = joblib.load(SEGMENTATION_MODEL_PATH)
    return _SEGMENTATION_BUNDLE

####################################################
def get_skill_rules_bundle():
    global _SKILL_RULES_BUNDLE
    if _SKILL_RULES_BUNDLE is None:
        if not SKILL_RULES_MODEL_PATH.exists():
            raise FileNotFoundError(
                f"Skill co-occurrence model not found at {SKILL_RULES_MODEL_PATH}. Run the Skill_Cooccurrence_Mining notebook first."
            )
        _SKILL_RULES_BUNDLE = joblib.load(SKILL_RULES_MODEL_PATH)
    return _SKILL_RULES_BUNDLE


def get_salary_bundle():
    global _SALARY_BUNDLE
    if _SALARY_BUNDLE is None:
        if not SALARY_MODEL_PATH.exists():
            raise FileNotFoundError(
                f"Salary estimator model not found at {SALARY_MODEL_PATH}."
            )
        _SALARY_BUNDLE = joblib.load(SALARY_MODEL_PATH)
    return _SALARY_BUNDLE


def extract_cv_text(cv_file_path: str | None) -> str:
    """Extract plain text from an uploaded PDF or DOCX CV file."""
    text, _ = extract_cv_text_with_meta(cv_file_path)
    return text


def extract_cv_text_with_meta(cv_file_path: str | None) -> tuple[str, dict]:
    """Extract plain text and structural ATS metadata (pages, images_count, tables_count)."""
    meta = {"ext": "", "pages": 0, "images_count": 0, "tables_count": 0}
    if not cv_file_path:
        return "", meta
    path = Path(cv_file_path)
    if not path.is_absolute():
        path = BASE_DIR / cv_file_path.lstrip("/\\")
    if not path.exists() or not path.is_file():
        return "", meta

    ext = path.suffix.lower()
    meta["ext"] = ext
    try:
        if ext == ".pdf":
            from pypdf import PdfReader
            reader = PdfReader(str(path))
            meta["pages"] = len(reader.pages)
            parts = []
            img_count = 0
            for page in reader.pages:
                parts.append(page.extract_text() or "")
                try:
                    img_count += len(getattr(page, "images", []) or [])
                except Exception:
                    pass
            meta["images_count"] = img_count
            return "\n".join(parts).strip(), meta
        if ext == ".docx":
            from docx import Document
            doc = Document(str(path))
            parts = [p.text for p in doc.paragraphs if p.text]
            meta["tables_count"] = len(doc.tables)
            for tbl in doc.tables:
                for row in tbl.rows:
                    parts.append(" ".join(cell.text.strip() for cell in row.cells if cell.text.strip()))
            try:
                meta["images_count"] = len(doc.inline_shapes)
            except Exception:
                pass
            meta["pages"] = max(1, len("\n".join(parts)) // 2200 + 1)
            return "\n".join(parts).strip(), meta
    except Exception:
        return "", meta
    return "", meta


def validate_cv_document(cv_file_path: str | None, require_ats: bool = False) -> dict:
    """
    Validate that an uploaded document is an authentic CV/Resume (not a random/fake document or blank scan)
    and evaluate strict real-world ATS-Friendliness (0-100 across 7 structural & content checks).
    """
    if not cv_file_path:
        return {
            "success": True,
            "is_valid_cv": False,
            "ats_friendly": False,
            "reason": "لم يتم العثور على ملف السيرة الذاتية.",
            "checks": [],
        }

    text, meta = extract_cv_text_with_meta(cv_file_path)
    ext = meta.get("ext", "")
    pages = int(meta.get("pages", 0))
    images_count = int(meta.get("images_count", 0))
    tables_count = int(meta.get("tables_count", 0))

    # Legacy binary .doc files cannot be parsed reliably by ATS parsers
    if ext == ".doc":
        if require_ats:
            return {
                "success": True,
                "is_valid_cv": False,
                "ats_friendly": False,
                "reason": "صيغة .doc القديمة غير متوافقة مع أنظمة الـ ATS الحديثة. يرجى حفظ السيرة الذاتية بصيغة PDF أو DOCX.",
                "checks": [
                    {"label": "صيغة الملف متوافقة مع ATS (PDF / DOCX)", "passed": False},
                ],
            }
        return {
            "success": True,
            "is_valid_cv": True,
            "ats_friendly": False,
            "reason": "يُفضّل رفع السيرة الذاتية بصيغة PDF أو DOCX لضمان قراءتها عبر أنظمة الـ ATS.",
            "checks": [
                {"label": "صيغة الملف متوافقة مع ATS (PDF / DOCX)", "passed": False},
            ],
        }

    char_count = len(text.strip())
    words = re.findall(r"[\w\u0600-\u06FF]+", text)
    word_count = len(words)
    lower = text.lower()

    # 1. Scanned image / empty PDF check
    if char_count < 120 or word_count < 30:
        return {
            "success": True,
            "is_valid_cv": False,
            "ats_friendly": False,
            "word_count": word_count,
            "pages": pages,
            "reason": "تم رفض الملف: السيرة الذاتية فارغة أو عبارة عن صورة ممسوحة ضوئياً (Scanned) لا تحتوي على نص قابل للقراءة عبر أنظمة الـ ATS.",
            "checks": [
                {"label": "نص رقمي قابل للقراءة (Selectable Text)", "passed": False},
            ],
        }

    # 2. CV Authenticity & Section Detection (EN + AR)
    has_email = bool(re.search(r"[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}", text))
    has_phone = bool(re.search(r"\+?\d[\d\s\-()]{7,}\d", text))
    has_prof_link = bool(re.search(r"(linkedin\.com|github\.com|behance\.net|portfolio)", lower))
    has_phone_or_link = has_phone or has_prof_link

    has_education = bool(
        re.search(
            r"\b(education|university|college|bachelor|master|b\.?sc|b\.?a|diploma|faculty|gpa|degree|school|graduat\w*)\b|(التعليم|المؤهل|جامعة|كلية|بكالوريوس|ماجستير|تخرج)",
            lower,
        )
    )
    has_experience = bool(
        re.search(
            r"\b(experience|work history|employment|internship|intern|projects?|career|responsibilities|worked|built|developed|managed)\b|(الخبرات|الخبرة|المشاريع|مشروع|تدريب|عملت|تطوير)",
            lower,
        )
    )
    has_skills = bool(
        re.search(
            r"\b(skills|technical skills|soft skills|technologies|tools|languages|frameworks|proficiencies|certifications?)\b|(المهارات|مهارات|التقنيات|الشهادات|اللغات)",
            lower,
        )
    )
    has_resume_header = bool(
        re.search(
            r"\b(curriculum vitae|resume|summary|objective|profile|about me)\b|(السيرة الذاتية|نبذة|ملخص)",
            lower,
        )
    )

    cv_signals = sum([has_email, has_phone_or_link, has_education, has_experience, has_skills, has_resume_header])
    has_structural_section = (has_education or has_experience or has_skills or has_resume_header)
    if cv_signals < 2 or not has_structural_section:
        return {
            "success": True,
            "is_valid_cv": False,
            "ats_friendly": False,
            "word_count": word_count,
            "pages": pages,
            "reason": "تم رفض الملف: المستند المرفوع لا يبدو كسيرة ذاتية (CV) حقيقية — لم يتم رصد الأقسام الأساسية مثل (المهارات، التعليم، الخبرات/المشاريع، وبيانات التواصل).",
            "checks": [
                {"label": "نص رقمي قابل للقراءة", "passed": True},
                {"label": "وجود بريد إلكتروني (Email)", "passed": has_email},
                {"label": "وجود قسم المهارات (Skills)", "passed": has_skills},
                {"label": "وجود الخبرات أو المشاريع (Experience / Projects)", "passed": has_experience},
                {"label": "وجود المؤهل التعليمي (Education)", "passed": has_education},
            ],
        }

    # 3. General Real-World ATS Pass/Fail Checks (handles Word/Docs/LaTeX bullets & layouts cleanly)
    # Normalize Microsoft Word Symbol/Wingdings PUA bullets (\uf020-\uf0ff, e.g. \uf0b7) to standard bullet
    norm_text = re.sub(r"[\uf020-\uf0ff]", "•", text)
    norm_lower = norm_text.lower()

    broken_pua_or_cid = len(re.findall(r"[\ue000-\uefff\uf100-\uf8ff]|cid:\d+", norm_lower))
    non_empty_lines = [ln.strip() for ln in norm_text.splitlines() if ln.strip()]
    short_lines = sum(1 for ln in non_empty_lines if len(ln.split()) <= 2)
    short_lines_ratio = (short_lines / len(non_empty_lines)) if non_empty_lines else 0.0
    clean_text_encoding = (broken_pua_or_cid <= 6) and (short_lines_ratio < 0.78)

    # Allow subtle profile photo / header icons or clean layout tables without over-rejecting real resumes
    clean_layout = (images_count <= 4) and (tables_count <= 2)

    header_pattern = re.compile(
        r"^(?:[•\-\*▪●‣]?\s*)(?:professional\s+summary|career\s+summary|summary|objective|career\s+objective|profile|about\s+me|"
        r"skills|technical\s+skills|core\s+competencies|key\s+skills|technologies|tools|"
        r"experience|work\s+experience|professional\s+experience|employment|internships?|projects?|relevant\s+projects|academic\s+projects|"
        r"education|academic\s+background|qualifications|certifications?|certificates|courses|training|languages|"
        r"extracurricular\s+activities|activities|volunteering|volunteer\s+experience|awards|honors|publications|"
        r"المهارات|الخبرات|المشاريع|التعليم|المؤهل|الشهادات|الدورات|اللغات|الملخص|نبذة)\b",
        re.IGNORECASE,
    )
    standalone_headers = sum(1 for ln in non_empty_lines if len(ln) <= 55 and header_pattern.match(ln))
    has_clear_headers = (standalone_headers >= 2) or (has_skills and (has_experience or has_education))

    # Email + at least Phone OR LinkedIn/GitHub/Portfolio is standard ATS contact completeness
    has_complete_contact = has_email and has_phone_or_link

    year_hits = re.findall(r"\b(?:19|20)\d{2}\b|\b(?:present|current|expected|حتى الآن|حالياً)\b", norm_lower)
    has_dates = len(year_hits) >= 1

    bullet_hits = re.findall(r"(?:^|\n)\s*[•\-\*▪●‣–]|(?:\u2022|•)", norm_text)
    metric_hits = re.findall(r"(?:\d+\s*%|\+\s*\d+|\d+\s*\+|\b\d+\s*(?:hrs?|hours?|users?|projects?|tables?|clients?|products?|mechanics?)\b|gpa\s*:?\s*\d)", norm_lower)
    action_hits = re.findall(
        r"\b(built|developed|designed|implemented|optimized|reduced|increased|led|managed|deployed|architected|automated|engineered|created|contributed|applied|analyzed|maintained|improved|collaborated|assisted)\b",
        norm_lower,
    )
    has_metrics_or_bullets = (
        (len(bullet_hits) >= 2 and (len(action_hits) >= 2 or len(metric_hits) >= 1))
        or (len(action_hits) >= 3 and len(metric_hits) >= 1)
    )

    has_healthy_length = (150 <= word_count <= 1600) and (1 <= pages <= 3)

    checks = [
        {"label": "سلامة النص والترميز من الرموز المشفرة وتداخل الأعمدة", "passed": clean_text_encoding},
        {"label": f"تخطيط بسيط خالي من الجداول والرسومات المعقدة (صور: {images_count}, جداول: {tables_count})", "passed": clean_layout},
        {"label": "وضوح عناوين الأقسام القياسية (Summary, Skills, Experience/Projects, Education)", "passed": has_clear_headers},
        {"label": "اكتمال بيانات التواصل (Email + Phone أو رابط مهني)", "passed": has_complete_contact},
        {"label": "وجود تواريخ زمنية متسلسلة واضحة للخبرات والتعليم", "passed": has_dates},
        {"label": "تنسيق النقاط وأفعال الإنجاز أو توثيق النتائج بالأرقام", "passed": has_metrics_or_bullets},
        {"label": f"الطول والكثافة المناسبة للـ ATS ({word_count} كلمة · {pages} صفحة)", "passed": has_healthy_length},
    ]

    passed_count = sum(1 for c in checks if c["passed"])
    ats_friendly = clean_text_encoding and clean_layout and has_clear_headers and has_email and (passed_count >= 4)

    missing_labels = [c["label"] for c in checks if not c["passed"]]
    is_valid_cv = True
    reason = "السيرة الذاتية صالحة ومستوفية لمعايير أنظمة الـ ATS." if ats_friendly else (
        "السيرة الذاتية غير مستوفية لبعض معايير الـ ATS. العناصر التي تحتاج إصلاح: " + "، ".join(missing_labels[:3])
    )

    if require_ats and not ats_friendly:
        is_valid_cv = False
        reason = "تم رفض السيرة الذاتية: لم تستوفِ الشروط الأساسية لأنظمة الـ ATS. النواقص: " + "، ".join(missing_labels)

    return {
        "success": True,
        "is_valid_cv": is_valid_cv,
        "ats_friendly": ats_friendly,
        "passed_checks": passed_count,
        "total_checks": len(checks),
        "word_count": word_count,
        "pages": pages,
        "images_count": images_count,
        "tables_count": tables_count,
        "has_metrics": len(metric_hits) > 0 or len(bullet_hits) > 0,
        "reason": reason,
        "checks": checks,
    }


def _is_gibberish_or_spam_job(title: str, description: str, requirements: str) -> list[str]:
    """Detect keyboard-mash gibberish or empty/low-effort job descriptions that bypass TF-IDF OOV."""
    reasons = []
    desc_clean = (description or "").strip()
    reqs_clean = (requirements or "").strip()

    desc_words = re.findall(r"[\w\u0600-\u06FF]+", desc_clean)
    if len(desc_clean) < 40 or len(desc_words) < 6:
        reasons.append("الوصف الوظيفي قصير جداً أو غير مكتمل")

    combined = f"{title or ''} {desc_clean} {reqs_clean}"
    latin_tokens = re.findall(r"[A-Za-z]+", combined)
    common_abbr = {"https", "http", "html", "css", "scss", "php", "sql", "mssql", "mysql", "nosql", "npm", "npx", "xml", "json", "jwt", "csrf", "grpc", "http", "smtp", "mlops", "devops", "cicd", "graphql", "linux", "nginx", "react", "flask", "swift", "unity", "godot", "figma"}
    gibberish_tokens = []
    for tok in latin_tokens:
        low = tok.lower()
        if low in common_abbr:
            continue
        if len(low) >= 5 and not re.search(r"[aeiouy]", low):
            gibberish_tokens.append(tok)
        elif re.search(r"(.)\1{3,}", low):
            gibberish_tokens.append(tok)

    if gibberish_tokens:
        reasons.append("يحتوي النص على كلمات عشوائية غير مفهومة: " + ", ".join(gibberish_tokens[:3]))

    return reasons


def predict_fake_job(payload: dict) -> dict:
    """Run Fake Job & Scam Detection (LinearSVC + Content Quality/Gibberish Guard)."""
    components = get_fake_job_components()
    defaults = {
        "title": None,
        "company_profile": None,
        "description": None,
        "requirements": None,
        "benefits": None,
        "location": None,
        "department": None,
        "employment_type": None,
        "required_experience": None,
        "required_education": None,
        "industry": None,
        "function": None,
        "salary_range": None,
        "telecommuting": 0,
        "has_company_logo": 0,
        "has_questions": 0,
    }
    job_data = {k: payload.get(k, v) for k, v in defaults.items()}
    result = raw_predict_job(job_data, components=components)
    score = float(result["decision_score"])
    threshold = float(result["threshold"])
    is_fraud = result["prediction"] == "Fraudulent"

    guard_reasons = _is_gibberish_or_spam_job(
        job_data.get("title") or "",
        job_data.get("description") or "",
        job_data.get("requirements") or "",
    )
    if guard_reasons:
        is_fraud = True
        score = max(score, 0.45)

    if score >= threshold + 0.5:
        risk_level = "high"
    elif is_fraud:
        risk_level = "medium"
    else:
        risk_level = "low"

    return {
        "success": True,
        "prediction": "Fraudulent" if is_fraud else "Genuine",
        "is_fraudulent": is_fraud,
        "decision_score": round(score, 4),
        "threshold": threshold,
        "risk_level": risk_level,
        "flag_reasons": guard_reasons,
    }



###########################
def suggest_related_skills(current_skills: list[str], top_n: int = 8) -> dict:
    """Given skills already entered, suggest commonly co-occurring skills."""
    bundle = get_skill_rules_bundle()
    cleaned_inputs = [str(s).strip() for s in (current_skills or []) if str(s).strip()]
    current_lower = {s.lower() for s in cleaned_inputs}

    suggestions: dict[str, float] = {}
    for rule in bundle["rules"]:
        antecedents = {a.lower().strip() for a in rule["antecedents"]}
        if antecedents and antecedents.issubset(current_lower):
            for c in rule["consequents"]:
                if c.lower().strip() not in current_lower:
                    suggestions[c] = max(suggestions.get(c, 0), float(rule["confidence"]))

    ranked = sorted(suggestions.items(), key=lambda x: x[1], reverse=True)[:top_n]
    return {
        "success": True,
        "input_skills": cleaned_inputs,
        "suggested_skills": [s for s, _ in ranked],
        "scores": {s: round(float(score), 3) for s, score in ranked},
    }


def estimate_salary(payload: dict) -> dict:
    """Estimate annual & monthly USD salary range using LightGBM Salary Estimator."""
    job_title = str(payload.get("job_title") or payload.get("title") or "").strip()
    if len(job_title) < 2:
        return {"success": False, "error": "يرجى إدخال المسمى الوظيفي أولاً لتقدير الراتب."}

    raw_skills = payload.get("skills")
    if isinstance(raw_skills, str):
        skills = [s.strip() for s in re.split(r"[,;\n•|]+", raw_skills) if s.strip()]
    elif isinstance(raw_skills, list):
        skills = [str(s).strip() for s in raw_skills if str(s).strip()]
    else:
        skills = []

    raw_exp = str(payload.get("experience_level") or "").strip().lower() or None
    raw_job_type = str(payload.get("job_type") or "").strip().lower()
    work_model = payload.get("work_model")
    if not work_model and raw_job_type == "remote":
        work_model = "remote"
    employment_type = payload.get("employment_type") or ("Part-time" if raw_job_type == "part-time" else "Full-time")
    years_exp = payload.get("years_experience")
    try:
        years_exp = int(years_exp) if years_exp is not None and str(years_exp).strip() != "" else None
    except (ValueError, TypeError):
        years_exp = None

    bundle = get_salary_bundle()
    res = salary_utils.predict_salary(
        bundle=bundle,
        job_title=job_title,
        skills=skills or None,
        experience_level=raw_exp,
        years_experience=years_exp,
        education=(str(payload.get("education")).strip() if payload.get("education") else None),
        state=(str(payload.get("state")).strip() if payload.get("state") else None),
        country=(str(payload.get("country") or "United States").strip()),
        work_model=work_model,
        employment_type=employment_type,
    )
    annual_usd = float(res["estimated_annual_salary_usd"])
    low_usd = float(res["range_low_usd"])
    high_usd = float(res["range_high_usd"])

    # Calibrate LightGBM US benchmark output to realistic local Egyptian EGP monthly market salaries
    is_internship = (raw_job_type == "internship") or bool(re.search(r"\b(intern|internship|trainee)\b", job_title.lower()))
    local_factor = 1.45 if is_internship else 3.0

    def _round_egp_500(val: float) -> int:
        return int(max(3000, round(val / 500.0) * 500))

    monthly_egp = _round_egp_500((annual_usd / 12.0) * local_factor)
    low_monthly_egp = _round_egp_500((low_usd / 12.0) * local_factor)
    high_monthly_egp = _round_egp_500((high_usd / 12.0) * local_factor)

    return {
        "success": True,
        "job_title": job_title,
        "market": "Egypt (EGP)",
        "currency": "EGP",
        "estimated_monthly_egp": monthly_egp,
        "estimated_annual_egp": monthly_egp * 12,
        "range_low_monthly_egp": low_monthly_egp,
        "range_high_monthly_egp": high_monthly_egp,
        "estimated_annual_salary_usd": annual_usd,
        "estimated_monthly_usd": round(annual_usd / 12.0, -1),
        "range_low_usd": low_usd,
        "range_high_usd": high_usd,
        "estimated_hourly_usd": float(res["estimated_hourly_usd"]),
    }

def predict_candidate_segment(
    skills: str = "",
    education: str = "",
    experience: str = "",
    cv_file_path: str | None = None,
) -> dict:
    """Run Candidate Market Segmentation (TF-IDF + SVD + K-Means)."""
    bundle = get_segmentation_bundle()
    cv_text = extract_cv_text(cv_file_path)

    skills_str = (skills or "").strip()
    edu_str = (education or "").strip()
    exp_str = (experience or "").strip()

    if cv_text:
        snippet = cv_text[:4000]
        skills_str = f"{skills_str} {snippet}".strip()
        if not edu_str:
            edu_str = snippet
        if not exp_str:
            exp_str = snippet

    if not skills_str and not edu_str and not exp_str:
        return {
            "success": False,
            "insufficient_data": True,
            "error": "لا توجد بيانات كافية لتصنيفك بعد. ارفع السيرة الذاتية (CV) أو أضف نبذة ومهارات في ملفك الشخصي.",
            "extracted_cv_chars": 0,
        }

    candidate = pd.DataFrame([{
        "skills": skills_str,
        "education": edu_str,
        "experience": exp_str,
    }])

    candidate_tfidf = [
        bundle["tfidf_vectorizers"][col].transform(candidate[col])
        for col in bundle["features"]
    ]
    candidate_combined = hstack(candidate_tfidf).tocsr()
    candidate_reduced = bundle["svd"].transform(candidate_combined)
    candidate_normalized = normalize(candidate_reduced)

    kmeans = bundle["kmeans"]
    cluster_id = int(kmeans.predict(candidate_normalized)[0])

    # Compute relative similarity confidence from Euclidean distances to cluster centroids
    dists = np.linalg.norm(kmeans.cluster_centers_ - candidate_normalized[0], axis=1)
    weights = np.exp(-3.0 * (dists - dists.min()))
    confidence = round(float(weights[cluster_id] / weights.sum()) * 100, 1)

    return {
        "success": True,
        "cluster_id": cluster_id,
        "cluster_name": bundle["cluster_names"][cluster_id],
        "cluster_name_ar": bundle["cluster_names_ar"][cluster_id],
        "description": bundle["cluster_descriptions"][cluster_id],
        "description_ar": bundle["cluster_descriptions_ar"][cluster_id],
        "confidence": confidence,
        "extracted_cv_chars": len(cv_text),
    }


def get_cluster_profiles() -> dict:
    """Return cluster distribution and metadata from training."""
    bundle = get_segmentation_bundle()
    profiles = []
    if PROFILES_CSV_PATH.exists():
        df = pd.read_csv(PROFILES_CSV_PATH)
        profiles = df.to_dict(orient="records")
    return {
        "success": True,
        "silhouette_score": bundle.get("silhouette_score", 0.0),
        "n_clusters": len(bundle["cluster_names"]),
        "profiles": profiles,
    }


_CANONICAL_TECH_SKILLS = [
    "Python", "PHP", "Laravel", "JavaScript", "TypeScript", "React", "Next.js", "Vue", "Angular",
    "Node.js", "Express", "HTML", "CSS", "Tailwind", "Bootstrap", "SQL", "SQL Server", "MySQL",
    "PostgreSQL", "MongoDB", "Redis", "Docker", "Kubernetes", "AWS", "Azure", "GCP", "Linux",
    "Git", "GitHub", "CI/CD", "REST API", "GraphQL", "Microservices", "Java", "Spring Boot",
    "C#", ".NET", "C++", "C", "Embedded C", "RTOS", "ARM", "IoT",
    "Unity", "Unreal Engine", "Godot", "Shaders", "OpenGL", "DirectX", "Vulkan", "Blender",
    "Game Design", "Physics Engine", "3D Math", "OOP", "Data Structures", "Algorithms",
    "Flutter", "Dart", "React Native", "Kotlin", "Swift", "Android", "iOS", "Firebase",
    "Machine Learning", "Deep Learning", "Scikit-Learn", "Pandas", "NumPy", "TensorFlow", "PyTorch",
    "NLP", "Computer Vision", "Data Analysis", "Power BI", "Tableau", "Excel", "Statistics",
    "Cybersecurity", "Penetration Testing", "Network Security", "SIEM", "OWASP", "Firewalls",
    "Selenium", "Playwright", "Unit Testing", "QA", "API Testing", "Jira", "Agile", "Scrum",
    "Figma", "UI/UX", "Adobe XD", "Photoshop", "Illustrator", "Wireframing", "Prototyping",
    "Project Management", "Business Analysis", "Product Roadmap", "Communication", "Leadership",
    "Accounting", "Financial Analysis", "Auditing", "Taxation", "QuickBooks",
    "Recruitment", "HR Operations", "Payroll", "Performance Management",
    "Digital Marketing", "SEO", "SEM", "Content Writing", "Social Media", "Sales", "CRM", "ERP",
]


_ROLE_SKILL_HINTS = {
    "game": ["Unity", "Unreal Engine", "C#", "C++", "OOP", "3D Math", "Shaders", "Game Design", "Git"],
    "unity": ["Unity", "C#", "OOP", "3D Math", "Shaders", "Physics Engine", "Git", "Game Design"],
    "unreal": ["Unreal Engine", "C++", "OOP", "3D Math", "Shaders", "Rendering", "Git", "Multiplayer"],
    "flutter": ["Flutter", "Dart", "REST API", "Firebase", "OOP", "Git", "UI/UX", "Unit Testing"],
    "mobile": ["Flutter", "React Native", "Kotlin", "Swift", "REST API", "Firebase", "Git", "Unit Testing"],
    "android": ["Kotlin", "Java", "Android", "REST API", "Firebase", "SQL", "Git", "Unit Testing"],
    "ios": ["Swift", "iOS", "REST API", "Git", "UI/UX", "Unit Testing", "OOP", "Algorithms"],
    "frontend": ["HTML", "CSS", "JavaScript", "TypeScript", "React", "Next.js", "Tailwind", "Git"],
    "front-end": ["HTML", "CSS", "JavaScript", "TypeScript", "React", "Next.js", "Tailwind", "Git"],
    "backend": ["PHP", "Python", "Node.js", "SQL", "SQL Server", "REST API", "Docker", "Git"],
    "back-end": ["PHP", "Python", "Node.js", "SQL", "SQL Server", "REST API", "Docker", "Git"],
    "fullstack": ["HTML", "CSS", "JavaScript", "React", "PHP", "Node.js", "SQL", "Git"],
    "full stack": ["HTML", "CSS", "JavaScript", "React", "PHP", "Node.js", "SQL", "Git"],
    "full-stack": ["HTML", "CSS", "JavaScript", "React", "PHP", "Node.js", "SQL", "Git"],
    "devops": ["Docker", "Kubernetes", "Linux", "CI/CD", "AWS", "Azure", "Git", "Python"],
    "cloud": ["AWS", "Azure", "GCP", "Docker", "Kubernetes", "Linux", "CI/CD", "Network Security"],
    "data scientist": ["Python", "Machine Learning", "Scikit-Learn", "Pandas", "NumPy", "SQL", "Statistics", "Deep Learning"],
    "data analyst": ["SQL", "Excel", "Python", "Power BI", "Tableau", "Pandas", "Data Analysis", "Statistics"],
    "machine learning": ["Python", "Machine Learning", "Scikit-Learn", "PyTorch", "TensorFlow", "Pandas", "NumPy", "Git"],
    "ai ": ["Python", "Machine Learning", "Deep Learning", "PyTorch", "TensorFlow", "NLP", "Computer Vision", "Git"],
    "ml ": ["Python", "Machine Learning", "Scikit-Learn", "Pandas", "NumPy", "PyTorch", "SQL", "Git"],
    "embedded": ["C", "C++", "Embedded C", "RTOS", "ARM", "IoT", "Linux", "Git"],
    "cyber": ["Cybersecurity", "Network Security", "Penetration Testing", "Linux", "OWASP", "SIEM", "Python"],
    "security": ["Cybersecurity", "Network Security", "Penetration Testing", "Linux", "OWASP", "SIEM", "Firewalls"],
    "ui/ux": ["Figma", "UI/UX", "Wireframing", "Prototyping", "Adobe XD", "HTML", "CSS", "User Research"],
    "ui ": ["Figma", "UI/UX", "Wireframing", "Prototyping", "Adobe XD", "HTML", "CSS"],
    "ux ": ["Figma", "UI/UX", "Wireframing", "Prototyping", "Adobe XD", "User Research"],
    "qa": ["QA", "Unit Testing", "Selenium", "Playwright", "API Testing", "Jira", "Agile", "Git"],
    "tester": ["QA", "Unit Testing", "Selenium", "Playwright", "API Testing", "Jira", "Agile", "Git"],
    "testing": ["Unit Testing", "Selenium", "Playwright", "QA", "API Testing", "Jira", "Git"],
    "product manager": ["Project Management", "Product Roadmap", "Agile", "Scrum", "Jira", "Data Analysis", "Communication"],
    "project manager": ["Project Management", "Agile", "Scrum", "Jira", "Leadership", "Communication", "Excel"],
    "business analyst": ["Business Analysis", "SQL", "Excel", "Power BI", "Data Analysis", "Agile", "Communication"],
    "graphic": ["Photoshop", "Illustrator", "Figma", "UI/UX", "Branding", "Typography"],
    "marketing": ["Digital Marketing", "SEO", "SEM", "Content Writing", "Social Media", "Data Analysis", "CRM"],
    "sales": ["Sales", "CRM", "Communication", "Leadership", "Business Analysis", "Excel"],
    "accountant": ["Accounting", "Financial Analysis", "Excel", "QuickBooks", "Auditing", "Taxation", "ERP"],
    "finance": ["Financial Analysis", "Accounting", "Excel", "Auditing", "Power BI", "ERP"],
    "hr": ["Recruitment", "HR Operations", "Payroll", "Performance Management", "Communication", "Excel"],
    "human resources": ["Recruitment", "HR Operations", "Payroll", "Performance Management", "Communication", "Leadership"],
    "embedded": ["Embedded C", "C", "C++", "RTOS", "ARM", "IoT", "Git", "Linux"],
    "civil engineer": ["AutoCAD", "Structural Analysis", "Project Management", "Communication", "Excel"],
    "mechanical engineer": ["AutoCAD", "SolidWorks", "Project Management", "Communication", "Excel"],
    "electrical engineer": ["AutoCAD", "Circuit Design", "MATLAB", "Embedded C", "Project Management"],
    "video editor": ["Premiere Pro", "After Effects", "Photoshop", "Illustrator", "Storytelling", "Communication"],
    "doctor": ["Patient Care", "Clinical Diagnosis", "Medical Records", "Communication", "Leadership"],
    "nurse": ["Patient Care", "Medical Records", "Clinical Support", "Communication", "Leadership"],
    "lawyer": ["Legal Research", "Contract Drafting", "Compliance", "Negotiation", "Communication"],
    "teacher": ["Curriculum Design", "Classroom Management", "Communication", "Presentation", "Leadership"],
}


_SKILL_ALIASES = {
    "scikit-learn": ["sklearn", "scikit learn", "scikit"],
    "tensorflow": ["tf", "keras"],
    "pytorch": ["torch"],
    "machine learning": ["ml", "supervised learning", "unsupervised learning"],
    "deep learning": ["dl", "neural network", "neural networks", "cnn", "rnn"],
    "javascript": ["js", "ecmascript", "es6"],
    "typescript": ["ts"],
    "react": ["reactjs", "react.js"],
    "next.js": ["nextjs", "next"],
    "node.js": ["nodejs", "node"],
    "html": ["html5"],
    "css": ["css3", "scss", "sass"],
    "tailwind": ["tailwindcss", "tailwind css"],
    "sql": ["tsql", "t-sql", "sqlite", "pl/sql", "databases", "database"],
    "sql server": ["mssql", "ms sql", "microsoft sql server", "ssms"],
    "c#": ["csharp", "c sharp", ".net", "asp.net"],
    "c++": ["cpp", "cplusplus"],
    "git": ["github", "gitlab", "version control", "bitbucket"],
    "rest api": ["restful", "rest apis", "api", "apis", "web api"],
    "oop": ["object oriented", "object-oriented", "mvc"],
    "unit testing": ["testing", "pytest", "phpunit", "jest", "qa"],
    "qa": ["quality assurance", "testing", "software testing"],
    "docker": ["containers", "containerization", "dockerfile"],
    "kubernetes": ["k8s"],
    "ci/cd": ["cicd", "github actions", "jenkins"],
    "ui/ux": ["ui ux", "user interface", "user experience"],
    "power bi": ["powerbi"],
    "cybersecurity": ["cyber security", "infosec", "information security"],
    "penetration testing": ["pentesting", "pentest", "ethical hacking"],
    "network security": ["firewalls", "ids", "ips", "vpn"],
    "digital marketing": ["marketing", "online marketing"],
    "financial analysis": ["finance", "financial modeling", "budgeting"],
    "project management": ["pmp", "scrum", "agile"],
    "business analysis": ["requirements analysis", "bpmn", "use cases", "uml"],
    "3d math": ["linear algebra", "vectors", "matrices", "physics"],
    "game design": ["game dev", "game development", "gameplay"],
}

_ALTERNATIVE_SKILL_GROUPS = [
    {"scikit-learn", "pytorch", "tensorflow"},
    {"unity", "unreal engine", "godot"},
    {"react", "next.js", "vue", "angular"},
    {"php", "python", "node.js", "java", "c#"},
    {"sql", "sql server", "mysql", "postgresql"},
    {"aws", "azure", "gcp"},
    {"figma", "adobe xd"},
    {"flutter", "react native", "kotlin", "swift"},
]


def _count_skill_hits(skill_name: str, cv_lower: str) -> int:
    sk_lower = skill_name.lower().strip()
    sub_tokens = [t.strip() for t in re.split(r"[/|&()]+", sk_lower) if len(t.strip()) >= 2]
    aliases = _SKILL_ALIASES.get(sk_lower, [])
    tokens = []
    for tok in ([sk_lower] + sub_tokens + aliases):
        if tok and tok not in tokens:
            tokens.append(tok)

    hits = 0
    for tok in tokens:
        escaped = re.escape(tok)
        pat = r"(?<![a-z0-9])" + escaped + r"(?![a-z0-9])"
        hits += len(re.findall(pat, cv_lower))
    return hits


def _has_covered_alternative(skill_name: str, matched_lower: set[str]) -> bool:
    sk_low = skill_name.lower().strip()
    for grp in _ALTERNATIVE_SKILL_GROUPS:
        if sk_low in grp and any(alt != sk_low and alt in matched_lower for alt in grp):
            return True
    return False


def _strip_html(raw: str) -> str:
    txt = re.sub(r"<[^>]+>", " ", raw or "")
    txt = html.unescape(txt)
    return re.sub(r"\s+", " ", txt).strip()


def _extract_skills_from_text(text: str, limit: int = 12) -> list[str]:
    if not text:
        return []
    found = []
    lower = text.lower()
    for sk in _CANONICAL_TECH_SKILLS:
        pat = r"(?<![a-z0-9])" + re.escape(sk.lower()) + r"(?![a-z0-9])"
        if re.search(pat, lower) and sk not in found:
            found.append(sk)
        if len(found) >= limit:
            break
    return found


def _is_gibberish_role(job_title: str) -> bool:
    clean = (job_title or "").strip()
    if len(clean) < 2:
        return True
    alpha_chars = re.findall(r"[a-zA-Z\u0600-\u06FF]", clean)
    if len(alpha_chars) < 2:
        return True
    # Reject keyboard mashing / repeated single char (e.g. "aaaa", "xxxxxx")
    lower = re.sub(r"\s+", "", clean.lower())
    if len(set(lower)) <= 2 and len(lower) >= 3:
        return True
    return False


def crawl_job_profile(job_title: str) -> dict:
    """
    Resolve requirements and target skills for a custom ('Other') job title:
      1. Role-specific domain knowledge hints (word-boundary matched).
      2. Strictly title-verified live public crawl (Remotive API + Wikipedia API when skills exist).
      3. Local ML semantic matching via cv_job_matcher_model.joblib ONLY above confidence threshold.
    Returns is_supported_role=False instead of fabricating unrelated IT skills (e.g. Linux for 'singer').
    """
    clean_title = (job_title or "").strip()
    cache_key = clean_title.lower()
    if cache_key in _CRAWL_CACHE:
        return _CRAWL_CACHE[cache_key]

    if _is_gibberish_role(clean_title):
        return {
            "job_title": clean_title,
            "source": "Invalid Role Input",
            "used_live_crawl": False,
            "crawled_jobs_count": 0,
            "inferred_category": "UNSUPPORTED",
            "is_supported_role": False,
            "skills": [],
            "context_text": clean_title,
        }

    bundle = get_matcher_bundle()
    crawled_skills: list[str] = []
    crawled_texts: list[str] = []
    crawled_count = 0
    crawl_sources: list[str] = []

    lower_title = clean_title.lower()
    title_tokens = [
        t for t in re.findall(r"[a-z0-9\+\#]+", lower_title)
        if t not in {"developer", "engineer", "specialist", "manager", "senior", "junior", "mid", "intern", "lead"}
        and len(t) >= 2
    ]

    # 1. Domain hints matching this role title (whole-word/phrase boundary match)
    hint_skills: list[str] = []
    for kw, kw_skills in _ROLE_SKILL_HINTS.items():
        kw_clean = kw.strip().lower()
        pat = r"(?<![a-z0-9])" + re.escape(kw_clean) + r"(?![a-z0-9])"
        if re.search(pat, lower_title):
            for sk in kw_skills:
                if sk not in hint_skills:
                    hint_skills.append(sk)

    if clean_title:
        # 2a. Remotive live API with strict whole-word title token verification
        try:
            url = "https://remotive.com/api/remote-jobs?search=" + urllib.parse.quote(clean_title) + "&limit=20"
            req = urllib.request.Request(url, headers={"User-Agent": "El3awatleya-ML/1.0"})
            with urllib.request.urlopen(req, timeout=2.5) as resp:
                data = json.loads(resp.read().decode("utf-8", errors="ignore"))
                jobs = data.get("jobs") or []
                matched_jobs = []
                for jb in jobs:
                    jb_title_low = (jb.get("title") or "").lower()
                    if title_tokens and all(
                        re.search(r"(?<![a-z0-9])" + re.escape(tok) + r"(?![a-z0-9])", jb_title_low)
                        for tok in title_tokens
                    ):
                        matched_jobs.append(jb)
                if matched_jobs:
                    sk_counter: Counter[str] = Counter()
                    temp_texts = []
                    for jb in matched_jobs[:5]:
                        desc = _strip_html(jb.get("description", ""))
                        if desc:
                            temp_texts.append(jb.get("title", "") + ": " + desc[:1200])
                            for sk in _extract_skills_from_text(desc, limit=10):
                                sk_counter[sk] += 1
                    if sk_counter:
                        crawl_sources.append("Remotive Live Jobs")
                        crawled_count = len(matched_jobs)
                        crawled_texts.extend(temp_texts)
                        crawled_skills.extend([k for k, _ in sk_counter.most_common(10)])
        except Exception:
            pass

        # 2b. Wikipedia Search + Summary API (only counts if recognized domain skills are extracted)
        if not crawled_texts and not hint_skills:
            try:
                search_url = (
                    "https://en.wikipedia.org/w/api.php?action=query&list=search&srsearch="
                    + urllib.parse.quote(clean_title)
                    + "&srlimit=2&format=json"
                )
                req = urllib.request.Request(search_url, headers={"User-Agent": "El3awatleya-ML/1.0"})
                with urllib.request.urlopen(req, timeout=2.0) as resp:
                    sdata = json.loads(resp.read().decode("utf-8", errors="ignore"))
                    hits = (sdata.get("query") or {}).get("search") or []
                    if hits:
                        page_title = hits[0].get("title", "")
                        sum_url = "https://en.wikipedia.org/api/rest_v1/page/summary/" + urllib.parse.quote(page_title.replace(" ", "_"))
                        req2 = urllib.request.Request(sum_url, headers={"User-Agent": "El3awatleya-ML/1.0"})
                        with urllib.request.urlopen(req2, timeout=2.0) as resp2:
                            wdata = json.loads(resp2.read().decode("utf-8", errors="ignore"))
                            extract = (wdata.get("extract") or "").strip()
                            if extract:
                                wiki_skills = _extract_skills_from_text(extract, limit=8)
                                if len(wiki_skills) >= 2:
                                    crawl_sources.append(f"Wikipedia ({page_title})")
                                    crawled_texts.append(clean_title + ": " + extract[:1200])
                                    crawled_skills.extend(wiki_skills)
            except Exception:
                pass

    # 3. Local ML semantic match from trained dataset ONLY when TF-IDF similarity is genuine
    q_vec = bundle["sim_vectorizer"].transform([clean_title])
    sims = cosine_similarity(q_vec, bundle["role_matrix"]).ravel()
    max_sim = float(sims.max()) if len(sims) else 0.0

    inferred_category = "UNSUPPORTED"
    dataset_skills: list[str] = []

    if max_sim >= 0.25:
        top_indices = sims.argsort()[-15:][::-1]
        cat_counter: Counter[str] = Counter()
        ds_skills_counter: Counter[str] = Counter()
        for idx in top_indices:
            sim_val = float(sims[int(idx)])
            if sim_val < 0.15:
                continue
            rec = bundle["role_records"][int(idx)]
            cat_counter[rec["category"]] += sim_val
            for part in re.split(r"[,;\n•|]+", rec.get("skills", "")):
                tok = re.sub(r"\s+", " ", part.strip())
                if 2 <= len(tok) <= 35 and not tok.isdigit():
                    ds_skills_counter[tok] += 1

        if cat_counter:
            inferred_category = cat_counter.most_common(1)[0][0]
            dataset_skills = [k for k, _ in ds_skills_counter.most_common(10)]

    # Prioritize: Exact title skills -> Curated Domain Role Hints -> Clean Crawled Skills -> High-Confidence Dataset Match
    title_skills = _extract_skills_from_text(clean_title, limit=6)
    merged_skills: list[str] = []
    candidate_pool = title_skills + hint_skills + crawled_skills

    # Only supplement from dataset if we ALREADY have a domain signal OR strong semantic match (>= 0.28)
    if len(candidate_pool) < 6 and (candidate_pool or max_sim >= 0.28):
        if inferred_category != "UNSUPPORTED":
            candidate_pool = candidate_pool + dataset_skills + bundle["category_skills"].get(inferred_category, [])

    for candidate_sk in candidate_pool:
        norm = candidate_sk.strip()
        if norm and all(norm.lower() != existing.lower() for existing in merged_skills):
            merged_skills.append(norm)
        if len(merged_skills) >= 8:
            break

    is_supported = len(merged_skills) >= 2
    if not is_supported:
        res = {
            "job_title": clean_title,
            "source": "Unsupported / Unrecognized Role",
            "used_live_crawl": False,
            "crawled_jobs_count": 0,
            "inferred_category": "UNSUPPORTED",
            "is_supported_role": False,
            "skills": [],
            "context_text": clean_title,
        }
        _CRAWL_CACHE[cache_key] = res
        return res

    if inferred_category == "UNSUPPORTED" or hint_skills or crawl_sources:
        role_probe = f"{clean_title} " + " ".join(merged_skills)
        probe_vec = bundle["clf_vectorizer"].transform([role_probe])
        inferred_category = str(bundle["classifier"].predict(probe_vec)[0])

    source_parts = []
    if hint_skills:
        source_parts.append("Role Skill Matrix")
    if crawl_sources:
        source_parts.extend(crawl_sources)
    if not source_parts:
        source_parts.append(f"ML Dataset Semantic Match ({inferred_category})")

    res = {
        "job_title": clean_title,
        "source": " + ".join(source_parts),
        "used_live_crawl": bool(crawl_sources),
        "crawled_jobs_count": crawled_count,
        "inferred_category": inferred_category,
        "is_supported_role": True,
        "skills": merged_skills,
        "context_text": " ".join(crawled_texts + [clean_title, ", ".join(merged_skills)]),
    }
    _CRAWL_CACHE[cache_key] = res
    return res


def _parse_job_skills_list(skills_str: str, reqs_str: str, desc_str: str, fallback_title: str) -> tuple[list[str], dict]:
    explicit: list[str] = []
    for part in re.split(r"[,;\n•|]+", skills_str or ""):
        tok = re.sub(r"\s+", " ", part.strip())
        if 2 <= len(tok) <= 45 and tok.lower() not in [e.lower() for e in explicit]:
            explicit.append(tok)

    extracted = _extract_skills_from_text(f"{fallback_title}\n{reqs_str}\n{desc_str}", limit=12)
    merged: list[str] = []
    for s in explicit + extracted:
        if all(s.lower() != x.lower() for x in merged):
            merged.append(s)

    crawl_info = {"used_live_crawl": False, "source": "Platform Job Posting", "crawled_jobs_count": 0, "inferred_category": ""}
    if len(merged) < 4:
        crawled = crawl_job_profile(fallback_title)
        crawl_info = {
            "used_live_crawl": crawled["used_live_crawl"],
            "source": crawled["source"],
            "crawled_jobs_count": crawled["crawled_jobs_count"],
            "inferred_category": crawled["inferred_category"],
        }
        for s in crawled["skills"]:
            if all(s.lower() != x.lower() for x in merged):
                merged.append(s)
            if len(merged) >= 8:
                break

    return merged[:10], crawl_info


def evaluate_and_enhance_cv(
    cv_file_path: str,
    target_role: str = "",
    job_description: str = "",
    job_requirements: str = "",
    job_skills: str = "",
    user_message: str = "",
    is_custom_role: bool = False,
    require_ats: bool = False,
) -> dict:
    """
    Unified ML CV-to-Job Evaluator & Enhancer:
      1. Validates CV authenticity & computes ATS-Friendly score.
      2. Crawls/infers target role skills if custom ('Other') or sparse job posting.
      3. Runs Supervised LogisticRegression + TF-IDF Cosine Similarity + Real Skill Gap Extraction.
      4. Returns dynamic Overall Score, Skill Breakdown, Recommended Courses, and Prioritized Enhancements.
    """
    ats_report = validate_cv_document(cv_file_path, require_ats=require_ats)
    if not ats_report.get("is_valid_cv"):
        return {
            "success": True,
            "is_valid_cv": False,
            "reason": ats_report.get("reason", "الملف غير صالح."),
            "ats_report": ats_report,
        }

    cv_text, _ = extract_cv_text_with_meta(cv_file_path)
    cv_lower = cv_text.lower()
    bundle = get_matcher_bundle()

    clean_role = (target_role or "Full Stack Developer").strip()
    target_skills, crawl_info = _parse_job_skills_list(job_skills, job_requirements, job_description, clean_role)

    if is_custom_role or (not job_description.strip() and not job_requirements.strip()):
        crawled = crawl_job_profile(clean_role)
        if not crawled.get("is_supported_role") or not target_skills:
            return {
                "success": True,
                "is_valid_cv": False,
                "is_supported_role": False,
                "reason": (
                    f"المسمى الوظيفي '{clean_role}' غير مدعوم أو غير واضح "
                    "(لم يتم التعرف على مهارات مهنية مرتبطة به في مجالات المنصة). "
                    "يرجى اختيار وظيفة من القائمة أو كتابة مسمى وظيفي واضح مثل: "
                    "Backend Developer, Data Analyst, Game Developer, Accountant."
                ),
                "ats_report": ats_report,
            }
        crawl_info = {
            "used_live_crawl": crawled["used_live_crawl"],
            "source": crawled["source"],
            "crawled_jobs_count": crawled["crawled_jobs_count"],
            "inferred_category": crawled["inferred_category"],
        }
        job_context_text = f"{clean_role} {crawled['context_text']} " + ", ".join(target_skills)
    else:
        job_context_text = f"{clean_role}\n{job_description}\n{job_requirements}\n{job_skills}"

    # 1. Evaluate each target skill genuinely against CV text (with aliases & alternatives)
    raw_hits = {sk: _count_skill_hits(sk, cv_lower) for sk in target_skills}
    strong_matched_lower = {sk.lower().strip() for sk, h in raw_hits.items() if h >= 1}

    skill_breakdown = []
    matched_skills = []
    missing_skills = []

    for sk in target_skills:
        sk_lower = sk.lower()
        hits = raw_hits[sk]

        if hits >= 2:
            pct = min(96, 85 + hits * 2)
            lvl = "high"
            matched_skills.append(sk)
        elif hits == 1:
            pct = 75
            lvl = "mid"
            matched_skills.append(sk)
        elif _has_covered_alternative(sk, strong_matched_lower):
            # Candidate already knows an interchangeable framework/engine in the same group
            pct = 60
            lvl = "mid"
            matched_skills.append(sk)
        else:
            # Check partial word overlap for multi-word skills
            words_ok = sum(1 for w in sk_lower.split() if len(w) >= 3 and w in cv_lower)
            if words_ok > 0 and len(sk_lower.split()) > 1:
                pct = 55
                lvl = "mid"
                matched_skills.append(sk)
            else:
                pct = 20
                lvl = "low"
                missing_skills.append(sk)

        skill_breakdown.append({"name": sk, "score": int(pct), "level": lvl})

    # Weight top 3 core skills at 1.4x and remaining skills at 1.0x
    if skill_breakdown:
        total_w = 0.0
        weighted_sum = 0.0
        for idx, s in enumerate(skill_breakdown):
            w = 1.4 if idx < 3 else 1.0
            weighted_sum += s["score"] * w
            total_w += w
        skill_avg = weighted_sum / total_w
    else:
        skill_avg = 50.0

    # 2. Supervised LogisticRegression Role Suitability & TF-IDF Cosine Match
    cv_vec = bundle["clf_vectorizer"].transform([cv_text])
    job_vec = bundle["clf_vectorizer"].transform([job_context_text])
    cos_sim = float(cosine_similarity(cv_vec, job_vec)[0, 0])

    proba = bundle["classifier"].predict_proba(cv_vec)[0]
    classes = list(bundle["classifier"].classes_)
    job_proba = bundle["classifier"].predict_proba(job_vec)[0]
    target_cat = classes[int(np.argmax(job_proba))]
    if crawl_info.get("inferred_category") in classes:
        target_cat = crawl_info["inferred_category"]
    cat_idx = classes.index(target_cat)
    domain_fit = float(proba[cat_idx])
    predicted_cv_cat = classes[int(np.argmax(proba))]

    # Smooth tech-domain alignment (train.csv splits tech across INFORMATION-TECHNOLOGY & ENGINEERING)
    tech_cats = {"INFORMATION-TECHNOLOGY", "ENGINEERING", "DIGITAL-MEDIA", "DESIGNER"}
    if target_cat in tech_cats or any(k in clean_role.lower() for k in ("developer", "engineer", "analyst", "scientist", "designer", "qa", "devops", "security")):
        tech_prob = sum(float(proba[classes.index(c)]) for c in tech_cats if c in classes)
        domain_fit = max(domain_fit, min(1.0, tech_prob * 1.15))

    # 3. Calibrated 0-100 Match Score (fair baseline + ATS structural readiness + metrics bonus)
    metrics_bonus = 8.0 if ats_report.get("has_metrics") else 0.0
    semantic_score = min(100.0, (cos_sim * 250.0) + (domain_fit * 55.0) + metrics_bonus)
    ats_ratio_pct = 100.0 * (float(ats_report.get("passed_checks", 5)) / max(1.0, float(ats_report.get("total_checks", 7))))
    overall_score = int(round(max(15.0, min(97.0, (0.65 * skill_avg) + (0.20 * semantic_score) + (0.15 * ats_ratio_pct)))))

    if overall_score >= 80:
        verdict = "excellent"
        summary = f"ممتاز! سيرتك الذاتية متوافقة بنسبة {overall_score}% مع وظيفة {clean_role}. تم رصد {len(matched_skills)} من أصل {len(target_skills)} مهارة مطلوبة والسيرة الذاتية متوافقة مع أنظمة الـ ATS."
    elif overall_score >= 55:
        verdict = "good"
        missing_preview = "، ".join(missing_skills[:3]) if missing_skills else "تعزيز أمثلة الخبرات بالأرقام"
        summary = f"مستواك جيد ومتقارب مع وظيفة {clean_role} ({overall_score}%). لديك {len(matched_skills)} مهارة متطابقة، والتركيز على ({missing_preview}) سيرفع فرص قبولك بقوة."
    elif overall_score >= 35:
        verdict = "needs_work"
        missing_preview = "، ".join(missing_skills[:4]) if missing_skills else "المهارات التقنية التخصصية"
        summary = f"السيرة الذاتية تحتاج تطوير لوظيفة {clean_role} ({overall_score}%). تنقصها مهارات أساسية مطلوبة في الإعلان مثل: {missing_preview}."
    else:
        verdict = "poor"
        missing_preview = "، ".join(missing_skills[:4]) if missing_skills else clean_role
        summary = f"نسبة التطابق منخفضة حالياً ({overall_score}%) لوظيفة {clean_role} (الـ CV أقرب لمجال {predicted_cv_cat}). يُنصح بتخصيص المهارات والمشاريع لتشمل: {missing_preview}."

    # 4. Dynamic Recommended Courses targeting weak/missing skills
    weak_skills = [s["name"] for s in sorted(skill_breakdown, key=lambda x: x["score"]) if s["score"] < 70][:4]
    if not weak_skills and target_skills:
        weak_skills = target_skills[:2]

    providers = [
        ("Coursera (بحث دورات)", "https://www.coursera.org/search?query=", 1),
        ("Udemy (بحث دورات)", "https://www.udemy.com/courses/search/?q=", 0),
        ("YouTube (شروحات مجانية)", "https://www.youtube.com/results?search_query=", 1),
        ("Coursera (مسارات تدريبية)", "https://www.coursera.org/search?query=", 1),
    ]
    recommended_courses = []
    for i, sk in enumerate(weak_skills):
        prov_name, base_url, is_free = providers[i % len(providers)]
        clean_prov = prov_name.split(" (")[0]
        recommended_courses.append({
            "course_name": f"بحث كورسات {sk} على {clean_prov}",
            "provider": prov_name,
            "course_url": base_url + urllib.parse.quote(f"{sk} {clean_role} course"),
            "skill_targeted": sk,
            "description": f"رابط بحث مباشر في {clean_prov} عن دورات تغطي مهارة ({sk}) المطلوبة لوظيفة {clean_role}.",
            "is_free": is_free,
        })

    # 5. Tailored Job-Specific Enhancement Suggestions
    enhancements = []
    if missing_skills:
        enhancements.append({
            "category": f"فجوة المهارات لوظيفة {clean_role}",
            "suggestion": "المهارات التالية مطلوبة للوظيفة ولم تظهر بوضوح في الـ CV: " + "، ".join(missing_skills[:6]) + ". أضفها في قسم Skills مع ربطها بمشاريع حقيقية إن كنت تمتلكها أو ابدأ بتعلم الأساسيات منها.",
            "priority": "high",
        })

    low_ats = [c["label"] for c in ats_report.get("checks", []) if not c.get("passed")]
    if low_ats:
        enhancements.append({
            "category": "توافق أنظمة الـ ATS",
            "suggestion": "لتحسين قبول الـ CV في أنظمة الـ ATS ولدى مسؤول التوظيف استكمل العناصر التالية: " + "، ".join(low_ats) + ".",
            "priority": "high",
        })

    if not ats_report.get("has_metrics"):
        enhancements.append({
            "category": "لغة الأرقام والإنجازات",
            "suggestion": f"لم يتم رصد نسب أو أرقام إنجازات واضحة في وصف خبراتك. لدعم ترشحك لـ {clean_role} اذكر نتائج رقمية (مثل: تسريع الأداء بنسبة 30% أو تنفيذ 4 مشاريع).",
            "priority": "medium",
        })

    if matched_skills:
        enhancements.append({
            "category": "إبراز نقاط القوة المتطابقة",
            "suggestion": "نجح الـ CV في مطابقة مهارات مهمة لهذه الوظيفة: " + "، ".join(matched_skills[:5]) + ". يُفضل وضعها في أعلى قسم المهارات وإبراز المشاريع التي استخدمتها فيها.",
            "priority": "low" if overall_score >= 70 else "medium",
        })

    enhancements.append({
        "category": f"تخصيص الكلمات المفتاحية (Match: {int(round(cos_sim * 100))}% Similarity)",
        "suggestion": f"أعد صياغة الملخص المهني (Summary) في أول صفحة ليشير صراحةً إلى هدفك في وظيفة ({clean_role}) واستخدم نفس المصطلحات التقنية المذكورة في وصف الوظيفة.",
        "priority": "medium",
    })

    if user_message and user_message.strip():
        enhancements.append({
            "category": "بخصوص سؤالك وملاحظتك المخصصة",
            "suggestion": f"بناءً على طلبك (\"{user_message.strip()}\") لوظيفة {clean_role}: ركز أولاً على سد فجوة ({', '.join(missing_skills[:3]) if missing_skills else 'الإنجازات الرقمية'})، وحافظ على استيفاء السيرة الذاتية لمعايير الـ ATS.",
            "priority": "low",
        })

    return {
        "success": True,
        "is_valid_cv": True,
        "target_role": clean_role,
        "overall_score": overall_score,
        "verdict": verdict,
        "is_low_score": overall_score < 50,
        "summary": summary,
        "cosine_similarity": round(cos_sim, 4),
        "predicted_cv_domain": predicted_cv_cat,
        "target_job_domain": target_cat,
        "matched_skills": matched_skills,
        "missing_skills": missing_skills,
        "skills": skill_breakdown,
        "recommended_courses": recommended_courses,
        "enhancements": enhancements,
        "ats_report": ats_report,
        "crawler_info": crawl_info,
    }


def _extract_years_of_experience(text: str, fallback: int = 0) -> float:
    if text:
        matches = re.findall(
            r"(\d{1,2})\s*\+?\s*(?:years?|yrs?|سنة|سنوات)\s*(?:of\s*)?(?:experience|exp|خبرة)?",
            text.lower(),
        )
        nums = [int(m) for m in matches if 0 <= int(m) <= 40]
        if nums:
            return float(max(nums))
    return float(max(0, int(fallback or 0)))


def _map_experience_level_to_years(exp_level: str, requirements: str = "", description: str = "") -> float:
    combined = f"{requirements} {description}"
    explicit = re.findall(r"(\d{1,2})\s*\+?\s*(?:years?|yrs?)", combined.lower())
    if explicit:
        nums = [int(x) for x in explicit if 0 <= int(x) <= 25]
        if nums:
            return float(min(nums))
    mapping = {
        "entry": 1.0,
        "mid": 3.0,
        "senior": 6.0,
        "lead": 8.0,
    }
    return mapping.get((exp_level or "").strip().lower(), 2.0)


def rank_applicants_for_job(job_info: dict, applicants: list[dict]) -> dict:
    """
    Batch-score and rank applicant CVs for ONE specific job using
    ml/models/hiring_match_model.joblib (RandomForest predict_proba * 100).
    """
    bundle = get_hiring_match_bundle()
    pipeline = bundle["pipeline"]
    domain_clf = bundle["domain_classifier"]
    exp_bounds = bundle.get("exp_bounds", {})

    title = str(job_info.get("title") or "").strip()
    desc = _strip_html(str(job_info.get("description") or ""))
    reqs = _strip_html(str(job_info.get("requirements") or ""))
    skills_raw = str(job_info.get("skills") or "")
    exp_level = str(job_info.get("experience_level") or "mid")

    job_skills, _ = _parse_job_skills_list(skills_raw, reqs, desc, title)
    years_required = _map_experience_level_to_years(exp_level, reqs, desc)

    job_text = f"{title} {skills_raw} {reqs} {desc}".strip()
    job_category = str(domain_clf.predict([job_text])[0]) if job_text else "INFORMATION-TECHNOLOGY"

    results = []
    batch_rows = []
    batch_indices = []

    for app_item in applicants or []:
        app_id = app_item.get("application_id")
        cv_path = str(app_item.get("cv_file_path") or "").strip()
        fallback_exp = app_item.get("years_of_exp") or 0

        if not cv_path or not Path(cv_path).exists():
            results.append({
                "application_id": app_id,
                "match_score": 0.0,
                "skills_match_pct": 0,
                "matched_skills": [],
                "missing_skills": job_skills[:6],
                "years_experience": int(fallback_exp or 0),
                "experience_gap": int(fallback_exp or 0) - int(years_required),
                "inferred_category": "UNKNOWN",
                "job_category": job_category,
                "status": "missing_file",
            })
            continue

        cv_text, _ = extract_cv_text_with_meta(cv_path)
        if not cv_text or len(cv_text.strip()) < 20:
            results.append({
                "application_id": app_id,
                "match_score": 0.0,
                "skills_match_pct": 0,
                "matched_skills": [],
                "missing_skills": job_skills[:6],
                "years_experience": int(fallback_exp or 0),
                "experience_gap": int(fallback_exp or 0) - int(years_required),
                "inferred_category": "UNKNOWN",
                "job_category": job_category,
                "status": "unreadable_cv",
            })
            continue

        cv_lower = cv_text.lower()
        matched_skills = []
        missing_skills = []
        matched_hits_weighted = 0.0

        for sk in job_skills:
            hits = _count_skill_hits(sk, cv_lower)
            if hits >= 1:
                matched_skills.append(sk)
                matched_hits_weighted += 1.0
            else:
                matched_lower = {m.lower().strip() for m in matched_skills}
                if _has_covered_alternative(sk, matched_lower):
                    matched_skills.append(sk)
                    matched_hits_weighted += 0.75
                else:
                    missing_skills.append(sk)

        skills_ratio = float(matched_hits_weighted / len(job_skills)) if job_skills else 0.0
        years_exp = _extract_years_of_experience(cv_text, fallback=int(fallback_exp or 0))
        exp_gap = years_exp - years_required
        inferred_cat = str(domain_clf.predict([cv_text[:2000]])[0])
        cat_match = 1 if inferred_cat == job_category else 0

        # Apply exact IQR clipping bounds from training
        def _clip(col_name: str, val: float) -> float:
            if col_name in exp_bounds:
                lo, hi = exp_bounds[col_name]
                return float(min(max(val, lo), hi))
            return float(val)

        batch_rows.append({
            "inferred_category": inferred_cat,
            "category": job_category,
            "years_experience": _clip("years_experience", years_exp),
            "years_required": _clip("years_required", years_required),
            "skills_match_ratio": skills_ratio,
            "experience_gap": _clip("experience_gap", exp_gap),
            "category_match": cat_match,
        })
        batch_indices.append(len(results))
        results.append({
            "application_id": app_id,
            "match_score": 0.0,
            "skills_match_pct": int(round(skills_ratio * 100)),
            "matched_skills": matched_skills,
            "missing_skills": missing_skills[:6],
            "years_experience": int(round(years_exp)),
            "experience_gap": int(round(exp_gap)),
            "inferred_category": inferred_cat,
            "job_category": job_category,
            "status": "scored",
        })

    if batch_rows:
        df_batch = pd.DataFrame(batch_rows)
        probs = pipeline.predict_proba(df_batch)[:, 1]
        for idx, prob in zip(batch_indices, probs):
            # Combine calibrated RF match probability with actual skill coverage for crisp 0-100 ranking
            rf_pct = float(prob) * 100.0
            sk_pct = float(results[idx]["skills_match_pct"])
            blended_score = round(min(99.0, max(1.0, (0.65 * rf_pct) + (0.35 * sk_pct))), 1)
            results[idx]["match_score"] = blended_score
            results[idx]["rf_probability"] = round(rf_pct, 1)

    results.sort(key=lambda r: (r["match_score"], r["skills_match_pct"], r["years_experience"]), reverse=True)
    for rank_idx, item in enumerate(results, start=1):
        item["rank"] = rank_idx

    return {
        "success": True,
        "job_category": job_category,
        "years_required": int(round(years_required)),
        "job_skills": job_skills,
        "ranked_applicants": results,
    }
