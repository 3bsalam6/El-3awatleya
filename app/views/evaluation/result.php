<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="العواطلية - نتيجة تقييم سيرتك الذاتية">
    <title>العواطلية - نتيجة التقييم</title>
    <link rel="stylesheet" href="/public/css/style.css?v=<?= filemtime(__DIR__ . '/../../../public/css/style.css') ?>">
</head>
<body>

<div class="app-layout">

    <!-- Navbar -->
    <nav class="navbar no-print">
        <a href="/dashboard" class="navbar-brand">
            <img src="/public/images/logo.jpg" alt="العواطلية">
            <span>العواطلية</span>
        </a>
        <div class="navbar-actions">
            <a href="/dashboard" class="btn btn-outline btn-sm">← الداشبورد</a>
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

            <?php if (!empty($evaluation)): ?>
                <?php
                $score = (int)($evaluation['OverallScore'] ?? 0);
                $scoreClass = 'score-ok';
                $verdictClass = 'ok';
                $verdictText = 'مستواك جيد ومتقارب مع المتطلبات';

                if ($score >= 80) {
                    $scoreClass = 'score-good';
                    $verdictClass = 'good';
                    $verdictText = 'ممتاز! سيرتك الذاتية جاهزة للمنافسة بقوة';
                } elseif ($score < 50) {
                    $scoreClass = 'score-poor';
                    $verdictClass = 'poor';
                    $verdictText = 'تحتاج إلى تطوير وإضافة المزيد من المهارات';
                }
                ?>
                <!-- Print Brand Header -->
                <div class="print-only print-report-header">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <img src="/public/images/logo.jpg" alt="العواطلية" style="width: 28px; height: 28px; border-radius: 6px; object-fit: cover;">
                        <strong>العواطلية — تقرير تقييم السيرة الذاتية</strong>
                    </div>
                    <span><?= date('Y-m-d') ?></span>
                </div>

                <!-- Score Header -->
                <div class="eval-header">
                    <div class="eval-score <?= $scoreClass ?>" id="scoreCircle">
                        <span class="score-number" id="scoreValue"><?= $score ?></span>
                        <span class="score-label">من 100</span>
                    </div>
                    <div class="eval-verdict <?= $verdictClass ?>" id="verdictText"><?= $verdictText ?></div>
                    <p class="eval-summary" id="summaryText">
                        <?= htmlspecialchars($evaluation['Summary'] ?? '') ?>
                        <?php if (!empty($evaluation['TargetRole'])): ?>
                            <br><strong>الوظيفة المستهدفة: <?= htmlspecialchars($evaluation['TargetRole']) ?></strong>
                        <?php endif; ?>
                        <?php if (!empty($user['MLSegmentName'])): ?>
                            <br><span class="badge" style="display: inline-block; margin-top: 8px; background: rgba(196, 113, 43, 0.16); color: #c4712b; border: 1px solid rgba(196, 113, 43, 0.4); padding: 4px 12px; border-radius: 16px; font-size: 0.85rem; font-weight: 700;">
                                🎯 تصنيف سوق العمل (AI Cluster #<?= (int)$user['MLSegmentID'] ?>): <?= htmlspecialchars(MLService::getSegmentArabicLabel($user['MLSegmentName'], $user['MLSegmentID'] ?? null)) ?> (<?= htmlspecialchars($user['MLSegmentName']) ?>)
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($evalMLMeta['crawler_info']['source'])): ?>
                            <br><small class="text-muted" style="display: inline-block; margin-top: 6px; font-size: 0.78rem;">
                                🤖 مصدر متطلبات التقييم: <?= htmlspecialchars($evalMLMeta['crawler_info']['source']) ?>
                                <?php if (isset($evalMLMeta['cosine_similarity'])): ?>
                                    · تشابه دلالي (TF-IDF Cosine): <?= round((float)$evalMLMeta['cosine_similarity'] * 100, 1) ?>%
                                <?php endif; ?>
                            </small>
                        <?php endif; ?>
                    </p>
                </div>

                <div class="dashboard-grid">

                    <?php if (!empty($atsReport) && isset($atsReport['ats_friendly'])): ?>
                        <?php
                            $isAtsOk = !empty($atsReport['ats_friendly']);
                        ?>
                        <div class="card card-full" style="border: 1.5px solid <?= $isAtsOk ? 'rgba(16, 185, 129, 0.4)' : 'rgba(245, 158, 11, 0.4)' ?>; background: <?= $isAtsOk ? 'rgba(16, 185, 129, 0.05)' : 'rgba(245, 158, 11, 0.05)' ?>;">
                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 12px;">
                                <div>
                                    <h2 class="card-title" style="margin: 0;">🤖 تقرير التوافق مع أنظمة الـ ATS (ATS-Friendly Report)</h2>
                                    <p class="card-desc" style="margin: 4px 0 0;">
                                        <?= htmlspecialchars($atsReport['reason'] ?? '') ?>
                                        <?php if (!empty($atsReport['word_count'])): ?>
                                            · <span class="text-muted">(<?= (int)$atsReport['word_count'] ?> كلمة · <?= (int)($atsReport['pages'] ?? 1) ?> صفحة)</span>
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <span class="badge" style="background: <?= $isAtsOk ? '#10b981' : '#f59e0b' ?>; color: #111; font-weight: 800; padding: 6px 14px; border-radius: 20px; font-size: 0.92rem;">
                                    <?= $isAtsOk ? '✅ متوافقة مع الـ ATS' : '⚠️ تحتاج تحسين للـ ATS' ?>
                                </span>
                            </div>

                            <?php if (!empty($atsReport['checks'])): ?>
                                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 8px;">
                                    <?php foreach ($atsReport['checks'] as $chk): ?>
                                        <div style="padding: 8px 12px; border-radius: 8px; border: 1px solid <?= !empty($chk['passed']) ? 'rgba(16,185,129,0.3)' : 'rgba(239,68,68,0.35)' ?>; background: rgba(255,255,255,0.03); font-size: 0.84rem; display: flex; align-items: center; gap: 8px;">
                                            <span><?= !empty($chk['passed']) ? '✅' : '❌' ?></span>
                                            <span><?= htmlspecialchars($chk['label'] ?? '') ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Skills Breakdown -->
                    <div class="card">
                        <h2 class="card-title">تحليل المهارات</h2>
                        <p class="card-desc">المهارات المطلوبة ومستواك المقدر فيها</p>
                        
                        <div class="skills-section">
                            <?php if (!empty($skills)): ?>
                                <?php foreach ($skills as $sk): ?>
                                    <?php
                                    $lvl = $sk['Level'] ?? 'mid';
                                    $pct = (int)($sk['ScorePercent'] ?? 50);
                                    ?>
                                    <div class="skill-item">
                                        <span class="skill-name"><?= htmlspecialchars($sk['SkillName']) ?></span>
                                        <div class="skill-bar-wrapper">
                                            <div class="skill-bar <?= $lvl ?>" style="width: <?= $pct ?>%;"></div>
                                        </div>
                                        <span class="skill-percent"><?= $pct ?>%</span>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="text-muted" style="padding: 16px 0;">لا تتوفر مهارات تفصيلية لهذا التقييم</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Recommendations -->
                    <div class="card">
                        <h2 class="card-title">إيه اللي لازم تعمله</h2>
                        <p class="card-desc">خطوات عملية لرفع فرص قبولك</p>

                        <ul class="rec-list">
                            <li class="rec-item">
                                <span class="rec-icon">1.</span>
                                <div class="rec-content">
                                    <h4>ركز على المهارات الأساسية</h4>
                                    <p>اطّلع على المهارات التي حصلت فيها على تقييم منخفض وحاول تدعيمها بتطبيقات عملية.</p>
                                </div>
                            </li>

                            <li class="rec-item">
                                <span class="rec-icon">2.</span>
                                <div class="rec-content">
                                    <h4>أضف مشاريع قابلة للتجربة</h4>
                                    <p>أصحاب الأعمال يفضلون رؤية أكواد حية ومستودعات GitHub وروابط لمشاريعك.</p>
                                </div>
                            </li>

                            <li class="rec-item">
                                <span class="rec-icon">3.</span>
                                <div class="rec-content">
                                    <h4>استخدم لغة الأرقام</h4>
                                    <p>وضح أثر عملك بالأرقام ونسب التحسين بدل الاكتفاء بالوصف العام.</p>
                                </div>
                            </li>

                            <li class="rec-item">
                                <span class="rec-icon">4.</span>
                                <div class="rec-content">
                                    <h4>طلب تحسينات مخصصة</h4>
                                    <p>يمكنك استخدام قسم تحسين الـ CV للحصول على اقتراحات دقيقة ومفصلة.</p>
                                </div>
                            </li>
                        </ul>
                    </div>

                    <!-- Complementary Skills via Skill Co-occurrence AI -->
                    <?php if (!empty($relatedSkills)): ?>
                        <div class="card card-full" style="border: 1.5px solid rgba(37, 99, 235, 0.35); background: rgba(37, 99, 235, 0.05);">
                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 10px;">
                                <div>
                                    <h2 class="card-title" style="margin: 0;">🔗 مهارات مكملة مقترحة (AI Skill Co-occurrence)</h2>
                                    <p class="card-desc" style="margin: 4px 0 0;">مهارات غالباً ما يطلبها سوق العمل جنباً إلى جنب مع مهاراتك الحالية — إضافتها تقوي فرص قبولك:</p>
                                </div>
                                <span class="tag tag-sm" style="background: rgba(37, 99, 235, 0.14); color: #2563eb; border: 1px solid rgba(37, 99, 235, 0.3);">Association Rules</span>
                            </div>
                            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                <?php foreach ($relatedSkills as $relSk): ?>
                                    <span class="skill-tag" style="background: rgba(37, 99, 235, 0.12); color: var(--text); border: 1px solid rgba(37, 99, 235, 0.3); padding: 6px 12px; border-radius: 16px; font-weight: 600;">
                                        + <?= htmlspecialchars($relSk) ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Recommended Courses -->
                    <?php if (!empty($courses)): ?>
                        <div class="card card-full courses-section" id="coursesSection">
                            <div class="courses-header">
                                <h2 class="card-title">📚 مصادر تعلم وبحث لتطوير مهاراتك</h2>
                                <span class="tag tag-warning">روابط بحث مباشرة حسب النواقص</span>
                            </div>
                            <p class="card-desc">روابط بحث عن دورات وشروحات في المنصات التعليمية للمهارات التي تحتاج تقويتها</p>

                            <div class="courses-grid">
                                <?php foreach ($courses as $c): ?>
                                    <?php
                                        $urlStr = $c['CourseURL'] ?? '#';
                                        $isSearchLink = (strpos($urlStr, 'search') !== false || strpos($urlStr, 'results') !== false);
                                    ?>
                                    <div class="course-card">
                                        <div class="course-provider">
                                            <span class="course-provider-icon">🎓</span>
                                            <span><?= htmlspecialchars($c['Provider'] ?? 'منصة تعليمية') ?></span>
                                            <span class="course-free-badge <?= !empty($c['IsFree']) ? 'free' : '' ?>"><?= !empty($c['IsFree']) ? 'مجاني' : 'مدفوع' ?></span>
                                        </div>
                                        <h4 class="course-name"><?= htmlspecialchars($c['CourseName']) ?></h4>
                                        <p class="course-skill">المهارة المستهدفة: <strong><?= htmlspecialchars($c['SkillTargeted']) ?></strong></p>
                                        <?php if (!empty($c['Description'])): ?>
                                            <p class="course-desc"><?= htmlspecialchars($c['Description']) ?></p>
                                        <?php endif; ?>
                                        <a href="<?= htmlspecialchars($urlStr) ?>" class="btn btn-outline btn-sm mt-1" target="_blank" rel="noopener">
                                            <?= $isSearchLink ? 'ابحث عن دورات في ' . htmlspecialchars($c['SkillTargeted']) . ' ↗' : 'افتح الكورس ↗' ?>
                                        </a>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Action Buttons -->
                    <div class="card card-full no-print" style="text-align: center; padding: 24px;">
                        <p style="font-size: 0.9rem; color: var(--text-secondary); margin-bottom: 16px;">
                            عاوز تجرب تاني بعد ما تحسّن الـ CV؟
                        </p>
                        <div style="display: flex; gap: 12px; justify-content: center; flex-wrap: wrap;">
                            <a href="/dashboard" class="btn btn-primary">ارفع CV جديد</a>
                            <a href="/cv-builder" class="btn btn-outline">اعمل / عدّل الـ CV</a>
                            <button class="btn btn-outline" onclick="window.print();">اطبع النتيجة</button>
                        </div>
                    </div>

                </div>
            <?php else: ?>
                <div class="card text-center" style="padding: 60px 16px; text-align: center; max-width: 650px; margin: 40px auto;">
                    <span style="font-size: 3.5rem;">📄</span>
                    <h2 class="mt-2">لم يتم تقييم سيرة ذاتية بعد</h2>
                    <p class="text-muted mt-2">قم برفع سيرتك الذاتية من خلال لوحة التحكم لتحصل على تقييم دقيق وشامل لمهاراتك وتوصيات مخصصة للوظيفة المطلوبة.</p>
                    <a href="/dashboard" class="btn btn-primary mt-3" style="display: inline-block;">الانتقال إلى الداشبورد لرفع الـ CV</a>
                </div>
            <?php endif; ?>

        </div>
    </main>

</div>

<script src="/public/js/app.js?v=<?= time() ?>"></script>
<script>
    // Animate skill bars on load
    document.addEventListener('DOMContentLoaded', function() {
        const bars = document.querySelectorAll('.skill-bar');
        bars.forEach(function(bar) {
            const width = bar.style.width;
            bar.style.width = '0%';
            setTimeout(function() {
                bar.style.width = width;
            }, 300);
        });
    });
</script>
</body>
</html>
