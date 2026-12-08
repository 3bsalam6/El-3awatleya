"""Feature engineering + inference helpers for the el3watlya salary estimator.

The same code is used for training (inside the notebook) and for serving
predictions from the website backend, so the model never sees different
feature logic in production than it saw in training.
"""
import json
import re

import numpy as np
import pandas as pd

# ----------------------------------------------------------------------------
# Constants
# ----------------------------------------------------------------------------
HOURS_PER_YEAR = 2080          # 40 h x 52 weeks
UNIT_TO_ANNUAL = {"year": 1, "hour": HOURS_PER_YEAR, "month": 12}

RATE_UNIT_MAP = {
    "year": "year", "yearly": "year", "annual": "year", "annually": "year",
    "per annum": "year", "annum": "year", "yr": "year", "p.a.": "year",
    "hour": "hour", "hourly": "hour", "hr": "hour",
    "month": "month", "monthly": "month",
}

US_STATES = {
    "alabama": "AL", "alaska": "AK", "arizona": "AZ", "arkansas": "AR", "california": "CA",
    "colorado": "CO", "connecticut": "CT", "delaware": "DE", "florida": "FL", "georgia": "GA",
    "hawaii": "HI", "idaho": "ID", "illinois": "IL", "indiana": "IN", "iowa": "IA",
    "kansas": "KS", "kentucky": "KY", "louisiana": "LA", "maine": "ME", "maryland": "MD",
    "massachusetts": "MA", "michigan": "MI", "minnesota": "MN", "mississippi": "MS",
    "missouri": "MO", "montana": "MT", "nebraska": "NE", "nevada": "NV", "new hampshire": "NH",
    "new jersey": "NJ", "new mexico": "NM", "new york": "NY", "north carolina": "NC",
    "north dakota": "ND", "ohio": "OH", "oklahoma": "OK", "oregon": "OR", "pennsylvania": "PA",
    "rhode island": "RI", "south carolina": "SC", "south dakota": "SD", "tennessee": "TN",
    "texas": "TX", "utah": "UT", "vermont": "VT", "virginia": "VA", "washington": "WA",
    "west virginia": "WV", "wisconsin": "WI", "wyoming": "WY", "district of columbia": "DC",
}
STATE_CODES = set(US_STATES.values())

LEVEL_MAP = {
    "intern": "entry", "internship": "entry", "junior": "entry", "entry": "entry", "1-4": "entry",
    "mid": "mid", "mid-level": "mid", "3": "mid", "3 years": "mid", "3-5": "mid", "3-5 years": "mid",
    "senior": "senior", "5-7": "senior",
    "lead": "lead", "staff": "lead", "principal": "lead",
    "director": "director", "vp": "executive", "executive": "executive",
}

TITLE_KEYWORDS = {
    "kw_senior": r"\b(?:senior|sr)\b",
    "kw_junior": r"\b(?:junior|jr|associate|entry|assistant)\b",
    "kw_lead": r"\b(?:lead|principal|staff)\b",
    "kw_manager": r"\bmanager\b",
    "kw_director": r"\b(?:director|head)\b",
    "kw_exec": r"\b(?:vp|vice president|chief|cto|ceo|cfo|coo)\b",
    "kw_intern": r"\bintern(?:ship)?\b",
    "kw_engineer": r"\bengineer\b",
    "kw_physician": r"\b(?:physician|surgeon|md|doctor|anesthesiolog\w*|radiolog\w*|psychiatr\w*|cardiolog\w*)\b",
    "kw_nurse": r"\b(?:nurse|rn|lpn|nursing)\b",
}

EDU_RANK = [("phd", 5), ("doctor", 5), ("master", 4), ("bachelor", 3), ("associate", 2), ("high school", 1), ("ged", 1)]

CATEGORICAL = ["country_c", "state", "level", "emp", "work_model"]
NUMERIC = ["n_skills", "min_years", "edu"] + list(TITLE_KEYWORDS)
TEXT_TITLE = "title_clean"
TEXT_SKILLS = "skills_text"
FEATURES = CATEGORICAL + NUMERIC + [TEXT_TITLE, TEXT_SKILLS]


# ----------------------------------------------------------------------------
# Salary target
# ----------------------------------------------------------------------------
def build_annual_salary(df: pd.DataFrame) -> pd.DataFrame:
    """Keep valid USD salary rows and convert them to an annual midpoint."""
    out = df[
        (df["salary_currency"] == "USD")
        & df["salary_min"].notna() & df["salary_max"].notna()
        & (df["salary_min"] > 0) & (df["salary_max"] >= df["salary_min"])
    ].copy()
    out["unit"] = out["salary_rate_unit"].str.lower().str.strip().map(RATE_UNIT_MAP)
    out = out[out["unit"].notna()].copy()
    out["salary_midpoint"] = (out["salary_min"] + out["salary_max"]) / 2
    out["salary_annual"] = out["salary_midpoint"] * out["unit"].map(UNIT_TO_ANNUAL)
    return out


# ----------------------------------------------------------------------------
# Cleaning helpers
# ----------------------------------------------------------------------------
def clean_title(row) -> str:
    """Use normalized_title unless it is junk (e.g. 'Full-time'); lowercase, strip codes/punctuation."""
    t = row.get("normalized_title")
    if pd.isna(t) or str(t).strip().lower() in {"full-time", "part-time", "full time", "part time", "contract"}:
        t = row.get("title")
    t = str(t).lower()
    t = re.sub(r"\(.*?\)", " ", t)
    t = re.sub(r"[^a-z+# ]", " ", t)
    return re.sub(r"\s+", " ", t).strip()


def normalize_country(x) -> str:
    if pd.isna(x):
        return "Unknown"
    x = str(x).strip().lower()
    if x in {"usa", "us", "united states", "united states of america", "u.s.", "u.s.a."}:
        return "US"
    if x in {"canada", "can", "ca"}:
        return "Canada"
    return "Other"


def extract_state(row) -> str:
    if row["country_c"] != "US" or pd.isna(row.get("location_resolved")):
        return "Unknown"
    parts = [p.strip() for p in str(row["location_resolved"]).split(",")]
    if len(parts) < 3:
        return "Unknown"
    s = parts[1]
    if s.upper() in STATE_CODES:
        return s.upper()
    return US_STATES.get(s.lower(), "Unknown")


def normalize_level(x):
    if pd.isna(x):
        return np.nan
    return LEVEL_MAP.get(str(x).lower().strip(), np.nan)


def parse_skills(x) -> list:
    if isinstance(x, (list, tuple, np.ndarray)):
        return [str(s).strip().lower() for s in x]
    if pd.isna(x):
        return []
    try:
        return [str(s).strip().lower() for s in json.loads(x)]
    except (ValueError, TypeError):
        return [s.strip().lower() for s in str(x).split(",") if s.strip()]


def extract_min_years(x) -> float:
    """Largest 'N+ years' / 'N-M years' number mentioned in the qualifications text."""
    if pd.isna(x):
        return np.nan
    m = re.findall(r"(\d{1,2})\s*\+?\s*(?:-\s*\d{1,2}\s*)?years?", str(x).lower())
    return float(min(max(map(int, m)), 20)) if m else np.nan


def edu_rank(x) -> int:
    if pd.isna(x):
        return 0
    x = str(x).lower()
    for key, rank in EDU_RANK:
        if key in x:
            return rank
    return 0


# ----------------------------------------------------------------------------
# Feature engineering (training AND inference)
# ----------------------------------------------------------------------------
def build_features(df: pd.DataFrame, state_whitelist=None) -> pd.DataFrame:
    """Turn raw job-posting style columns into the model's feature table."""
    f = pd.DataFrame(index=df.index)
    raw = df.reset_index(drop=True)

    f[TEXT_TITLE] = raw.apply(clean_title, axis=1).values
    # fall back to the last token of location_resolved when `country` is missing
    loc_country = raw["location_resolved"].map(
        lambda x: str(x).split(",")[-1].strip() if pd.notna(x) and str(x).strip() else np.nan
    )
    f["country_c"] = raw["country"].fillna(loc_country).map(normalize_country).values
    tmp = raw.assign(country_c=f["country_c"].values)
    f["state"] = tmp.apply(extract_state, axis=1).values
    if state_whitelist is not None:
        f["state"] = f["state"].where(f["state"].isin(state_whitelist), "Other")

    lvl = raw["experience_level"].map(normalize_level)
    f["level"] = lvl.fillna(raw["job_level_normalized"].map(normalize_level)).fillna("unknown").values

    f["emp"] = np.where(raw["employment_type"].fillna("").astype(str).str.lower().str.contains("part"), "part-time", "full-time")
    f["work_model"] = (raw["work_model"].fillna("unknown").astype(str).str.lower().str.strip()
                       .replace({"on_site": "on-site", "onsite": "on-site"}).values)

    skills = raw["skills_required"].map(parse_skills)
    f["n_skills"] = skills.map(len).values
    f[TEXT_SKILLS] = skills.map(" | ".join).values

    f["min_years"] = raw["minimum_qualifications"].map(extract_min_years).values
    f["edu"] = raw["education_level"].map(edu_rank).values
    for name, pattern in TITLE_KEYWORDS.items():
        f[name] = f[TEXT_TITLE].astype(str).str.contains(pattern, regex=True).astype(int)
    return f[FEATURES]


# ----------------------------------------------------------------------------
# Inference (used by the website)
# ----------------------------------------------------------------------------
def predict_salary(bundle: dict, job_title: str, skills=None, experience_level=None,
                   years_experience=None, education=None, state=None, country="United States",
                   work_model=None, employment_type="Full-time") -> dict:
    """Estimate the average annual salary (USD) for one job.

    bundle : dict loaded with joblib from salary_model.joblib
    state  : 2-letter US state code or full name (optional)
    """
    loc = None
    if state:
        s = US_STATES.get(str(state).lower(), str(state).upper())
        loc = f"City,{s},{country}"
    row = pd.DataFrame([{
        "title": job_title,
        "normalized_title": job_title,
        "country": country,
        "location_resolved": loc,
        "experience_level": experience_level,
        "job_level_normalized": None,
        "employment_type": employment_type,
        "work_model": work_model,
        "skills_required": json.dumps(list(skills)) if skills else None,
        "minimum_qualifications": json.dumps([f"{int(years_experience)}+ years of experience"]) if years_experience is not None else None,
        "education_level": education,
    }])
    X = build_features(row, state_whitelist=bundle["state_whitelist"])
    log_pred = float(bundle["model"].predict(X)[0])
    point = float(np.expm1(log_pred))
    lo = float(np.expm1(log_pred + bundle["residual_q10"]))
    hi = float(np.expm1(log_pred + bundle["residual_q90"]))
    return {
        "estimated_annual_salary_usd": round(point, -2),
        "range_low_usd": round(lo, -2),
        "range_high_usd": round(hi, -2),
        "estimated_hourly_usd": round(point / HOURS_PER_YEAR, 2),
    }
