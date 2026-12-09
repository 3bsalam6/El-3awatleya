"""
El-3awatleya - Unified FastAPI ML Service (port 5000)
Run: python -m uvicorn api:app --host 127.0.0.1 --port 5000
"""

from typing import Optional
from fastapi import FastAPI
from pydantic import BaseModel
import engine
import cv_builder

app = FastAPI(title="El-3awatleya ML Service", version="1.0.0")


class FakeJobRequest(BaseModel):
    title: Optional[str] = None
    company_profile: Optional[str] = None
    description: Optional[str] = None
    requirements: Optional[str] = None
    benefits: Optional[str] = None
    location: Optional[str] = None
    department: Optional[str] = None
    employment_type: Optional[str] = None
    required_experience: Optional[str] = None
    required_education: Optional[str] = None
    industry: Optional[str] = None
    function: Optional[str] = None
    salary_range: Optional[str] = None
    telecommuting: int = 0
    has_company_logo: int = 0
    has_questions: int = 0


class CandidateSegmentRequest(BaseModel):
    skills: str = ""
    education: str = ""
    experience: str = ""
    cv_file_path: Optional[str] = None


class ValidateCVRequest(BaseModel):
    cv_file_path: str
    require_ats: bool = False


class EvaluateEnhanceCVRequest(BaseModel):
    cv_file_path: str
    target_role: str = ""
    job_description: str = ""
    job_requirements: str = ""
    job_skills: str = ""
    user_message: str = ""
    is_custom_role: bool = False
    require_ats: bool = False

####################################
class SkillSuggestionRequest(BaseModel):
    current_skills: list[str] = []
    top_n: int = 8


class SalaryEstimateRequest(BaseModel):
    job_title: str = ""
    skills: list[str] | str = []
    experience_level: Optional[str] = None
    years_experience: Optional[int] = None
    education: Optional[str] = None
    state: Optional[str] = None
    country: str = "United States"
    work_model: Optional[str] = None
    job_type: Optional[str] = None
    employment_type: Optional[str] = None


class ParseCVRequest(BaseModel):
    cv_file_path: str


class GenerateCVRequest(BaseModel):
    data: dict = {}
    output_path: str
    file_format: str = "pdf"


class RankApplicantsRequest(BaseModel):
    job: dict = {}
    applicants: list[dict] = []


@app.on_event("startup")
def warm_models():
    engine.get_fake_job_components()
    engine.get_segmentation_bundle()
    engine.get_matcher_bundle()
    engine.get_skill_rules_bundle()
    engine.get_salary_bundle()
    engine.get_hiring_match_bundle()


@app.get("/health")
def health():
    return {
        "status": "ok",
        "models": [
            "fake_job_detection_svm",
            "candidate_market_segmentation_kmeans",
            "cv_job_matcher_enhancer",
            "skill_cooccurrence_mining",
            "salary_estimator_lightgbm",
            "hiring_match_ranker_rf",
        ],
    }


@app.post("/predict/fake-job")
def predict_fake_job(req: FakeJobRequest):
    return engine.predict_fake_job(req.model_dump())


@app.post("/predict/candidate-segment")
def predict_candidate_segment(req: CandidateSegmentRequest):
    return engine.predict_candidate_segment(
        skills=req.skills,
        education=req.education,
        experience=req.experience,
        cv_file_path=req.cv_file_path,
    )

######################
@app.post("/predict/skill-suggestions")
def predict_skill_suggestions(req: SkillSuggestionRequest):
    return engine.suggest_related_skills(req.current_skills, req.top_n)


@app.post("/predict/salary")
def predict_salary_endpoint(req: SalaryEstimateRequest):
    return engine.estimate_salary(req.model_dump())


@app.post("/cv/parse")
def parse_cv_endpoint(req: ParseCVRequest):
    return cv_builder.parse_cv_to_fields(req.cv_file_path)


@app.post("/cv/generate")
def generate_cv_endpoint(req: GenerateCVRequest):
    return cv_builder.generate_ats_cv_file(req.data, req.output_path, req.file_format)

@app.post("/validate/cv")
def validate_cv(req: ValidateCVRequest):
    return engine.validate_cv_document(
        cv_file_path=req.cv_file_path,
        require_ats=req.require_ats,
    )


@app.post("/evaluate/cv-job")
def evaluate_cv_job(req: EvaluateEnhanceCVRequest):
    return engine.evaluate_and_enhance_cv(
        cv_file_path=req.cv_file_path,
        target_role=req.target_role,
        job_description=req.job_description,
        job_requirements=req.job_requirements,
        job_skills=req.job_skills,
        user_message=req.user_message,
        is_custom_role=req.is_custom_role,
        require_ats=req.require_ats,
    )


@app.get("/segmentation/profiles")
def segmentation_profiles():
    return engine.get_cluster_profiles()


@app.post("/predict/rank-applicants")
def rank_applicants_endpoint(req: RankApplicantsRequest):
    return engine.rank_applicants_for_job(req.job, req.applicants)
