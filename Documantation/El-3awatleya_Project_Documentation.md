# El-3awatleya (العواطلية) — Intelligent Career Portal & AI Recruitment Platform

**Program:** Digital Egypt Pioneers Initiative (DEPI)  
**Track:** Microsoft Machine Learning Engineer  
**Repository:** https://github.com/3bsalam6/El-3awatleya  
**Document Date:** December 2026  

---

## Executive Summary

**El-3awatleya** is an AI-powered career portal and recruitment platform designed for the Egyptian and regional job market. Built with an MVC **PHP 8** backend, **Microsoft SQL Server** relational database (`16` tables), an RTL web frontend (**HTML5 / CSS3 / Vanilla JavaScript**), and a unified **Python FastAPI** machine learning service (with zero-config CLI fallback), the platform connects **Job Seekers**, **Employers**, and **Platform Administrators** around five production ML modules:

1. **CV-to-Job Matcher & Enhancer + ATS Validator** (`LogisticRegression` + TF-IDF Cosine Similarity + Live Job Crawler + 7-check ATS Readiness)
2. **ATS-Friendly CV Builder & Parser** (`python-docx` + `ReportLab` single-column `.docx` and `.pdf` export)
3. **Fake Job & Scam Detection** (`LinearSVC` + Multi-modal Preprocessing + Anti-Gibberish Guard)
4. **Candidate Market Segmentation** (`TF-IDF` + `TruncatedSVD` + `K-Means` with `K=10` market clusters)
5. **Skill Co-occurrence Mining** (`mlxtend` Association Rules across `1,211` rules)
6. **Local Salary Estimator** (`LightGBM` Regression + Q10/Q90 Quantile Range calibrated to Egypt EGP)

---

## 1. Project Planning & Management

### 1.1 Project Proposal
- **Problem Overview:** Job seekers in Egypt often face unexplained CV rejections due to poorly formatted resumes failing Applicant Tracking Systems (ATS), opaque salary expectations, and scattered skill guidance. Simultaneously, job platforms suffer from fraudulent or low-effort spam postings, while recruiters struggle to filter large pools of uncategorized applicants.
- **Objectives:**
  - Provide candidates with automated CV-to-role evaluation, structural ATS verification, skill-gap learning links, and an integrated ATS-friendly CV Builder (`.pdf` & `.docx`).
  - Protect candidates and platform trust using automated scam/spam job detection and admin moderation workflows.
  - Equip employers with market-aligned skill recommendations, Egypt-calibrated salary benchmarking, and segmented candidate filtering.
- **Scope:** Multi-role web application (`user`, `employer`, `admin`) covering authentication with OTP email verification, job lifecycle management, interactive AI analysis, interview scheduling, database backup/audit logging, and real-time ML inference.

### 1.2 Project Plan & Milestones (DEPI Schedule)

```mermaid
flowchart LR
    P1["Planning & Proposal<br/>(Oct 2 - Oct 16)"] --> P2["Literature Review<br/>(Oct 9 - Oct 16)"]
    P2 --> P3["Requirements Gathering<br/>(Oct 9 - Oct 16)"]
    P3 --> P4["System Analysis & Design<br/>(Oct 9 - Nov 6)"]
    P4 --> P5["Core Web & DB Implementation<br/>(Oct 16 - Nov 30)"]
    P5 --> P6["5 ML Models & Integration<br/>(Dec 1 - Dec 8)"]
    P6 --> P7["Testing, Docs & Presentation<br/>(Dec 4 - Dec 8)"]
```

| Phase | Target Window (DEPI) | Key Deliverables | Status |
|---|---|---|---|
| **1. Project Planning & Management** | 2 Oct – 16 Oct 2026 | Proposal, task breakdown, risk register, KPIs | Completed |
| **2. Literature Review** | 9 Oct – 16 Oct 2026 | Benchmark of ATS/job-board gaps & ML architectures | Completed |
| **3. Requirements Gathering** | 9 Oct – 16 Oct 2026 | Stakeholders, User Stories, Use Cases, FR & NFR | Completed |
| **4. System Analysis & Design** | 9 Oct – 6 Nov 2026 | SQL Server ERD (16 tables), Sequence/Use-Case/DFD/State/Class diagrams | Completed |
| **5. Implementation** | 16 Oct – 8 Dec 2026 | PHP 8 MVC portal, 5 ML models, FastAPI + CLI bridge, ATS CV Builder | Completed |
| **6. Testing & Reports** | 4 Dec – 8 Dec 2026 | End-to-end validation, bug fixes, full docs & 16:9 infographic | Completed |

### 1.3 Task Assignment & Team Roles

| Team Member | Role & Track Focus | Key Deliverables & Verified Code Contributions |
|---|---|---|
| **Ahmed Abdelsalam** | **Full-Stack Developer, AI Engineer & Unified API Integrator** | • Designed and built the complete **Frontend** (`HTML5`, `CSS3`, responsive RTL UI, `public/js/app.js`) and **Backend** (`PHP 8` custom Router & MVC architecture: `AuthController`, `DashboardController`, `JobController`, `UserController`, `EmployerController`, `AdminController`, `EvaluationController`).<br>• Architected the **16-table SQL Server schema** (`database/schema.sql`, `ml_integration_migration.sql`), Argon2/bcrypt security, 6-digit **OTP verification** (`Mailer`), RBAC, and admin audit/backup tools.<br>• Built the **CV-to-Job Matcher & Enhancer** (`ml/train_enhancer.py`, `cv_job_matcher_model.joblib`), **Live Job Crawler**, and **7-Check ATS Readiness Validator**.<br>• Built the **ATS CV Builder & Parser** (`ml/cv_builder.py` exporting `.pdf` & `.docx`).<br>• **Performed the complete API & system integration for all ML models:** built the unified **FastAPI microservice** (`ml/api.py`), **CLI fallback runner** (`ml/cli_predict.py`), **shared inference engine** (`ml/engine.py`), and **PHP bridge** (`app/helpers/MLService.php`), wiring every teammate's standalone model into live database persistence and interactive website UI (including Egypt EGP salary calibration and anti-gibberish scam protection). |
| **Hager Waheed** | **ML Engineer — Fake Job & Scam Detection (Standalone Model)** | • Developed, trained, and delivered the standalone **Fake Job & Scam Detection** model bundle (`LinearSVC` + TF-IDF text vectorizers + categorical encoder + numerical length scaler + `predict.py` & `Fake_Job_detection.ipynb`). |
| **Lujain Sherif** | **ML Engineer — Candidate Market Segmentation (Standalone Model)** | • Developed, trained, and delivered the standalone **Candidate Market Segmentation** notebook and model (`TF-IDF` + `TruncatedSVD` + `K-Means` with `K=10` clusters in `Candidate_Market_Segmentation.ipynb` / `candidate_segmentation_model.joblib`). |
| **Nadeen Mohamed** | **ML Engineer — Skill Co-occurrence Mining (Standalone Model)** | • Developed, mined, and delivered the standalone **Skill Co-occurrence Association Rules** model (`mlxtend`, `1,211` rules) in `Skill_Cooccurrence_Mining.ipynb` / `skill_cooccurrence_model.joblib` (subsequently integrated end-to-end into `MLService.php`, job forms, evaluation results, and CV Builder by Ahmed Abdelsalam). |
| **George Abdelmalak** | **ML Engineer — Salary Estimator (Standalone Model)** | • Developed, trained, and delivered the standalone **Salary Estimator** model bundle (`LightGBM` + Q10/Q90 residual quantiles + feature helper in `Salary_Estimator.ipynb`, `salary_utils.py`, and `salary_model.joblib`). |
| **Adam Atito** | **Team Member** | • *[Role & detailed contribution slot reserved for team confirmation.]* |

> **Integration Architecture Note:** Each ML model by Hager, Lujain, Nadeen, and George was initially delivered as a standalone model/notebook artifact. **Ahmed Abdelsalam** standardized folder organization under `ml/`, unified all models behind a single REST API (`ml/api.py` on port `5000`) and CLI fallback (`ml/cli_predict.py`), built `MLService.php`, created the SQL Server persistence migrations, and implemented all UI workflows connecting every model cleanly to the live application.

### 1.4 Risk Assessment & Mitigation Plan

| Risk ID | Risk Description | Likelihood | Impact | Mitigation Strategy Implemented |
|---|---|---|---|---|
| **R1** | FastAPI microservice (`127.0.0.1:5000`) offline during web requests | Medium | High | `MLService::isFastApiListening()` checks TCP health in `0.25s` and seamlessly falls back to `ml/cli_predict.py` via `proc_open`. |
| **R2** | Fake Job `LinearSVC` blind spot on unseen keyboard-mash spam (OOV zero weights) | High | High | Dual defense: `EmployerController::validateJobInput()` + `_is_gibberish_or_spam_job()` heuristic guard in `ml/engine.py`. |
| **R3** | Raw global USD salary predictions unrealistic for Egyptian local jobs | High | Medium | Applied calibrated local Egypt EGP market scaling (`Egypt (EGP)`) + internship adjustment factor in `estimate_salary()`. |
| **R4** | SQL Server string truncation crashing JSON responses | Medium | High | Clamped all dynamic text fields via `mb_substr()` and wrapped AJAX endpoints in structured `try/catch` JSON handlers. |
| **R5** | Spoofed or scanned-image PDF uploads bypassing CV checks | Medium | High | Enforced binary magic-byte header validation (`%PDF` / `PK\x03\x04`) in PHP + selectable-text minimum threshold in Python. |

### 1.5 Key Performance Indicators (KPIs)
- **FastAPI TCP Pre-check Latency:** `< 250 ms` fail-fast check before fallback.
- **CV Authenticity & ATS Enforcement:** 100% of uploaded CVs validated against magic-byte signatures and 7 structural ATS rules before DB insertion.
- **Scam & Spam Hold Rate:** Suspicious or gibberish job posts (`decision_score >= -0.25` or heuristic hit) automatically held in `pending_review` prior to public listing.
- **Workflow Coverage:** `71` active web/AJAX routes serving `3` user roles backed by `16` normalized SQL Server tables.

---

## 2. Literature Review & Continuous Improvement

### 2.1 Domain Analysis & Observed Gaps
Traditional job portals typically operate as passive CRUD directories:
- **ATS Opacity:** Candidates upload visually heavy resumes (tables, multi-column Canva graphics) and receive silent rejections without knowing which structural standard failed.
- **Outdated Static Roadmaps:** Many systems return static course links regardless of candidate CV gaps or emerging role requirements.
- **Fraud & Low-Effort Postings:** Open employer forms without NLP scam scoring allow phishing or gibberish job ads to reach applicants.
- **Salary Mismatch:** Global datasets skew towards US compensation norms (`$70k–$160k/yr`), misleading local job seekers and employers unless calibrated to local purchasing power.

### 2.2 Iterative Enhancements & Feedback Integration
- **Eliminated False `100%` ATS Scores:** Replaced misleading numeric ATS scores with transparent pass/fail structural checklists (encoding, single-column layout, standalone headers, contact completeness, chronological dates, bullets/metrics, density).
- **Unified CV Enhancement into an ATS CV Builder:** Replaced repetitive text-only enhancement suggestions with an interactive **ATS CV Builder & Parser** (`/cv-builder`) so candidates fix their resume directly and export clean `.pdf` or `.docx` files.
- **Role-Based Admin Visibility:** Added full inspection modals (`👁️ التفاصيل`) across all job statuses and eliminated horizontal table overflow on `/admin/jobs` and `/admin/users`.

### 2.3 DEPI Evaluation Alignment
The project deliverables map directly to DEPI grading criteria across **Documentation & Architecture** (Section 4), **Full-Stack & ML Implementation** (Section 5), **Testing & Bug Resolution** (Section 6), and **Presentation & Infographic Summary** (Section 7).

---

## 3. Requirements Gathering

### 3.1 Stakeholder Analysis

| Stakeholder | Primary Goals | Key Features Provided |
|---|---|---|
| **Job Seeker (`user`)** | Evaluate CV fit, fix ATS issues, build a clean CV, benchmark salaries, apply for verified jobs | Dashboard upload & AI matching, ATS CV Builder (`.pdf`/`.docx`), `/jobs/apply`, Skill Co-occurrence cards, Egypt Salary Estimator |
| **Employer (`employer`)** | Publish trustworthy jobs, price salaries realistically, identify required skills, screen ranked applicants | `/employer/post-job` & `/employer/jobs/edit` (with AI Skill Suggestions & Egypt Salary Estimator), Market Segment applicant filters, Interview scheduler |
| **Administrator (`admin`)** | Moderate users/jobs, inspect AI fraud alerts, audit platform health & backups | `/admin/dashboard` (Cluster analytics + ML health), `/admin/users` (approve/ban/profile change requests), `/admin/jobs` (full modal inspection + bulk AI rescan) |

### 3.2 Use Cases & User Stories

![Use Case Diagram](Diagrams/Use%20Case%20Diagram.jpeg)

The system Use Case model (`Diagrams/Use Case Diagram.jpeg`) defines all interactions between **Job Seekers**, **Employers**, **Administrators**, and the **ML Inference Engine**:
- **US-01 (Candidate):** As a job seeker, I want to upload my PDF/DOCX CV and select a target role (or custom role) so I can get a skill-gap score, learning search links, and complementary skills.
- **US-02 (Candidate):** As a job seeker, I want to import my existing CV or fill an ATS template categorized by priority (Essential / Important / Optional) and export it as PDF or Word (`.docx`).
- **US-03 (Candidate):** As a job seeker, I want to view the expected Egyptian salary range for a job posting before applying.
- **US-04 (Employer):** As an employer, I want AI-suggested complementary skills and an Egyptian monthly salary estimate while creating or editing a job post.
- **US-05 (Admin):** As an administrator, I want every newly posted or edited job scanned for fraud/gibberish so suspicious postings are held automatically for my review.

### 3.3 Functional Requirements
- **FR-1 Authentication & Security:** Registration with role selection (`user`/`employer`), admin approval queue for new accounts, email-based 6-digit OTP verification, forgot/reset password, and persistent Remember Tokens.
- **FR-2 Job Management:** Create, edit, pause/reopen, set submission deadlines (`ExpiresAt`), and review/approve modified jobs.
- **FR-3 Application Workflow:** Prevent duplicate applications (`UQ_UserJob`), validate uploaded CVs, attach existing/new CVs, send employer email notifications, and track status (`pending`, `reviewed`, `shortlisted`, `accepted`, `rejected`).
- **FR-4 AI Inference Pipeline:** Unified access to CV Evaluation, ATS Validation, CV Parsing/Generation, Fake Job Detection, Market Segmentation, Skill Co-occurrence, and Salary Estimation.

### 3.4 Non-Functional Requirements
- **Security:** `PASSWORD_DEFAULT` hashing, parameterized PDO SQL queries, role-based access middleware (`Auth::requireRole()`), and strict upload validation (extension + file size `<= 5 MB` + binary magic bytes).
- **Reliability:** Graceful degradation from FastAPI HTTP (`127.0.0.1:5000`) to Python CLI subprocess (`cli_predict.py`) with zero single point of failure.
- **Usability:** Full Arabic RTL responsive design with live form validation, countdown timers, and dynamic AJAX updates without unnecessary page reloads.

---

## 4. System Analysis & Design

### 4.1 Software Architecture

```mermaid
flowchart TB
    Browser["Web Browser (RTL HTML5 / CSS3 / app.js)"] -->|"HTTP / Fetch AJAX"| Router["PHP 8 Router (routes/web.php)"]
    Router --> Controllers["7 MVC Controllers<br/>(Auth, Dashboard, Job, User, Employer, Admin, Evaluation)"]
    Controllers --> Models["Models (User, Job, Application)"]
    Controllers --> Mailer["Mailer Helper (OTP & Notifications)"]
    Models --> MSSQL[("Microsoft SQL Server<br/>(El3awatleya - 16 Tables)")]
    Controllers --> Bridge["MLService.php Bridge"]
    Bridge -->|"TCP Health Check 0.25s<br/>HTTP JSON (Primary)"| FastAPI["FastAPI Service (ml/api.py :5000)"]
    Bridge -->|"Automatic Fallback<br/>proc_open JSON"| CLI["CLI Runner (ml/cli_predict.py)"]
    FastAPI --> Engine["Unified Inference Engine (ml/engine.py + ml/cv_builder.py)"]
    CLI --> Engine
    Engine --> M1["Fake Job SVM + Guard"]
    Engine --> M2["K-Means Segmentation"]
    Engine --> M3["CV-Job Matcher + Crawler + ATS"]
    Engine --> M4["Skill Co-occurrence Rules"]
    Engine --> M5["LightGBM Salary Estimator (EGP)"]
```

### 4.2 Database Design & Entity-Relationship Diagram (ERD)

```mermaid
erDiagram
    Users ||--o| UserProfiles : has
    Users ||--o| EmployerProfiles : has
    Users ||--o{ CVs : uploads
    Users ||--o{ Jobs : posts
    Users ||--o{ JobApplications : submits
    Jobs ||--o{ JobApplications : receives
    CVs ||--o{ JobApplications : attached_to
    Users ||--o{ Evaluations : owns
    CVs ||--o{ Evaluations : evaluated_in
    Evaluations ||--o{ EvaluationSkills : breaks_down
    Evaluations ||--o{ RecommendedCourses : recommends
    Users ||--o{ EnhancementRequests : requests
    CVs ||--o{ EnhancementRequests : targets
    EnhancementRequests ||--o{ EnhancementResults : produces
    JobApplications ||--o{ Interviews : schedules
    Users ||--o{ ActivityLogs : generates
    Users ||--o{ ProfileChangeRequests : submits
    Users ||--o{ RememberTokens : holds
    Users ||--o{ Backups : creates
```

#### Physical Schema Overview (`16` Tables in `El3awatleya`)

| Table Name | Primary Key | Purpose & Key Columns |
|---|---|---|
| `Users` | `UserID` | Core credentials, `Role` (`user`, `employer`, `admin`), `ApprovalStatus`, `IsBanned`, `OTPCode` |
| `UserProfiles` | `ProfileID` | Candidate `Bio`, `DesiredJobTitle`, `LinkedInURL`, `GitHubURL`, `MLSegmentID`, `MLSegmentName`, `MLSegmentDesc` |
| `EmployerProfiles` | `EmployerProfileID` | `CompanyName`, `Industry`, `Website`, `CompanyLogo`, `Description` |
| `CVs` | `CVID` | `FileName`, `FilePath`, `FileSize`, `FileType` (`pdf`/`doc`/`docx`), `IsActive` |
| `Jobs` | `JobID` | Job details, `SalaryMin`/`Max`, `ExpiresAt`, `IsRemovedByAdmin`, `AdminReviewStatus`, `MLFraudPrediction`, `MLFraudScore` |
| `JobApplications` | `ApplicationID` | Unique `(JobID, UserID)`, `CVID`, `CoverLetter`, `Status`, `AppliedAt` |
| `Evaluations` | `EvaluationID` | `TargetRole`, `OverallScore` (`0–100`), `Verdict`, `Summary` |
| `EvaluationSkills` | `SkillID` | `SkillName`, `ScorePercent`, `Level` (`high`/`mid`/`low`) |
| `RecommendedCourses` | `CourseID` | `CourseName`, `Provider`, `CourseURL`, `SkillTargeted`, `IsFree` |
| `EnhancementRequests` | `RequestID` | `UserID`, `CVID`, `RequestMessage`, `Status` |
| `EnhancementResults` | `ResultID` | `Category` (`NVARCHAR(50)`), `Suggestion`, `Priority` |
| `Interviews` | `InterviewID` | `ApplicationID`, `JobID`, `ScheduledAt`, `Location`, `MeetingLink`, `Status` |
| `ActivityLogs` | `LogID` | `UserID`, `Action`, `EntityType`, `EntityID`, `Details` |
| `Backups` | `BackupID` | `AdminID`, `FileName`, `FilePath`, `BackupType` |
| `RememberTokens` | `TokenID` | Persistent login tokens with `ExpiresAt` |
| `ProfileChangeRequests` | `RequestID` | Admin-moderated sensitive changes (`FullName`, `CompanyName`, `Email`, `Phone`) |

### 4.3 Data Flow & System Behavior Diagrams

#### Data Flow Diagram (DFD Level 1)
```mermaid
flowchart LR
    Candidate((Job Seeker)) -->|"CV File / Profile / Builder Data"| P1["1.0 CV Validation & Builder"]
    P1 -->|"Valid CV"| D1[("CVs & UserProfiles DB")]
    P1 -->|"Parsed / Evaluation Input"| P2["2.0 AI Evaluation & Segmentation"]
    P2 -->|"Score, Skills, Segment"| Candidate
    P2 --> D2[("Evaluations & Courses DB")]
    Employer((Employer)) -->|"Job Details"| P3["3.0 Job Posting & AI Scam Guard"]
    P3 -->|"Fraud Score & Salary EGP"| Employer
    P3 --> D3[("Jobs DB")]
    Admin((Administrator)) -->|"Review / Approve / Rescan"| P4["4.0 Moderation & Analytics"]
    D3 --> P4
```

#### Sequence Diagram — Secure Login & 2FA OTP Authentication
![Sequence Diagram — Secure Login & 2FA OTP](Diagrams/2FA%20Sequence%20Diagram.jpeg)

#### Sequence Diagram — Job Application Submission
![Sequence Diagram — Job Application Submission](Diagrams/Job%20Appplication%20Submission%20Sequence%20Diagram.jpeg)

#### Sequence Diagram — AI CV Evaluation Workflow
![Sequence Diagram — AI CV Evaluation Workflow](Diagrams/AI%20CV%20Evaluation%20Sequence%20Diagram.jpeg)

#### Sequence Diagram — ATS CV Builder Workflow
```mermaid
sequenceDiagram
    actor U as Job Seeker
    participant V as View (/cv-builder)
    participant C as UserController
    participant ML as MLService.php
    participant PY as FastAPI / cli_predict.py
    participant DB as SQL Server

    U->>V: Import existing CV or fill ATS Template
    V->>C: POST /cv-builder/parse or /cv-builder/generate
    C->>ML: parseCVForBuilder() / generateATSCV(format=pdf|docx)
    ML->>PY: HTTP JSON (:5000) or CLI fallback
    PY-->>ML: {fields / file_path, ats_report}
    ML-->>C: Normalized PHP Result
    C->>DB: Save CVs & Update MLSegmentID (when mode=save)
    C-->>V: Stream PDF/DOCX download or JSON confirmation
```

#### State Diagram — Job Posting Lifecycle
```mermaid
stateDiagram-v2
    [*] --> Active : Post passes validation & ML Genuine
    [*] --> PendingReview : ML flags Fraudulent / Gibberish
    Active --> Paused : Employer toggles stopApplications()
    Active --> Expired : ExpiresAt <= NOW()
    Paused --> Active : Employer reopens with new deadline
    Expired --> Active : Employer extends deadline
    Active --> RemovedByAdmin : Admin disables with reason
    RemovedByAdmin --> PendingReview : Employer edits & resubmits
    PendingReview --> Active : Admin approves & sets deadline
    PendingReview --> RemovedByAdmin : Admin rejects resubmission
```

#### Activity Diagram — End-to-End System Workflows
![Activity Diagram](Diagrams/Activity%20Diagram.jpeg)

#### Domain Class Diagram
![Domain Class Diagram](Diagrams/Domain%20Class%20Diagram.jpeg)

#### MVC Architecture Class Diagram
![MVC Class Diagram](Diagrams/MVC%20Class%20Diagram.jpeg)

---

## 5. Implementation (Source Code & Execution)

### 5.1 Technology Stack

| Layer | Technologies Used |
|---|---|
| **Frontend** | HTML5 (Arabic RTL), CSS3 (`public/css/style.css`), Vanilla JavaScript (`public/js/app.js`) |
| **Backend** | Native PHP 8 MVC (`7` Controllers, `3` Models, `4` Helpers, `71` routes) |
| **Database** | Microsoft SQL Server (`El3awatleya` — `16` tables, `PDO_SQLSRV`) |
| **ML API & Runtime** | Python 3.13, FastAPI (`127.0.0.1:5000`), Uvicorn, CLI `proc_open` fallback |
| **ML & Data Libraries** | `scikit-learn`, `lightgbm` (`4.7.0`), `mlxtend`, `pandas`, `numpy`, `scipy`, `joblib` |
| **Document Parsing & Generation** | `pypdf`, `python-docx`, `reportlab` (`5.1.3`) |
| **Version Control & Exposure** | Git & GitHub (`3bsalam6/El-3awatleya`), Ngrok (`start-live-link.bat`) |

### 5.2 AI Modules & Endpoints Documentation

| Model / Module | Algorithm / Libraries | Artifact Path | FastAPI Endpoint & CLI Task | Purpose in Website |
|---|---|---|---|---|
| **1. Fake Job Detection** | `LinearSVC` + TF-IDF + Scaler + Gibberish Guard (`threshold: -0.25`) | `ml/fake_job/model/*.pkl` | `POST /predict/fake-job` (`fake_job`) | Auto-scans posted/edited jobs & Admin moderation |
| **2. Candidate Market Segmentation** | `TF-IDF` + `TruncatedSVD` + `K-Means` (`K=10`, Silhouette: `0.0446`) | `ml/models/candidate_segmentation_model.joblib` | `POST /predict/candidate-segment` (`candidate_segment`) | Classifies candidates across 10 clusters for analytics & applicant filtering |
| **3. CV-Job Matcher & Enhancer** | `LogisticRegression` (`65.19%` val acc on `2,255` CVs / `23` classes) + Cosine Sim + Crawler | `ml/models/cv_job_matcher_model.joblib` | `POST /evaluate/cv-job` (`evaluate_cv_job`) | Scores CV fit, finds missing skills, generates learning search links |
| **4. ATS Readiness Validator** | Structural PDF/DOCX extraction (`pypdf` / `python-docx`) + 7-rule rubric | `ml/engine.py` | `POST /validate/cv` (`validate_cv`) | Rejects scanned/fake CVs & reports pass/fail ATS criteria (no % score) |
| **5. Skill Co-occurrence Mining** | Association Rules (`mlxtend`, `1,211` rules) | `ml/models/skill_cooccurrence_model.joblib` | `POST /predict/skill-suggestions` (`skill_suggestions`) | Suggests complementary skills in Job Forms, Evaluation Result & CV Builder |
| **6. Salary Estimator (Egypt EGP)** | `LightGBM` + Q10/Q90 residuals calibrated to Egypt market (`EGP`) | `ml/models/salary_model.joblib` | `POST /predict/salary` (`estimate_salary`) | Estimates monthly/annual EGP salary in Job Forms & Job Apply page |
| **7. ATS CV Builder & Parser** | Section regex parser + `ReportLab` (`.pdf`) & `python-docx` (`.docx`) | `ml/cv_builder.py` | `POST /cv/parse`, `POST /cv/generate` | Imports existing CVs and exports single-column ATS `.pdf` / `.docx` files |

### 5.3 Deployment & Local Execution Guide
1. **Database Setup:** Execute `database/schema.sql` followed by `database/ml_integration_migration.sql` on SQL Server (`El3awatleya`). Configure credentials in `config/database.php`.
2. **Python ML Environment:**
   ```bash
   pip install -r ml/requirements.txt
   ```
3. **Start ML Microservice (Recommended):** Run `start-ml-service.bat` (`python -m uvicorn api:app --host 127.0.0.1 --port 5000` inside `ml/`). If skipped, `MLService.php` automatically invokes `ml/cli_predict.py`.
4. **Start Web Server:**
   ```bash
   php -S localhost:8000 index.php
   ```
   Open `http://localhost:8000/login` (or run `start-live-link.bat` to expose via Ngrok).

---

## 6. Testing & Quality Assurance

### 6.1 Test Cases & Observed Outcomes

| TC ID | Module | Test Scenario | Expected Outcome | Observed Result |
|---|---|---|---|---|
| **TC-01** | Fake Job ML + PHP Validation | Submit job with title `"Senior Backend PHP & SQL Server Developer"` and gibberish description `"thtrhtr"` | Rejected by backend validation; ML predicts `Fraudulent` (`score >= 0.45`) | **Passed** |
| **TC-02** | Fake Job ML | Submit complete healthy PHP & SQL Server job description | Accepted by backend; ML predicts `Genuine` (`decision_score: -1.0529`) | **Passed** |
| **TC-03** | ATS CV Validator | Evaluate `Senior_ML_Engineer_Sample_CV.pdf` | Returns `is_valid_cv: true`, `ats_friendly: true`, 7 checklist statuses without numeric ATS % score | **Passed** |
| **TC-04** | CV-Job Matcher | Evaluate ML CV targeting `Machine Learning Engineer` | Returns high match score (`97%`) and skill breakdown | **Passed** |
| **TC-05** | Skill Co-occurrence | Query `['Python', 'SQL', 'Docker']` via `/predict/skill-suggestions` | Returns `['Kubernetes', 'AWS', 'PHP']` (`HTTP 200`) | **Passed** |
| **TC-06** | Salary Estimator (Egypt EGP) | Estimate salaries across Intern, Accountant, Junior Frontend, Mid PHP, Senior PHP, Manager | Returns calibrated monthly EGP ranges (`5,500` to `41,500 EGP/mo`) | **Passed** |
| **TC-07** | ATS CV Builder | Generate `.pdf` and `.docx` from builder form, re-parse `.pdf`, validate ATS | Both `.pdf` and `.docx` pass ATS (`ats_friendly: true`), parser extracts contact, location & skills | **Passed** |
| **TC-08** | Syntax & Static Checks | `php -l`, `node -c public/js/app.js`, Python `py_compile` | Zero syntax or compilation errors across all controllers, views, JS, and Python files | **Passed** |

### 6.2 Identified Defects & Resolutions
- **Enhancement Save Error (`NVARCHAR(50)` Truncation):** Long dynamic category strings (`> 50` chars) triggered a SQL Server `PDOException`, breaking JSON responses. *Fixed* by shortening category labels in `ml/engine.py`, enforcing `mb_substr(..., 0, 50)`, and wrapping `UserController::requestEnhancement()` in `try/catch`.
- **Pandas 3 String Accessor Crash in `salary_utils.py`:** Passing `location_resolved = None` raised `AttributeError: Can only use .str accessor with string values, not floating`. *Fixed* using safe `.map()` string handling.
- **Hidden Employer Job Edit Link:** Active/paused/expired jobs had no Edit link in `employer/dashboard.php`. *Fixed* by adding `✏️ تعديل` across all non-removed job statuses and adding `Job::updateByEmployer()`.
- **Admin Tables Horizontal Overflow:** Wide tables in `/admin/jobs` and `/admin/users` caused horizontal scrolling. *Fixed* with widened container rules and `overflow-wrap: anywhere` in `public/css/style.css`.

---

## 7. Final Presentation, User Manual & Infographic

### 7.1 Quick User Manual
- **Job Seekers (`/login` → `/dashboard`):**
  1. Upload a PDF/DOCX CV and choose a target role (or type a custom role under "أخرى") to generate an evaluation score, ATS check report, recommended learning links, and market segment.
  2. Open **`اعمل / عدّل CV`** (`/cv-builder`) to build a new ATS CV or import an existing one, get AI skill suggestions, preview live, download **PDF** or **Word (.docx)**, or save directly to your account.
  3. Browse **`الوظائف`** (`/jobs`), check the estimated Egyptian salary benchmark (`AI Salary Estimator`), and apply.
- **Employers (`/employer/dashboard`):**
  1. Open **`نشر وظيفة`** (`/employer/post-job`) or **`✏️ تعديل`** (`/employer/jobs/edit?id=...`), enter role details, use **`✨ اقترح مهارات مكملة بالـ AI`** and **`💰 تقدير الراتب المتوقع في مصر بالـ AI (ج.م)`**, and publish.
  2. Filter candidates on **`المتقدمين`** (`/employer/applicants`) by Market Segment and schedule interviews.
- **Administrators (`/admin/dashboard`):**
  1. Monitor platform metrics, ML FastAPI/CLI status, and Market Segmentation breakdown.
  2. Review users (`/admin/users`) and inspect full job details + AI fraud analysis (`/admin/jobs`) via the `👁️ التفاصيل` modal.

### 7.2 Project Infographic Slide (DEPI Track Presentation)
A 16:9 (`2560 × 1440`) presentation-ready roadmap infographic for the **Microsoft Machine Learning Engineer** track is included at:
- `Documantation/El-3awatleya_DEPI_Infographic_Slide.png`
- `Documantation/El-3awatleya_DEPI_Infographic_Slide.html`
