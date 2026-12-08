<?php
/**
 * العواطلية - User Controller (Settings & Profile)
 */

class UserController
{
    private $userModel;

    public function __construct()
    {
        $this->userModel = new User();
        MLService::ensureSchema();
    }

    /**
     * Show settings page
     */
    public function settings()
    {
        Auth::requireRole('user');
        $user = $this->userModel->getProfile(Auth::id());
        $pendingRequests = $this->userModel->getPendingRequestsForUser(Auth::id());
        $pendingNameChange = $pendingRequests['FullName'] ?? null;
        require __DIR__ . '/../views/user/settings.php';
    }

    /**
     * Update profile POST
     */
    public function updateProfile()
    {
        Auth::requireRole('user');
        header('Content-Type: application/json');

        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $bio = trim($_POST['bio'] ?? '');
        $rawYearsExp = $_POST['years_exp'] ?? 0;
        $linkedin = trim($_POST['linkedin'] ?? '');
        $github = trim($_POST['github'] ?? '');
        $portfolio = trim($_POST['portfolio'] ?? '');

        if (empty($name)) {
            echo json_encode(['success' => false, 'message' => 'الاسم مطلوب']);
            return;
        }

        // Point 7: Experience cannot be negative
        if ((int)$rawYearsExp < 0) {
            echo json_encode(['success' => false, 'message' => 'سنوات الخبرة لا يمكن أن تكون بالسالب']);
            return;
        }
        $yearsExp = max(0, min(60, (int)$rawYearsExp));

        // Point 8: Bio character limit (max 500 characters)
        if (mb_strlen($bio) > 500) {
            echo json_encode(['success' => false, 'message' => 'نبذة عنك يجب ألا تتجاوز 500 حرف (المكتوب حالياً: ' . mb_strlen($bio) . ' حرف)']);
            return;
        }

        // Point 9: GitHub and LinkedIn are REQUIRED, portfolio optional
        if (empty($linkedin)) {
            echo json_encode(['success' => false, 'message' => 'رابط حساب LinkedIn مطلوب وإجباري']);
            return;
        }
        if (!filter_var($linkedin, FILTER_VALIDATE_URL) || stripos($linkedin, 'linkedin.com') === false) {
            echo json_encode(['success' => false, 'message' => 'يرجى إدخال رابط LinkedIn صحيح (مثال: https://linkedin.com/in/username)']);
            return;
        }

        if (empty($github)) {
            echo json_encode(['success' => false, 'message' => 'رابط حساب GitHub مطلوب وإجباري']);
            return;
        }
        if (!filter_var($github, FILTER_VALIDATE_URL) || stripos($github, 'github.com') === false) {
            echo json_encode(['success' => false, 'message' => 'يرجى إدخال رابط GitHub صحيح (مثال: https://github.com/username)']);
            return;
        }

        if (!empty($portfolio) && !filter_var($portfolio, FILTER_VALIDATE_URL)) {
            echo json_encode(['success' => false, 'message' => 'يرجى إدخال رابط معرض أعمال (Portfolio) صحيح يبدأ بـ https://']);
            return;
        }

        // Validate Egyptian phone format if provided
        if (!empty($phone) && !preg_match('/^01[0125][0-9]{8}$/', $phone)) {
            echo json_encode(['success' => false, 'message' => 'رقم الموبايل يجب أن يكون رقماً مصرياً صحيحاً مكوناً من 11 رقماً ويبدأ بـ 01']);
            return;
        }

        // Handle avatar upload if included in profile form
        if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
            $this->processAvatarUpload(Auth::id());
        }

        $currentUser = $this->userModel->findById(Auth::id());
        $currentProfile = $this->userModel->getProfile(Auth::id());
        $currentPhone = $currentProfile['Phone'] ?? '';

        $isNameChanged = ($name !== $currentUser['FullName']);
        $isPhoneChanged = (!empty($phone) && $phone !== $currentPhone);

        // Update non-sensitive profile fields immediately (preserves Phone in DB)
        $this->userModel->updateUserProfileNonSensitive(Auth::id(), [
            'city'      => $city,
            'bio'       => $bio,
            'years_exp' => $yearsExp,
            'linkedin'  => $linkedin,
            'github'    => $github,
            'portfolio' => $portfolio,
        ]);

        // Refresh Candidate Market Segmentation based on updated profile/bio
        $segRes = MLService::segmentAndSaveCandidate(Auth::id());
        if (!empty($segRes['insufficient_data'])) {
            MLService::clearCandidateSegment(Auth::id());
        }

        $pendingParts = [];

        // Point 5: FullName and Phone require admin approval
        if ($isNameChanged) {
            $this->userModel->requestNameChange(Auth::id(), 'FullName', $currentUser['FullName'], $name);
            $pendingParts[] = 'الاسم إلى "' . $name . '"';
        }

        if ($isPhoneChanged) {
            $this->userModel->requestNameChange(Auth::id(), 'Phone', $currentPhone, $phone);
            $pendingParts[] = 'رقم الموبايل إلى "' . $phone . '"';
        }

        if (!empty($pendingParts)) {
            echo json_encode([
                'success' => true,
                'pending' => true,
                'message' => 'تم حفظ البيانات! طلب تعديل (' . implode(' و ', $pendingParts) . ') تم إرساله للإدارة للموافقة عليه ⏳'
            ]);
        } else {
            echo json_encode(['success' => true, 'message' => 'تم حفظ التغييرات بنجاح ✅']);
        }
    }

    /**
     * Upload user avatar via AJAX
     */
    public function uploadAvatar()
    {
        Auth::requireLogin();
        header('Content-Type: application/json');

        $res = $this->processAvatarUpload(Auth::id());
        echo json_encode($res);
    }

    /**
     * Process avatar upload helper
     */
    private function processAvatarUpload($userId)
    {
        if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'لم يتم تحديد أي صورة صالحة للرفع'];
        }

        $file = $_FILES['avatar'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

        if (!in_array($ext, $allowed)) {
            return ['success' => false, 'message' => 'نوع الملف غير مدعوم. المسموح: JPG, PNG, WEBP, GIF'];
        }

        if ($file['size'] > 5 * 1024 * 1024) {
            return ['success' => false, 'message' => 'حجم الصورة كبير جداً (الحد الأقصى: 5 ميجابايت)'];
        }

        $uploadDir = __DIR__ . '/../../public/uploads/avatars/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $fileName = 'avatar_' . $userId . '_' . time() . '.' . $ext;
        $destPath = $uploadDir . $fileName;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            return ['success' => false, 'message' => 'فشل في حفظ الصورة على الخادم'];
        }

        $webPath = '/public/uploads/avatars/' . $fileName;
        $this->userModel->updateProfilePicture($userId, $webPath);

        // If employer role, sync company logo as well
        $user = $this->userModel->findById($userId);
        if ($user && $user['Role'] === 'employer') {
            $this->userModel->updateCompanyLogo($userId, $webPath);
        }

        return [
            'success' => true,
            'avatar_url' => $webPath,
            'message' => 'تم رفع وتحديث الصورة بنجاح! 📸'
        ];
    }

    /**
     * Delete user avatar
     */
    public function deleteAvatar()
    {
        Auth::requireLogin();
        header('Content-Type: application/json');

        $userId = Auth::id();
        $this->userModel->deleteProfilePicture($userId);

        $user = $this->userModel->findById($userId);
        if ($user && $user['Role'] === 'employer') {
            $this->userModel->deleteCompanyLogo($userId);
        }

        echo json_encode([
            'success' => true,
            'message' => 'تم حذف الصورة واستعادة الرمز الافتراضي بنجاح'
        ]);
    }

    /**
     * Change email POST (requires Admin approval)
     */
    public function changeEmail()
    {
        Auth::requireLogin();
        header('Content-Type: application/json');

        $newEmail = trim($_POST['new_email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($newEmail) || empty($password)) {
            echo json_encode(['success' => false, 'message' => 'لازم تملا كل الحقول']);
            return;
        }

        if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'صيغة البريد الإلكتروني غير صحيحة']);
            return;
        }

        $user = $this->userModel->findById(Auth::id());
        if (!password_verify($password, $user['PasswordHash'])) {
            echo json_encode(['success' => false, 'message' => 'كلمة المرور الحالية غير صحيحة']);
            return;
        }

        if (strtolower($newEmail) === strtolower($user['Email'])) {
            echo json_encode(['success' => false, 'message' => 'البريد الإلكتروني الجديد هو نفس بريدك الحالي']);
            return;
        }

        // Check if new email already taken
        $existing = $this->userModel->findByEmail($newEmail);
        if ($existing && $existing['UserID'] != Auth::id()) {
            echo json_encode(['success' => false, 'message' => 'البريد الإلكتروني ده مستخدم بالفعل بحساب آخر']);
            return;
        }

        // Point 5: Changing email requires admin approval!
        $this->userModel->requestNameChange(Auth::id(), 'Email', $user['Email'], $newEmail);

        echo json_encode([
            'success' => true,
            'email_pending' => true,
            'message' => 'تم إرسال طلب تغيير البريد الإلكتروني إلى "' . $newEmail . '" لإدارة المنصة للمراجعة والموافقة عليه ⏳'
        ]);
    }

    /**
     * Change password POST
     */
    public function changePassword()
    {
        Auth::requireLogin();
        header('Content-Type: application/json');

        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
            echo json_encode(['success' => false, 'message' => 'لازم تملا كل الحقول']);
            return;
        }

        if ($newPassword !== $confirmPassword) {
            echo json_encode(['success' => false, 'message' => 'الباسوردات الجديدة مش متطابقين']);
            return;
        }

        if (strlen($newPassword) < 6 || strlen($newPassword) > 30) {
            echo json_encode(['success' => false, 'message' => 'الباسورد لازم يكون بين 6 و 30 حرفاً']);
            return;
        }

        // Point 10: New password must be different from current password
        if ($currentPassword === $newPassword) {
            echo json_encode(['success' => false, 'message' => 'كلمة المرور الجديدة يجب أن تكون مختلفة عن كلمة المرور الحالية']);
            return;
        }

        $user = $this->userModel->findById(Auth::id());
        if (!password_verify($currentPassword, $user['PasswordHash'])) {
            echo json_encode(['success' => false, 'message' => 'الباسورد الحالي غلط']);
            return;
        }

        if (password_verify($newPassword, $user['PasswordHash'])) {
            echo json_encode(['success' => false, 'message' => 'كلمة المرور الجديدة يجب أن تكون مختلفة عن كلمة المرور الحالية']);
            return;
        }

        $this->userModel->updatePassword(Auth::id(), $newPassword);
        echo json_encode(['success' => true, 'message' => 'تم تغيير الباسورد بنجاح ✅']);
    }

    /**
     * Toggle OTP POST
     */
    public function toggleOTP()
    {
        Auth::requireLogin();
        header('Content-Type: application/json');

        $enabled = (bool)($_POST['enabled'] ?? false);

        // Admin can't disable OTP
        if (Auth::isAdmin() && !$enabled) {
            echo json_encode(['success' => false, 'message' => 'الأدمن مينفعش يعطل OTP']);
            return;
        }

        $this->userModel->updateOTPSetting(Auth::id(), $enabled);
        Session::set('otp_enabled', $enabled);

        $msg = $enabled ? 'تم تفعيل التحقق بـ OTP ✅' : 'تم تعطيل التحقق بـ OTP';
        echo json_encode(['success' => true, 'message' => $msg]);
    }

    /**
     * Show applications page
     */
    public function applications()
    {
        Auth::requireRole('user');
        $applicationModel = new Application();
        $applications = $applicationModel->getByUser(Auth::id());
        $user = $this->userModel->getProfile(Auth::id());
        require __DIR__ . '/../views/user/applications.php';
    }

    /**
     * Show ATS CV Builder & Editor page (replaces old Enhancements page)
     */
    public function cvBuilder()
    {
        Auth::requireRole('user');
        $user = $this->userModel->getProfile(Auth::id());

        $db = Database::getInstance()->getConnection();
        $cvStmt = $db->prepare("SELECT TOP 1 CVID, FileName, FilePath, FileType, UploadedAt FROM CVs WHERE UserID = ? AND IsActive = 1 ORDER BY UploadedAt DESC");
        $cvStmt->execute([Auth::id()]);
        $latestCV = $cvStmt->fetch(PDO::FETCH_ASSOC);

        require __DIR__ . '/../views/user/cv-builder.php';
    }

    /**
     * Parse saved or uploaded CV into editable ATS CV Builder fields
     */
    public function parseCvForBuilder()
    {
        Auth::requireRole('user');
        header('Content-Type: application/json');

        try {
            $userId = Auth::id();
            $source = $_POST['source'] ?? 'upload';
            $tempPath = null;
            $targetPath = null;

            if ($source === 'saved') {
                $db = Database::getInstance()->getConnection();
                $stmt = $db->prepare("SELECT TOP 1 FilePath FROM CVs WHERE UserID = ? AND IsActive = 1 ORDER BY UploadedAt DESC");
                $stmt->execute([$userId]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$row || empty($row['FilePath'])) {
                    echo json_encode(['success' => false, 'message' => 'لا توجد سيرة ذاتية محفوظة في حسابك حالياً']);
                    return;
                }
                $targetPath = $row['FilePath'];
            } else {
                if (!isset($_FILES['cv']) || $_FILES['cv']['error'] !== UPLOAD_ERR_OK) {
                    echo json_encode(['success' => false, 'message' => 'برجاء اختيار ملف سيرة ذاتية (PDF أو DOCX)']);
                    return;
                }
                $file = $_FILES['cv'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['pdf', 'docx'], true)) {
                    echo json_encode(['success' => false, 'message' => 'الصيغ المدعومة للاستيراد والتعديل هي PDF و DOCX فقط']);
                    return;
                }
                $tempPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cv_parse_' . $userId . '_' . time() . '.' . $ext;
                if (!move_uploaded_file($file['tmp_name'], $tempPath)) {
                    echo json_encode(['success' => false, 'message' => 'تعذر قراءة الملف المرفوع']);
                    return;
                }
                $targetPath = $tempPath;
            }

            $parsed = MLService::parseCVForBuilder($targetPath);
            if ($tempPath && file_exists($tempPath)) {
                @unlink($tempPath);
            }

            if (empty($parsed['success'])) {
                echo json_encode([
                    'success' => false,
                    'message' => $parsed['error'] ?? 'تعذر استخراج بيانات السيرة الذاتية'
                ]);
                return;
            }

            echo json_encode($parsed, JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            error_log('parseCvForBuilder error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'حدث خطأ أثناء قراءة السيرة الذاتية']);
        }
    }

    /**
     * Generate an ATS-Friendly CV in Word (.docx) or PDF (.pdf), either download or save to account
     */
    public function generateCvBuilder()
    {
        Auth::requireRole('user');

        try {
            $userId = Auth::id();
            $format = strtolower(trim($_POST['format'] ?? 'pdf')) === 'docx' ? 'docx' : 'pdf';
            $mode = ($_POST['mode'] ?? 'download') === 'save' ? 'save' : 'download';

            $cvData = [
                'full_name'      => trim($_POST['full_name'] ?? ''),
                'target_role'    => trim($_POST['target_role'] ?? ''),
                'email'          => trim($_POST['email'] ?? ''),
                'phone'          => trim($_POST['phone'] ?? ''),
                'location'       => trim($_POST['location'] ?? ''),
                'linkedin'       => trim($_POST['linkedin'] ?? ''),
                'github'         => trim($_POST['github'] ?? ''),
                'portfolio'      => trim($_POST['portfolio'] ?? ''),
                'summary'        => trim($_POST['summary'] ?? ''),
                'skills'         => trim($_POST['skills'] ?? ''),
                'experience'     => trim($_POST['experience'] ?? ''),
                'projects'       => trim($_POST['projects'] ?? ''),
                'education'      => trim($_POST['education'] ?? ''),
                'certifications' => trim($_POST['certifications'] ?? ''),
                'languages'      => trim($_POST['languages'] ?? ''),
            ];

            if ($cvData['full_name'] === '' || $cvData['email'] === '' || $cvData['skills'] === '' || $cvData['education'] === '' || ($cvData['experience'] === '' && $cvData['projects'] === '')) {
                header('Content-Type: application/json');
                http_response_code(422);
                echo json_encode([
                    'success' => false,
                    'message' => 'يرجى استكمال الحقول الأساسية (الاسم، البريد، المهارات، التعليم، والخبرات أو المشاريع).'
                ]);
                return;
            }

            $fileName = 'cv_' . $userId . '_' . time() . '.' . $format;
            if ($mode === 'save') {
                $uploadDir = __DIR__ . '/../../public/uploads/cvs/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $destPath = $uploadDir . $fileName;
            } else {
                $destPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ats_' . $fileName;
            }

            $genRes = MLService::generateATSCV($cvData, $destPath, $format);
            if (empty($genRes['success']) || !file_exists($destPath)) {
                @unlink($destPath);
                header('Content-Type: application/json');
                http_response_code(422);
                echo json_encode([
                    'success' => false,
                    'message' => $genRes['error'] ?? 'تعذر إنشاء ملف السيرة الذاتية'
                ]);
                return;
            }

            if ($mode === 'save') {
                $db = Database::getInstance()->getConnection();
                $safeTitleName = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $cvData['full_name']);
                $displayFileName = 'ATS_CV_' . trim($safeTitleName, '_') . '.' . $format;
                if ($displayFileName === 'ATS_CV_.' . $format) {
                    $displayFileName = 'ATS_CV.' . $format;
                }

                $cvStmt = $db->prepare("
                    INSERT INTO CVs (UserID, FileName, FilePath, FileSize, FileType, IsActive, UploadedAt)
                    VALUES (?, ?, ?, ?, ?, 1, GETDATE())
                ");
                $cvStmt->execute([$userId, $displayFileName, $destPath, (int) filesize($destPath), $format]);

                MLService::segmentAndSaveCandidate($userId, $destPath);

                try {
                    $logStmt = $db->prepare("INSERT INTO ActivityLogs (UserID, Action, EntityType, EntityID, Details, CreatedAt) VALUES (?, 'build_ats_cv', 'CV', ?, ?, GETDATE())");
                    $logStmt->execute([$userId, (int) $db->lastInsertId(), "إنشاء وحفظ سيرة ذاتية متوافقة مع ATS بصيغة " . strtoupper($format)]);
                } catch (\Throwable $e) {}

                header('Content-Type: application/json');
                echo json_encode([
                    'success'      => true,
                    'message'      => 'تم إنشاء السيرة الذاتية وحفظها كـ CV أساسي في حسابك بنجاح! 🎉',
                    'download_url' => '/public/uploads/cvs/' . $fileName,
                    'file_name'    => $displayFileName,
                    'ats_report'   => $genRes['ats_report'] ?? null,
                ], JSON_UNESCAPED_UNICODE);
                return;
            }

            // Direct download mode
            $safeDownloadName = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $cvData['full_name']);
            $downloadName = ($safeDownloadName ? trim($safeDownloadName, '_') . '_' : '') . 'ATS_CV.' . $format;
            $mime = $format === 'docx'
                ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
                : 'application/pdf';

            header('Content-Type: ' . $mime);
            header('Content-Disposition: attachment; filename="' . $downloadName . '"');
            header('Content-Length: ' . filesize($destPath));
            header('Cache-Control: no-store, no-cache');
            readfile($destPath);
            @unlink($destPath);
        } catch (\Throwable $e) {
            error_log('generateCvBuilder error: ' . $e->getMessage());
            header('Content-Type: application/json');
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'حدث خطأ أثناء إنشاء السيرة الذاتية']);
        }
    }

    /**
     * Legacy enhancements view handler (kept for backward compatibility)
     */
    public function enhancements()
    {
        Auth::requireRole('user');
        $user = $this->userModel->getProfile(Auth::id());

        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("
            SELECT er.*, c.FileName AS CVFileName
            FROM EnhancementRequests er
            LEFT JOIN CVs c ON er.CVID = c.CVID
            WHERE er.UserID = ?
            ORDER BY er.RequestedAt DESC
        ");
        $stmt->execute([Auth::id()]);
        $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $enhancements = [];
        foreach ($requests as $req) {
            $rStmt = $db->prepare("SELECT * FROM EnhancementResults WHERE RequestID = ?");
            $rStmt->execute([$req['RequestID']]);
            $req['results'] = $rStmt->fetchAll(PDO::FETCH_ASSOC);
            $enhancements[] = $req;
        }

        $activeJobs = (new Job())->getActive();

        $cvStmt = $db->prepare("SELECT TOP 1 CVID, FileName FROM CVs WHERE UserID = ? AND IsActive = 1 ORDER BY UploadedAt DESC");
        $cvStmt->execute([Auth::id()]);
        $latestCV = $cvStmt->fetch(PDO::FETCH_ASSOC);

        require __DIR__ . '/../views/user/enhancements.php';
    }

    /**
     * Request enhancement POST (ML CV-to-Job Matcher + Web Crawler for 'Other')
     */
    public function requestEnhancement()
    {
        Auth::requireRole('user');
        header('Content-Type: application/json');

        $jobSelection = trim($_POST['job_selection'] ?? '');
        $customJobTitle = trim($_POST['custom_job_title'] ?? '');
        $message = trim($_POST['message'] ?? '');
        $requireAts = !empty($_POST['require_ats']);
        $userId = Auth::id();
        $db = Database::getInstance()->getConnection();

        $targetRole = '';
        $jobDescription = '';
        $jobRequirements = '';
        $jobSkills = '';
        $isCustomRole = false;

        if ($jobSelection === 'other') {
            if (mb_strlen($customJobTitle) < 2) {
                echo json_encode(['success' => false, 'message' => 'برجاء كتابة المسمى الوظيفي المطلوب عند اختيار "أخرى"']);
                return;
            }
            $targetRole = $customJobTitle;
            $isCustomRole = true;
        } elseif (!empty($jobSelection) && is_numeric($jobSelection)) {
            $jobRow = (new Job())->findById((int)$jobSelection);
            if (!$jobRow) {
                echo json_encode(['success' => false, 'message' => 'الوظيفة المختارة غير موجودة']);
                return;
            }
            $targetRole = $jobRow['Title'];
            $jobDescription = $jobRow['Description'] ?? '';
            $jobRequirements = $jobRow['Requirements'] ?? '';
            $jobSkills = $jobRow['Skills'] ?? '';
        } else {
            echo json_encode(['success' => false, 'message' => 'برجاء اختيار الوظيفة المستهدفة أو اختيار "أخرى" وكتابتها']);
            return;
        }

        $cvId = null;
        $cvFilePath = null;
        $isNewUpload = false;

        // Check if new CV uploaded
        if (isset($_FILES['cv']) && $_FILES['cv']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['cv'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if (!in_array($ext, ['pdf', 'doc', 'docx'])) {
                echo json_encode(['success' => false, 'message' => 'نوع الملف غير مدعوم. المسموح: PDF, DOC, DOCX']);
                return;
            }

            $uploadDir = __DIR__ . '/../../public/uploads/cvs/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $fileName = 'cv_' . $userId . '_' . time() . '.' . $ext;
            $destPath = $uploadDir . $fileName;

            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                echo json_encode(['success' => false, 'message' => 'فشل في رفع ملف السيرة الذاتية']);
                return;
            }

            // Validate uploaded CV before saving to DB
            $cvCheck = MLService::validateCV($destPath, $requireAts, $ext);
            if (is_array($cvCheck) && isset($cvCheck['is_valid_cv']) && !$cvCheck['is_valid_cv']) {
                @unlink($destPath);
                echo json_encode([
                    'success' => false,
                    'message' => $cvCheck['reason'] ?? 'تم رفض الملف: السيرة الذاتية غير صالحة.',
                ]);
                return;
            }

            $cvFilePath = $destPath;
            $isNewUpload = true;
        } else {
            // Use user's latest valid active CV
            $latestStmt = $db->prepare("SELECT TOP 1 CVID, FilePath FROM CVs WHERE UserID = ? AND IsActive = 1 ORDER BY UploadedAt DESC");
            $latestStmt->execute([$userId]);
            $latestCV = $latestStmt->fetch(PDO::FETCH_ASSOC);
            if ($latestCV) {
                $cvId = $latestCV['CVID'];
                $cvFilePath = $latestCV['FilePath'];
                $existingCheck = MLService::validateCV($cvFilePath, $requireAts);
                if (is_array($existingCheck) && isset($existingCheck['is_valid_cv']) && !$existingCheck['is_valid_cv']) {
                    echo json_encode([
                        'success' => false,
                        'message' => ($existingCheck['reason'] ?? 'السيرة الذاتية المسجلة غير صالحة') . ' — يرجى رفع CV سليم جديد.',
                    ]);
                    return;
                }
            }
        }

        if (!$cvFilePath) {
            echo json_encode(['success' => false, 'message' => 'برجاء رفع السيرة الذاتية أولاً ليتمكن الذكاء الاصطناعي من تحليلها']);
            return;
        }

        // Run ML CV-to-Job Enhancer + Crawler
        $mlRes = MLService::evaluateCVForJob([
            'cv_file_path'     => $cvFilePath,
            'target_role'      => $targetRole,
            'job_description'  => $jobDescription,
            'job_requirements' => $jobRequirements,
            'job_skills'       => $jobSkills,
            'user_message'     => $message,
            'is_custom_role'   => $isCustomRole,
            'require_ats'      => $requireAts,
        ]);

        if (empty($mlRes['success']) || (isset($mlRes['is_valid_cv']) && !$mlRes['is_valid_cv'])) {
            if ($isNewUpload) {
                @unlink($cvFilePath);
            }
            echo json_encode(['success' => false, 'message' => $mlRes['reason'] ?? 'تعذر تحليل السيرة الذاتية']);
            return;
        }

        if ($isNewUpload) {
            $cvStmt = $db->prepare("
                INSERT INTO CVs (UserID, FileName, FilePath, FileSize, FileType, IsActive, UploadedAt)
                VALUES (?, ?, ?, ?, ?, 1, GETDATE())
            ");
            $cvStmt->execute([$userId, $_FILES['cv']['name'], $cvFilePath, $_FILES['cv']['size'], $ext]);
            $cvId = $db->lastInsertId();
            MLService::segmentAndSaveCandidate($userId, $cvFilePath);
        }

        $matchScore = (int)($mlRes['overall_score'] ?? 0);
        $crawlInfo = $mlRes['crawler_info'] ?? [];
        $sourceNote = !empty($crawlInfo['source']) ? " | المصدر: {$crawlInfo['source']}" : '';
        $fullRequestMsg = "الوظيفة المستهدفة: {$targetRole} (تطابق {$matchScore}%{$sourceNote})" . ($message ? "\nملاحظتك: {$message}" : '');

        // Insert Enhancement Request
        $reqStmt = $db->prepare("
            INSERT INTO EnhancementRequests (UserID, CVID, RequestMessage, Status, RequestedAt, CompletedAt)
            VALUES (?, ?, ?, 'completed', GETDATE(), GETDATE())
        ");
        $reqStmt->execute([$userId, $cvId, $fullRequestMsg]);
        $requestId = $db->lastInsertId();

        $suggestions = $mlRes['enhancements'] ?? [];
        if (!empty($mlRes['matched_skills']) && is_array($mlRes['matched_skills'])) {
            $relRes = MLService::suggestRelatedSkills($mlRes['matched_skills'], 6);
            if (!empty($relRes['success']) && !empty($relRes['suggested_skills'])) {
                $suggestions[] = [
                    'category' => 'مهارات مكملة مقترحة (AI Skill Co-occurrence)',
                    'suggestion' => 'بناءً على المهارات الموجودة في سيرتك الذاتية (' . implode('، ', array_slice($mlRes['matched_skills'], 0, 5)) . ')، غالباً ما تقترن في سوق العمل بهذه المهارات: ' . implode('، ', $relRes['suggested_skills']) . '.',
                    'priority' => 'medium',
                ];
            }
        }
        $resStmt = $db->prepare("
            INSERT INTO EnhancementResults (RequestID, Category, Suggestion, Priority, CreatedAt)
            VALUES (?, ?, ?, ?, GETDATE())
        ");
        foreach ($suggestions as $s) {
            $resStmt->execute([$requestId, $s['category'], $s['suggestion'], $s['priority']]);
        }

        // Log activity
        $logStmt = $db->prepare("INSERT INTO ActivityLogs (UserID, Action, EntityType, EntityID, Details, CreatedAt) VALUES (?, 'request_enhancement', 'Enhancement', ?, ?, GETDATE())");
        $logStmt->execute([$userId, $requestId, "طلب تحسين السيرة الذاتية لوظيفة {$targetRole} (نسبة التطابق {$matchScore}%)"]);

        echo json_encode([
            'success' => true,
            'match_score' => $matchScore,
            'crawler_source' => $crawlInfo['source'] ?? null,
            'message' => "تم تحليل الـ CV لوظيفة ({$targetRole}) بنسبة تطابق {$matchScore}% وتوليد التوصيات بنجاح! 🎉",
        ]);
    }

    /**
     * Refresh Candidate Market Segment via AJAX POST
     */
    public function refreshMarketSegment()
    {
        Auth::requireRole('user');
        header('Content-Type: application/json');

        $res = MLService::segmentAndSaveCandidate(Auth::id());
        if (!empty($res['success'])) {
            echo json_encode([
                'success' => true,
                'segment' => $res,
                'message' => 'تم تحديث تصنيفك في سوق العمل بنجاح 🎯'
            ]);
            return;
        }

        if (!empty($res['insufficient_data'])) {
            MLService::clearCandidateSegment(Auth::id());
        }
        echo json_encode(['success' => false, 'message' => $res['error'] ?? 'تعذر تحليل التصنيف حالياً']);
    }
}
