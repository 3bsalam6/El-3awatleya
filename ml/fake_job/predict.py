from pathlib import Path
import joblib
import pandas as pd
from scipy.sparse import hstack, csr_matrix

BASE_DIR = Path(__file__).resolve().parent
MODEL_DIR = BASE_DIR / "model"

def load_model_components():
    return {
        "model": joblib.load(MODEL_DIR / "svm_model.pkl"),
        "vectorizers": joblib.load(MODEL_DIR / "text_vectorizers.pkl"),
        "encoder": joblib.load(MODEL_DIR / "categorical_encoder.pkl"),
        "scaler": joblib.load(MODEL_DIR / "numerical_scaler.pkl"),
        "config": joblib.load(MODEL_DIR / "model_config.pkl"),
    }

def predict_job(job_data, components=None):
    """Predict Genuine/Fraudulent for one raw job-posting dictionary."""
    if components is None:
        components = load_model_components()

    config = components["config"]
    required_columns = (
        config["text_features"]
        + config["categorical_features"]
        + ["salary_range"]
        + [c for c in config["binary_features"]
           if c != "salary_range_available"]
    )
    missing = [c for c in required_columns if c not in job_data]
    if missing:
        raise ValueError(f"Missing required input columns: {missing}")

    job_df = pd.DataFrame([job_data])

    for feature in config["text_features"]:
        job_df[f"{feature}_length"] = (
            job_df[feature].fillna("").astype(str).str.len()
        )

    job_df["salary_range_available"] = (
        job_df["salary_range"].notna().astype(int)
    )

    text_matrices = []
    for feature in config["text_features"]:
        text_data = job_df[feature].fillna("").astype(str)
        text_matrices.append(
            components["vectorizers"][feature].transform(text_data)
        )
    X_text = hstack(text_matrices).tocsr()

    X_cat = components["encoder"].transform(
        job_df[config["categorical_features"]].fillna("Missing").astype(str)
    )
    X_num = components["scaler"].transform(
        job_df[config["numerical_features"]]
    )
    X_bin = csr_matrix(
        job_df[config["binary_features"]].astype(float).to_numpy()
    )
    X_final = hstack([X_text, X_cat, X_num, X_bin]).tocsr()

    score = float(components["model"].decision_function(X_final)[0])
    threshold = float(config["selected_threshold"])
    return {
        "prediction": "Fraudulent" if score >= threshold else "Genuine",
        "decision_score": round(score, 4),
        "threshold": threshold,
    }
