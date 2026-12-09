"""
El-3awatleya - Train & Export Hiring Match Ranking Model
Follows ml/notebooks/hiring_match.ipynb using ml/data/cv.csv, job.csv, and matches.csv.
Produces ml/models/hiring_match_model.joblib for Employer Applicant Ranking (0-100% match probability).
"""

import ast
from pathlib import Path
import numpy as np
import pandas as pd
from sklearn.compose import ColumnTransformer
from sklearn.ensemble import RandomForestClassifier
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import accuracy_score, roc_auc_score
from sklearn.model_selection import train_test_split
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import OneHotEncoder, StandardScaler
import joblib

RANDOM_STATE = 42
ML_DIR = Path(__file__).resolve().parent
DATA_DIR = ML_DIR / "data"
OUT_DIR = ML_DIR / "models"
OUT_DIR.mkdir(parents=True, exist_ok=True)


def parse_skills_set(raw_val) -> set[str]:
    if not isinstance(raw_val, str) or not raw_val.strip():
        return set()
    try:
        items = ast.literal_eval(raw_val)
        if isinstance(items, (list, tuple, set)):
            return {str(x).strip().lower() for x in items if str(x).strip()}
    except Exception:
        pass
    return {s.strip().lower() for s in raw_val.split(",") if s.strip()}


def compute_match_ratio(cv_skills_raw, job_skills_raw) -> float:
    cv_sk = parse_skills_set(cv_skills_raw)
    job_sk = parse_skills_set(job_skills_raw)
    if not cv_sk or not job_sk:
        return 0.0
    return float(len(cv_sk.intersection(job_sk)) / len(job_sk))


def train():
    cv_path = DATA_DIR / "cv.csv"
    job_path = DATA_DIR / "job.csv"
    matches_path = DATA_DIR / "matches.csv"

    for p in (cv_path, job_path, matches_path):
        if not p.exists():
            raise FileNotFoundError(f"Required training dataset missing: {p}")

    print("Loading datasets from ml/data/ ...")
    df_cv = pd.read_csv(cv_path)
    df_job = pd.read_csv(job_path)
    df_matches = pd.read_csv(matches_path)

    # Merge exact relational columns used by hiring_match.ipynb
    df = df_matches[["candidate_id", "job_id", "final_score"]].merge(
        df_cv[["candidate_id", "years_experience", "inferred_category", "clean_skills", "resume_text"]],
        how="left",
        on="candidate_id",
    ).merge(
        df_job[["job_id", "job_title", "category", "years_required", "clean_skills"]],
        how="left",
        on="job_id",
        suffixes=("_cv", "_job"),
    )

    df["target"] = (df["final_score"] >= 0.60).astype(int)
    df["years_experience"] = pd.to_numeric(df["years_experience"], errors="coerce").fillna(0).astype(float)
    df["years_required"] = pd.to_numeric(df["years_required"], errors="coerce").fillna(0).astype(float)
    df["inferred_category"] = df["inferred_category"].fillna("UNKNOWN").astype(str)
    df["category"] = df["category"].fillna("INFORMATION-TECHNOLOGY").astype(str)

    # Compute skills_match_ratio & derived features (same logic as notebook)
    df["skills_match_ratio"] = [
        compute_match_ratio(cv_s, job_s)
        for cv_s, job_s in zip(df["clean_skills_cv"], df["clean_skills_job"])
    ]
    df["experience_gap"] = df["years_experience"] - df["years_required"]
    df["category_match"] = (df["inferred_category"] == df["category"]).astype(int)

    # Clip IQR bounds on experience columns (matching cell 26 of hiring_match.ipynb)
    exp_bounds = {}
    for col in ["years_experience", "years_required", "experience_gap"]:
        q1 = float(df[col].quantile(0.25))
        q3 = float(df[col].quantile(0.75))
        iqr = q3 - q1
        low = q1 - 1.5 * iqr
        high = q3 + 1.5 * iqr
        exp_bounds[col] = (low, high)
        df[col] = df[col].clip(lower=low, upper=high)

    categorical_features = ["inferred_category", "category"]
    numerical_features = [
        "years_experience",
        "years_required",
        "skills_match_ratio",
        "experience_gap",
        "category_match",
    ]
    features = categorical_features + numerical_features

    X = df[features].copy()
    y = df["target"]

    X_train, X_test, y_train, y_test = train_test_split(
        X, y, test_size=0.2, random_state=RANDOM_STATE, stratify=y
    )

    preprocessor = ColumnTransformer(
        transformers=[
            ("num", StandardScaler(), numerical_features),
            ("cat", OneHotEncoder(handle_unknown="ignore", sparse_output=False), categorical_features),
        ]
    )

    rf = RandomForestClassifier(
        n_estimators=200,
        max_depth=20,
        max_features=0.8,
        min_samples_split=10,
        min_samples_leaf=1,
        class_weight="balanced",
        random_state=RANDOM_STATE,
        n_jobs=-1,
    )

    pipeline = Pipeline([
        ("prep", preprocessor),
        ("clf", rf),
    ])

    print("Training RandomForestClassifier pipeline ...")
    pipeline.fit(X_train, y_train)

    y_pred = pipeline.predict(X_test)
    y_prob = pipeline.predict_proba(X_test)[:, 1]
    test_acc = float(accuracy_score(y_test, y_pred))
    test_auc = float(roc_auc_score(y_test, y_prob))
    print(f"Validation -> Accuracy: {test_acc:.4f}, ROC-AUC: {test_auc:.4f}")

    # Refit on full dataset for production scoring
    pipeline.fit(X, y)

    # Train lightweight helper domain classifier to map free-text job/CV into the 5 categories
    cat_texts = pd.concat([
        df_job["job_title"].fillna("") + " " + df_job["clean_skills"].fillna(""),
        df_cv[df_cv["inferred_category"] != "UNKNOWN"]["resume_text"].fillna("").str.slice(0, 1200),
    ], ignore_index=True)
    cat_labels = pd.concat([
        df_job["category"].fillna("INFORMATION-TECHNOLOGY"),
        df_cv[df_cv["inferred_category"] != "UNKNOWN"]["inferred_category"],
    ], ignore_index=True)

    domain_clf = Pipeline([
        ("tfidf", TfidfVectorizer(stop_words="english", ngram_range=(1, 2), max_features=4000, sublinear_tf=True)),
        ("logreg", LogisticRegression(max_iter=500, class_weight="balanced", random_state=RANDOM_STATE)),
    ])
    domain_clf.fit(cat_texts, cat_labels)

    bundle = {
        "pipeline": pipeline,
        "domain_classifier": domain_clf,
        "exp_bounds": exp_bounds,
        "categorical_features": categorical_features,
        "numerical_features": numerical_features,
        "categories": sorted(df_job["category"].dropna().unique().tolist()),
        "test_accuracy": round(test_acc, 4),
        "test_roc_auc": round(test_auc, 4),
        "n_samples": int(len(df)),
    }

    out_path = OUT_DIR / "hiring_match_model.joblib"
    joblib.dump(bundle, out_path, compress=3)
    print(f"Saved hiring match model to: {out_path} ({out_path.stat().st_size / 1024:.1f} KB)")


if __name__ == "__main__":
    train()
