<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="العواطلية - لوحة تحكم الأدمن">
    <title>العواطلية - لوحة تحكم الأدمن</title>
    <link rel="stylesheet" href="/public/css/style.css">
</head>
<body>

<div class="app-layout">

    <!-- Navbar -->
    <nav class="navbar admin-navbar">
        <a href="/admin/dashboard" class="navbar-brand">
            <img src="/public/images/logo.jpg" alt="العواطلية">
            <span>العواطلية <small style="font-size: 0.6rem; color: var(--danger);">ADMIN</small></span>
        </a>
        <div class="navbar-links">
            <a href="/admin/dashboard" class="nav-link active">لوحة التحكم</a>
            <a href="/admin/users" class="nav-link">المستخدمين</a>
            <a href="/admin/jobs" class="nav-link">الوظائف</a>
        </div>
        <div class="navbar-actions">
            <a href="/admin/settings" class="user-pill admin-pill">
                <div class="user-avatar admin-avatar">🔐</div>
                <span>مدير النظام</span>
            </a>
            <a href="/logout" class="btn btn-ghost btn-sm">خروج</a>
        </div>
    </nav>

    <!-- Main -->
    <main class="main-content">
        <div class="container">

            <div class="page-header">
                <h1 class="page-title">🔐 لوحة تحكم الأدمن</h1>
                <p class="page-subtitle">مراقبة النشاط وإدارة المنصة</p>
            </div>

            <!-- Pending Approvals Alert -->
            <?php if (!empty($stats['PendingUsers'])): ?>
                <div class="alert alert-warning mb-3" style="display: flex; justify-content: space-between; align-items: center; background: rgba(234, 179, 8, 0.15); border: 1.5px solid rgba(234, 179, 8, 0.4); border-radius: 12px; padding: 14px 20px;">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <span style="font-size: 1.6rem;">⚠️</span>
                        <div>
                            <strong style="color: #eab308; font-size: 1.05rem;">يوجد <?= $stats['PendingUsers'] ?> حساب جديد بانتظار الموافقة أو الرفض!</strong>
                            <p style="margin: 2px 0 0; color: var(--text-muted); font-size: 0.85rem;">لحظر الحسابات الوهمية، راجع الحسابات المعلقة وقرر قبولها أو رفضها مع إرسال إشعار فوري عبر الإيميل.</p>
                        </div>
                    </div>
                    <a href="/admin/users" class="btn btn-warning btn-sm" style="font-weight: bold; background: #eab308; color: #111; border: none; padding: 8px 18px; border-radius: 8px; text-decoration: none;">
                        مراجعة الحسابات المعلقة ←
                    </a>
                </div>
            <?php endif; ?>

            <!-- Stats -->
            <div class="stats-row" style="grid-template-columns: repeat(4, 1fr);">
                <div class="stat-card">
                    <div class="stat-icon">👤</div>
                    <div class="stat-value"><?= $stats['TotalUsers'] ?? 0 ?></div>
                    <div class="stat-label">مستخدمين (باحثين عن عمل)</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">🏢</div>
                    <div class="stat-value"><?= $stats['TotalEmployers'] ?? 0 ?></div>
                    <div class="stat-label">أصحاب عمل</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">📋</div>
                    <div class="stat-value"><?= $stats['ActiveJobs'] ?? 0 ?></div>
                    <div class="stat-label">وظائف نشطة</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">📊</div>
                    <div class="stat-value"><?= $stats['TotalApplications'] ?? 0 ?></div>
                    <div class="stat-label">طلبات توظيف</div>
                </div>
            </div>

            <!-- Additional Stats -->
            <div class="stats-row mb-3" style="grid-template-columns: repeat(3, 1fr);">
                <div class="stat-card">
                    <div class="stat-icon">🚫</div>
                    <div class="stat-value" style="color: var(--danger);"><?= $stats['BannedUsers'] ?? 0 ?></div>
                    <div class="stat-label">محظورين</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">📈</div>
                    <div class="stat-value" style="color: var(--success);"><?= $stats['NewUsersThisWeek'] ?? 0 ?></div>
                    <div class="stat-label">مستخدمين جدد هذا الأسبوع</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">💼</div>
                    <div class="stat-value" style="color: var(--accent);"><?= $stats['NewJobsThisWeek'] ?? 0 ?></div>
                    <div class="stat-label">وظائف جديدة هذا الأسبوع</div>
                </div>
            </div>

            <div class="dashboard-grid">

                <!-- Candidate Market Segmentation AI Analytics -->
                <div class="card card-full">
                    <div class="card-header-row" style="flex-wrap: wrap; gap: 10px;">
                        <div>
                            <h2 class="card-title">🎯 تحليل وتقسيم سوق العمل بالـ AI (Candidate Market Segmentation)</h2>
                            <p class="card-desc" style="margin-bottom: 0;">نموذج التعلم غير الموجه (TF-IDF + SVD + K-Means) لتصنيف الباحثين عن عمل عبر 10 قطاعات سوقية</p>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" id="segmentAllCandidatesBtn" onclick="segmentAllCandidatesML(this)">
                            🤖 تصنيف جميع المرشحين الآن
                        </button>
                    </div>

                    <div style="margin-top: 16px;">
                        <?php if (!empty($segmentCounts)): ?>
                            <div style="margin-bottom: 12px; font-size: 0.85rem; color: var(--text-muted);">
                                إجمالي المرشحين المصنفين على المنصة: <strong style="color: var(--accent);"><?= $segmentedTotal ?></strong>
                            </div>
                            <div style="display: grid; gap: 10px;">
                                <?php foreach ($segmentCounts as $sc): ?>
                                    <?php
                                        $cnt = (int)($sc['CandidateCount'] ?? 0);
                                        $pct = $segmentedTotal > 0 ? round(($cnt / $segmentedTotal) * 100, 1) : 0;
                                        $arLabel = MLService::getSegmentArabicLabel($sc['MLSegmentName'] ?? '', $sc['MLSegmentID'] ?? null);
                                    ?>
                                    <div style="background: rgba(255,255,255,0.03); border: 1px solid var(--border); border-radius: 8px; padding: 10px 14px;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; gap: 8px; flex-wrap: wrap;">
                                            <div>
                                                <strong><?= htmlspecialchars($arLabel) ?></strong>
                                                <small class="text-muted" style="margin-right: 6px;">(<?= htmlspecialchars($sc['MLSegmentName'] ?? '') ?>)</small>
                                            </div>
                                            <span class="badge" style="background: rgba(196, 113, 43, 0.16); color: #c4712b; padding: 2px 10px; border-radius: 12px; font-size: 0.8rem; font-weight: 700;">
                                                <?= $cnt ?> مرشح (<?= $pct ?>%)
                                            </span>
                                        </div>
                                        <div style="width: 100%; height: 7px; background: rgba(255,255,255,0.08); border-radius: 6px; overflow: hidden;">
                                            <div style="width: <?= $pct ?>%; height: 100%; background: linear-gradient(90deg, #c4712b, #eab308); border-radius: 6px;"></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div style="padding: 18px; border-radius: 8px; background: rgba(234, 179, 8, 0.08); border: 1px dashed rgba(234, 179, 8, 0.35); text-align: center;">
                                <p style="margin: 0 0 8px 0; font-size: 0.9rem;">لم يتم تصنيف المرشحين المسجلين بعد. اضغط على الزر أعلاه لتصنيفهم فوراً باستخدام نموذج K-Means.</p>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($clusterProfiles)): ?>
                            <details style="margin-top: 14px;">
                                <summary style="cursor: pointer; font-size: 0.85rem; color: var(--accent); font-weight: 600;">
                                    📌 عرض توزيع القطاعات المرجعي من بيانات التدريب (10 Clusters)
                                </summary>
                                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 8px; margin-top: 10px;">
                                    <?php foreach ($clusterProfiles as $cp): ?>
                                        <div style="padding: 8px 10px; border-radius: 6px; border: 1px solid var(--border); background: rgba(255,255,255,0.02); font-size: 0.78rem;">
                                            <strong style="color: var(--accent);">#<?= htmlspecialchars($cp['cluster_id'] ?? '') ?> <?= htmlspecialchars($cp['cluster_name_ar'] ?? $cp['cluster_name'] ?? '') ?></strong>
                                            <div class="text-muted" style="font-size: 0.72rem;"><?= htmlspecialchars($cp['cluster_name'] ?? '') ?> · <?= htmlspecialchars($cp['percentage'] ?? '0') ?>%</div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </details>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Activity Log (Monitor Activity) -->
                <div class="card card-full">
                    <div class="card-header-row">
                        <h2 class="card-title">📊 سجل النشاط</h2>
                        <span class="text-muted" style="font-size: 0.8rem;">آخر 24 ساعة</span>
                    </div>
                    <p class="card-desc">مراقبة كل الأنشطة على المنصة</p>

                    <div class="activity-log">
                        <?php if (!empty($recentActivities)): ?>
                            <?php foreach ($recentActivities as $act): ?>
                                <?php
                                $dotColor = 'dot-blue';
                                $actionName = strtolower($act['Action'] ?? '');
                                if (str_contains($actionName, 'register') || str_contains($actionName, 'apply')) {
                                    $dotColor = 'dot-green';
                                } elseif (str_contains($actionName, 'ban') || str_contains($actionName, 'delete')) {
                                    $dotColor = 'dot-red';
                                } elseif (str_contains($actionName, 'enhancement') || str_contains($actionName, 'cv')) {
                                    $dotColor = 'dot-orange';
                                }
                                ?>
                                <div class="activity-item">
                                    <div class="activity-dot <?= $dotColor ?>"></div>
                                    <div class="activity-content">
                                        <strong><?= htmlspecialchars($act['FullName'] ?? 'مستخدم') ?></strong>
                                        <?= htmlspecialchars($act['Details'] ?? $act['Action'] ?? '') ?>
                                        <span class="activity-time"><?= date('d/m/Y H:i', strtotime($act['CreatedAt'])) ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="text-center" style="padding: 32px 0; text-align: center;">
                                <span style="font-size: 2.2rem;">📋</span>
                                <p class="text-muted mt-2" style="font-size: 0.9rem;">لا توجد أنشطة مسجلة حتى الآن</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Quick Admin Actions -->
                <div class="card">
                    <h2 class="card-title">إجراءات سريعة</h2>
                    <p class="card-desc">إدارة المنصة</p>
                    <div class="quick-actions">
                        <a href="/admin/users" class="quick-action-btn">
                            <span>👥</span> إدارة المستخدمين
                        </a>
                        <a href="/admin/jobs" class="quick-action-btn">
                            <span>📋</span> إدارة الوظائف
                        </a>
                        <button class="quick-action-btn" id="downloadBackupBtn" onclick="downloadBackup()">
                            <span>💾</span> تحميل نسخة احتياطية
                        </button>
                    </div>
                </div>

                <!-- Platform Health -->
                <div class="card">
                    <h2 class="card-title">صحة المنصة</h2>
                    <p class="card-desc">نظرة عامة</p>
                    <div class="health-metrics">
                        <div class="health-item">
                            <span class="health-label">الخادم</span>
                            <span class="health-status good">🟢 يعمل</span>
                        </div>
                        <div class="health-item">
                            <span class="health-label">قاعدة البيانات</span>
                            <span class="health-status good">🟢 متصل</span>
                        </div>
                        <div class="health-item">
                            <span class="health-label">خدمة الـ AI (ML Engine)</span>
                            <span class="health-status <?= !empty($mlApiOnline) ? 'good' : '' ?>">
                                <?= !empty($mlApiOnline) ? '🟢 FastAPI متصل (Port 5000)' : '🟡 CLI Fallback جاهز' ?>
                            </span>
                        </div>
                        <div class="health-item">
                            <span class="health-label">المرشحون المصنفون</span>
                            <span class="health-status"><?= $segmentedTotal ?? 0 ?></span>
                        </div>
                    </div>
                </div>

            </div>

        </div>
    </main>

</div>

<script src="/public/js/app.js?v=<?= time() ?>"></script>
</body>
</html>
