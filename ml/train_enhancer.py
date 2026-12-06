"""
El-3awatleya - Train & Export CV-to-Job Matcher & Enhancement Model
Builds ml/models/cv_job_matcher_model.joblib using Training Data/train.csv:
  1. Supervised LogisticRegression Role/Category Suitability Classifier
  2. TF-IDF Cosine Similarity Vectorizer + Compact Normalized Training Index
  3. Per-Category Skill & Keyword Profiler mined from real resumes
"""

from pathlib import Path
from collections import Counter
import re
import pandas as pd
import numpy as np
from sklearn.model_selection import train_test_split
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import accuracy_score
import joblib

RANDOM_STATE = 42
ML_DIR = Path(__file__).resolve().parent
BASE_DIR = ML_DIR.parent
TRAIN_PATH = ML_DIR / "data" / "train.csv"
OUT_DIR = ML_DIR / "models"
OUT_DIR.mkdir(parents=True, exist_ok=True)


def extract_clean_skill_tokens(skills_series: pd.Series, top_n: int = 25) -> list[str]:
    counter: Counter[str] = Counter()
    for item in skills_series.dropna().astype(str):
        for part in re.split(r"[,;\n•|]+", item):
            tok = re.sub(r"\s+", " ", part.strip())
            if 2 <= len(tok) <= 45 and not tok.isdigit():
                counter[tok] += 1
    return [k for k, _ in counter.most_common(top_n)]


def train():
    if not TRAIN_PATH.exists():
        raise FileNotFoundError(f"Training dataset not found: {TRAIN_PATH}")

    df = pd.read_csv(TRAIN_PATH)
    df = df.drop_duplicates(subset="id", keep="first").reset_index(drop=True)

    for col in ["category", "skills", "education", "experience", "text"]:
        df[col] = df[col].fillna("").astype(str)

    # Combined clean CV text representation
    df["combined_text"] = (
        df["skills"] + " " + df["experience"] + " " + df["education"] + " " + df["text"].str.slice(0, 3000)
    ).str.strip()

    X_train, X_val, y_train, y_val = train_test_split(
        df["combined_text"],
        df["category"],
        test_size=0.2,
        random_state=RANDOM_STATE,
        stratify=df["category"],
    )

    clf_vectorizer = TfidfVectorizer(stop_words="english", ngram_range=(1, 2), max_features=12000, sublinear_tf=True)
    X_train_vec = clf_vectorizer.fit_transform(X_train)
    X_val_vec = clf_vectorizer.transform(X_val)

    clf = LogisticRegression(max_iter=1000, class_weight="balanced", random_state=RANDOM_STATE)
    clf.fit(X_train_vec, y_train)
    val_acc = float(accuracy_score(y_val, clf.predict(X_val_vec)))

    # Refit final classifier & similarity vectorizer on all training rows
    final_vectorizer = TfidfVectorizer(stop_words="english", ngram_range=(1, 2), max_features=12000, sublinear_tf=True)
    X_all_vec = final_vectorizer.fit_transform(df["combined_text"])

    final_clf = LogisticRegression(max_iter=1000, class_weight="balanced", random_state=RANDOM_STATE)
    final_clf.fit(X_all_vec, df["category"])

    # Lightweight index for semantic job-title -> top matching skills fallback
    sim_vectorizer = TfidfVectorizer(stop_words="english", ngram_range=(1, 2), max_features=8000, sublinear_tf=True)
    role_corpus = (df["category"].str.replace("-", " ") + " " + df["experience"] + " " + df["skills"]).str.strip()
    role_matrix = sim_vectorizer.fit_transform(role_corpus)

    category_skills = {}
    for cat, grp in df.groupby("category"):
        category_skills[str(cat)] = extract_clean_skill_tokens(grp["skills"], top_n=25)

    bundle = {
        "clf_vectorizer": final_vectorizer,
        "classifier": final_clf,
        "sim_vectorizer": sim_vectorizer,
        "role_matrix": role_matrix,
        "role_records": df[["category", "skills", "experience"]].to_dict(orient="records"),
        "category_skills": category_skills,
        "validation_accuracy": round(val_acc, 4),
        "n_categories": int(df["category"].nunique()),
        "n_samples": int(len(df)),
    }

    out_path = OUT_DIR / "cv_job_matcher_model.joblib"
    joblib.dump(bundle, out_path, compress=3)
    print(f"Saved CV-Job Matcher model: {out_path}")
    print(f"Samples: {len(df)}, Categories: {df['category'].nunique()}, Validation Accuracy: {val_acc:.4f}")


if __name__ == "__main__":
    train()
