<?php
/**
 * العواطلية - Evaluation Controller
 */

class EvaluationController
{
    private $db;
    private $userModel;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
        $this->userModel = new User();
        MLService::ensureSchema();
    }

    /**
     * Show evaluation result page
     */
    public function showResult()
    {
        Auth::requireRole('user');
        $userId = Auth::id();
        $user = $this->userModel->getProfile($userId);

        // Fetch latest evaluation for this user
        $stmt = $this->db->prepare("
            SELECT TOP 1 *
            FROM Evaluations
            WHERE UserID = ?
            ORDER BY EvaluatedAt DESC
        ");
        $stmt->execute([$userId]);
        $evaluation = $stmt->fetch(PDO::FETCH_ASSOC);

        $skills = [];
        $courses = [];
        $atsReport = Session::get('last_ats_report');
        $evalMLMeta = Session::get('last_eval_ml_meta');
        $relatedSkills = [];

        if ($evaluation) {
            $evalId = $evaluation['EvaluationID'];

            $sStmt = $this->db->prepare("SELECT * FROM EvaluationSkills WHERE EvaluationID = ? ORDER BY ScorePercent DESC");
            $sStmt->execute([$evalId]);
            $skills = $sStmt->fetchAll(PDO::FETCH_ASSOC);

            $cStmt = $this->db->prepare("SELECT * FROM RecommendedCourses WHERE EvaluationID = ?");
            $cStmt->execute([$evalId]);
            $courses = $cStmt->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($evalMLMeta['related_skills']) && is_array($evalMLMeta['related_skills'])) {
                $relatedSkills = $evalMLMeta['related_skills'];
            } else {
                $seedSkills = [];
                foreach ($skills as $skRow) {
                    if ((int)($skRow['ScorePercent'] ?? 0) >= 50) {
                        $seedSkills[] = $skRow['SkillName'];
                    }
                }
                if (empty($seedSkills) && !empty($skills)) {
                    $seedSkills = array_column(array_slice($skills, 0, 5), 'SkillName');
                }
                if (!empty($seedSkills)) {
                    $relRes = MLService::suggestRelatedSkills($seedSkills, 8);
                    if (!empty($relRes['success']) && !empty($relRes['suggested_skills'])) {
                        $relatedSkills = $relRes['suggested_skills'];
                    }
                }
            }
        }

        require __DIR__ . '/../views/evaluation/result.php';
    }

    /**
     * Evaluate uploaded CV POST
     */
    public function evaluate()
    {
        Auth::requireRole('user');
        $userId = Auth::id();

        $targetSelection = trim($_POST['job_title'] ?? '');
        $customJobTitle = trim($_POST['custom_job_title'] ?? '');

        $targetRole = 'Full Stack Developer';
        $jobDescription = '';
        $jobRequirements = '';
        $jobSkills = '';
        $isCustomRole = true;

        $roleSlugMap = [
            'frontend'         => 'Frontend Developer',
            'backend'          => 'Backend Developer',
            'fullstack'        => 'Full Stack Developer',
            'mobile'           => 'Mobile Developer',
            'data_scientist'   => 'Data Scientist',
            'data_analyst'     => 'Data Analyst',
            'ml_engineer'      => 'Machine Learning Engineer',
            'devops'           => 'DevOps Engineer',
            'ui_ux'            => 'UI/UX Designer',
            'cyber_security'   => 'Cybersecurity Analyst',
            'qa'               => 'QA Software Tester',
            'product_manager'  => 'Product Manager',
            'graphic_designer' => 'Graphic Designer',
        ];

        if ($targetSelection === 'other') {
            if (mb_strlen($customJobTitle) < 2) {
                Session::flash('error', 'يرجى كتابة اسم الوظيفة المخصصة عند اختيار "أخرى".');
                Session::redirect('/dashboard');
                return;
            }
            $targetRole = $customJobTitle;
            $isCustomRole = true;
        } elseif (strpos($targetSelection, 'job:') === 0) {
            $selectedJobId = (int)substr($targetSelection, 4);
            $jobRow = $selectedJobId ? (new Job())->findById($selectedJobId) : null;
            if ($jobRow) {
                $targetRole = $jobRow['Title'];
                $jobDescription = $jobRow['Description'] ?? '';
                $jobRequirements = $jobRow['Requirements'] ?? '';
                $jobSkills = $jobRow['Skills'] ?? '';
                $isCustomRole = false;
            }
        } elseif (isset($roleSlugMap[$targetSelection])) {
            $targetRole = $roleSlugMap[$targetSelection];
            $isCustomRole = true;
        } elseif (!empty($targetSelection)) {
            $targetRole = $targetSelection;
            $isCustomRole = true;
        }

        if (!isset($_FILES['cv']) || $_FILES['cv']['error'] !== UPLOAD_ERR_OK) {
            Session::flash('error', 'برجاء اختيار ملف السيرة الذاتية (PDF, DOC, DOCX)');
            Session::redirect('/dashboard');
            return;
        }

        $file = $_FILES['cv'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, ['pdf', 'doc', 'docx'])) {
            Session::flash('error', 'نوع الملف غير مدعوم. المسموح: PDF, DOC, DOCX');
            Session::redirect('/dashboard');
            return;
        }

        $uploadDir = __DIR__ . '/../../public/uploads/cvs/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $fileName = 'cv_' . $userId . '_' . time() . '.' . $ext;
        $destPath = $uploadDir . $fileName;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            Session::flash('error', 'فشل في رفع الملف، حاول مرة تانية');
            Session::redirect('/dashboard');
            return;
        }

        // Mandatory ATS-Friendly & CV authenticity validation before accepting/storing
        $requireAts = true;
        $cvCheck = MLService::validateCV($destPath, $requireAts, $ext);
        if (is_array($cvCheck) && isset($cvCheck['is_valid_cv']) && !$cvCheck['is_valid_cv']) {
            @unlink($destPath);
            Session::flash('error', $cvCheck['reason'] ?? 'تم رفض الملف: السيرة الذاتية غير صالحة أو لا تطابق شروط الـ ATS.');
            if (!empty($cvCheck['checks'])) {
                Session::flash('ats_failed_checks', $cvCheck['checks']);
            }
            Session::redirect('/dashboard');
            return;
        }
        if (is_array($cvCheck) && !empty($cvCheck['success'])) {
            Session::set('last_ats_report', $cvCheck);
        }

        // Run ML CV-to-Job Evaluator (Supervised Classifier + TF-IDF Match + Skill Gap + Dynamic Courses)
        $mlEval = MLService::evaluateCVForJob([
            'cv_file_path'     => $destPath,
            'target_role'      => $targetRole,
            'job_description'  => $jobDescription,
            'job_requirements' => $jobRequirements,
            'job_skills'       => $jobSkills,
            'is_custom_role'   => $isCustomRole,
            'require_ats'      => $requireAts,
        ]);

        if (empty($mlEval['success']) || (isset($mlEval['is_valid_cv']) && !$mlEval['is_valid_cv'])) {
            @unlink($destPath);
            Session::flash('error', $mlEval['reason'] ?? 'تعذر تقييم السيرة الذاتية، تأكد من صلاحية الملف.');
            Session::redirect('/dashboard');
            return;
        }

        // Insert into CVs only after validation & ML check succeed
        $cvStmt = $this->db->prepare("
            INSERT INTO CVs (UserID, FileName, FilePath, FileSize, FileType, IsActive, UploadedAt)
            VALUES (?, ?, ?, ?, ?, 1, GETDATE())
        ");
        $cvStmt->execute([$userId, $file['name'], $destPath, $file['size'], $ext]);
        $cvId = $this->db->lastInsertId();

        $resolvedRoleName = $mlEval['target_role'] ?? $targetRole;
        $overallScore = (int)($mlEval['overall_score'] ?? 50);
        $verdict = $mlEval['verdict'] ?? 'good';
        $summary = $mlEval['summary'] ?? "تم تقييم السيرة الذاتية لوظيفة {$resolvedRoleName} بنسبة {$overallScore}%.";
        $isLow = !empty($mlEval['is_low_score']) ? 1 : 0;

        // Insert Evaluation
        $evalStmt = $this->db->prepare("
            INSERT INTO Evaluations (UserID, CVID, TargetRole, OverallScore, Verdict, Summary, IsLowScore, EvaluatedAt)
            VALUES (?, ?, ?, ?, ?, ?, ?, GETDATE())
        ");
        $evalStmt->execute([$userId, $cvId, $resolvedRoleName, $overallScore, $verdict, $summary, $isLow]);
        $evalId = $this->db->lastInsertId();

        // Insert Dynamic Evaluation Skills extracted against the CV
        $skStmt = $this->db->prepare("
            INSERT INTO EvaluationSkills (EvaluationID, SkillName, ScorePercent, Level)
            VALUES (?, ?, ?, ?)
        ");
        foreach ($mlEval['skills'] ?? [] as $sk) {
            $skStmt->execute([$evalId, $sk['name'], (int)$sk['score'], $sk['level']]);
        }

        // Insert Dynamic Recommended Courses targeting weak/missing skills
        $crsStmt = $this->db->prepare("
            INSERT INTO RecommendedCourses (EvaluationID, CourseName, Provider, CourseURL, SkillTargeted, Description, IsFree)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($mlEval['recommended_courses'] ?? [] as $crs) {
            $crsStmt->execute([
                $evalId,
                $crs['course_name'],
                $crs['provider'],
                $crs['course_url'],
                $crs['skill_targeted'],
                $crs['description'],
                !empty($crs['is_free']) ? 1 : 0,
            ]);
        }

        $matchedSkills = $mlEval['matched_skills'] ?? [];
        $relatedSkills = [];
        if (!empty($matchedSkills)) {
            $relRes = MLService::suggestRelatedSkills($matchedSkills, 8);
            if (!empty($relRes['success']) && !empty($relRes['suggested_skills'])) {
                $relatedSkills = $relRes['suggested_skills'];
            }
        }

        Session::set('last_eval_ml_meta', [
            'crawler_info'        => $mlEval['crawler_info'] ?? null,
            'matched_skills'      => $matchedSkills,
            'missing_skills'      => $mlEval['missing_skills'] ?? [],
            'related_skills'      => $relatedSkills,
            'cosine_similarity'   => $mlEval['cosine_similarity'] ?? null,
            'predicted_cv_domain' => $mlEval['predicted_cv_domain'] ?? null,
        ]);

        // Run Candidate Market Segmentation ML model using uploaded CV + profile + evaluated skills
        MLService::segmentAndSaveCandidate($userId, $destPath);

        // Log Activity
        $logStmt = $this->db->prepare("
            INSERT INTO ActivityLogs (UserID, Action, EntityType, EntityID, Details, CreatedAt)
            VALUES (?, 'evaluate_cv', 'Evaluation', ?, ?, GETDATE())
        ");
        $logStmt->execute([$userId, $evalId, "قام بتقييم السيرة الذاتية لوظيفة {$resolvedRoleName} بالـ AI بنتيجة {$overallScore}%"]);

        Session::redirect('/evaluation');
    }
}
