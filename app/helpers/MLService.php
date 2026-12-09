<?php
/**
 * العواطلية - ML Service Bridge
 * Connects PHP backend to the Python ML models:
 *   1. Fake Job & Scam Detection (LinearSVC)
 *   2. Candidate Market Segmentation (TF-IDF + SVD + K-Means)
 *   3. CV-to-Job Matcher & Enhancer (+ ATS Validator)
 *   4. Skill Co-occurrence Mining (Association Rules)
 *   5. Salary Estimator (LightGBM)
 * Uses FastAPI microservice (FASTAPI_URL) with automatic Python CLI fallback.
 */

class MLService
{
    private static $schemaChecked = false;

    /**
     * Auto-migrate ML columns on Jobs and UserProfiles if missing.
     */
    public static function ensureSchema()
    {
        if (self::$schemaChecked || !empty($_SESSION['_ml_schema_v2_ready'])) {
            return;
        }
        self::$schemaChecked = true;

        try {
            $db = Database::getInstance()->getConnection();
            $db->exec("
                IF COL_LENGTH('Jobs', 'MLFraudPrediction') IS NULL
                ALTER TABLE Jobs ADD MLFraudPrediction NVARCHAR(30) NULL, MLFraudScore FLOAT NULL, MLFraudScannedAt DATETIME2 NULL;
            ");
            $db->exec("
                IF COL_LENGTH('UserProfiles', 'MLSegmentID') IS NULL
                ALTER TABLE UserProfiles ADD MLSegmentID INT NULL, MLSegmentName NVARCHAR(150) NULL, MLSegmentDesc NVARCHAR(500) NULL, MLSegmentedAt DATETIME2 NULL;
            ");
            $db->exec("
                IF COL_LENGTH('JobApplications', 'MLMatchScore') IS NULL
                ALTER TABLE JobApplications ADD MLMatchScore FLOAT NULL, MLSkillsMatchPct INT NULL, MLMatchDetails NVARCHAR(1000) NULL, MLRankedAt DATETIME2 NULL;
            ");
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_ml_schema_v2_ready'] = true;
            }
        } catch (\Throwable $e) {
            error_log('MLService schema check warning: ' . $e->getMessage());
        }
    }

    /**
     * Fast TCP port check so offline FastAPI fails quickly instead of blocking HTTP requests.
     */
    private static function isFastApiListening($timeoutSec = 0.25)
    {
        $baseUrl = defined('FASTAPI_URL') ? FASTAPI_URL : 'http://127.0.0.1:5000';
        $parts = parse_url($baseUrl);
        $host = $parts['host'] ?? '127.0.0.1';
        $port = (int) ($parts['port'] ?? 5000);

        $fp = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, $timeoutSec);
        if ($fp) {
            fclose($fp);
            return true;
        }
        return false;
    }

    /**
     * Check if the FastAPI ML server is up.
     */
    public static function healthCheck()
    {
        if (!self::isFastApiListening(0.25)) {
            return false;
        }
        $res = self::httpRequest('/health', 'GET', null, 1);
        return !empty($res['status']) && $res['status'] === 'ok';
    }

    /**
     * Map El-3awatleya job + employer profile to Fake Job model input format.
     */
    public static function buildFakeJobPayload(array $job, ?array $employer = null)
    {
        $jobTypeMap = [
            'full-time' => 'Full-time',
            'part-time' => 'Part-time',
            'remote' => 'Other',
            'internship' => 'Temporary',
            'freelance' => 'Contract',
        ];

        $expMap = [
            'entry' => 'Entry level',
            'mid' => 'Mid-Senior level',
            'senior' => 'Mid-Senior level',
            'lead' => 'Director',
        ];

        $rawType = strtolower(trim($job['JobType'] ?? $job['job_type'] ?? 'full-time'));
        $rawExp = strtolower(trim($job['ExperienceLevel'] ?? $job['experience_level'] ?? 'entry'));

        $salMin = $job['SalaryMin'] ?? $job['salary_min'] ?? null;
        $salMax = $job['SalaryMax'] ?? $job['salary_max'] ?? null;
        $salaryRange = null;
        if ($salMin !== null && $salMin !== '' && $salMax !== null && $salMax !== '') {
            $salaryRange = ((int) $salMin) . '-' . ((int) $salMax);
        } elseif ($salMin !== null && $salMin !== '') {
            $salaryRange = ((int) $salMin) . '-' . ((int) $salMin);
        }

        $requirements = trim($job['Requirements'] ?? $job['requirements'] ?? '');
        $skills = trim($job['Skills'] ?? $job['skills'] ?? '');
        if ($skills !== '') {
            $requirements = trim($requirements . ($requirements !== '' ? "\nSkills: " : 'Skills: ') . $skills);
        }

        $companyProfile = '';
        $industry = null;
        $hasLogo = 0;

        if ($employer) {
            $companyProfile = trim($employer['Description'] ?? $employer['description'] ?? '');
            if ($companyProfile === '' && !empty($employer['CompanyName'])) {
                $companyProfile = $employer['CompanyName'];
            }
            $industry = !empty($employer['Industry']) ? $employer['Industry'] : null;
            if (!empty($employer['CompanyLogo']) || !empty($employer['ProfilePicture'])) {
                $hasLogo = 1;
            }
        } else {
            if (!empty($job['CompanyName'])) {
                $companyProfile = $job['CompanyName'];
            }
            $industry = !empty($job['Industry']) ? $job['Industry'] : null;
            if (!empty($job['CompanyLogo']) || !empty($job['EmployerProfilePicture'])) {
                $hasLogo = 1;
            }
        }

        return [
            'title' => trim($job['Title'] ?? $job['title'] ?? ''),
            'company_profile' => $companyProfile !== '' ? $companyProfile : null,
            'description' => trim($job['Description'] ?? $job['description'] ?? ''),
            'requirements' => $requirements !== '' ? $requirements : null,
            'benefits' => null,
            'location' => !empty($job['City'] ?? $job['city'] ?? null) ? trim($job['City'] ?? $job['city']) : null,
            'department' => null,
            'employment_type' => $jobTypeMap[$rawType] ?? 'Full-time',
            'required_experience' => $expMap[$rawExp] ?? 'Entry level',
            'required_education' => null,
            'industry' => $industry,
            'function' => null,
            'salary_range' => $salaryRange,
            'telecommuting' => ($rawType === 'remote') ? 1 : 0,
            'has_company_logo' => $hasLogo,
            'has_questions' => 0,
        ];
    }

    /**
     * Predict whether a job posting is Genuine or Fraudulent.
     */
    public static function predictFakeJob(array $job, ?array $employer = null)
    {
        $payload = self::buildFakeJobPayload($job, $employer);
        return self::callML('/predict/fake-job', 'fake_job', $payload);
    }

    /**
     * Scan an existing job by ID, persist prediction in Jobs table, and return result.
     */
    public static function scanAndSaveJob($jobId)
    {
        self::ensureSchema();
        $jobModel = new Job();
        $job = $jobModel->findById($jobId);
        if (!$job) {
            return ['success' => false, 'error' => 'Job not found'];
        }

        $employer = !empty($job['EmployerID']) ? (new User())->getProfile($job['EmployerID']) : null;
        $result = self::predictFakeJob($job, $employer);

        if (!empty($result['success'])) {
            self::saveJobPrediction($jobId, $result);
        }

        return $result;
    }

    /**
     * Persist fake job scan result into Jobs table.
     */
    public static function saveJobPrediction($jobId, array $result)
    {
        self::ensureSchema();
        try {
            $db = Database::getInstance()->getConnection();
            $stmt = $db->prepare("
                UPDATE Jobs
                SET MLFraudPrediction = ?, MLFraudScore = ?, MLFraudScannedAt = GETDATE()
                WHERE JobID = ?
            ");
            $stmt->execute([
                $result['prediction'] ?? 'Genuine',
                isset($result['decision_score']) ? (float) $result['decision_score'] : null,
                $jobId,
            ]);
        } catch (\Throwable $e) {
            error_log('MLService saveJobPrediction error: ' . $e->getMessage());
        }
    }

    /**
     * Resolve absolute or project-relative path cleanly.
     */
    private static function resolveProjectPath($path)
    {
        if (empty($path)) {
            return null;
        }
        if (file_exists($path)) {
            return $path;
        }
        $candidate = realpath(__DIR__ . '/../../' . ltrim($path, '/\\'));
        if ($candidate && file_exists($candidate)) {
            return $candidate;
        }
        return $path;
    }

    /**
     * Validate that an uploaded CV file is an authentic resume and evaluate ATS-Friendliness.
     * Enforces binary file signature check in PHP backend before invoking ML/ATS parser.
     */
    public static function validateCV($cvFilePath, $requireAts = false, $expectedExt = null)
    {
        $resolvedPath = self::resolveProjectPath($cvFilePath);
        if (!$resolvedPath || !file_exists($resolvedPath) || filesize($resolvedPath) < 64) {
            return [
                'success' => true,
                'is_valid_cv' => false,
                'ats_friendly' => false,
                'reason' => 'تم رفض الملف: الملف تالف أو فارغ تماماً.',
                'checks' => [],
            ];
        }

        // Magic-byte signature validation (prevents renamed .txt/.exe/html uploads)
        $ext = $expectedExt ? strtolower($expectedExt) : strtolower(pathinfo($resolvedPath, PATHINFO_EXTENSION));
        $fh = @fopen($resolvedPath, 'rb');
        if (!$fh) {
            return [
                'success' => true,
                'is_valid_cv' => false,
                'ats_friendly' => false,
                'reason' => 'تم رفض الملف: تعذر قراءة محتوى الملف.',
                'checks' => [],
            ];
        }
        $header = fread($fh, 8);
        fclose($fh);

        if ($ext === 'pdf' && strncmp($header, '%PDF', 4) !== 0) {
            return [
                'success' => true,
                'is_valid_cv' => false,
                'ats_friendly' => false,
                'reason' => 'تم رفض الملف: الملف لا يطابق بنية PDF حقيقية (محتوى غير صالح أو امتداد مزيف).',
                'checks' => [['label' => 'سلامة صيغة الملف الفعلية (PDF Signature)', 'passed' => false]],
            ];
        }
        if ($ext === 'docx' && strncmp($header, "PK\x03\x04", 4) !== 0) {
            return [
                'success' => true,
                'is_valid_cv' => false,
                'ats_friendly' => false,
                'reason' => 'تم رفض الملف: ملف DOCX غير سليم أو تالف.',
                'checks' => [['label' => 'سلامة صيغة الملف الفعلية (DOCX Signature)', 'passed' => false]],
            ];
        }

        return self::callML('/validate/cv', 'validate_cv', [
            'cv_file_path' => $resolvedPath,
            'require_ats' => (bool) $requireAts,
        ]);
    }

    /**
     * Evaluate and generate tailored enhancements for a CV against a specific job or custom role.
     */
    public static function evaluateCVForJob(array $params)
    {
        $resolvedPath = self::resolveProjectPath($params['cv_file_path'] ?? '');
        if (!$resolvedPath || !file_exists($resolvedPath)) {
            return [
                'success' => true,
                'is_valid_cv' => false,
                'reason' => 'لم يتم العثور على ملف السيرة الذاتية على السيرفر.',
            ];
        }

        return self::callML('/evaluate/cv-job', 'evaluate_cv_job', [
            'cv_file_path' => $resolvedPath,
            'target_role' => trim($params['target_role'] ?? ''),
            'job_description' => trim($params['job_description'] ?? ''),
            'job_requirements' => trim($params['job_requirements'] ?? ''),
            'job_skills' => trim($params['job_skills'] ?? ''),
            'user_message' => trim($params['user_message'] ?? ''),
            'is_custom_role' => !empty($params['is_custom_role']),
            'require_ats' => !empty($params['require_ats']),
        ]);
    }

    /**
     * Parse an uploaded/existing CV file into structured builder fields.
     */
    public static function parseCVForBuilder($cvFilePath)
    {
        $resolvedPath = self::resolveProjectPath($cvFilePath);
        if (!$resolvedPath || !file_exists($resolvedPath)) {
            return ['success' => false, 'error' => 'لم يتم العثور على ملف السيرة الذاتية على السيرفر.'];
        }
        return self::callML('/cv/parse', 'parse_cv', ['cv_file_path' => $resolvedPath]);
    }

    /**
     * Generate an ATS-friendly PDF or DOCX CV file from structured form fields.
     */
    public static function generateATSCV(array $cvData, $outputPath, $format = 'pdf')
    {
        return self::callML('/cv/generate', 'generate_cv', [
            'data' => $cvData,
            'output_path' => $outputPath,
            'file_format' => ($format === 'docx') ? 'docx' : 'pdf',
        ]);
    }

    /**
     * Suggest related/co-occurring skills from a skill list or comma-separated string.
     */
    public static function suggestRelatedSkills($skillsInput, $topN = 8)
    {
        if (is_string($skillsInput)) {
            $skills = preg_split('/[,;\n•|]+/u', $skillsInput);
        } elseif (is_array($skillsInput)) {
            $skills = $skillsInput;
        } else {
            $skills = [];
        }

        $cleaned = array_values(array_filter(array_map(function ($s) {
            return trim((string) $s);
        }, $skills), function ($s) {
            return $s !== '';
        }));

        if (empty($cleaned)) {
            return [
                'success' => false,
                'error' => 'أدخل مهارة واحدة على الأقل لاقتراح المهارات المكملة.',
                'input_skills' => [],
                'suggested_skills' => [],
            ];
        }

        return self::callML('/predict/skill-suggestions', 'skill_suggestions', [
            'current_skills' => $cleaned,
            'top_n' => max(1, min(20, (int) $topN)),
        ]);
    }

    /**
     * Estimate annual and monthly USD salary range using the LightGBM Salary Estimator.
     */
    public static function estimateSalary(array $params)
    {
        $jobTitle = trim($params['job_title'] ?? $params['title'] ?? '');
        if ($jobTitle === '') {
            return [
                'success' => false,
                'error' => 'يرجى إدخال المسمى الوظيفي أولاً لتقدير الراتب.',
            ];
        }

        $rawSkills = $params['skills'] ?? [];
        if (is_string($rawSkills)) {
            $skills = array_values(array_filter(array_map('trim', preg_split('/[,;\n•|]+/u', $rawSkills))));
        } elseif (is_array($rawSkills)) {
            $skills = array_values(array_filter(array_map('trim', $rawSkills)));
        } else {
            $skills = [];
        }

        $payload = [
            'job_title' => $jobTitle,
            'skills' => $skills,
            'experience_level' => trim($params['experience_level'] ?? '') ?: null,
            'years_experience' => isset($params['years_experience']) && $params['years_experience'] !== '' ? (int) $params['years_experience'] : null,
            'education' => trim($params['education'] ?? '') ?: null,
            'state' => trim($params['state'] ?? '') ?: null,
            'country' => trim($params['country'] ?? '') ?: 'United States',
            'work_model' => trim($params['work_model'] ?? '') ?: null,
            'job_type' => trim($params['job_type'] ?? '') ?: null,
        ];

        return self::callML('/predict/salary', 'estimate_salary', $payload);
    }

    /**
     * Predict Candidate Market Segment from skills, education, experience, and optional CV path.
     */
    public static function predictCandidateSegment(array $candidateData)
    {
        $payload = [
            'skills' => trim($candidateData['skills'] ?? ''),
            'education' => trim($candidateData['education'] ?? ''),
            'experience' => trim($candidateData['experience'] ?? ''),
            'cv_file_path' => $candidateData['cv_file_path'] ?? null,
        ];
        return self::callML('/predict/candidate-segment', 'candidate_segment', $payload);
    }

    /**
     * Check whether a candidate has any real CV/profile/evaluation data for segmentation (fast SQL only).
     */
    public static function hasCandidateData($userId, ?array $profile = null)
    {
        if ($profile === null) {
            $profile = (new User())->getProfile($userId);
        }
        if (!$profile) {
            return false;
        }
        if (!empty(trim($profile['Bio'] ?? '')) || !empty(trim($profile['DesiredJobTitle'] ?? ''))) {
            return true;
        }

        try {
            $db = Database::getInstance()->getConnection();
            $cvStmt = $db->prepare("SELECT TOP 1 1 FROM CVs WHERE UserID = ? AND IsActive = 1");
            $cvStmt->execute([$userId]);
            if ($cvStmt->fetchColumn()) {
                return true;
            }
            $evalStmt = $db->prepare("SELECT TOP 1 1 FROM Evaluations WHERE UserID = ?");
            $evalStmt->execute([$userId]);
            if ($evalStmt->fetchColumn()) {
                return true;
            }
        } catch (\Throwable $e) {
        }

        return false;
    }

    /**
     * Aggregate a candidate's profile, evaluation skills, and latest CV, segment them, and save to UserProfiles.
     */
    public static function segmentAndSaveCandidate($userId, $cvFilePath = null)
    {
        self::ensureSchema();
        $userModel = new User();
        $profile = $userModel->getProfile($userId);
        if (!$profile || ($profile['Role'] ?? '') !== 'user') {
            return ['success' => false, 'error' => 'Candidate not found'];
        }

        $db = Database::getInstance()->getConnection();

        // Collect latest evaluation skills & target role
        $skillParts = [];
        $expParts = [];
        $eduParts = [];
        $sources = [];

        if (!empty($profile['DesiredJobTitle'])) {
            $expParts[] = $profile['DesiredJobTitle'];
            $skillParts[] = $profile['DesiredJobTitle'];
            $sources[] = 'المسمى الوظيفي';
        }
        if (!empty($profile['Bio'])) {
            $expParts[] = $profile['Bio'];
            $skillParts[] = $profile['Bio'];
            $sources[] = 'النبذة التعريفية';
        }

        try {
            $evalStmt = $db->prepare("SELECT TOP 1 EvaluationID, TargetRole FROM Evaluations WHERE UserID = ? ORDER BY EvaluatedAt DESC");
            $evalStmt->execute([$userId]);
            $latestEval = $evalStmt->fetch(PDO::FETCH_ASSOC);

            if ($latestEval) {
                if (!empty($latestEval['TargetRole'])) {
                    $expParts[] = $latestEval['TargetRole'];
                }
                $skStmt = $db->prepare("SELECT SkillName FROM EvaluationSkills WHERE EvaluationID = ?");
                $skStmt->execute([$latestEval['EvaluationID']]);
                $evalSkills = $skStmt->fetchAll(PDO::FETCH_COLUMN);
                if (!empty($evalSkills)) {
                    $skillParts[] = implode(', ', $evalSkills);
                    $sources[] = 'تقييم المهارات';
                }
            }

            if ($cvFilePath === null) {
                $cvStmt = $db->prepare("SELECT TOP 1 FilePath FROM CVs WHERE UserID = ? AND IsActive = 1 ORDER BY UploadedAt DESC");
                $cvStmt->execute([$userId]);
                $dbCvPath = $cvStmt->fetchColumn();
                if ($dbCvPath) {
                    $cvFilePath = $dbCvPath;
                }
            }
        } catch (\Throwable $e) {
            error_log('MLService candidate context fetch warning: ' . $e->getMessage());
        }

        if (!empty($cvFilePath)) {
            // Double-guard: verify even pre-existing CVs in DB are genuine resumes before segmenting
            $cvValidation = self::validateCV($cvFilePath, false);
            if (!is_array($cvValidation) || empty($cvValidation['is_valid_cv'])) {
                $cvFilePath = null;
            } else {
                $sources[] = 'ملف الـ CV';
            }
        }

        $skillsText = implode(', ', array_filter($skillParts));
        $eduText = implode(' ', array_filter($eduParts));
        $expText = implode(' | ', array_filter($expParts));

        // Do not guess a segment if candidate has neither a CV file nor meaningful profile/evaluation text
        if ($skillsText === '' && $eduText === '' && $expText === '' && empty($cvFilePath)) {
            return [
                'success' => false,
                'insufficient_data' => true,
                'error' => 'لا توجد سيرة ذاتية مرفوعة أو بيانات مهارات في حسابك بعد. ارفع الـ CV أو أضف نبذة في الإعدادات ليتم تصنيفك بدقة.',
            ];
        }

        $result = self::predictCandidateSegment([
            'skills' => $skillsText,
            'education' => $eduText,
            'experience' => $expText,
            'cv_file_path' => $cvFilePath,
        ]);

        if (!empty($result['success']) && isset($result['cluster_id'])) {
            $result['sources'] = array_values(array_unique($sources));
            self::saveCandidateSegment($userId, $result);
        }

        return $result;
    }

    /**
     * Save Candidate Market Segment into UserProfiles.
     */
    public static function saveCandidateSegment($userId, array $result)
    {
        self::ensureSchema();
        try {
            $db = Database::getInstance()->getConnection();
            $stmt = $db->prepare("
                UPDATE UserProfiles
                SET MLSegmentID = ?, MLSegmentName = ?, MLSegmentDesc = ?, MLSegmentedAt = GETDATE()
                WHERE UserID = ?
            ");
            $stmt->execute([
                (int) $result['cluster_id'],
                $result['cluster_name'] ?? '',
                $result['description'] ?? '',
                $userId,
            ]);
        } catch (\Throwable $e) {
            error_log('MLService saveCandidateSegment error: ' . $e->getMessage());
        }
    }

    /**
     * Clear saved Candidate Market Segment (when user has no profile/CV data).
     */
    public static function clearCandidateSegment($userId)
    {
        self::ensureSchema();
        try {
            $db = Database::getInstance()->getConnection();
            $stmt = $db->prepare("
                UPDATE UserProfiles
                SET MLSegmentID = NULL, MLSegmentName = NULL, MLSegmentDesc = NULL, MLSegmentedAt = NULL
                WHERE UserID = ?
            ");
            $stmt->execute([$userId]);
        } catch (\Throwable $e) {
        }
    }

    /**
     * Fetch training cluster profiles (FastAPI or local CSV fallback).
     */
    public static function getClusterProfiles()
    {
        $csvPath = __DIR__ . '/../../ml/models/cluster_profiles.csv';
        if (file_exists($csvPath) && ($fh = fopen($csvPath, 'r')) !== false) {
            $headers = fgetcsv($fh, 0, ',', '"', '\\');
            $rows = [];
            while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
                if ($headers && count($row) === count($headers)) {
                    $rows[] = array_combine($headers, $row);
                }
            }
            fclose($fh);
            return ['success' => true, 'profiles' => $rows];
        }

        return self::callML('/segmentation/profiles', 'profiles', [], 'GET');
    }

    /**
     * Arabic & English segment names dictionary for UI consistency.
     */
    public static function getSegmentArabicLabel($englishName, $clusterId = null)
    {
        $map = [
            0 => 'المهارات العامة والدعم الإداري',
            1 => 'الأعمال والإدارة التنفيذية',
            2 => 'المبيعات وخدمة العملاء',
            3 => 'الهندسة والتصنيع',
            4 => 'تقنية المعلومات والدعم الفني',
            5 => 'المحاسبة والمالية',
            6 => 'فنون الطهي والضيافة',
            7 => 'التسويق والعلاقات العامة',
            8 => 'التصميم والفنون الإبداعية',
            9 => 'الموارد البشرية',
        ];
        if ($clusterId !== null && isset($map[(int) $clusterId])) {
            return $map[(int) $clusterId];
        }
        return $englishName;
    }

    /**
     * Batch-score and rank applicant CVs for a single job using hiring_match_model.joblib.
     */
    public static function rankApplicantsForJob(array $job, array $applicants)
    {
        $payload = [
            'job' => [
                'title' => $job['Title'] ?? '',
                'description' => $job['Description'] ?? '',
                'requirements' => $job['Requirements'] ?? '',
                'skills' => $job['Skills'] ?? '',
                'experience_level' => $job['ExperienceLevel'] ?? 'mid',
            ],
            'applicants' => $applicants,
        ];

        return self::callML('/predict/rank-applicants', 'rank_applicants', $payload, 'POST', 25);
    }

    /**
     * Call FastAPI microservice first, falling back seamlessly to CLI Python execution.
     */
    private static function callML($endpoint, $cliTask, array $payload, $method = 'POST', $timeoutSec = 10)
    {
        if (self::isFastApiListening(0.25)) {
            $httpRes = self::httpRequest($endpoint, $method, $payload, $timeoutSec);
            if (is_array($httpRes) && !empty($httpRes['success'])) {
                $httpRes['engine'] = 'fastapi';
                return $httpRes;
            }
        }

        $cliRes = self::cliRequest($cliTask, $payload);
        if (is_array($cliRes)) {
            $cliRes['engine'] = 'cli_fallback';
            return $cliRes;
        }

        return ['success' => false, 'error' => 'ML inference unavailable'];
    }

    /**
     * Execute HTTP request against FASTAPI_URL.
     */
    private static function httpRequest($endpoint, $method = 'POST', $payload = null, $timeoutSec = 10)
    {
        $baseUrl = defined('FASTAPI_URL') ? rtrim(FASTAPI_URL, '/') : 'http://127.0.0.1:5000';
        $url = $baseUrl . $endpoint;

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(2, $timeoutSec));
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeoutSec);
            if ($method === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload ?? []));
                curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Accept: application/json']);
            }
            $body = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($body !== false && $code >= 200 && $code < 300) {
                $decoded = json_decode($body, true);
                return is_array($decoded) ? $decoded : null;
            }
            return null;
        }

        $opts = [
            'http' => [
                'method' => $method,
                'timeout' => $timeoutSec,
                'ignore_errors' => true,
            ],
        ];
        if ($method === 'POST') {
            $opts['http']['header'] = "Content-Type: application/json\r\nAccept: application/json\r\n";
            $opts['http']['content'] = json_encode($payload ?? []);
        }
        $ctx = stream_context_create($opts);
        $body = @file_get_contents($url, false, $ctx);
        if ($body !== false) {
            $decoded = json_decode($body, true);
            return is_array($decoded) ? $decoded : null;
        }
        return null;
    }

    /**
     * Run ml/cli_predict.py via proc_open as zero-config fallback when FastAPI daemon is not running.
     */
    private static function cliRequest($task, array $payload)
    {
        $scriptPath = realpath(__DIR__ . '/../../ml/cli_predict.py');
        if (!$scriptPath || !file_exists($scriptPath)) {
            return null;
        }

        $pythonBin = defined('ML_PYTHON_BIN') ? ML_PYTHON_BIN : 'python';
        $cmd = (stripos(PHP_OS, 'WIN') === 0)
            ? '"' . $pythonBin . '" "' . $scriptPath . '"'
            : escapeshellcmd($pythonBin) . ' ' . escapeshellarg($scriptPath);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $env = array_merge($_ENV ?: [], ['PYTHONIOENCODING' => 'utf-8']);
        $process = @proc_open($cmd, $descriptors, $pipes, dirname($scriptPath), $env);
        if (!is_resource($process)) {
            return null;
        }

        fwrite($pipes[0], json_encode(['task' => $task, 'payload' => $payload], JSON_UNESCAPED_UNICODE));
        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        proc_close($process);

        if (!empty($stdout)) {
            $decoded = json_decode(trim($stdout), true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        if (!empty($stderr)) {
            error_log('MLService CLI stderr: ' . $stderr);
        }
        return null;
    }
}
