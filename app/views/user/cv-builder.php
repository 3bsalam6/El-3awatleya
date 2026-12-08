<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="العواطلية - إنشاء وتعديل السيرة الذاتية بقالب ATS-Friendly">
    <title>العواطلية - اعمل / عدّل الـ CV (ATS Template)</title>
    <link rel="stylesheet" href="/public/css/style.css?v=<?= time() ?>">
    <style>
        .cvb-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.15fr) minmax(320px, 0.85fr);
            gap: 20px;
            align-items: start;
        }
        @media (max-width: 991px) {
            .cvb-grid {
                grid-template-columns: 1fr;
            }
        }
        .cvb-tier-card {
            border-radius: var(--radius-lg);
            padding: 20px;
            margin-bottom: 16px;
        }
        .cvb-tier-essential {
            border: 1.5px solid rgba(239, 68, 68, 0.38);
            background: rgba(239, 68, 68, 0.03);
        }
        .cvb-tier-important {
            border: 1.5px solid rgba(245, 158, 11, 0.38);
            background: rgba(245, 158, 11, 0.03);
        }
        .cvb-tier-optional {
            border: 1.5px solid rgba(16, 185, 129, 0.35);
            background: rgba(16, 185, 129, 0.03);
        }
        .cvb-paper {
            background: #ffffff;
            color: #1e293b;
            border-radius: 8px;
            padding: 22px 24px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.25);
            font-family: Arial, Helvetica, sans-serif;
            direction: ltr;
            text-align: left;
            line-height: 1.42;
            font-size: 0.78rem;
            max-height: 560px;
            overflow-y: auto;
        }
        .cvb-paper h2 {
            margin: 0 0 2px;
            font-size: 1.18rem;
            color: #0f172a;
        }
        .cvb-paper .cvb-role {
            color: #1e3a8a;
            font-weight: 700;
            font-size: 0.86rem;
            margin-bottom: 4px;
        }
        .cvb-paper .cvb-contact {
            color: #475569;
            font-size: 0.72rem;
            margin-bottom: 10px;
            word-break: break-word;
        }
        .cvb-paper .cvb-sec-title {
            color: #1e3a8a;
            font-weight: 700;
            font-size: 0.78rem;
            border-bottom: 1.5px solid #1e3a8a;
            padding-bottom: 2px;
            margin: 10px 0 5px;
            letter-spacing: 0.4px;
        }
        .cvb-paper ul {
            margin: 3px 0 6px 16px;
            padding: 0;
        }
        .cvb-paper li {
            margin-bottom: 2px;
        }
    </style>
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
            <a href="/dashboard" class="nav-link">لوحة التحكم</a>
            <a href="/jobs" class="nav-link">الوظائف</a>
            <a href="/my-applications" class="nav-link">طلباتي</a>
            <a href="/cv-builder" class="nav-link active">اعمل / عدّل CV</a>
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
        <div class="container admin-jobs-container">

            <div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <h1 class="page-title">📝 صانع ومحرّر السيرة الذاتية (ATS-Friendly CV Builder)</h1>
                    <p class="page-subtitle">اعمل CV جديد بقالب قياسي متوافق مع الـ ATS أو استورد الـ CV الحالي لتعديله وتحميله كـ PDF أو Word</p>
                </div>
                <button type="button" class="btn btn-outline btn-sm" onclick="fillSampleAtsCv()" style="border-color: #10b981; color: #10b981; font-weight: 700;">
                    ✨ تعبئة مثال احترافي جاهز
                </button>
            </div>

            <!-- Mode Selector: New CV vs Edit Existing CV -->
            <div class="card mb-3" style="padding: 18px 20px;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                        <button type="button" class="btn btn-primary btn-sm" id="modeNewBtn" onclick="switchCvBuilderMode('new')">
                            🆕 إنشاء CV جديد (قالب ATS)
                        </button>
                        <button type="button" class="btn btn-outline btn-sm" id="modeEditBtn" onclick="switchCvBuilderMode('edit')">
                            ✏️ تعديل CV موجود (استيراد تلقائي)
                        </button>
                    </div>
                    <?php if (!empty($latestCV)): ?>
                        <button type="button" class="btn btn-outline btn-sm" id="importSavedCvBtn" onclick="importSavedCvToBuilder(this)" style="border-color: #2563eb; color: #2563eb; font-weight: 600;">
                            📥 استيراد الـ CV المحفوظ (<?= htmlspecialchars($latestCV['FileName']) ?>) للتعديل
                        </button>
                    <?php endif; ?>
                </div>

                <!-- Import Panel for Existing CV -->
                <div id="editExistingCvPanel" style="display: none; margin-top: 14px; padding-top: 14px; border-top: 1px dashed var(--border);">
                    <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                        <label for="importCvFileInput" class="btn btn-outline btn-sm" style="cursor: pointer; margin: 0;">
                            📤 اختر ملف CV من جهازك (PDF / DOCX) لاستيراد بياناته وتعديلها
                        </label>
                        <input type="file" id="importCvFileInput" accept=".pdf,.docx" style="display: none;" onchange="importUploadedCvToBuilder(this)">
                        <span id="importCvStatus" class="text-muted" style="font-size: 0.84rem;"></span>
                    </div>
                </div>
            </div>

            <div class="cvb-grid">
                <!-- Builder Form -->
                <div>
                    <form id="cvBuilderForm">
                        <!-- Tier 1: Essential -->
                        <div class="card cvb-tier-card cvb-tier-essential">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                                <h2 class="card-title" style="margin: 0; color: #ef4444;">🔴 أولاً: البيانات الأساسية (مطلوبة للـ ATS)</h2>
                                <span class="tag tag-sm" style="background: rgba(239,68,68,0.14); color: #ef4444;">إجباري</span>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label for="cbFullName">الاسم الكامل (يفضّل بالإنجليزية للـ ATS) *</label>
                                    <input type="text" id="cbFullName" name="full_name" class="form-control cb-watch" required
                                        value="<?= htmlspecialchars($user['FullName'] ?? '') ?>" placeholder="Ahmed Mohamed Ali">
                                </div>
                                <div class="form-group">
                                    <label for="cbTargetRole">المسمى الوظيفي المستهدف *</label>
                                    <input type="text" id="cbTargetRole" name="target_role" class="form-control cb-watch" required
                                        value="<?= htmlspecialchars($user['DesiredJobTitle'] ?? '') ?>" placeholder="Backend PHP Developer">
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label for="cbEmail">البريد الإلكتروني *</label>
                                    <input type="email" id="cbEmail" name="email" class="form-control cb-watch" dir="ltr" required
                                        value="<?= htmlspecialchars($user['Email'] ?? '') ?>" placeholder="name@example.com">
                                </div>
                                <div class="form-group">
                                    <label for="cbPhone">رقم الهاتف *</label>
                                    <input type="text" id="cbPhone" name="phone" class="form-control cb-watch" dir="ltr" required
                                        value="<?= htmlspecialchars($user['Phone'] ?? '') ?>" placeholder="+201012345678">
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label for="cbLocation">المدينة / الدولة</label>
                                    <input type="text" id="cbLocation" name="location" class="form-control cb-watch"
                                        value="<?= htmlspecialchars($user['City'] ?? '') ?>" placeholder="Cairo, Egypt">
                                </div>
                                <div class="form-group">
                                    <label for="cbLinkedin">رابط LinkedIn *</label>
                                    <input type="url" id="cbLinkedin" name="linkedin" class="form-control cb-watch" dir="ltr"
                                        value="<?= htmlspecialchars($user['LinkedInURL'] ?? '') ?>" placeholder="https://linkedin.com/in/username">
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="cbGithub">رابط GitHub</label>
                                <input type="url" id="cbGithub" name="github" class="form-control cb-watch" dir="ltr"
                                    value="<?= htmlspecialchars($user['GitHubURL'] ?? '') ?>" placeholder="https://github.com/username">
                            </div>

                            <div class="form-group">
                                <label for="cbSkills">المهارات التقنية والأساسية (Skills) *</label>
                                <input type="text" id="cbSkills" name="skills" class="form-control cb-watch" required
                                    placeholder="PHP, SQL Server, REST API, OOP, Git, Docker">
                                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-top: 6px;">
                                    <small class="text-muted">افصل بين المهارات بفاصلة</small>
                                    <button type="button" class="btn btn-outline btn-sm"
                                        onclick="requestSkillSuggestions('cbSkills', 'cbSkillSuggestionsBox', this)"
                                        style="border-color: #2563eb; color: #2563eb; font-size: 0.78rem; padding: 4px 10px;">
                                        ✨ اقترح مهارات مكملة بالـ AI
                                    </button>
                                </div>
                                <div id="cbSkillSuggestionsBox" style="display: none; margin-top: 8px; padding: 10px 12px; border-radius: 8px; background: rgba(37, 99, 235, 0.06); border: 1px solid rgba(37, 99, 235, 0.25);"></div>
                            </div>

                            <div class="form-group">
                                <label for="cbEducation">المؤهل التعليمي (Education) بالتواريخ *</label>
                                <textarea id="cbEducation" name="education" class="form-control form-textarea cb-watch" rows="2" dir="ltr" required
                                    placeholder="B.Sc. in Computer Science, Cairo University (2021 - 2025) | GPA: 3.5"></textarea>
                            </div>

                            <div class="form-group" style="margin-bottom: 0;">
                                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 6px;">
                                    <label for="cbExperience" style="margin: 0;">الخبرات العملية والتدريبات (Experience) *</label>
                                    <button type="button" class="btn btn-outline btn-sm" onclick="insertExperienceBulletHint()" style="font-size: 0.76rem; padding: 3px 9px;">
                                        + إدراج سطر إنجاز احترافي
                                    </button>
                                </div>
                                <textarea id="cbExperience" name="experience" class="form-control form-textarea cb-watch" rows="5" dir="ltr"
                                    placeholder="Backend PHP Developer at Tech Solutions (2023 - Present)&#10;- Built 10+ RESTful APIs using PHP and SQL Server serving 25,000+ users.&#10;- Optimized SQL queries and indexing, reducing latency by 35%."></textarea>
                                <small class="text-muted">ابدأ كل إنجاز بعلامة ( - ) واذكر التواريخ وأرقام/نسب (% أو +)</small>
                            </div>
                        </div>

                        <!-- Tier 2: Important -->
                        <div class="card cvb-tier-card cvb-tier-important">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                                <h2 class="card-title" style="margin: 0; color: #d97706;">🟡 ثانياً: عناصر مهمة (ترفع التقييم بقوة)</h2>
                                <span class="tag tag-sm" style="background: rgba(245,158,11,0.16); color: #d97706;">مهم</span>
                            </div>

                            <div class="form-group">
                                <label for="cbSummary">الملخص المهني (Professional Summary)</label>
                                <textarea id="cbSummary" name="summary" class="form-control form-textarea cb-watch" rows="3" dir="ltr"
                                    placeholder="Results-driven Backend Developer with 3+ years of experience building scalable web APIs..."><?= htmlspecialchars($user['Bio'] ?? '') ?></textarea>
                            </div>

                            <div class="form-group" style="margin-bottom: 0;">
                                <label for="cbProjects">أبرز المشاريع التقنية (Projects)</label>
                                <textarea id="cbProjects" name="projects" class="form-control form-textarea cb-watch" rows="4" dir="ltr"
                                    placeholder="El-3awatleya AI Job Portal (2025 - 2026)&#10;- Developed full MVC platform with PHP 8, SQL Server, and FastAPI ML models.&#10;- Automated CV parsing and ATS verification reducing screening time by 40%."></textarea>
                            </div>
                        </div>

                        <!-- Tier 3: Optional -->
                        <div class="card cvb-tier-card cvb-tier-optional">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                                <h2 class="card-title" style="margin: 0; color: #10b981;">🟢 ثالثاً: إضافات اختيارية</h2>
                                <span class="tag tag-sm" style="background: rgba(16,185,129,0.14); color: #10b981;">اختياري</span>
                            </div>

                            <div class="form-group">
                                <label for="cbCertifications">الشهادات والدورات (Certifications & Courses)</label>
                                <textarea id="cbCertifications" name="certifications" class="form-control form-textarea cb-watch" rows="2" dir="ltr"
                                    placeholder="- AWS Certified Cloud Practitioner (2025)&#10;- Microsoft SQL Server Database Administration"></textarea>
                            </div>

                            <div class="form-row" style="margin-bottom: 0;">
                                <div class="form-group" style="margin-bottom: 0;">
                                    <label for="cbLanguages">اللغات (Languages)</label>
                                    <input type="text" id="cbLanguages" name="languages" class="form-control cb-watch" dir="ltr"
                                        placeholder="Arabic (Native), English (Fluent)">
                                </div>
                                <div class="form-group" style="margin-bottom: 0;">
                                    <label for="cbPortfolio">رابط Portfolio / موقع شخصي</label>
                                    <input type="url" id="cbPortfolio" name="portfolio" class="form-control cb-watch" dir="ltr"
                                        value="<?= htmlspecialchars($user['PortfolioURL'] ?? '') ?>" placeholder="https://yourportfolio.com">
                                </div>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Sticky Live Preview + Export Actions -->
                <div style="position: sticky; top: 82px;">
                    <div class="card mb-3" style="padding: 16px;">
                        <h3 class="card-title" style="font-size: 0.98rem; margin-bottom: 8px;">🛡️ جاهزية القالب لأنظمة الـ ATS</h3>
                        <div id="cbLiveAtsChecks" style="display: grid; grid-template-columns: 1fr 1fr; gap: 6px; font-size: 0.78rem;"></div>
                    </div>

                    <div class="card mb-3" style="padding: 16px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                            <h3 class="card-title" style="font-size: 0.98rem; margin: 0;">👁️ معاينة حية (ATS Single-Column)</h3>
                            <span class="tag tag-sm">بدون جداول</span>
                        </div>
                        <div class="cvb-paper" id="cvLivePreview"></div>
                    </div>

                    <div class="card" style="padding: 16px;">
                        <h3 class="card-title" style="font-size: 0.98rem; margin-bottom: 10px;">📥 التحميل والحفظ</h3>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 12px;">
                            <button type="button" class="btn btn-primary" onclick="downloadBuiltCv('pdf', this)" style="width: 100%;">
                                📄 تحميل PDF
                            </button>
                            <button type="button" class="btn btn-outline" onclick="downloadBuiltCv('docx', this)" style="width: 100%; border-color: #2563eb; color: #2563eb;">
                                📘 تحميل Word (.docx)
                            </button>
                        </div>

                        <div style="border-top: 1px dashed var(--border); padding-top: 12px;">
                            <label for="cbSaveFormat" style="font-size: 0.82rem; font-weight: 600; display: block; margin-bottom: 6px;">حفظ مباشرة كـ CV أساسي في حسابك:</label>
                            <div style="display: flex; gap: 8px; align-items: center;">
                                <select id="cbSaveFormat" class="form-select form-select-sm" style="max-width: 135px;">
                                    <option value="pdf">صيغة PDF</option>
                                    <option value="docx">صيغة Word</option>
                                </select>
                                <button type="button" class="btn btn-success btn-sm" onclick="saveBuiltCvToAccount(this)" style="flex: 1;">
                                    💾 حفظ وتفعيل في حسابي
                                </button>
                            </div>
                        </div>

                        <div id="cbActionStatus" style="display: none; margin-top: 10px; font-size: 0.84rem; padding: 10px 12px; border-radius: 8px;"></div>
                    </div>
                </div>
            </div>

        </div>
    </main>

</div>

<script src="/public/js/app.js?v=<?= time() ?>"></script>
</body>
</html>
