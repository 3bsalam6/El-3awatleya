<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="العواطلية - نشر وظيفة جديدة">
    <title>العواطلية - نشر وظيفة</title>
    <link rel="stylesheet" href="/public/css/style.css">
</head>
<body>

<div class="app-layout">

    <!-- Navbar -->
    <nav class="navbar">
        <a href="/employer/dashboard" class="navbar-brand">
            <img src="/public/images/logo.jpg" alt="العواطلية">
            <span>العواطلية</span>
        </a>
        <div class="navbar-links">
            <a href="/employer/dashboard" class="nav-link">لوحة التحكم</a>
            <a href="/employer/post-job" class="nav-link active">نشر وظيفة</a>
            <a href="/employer/applicants" class="nav-link">المتقدمين</a>
        </div>
        <div class="navbar-actions">
            <a href="/employer/settings" class="user-pill employer-pill">
                <div class="user-avatar employer-avatar">
                    <?php if (!empty($user['CompanyLogo']) || !empty($user['ProfilePicture'])): ?>
                        <img src="<?= htmlspecialchars($user['CompanyLogo'] ?? $user['ProfilePicture']) ?>" alt="">
                    <?php else: ?>
                        🏢
                    <?php endif; ?>
                </div>
                <span><?= htmlspecialchars($user['CompanyName'] ?? $user['FullName'] ?? 'صاحب عمل') ?></span>
            </a>
            <a href="/logout" class="btn btn-ghost btn-sm">خروج</a>
        </div>
    </nav>

    <!-- Main -->
    <main class="main-content">
        <div class="container" style="max-width: 800px;">

            <div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <h1 class="page-title">نشر وظيفة جديدة</h1>
                    <p class="page-subtitle">ادخل تفاصيل الوظيفة بوضوح وهتتنشر على المنصة بعد اجتياز الفحص الأمني التلقائي</p>
                </div>
                <button type="button" class="btn btn-outline btn-sm" onclick="fillSampleHealthyJob()" style="border-color: #10b981; color: #10b981; font-weight: 700;">
                    ✨ ملء نموذج إعلان سليم جاهز
                </button>
            </div>

            <!-- Healthy Job Posting Guide -->
            <div class="card mb-3" style="background: rgba(16, 185, 129, 0.06); border: 1px solid rgba(16, 185, 129, 0.3); padding: 18px 22px;">
                <h3 style="margin: 0 0 8px 0; font-size: 1rem; color: #10b981;">🛡️ دليل كتابة إعلان وظيفي سليم وموثوق (لتجنب الاشتباه التلقائي)</h3>
                <ul style="margin: 0; padding-right: 20px; font-size: 0.86rem; line-height: 1.8; color: var(--text-secondary);">
                    <li><strong>المسمى والوصف الوظيفي:</strong> اكتب مهام العمل اليومية، طبيعة المشروع، ونظام الدوام بوضوح (يُفضّل ألا يقل الوصف عن 150 حرفاً).</li>
                    <li><strong>المتطلبات المنطقية:</strong> حدد سنين الخبرة، الأدوات والتقنيات المطلوبة، والمؤهل الدراسي إن وجد في نقاط مرتبة.</li>
                    <li><strong>الشفافية المالية والمكانية:</strong> حدد نطاق الراتب، المدينة، والمهارات الأساسية — وتجنب الصيغ الإعلانية المبالغ فيها مثل "ربح مضمون بدون خبرة".</li>
                    <li><strong>هوية الشركة:</strong> تأكد من إضافة نبذة عن الشركة ورفع الشعار في <a href="/employer/settings" style="color: var(--accent); text-decoration: underline;">إعدادات الشركة</a> لرفع موثوقية إعلاناتك.</li>
                </ul>
            </div>

            <div class="card">
                <form id="postJobForm">

                    <!-- Job Title -->
                    <div class="form-group">
                        <label for="jobTitle">المسمى الوظيفي *</label>
                        <input 
                            type="text" 
                            id="jobTitle" 
                            name="title" 
                            class="form-control" 
                            placeholder="مثلاً: Backend PHP & SQL Server Developer (Mid-Level)"
                            required
                        >
                    </div>

                    <!-- Job Description -->
                    <div class="form-group">
                        <label for="jobDesc">وصف الوظيفة (المهام والمسؤوليات بالتفصيل) *</label>
                        <textarea 
                            id="jobDesc" 
                            name="description" 
                            class="form-control form-textarea"
                            placeholder="مثال منطقي: نبحث عن مطور برمجيات للانضمام إلى فريق تطوير المنصات الرقمية بالشركة، للعمل على تصميم وبناء واجهات برمجة التطبيقات (REST APIs)، تحسين استعلامات قواعد البيانات، مراجعة الأكواد مع الفريق، والمشاركة في إطلاق التحديثات الدورية للمنتج."
                            rows="6"
                            required
                        ></textarea>
                    </div>

                    <!-- Requirements -->
                    <div class="form-group">
                        <label for="jobReqs">المتطلبات والشروط (مؤهلات، خبرة، أدوات)</label>
                        <textarea 
                            id="jobReqs" 
                            name="requirements" 
                            class="form-control form-textarea"
                            placeholder="- خبرة عملية من 2 إلى 4 سنوات في تطوير تطبيقات الويب بـ PHP&#10;- إتقان التعامل مع قواعد بيانات SQL Server أو MySQL وكتابة الاستعلامات المحسّنة&#10;- خبرة في Git و GitHub والعمل ضمن فريق Agile&#10;- درجة البكالوريوس في علوم الحاسب أو ما يعادلها&#10;- القدرة على كتابة كود نظيف وقابل للصيانة والاختبار"
                            rows="5"
                        ></textarea>
                    </div>

                    <!-- Two columns -->
                    <div class="form-row">
                        <div class="form-group">
                            <label for="jobType">نوع الوظيفة *</label>
                            <div class="select-wrapper">
                                <select id="jobType" name="job_type" class="form-select" required>
                                    <option value="" disabled selected>اختار...</option>
                                    <option value="full-time">دوام كامل</option>
                                    <option value="part-time">دوام جزئي</option>
                                    <option value="remote">عن بعد</option>
                                    <option value="internship">تدريب</option>
                                    <option value="freelance">فريلانس</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="expLevel">مستوى الخبرة *</label>
                            <div class="select-wrapper">
                                <select id="expLevel" name="experience_level" class="form-select" required>
                                    <option value="" disabled selected>اختار...</option>
                                    <option value="entry">مبتدئ (0-1 سنة)</option>
                                    <option value="mid">متوسط (2-4 سنوات)</option>
                                    <option value="senior">خبرة (5+ سنوات)</option>
                                    <option value="lead">قيادي</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Location -->
                    <div class="form-group">
                        <label for="jobCity">المدينة</label>
                        <input 
                            type="text" 
                            id="jobCity" 
                            name="city" 
                            class="form-control" 
                            placeholder="مثلاً: القاهرة"
                        >
                    </div>

                    <!-- Salary Range -->
                    <div class="form-row">
                        <div class="form-group">
                            <label for="salaryMin">الحد الأدنى للمرتب (ج.م)</label>
                            <input 
                                type="number" 
                                id="salaryMin" 
                                name="salary_min" 
                                class="form-control" 
                                placeholder="5000"
                                min="0"
                                step="100"
                                dir="ltr"
                                oninput="if(this.value < 0) this.value = 0;"
                            >
                        </div>
                        <div class="form-group">
                            <label for="salaryMax">الحد الأقصى للمرتب (ج.م)</label>
                            <input 
                                type="number" 
                                id="salaryMax" 
                                name="salary_max" 
                                class="form-control" 
                                placeholder="15000"
                                min="0"
                                step="100"
                                dir="ltr"
                                oninput="if(this.value < 0) this.value = 0;"
                            >
                        </div>
                    </div>

                    <!-- AI Salary Estimator -->
                    <div class="form-group" style="margin-top: -6px; margin-bottom: 16px;">
                        <button type="button" class="btn btn-outline btn-sm" onclick="requestSalaryEstimate('post', this)" style="border-color: #c4712b; color: #c4712b; font-weight: 600;">
                            💰 تقدير الراتب المتوقع في مصر بالـ AI (ج.م)
                        </button>
                        <div id="postSalaryEstimateBox" style="display: none; margin-top: 8px; padding: 10px 14px; border-radius: 8px; background: rgba(196, 113, 43, 0.08); border: 1px solid rgba(196, 113, 43, 0.3); font-size: 0.86rem;"></div>
                    </div>

                    <!-- Skills -->
                    <div class="form-group">
                        <label for="jobSkills">المهارات المطلوبة</label>
                        <input 
                            type="text" 
                            id="jobSkills" 
                            name="skills" 
                            class="form-control" 
                            placeholder="مثلاً: React, TypeScript, Git (فصل بفاصلة)"
                        >
                        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-top: 6px;">
                            <small class="text-muted">افصل بين كل مهارة بفاصلة</small>
                            <button type="button" class="btn btn-outline btn-sm" onclick="requestSkillSuggestions('jobSkills', 'postSkillSuggestionsBox', this)" style="border-color: #2563eb; color: #2563eb; font-size: 0.78rem; padding: 4px 10px;">
                                ✨ اقترح مهارات مكملة بالـ AI
                            </button>
                        </div>
                        <div id="postSkillSuggestionsBox" style="display: none; margin-top: 8px; padding: 10px 12px; border-radius: 8px; background: rgba(37, 99, 235, 0.06); border: 1px solid rgba(37, 99, 235, 0.25);"></div>
                    </div>

                    <!-- Expiry (Deadline) -->
                    <div class="form-group">
                        <label for="expiryDate">تاريخ وساعة انتهاء التقديم (الموعد النهائي) *</label>
                        <input 
                            type="datetime-local" 
                            id="expiryDate" 
                            name="expires_at" 
                            class="form-control"
                            dir="ltr"
                            min="<?= date('Y-m-d\TH:i') ?>"
                            required
                        >
                        <small class="text-muted">اختر اليوم والساعة بدقة — بعد هذا التوقيت سيتوقف استقبال طلبات التقديم تلقائياً</small>
                    </div>

                    <div class="alert alert-danger" id="postJobError" style="display: none;">
                        <span>❌</span>
                        <span id="postJobErrorText"></span>
                    </div>

                    <button type="submit" class="btn btn-primary mt-2" id="publishJobBtn">
                        انشر الوظيفة
                    </button>
                </form>
            </div>

        </div>
    </main>

</div>

<!-- Success Modal -->
<div class="modal-overlay" id="successModal" style="display: none;">
    <div class="modal-card">
        <div class="modal-icon success">✅</div>
        <h2>تم نشر الوظيفة!</h2>
        <p>الوظيفة بقت متاحة على المنصة والمتقدمين يقدروا يقدموا عليها.</p>
        <div style="display: flex; gap: 12px; justify-content: center; margin-top: 20px;">
            <a href="/employer/dashboard" class="btn btn-primary">لوحة التحكم</a>
            <a href="/employer/post-job" class="btn btn-outline">نشر وظيفة تانية</a>
        </div>
    </div>
</div>

<script src="/public/js/app.js?v=<?= time() ?>"></script>
</body>
</html>
