"""
El-3awatleya - ATS CV Parser & Generator (PDF + DOCX)
Parses uploaded CVs into structured editable fields and generates clean single-column
ATS-friendly resumes in .pdf (ReportLab) and .docx (python-docx).
"""

from pathlib import Path
import re
from xml.sax.saxutils import escape as xml_escape

from docx import Document
from docx.shared import Pt, Inches, RGBColor
from docx.oxml import OxmlElement
from docx.oxml.ns import qn

from reportlab.lib.pagesizes import A4
from reportlab.lib.units import inch
from reportlab.lib import colors
from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
from reportlab.platypus import SimpleDocTemplate, Paragraph, Spacer, HRFlowable
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont

import engine


_SECTION_ALIASES = {
    "summary": {
        "summary", "professional summary", "career summary", "objective",
        "career objective", "profile", "about", "about me", "overview",
        "الملخص", "ملخص", "نبذة", "نبذة عني",
    },
    "skills": {
        "skills", "technical skills", "core skills", "core competencies",
        "key skills", "technologies", "tools", "skills & tools",
        "المهارات", "المهارات التقنية", "التقنيات",
    },
    "experience": {
        "experience", "work experience", "professional experience", "employment",
        "work history", "career history", "internships", "experience & internships",
        "الخبرات", "الخبرات العملية", "الخبرة",
    },
    "projects": {
        "projects", "key projects", "relevant projects", "academic projects",
        "personal projects", "selected projects", "المشاريع", "أبرز المشاريع",
    },
    "education": {
        "education", "academic background", "qualifications", "academic qualifications",
        "التعليم", "المؤهل التعليمي", "المؤهلات",
    },
    "certifications": {
        "certifications", "certificates", "courses", "training", "licenses & certifications",
        "certifications & courses", "الشهادات", "الدورات", "الشهادات والدورات",
    },
    "languages": {
        "languages", "language proficiency", "اللغات",
    },
}


def _match_section_heading(line: str) -> str | None:
    cleaned = re.sub(r"^[\s•\-\*▪●#:|]+|[\s#:|]+$", "", line).strip().lower()
    if not cleaned or len(cleaned) > 48:
        return None
    for sec_key, aliases in _SECTION_ALIASES.items():
        if cleaned in aliases:
            return sec_key
    return None


def parse_cv_to_fields(cv_file_path: str) -> dict:
    """Extract structured form fields from an existing PDF or DOCX resume."""
    if not cv_file_path or not Path(cv_file_path).exists():
        return {"success": False, "error": "لم يتم العثور على ملف السيرة الذاتية لقراءته."}

    text, meta = engine.extract_cv_text_with_meta(cv_file_path)
    if not text or len(text.strip()) < 30:
        return {
            "success": False,
            "error": "تعذر استخراج نص واضح من الملف. قد يكون الملف عبارة عن صورة (Scanned PDF).",
        }
    text = re.sub(r"[\uf020-\uf0ff]", "•", text)

    ats_report = engine.validate_cv_document(cv_file_path, require_ats=False)

    email_match = re.search(r"[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}", text)
    email = email_match.group(0) if email_match else ""

    phone_match = re.search(r"(?:\+?\d[\d\s\-()]{7,18}\d)", text)
    phone = re.sub(r"\s+", " ", phone_match.group(0)).strip() if phone_match else ""

    urls = re.findall(r"(?:https?://)?(?:www\.)?[A-Za-z0-9\-]+\.[A-Za-z]{2,}(?:/[^\s|,;)]*)?", text)
    linkedin = ""
    github = ""
    portfolio = ""
    for u in urls:
        low = u.lower()
        if "@" in low:
            continue
        full_u = u if low.startswith("http") else f"https://{u}"
        if "linkedin.com" in low and not linkedin:
            linkedin = full_u.rstrip(".,;")
        elif "github.com" in low and not github:
            github = full_u.rstrip(".,;")
        elif not portfolio and not any(skip in low for skip in ("gmail.", "yahoo.", "outlook.", "hotmail.")):
            portfolio = full_u.rstrip(".,;")

    lines = [ln.strip() for ln in text.splitlines() if ln.strip()]
    header_lines: list[str] = []
    sections: dict[str, list[str]] = {k: [] for k in _SECTION_ALIASES}
    current_sec: str | None = None

    for ln in lines:
        sec = _match_section_heading(ln)
        if sec:
            current_sec = sec
            continue
        if current_sec is None:
            header_lines.append(ln)
        else:
            sections[current_sec].append(ln)

    full_name = ""
    target_role = ""
    location = ""
    for hl in header_lines:
        low = hl.lower()
        if not location and any(k in low for k in ("cairo", "egypt", "alexandria", "giza", "remote", "القاهرة", "مصر", "الإسكندرية")):
            for seg in re.split(r"[|•]+", hl):
                seg_l = seg.lower()
                if any(k in seg_l for k in ("cairo", "egypt", "alexandria", "giza", "remote", "القاهرة", "مصر", "الإسكندرية")) and "@" not in seg and "http" not in seg_l:
                    location = seg.strip(" ,-|•")
                    break
        if "@" in hl or "http" in low or "linkedin.com" in low or "github.com" in low:
            continue
        if re.fullmatch(r"[\d\s+\-()|/•]+", hl):
            continue
        if not full_name and 2 <= len(hl) <= 60:
            full_name = hl
        elif not target_role and 2 <= len(hl) <= 80 and not any(c in hl for c in ("|", "•")):
            target_role = hl

    raw_skills = "\n".join(sections["skills"])
    skill_tokens: list[str] = []
    for part in re.split(r"[,;\n•|▪●]+", raw_skills):
        cleaned_part = re.sub(r"^[A-Za-z\s/&]+:\s*", "", part.strip()).strip()
        if 1 < len(cleaned_part) <= 45 and cleaned_part.lower() not in [s.lower() for s in skill_tokens]:
            skill_tokens.append(cleaned_part)

    if len(skill_tokens) < 3:
        inferred = engine._extract_skills_from_text(text, limit=12)
        for sk in inferred:
            if sk.lower() not in [s.lower() for s in skill_tokens]:
                skill_tokens.append(sk)

    return {
        "success": True,
        "fields": {
            "full_name": full_name,
            "target_role": target_role,
            "email": email,
            "phone": phone,
            "location": location,
            "linkedin": linkedin,
            "github": github,
            "portfolio": portfolio,
            "summary": "\n".join(sections["summary"]).strip(),
            "skills": ", ".join(skill_tokens[:20]),
            "experience": "\n".join(sections["experience"]).strip(),
            "projects": "\n".join(sections["projects"]).strip(),
            "education": "\n".join(sections["education"]).strip(),
            "certifications": "\n".join(sections["certifications"]).strip(),
            "languages": "\n".join(sections["languages"]).strip(),
        },
        "ats_report": ats_report,
    }


def _normalize_sections(data: dict) -> dict:
    def _s(key: str) -> str:
        return str(data.get(key) or "").strip()

    skills_raw = _s("skills")
    skills_list = [
        re.sub(r"\s+", " ", tok.strip())
        for tok in re.split(r"[,;\n•|]+", skills_raw)
        if tok.strip()
    ]

    return {
        "full_name": _s("full_name") or "Candidate Name",
        "target_role": _s("target_role"),
        "email": _s("email"),
        "phone": _s("phone"),
        "location": _s("location"),
        "linkedin": _s("linkedin"),
        "github": _s("github"),
        "portfolio": _s("portfolio"),
        "summary": _s("summary"),
        "skills_text": ", ".join(skills_list),
        "experience": _s("experience"),
        "projects": _s("projects"),
        "education": _s("education"),
        "certifications": _s("certifications"),
        "languages": _s("languages"),
    }


def _build_contact_parts(info: dict) -> list[str]:
    parts = []
    for k in ("email", "phone", "location", "linkedin", "github", "portfolio"):
        if info[k]:
            parts.append(info[k])
    return parts


def _add_docx_bottom_border(paragraph, color_hex: str = "1E3A8A"):
    pPr = paragraph._p.get_or_add_pPr()
    pBdr = OxmlElement("w:pBdr")
    bottom = OxmlElement("w:bottom")
    bottom.set(qn("w:val"), "single")
    bottom.set(qn("w:sz"), "6")
    bottom.set(qn("w:space"), "2")
    bottom.set(qn("w:color"), color_hex)
    pBdr.append(bottom)
    pPr.append(pBdr)


def _write_docx(info: dict, out_path: Path):
    doc = Document()
    for sec in doc.sections:
        sec.top_margin = Inches(0.55)
        sec.bottom_margin = Inches(0.55)
        sec.left_margin = Inches(0.65)
        sec.right_margin = Inches(0.65)

    normal_style = doc.styles["Normal"]
    normal_style.font.name = "Calibri"
    normal_style.font.size = Pt(10.5)
    normal_style.font.color.rgb = RGBColor(30, 41, 59)

    name_p = doc.add_paragraph()
    name_p.paragraph_format.space_before = Pt(0)
    name_p.paragraph_format.space_after = Pt(2)
    r_name = name_p.add_run(info["full_name"])
    r_name.bold = True
    r_name.font.size = Pt(19)
    r_name.font.color.rgb = RGBColor(15, 23, 42)

    if info["target_role"]:
        role_p = doc.add_paragraph()
        role_p.paragraph_format.space_before = Pt(0)
        role_p.paragraph_format.space_after = Pt(3)
        r_role = role_p.add_run(info["target_role"])
        r_role.bold = True
        r_role.font.size = Pt(11.5)
        r_role.font.color.rgb = RGBColor(30, 58, 138)

    contact_parts = _build_contact_parts(info)
    if contact_parts:
        cp = doc.add_paragraph()
        cp.paragraph_format.space_before = Pt(0)
        cp.paragraph_format.space_after = Pt(8)
        rc = cp.add_run("  |  ".join(contact_parts))
        rc.font.size = Pt(9.5)
        rc.font.color.rgb = RGBColor(71, 85, 105)

    def add_section(heading_text: str, body_text: str):
        if not body_text:
            return
        hp = doc.add_paragraph()
        hp.paragraph_format.space_before = Pt(9)
        hp.paragraph_format.space_after = Pt(4)
        hp.paragraph_format.keep_with_next = True
        hr = hp.add_run(heading_text)
        hr.bold = True
        hr.font.size = Pt(11)
        hr.font.color.rgb = RGBColor(30, 58, 138)
        _add_docx_bottom_border(hp)

        for raw_line in body_text.splitlines():
            line = raw_line.strip()
            if not line:
                continue
            is_bullet = bool(re.match(r"^[•\-\*▪●]\s*", line))
            clean_line = re.sub(r"^[•\-\*▪●]\s*", "", line)
            bp = doc.add_paragraph()
            bp.paragraph_format.space_before = Pt(1)
            bp.paragraph_format.space_after = Pt(2.5)
            if is_bullet:
                bp.paragraph_format.left_indent = Inches(0.18)
                bp.add_run("•  " + clean_line)
            else:
                bp.add_run(clean_line)

    add_section("PROFESSIONAL SUMMARY", info["summary"])
    add_section("SKILLS", info["skills_text"])
    add_section("EXPERIENCE", info["experience"])
    add_section("PROJECTS", info["projects"])
    add_section("EDUCATION", info["education"])
    add_section("CERTIFICATIONS", info["certifications"])
    add_section("LANGUAGES", info["languages"])

    doc.save(str(out_path))


def _register_pdf_fonts() -> tuple[str, str]:
    reg_path = Path(r"C:\Windows\Fonts\arial.ttf")
    bold_path = Path(r"C:\Windows\Fonts\arialbd.ttf")
    if reg_path.exists() and bold_path.exists():
        try:
            if "AtsArial" not in pdfmetrics.getRegisteredFontNames():
                pdfmetrics.registerFont(TTFont("AtsArial", str(reg_path)))
            if "AtsArialBold" not in pdfmetrics.getRegisteredFontNames():
                pdfmetrics.registerFont(TTFont("AtsArialBold", str(bold_path)))
            return "AtsArial", "AtsArialBold"
        except Exception:
            pass
    return "Helvetica", "Helvetica-Bold"


def _write_pdf(info: dict, out_path: Path):
    font_reg, font_bold = _register_pdf_fonts()
    styles = getSampleStyleSheet()

    style_name = ParagraphStyle(
        "AtsName", parent=styles["Normal"], fontName=font_bold, fontSize=18, leading=22,
        textColor=colors.HexColor("#0f172a"), spaceAfter=2,
    )
    style_role = ParagraphStyle(
        "AtsRole", parent=styles["Normal"], fontName=font_bold, fontSize=11, leading=14,
        textColor=colors.HexColor("#1e3a8a"), spaceAfter=4,
    )
    style_contact = ParagraphStyle(
        "AtsContact", parent=styles["Normal"], fontName=font_reg, fontSize=9, leading=12.5,
        textColor=colors.HexColor("#475569"), spaceAfter=8,
    )
    style_sec = ParagraphStyle(
        "AtsSection", parent=styles["Normal"], fontName=font_bold, fontSize=10.5, leading=13,
        textColor=colors.HexColor("#1e3a8a"), spaceBefore=8, spaceAfter=2, keepWithNext=True,
    )
    style_body = ParagraphStyle(
        "AtsBody", parent=styles["Normal"], fontName=font_reg, fontSize=9.8, leading=13.5,
        textColor=colors.HexColor("#1e293b"), spaceAfter=2.5,
    )
    style_bullet = ParagraphStyle(
        "AtsBullet", parent=style_body, leftIndent=14, firstLineIndent=-10, spaceAfter=2.5,
    )

    doc = SimpleDocTemplate(
        str(out_path),
        pagesize=A4,
        topMargin=0.55 * inch,
        bottomMargin=0.55 * inch,
        leftMargin=0.6 * inch,
        rightMargin=0.6 * inch,
        title=f"{info['full_name']} - Resume",
    )

    story = [Paragraph(xml_escape(info["full_name"]), style_name)]
    if info["target_role"]:
        story.append(Paragraph(xml_escape(info["target_role"]), style_role))
    contact_parts = _build_contact_parts(info)
    if contact_parts:
        story.append(Paragraph(xml_escape("  |  ".join(contact_parts)), style_contact))

    def add_section(heading_text: str, body_text: str):
        if not body_text:
            return
        story.append(Paragraph(xml_escape(heading_text), style_sec))
        story.append(HRFlowable(width="100%", thickness=0.75, color=colors.HexColor("#1e3a8a"), spaceBefore=0, spaceAfter=4))
        for raw_line in body_text.splitlines():
            line = raw_line.strip()
            if not line:
                continue
            is_bullet = bool(re.match(r"^[•\-\*▪●]\s*", line))
            clean_line = re.sub(r"^[•\-\*▪●]\s*", "", line)
            if is_bullet:
                story.append(Paragraph("&bull;  " + xml_escape(clean_line), style_bullet))
            else:
                story.append(Paragraph(xml_escape(clean_line), style_body))
        story.append(Spacer(1, 3))

    add_section("PROFESSIONAL SUMMARY", info["summary"])
    add_section("SKILLS", info["skills_text"])
    add_section("EXPERIENCE", info["experience"])
    add_section("PROJECTS", info["projects"])
    add_section("EDUCATION", info["education"])
    add_section("CERTIFICATIONS", info["certifications"])
    add_section("LANGUAGES", info["languages"])

    doc.build(story)


def generate_ats_cv_file(data: dict, output_path: str, file_format: str = "pdf") -> dict:
    """Generate a single-column ATS-friendly PDF or DOCX resume and verify ATS readiness."""
    info = _normalize_sections(data)
    if not info["email"] or not info["skills_text"] or not (info["experience"] or info["projects"]) or not info["education"]:
        return {
            "success": False,
            "error": "برجاء استكمال الحقول الأساسية المطلوبة (الاسم، البريد، المهارات، التعليم، والخبرات أو المشاريع).",
        }

    fmt = (file_format or "pdf").lower().strip()
    if fmt not in ("pdf", "docx"):
        fmt = "pdf"

    out_path = Path(output_path)
    out_path.parent.mkdir(parents=True, exist_ok=True)

    if fmt == "docx":
        _write_docx(info, out_path)
    else:
        _write_pdf(info, out_path)

    ats_report = engine.validate_cv_document(str(out_path), require_ats=False)
    return {
        "success": True,
        "file_path": str(out_path),
        "format": fmt,
        "ats_report": ats_report,
    }
