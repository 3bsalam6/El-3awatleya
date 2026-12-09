"""
El-3awatleya - CLI Inference Fallback
Used automatically by PHP MLService when the FastAPI daemon is not running.
Reads JSON from stdin: {"task": "fake_job" | "candidate_segment" | "profiles", "payload": {...}}
"""

import json
import sys
import engine
import cv_builder


def main():
    raw = sys.stdin.read()
    try:
        req = json.loads(raw) if raw.strip() else {}
        task = req.get("task")
        payload = req.get("payload", {})

        if task == "fake_job":
            res = engine.predict_fake_job(payload)
        elif task == "candidate_segment":
            res = engine.predict_candidate_segment(
                skills=payload.get("skills", ""),
                education=payload.get("education", ""),
                experience=payload.get("experience", ""),
                cv_file_path=payload.get("cv_file_path"),
            )
        elif task == "validate_cv":
            res = engine.validate_cv_document(
                cv_file_path=payload.get("cv_file_path"),
                require_ats=bool(payload.get("require_ats", False)),
            )
        elif task == "evaluate_cv_job":
            res = engine.evaluate_and_enhance_cv(
                cv_file_path=payload.get("cv_file_path"),
                target_role=payload.get("target_role", ""),
                job_description=payload.get("job_description", ""),
                job_requirements=payload.get("job_requirements", ""),
                job_skills=payload.get("job_skills", ""),
                user_message=payload.get("user_message", ""),
                is_custom_role=bool(payload.get("is_custom_role", False)),
                require_ats=bool(payload.get("require_ats", False)),
            )
        elif task == "skill_suggestions":
            res = engine.suggest_related_skills(
                current_skills=payload.get("current_skills", []),
                top_n=int(payload.get("top_n", 8)),
            )
        elif task == "estimate_salary":
            res = engine.estimate_salary(payload)
        elif task == "parse_cv":
            res = cv_builder.parse_cv_to_fields(payload.get("cv_file_path", ""))
        elif task == "generate_cv":
            res = cv_builder.generate_ats_cv_file(
                data=payload.get("data", {}),
                output_path=payload.get("output_path", ""),
                file_format=payload.get("file_format", "pdf"),
            )
        elif task == "profiles":
            res = engine.get_cluster_profiles()
        elif task == "rank_applicants":
            res = engine.rank_applicants_for_job(
                job_info=payload.get("job", {}),
                applicants=payload.get("applicants", []),
            )
        else:
            res = {"success": False, "error": f"Unknown task: {task}"}
    except Exception as exc:
        res = {"success": False, "error": str(exc)}

    sys.stdout.buffer.write(json.dumps(res, ensure_ascii=False).encode("utf-8"))


if __name__ == "__main__":
    main()
