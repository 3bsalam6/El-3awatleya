<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="العواطلية - لوحة التحكم، ارفع سيرتك الذاتية واعرف مستواك">
    <title>العواطلية - لوحة التحكم</title>
    <link rel="stylesheet" href="/public/css/style.css">
</head>
<body>

<div class="app-layout">

    <!-- Navbar -->
    <nav class="navbar">
        <a href="/dashboard" class="navbar-brand">
            <img src="/public/images/logo.jpg" alt="العواطلية">
            <span>العواطلية</span>
        </a>
        <div class="navbar-links">
            <a href="/dashboard" class="nav-link active">لوحة التحكم</a>
            <a href="/jobs" class="nav-link">الوظائف</a>
            <a href="/my-applications" class="nav-link">طلباتي</a>
            <a href="/enhancements" class="nav-link">تحسين الـ CV</a>
        </div>
        <div class="navbar-actions">
            <a href="/settings" class="user-pill">
                <div class="user-avatar">
                    <?php if (!empty($user['ProfilePicture'])): ?>
                        <img src="<?= htmlspecialchars($user['ProfilePicture']) ?>" alt="">
                    <?php else: ?>
                        <?= mb_substr($user['FullName'] ?? 'ع', 0, 1) ?>
                    <?php endif; ?>
                </div>
                <span><?= htmlspecialchars(explode(' ', $user['FullName'] ?? 'مستخدم')[0]) ?></span>
            </a>
            <a href="/logout" class="btn btn-ghost btn-sm">خروج</a>
        </div>
    </nav>

    <!-- Main -->
    <main class="main-content">
        <div class="container">

            <div class="page-header">
                <h1 class="page-title">أهلاً يا <?= htmlspecialchars(explode(' ', $user['FullName'] ?? 'عاطل')[0]) ?> 👋</h1>
                <p class="page-subtitle">ارفع الـ CV بتاعك وقولنا عاوز تشتغل إيه، وسيبنا نقيّمك</p>
            </div>

            <?php
                $flashError = Session::flash('error');
                $flashSuccess = Session::flash('success');
                $failedChecks = Session::flash('ats_failed_checks');
            ?>
            <?php if (!empty($flashError)): ?>
                <div class="alert alert-danger mb-3" style="border-radius: 12px; padding: 16px 20px; background: rgba(239, 68, 68, 0.12); border: 1.5px solid rgba(239, 68, 68, 0.4);">
                    <div style="display: flex; align-items: flex-start; gap: 12px;">
                        <span style="font-size: 1.5rem;">🚫</span>
                        <div style="flex: 1;">
                            <strong style="color: #ef4444; display: block; font-size: 1rem;">تم رفض ملف السيرة الذاتية</strong>
                            <p style="margin: 4px 0 0; font-size: 0.9rem; line-height: 1.6;"><?= htmlspecialchars($flashError) ?></p>
                            <?php if (!empty($failedChecks) && is_array($failedChecks)): ?>
                                <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px;">
                                    <?php foreach ($failedChecks as $chk): ?>
                                        <span class="badge" style="padding: 3px 9px; border-radius: 6px; font-size: 0.78rem; background: <?= !empty($chk['passed']) ? 'rgba(16,185,129,0.15)' : 'rgba(239,68,68,0.18)' ?>; color: <?= !empty($chk['passed']) ? '#10b981' : '#ef4444' ?>; border: 1px solid <?= !empty($chk['passed']) ? 'rgba(16,185,129,0.35)' : 'rgba(239,68,68,0.4)' ?>;">
                                            <?= !empty($chk['passed']) ? '✅' : '❌' ?> <?= htmlspecialchars($chk['label'] ?? '') ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (!empty($flashSuccess)): ?>
                <div class="alert alert-success mb-3" style="border-radius: 12px; padding: 14px 18px;">
                    <span>✅</span> <?= htmlspecialchars($flashSuccess) ?>
                </div>
            <?php endif; ?>

            <!-- Stats Row -->
            <div class="stats-row">
                <div class="stat-card">
                    <div class="stat-icon">📋</div>
                    <div class="stat-value"><?= $stats['total_applications'] ?? 0 ?></div>
                    <div class="stat-label">طلبات التوظيف</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">⏳</div>
                    <div class="stat-value"><?= $stats['pending'] ?? 0 ?></div>
                    <div class="stat-label">قيد المراجعة</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">🎉</div>
                    <div class="stat-value"><?= $stats['accepted'] ?? 0 ?></div>
                    <div class="stat-label">طلبات مقبولة</div>
                </div>
            </div>

            <?php if (!empty($upcomingInterviews)): ?>
                <div class="card mb-4" style="background: linear-gradient(135deg, rgba(74, 140, 92, 0.16), rgba(74, 140, 92, 0.05)); border: 1.5px solid rgba(74, 140, 92, 0.4); border-radius: 12px; padding: 20px 24px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
                        <div style="display: flex; align-items: center; gap: 14px;">
                            <span style="font-size: 2.2rem;">🎉</span>
                            <div>
                                <span class="badge" style="background: #4a8c5c; color: #fff; padding: 4px 10px; border-radius: 20px; font-size: 0.82rem; font-weight: 700;">مبروك! تم تحديد موعد مقابلة عمل</span>
                                <h3 style="margin: 6px 0 4px 0; font-size: 1.15rem;">مقابلة لوظيفة <?= htmlspecialchars($upcomingInterviews[0]['JobTitle'] ?? '') ?> لدى <?= htmlspecialchars($upcomingInterviews[0]['CompanyName'] ?? 'الشركة') ?></h3>
                                <p class="text-muted" style="margin: 0; font-size: 0.88rem;">
                                    📅 الموعد: <?= date('d/m/Y - g:i A', strtotime($upcomingInterviews[0]['InterviewDate'])) ?> · 
                                    <?= ($upcomingInterviews[0]['InterviewLocationType'] === 'online') ? '🌐 أونلاين عبر الإنترنت' : '🏢 بمقر الشركة' ?>
                                </p>
                            </div>
                        </div>
                        <a href="/my-applications" class="btn btn-primary" style="background: #4a8c5c; border-color: #4a8c5c; font-weight: 700;">
                            عرض جميع تفاصيل المقابلة 👈
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Candidate AI Market Segment Card -->
            <div class="card mb-4" id="candidateSegmentCard" style="background: linear-gradient(135deg, rgba(196, 113, 43, 0.14), rgba(234, 179, 8, 0.05)); border: 1.5px solid rgba(196, 113, 43, 0.35); border-radius: 12px; padding: 18px 22px;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                    <div style="display: flex; align-items: center; gap: 14px;">
                        <span style="font-size: 2rem;">🎯</span>
                        <div>
                            <span class="badge" style="background: rgba(196, 113, 43, 0.2); color: #c4712b; padding: 3px 10px; border-radius: 20px; font-size: 0.78rem; font-weight: 700;">
                                تصنيفك في سوق العمل بالذكاء الاصطناعي (K-Means Segment)
                            </span>
                            <h3 id="candSegmentTitle" style="margin: 6px 0 3px 0; font-size: 1.1rem;">
                                <?php if (!empty($user['MLSegmentName'])): ?>
                                    <?= htmlspecialchars(MLService::getSegmentArabicLabel($user['MLSegmentName'], $user['MLSegmentID'] ?? null)) ?>
                                    <small class="text-muted" style="font-size: 0.8rem; font-weight: 400;">(<?= htmlspecialchars($user['MLSegmentName']) ?>)</small>
                                <?php else: ?>
                                    لم يتم تحديد تصنيفك بعد — ارفع الـ CV أو حدّث ملفك الشخصي
                                <?php endif; ?>
                            </h3>
                            <p id="candSegmentDesc" class="text-muted" style="margin: 0; font-size: 0.84rem;">
                                <?= htmlspecialchars($user['MLSegmentDesc'] ?? 'يقوم نموذج K-Means بتحديد قطاعك التخصصي في سوق العمل بناءً على مهاراتك وسيرتك الذاتية.') ?>
                                <?php if (!empty($user['MLSegmentSources'])): ?>
                                    <br><span style="color: var(--accent); font-size: 0.78rem;">📌 مصدر التحليل: <?= htmlspecialchars(implode(' + ', $user['MLSegmentSources'])) ?></span>
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>
                    <button type="button" class="btn btn-outline btn-sm" id="refreshSegmentBtn" onclick="refreshCandidateSegmentML(this)" style="border-color: #c4712b; color: #c4712b; font-weight: 700;">
                        🔄 تحديث التصنيف بالـ AI
                    </button>
                </div>
            </div>

            <!-- Upload + Job Title -->
            <div class="dashboard-grid">
                
                <!-- Upload CV Card -->
                <div class="card card-full">
                    <h2 class="card-title">ارفع الـ CV بتاعك</h2>
                    <p class="card-desc">ارفع ملف PDF أو Word وهنحلله ليك</p>

                    <form id="cvForm" action="/evaluation" method="POST" enctype="multipart/form-data">
                        <div class="upload-zone" id="uploadZone">
                            <input type="file" id="cvFile" name="cv" accept=".pdf,.doc,.docx">
                            <span class="upload-icon">📄</span>
                            <h3>اسحب الملف هنا أو اضغط لاختياره</h3>
                            <p>PDF, DOC, DOCX — أقصى حجم 5MB</p>
                        </div>

                        <div class="file-info" id="fileInfo">
                            <span>✅</span>
                            <span id="fileName">filename.pdf</span>
                            <span id="fileSize" class="text-muted">2.3 MB</span>
                            <button type="button" class="remove-file" id="removeFile">x حذف</button>
                        </div>

                        <div class="form-group mt-3">
                            <label for="jobTitle">المسمى الوظيفي أو الوظيفة المستهدفة</label>
                            <div class="select-wrapper">
                                <select id="jobTitle" name="job_title" class="form-select" required>
                                    <option value="" disabled selected>اختار الوظيفة...</option>
                                    <?php if (!empty($recentJobs)): ?>
                                        <optgroup label="📋 وظائف حقيقية متاحة حالياً على المنصة">
                                            <?php foreach ($recentJobs as $rj): ?>
                                                <option value="job:<?= (int)$rj['JobID'] ?>">
                                                    <?= htmlspecialchars($rj['Title']) ?> — <?= htmlspecialchars($rj['CompanyName'] ?? $rj['EmployerName'] ?? 'شركة') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endif; ?>
                                    <optgroup label="💼 مسميات وظيفية قياسية">
                                        <option value="frontend">Frontend Developer</option>
                                        <option value="backend">Backend Developer</option>
                                        <option value="fullstack">Full Stack Developer</option>
                                        <option value="mobile">Mobile Developer</option>
                                        <option value="data_scientist">Data Scientist</option>
                                        <option value="data_analyst">Data Analyst</option>
                                        <option value="ml_engineer">ML Engineer</option>
                                        <option value="devops">DevOps Engineer</option>
                                        <option value="ui_ux">UI/UX Designer</option>
                                        <option value="cyber_security">Cybersecurity Analyst</option>
                                        <option value="qa">QA Engineer</option>
                                        <option value="product_manager">Product Manager</option>
                                        <option value="graphic_designer">Graphic Designer</option>
                                    </optgroup>
                                    <option value="other">🌐 أخرى (اكتب اسم الوظيفة للبحث التلقائي بالـ AI)</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group mt-2" id="dashCustomJobGroup" style="display: none;">
                            <label for="dashCustomJobInput">اكتب المسمى الوظيفي المطلوب *</label>
                            <input type="text" id="dashCustomJobInput" name="custom_job_title" class="form-control" placeholder="مثلاً: Cloud Security Architect, Flutter Developer, HR Generalist...">
                            <small class="text-muted">سيقوم الذكاء الاصطناعي بجمع متطلبات الوظيفة ومقارنتها بمحتوى سيرتك الذاتية.</small>
                        </div>

                        <div class="form-group mt-2" style="background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 10px; padding: 12px 14px;">
                            <strong style="font-size: 0.9rem; color: #10b981; display: block;">🛡️ الفحص الإلزامي للصلاحية والتوافق مع أنظمة الـ ATS</strong>
                            <small class="text-muted" style="display: block; margin-top: 3px; font-size: 0.8rem;">
                                يشترط قبول السيرة الذاتية أن تكون ملفاً حقيقياً مقروءاً ومتوافقة بنسبة <strong>≥ 70%</strong> مع معايير الـ ATS (عناوين أقسام قياسية، بيانات تواصل كاملة، تواريخ واضحة، أرقام إنجازات، وبدون جداول أو صور معقدة).
                            </small>
                        </div>

                        <button type="submit" class="btn btn-primary mt-2" id="analyzeBtn" disabled>
                            حلّل الـ CV بتاعي
                        </button>
                    </form>
                </div>

                <!-- Browse Jobs Card -->
                <div class="card">
                    <h2 class="card-title">🔍 دوّر على شغل</h2>
                    <p class="card-desc">تصفح الوظائف المتاحة وقدّم عليها</p>
                    <div style="text-align: center; padding: 16px 0;">
                        <a href="/jobs" class="btn btn-primary">تصفح الوظائف</a>
                    </div>
                    <div class="mini-job-list">
                        <?php if (!empty($recentJobs)): ?>
                            <?php foreach (array_slice($recentJobs, 0, 3) as $job): ?>
                                <a href="/jobs/apply?id=<?= $job['JobID'] ?>" class="mini-job-item" style="text-decoration:none; color:inherit; display:flex;">
                                    <span>🏢</span>
                                    <div>
                                        <strong><?= htmlspecialchars($job['Title']) ?></strong>
                                        <p class="text-muted" style="font-size: 0.78rem;">
                                            <?= htmlspecialchars($job['CompanyName'] ?? $job['EmployerName'] ?? 'شركة') ?> · <?= htmlspecialchars($job['City'] ?? 'عن بعد') ?>
                                        </p>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-muted text-center" style="font-size: 0.85rem; padding: 12px 0;">لا توجد وظائف معروضة حالياً</p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Tips Card -->
                <div class="card">
                    <h2 class="card-title">نصايح عشان الـ CV يطلع حلو</h2>
                    <p class="card-desc">عشان تاخد أحسن تقييم</p>
                    <ul style="list-style: none; padding: 0; font-size: 0.85rem; color: var(--text-secondary);">
                        <li style="padding: 8px 0; border-bottom: 1px solid var(--border-light);">
                            💡 اكتب الـ skills بتاعتك بوضوح
                        </li>
                        <li style="padding: 8px 0; border-bottom: 1px solid var(--border-light);">
                            💡 حط مشاريع عملتها قبل كده
                        </li>
                        <li style="padding: 8px 0; border-bottom: 1px solid var(--border-light);">
                            💡 اكتب خبرتك بالسنين أو الشهور
                        </li>
                        <li style="padding: 8px 0; border-bottom: 1px solid var(--border-light);">
                            💡 حط links لـ GitHub أو Portfolio
                        </li>
                        <li style="padding: 8px 0;">
                            💡 خلي التنسيق بسيط ومرتب
                        </li>
                    </ul>
                </div>

            </div>

        </div>
    </main>

</div>

<!-- Loading Overlay -->
<div class="loading-overlay" id="loadingOverlay">
    <div class="spinner"></div>
    <div class="loading-text">بنحلل الـ CV بتاعك... استنى شوية</div>
</div>

<script src="/public/js/app.js?v=<?= filemtime(__DIR__ . '/../../../public/js/app.js') ?>"></script>
<?php if (!empty($shouldAutoSegment)): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var btn = document.getElementById('refreshSegmentBtn');
    if (typeof refreshCandidateSegmentML === 'function') {
        refreshCandidateSegmentML(btn);
    }
});
</script>
<?php endif; ?>
</body>
</html>
