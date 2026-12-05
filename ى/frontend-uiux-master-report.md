# تقرير بناء المهارة الموحدة — frontend-uiux-master v4.0.0

التاريخ: 2026-11-24
المصادر: Frontend-UIUX-Master-Skill.md (V2 — 1,173 سطرًا) و Frontend-UIUX-Master-Skill-V3.zip (V3 — 1,731 سطرًا)
النتيجة: مهارة واحدة موحدة باسم `frontend-uiux-master`، محفوظة كمهارة قابلة لإعادة الاستخدام في Muse، وجاهزة للاستدعاء باسم `frontend-uiux-master`.

## 1. ما تم تسليمه

| الملف | المحتوى |
|---|---|
| `SKILL.md` | 1,982 سطرًا — التعليمات الرئيسية الكاملة، v4.0.0 |
| `README.md` | 47 سطرًا — طريقة التشغيل والتفعيل، وأمثلة استعمال في المشاريع |
| `SOURCES.md` | 55 سطرًا — مصادر ومراجع المهارتين المدمجتين |
| `references/` | 16 ملفًا مرجعيًا متخصصًا، 80–96 سطرًا لكل ملف (المجموع 1,422 سطرًا) |
| المجموع | 3,506 أسطر في المهارة كاملة |

الملفات المرفقة مع هذا التقرير:
- `frontend-uiux-master-v4.0.0.zip` — المهارة الموحدة كاملة
- `SKILL.md` — الملف الرئيسي (موجود أيضًا داخل المهارة المحفوظة)

موقع الحفظ في Muse: `~/workspace/custom-skills/frontend-uiux-master/`

## 2. نتيجة المقارنة V2 مقابل V3 (تم التحقق بـ `diff`)

- الأقسام 0–23 في V2 **مطابقة تمامًا** للأقسام 0–23 في V3، باستثناء رفع رقم الإصدار في الترويسة (2.0.0 ← 3.0.0) وملاحظة من سطرين في القسم 0 في V3.
- V3 تضيف الأقسام 24–35 (562 سطرًا جديدًا) و8 مراجع متخصصة جديدة.
- **لم يُعثر على أي قاعدة في V2 غائبة عن V3** — V2 موجودة بالكامل داخل V3، فلم يُخترع شيء باسم "خاص بـ V2 فقط".
- الجملة الختامية الوحيدة في V2 التي لم تُنقل حرفيًا (في القسم 24) أُعيدت في v4.0.0 في نهاية المبدأ الأخير المعاد ترقيمه (القسم 41).
- لذلك اعتُمدت V3 كأساس، دون حذف أي شيء منها.

## 3. ما أُضيف في v4.0.0 فوق V3

### الأقسام الجديدة 36–40 في SKILL.md
- **§36 — بروتوكول التنسيق الموحد (Unified orchestration):** تسلسل واحد يمر عبر كل التخصصات في المهمة نفسها (فهم ← بحث ← بنية UX ← اتجاه بصري ← نظام تصميم ← هندسة الواجهة ← إتاحة/RTL ← حركة ← مجال العمل ← موبايل/تيليجرام ← ضمان جودة ← تقرير)، مع جدول توقيع لكل تخصص من الـ15، وتوجيه المهام حسب نوعها، ومعالجة التعارض بالرجوع إلى §24.2 بدل تكرار القواعد.
- **§37 — تعميق مجال Hisabatik:** مواصفات عملية لكل وحدة (الشاشات، الحقول، الحالات، الضمانات، الأخطاء الشائعة): المبيعات، المشتريات، المخزون والمستودعات، العملاء والموردون والديون، الخزينة والتدفق النقدي، الفواتير والتقارير المالية، الموظفون والصلاحيات، SaaS متعدد العملاء.
- **§38 — تعميق Telegram Mini App:** WebApp SDK، themeParams، viewport وviewportChanged، المناطق الآمنة، MainButton وBackButton، الاهتزاز (haptics)، التحقق من initData في الخادم فقط، سياقات الإطلاق، حالات المصادقة والاشتراك والانتهاء وعدم الاتصال، الأداء على الأجهزة الضعيفة، وكيف يختلف غلاف Mini App عن تطبيق الويب العادي.
- **§39 — تعميق تصوير البيانات و CSS المتقدم:** اختيار نوع المخطط حسب السؤال، قواعد المخططات المالية، sparklines مقابل الجداول، إتاحة المخططات؛ الخصائص المنطقية، container queries، grid/flex، `clamp()`، cascade layers، `:has()`، view transitions مع reduced-motion.
- **§40 — الأصالة وإعادة التصميم:** تحليل المراجع (ما يُقتبس وما يُرفض)، ثلاثة اتجاهات مختلفة فعلًا (وليست مجرد ألوان مختلفة)، متى يكون إعادة التصميم الكامل مبررًا مقابل التحسين المستهدف، وحلقة إصلاح ضمان الجودة البصري المحدودة (تشير إلى §31).

### إضافات أخرى
- **§3.5 — "How to use the references":** فهرس لكل ملفات المراجع الـ16 مع متى يُقرأ كل ملف.
- **الترويسة:** رُفعت إلى v4.0.0 بوصف يغطي التخصصات الـ15 و Hisabatik و Telegram Mini Apps.
- **أقسام V3 (0–35) بقيت سليمة وبنفس الترتيب**، والمبدأ الأخير أُعيد ترقيمه إلى §41 (الترقيم يسير 0–34، 36–41 — §35 تُخطّى بسبب إعادة الترقيم).
- **README.md:** يتضمن قسم "How to use it in projects" بأمثلة استدعاء عملية لمشروع جديد، وإعادة تصميم، وتدقيق فقط، ووحدة Hisabatik، و Telegram Mini App، مع ملاحظة أن المهارة جاهزة لـ Hisabatik لكنها لا تعيد تصميمه حتى يُطلب ذلك.

## 4. التخصصات الـ15 — منظمة ومتناسقة في مهمة واحدة

1. UI/UX Architecture — `references/01-ux-architecture.md`
2. Professional Visual Design — `references/02-visual-design-art-direction.md`
3. Design System Engineering — `references/03-design-system-engineering.md`
4. Frontend UI Engineering — `references/04-frontend-ui-engineering.md`
5. Advanced CSS — `references/05-advanced-css.md`
6. Responsive Design — `references/06-responsive-design.md`
7. ERP & Financial SaaS Design — `references/07-erp-financial-saas.md`
8. POS & Inventory UI — `references/08-pos-inventory.md`
9. Data Visualization — `references/09-data-visualization.md`
10. Accessibility — `references/10-accessibility.md`
11. Arabic RTL — `references/11-arabic-rtl.md`
12. Micro-interactions & Motion Design — `references/12-motion-microinteractions.md`
13. Visual QA & Design Auditing — `references/13-visual-qa-audit.md`
14. Performance & Frontend Optimization — `references/14-performance-optimization.md`
15. Mobile App & Telegram Mini App Design — `references/15-mobile-telegram-mini-app.md`

بالإضافة إلى مرجع خاص بالمجال: `references/16-hisabatik-domain.md`.

التنسيق يتم عبر §36: كل تخصص يوقّع على المهمة في مرحلته، ولا يعمل أي تخصص بمعزل عن الآخرين.

## 5. التخصيص لمشروع Hisabatik

تغطي المهارة: الأنظمة المالية والمحاسبية ERP، المبيعات والمشتريات، إدارة المخزون والمستودعات، العملاء والموردون والديون، الخزينة والتدفق النقدي، الفواتير والتقارير المالية، إدارة الموظفين والصلاحيات، تطبيقات SaaS متعددة العملاء، و Telegram Mini Apps.

**لم يبدأ أي إعادة تصميم لـ Hisabatik** — هذه المهمة كانت بناء المهارة والتحقق منها فقط، كما طُلب.

## 6. التحقق (كل الفحوصات نجحت)

- `ls -R`: مجلد مهارة واحد فقط؛ كل ملفات المراجع الـ16 موجودة وغير فارغة (80–96 سطرًا لكل ملف).
- كل أسماء التخصصات الـ15 موجودة في SKILL.md (3–26 ظهورًا لكل اسم).
- كل وحدات Hisabatik موجودة في SKILL.md (المبيعات 13، المشتريات 5، المخزون 18، العملاء 4، الموردون 4، الديون 5، الخزينة 3، التدفق النقدي 6، الفواتير 9، التقارير 6، الموظفون 3، الصلاحيات 23، متعدد العملاء 4، Telegram Mini App 11).
- كل اسم ملف في `references/` مذكور في SKILL.md (2–4 مرات لكل ملف).
- الترويسة تُحلَّل بنجاح (name: frontend-uiux-master, version: 4.0.0, description موجود)؛ لا أرقام أقسام `##` مكررة بالكامل (زوج "## 3" / "## 3.5" هو قسم فرعي مقصود)؛ لا نصوص TODO أو عناصر نائبة في المحتوى الجديد (النتائج الوحيدة لكلمتي TODO / Lorem ipsum هي نص تعليمي موجود أصلًا في V3 عن قراءة TODOs وتجنب النسخ النائب).
- لم يُنشأ أي ZIP أو ملف تقرير في مرحلة البناء — التغليف والتسليم تم في هذه المرحلة.

## 7. كيفية استخدام المهارة في المشاريع

استدعِ المهارة بالاسم ثم صف المهمة. يقرأ الوكيل SKILL.md كاملًا ويوجّه العمل عبر §36. أمثلة من README.md:

**مشروع جديد:**
> "Use frontend-uiux-master to design a new invoicing web app from scratch: define the users and journeys, propose an art direction, build the design system, then implement the dashboard and invoice flow."

**إعادة تصميم تطبيق قائم:**
> "Use frontend-uiux-master to redesign our admin panel. First audit the current UI and capture baseline screenshots, then propose three genuinely different design directions, and implement the approved one without changing any existing behaviour, APIs, or calculations."

**تدقيق بصري / UX فقط (بدون تغيير ملفات):**
> "Use frontend-uiux-master to audit this dashboard. Do not change any files — produce prioritised findings with severity, screen references, user impact, and recommended fixes, and test it at desktop and phone sizes, in RTL, and with worst-case data."

**وحدة Hisabatik:**
> "Use frontend-uiux-master to design the new Hisabatik purchases module: purchase orders, receiving, and supplier payments. Follow section 37.2 and references/16-hisabatik-domain.md — keep the financial semantics exact and preserve the existing stock and balance rules."

**Telegram Mini App:**
> "Use frontend-uiux-master to build the Hisabatik Telegram Mini App for recording sales on a phone. Follow section 38 and references/15-mobile-telegram-mini-app.md — MainButton for the primary action, themeParams, viewport handling, and server-verified init data."

لإصلاح ضيق، قل ذلك صراحة — عندها تطبق المهارة الأقسام ذات الصلة فقط وتبقي التغيير مركزًا بدل تشغيل العملية كاملة.

## 8. التأكيد

أؤكد أن جميع التخصصات الـ15 منظمة ومتناسقة ويمكن استخدامها ضمن مهمة واحدة، عبر بروتوكول التنسيق الموحد في §36، وأن المهارة محفوظة كمهارة واحدة نهائية فقط باسم `frontend-uiux-master` (v4.0.0)، دون مهارات متعددة بأسماء مختلفة تتعارض معها، وأنها جاهزة للاستعمال في المشاريع — بما فيها Hisabatik و Telegram Mini Apps — متى ما أُرسل ملف المشروع.
