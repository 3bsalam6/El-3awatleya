<?php
/**
 * العواطلية - Job Controller
 */

class JobController
{
    private $jobModel;

    public function __construct()
    {
        $this->jobModel = new Job();
    }

    /**
     * List jobs
     */
    public function index()
    {
        Auth::requireRole('user');

        $search = $_GET['search'] ?? null;
        $category = $_GET['category'] ?? null;
        $jobType = $_GET['type'] ?? null;

        $jobs = $this->jobModel->getActive($search, $category, $jobType);
        $user = (new User())->getProfile(Auth::id());

        require __DIR__ . '/../views/jobs/index.php';
    }

    /**
     * Show apply form
     */
    public function showApply()
    {
        Auth::requireRole('user');

        $jobId = $_GET['id'] ?? null;
        if (!$jobId) {
            header('Location: /jobs');
            exit;
        }

        $job = $this->jobModel->findById($jobId);
        if (!$job) {
            Session::flash('error', 'الوظيفة مش موجودة');
            header('Location: /jobs');
            exit;
        }

        $isRemovedAdmin = !empty($job['IsRemovedByAdmin']);
        $isJobClosed = empty($job['IsActive']) || $isRemovedAdmin;
        $appModel = new Application();
        $alreadyApplied = $appModel->hasApplied(Auth::id(), $jobId);
        $isExpired = !empty($job['ExpiresAt']) && strtotime($job['ExpiresAt']) <= time();
        $user = (new User())->getProfile(Auth::id());

        require __DIR__ . '/../views/jobs/apply.php';
    }

    /**
     * Handle apply POST
     */
    public function apply()
    {
        Auth::requireRole('user');
        header('Content-Type: application/json');

        try {
            $jobId = $_POST['job_id'] ?? null;
            $coverLetter = trim($_POST['cover_letter'] ?? '');

            if (!$jobId) {
                echo json_encode(['success' => false, 'message' => 'الوظيفة مش محددة']);
                return;
            }

            if (empty($coverLetter)) {
                echo json_encode(['success' => false, 'message' => 'لازم توضح ليه الوظيفة دي مناسبة ليك']);
                return;
            }

            $job = $this->jobModel->findById($jobId);
            if (!$job || empty($job['IsActive']) || !empty($job['IsRemovedByAdmin'])) {
                echo json_encode(['success' => false, 'message' => 'هذه الوظيفة غير متاحة حالياً للتقديم']);
                return;
            }

            if (!empty($job['ExpiresAt']) && strtotime($job['ExpiresAt']) <= time()) {
                echo json_encode(['success' => false, 'message' => 'عذراً، لقد انتهى موعد التقديم على هذه الوظيفة!']);
                return;
            }

            $appModel = new Application();

            if ($appModel->hasApplied(Auth::id(), $jobId)) {
                echo json_encode(['success' => false, 'message' => 'إنت قدمت على الوظيفة دي قبل كده']);
                return;
            }

            // Handle CV upload (mandatory CV authenticity & ATS-Friendly verification)
            $cvId = null;
            if (isset($_FILES['cv']) && $_FILES['cv']['error'] === UPLOAD_ERR_OK) {
                $uploadResult = $this->uploadCV($_FILES['cv'], true);
                if (is_array($uploadResult) && empty($uploadResult['success'])) {
                    echo json_encode([
                        'success' => false,
                        'message' => $uploadResult['message'] ?? 'فشل رفع الـ CV',
                        'ats_report' => $uploadResult['ats_report'] ?? null,
                    ]);
                    return;
                }
                $cvId = is_array($uploadResult) ? ($uploadResult['cv_id'] ?? null) : $uploadResult;
                if (!$cvId) {
                    echo json_encode(['success' => false, 'message' => 'فشل رفع الـ CV، تأكد أن الملف بصيغة PDF أو Word وحجمه أقل من 5MB']);
                    return;
                }
            } else {
                // Check if user has an existing active CV
                $db = Database::getInstance()->getConnection();
                $stmt = $db->prepare("SELECT TOP 1 CVID FROM CVs WHERE UserID = ? AND IsActive = 1 ORDER BY UploadedAt DESC");
                $stmt->execute([Auth::id()]);
                $cvId = $stmt->fetchColumn();
            }

            if (!$cvId) {
                echo json_encode(['success' => false, 'message' => 'لازم ترفع الـ CV بتاعك (PDF أو Word) للتقديم']);
                return;
            }

            $applicationId = $appModel->apply(Auth::id(), $jobId, $cvId, $coverLetter);

            if ($applicationId) {
                // Log activity
                try {
                    $db = Database::getInstance()->getConnection();
                    $stmt = $db->prepare("INSERT INTO ActivityLogs (UserID, Action, Details) VALUES (?, 'apply', ?)");
                    $stmt->execute([Auth::id(), "تقديم على وظيفة: " . ($job['Title'] ?? 'وظيفة')]);
                } catch (\Exception $e) {}

                echo json_encode(['success' => true, 'message' => 'تم التقديم بنجاح! 🎉']);
            } else {
                echo json_encode(['success' => false, 'message' => 'حصلت مشكلة أثناء التقديم، حاول تاني']);
            }
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'message' => 'حدث خطأ: ' . $e->getMessage()]);
        }
    }

    /**
     * Upload CV file with authenticity & optional ATS-Friendly validation
     */
    private function uploadCV($file, $requireAts = false)
    {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'doc', 'docx'])) {
            return ['success' => false, 'message' => 'صيغة الملف غير مدعومة. الصيغ المسموحة: PDF, DOC, DOCX'];
        }

        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > MAX_FILE_SIZE) {
            return ['success' => false, 'message' => 'حجم الملف غير مناسب (الحد الأقصى 5MB)'];
        }

        $uploadDir = __DIR__ . '/../../public/uploads/cvs/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $fileName = 'cv_' . Auth::id() . '_' . time() . '.' . $ext;
        $filePath = $uploadDir . $fileName;

        $moved = is_uploaded_file($file['tmp_name'])
            ? move_uploaded_file($file['tmp_name'], $filePath)
            : copy($file['tmp_name'], $filePath);

        if ($moved) {
            $cvCheck = MLService::validateCV($filePath, $requireAts);
            if (is_array($cvCheck) && isset($cvCheck['is_valid_cv']) && !$cvCheck['is_valid_cv']) {
                @unlink($filePath);
                return [
                    'success' => false,
                    'message' => $cvCheck['reason'] ?? 'تم رفض السيرة الذاتية لأنها غير صالحة أو غير متوافقة مع الـ ATS.',
                    'ats_report' => $cvCheck,
                ];
            }

            $db = Database::getInstance()->getConnection();
            $stmt = $db->prepare("
                INSERT INTO CVs (UserID, FileName, FilePath, FileSize, FileType, IsActive)
                VALUES (?, ?, ?, ?, ?, 1)
            ");
            $stmt->execute([Auth::id(), $fileName, '/public/uploads/cvs/' . $fileName, $size, $ext]);
            return ['success' => true, 'cv_id' => $db->lastInsertId()];
        }

        return ['success' => false, 'message' => 'فشل حفظ ملف السيرة الذاتية على السيرفر'];
    }

    /**
     * AJAX endpoint: Suggest complementary skills using Skill Co-occurrence Mining.
     */
    public function suggestSkillsAjax()
    {
        header('Content-Type: application/json');
        if (!Auth::check()) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'يجب تسجيل الدخول أولاً']);
            return;
        }

        $rawSkills = $_POST['skills'] ?? '';
        $decoded = is_string($rawSkills) ? json_decode($rawSkills, true) : null;
        $skillsInput = is_array($decoded) ? $decoded : $rawSkills;
        $topN = isset($_POST['top_n']) ? (int) $_POST['top_n'] : 8;

        $res = MLService::suggestRelatedSkills($skillsInput, $topN);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
    }

    /**
     * AJAX endpoint: Estimate expected salary range using LightGBM Salary Estimator.
     */
    public function estimateSalaryAjax()
    {
        header('Content-Type: application/json');
        if (!Auth::check()) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'يجب تسجيل الدخول أولاً']);
            return;
        }

        $res = MLService::estimateSalary([
            'job_title' => $_POST['job_title'] ?? $_POST['title'] ?? '',
            'skills' => $_POST['skills'] ?? '',
            'experience_level' => $_POST['experience_level'] ?? '',
            'years_experience' => $_POST['years_experience'] ?? null,
            'education' => $_POST['education'] ?? '',
            'job_type' => $_POST['job_type'] ?? '',
            'work_model' => $_POST['work_model'] ?? '',
            'state' => $_POST['state'] ?? '',
            'country' => $_POST['country'] ?? 'United States',
        ]);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
    }
}
