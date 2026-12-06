"""
El-3awatleya - Train & Export Candidate Market Segmentation Model
Matches Candidate_Market_Segmentation.ipynb exact pipeline using local Training Data.
"""

from pathlib import Path
import pandas as pd
import numpy as np
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.decomposition import TruncatedSVD
from sklearn.preprocessing import normalize
from sklearn.cluster import KMeans
from sklearn.metrics import silhouette_score
from scipy.sparse import hstack
import joblib

RANDOM_STATE = 42
K = 10

ML_DIR = Path(__file__).resolve().parent
BASE_DIR = ML_DIR.parent
TRAIN_PATH = ML_DIR / "data" / "train.csv"
EVAL_PATH = ML_DIR / "data" / "eval.csv"
OUT_DIR = ML_DIR / "models"
OUT_DIR.mkdir(parents=True, exist_ok=True)

CLUSTER_NAMES = {
    0: "General Skills & Administrative Support",
    1: "Business & Management",
    2: "Sales & Customer Service",
    3: "Engineering & Manufacturing",
    4: "IT & Technical Support",
    5: "Accounting & Finance",
    6: "Culinary & Food Service",
    7: "Marketing & Public Relations",
    8: "Design & Creative Arts",
    9: "Human Resources",
}

CLUSTER_NAMES_AR = {
    0: "المهارات العامة والدعم الإداري",
    1: "الأعمال والإدارة التنفيذية",
    2: "المبيعات وخدمة العملاء",
    3: "الهندسة والتصنيع",
    4: "تقنية المعلومات والدعم الفني",
    5: "المحاسبة والمالية",
    6: "فنون الطهي والضيافة",
    7: "التسويق والعلاقات العامة",
    8: "التصميم والفنون الإبداعية",
    9: "الموارد البشرية",
}

CLUSTER_DESCRIPTIONS = {
    0: "Candidates with general and diverse skills across multiple fields.",
    1: "Candidates focused on business development, management, and finance.",
    2: "Candidates with sales, customer service, and operational experience.",
    3: "Candidates specialized in engineering and manufacturing.",
    4: "Candidates specialized in information technology and technical support.",
    5: "Candidates specialized in accounting and finance.",
    6: "Candidates specialized in culinary arts and food service.",
    7: "Candidates focused on marketing, public relations, and digital media.",
    8: "Candidates specialized in design and creative arts.",
    9: "Candidates specialized in human resources and employee management.",
}

CLUSTER_DESCRIPTIONS_AR = {
    0: "مرشحون بمهارات عامة ومتنوعة في الدعم الإداري والعمليات المكتبية.",
    1: "مرشحون متخصصون في تطوير الأعمال، الإدارة، وإدارة المشاريع.",
    2: "مرشحون ذوو خبرة في المبيعات، خدمة العملاء، والتعامل المباشر.",
    3: "مرشحون متخصصون في المجالات الهندسية والإنتاج والتصنيع.",
    4: "مرشحون متخصصون في البرمجة، تقنية المعلومات، والدعم الفني.",
    5: "مرشحون متخصصون في المحاسبة، التدقيق، والتحليل المالي.",
    6: "مرشحون متخصصون في خدمات الضيافة وفنون الطهي.",
    7: "مرشحون متخصصون في التسويق الرقمي، العلاقات العامة، والإعلام.",
    8: "مرشحون متخصصون في التصميم الجرافيكي، واجهات الاستخدام، والفنون الإبداعية.",
    9: "مرشحون متخصصون في الموارد البشرية، التوظيف، وإدارة شؤون الموظفين.",
}


def train():
    if not TRAIN_PATH.exists():
        raise FileNotFoundError(f"Training data not found at {TRAIN_PATH}")

    train_df = pd.read_csv(TRAIN_PATH)
    train_df = train_df.drop_duplicates(subset="id", keep="first").reset_index(drop=True)

    features = ["skills", "education", "experience"]
    for col in features:
        train_df[col] = train_df[col].fillna("").astype(str)

    X = train_df[features].copy()

    tfidf_vectorizers = {}
    X_tfidf = {}
    for col in features:
        vec = TfidfVectorizer(stop_words="english")
        X_tfidf[col] = vec.fit_transform(X[col])
        tfidf_vectorizers[col] = vec

    X_combined = hstack([X_tfidf[col] for col in features]).tocsr()

    svd = TruncatedSVD(n_components=300, random_state=RANDOM_STATE)
    X_reduced = svd.fit_transform(X_combined)
    X_normalized = normalize(X_reduced)

    kmeans = KMeans(n_clusters=K, random_state=RANDOM_STATE, n_init=10)
    labels = kmeans.fit_predict(X_normalized)

    sil = float(
        silhouette_score(
            X_normalized,
            labels,
            sample_size=min(1000, len(labels)),
            random_state=RANDOM_STATE,
        )
    )

    counts = pd.Series(labels).value_counts().sort_index()
    profiles = pd.DataFrame({
        "cluster_id": counts.index,
        "candidates_count": counts.values,
        "percentage": (counts.values / len(labels) * 100).round(2),
    })
    profiles["cluster_name"] = profiles["cluster_id"].map(CLUSTER_NAMES)
    profiles["cluster_name_ar"] = profiles["cluster_id"].map(CLUSTER_NAMES_AR)
    profiles["description"] = profiles["cluster_id"].map(CLUSTER_DESCRIPTIONS)
    profiles["description_ar"] = profiles["cluster_id"].map(CLUSTER_DESCRIPTIONS_AR)

    model_bundle = {
        "tfidf_vectorizers": tfidf_vectorizers,
        "svd": svd,
        "kmeans": kmeans,
        "features": features,
        "cluster_names": CLUSTER_NAMES,
        "cluster_names_ar": CLUSTER_NAMES_AR,
        "cluster_descriptions": CLUSTER_DESCRIPTIONS,
        "cluster_descriptions_ar": CLUSTER_DESCRIPTIONS_AR,
        "silhouette_score": round(sil, 4),
        "random_state": RANDOM_STATE,
    }

    model_path = OUT_DIR / "candidate_segmentation_model.joblib"
    joblib.dump(model_bundle, model_path)
    profiles.to_csv(OUT_DIR / "cluster_profiles.csv", index=False)

    print(f"Model saved to: {model_path}")
    print(f"Training rows: {len(train_df)}, K={K}, Silhouette={sil:.4f}")


if __name__ == "__main__":
    train()
