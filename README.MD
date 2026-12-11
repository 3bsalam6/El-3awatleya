<div align="center">
  <img src="public/images/logo.jpg" alt="El-3awatleya Logo" width="110" />
  <h1>El-3awatleya (العواطلية)</h1>
  <p><strong>AI-Powered Recruitment, CV Evaluation &amp; Career Intelligence Platform</strong></p>
  <p>
    Built with <strong>PHP 8 (Custom MVC)</strong> · <strong>Microsoft SQL Server</strong> · <strong>Python FastAPI</strong> · <strong>6 Machine Learning Models</strong>
  </p>
</div>

---

## Overview

**El-3awatleya (العواطلية)** is a full-stack Arabic-first recruitment and career guidance platform designed to solve three core problems in the job market:
1. **Job seekers** submitting weak or non-ATS-compliant CVs without actionable feedback.
2. **Employers** drowning in unranked CVs and manually screening applicants one by one.
3. **Platform users** encountering fraudulent/scam job postings and lacking transparent salary or skill-path insights.

The platform combines a custom **PHP 8 MVC** web application, **SQL Server** relational persistence, **PHPMailer** 2FA/transactional email workflows, and a unified **Python FastAPI** microservice (with automatic zero-config CLI fallback) serving **6 trained Machine Learning models**.

---

## Team & Assigned Responsibilities

| Team Member | Assigned Responsibilities |
| :--- | :--- |
| **Ahmed Mohamed Abdelsalam Mohamed** | Team Leader, Frontend, Backend, FastAPI Integration, CV Evaluation Model, Technical Documentation and Project Presentation |
| **Lujain Sherif Hussein Abdo** | Candidate Segmentation Model, Technical Documentation, Project Presentation (PPT) and Project Infographics |
| **Nadeen Mohamed Farid Saleh** | Skills Co-occurrence Mining Model |
| **Hagar Waheed Ahmed Abdelgayed** | Fake Job & Scam Detection Model |
| **George Abdelmalak Zakry Abdelmalak** | Salary Estimator Model |
| **Adam Mohamed Atito** | Hiring Match Prediction Model |

---

## Key Features

### Job Seeker (`user`)
- **AI CV Evaluation & Enhancement (`/evaluation`):** Validates CV authenticity and ATS readiness, extracts skills against a target role or custom job description, computes a `0–100` suitability score, highlights missing skills, recommends targeted courses, and exports a clean print-ready PDF report.
- **Interactive ATS CV Builder (`/cv-builder`):** Parses existing `.pdf` / `.docx` CVs into editable fields and generates ATS-compliant PDF or DOCX resumes (`reportlab` / `python-docx`).
- **Candidate Market Segmentation (`/dashboard/segment`):** Classifies the candidate into one of 10 career market clusters using their CV/profile.
- **Job Search, Salary Estimation & Applications (`/jobs`, `/jobs/apply`, `/my-applications`):** Browse active jobs, estimate expected market salary, apply with stored or newly uploaded CVs, and track application & interview status.

### Employer (`employer`)
- **AI Applicant CV Scanner & Ranker (`/employer/applicants`):** Scans uploaded applicant PDF/DOCX CVs for a **selected job** using the Hiring Match model, ranks candidates highest-to-lowest with a `0–100%` match score, skill match percentage, matched/missing skill badges, and DB caching (`JobApplications.MLMatchScore`) so previously scanned applications load instantly. Requires choosing a specific job before ranking so scores never blend across different roles.
- **Smart Job Posting (`/employer/post-job`):** Includes AI-suggested complementary skills (`/ml/suggest-skills`), salary estimation (`/ml/estimate-salary`), and automatic **Fake Job / Scam** moderation scanning.
- **Applicant Management & Interviews (`/employer/interview`):** Shortlist candidates, schedule individual or bulk interviews, and notify applicants automatically via email.

### Administrator (`admin`)
- **Account & Profile Governance (`/admin/users`):** Approve/reject pending registrations, ban/unban accounts, enforce mandatory 2FA OTP on admin logins, and approve/reject sensitive profile name-change requests.
- **Job Moderation & Batch AI Scans (`/admin/jobs`):** Scan individual postings (`/admin/jobs/scan`), scan all jobs (`/admin/jobs/scan-all`) for fraud risk, toggle/remove flagged postings, and run batch candidate segmentation (`/admin/candidates/segment-all`).
- **Audit & Recovery:** Tracks critical system actions in `ActivityLogs` (`sp_LogActivity`) and manages database backup metadata in `Backups`.

---

## AI / ML Models Integrated

All models are orchestrated through a unified Python inference engine ([`ml/engine.py`](ml/engine.py)), exposed via FastAPI on port `5000` ([`ml/api.py`](ml/api.py)) with automatic CLI fallback ([`ml/cli_predict.py`](ml/cli_predict.py)) managed by [`app/helpers/MLService.php`](app/helpers/MLService.php).

| # | Model / Module | Algorithm / Stack | Artifact & Source | API Endpoint / Route |
| :--- | :--- | :--- | :--- | :--- |
| 1 | **CV-to-Job Matcher & ATS Evaluator** | `LogisticRegression` + TF-IDF Cosine Similarity + ATS Validator | [`ml/models/cv_job_matcher_model.joblib`](ml/models/cv_job_matcher_model.joblib) · [`ml/train_enhancer.py`](ml/train_enhancer.py) | `POST /evaluate/cv-job`, `POST /validate/cv` |
| 2 | **Candidate Market Segmentation** | TF-IDF + TruncatedSVD (300) + K-Means (`k=10`) | [`ml/models/candidate_segmentation_model.joblib`](ml/models/candidate_segmentation_model.joblib) · [`Candidate_Market_Segmentation.ipynb`](ml/notebooks/Candidate_Market_Segmentation.ipynb) | `POST /predict/candidate-segment`, `GET /segmentation/profiles` |
| 3 | **Skills Co-occurrence Mining** | Association Rules Mining (`mlxtend`) | [`ml/models/skill_cooccurrence_model.joblib`](ml/models/skill_cooccurrence_model.joblib) · [`Skill_Cooccurrence_Mining.ipynb`](ml/notebooks/Skill_Cooccurrence_Mining.ipynb) | `POST /predict/skill-suggestions` (`/ml/suggest-skills`) |
| 4 | **Fake Job & Scam Detection** | `LinearSVC` + TF-IDF + Categorical/Numeric Scalers | [`ml/fake_job/model/svm_model.pkl`](ml/fake_job/model/svm_model.pkl) · [`Fake_Job_detection.ipynb`](ml/notebooks/Fake_Job_detection.ipynb) | `POST /predict/fake-job` |
| 5 | **Salary Estimator** | `LightGBM` Regressor + Feature Pipeline | [`ml/models/salary_model.joblib`](ml/models/salary_model.joblib) · [`Salary_Estimator.ipynb`](ml/notebooks/Salary_Estimator.ipynb) | `POST /predict/salary` (`/ml/estimate-salary`) |
| 6 | **Hiring Match Prediction & CV Ranker** | `RandomForestClassifier` (`predict_proba * 100`) + Skill Ratio (`ACC 0.805`, `AUC 0.902`) | [`ml/models/hiring_match_model.joblib`](ml/models/hiring_match_model.joblib) · [`hiring_match.ipynb`](ml/notebooks/hiring_match.ipynb) · [`ml/train_hiring_match.py`](ml/train_hiring_match.py) | `POST /predict/rank-applicants` (`/employer/applicants/rank`) |

*Plus ATS Resume Parsing & Generation (`pypdf`, `python-docx`, `reportlab`) in [`ml/cv_builder.py`](ml/cv_builder.py) via `/cv/parse` and `/cv/generate`.*

---

## System Architecture

```text
Browser (RTL Arabic UI)
   │
   ▼ HTTP (:8000)
PHP 8 Custom MVC (index.php -> routes/web.php -> Controllers / Models / Helpers)
   ├──► Microsoft SQL Server (El3awatleya DB via PDO sqlsrv - 16 tables, 3 stored procedures)
   ├──► PHPMailer (SMTP TLS - 2FA OTP, Password Reset, Approvals, Interview Alerts)
   └──► MLService Bridge (TCP 0.25s probe -> FastAPI :5000 HTTP OR proc_open cli_predict.py fallback)
            └──► ml/engine.py + ml/cv_builder.py (6 Trained Models)
```

---

## Project Structure

```text
El-3awatleya/
├── index.php                          # Front controller & router bootstrap
├── routes/
│   └── web.php                        # Web & AJAX route definitions
├── config/
│   ├── app.php                        # App constants, OTP settings, FASTAPI_URL, ML_PYTHON_BIN
│   ├── database.php                   # Singleton SQL Server PDO (sqlsrv) connection
│   └── mail.php                       # PHPMailer SMTP configuration
├── app/
│   ├── controllers/                   # Auth, Dashboard, Job, User, Employer, Evaluation, Admin
│   ├── models/                        # User, Job, Application
│   ├── helpers/                       # Auth, Session, Mailer, MLService
│   └── views/                         # Role-based PHP templates (auth, user, employer, admin, evaluation, jobs)
├── database/
│   ├── schema.sql                     # Full 16-table SQL Server schema, indexes & stored procedures
│   └── ml_integration_migration.sql   # Idempotent ML persistence columns (Jobs, UserProfiles, JobApplications)
├── ml/
│   ├── api.py                         # FastAPI microservice (port 5000)
│   ├── cli_predict.py                 # Zero-config CLI fallback for PHP proc_open
│   ├── engine.py                      # Unified ML inference, CV parsing/validation & ranking engine
│   ├── cv_builder.py                  # ATS CV parser & PDF/DOCX builder
│   ├── salary_utils.py                # Salary estimator feature pipeline & inference helper
│   ├── train_*.py                     # Training/export scripts (enhancer, segmentation, hiring_match)
│   ├── requirements.txt               # Python dependencies
│   ├── models/                        # Exported .joblib bundles & cluster_profiles.csv
│   ├── fake_job/                      # SVM scam classifier & preprocessing artifacts
│   ├── notebooks/                     # Jupyter notebooks for all ML models
│   └── data/                          # Local training datasets (gitignored *.csv / *.parquet)
├── public/
│   ├── css/style.css                  # Responsive RTL stylesheet & print PDF layout
│   ├── js/app.js                      # Client interactions, modals, filters & AJAX actions
│   ├── images/                        # Branding assets (logo.jpg)
│   └── uploads/                       # Runtime CVs & profile/company images
├── vendor/                            # Composer dependencies (PHPMailer)
└── Documentation/                     # Final documentation PDF, PPTX slides & project infographic
```

---

## Database Schema Overview

Defined in [`database/schema.sql`](database/schema.sql) and [`database/ml_integration_migration.sql`](database/ml_integration_migration.sql) (**16 tables**, **3 stored procedures**):

- **Accounts & Security:** `Users`, `UserProfiles` (including `MLSegment*`), `EmployerProfiles`, `RememberTokens`, `ProfileChangeRequests`
- **Recruitment & Hiring:** `CVs`, `Jobs` (including `MLFraud*`), `JobApplications` (including `MLMatchScore`, `MLSkillsMatchPct`, `MLMatchDetails`, `MLRankedAt`), `Interviews`
- **AI Evaluation & Enhancement:** `Evaluations`, `EvaluationSkills`, `RecommendedCourses`, `EnhancementRequests`, `EnhancementResults`
- **Audit & Governance:** `ActivityLogs`, `Backups`
- **Stored Procedures:** `sp_CheckUserExists`, `sp_LogActivity`, `sp_GetAdminStats`

---

## Setup & Installation

### 1. Prerequisites
- **PHP 8.x** with `pdo_sqlsrv`, `openssl`, `curl`, `mbstring`, and `fileinfo` extensions enabled
- **Microsoft SQL Server** (local instance configured in `config/database.php`)
- **Python 3.10+** with `pip`
- **Composer** dependencies (`vendor/` included; run `composer install` if regenerating)

### 2. Database Setup
1. Open SQL Server Management Studio (SSMS) or `sqlcmd` and execute [`database/schema.sql`](database/schema.sql).
2. If upgrading an older database, execute [`database/ml_integration_migration.sql`](database/ml_integration_migration.sql) (note: `MLService::ensureSchema()` also checks and adds ML columns automatically).

### 3. Configure Environment
- **`config/database.php`:** Set `$host` and `$database` for your SQL Server instance.
- **`config/app.php`:** Verify `ML_PYTHON_BIN` points to your Python executable and `FASTAPI_URL` is `http://127.0.0.1:5000`.
- **`config/mail.php`:** Set your own Gmail App Password or SMTP credentials for OTP/notifications *(avoid committing live passwords to public repositories)*.

### 4. Install Python ML Dependencies
```bash
pip install -r ml/requirements.txt
```

### 5. Run the Application
- **(Recommended) Start the FastAPI ML Microservice** for fast pre-warmed inference:
  ```bash
  cd ml
  python -m uvicorn api:app --host 127.0.0.1 --port 5000
  ```
  *(If skipped, PHP automatically falls back to `ml/cli_predict.py`.)*
- **Start the PHP Web Server** from the repository root:
  ```bash
  php -S localhost:8000 index.php
  ```
- Open `http://localhost:8000/login` in your browser.

---

## Documentation & Presentation

- [Project Final Documentation (PDF)](Documentation/El-3awatleya%20Project%20Documentation_Final%20(2).pdf)
- [Presentation Slides (PPTX)](Documentation/Presentation%20PPT.pptx) · [Presentation (PDF)](Documentation/Presentation.pdf)
- [Project Infographic](Documentation/Project%20Infographics.jpeg)

<details>
<summary>View Project Infographic</summary>
<br />
<img src="Documentation/Project%20Infographics.jpeg" alt="El-3awatleya Project Infographic" width="100%" />
</details>

---

