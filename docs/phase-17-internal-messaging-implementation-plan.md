# فاز ۱۷ — برنامهٔ اجرایی فنی پیام‌رسان داخلی

- **وضعیت:** برنامهٔ فنی پیشنهادی برای پیاده‌سازی؛ هنوز اجرا نشده است
- **سند مبنا:** [`phase-17-internal-messaging-design.md`](phase-17-internal-messaging-design.md)
- **دامنه:** پیام‌رسان خصوصی دونفره برای `student`، `supervisor`، `department_head`، `industry_liaison` و `admin`
- **محدودیت این مرحله:** تصمیم‌های قطعی دامنه در §۱ آمده‌اند؛ کد، Migration و دیتابیس تغییر نمی‌کنند. گردش‌کار دفاع (نمایش Proposal تأییدشده، رأی داوران، نمرهٔ نهایی و دفاع اصلاحی) خارج از فاز ۱۷ است و در Backend فعلی منبع داده/endpoint ندارد؛ در فاز مستقل طراحی می‌شود. روابط پیام‌رسانی مجاز غیر از pair صنعت↔دانشجو و سیاست‌های حریم خصوصی قبلی بدون تغییر می‌مانند.

## ۱. اصول و تصمیم‌های قطعی محدوده

1. DM خصوصی مستقیم بین مسئول ارتباط با صنعت و دانشجو در فاز ۱۷ پیاده‌سازی نمی‌شود و Relationship Resolver آن را مجاز نمی‌داند.
2. رأی داوران، نمرهٔ نهایی و تعیین زمان دفاع اصلاحی خارج از فاز ۱۷ است و در فاز مستقل طراحی می‌شود.
3. `final_result` و `administrative_status` فعلی صرفاً دادهٔ پیگیری اداری‌اند؛ رأی یا نتیجهٔ دفاع نیستند.
4. تأیید Proposal و وضعیت دفاع دو مفهوم مستقل‌اند؛ تغییر یکی، دیگری را خودکار تغییر نمی‌دهد.
5. سایر روابط پیام‌رسانی و سیاست‌های حریم خصوصی مصوب قبلی بدون تغییر باقی می‌مانند.

- رابطهٔ فعلی، عضویت پایدار در تاریخچه، و فعال‌بودن حساب سه محور دسترسی جدا هستند.
- قطع رابطه، پیام و پیوست قبلی را حذف نمی‌کند؛ هر دو عضو قبلیِ فعال تاریخچهٔ گفتگوی خودشان را می‌خوانند، اما ارسال جدید در همان گفتگو برای هر دو بسته است.
- رابطهٔ تازه، نمونهٔ رابطه و گفتگوی تازه می‌سازد؛ گفتگوی بسته هرگز بازگشایی یا با گفتگوی جدید ادغام نمی‌شود.
- حساب غیرفعال به تمام endpointهای پیام‌رسان دسترسی ندارد. غیرفعال‌شدن حساب به‌تنهایی تاریخچه را پاک نمی‌کند و، مطابق سیاست سند مبنا، لزوماً رابطهٔ کسب‌وکار را خاتمه نمی‌دهد.
- نقش فعال پنل، شناسهٔ Inbox نیست؛ حساب چندنقشی یک صندوق دارد. `admin` به‌خاطر نقش مدیریتی دسترسی به پیام‌های خصوصی نمی‌گیرد.
- `internal_notifications`، سوابق `proposal_approvals`، رویدادهای `proposal_industry_events` و `activity_logs` حفظ می‌شوند. محتوای پیام در اعلان یا ActivityLog قرار نمی‌گیرد.
- همهٔ Migrationهای آینده باید افزایشی باشند. در این برنامه اجرای Migration، `migrate:fresh`، reset یا seed روی دیتابیس اصلی مجاز نیست.

## ۲. تعریف دقیق Relationship Instance

### ۲.۱ تعریف دامنه

**نمونهٔ رابطه (relationship instance)** یک دورهٔ پیوسته و قابل‌ممیزی است که طی آن دو شناسهٔ حساب، به‌واسطهٔ یک منبع کسب‌وکار مشخص، واجد رابطهٔ ارتباطی‌اند. نمونه یک کلید تصادفی/شناسهٔ داخلی یکتا دارد؛ از زوج حساب‌ها، نقش فعال پنل یا شناسهٔ گفتگو استنتاج نمی‌شود.

هویت منطقی هر نمونه از این اجزا ساخته می‌شود:

`relationship_type + pair(user_ids sorted) + source/context key + episode_number`

- `pair` دو شناسهٔ حساب را به ترتیب ثابت نگه می‌دارد؛ نقش‌های متعدد یک حساب، شرکت‌کنندهٔ اضافی نمی‌سازند.
- `source/context key` رابطه را به Proposal/گروه و برای pairهای مجاز مسئول صنعت با استاد/مدیر گروه به referral اداری متصل می‌کند. این referral و statusهای اداری فقط منبع همان روابط پیام قبلاً مجازند؛ هرگز رأی یا lifecycle دفاع نیستند و pair مسئول↔دانشجو را مجاز نمی‌کنند.
- `episode_number` برای هر source key صعودی است. نمونهٔ پایان‌یافته حذف یا دوباره فعال نمی‌شود؛ برقراری مجدد، شمارهٔ دورهٔ تازه و شناسهٔ تازه می‌گیرد.
- تغییر نام گروه بدون تغییر شناسهٔ canonical، به‌تنهایی دورهٔ رابطه را قطع نمی‌کند. تغییر شناسه/تخصیص/عضویت یا نامعتبرشدن شرط کسب‌وکار می‌تواند آن را قطع کند.
- نقش فعال پنل تغییر هویت حساب نیست. حذف نقش لازم برای رابطه، دوره را قطع می‌کند؛ تغییر نقش‌های دیگر در حساب چندنقشی، اگر نقش لازم همچنان برقرار باشد، دوره را قطع نمی‌کند.
- `is_active=false` برای حساب، گیت دسترسی پیام‌رسان است، نه به‌خودی‌خود رویداد پایان relationship instance. در دورهٔ غیرفعال، همان حساب هیچ دسترسی ندارد؛ طرف فعال فقط براساس اعتبار رابطه و قواعد ارسال می‌تواند ادامه دهد. اعلان برای گیرندهٔ غیرفعال ارسال نمی‌شود.

### ۲.۲ ماتریس رابطه و شرط اعتبار جاری

این قواعد باید در یک `RelationshipResolver` واحد پیاده شوند و آزمون‌های جدول‌محور داشته باشند:

| نوع رابطه | منبع/شرطی که یک دوره را ایجاد می‌کند | چه چیزی دوره را خاتمه می‌دهد؟ |
|---|---|---|
| `student_supervisor` | یک Proposal موجود با همان `student_id` و `supervisor_id`؛ هر دو حساب نقش لازم را دارند؛ منبع دوره همان Proposal است. | حذف/تغییر مالک یا استاد تخصیص‌یافته، یا ازبین‌رفتن نقش لازم. تغییر وضعیت Proposal به‌تنهایی رابطهٔ تخصیص را قطع نمی‌کند. |
| `student_department_head` | یک Proposal مشخص؛ دانشجو مالک آن است؛ مدیر گروه نقش لازم دارد؛ گروه canonical دانشجو، گروه منجمدشدهٔ Proposal و گروه مدیر گروه طبق تقدم canonical/legacy مورد استفادهٔ گردش‌کار، هم‌خوان‌اند. | تغییر گروه مؤثر یکی از طرفین به‌نحوی که تطابق پرونده از بین برود، تغییر مالک پرونده، یا ازبین‌رفتن نقش لازم. |
| `supervisor_department_head` | Proposal مشخص، استاد تخصیص‌یافته و مدیر گروه همان گروه؛ Proposal در یکی از وضعیت‌های `supervisor_approved`، `department_review` یا `approved` است. | تغییر استاد/گروه، ازدست‌رفتن نقش، یا خروج Proposal از این محدوده (برای نمونه درخواست اصلاح/رد). اگر بعداً دوباره وارد محدوده شود، نمونهٔ تازه ساخته می‌شود. |
| `industry_liaison_supervisor`, `industry_liaison_department_head` | Proposal در وضعیت `approved` و دارای رویداد `referral` واقعی؛ مسئول نقش لازم دارد و به گروه پرونده تخصیص دارد؛ طرف دیگر استاد تخصیص‌یافته یا مدیر گروه همان پرونده است. منبع، Proposal و referral اداری است؛ این معیارهای قبلی دست‌نخورده می‌مانند و به دفاع اشاره ندارند. | ازبین‌رفتن referral/شرط approved، تخصیص مسئول به گروه، نقش لازم یا تغییر طرف پرونده؛ چرخهٔ پیگیری اداری `completed/closed/final_result` episode را می‌بندد و status بازِ بعدی episode تازه می‌سازد؛ این‌ها فقط lifecycle پیام مرتبط با پیگیری اداری‌اند، نه وضعیت دفاع. |
| `industry_liaison_student` | **غیرمجاز در فاز ۱۷:** این pair در ماتریس و Relationship Resolver تعریف/فعال نمی‌شود. | هیچ گفتگو یا episode مستقیمی بین مسئول ارتباط با صنعت و دانشجو ساخته نمی‌شود؛ دیگر pairها و حریم خصوصی بدون تغییر می‌مانند. |

**انطباق با Backend فعلی — پیگیری اداری، نه دفاع:** Migration `2026_12_23_000000_create_proposal_industry_events_table.php` فیلدهای `event_type`، `administrative_status` و `result_status` را به‌صورت string تعریف می‌کند. `IndustryLiaisonWorkspaceController::recordEvent` رویدادهای `follow_up`، `status` و `final_result` را می‌پذیرد؛ `referral` از تأیید مدیر گروه ساخته/backfill می‌شود. statusهای اداری `referred`، `in_progress`، `awaiting_response`، `completed` و `closed` و resultهای پیگیری `successful`، `partially_successful`، `unsuccessful` و `cancelled` هستند. این واژه‌ها مربوط به پیگیری اداری‌اند؛ هیچ‌کدام رأی داور، نمره یا وضعیت دفاع را تعریف نمی‌کنند. در جست‌وجوی Backend/Frontend فعلی، مدل/جدول/API مستقل دفاع، زمان‌بندی جلسه، رأی داور، نمرهٔ نهایی یا دفاع اصلاحی پیدا نشد. Migration backfill اجرا نشده است.

**رفتار فعلی رهگیری اداری و مرزش با طرح دفاع:** `recordEvent` پس از `final_result` همچنان status اداری باز می‌پذیرد و event را append می‌کند. `ProposalController::publicAdministrativeStatusLabel` آخرین referral/status/final_result را با `occurred_at` سپس id برمی‌گزیند؛ بنابراین event status با زمان جدیدتر می‌تواند label اداری را عوض کند. بااین‌حال `track` و `publicTrackingWorkflow` برای Proposal approved با وجود هر `final_result` یا status `completed/closed`، `is_final=true` و مرحلهٔ پیگیری صنعت `done` می‌دهند؛ `tracking.status` همچنان `approved` می‌ماند و `result_status` این محاسبه را تغییر نمی‌دهد. این ناسازگاری صرفاً در رهگیری **پیگیری اداری موجود** است؛ نه رأی، نمره یا وضعیت دفاع. `TrackForm.jsx` نیز همان label، workflow و history اداری را نمایش می‌دهد و فرم/صفحهٔ نتایج دفاع نیست.

**Lifecycle پیام برای رابطه‌های مجاز صنعت (بدون pair با دانشجو):** statusهای اداری `referred/in_progress/awaiting_response` بازند؛ `completed/closed` و هر `final_result` دورهٔ جاری ارتباط اداری را می‌بندند. اگر بعداً status باز append شود، دورهٔ پیام تازه برای pairهای مسئول↔استاد/مدیر گروهِ از قبل مجاز ساخته می‌شود. Resolver باید effective event را با ترتیب append/id تعیین کند، نه timestamp قابل backdate. `publicAdministrativeStatusLabel` فعلی بر اساس occurred_at می‌چیند، پس ممکن است بعد از final_result برچسب باز بدهد درحالی‌که `is_final=true` و workflow پیگیری صنعت `done` است؛ این ناسازگاری صرفاً نمایشی و اداری است و در اجرای messaging باید در صورت اصلاح، در `ProposalController` با همان قاعدهٔ اداری همسو شود. برای هم‌راستایی lifecycle پیام اداریِ pairهای مجاز، در پیاده‌سازی آینده `IndustryLiaisonWorkspaceController::recordEvent` باید reconcile تراکنشی انجام دهد و `ProposalController::track`/`publicAdministrativeStatusLabel`/`publicTrackingWorkflow` در صورت تغییر قاعدهٔ effective event با ترتیب append id همسو شوند. هیچ‌یک از این رفتارها برای pair مسئول↔دانشجو فعال نیست و به وضعیت دفاع تعبیر نمی‌شود. history رویدادها دست‌نخورده می‌ماند.

**قاعدهٔ مصوب تفکیک:** `administrative_status`, `result_status` و `final_result` می‌توانند صرفاً در lifecycle پیگیری اداریِ pairهای صنعت↔استاد/مدیرگروه که از قبل مجازند استفاده شوند؛ این مقادیر رأی، نمره یا وضعیت دفاع نیستند. `referral` مبنای اداری همان روابط مجاز می‌ماند. برای دفاع، این فاز هیچ relationship instance یا DM مسئول↔دانشجو نمی‌سازد. سوابق اداری و `ProposalIndustryEvent` حفظ می‌شوند و سایر روابط پیام‌رسان/سیاست‌های حریم خصوصی تغییر نمی‌کنند.

**حداقل قرارداد دادهٔ دفاع برای تصمیم/برآورد جداگانه (هنوز schema یا endpoint مصوب نیست):**

| موجودیت مفهومی | داده و وضعیت موردنیاز |
|---|---|
| نوبت دفاع | فهرست فقط Proposalهای تأییدشده در گروه‌های تحت مدیریت؛ اطلاعات رسمی و پیوست‌های مجاز به‌صورت read-only؛ شناسه/شمارهٔ نوبت؛ زمان برنامه‌ریزی‌شده و تاریخچهٔ زمان‌های قبلی؛ وضعیت مفهومی برنامه‌ریزی‌شده، برگزارشده/در انتظار تکمیل نتیجه یا لغوشده؛ ثبت‌کننده و زمان ثبت. |
| رأی داور | برای هر داور و هر نوبت، هویت داور، رأی `approve/reject`، توضیح یا شرط اصلاح، زمان/ثبت‌کننده؛ تغییر رأی با append تاریخچه، نه overwrite. قواعد شمارش/حل اختلاف رأی باز است. |
| نتیجهٔ نهایی دفاع | تصمیم نهایی دفاع و نمرهٔ عددی با مقیاس مشخص، ثبت‌کننده و زمان؛ نمرهٔ نهایی از رأی منفرد و از `result_status` پیگیری اداری جدا باشد. هر اصلاح تصمیم/نمره مقدار قبلی و جدید، عامل/زمان و دلیل را نگه دارد. مقیاس/حدنصاب و مرجع نهایی‌سازی باز است. |
| دفاع اصلاحی | رابطه با نوبت قبلی، زمان تازه، علت/الزامات اصلاح، تعیین‌کننده و وضعیت برنامه‌ریزی/برگزاری؛ هر reschedule و نتیجهٔ بعدی در تاریخچه باقی بماند. ردشدن به‌تنهایی دفاع اصلاحی را خودکار ایجاد نمی‌کند؛ سیاست آن باید تصویب شود. |

**وضعیت‌های مفهومی (نه enum اجرایی):** جلسه می‌تواند برنامه‌ریزی‌شده، برگزارشده/در انتظار نتایج یا لغوشده باشد؛ رأی هر داور pending/approve/reject؛ نتیجهٔ نهایی دفاع approved/rejected؛ و مسیر اصلاحی در صورت تصمیم مجاز، لازم‌شده/زمان‌بندی‌شده/انجام‌شده. زمان‌بندی و نتیجهٔ هر نوبت باید تاریخچهٔ مستقل داشته باشند. قواعد تجمیع رأی، نمره و رفتن از رد به اصلاح تا تصمیم مرجع آموزشی باز می‌مانند.

Proposal می‌تواند `approved` باقی بماند، درحالی‌که جلسهٔ دفاع برنامه‌ریزی‌شده، برگزارشده، نیازمند نتیجه یا دارای نوبت اصلاحی است. هیچ نگاشت خودکار از نتیجهٔ دفاع به `Proposal.status` تعریف نمی‌شود. هر تغییر در وضعیت Proposal، تصمیم جداگانهٔ محصول/گردش‌کار است.

**مرز append-only و استثنای privacy:** Model `ProposalIndustryEvent` update/delete از مسیر Eloquent را رد می‌کند، اما Migration `2026_12_25_000000_anonymize_test_student_account.php` برخی متن‌های event را برای redaction حریم خصوصی مستقیماً با Query Builder اصلاح می‌کند. این استثنا دربارهٔ history اداری است و مجوز تغییر/بازاستفادهٔ آن به‌عنوان history دفاع نیست.

> مدیر سامانه در فهرست رابطه‌های بالا نیست. هر سناریوی پشتیبانی با مدیر باید جداگانه تصویب شود و او را عضو صریح یکی از دو طرف کند؛ نقش admin هیچ دسترسی سراسری ایجاد نمی‌کند.

### ۲.۳ الگوریتم ایجاد، پایان و برقراری مجدد

1. درخواست ایجاد گفتگو فقط `recipient_id`، نوع رابطهٔ موردنظر و context لازم (مثلاً `proposal_id`) را می‌گیرد؛ کلید episode یا نتیجهٔ مجوز را از Client نمی‌پذیرد.
2. Resolver منبع را از DB می‌خواند، نقش‌های حسابی و رابطهٔ جاری را با قواعد بالا ارزیابی می‌کند و دو حساب را مرتب می‌کند.
3. در تراکنش، منبع/کلید رابطه قفل می‌شود. اگر episode باز موجود است همان برگردانده می‌شود؛ در غیر این صورت `episode_number = max + 1` درج می‌شود. ایجاد نمونه و گفتگو باید idempotent و در برابر درخواست هم‌زمان امن باشد.
4. همهٔ مسیرهای تغییردهندهٔ منبع، داخل همان تراکنش پس از نوشتن تغییر، `reconcile` را اجرا می‌کنند. predicateهای قبلی/جدید محاسبه می‌شوند؛ برای نمونهٔ باز که دیگر معتبر نیست `ended_at` و `end_reason` ثبت می‌شود. هیچ ردیف تاریخی حذف نمی‌شود.
5. اگر predicate بعداً دوباره معتبر شود، Resolver یک ردیف تازه با episode جدید می‌سازد؛ هیچ عملیات `reopen` روی ردیف قدیمی انجام نمی‌شود.
6. هر ارسال پیام و بارگذاری فایل—even اگر reconcile رویداد قبلی جا افتاده باشد—predicate جاری را دوباره زیر قفل بررسی می‌کند. اگر رابطه قطع است، پاسخ `409 relationship_ended` می‌دهد؛ در همان تراکنش episode را می‌بندد. این کنترل، مرجع امنیتی است؛ UI یا cache مرجع نیست.
7. برای جلوگیری از از دست‌رفتن transitionهای `valid → invalid → valid`، تمام مسیرهای نوشتن رسمی باید lifecycle hook داشته باشند. داده‌نویسی مستقیم/Import باید به همان سرویس متصل شود؛ کار بازبینی دوره‌ای فقط پشتیبان کشف ناسازگاری است، نه جایگزین hook تراکنشی.

## ۳. مسیرهای فعلی Backend که رابطه را تغییر می‌دهند

در پیاده‌سازی، همهٔ مسیرهای زیر باید در فهرست کنترل‌شدهٔ lifecycle قرار گیرند. عملیات‌های خواندنی مانند فهرست supervisorها به‌خودی‌خود رابطه را تغییر نمی‌دهند.

| مسیر فعلی | Controller / متد | اثر و اقدام lifecycle |
|---|---|---|
| `POST /register` | `AuthController::register` | ایجاد دانشجوی فعال و گروه حساب؛ به‌تنهایی رابطهٔ پرونده‌ای/گفتگو نمی‌سازد. منبع برای Proposalهای بعدی آماده می‌شود. |
| `PUT /student-profile` | `StudentProfileController::update` | `student_profiles.academic_group_id` و فیلدهای legacy حساب تغییر می‌کنند؛ قبل/بعد گروه دانشجو را مقایسه و episodeهای `student_department_head` مربوط را reconcile کند. |
| `POST /proposals` | `ProposalController::store` | ایجاد Proposal با `student_id`، `supervisor_id` و `academic_group_id` و ارسال؛ پس از ثبت موفق episodeهای دانشجو–استاد/مدیر گروه واجد شرایط reconcile شوند. Retry با Idempotency-Key نباید episode یا گفتگو تکراری بسازد. |
| `PUT /proposals/{id}` | `ProposalController::update` | ارسال مجدد و تغییر وضعیت Proposal؛ predicateهای واقعی messaging دوباره ارزیابی شوند. این statusها وضعیت دفاع نیستند و نباید از آنها رأی/نمره/جلسهٔ دفاع استنتاج شود. Assignmentهای موجود در این endpoint جاری از Client تغییر نمی‌کنند، ولی تغییرات آیندهٔ تخصیص هم باید lifecycle داشته باشند. |
| `DELETE /proposals/{id}` | `ProposalController::destroy` | فقط پیش‌نویس تخصیص‌نیافته و بدون تاریخچه حذف می‌شود؛ با FK/guard رابطه و گفتگوی تاریخی حذف Proposal ممنوع باشد. تست صریح لازم است. |
| `POST /proposals/{id}/supervisor-review` | `ProposalReviewController::reviewBySupervisor` | تغییر وضعیت به supervisor-approved، revision یا rejected؛ داخل همان تراکنش relationshipهای وضعیت‌محور reconcile شوند. تأیید استاد ممکن است رابطهٔ استاد–مدیر گروه را آغاز کند. |
| `POST /proposals/{id}/department-review` | `ProposalReviewController::reviewByDepartmentHead` | تأیید Proposal می‌تواند `referral` اداری append-only بسازد و pairهای پیامِ از قبل مجاز مسئول صنعت↔استاد/مدیر گروه را واجد شرط کند؛ برای دانشجو DM ایجاد نمی‌کند و رویداد دفاع نیست. |
| `POST /industry-liaison/proposals/{proposalId}/tracking-events` | `IndustryLiaisonWorkspaceController::recordEvent` | فقط history پیگیری اداری (`follow_up/status/final_result`) را append می‌کند؛ برای episodeهای پیام pairهای مسئول↔استاد/مدیر گروهِ از قبل مجاز lifecycle باز/بسته را تعیین می‌کند. هرگز رأی، نمره یا زمان دفاع نیست و بر pair مسئول↔دانشجو اثری ندارد. |
| `PUT /industry-liaison/academic-groups` | `AcademicGroupController::updateManaged` | pivot مسئول–گروه با `sync` تغییر می‌کند؛ حذف گروه از مدیریت، episodeهای مربوط به پرونده‌های آن گروه را می‌بندد. افزودن گروه خارج از تخصیص در منطق فعلی رد می‌شود. |
| `POST /academic-staff/` | `AcademicStaffController::store` | ایجاد supervisor/department_head؛ رابطهٔ تازه فقط در صورت تطبیق با پرونده/گروه معتبر قابل ایجاد است. |
| `PUT /academic-staff/{id}` | `AcademicStaffController::update` | نقش‌ها، گروه و گاهی فعال‌بودن کارمند تغییر می‌کند؛ نقش/گروه قبل و بعد snapshot و episodeهای مرتبط reconcile شوند. |
| `PATCH /academic-staff/{id}/status` | `AcademicStaffController::updateStatus` | فعال/غیرفعال‌کردن کارمند؛ غیرفعال‌سازی دسترسی همان حساب را می‌بندد، ولی طبق تعریف رابطه به‌تنهایی episode کسب‌وکار را حذف/پایان نمی‌دهد. |
| `POST /admin/users` | `AdminDashboardController::createUser` | ایجاد حساب، نقش، گروه و گروه‌های مدیریت‌شدهٔ مسئول صنعت؛ فقط رابطه‌های واجد source معتبر ساخته شوند. |
| `PUT /admin/users/{user}` | `AdminDashboardController::updateUser` | تغییر role، group، `managed_group_ids` و `is_active`؛ در همان تراکنش snapshot و lifecycle به‌روز شود؛ فعال‌بودن حساب جدا از episode ارزیابی شود. |
| `DELETE /admin/users/{user}` | `AdminDashboardController::deleteUser` | حذف فیزیکی یا غیرفعال‌سازی؛ وجود عضویت گفتگو/instance باید حساب را در دستهٔ دارای سابقه قرار دهد تا حذف فیزیکی مسدود و به غیرفعال‌سازی تبدیل شود. پیام‌ها و فایل‌ها باقی بمانند. |
| `PUT /admin/groups/{group}` | `AdminDashboardController::updateGroup` | تغییر نام ID canonical را عوض نمی‌کند؛ rename همگام legacy باید در predicate یک دورهٔ بی‌وقفه بماند. غیرفعال‌سازی گروه، رابطه‌های متکی به آن را می‌بندد. |
| `DELETE /admin/groups/{group}` | `AdminDashboardController::deleteGroup` | حذف گروهِ دارای وابستگی فعلاً با 409 رد می‌شود؛ relationship history نیز باید وابستگی دائمی و مانع حذف فیزیکی باشد. گروه بی‌وابستگی قابل حذف باقی می‌ماند. |
| `POST /admin/reset/proposals` | `AdminDashboardController::resetProposals` | reset فعلی بعضی Proposalهای غیرردشده و فاقد تاریخچهٔ صنعت را حذف می‌کند. قبل از حذف باید وجود هر conversation/relationship instance هم بررسی شود؛ پروندهٔ دارای تاریخچهٔ پیام باید حفظ و در شمارش گزارش شود. |
| `POST /academic-groups`، `POST /admin/groups` | `AcademicGroupController::store`، `AdminDashboardController::createGroup` | ایجاد گروه به‌تنهایی رابطهٔ فعال با پروندهٔ موجود ایجاد نمی‌کند؛ در تخصیص‌های بعدی، Resolver آن را لحاظ می‌کند. |

**تطبیق routeها:** در routeهای نوشتنی فعلیِ `backend/routes/api.php` مسیر mutation دیگری برای نقش، گروه، تخصیص استاد، پرونده یا رویداد پیگیری اداری پیدا نشد؛ `POST /academic-groups` و `POST /admin/groups` نیز در ردیف گروه‌سازی آمده‌اند. مسیرهای ورود/خروج، تغییر گذرواژه، نمایش فهرست‌ها و دانلود فایل‌های Proposal relation را تغییر نمی‌دهند. `GET /proposals/track/{trackingCode}` خواندنی و رهگیری Proposal/پیگیری اداری است؛ آن را نباید UI نتیجه یا schedule دفاع تلقی کرد. هر اصلاح آیندهٔ نمایش اداری جدا از feature دفاع تعریف شود.

**نتیجهٔ ممیزی write-pathهای موجود (بازبینی کد، بدون اجرای Migration):**

| داده | مسیرهای نوشتن تأییدشده |
|---|---|
| `users.role`, `roles`, `academic_group_id`, `is_active` | `AuthController::register` و `AdminDashboardController::createUser` حساب می‌سازند؛ `AdminDashboardController::updateUser` نقش‌ها را از `User::assignRoles` می‌گذراند و group/active را ذخیره می‌کند؛ `AcademicStaffController::store/update/updateStatus` هم برای حساب‌های staff همین فیلدهای نقش/گروه/فعال را می‌نویسد؛ `deleteUser` در شاخهٔ نگه‌داری تاریخچه `is_active=false` می‌کند. `DatabaseSeeder`/`AdminUserSeeder` مقداردهی اولیه دارند. Migration `2026_12_25_000000_anonymize_test_student_account.php` مستقیم role/roles/active را برای حساب آزمون بازنویسی می‌کند. |
| `student_profiles.academic_group_id` | `StudentProfileController::update`; ساخت/ویرایش حساب دانشجوی Admin و AcademicStaff با `studentProfile()->updateOrCreate`; Migrationهای canonical-group `2026_12_20...` و `2026_12_21...`; redaction مستقیم فیلدهای شخصی profile در `2026_12_25...` (نه group ID). |
| `proposals.student_id`, `supervisor_id`, `academic_group_id`, `status` | ایجاد/ارسال در `ProposalController::store`; ارسال مجدد و status در `ProposalController::update`; تصمیم‌ها/status در `ProposalReviewController::reviewBySupervisor/reviewByDepartmentHead`; `AdminDashboardController::resetProposals` و `ProposalController::destroy` حذف انبوه/تکی‌اند، نه ویرایش assignment. Migration `2026_12_22...` `academic_group_id` را backfill می‌کند. مسیرهای review/creation باید hook lifecycle داشته باشند؛ reset و delete باید سابقهٔ relationship/conversation را نیز محافظت کنند. |
| pivot `industry_liaison_academic_group` | `AcademicGroupController::updateManaged` و `AdminDashboardController::createUser/updateUser` با `managedAcademicGroups()->sync`; Migration ساخت جدول فقط schema است. `deleteUser`/`deleteGroup` حذف حساب/گروه را کنترل می‌کنند؛ FKها در pivot cascade دارند، پس حذف فیزیکی گروه/مسئول پس از افزودن episode تاریخی باید همچنان مسدود/به deactivate تبدیل شود. |
| `proposal_industry_events` (referral/status/final result) | referral در `ProposalReviewController::reviewByDepartmentHead`; status/final_result و follow_up در `IndustryLiaisonWorkspaceController::recordEvent`; Migration `2026_12_23...` برای approvedهای قبلی referral درج می‌کند. Model جلوی Eloquent update/delete را می‌گیرد؛ استثنای redaction مستقیم Migration `2026_12_25...` در §۲.۲ توضیح داده شد. FK خود event به Proposal `RESTRICT` است و `resetProposals` پروندهٔ دارای هر industry event را کنار می‌گذارد. |

همچنین `AdminDashboardController::updateGroup` با bulk Query Builder نام legacy متنی را در `users.academic_group` و `student_profiles.academic_group` عوض می‌کند، اما `academic_group_id`های canonical را دست نمی‌زند؛ این rename نباید episode را ببندد. `backend/routes/console.php` فقط command خواندنی `academic-groups:audit` دارد. در جست‌وجوی repository برای فایل‌های import/job/observer و الگوهای `ShouldQueue`, `Excel::`, `dispatch`, `upsert` مسیر اجرایی مرتبط دیگری پیدا نشد؛ این نتیجه نبود importer/Job فعلی را نشان می‌دهد، نه تضمین آینده. Migrationها و Seederها مسیر نوشتن زمان نصب/maintenance هستند و نباید به‌عنوان hook آنلاین lifecycle تلقی شوند. جست‌وجوی routeهای mutation در `backend/routes/api.php` نیز مسیر دیگری برای فیلدهای فهرست‌شده نشان نداد.

**اقدام لازم برای اجرای طرح:** hookهای write آنلاین بالا باید داخل همان transaction منبع و از یک LifecycleService مرکزی reconcile شوند؛ به‌ویژه bulk/rename/deactivation، حذف‌ها، registration و pivot sync باید در registry و تست endpoint پوشش داشته باشند. Seederها/Backfillهای موجود دادهٔ پیام تولید نمی‌کنند. هر bulk/import آینده باید صریحاً از همان سرویس عبور کند یا در زمان import غیرفعال، با reconcile کنترل‌شده پس از import بسته/ساخته شود؛ هیچ مسیر مستقیم جدیدی نباید lifecycle را دور بزند.

### ۳.۱ تغییرات حفاظتی در مسیرهای حذف موجود

- `deleteUser`: شمارش `conversation_participants`/`relationship_instances` در وابستگی‌های دارای سابقه؛ در حضور تاریخچه، فقط غیرفعال‌سازی/anonymization مطابق رفتار موجود، نه hard delete.
- `resetProposals`: Proposalهای دارای relationship/conversation را از مجموعهٔ قابل reset خارج کند؛ پیام‌ها یا FKهایشان را cascade-delete نکند.
- `destroy Proposal`: پیش‌نویس قابل حذف نباید هیچ relationship/conversation داشته باشد؛ `RESTRICT` در FK آخرین حفاظت باشد.
- `deleteGroup`: وجود episode تاریخی، حتی بسته، مانع حذف فیزیکی باشد؛ در صورت نیاز گروه deactivate شود.

این اصلاحات برای حفظ طرح و تاریخچه‌اند و نباید behavior حفظ سوابق فعلی رد نهایی، اعلان‌ها یا پیگیری‌های اداری را تضعیف کنند.

## ۴. طرح Schema پیشنهادی

برای اجرای دقیق episode، یک جدول پشتیبانِ پنجم به نام `relationship_instances` ضروری است؛ چهار جدول پیام‌رسان زیر همان جداول اصلی‌اند. همهٔ نام‌ها و نوع‌های زیر طرح‌اند و باید با driver واقعی، نسخه Laravel و migrationهای موجود تطبیق داده شوند.

### ۴.۱ `relationship_instances` — دوره‌های رابطه

| ستون | نوع/قید پیشنهادی | کاربرد |
|---|---|---|
| `id` | bigint PK | شناسهٔ داخلی |
| `public_id` | UUID unique | ارجاع عمومی بدون افشای کلید ترتیبی |
| `relationship_type` | varchar(50), index | یکی از نوع‌های تعریف‌شده در §۲.۲ |
| `participant_low_id`, `participant_high_id` | FK users, `RESTRICT`; شرط ترتیب ثابت و متفاوت‌بودن دو طرف | دو حساب این دوره |
| `proposal_id` | non-null FK `proposals`, `RESTRICT`, index | منبع اجباری و مستقل هر relationship instance؛ هر پنج نوع مجاز به یک Proposal مشخص و context همان پرونده متصل‌اند. زوج حساب یکسان در دو Proposal، دو منبع/episode مستقل دارد. |
| `academic_group_id` | nullable FK academic_groups, `RESTRICT`, index | گروه canonical مربوط |
| `referral_event_id` | nullable FK `proposal_industry_events`, `RESTRICT` | رویداد referral اداری مبنای pairهای مسئول صنعت با استاد/مدیر گروه؛ برای pair دانشجو استفاده/اعطای دسترسی نمی‌شود و معنای دفاع ندارد |
| `source_key` | char(64), index | hash پایدار از نوع + pair + منبع canonical؛ نه دادهٔ ورودی Client |
| `episode_number` | unsigned integer | دورهٔ متوالی برای همان source key |
| `started_at`, `ended_at` | timestamps; `ended_at` nullable | بازهٔ اعتبار؛ بسته‌شده immutable |
| `end_reason` | nullable varchar(80) | مانند `assignment_changed`, `group_changed`, `referral_invalidated`, `administrative_tracking_completed`; فقط علت پایان رابطهٔ پیام اداری، نه وضعیت دفاع |
| `source_snapshot` | nullable JSON | شناسه‌ها/نسخهٔ لازم برای audit، بدون متن پیام یا PII غیرضروری |
| `created_at`, `updated_at` | timestamps | نگه‌داری |

قید یکتا: `unique(source_key, episode_number)`؛ episode باز فعال با قفل ردیف منبع و سرویس lifecycle یکتا می‌شود. از قید unique چندستونی nullable یا partial index وابسته به یک DB خاص به‌عنوان تنها حفاظت استفاده نشود. دوره‌ها حذف نمی‌شوند.

### ۴.۲ `conversations`

| ستون | نوع/قید پیشنهادی | کاربرد |
|---|---|---|
| `id` | bigint PK | شناسهٔ داخلی |
| `public_id` | UUID unique | شناسهٔ API |
| `relationship_instance_id` | FK relationship_instances, `RESTRICT`, unique | دقیقاً یک thread برای هر دورهٔ رابطه |
| `status` | varchar/enum محدود به `open`, `closed` | حالت نمایشی/نوشتنی؛ نتیجهٔ lifecycle |
| `closed_at` | nullable timestamp | زمان بسته‌شدن |
| `close_reason` | nullable varchar(80) | علت پایان رابطه |
| `created_at`, `updated_at` | timestamps | نگه‌داری |

گفتگوی بسته فقط خواندنی است؛ `status=open` به‌تنهایی مجوز ارسال نیست و همواره Resolver منبع جاری را بررسی می‌کند. گفتگو و روابطش hard-delete نمی‌شوند.

### ۴.۳ `conversation_participants`

| ستون | نوع/قید پیشنهادی | کاربرد |
|---|---|---|
| `id` | bigint PK | شناسهٔ ردیف |
| `conversation_id` | FK `conversations`, `RESTRICT`, `index` | گفتگوی والد |
| `user_id` | FK `users`, `RESTRICT`, `index` | شناسهٔ ثابت حساب |
| `joined_at` | timestamp | زمان عضویت |
| `created_at` | timestamp | نگه‌داری |

قید `unique(conversation_id, user_id)`؛ تعداد دقیقاً دو عضو با ایجاد تراکنشی و invariant سرویس تضمین شود (پس از درج عضو دوم finalization شود و API پیش از آن گفتگو را نبیند). اعضا پس از پایان رابطه حذف/تعویض نمی‌شوند. رسید خواندن در ردیف Message برای گیرنده ذخیره می‌شود؛ نیازی به جایگزینی عضویت با نقش‌های هر پنل نیست.

### ۴.۴ `messages`

| ستون | نوع/قید پیشنهادی | کاربرد |
|---|---|---|
| `id` | bigint PK | ترتیب صفحه‌بندی |
| `public_id` | UUID unique | شناسهٔ API |
| `conversation_id` | FK conversations, `RESTRICT`, index `(conversation_id,id)` | thread |
| `sender_id`, `recipient_id` | FK users, `RESTRICT`, index برای Inbox/unread | نویسنده و تنها گیرندهٔ دونفره |
| `body` | nullable text با سقف طول در validation | متن plain text؛ ممکن است خالی باشد فقط اگر پیوست مجاز دارد |
| `idempotency_key` | nullable UUID/string | جلوگیری از ارسال تکراری؛ unique بر `(conversation_id,sender_id,idempotency_key)` |
| `read_at` | nullable timestamp | رسید خواندن فقط برای همین گیرنده |
| `created_at` | timestamp, index `(conversation_id,created_at,id)` | ترتیب/صفحه‌بندی |

هر پیام بعد از ثبت غیرقابل‌ویرایش/حذف است؛ اصلاح با پیام تازه انجام می‌شود. قبل از commit، سرویس اثبات می‌کند sender و recipient دقیقاً همان دو عضوند. کلید idempotency خالی برای پیام‌های قدیمی ممکن است؛ رفتار unique nullable با DB driver تست شود.

### ۴.۵ `message_attachments`

| ستون | نوع/قید پیشنهادی | کاربرد |
|---|---|---|
| `id` | bigint PK | شناسهٔ داخلی |
| `public_id` | UUID unique | شناسهٔ API |
| `message_id` | FK messages, `RESTRICT`, index | پیام والد |
| `storage_disk` | varchar(40) | نام disk خصوصی |
| `storage_key` | varchar(512), unique | کلید تصادفی تولیدشدهٔ سرور؛ هرگز مسیر Client |
| `original_name` | varchar(255) | نام امن‌شده فقط برای download header/UI |
| `detected_mime_type` | varchar(127) | MIME کشف‌شده از محتوا |
| `extension` | varchar(16) | پسوند allowlistشده |
| `byte_size` | unsigned bigint | اندازهٔ واقعی |
| `sha256` | char(64) | تشخیص خرابی/یکتایی اختیاری |
| `scan_status` | varchar(20) محدود: `pending`, `clean`, `rejected` | quarantine و اسکن |
| `created_at` | timestamp | زمان بارگذاری |

ردیف/فایل پیوست پیام ثبت‌شده حذف نمی‌شود. FKهای پیام، کاربر، گفتگو و relationship history روی delete از نوع restrict/no cascade باشند؛ cleanup ذخیره‌سازی فقط orphanهای ناقص و فاقد DB reference را هدف بگیرد، نه پیام تاریخی.

## ۵. API پیشنهادی

همهٔ مسیرها زیر `auth:sanctum` و `active` هستند؛ middleware نقش به مسیر پیام‌رسان اضافه نشود، زیرا حساب چندنقشی صندوق حسابی دارد. محدودیت نرخ به‌صورت user+IP و per-conversation تنظیم شود.

| Method / Path | ورودی/خروجی و مجوز |
|---|---|
| `GET /conversations` | فقط گفتگوهای عضویت حساب فعال؛ صفحه‌بندی، طرف گفتگو، وضعیت، زمان آخرین پیام و unread count. آخرین متن پیام فقط اگر UI به آن نیاز دارد و همچنان فقط برای عضو. |
| `POST /conversations` | `{recipient_id, relationship_type, context_id}` + `Idempotency-Key`; Resolver منبع را بررسی و همان episode باز را idempotently برمی‌گرداند یا برای رابطهٔ واقعاً تازه thread تازه می‌سازد. self-chat، participant سوم و Admin override رد می‌شوند. |
| `GET /conversations/{conversation}` | عضو فعال، جزئیات thread و وضعیت قابل‌ارسال/علت بسته‌شدن؛ کاربر غیرعضو پاسخ 404 عمومی بگیرد. |
| `GET /conversations/{conversation}/messages?before_id=&limit=` | عضو فعال؛ cursor pagination با سقف ثابت؛ پس از قطع رابطه هم تاریخچه قابل خواندن است. |
| `POST /conversations/{conversation}/messages` | JSON متن یا multipart برای متن/فایل؛ عضو، حساب فعال و episode جاری لازم است. پیام جدید در thread بسته: `409 relationship_ended`. Idempotency برای retry. |
| `POST /messages/{message}/read` یا batch `POST /conversations/{conversation}/read` | فقط گیرندهٔ عضو می‌تواند `read_at` را ثبت کند؛ marker زمان‌پذیر و idempotent. برای حساب غیرفعال ممنوع. رابطهٔ جاری لازم نیست. |
| `GET /attachments/{attachment}/download` | فقط عضو فعال همان conversation؛ پیوست پیام قدیمی حتی پس از قطع رابطه قابل دانلود است. رابطهٔ جاری لازم نیست. پاسخ stream خصوصی، `Cache-Control: private, no-store` و `X-Content-Type-Options: nosniff`. |

خطاهای مجوز برای کاربر غیرعضو، IDOR را افشا نکنند (404)، غیرفعال/احرازنشده توسط middleware رد شود و رابطهٔ پایان‌یافته در نوشتن پاسخ 409 با کد ماشینی مشخص بدهد. هیچ URL عمومی یا signed URL بلندمدت صادر نشود.

## ۶. سرویس مرکزی و تراکنش‌ها

کلاس‌های پیشنهادی (نام‌ها طرح‌اند):

- `app/Services/Messaging/RelationshipResolver.php`: تولید source key و زوج حساب، ارزیابی predicateهای جدول §۲.۲ با منطق group canonical/legacy هم‌راستا با workflow.
- `app/Services/Messaging/RelationshipLifecycleService.php`: reconcile قبل/بعد mutation، بستن episode، ساخت episode تازه و قفل/ترتیب قفل منبع.
- `app/Services/Messaging/ConversationAuthorization.php` (یا Policy): `canReadHistory`, `canSend`, `canReadAttachment`, `canMarkRead`; هیچ مسیر API مستقیم query آزاد روی message نداشته باشد.
- `app/Services/Messaging/ConversationService.php`: create-or-get thread، اطمینان از دقیقاً دو عضو و صفحه‌بندی.
- `app/Services/Messaging/MessageService.php`: validate/send/idempotency/read receipt و outbox/notification.
- `app/Services/Messaging/PrivateAttachmentService.php`: quarantine، نام‌گذاری کلید، ذخیره/پاک‌سازی جبرانی و stream امن.

ترتیب برای هر نوشتن: authenticate+active → membership → قفل conversation/relationship instance و منبع با ترتیب ثابت → بررسی predicate زنده → validate payload → ذخیره/DB transaction → commit. تغییر منبع و بستن episode باید در یک تراکنش اتمیک باشند. برای فایل، عملیات filesystem تراکنشی نیست: ابتدا فایل قرنطینه، DB transaction برای message/attachment، در خطای rollback فایل موقت پاک؛ job پاکسازی فقط orphanهای دارای سن کافی را پاک می‌کند. روی retryها کلید idempotency مانع پیام/اعلان تکراری می‌شود.

## ۷. فایل خصوصی و کنترل دانلود

1. فایل در disk غیر-public (در پیکربندی فعلی `FILESYSTEM_DISK=local` نمونهٔ مناسب است؛ مسیر public/static نیست) ذخیره شود؛ فایل‌سیستم production باید private ACL و backup محافظت‌شده داشته باشد.
2. نام واقعی Client فقط metadata امن است. storage key با UUID تصادفی، مسیر ثابت و بدون directory/name ورودی ساخته شود؛ از `Storage::url()` عمومی استفاده نشود.
3. allowlist extension/MIME/اندازه در سمت سرور؛ MIME از بایت محتوا تشخیص داده شود؛ فایل مشکوک در quarantine تا نتیجهٔ scan قابل دانلود نباشد. SVG/HTML و محتوای فعال یا رد شوند یا فقط download با `nosniff` انجام شود.
4. برای هر upload و download دوباره auth، active account، membership و ownership همان attachment→message→conversation بررسی شود. دانلود تاریخی پس از قطع relation مجاز است؛ برای حساب غیرفعال یا عضو دیگر خیر.
5. پاسخ با stream از controller، نام فایل sanitize‌شده، `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store` و بدون CORS/public cache. هیچ storage path یا signed URL به Client داده نشود.
6. سقف فایل/تعداد پیوست، rate limit، quota، timeout و پاک‌سازی orphan پیش از rollout تعیین شوند. هر حذف فایل فقط براساس پاک‌سازی رکورد staging ناقص مجاز است؛ attachment متصل به message تاریخی پاک نمی‌شود.

## ۸. اعلان پیام جدید با حفظ زیرساخت موجود

- از `InternalNotificationWriter::send` و جدول فعلی `internal_notifications` استفاده شود؛ هیچ تغییر schema یا حذف/ویرایش اعلان‌های قبلی لازم نیست.
- برای هر پیام، یک اعلان برای گیرندهٔ دیگر در همان تراکنش منطقی/outbox ساخته شود: `type=message_received`, عنوان عمومی مانند «پیام جدید»، متن عمومی مانند «یک پیام جدید دریافت کردید»، `proposal_id` فقط در صورت context معتبر، و `dedupe_key=message:{message_public_id}:user:{recipient_id}` (کمتر از سقف ۱۹۰ کاراکتر).
- **متن، excerpt، نام پیوست و محتوای فایل در notification title/message/dedupe یا ActivityLog نوشته نشود.** اعلان یک indicator است، نه transcript. گیرنده باید به Inbox مجاز برود.
- اعلان فقط وقتی recipient فعال است ساخته شود. پیام در صورت غیرفعال‌بودن گیرنده همچنان با recipient id حفظ می‌شود؛ اعلان بعداً قابل ساخت/نمایش پس از فعال‌شدن برحسب طراحی retry است، ولی غیرفعال‌سازی هیچ داده‌ای را حذف نمی‌کند.
- بازکردن Notification به‌تنهایی لزوماً `messages.read_at` را تغییر نمی‌دهد؛ رسید خواندن فقط با endpoint پیام ثبت می‌شود. اگر notification با خواندن پیام همگام شود، update باید فقط اعلان همان recipient و همان dedupe key را لمس کند.
- Admin اعلان پیام خصوصی دیگران را نمی‌گیرد و اعلان‌های مدیریتی موجود از فعالیت‌های دیگر بدون تغییر باقی می‌مانند.

## ۹. ترتیب پیاده‌سازی مرحله‌بندی‌شده

### مرحلهٔ ۰ — قرارداد و baseline

- **کارها:** تثبیت predicateهای messaging و truth table رابطه‌ها، قرارداد endpoint و caps فایل؛ تصمیم صریح دربارهٔ pair مستقیم مسئول صنعت↔دانشجو (تا آن زمان غیرفعال)؛ بازبینی write pathهای منبع. statusهای `proposal_industry_events` صرفاً administrative tracking هستند و terminal state دفاع نیستند. چون منبع مستقل دفاع در Backend وجود ندارد، تعریف/پیاده‌سازی آن باید به‌عنوان work package و gate مستقل از پیام‌رسان برنامه‌ریزی شود؛ سیاست‌های آموزشیِ نمره/تجمیع رأی/دفاع اصلاحی نیز باید پیش از schema نهایی تعیین شوند. این برنامه به‌تنهایی آن feature را اجرا نمی‌کند. Baseline فقط در DB تست مجزا تهیه شود.
- **Backend tests:** تست‌های unit برای ماتریس رابطه بر اساس fixtureهای ساختگی؛ هیچ DB اصلی/دادهٔ واقعی.
- **Frontend tests:** تست helperهای مدل status/role و مرور مسیر پنل‌ها؛ هنوز UI پیام اضافه نمی‌شود.
- **ریسک:** legacy group values و تفاوت وضعیت Proposal با وضعیت پیگیری اداری ممکن است predicate رابطه را مبهم کند؛ هیچ‌یک نباید به وضعیت دفاع تعبیر شود. تصمیم DM مسئول↔دانشجو و scope رابطه باید پیش از فعال‌کردن Resolver مستند شود.

### مرحلهٔ ۱ — ledger رابطه و lifecycle hooks

- **کارها:** مدل/جدول `relationship_instances` additive؛ Resolver و LifecycleService؛ قفل و idempotency episode؛ اتصال hook به مسیرهای §۳. آزمون مسیرهای POST/PUT/DELETE واقعی با before/after؛ اضافه‌کردن وابستگی چت به `deleteUser`, `deleteGroup`, Proposal destroy و admin reset.
- **Backend tests:** transition valid→invalid، invalid→valid با episode جدید، بدون تغییر، multi-role حفظ رابطه، group rename بدون قطع، group deactivation/assignment removal، reset/delete محافظت‌شده و retry/هم‌زمانی. برای pairهای مجاز مسئول↔استاد/مدیر گروه، `final_result`/status terminal باید episode اداری را ببندد و status بازِ بعدی با episode تازه بازگردد؛ رویداد و تاریخچه تغییر/حذف نشود. هیچ تستی این فیلدها را رأی/نتیجهٔ دفاع تلقی نکند و هیچ تستی pair مسئول↔دانشجو را مجاز نکند.
- **Frontend tests:** آزمون API/helper برای mapping وضعیت relationship-open/ended، هنوز بدون ارسال واقعی.
- **ریسک:** یک مسیر mutation جاافتاده یا bulk write بیرون سرویس می‌تواند episode را دیر ببندد؛ مسیرهای بالای جدول باید به‌عنوان release checklist پوشش داده شوند.

### مرحلهٔ ۲ — schema اصلی پیام و مدل‌ها

- **کارها:** Migrationهای additive برای `conversations`, `conversation_participants`, `messages`, `message_attachments`، FKهای restrict/indexها، invariant دو عضو و مدل‌های Eloquent. اجرای تست Migration فقط در پایگاه تست خالی و تست حفظ داده با fixture؛ هیچ `migrate:fresh` روی DB اصلی.
- **Backend tests:** up/down در DB موقت (down فقط برای پایگاه تست disposable)، FK/restrict، unique/idempotency، pagination index، عضویت دقیقاً دو نفر، حفظ همهٔ جداول notification/history موجود در fixture pre-migration.
- **Frontend tests:** تست قرارداد types/serialization یا API parsing با نمونه‌های fixture.
- **ریسک:** تفاوت MySQL/SQLite در check constraints، nullable unique و JSON؛ migration باید روی DBهای واقعاً پشتیبانی‌شده verify شود، بدون دست‌کاری دادهٔ production.

### مرحلهٔ ۳ — سرویس مجوز و متن/Inbox API

- **کارها:** Authorization/Conversation/Message services، APIهای فهرست، create-or-get، تاریخچه، ارسال متن، رسید خواندن؛ routeها فقط auth+active؛ rate limiting و responseهای بی‌نشت.
- **Backend tests:** ماتریس نقش/زوج‌های مصوب (زوج liaison↔student تا تصمیم محصول مجاز نیست)، role switching با یک Inbox، admin non-member forbidden، IDOR، participant سوم، inactive account، closed history read-only، relation reactivation creates new conversation، XSS as plain text، pagination، idempotent send، read receipt فقط گیرنده، race ارسال/قطع رابطه. اگر DM مستقیم دانشجو↔مسئول بعداً تصویب شد، فقط defense context مجاز باید Resolver را فعال کند.
- **Frontend tests:** `frontend/tests/internal-messaging-api.test.js` (Node test/fetch mock): request, auth header, pagination, 409 relationship-ended, 401/403 و retry/cancel.
- **ریسک:** کش‌کردن عضویت/رابطه در UI یا API می‌تواند write پس از revoke را بپذیرد؛ هر write باید سروری و transactional validate شود.

### مرحلهٔ ۴ — upload و download خصوصی

- **کارها:** PrivateAttachmentService، quarantine، allowlist، quota، stream endpoint و پاک‌سازی orphan؛ download از مسیر API احراز‌شده، نه URL مستقیم.

- **Backend tests:** MIME spoof، پسوند نامعتبر، oversize، path traversal، نام خطرناک، فایل quarantine، attachment IDOR، non-member/inactive، دانلود پس از قطع رابطه برای اعضای فعال، no-store/nosniff، DB rollback و orphan cleanup؛ تست stream روی disk موقت.
- **Frontend tests:** FormData (بدون set دستی Content-Type boundary)، upload progress/error، نمایش خطای 413/415، لینک download از endpoint auth؛ Node test و مرورگر smoke در همهٔ نقش‌ها.
- **ریسک:** نبود antivirus/storage private در محیط deploy، orphan فایل، حجم و هزینهٔ ذخیره‌سازی؛ rollout تا تأیید disk و backup متوقف بماند.

### مرحلهٔ ۵ — اعلان، Inbox مشترک و اتصال پنل‌ها

- **کارها:** اعلان عمومی و dedupe پس از پیام موفق؛ component مشترک Inbox/conversation/messages/attachments؛ mount در Dashboardهای پنج‌گانه بدون نقش‌محوری داده؛ کنتراست/RTL/keyboard.
- **Backend tests:** recipient-only notification، عدم نشت body/file name، inactive recipient، dedupe در retry، notification read از message read جدا، حفظ `InternalNotificationsTest`.
- **Frontend tests:** `frontend/tests/internal-messaging-ui.test.js` با روش قابل پشتیبانی توسط test stack فعلی (Node test برای pure helpers و API mocks؛ مرورگر smoke برای interaction)، plus `internal-notifications.test.js`: unread badge، refresh، thread closed read-only، disabled account، same Inbox در role switch، attachment state، empty/error/loading/RTL/keyboard در پنج پنل.
- **ریسک:** تغییر Inbox در پنل Admin نباید به‌اشتباه دسترسی محتوایی برای admin بدهد؛ اعلان‌های فعلی و ساختار پنج داشبورد نباید regression کنند.

### مرحلهٔ ۶ — یکپارچه‌سازی، امنیت و rollout

- **کارها:** اجرای کل suite روی DB تست؛ audit route/middleware/rate limits/logging/cache/storage; تطبیق تعداد رابطه‌ها و حفاظت داده؛ feature flag محدود، سپس فعال‌سازی تدریجی؛ مانیتور outbox، error 409، orphan و storage.
- **Backend tests:** کل suite Laravel؛ رگرسیون `AdminDeletionSafetyTest`, `AdminProposalResetTest`, `InternalNotificationsTest`, `IndustryLiaisonAdministrativeTrackingTest`, `StudentProposalDeletionTest`, workflowهای Supervisor/DepartmentHead و preservation migration.
- **Frontend tests:** `npm test`, `npm run build`, تست دستی/مرورگری Inbox برای هر پنج پنل و role switch؛ بدون ایجاد دادهٔ واقعی در دیتابیس اصلی.
- **ریسک:** rollout ناموفق ممکن است اعلان تکراری، مسیر فایل عمومی یا تاریخچهٔ ناقص بسازد؛ rollback فقط feature flag/کد باشد، نه حذف جدول/داده؛ داده‌های پیام و اعلان پس از rollback حفظ شوند.

## ۱۰. فایل‌های درگیر در پیاده‌سازی آینده

### Backend — فایل‌های جدید

- `backend/database/migrations/*_create_relationship_instances_table.php`
- `backend/database/migrations/*_create_conversations_table.php`
- `backend/database/migrations/*_create_conversation_participants_table.php`
- `backend/database/migrations/*_create_messages_table.php`
- `backend/database/migrations/*_create_message_attachments_table.php`
- `backend/app/Models/RelationshipInstance.php`, `Conversation.php`, `ConversationParticipant.php`, `Message.php`, `MessageAttachment.php`
- `backend/app/Services/Messaging/RelationshipResolver.php`
- `backend/app/Services/Messaging/RelationshipLifecycleService.php`
- `backend/app/Services/Messaging/ConversationAuthorization.php`
- `backend/app/Services/Messaging/ConversationService.php`
- `backend/app/Services/Messaging/MessageService.php`
- `backend/app/Services/Messaging/PrivateAttachmentService.php`
- کنترلرها/Requestها برای Conversations، Messages و Attachments؛ مسیر دقیق با قرارداد نهایی تثبیت شود.
- تست‌های Feature/Unit متناظر برای relationship lifecycle، API، فایل، اعلان و حفظ تاریخچه.

### Backend — فایل‌های موجودی که باید تغییر کنند

- `backend/routes/api.php` — endpointهای پیام‌رسان تحت auth+active و rate limit.
- `backend/app/Http/Controllers/Api/StudentProfileController.php` — `update`.
- `backend/app/Http/Controllers/Api/ProposalController.php` — `store`, `update`, `destroy`.
- `backend/app/Http/Controllers/Api/ProposalReviewController.php` — `reviewBySupervisor`, `reviewByDepartmentHead`.
- `backend/app/Http/Controllers/Api/IndustryLiaisonWorkspaceController.php` — `recordEvent` باید برای pairهای اداریِ از قبل مجاز به LifecycleService وصل شود؛ معنای رویدادهای اداری به دفاع تغییر نکند. Feature دفاع controller/route مستقلِ فاز بعد می‌خواهد.
- `backend/app/Http/Controllers/Api/AcademicStaffController.php` — `store`, `update`, `updateStatus`.
- `backend/app/Http/Controllers/Api/AcademicGroupController.php` — `store`, `updateManaged`.
- `backend/app/Http/Controllers/Api/AdminDashboardController.php` — `createUser`, `updateUser`, `deleteUser`, `createGroup`, `updateGroup`, `deleteGroup`, `resetProposals`.
- `backend/app/Models/User.php`, `Proposal.php`, `AcademicGroup.php`, `ProposalIndustryEvent.php` — روابط ORM/قیدهای لازم، بدون تغییر تاریخچهٔ موجود.
- `backend/app/Support/InternalNotificationWriter.php` — در صورت نیاز helper اعلان dedupe؛ متن عمومی و recipient-only.
- `backend/config/filesystems.php` و محیط deploy — اطمینان از disk خصوصی؛ secret/path واقعی در Git ثبت نشود.
- فایل‌های test موجود: `InternalNotificationsTest.php`, `AdminProposalResetTest.php`, `AdminDeletionSafetyTest.php`, `IndustryLiaisonAdministrativeTrackingTest.php`, `StudentProposalDeletionTest.php`, `SupervisorDashboardWorkflowTest.php`, `DepartmentHeadDashboardWorkflowTest.php`, `ProposalMigrationPreservationTest.php`.

### Frontend — فایل‌های جدید/موجود

- جدید: `frontend/src/components/InternalMessaging.jsx` (یا split Inbox/Thread/Composer), `frontend/src/styles/internal-messaging.css` و تست‌های `frontend/tests/internal-messaging-api.test.js`, `internal-messaging-ui.test.js`.
- موجود: `frontend/src/services/api.js` برای API/multipart/download؛ `InternalNotifications.jsx` برای فقط اعلان؛ پنل‌های `Dashboard.jsx`, `SupervisorDashboard.jsx`, `DepartmentHeadDashboard.jsx`, `IndustryLiaisonDashboard.jsx`, `AdminDashboard.jsx` برای mount کامپوننت مشترک.
- رگرسیون تست: `frontend/tests/internal-notifications.test.js`, `student-profile-form.test.js`, `industry-liaison-tracking-api.test.js`, `supervisor-review-api.test.js`, `department-head-dashboard-api.test.js`, `admin-dashboard-api.test.js`.

## ۱۱. ترتیب وابستگی‌ها، Gateها و ریسک‌های سراسری

**ترتیب لازم:** قرارداد/قواعد رابطه → relationship ledger و پوشش مسیرهای mutation → schema پیام additive → سرویس مجوز و متن → فایل خصوصی → اعلان و UI مشترک → آزمون یکپارچه/rollout.

هیچ مرحله‌ای نباید قبل از gate مرحلهٔ قبلی به production برسد. به‌خصوص: ابتدا تصویب predicateهای پیام‌رسان، sourceهای مجاز و تصمیم زوج مسئول↔دانشجو؛ statusهای `administrative_status/final_result` معیار دفاع نیستند. سپس FKهای restrict و test preservation؛ و پیش از upload، تأیید private disk/quarantine/backup. feature دفاعی مستقل gate، schema و مجوز جداگانه می‌خواهد.

ریسک‌های سراسری:

- فراموش‌شدن write pathهای User/Proposal/Group، race condition یا import مستقیم DB می‌تواند stale episode بسازد؛ از mutation registry و تست‌های endpoint-based استفاده شود.

- رابطهٔ چندپرونده‌ای ممکن است برای یک زوج چند thread بسازد؛ Inbox باید threadها را با context جدا نشان دهد، نه اینکه فقط زوج کاربران را unique کند.

- FK cascade، reset پروپوزال یا hard-delete کاربر می‌تواند تاریخچه را نابود کند؛ از `RESTRICT`، وابستگی‌های reset/delete و regression preservation استفاده شود.

- پرش نقش فعال نباید Inbox تازه بسازد؛ از account ID ثابت استفاده شود.

- فاش‌شدن body از notification/activity/admin یا فایل از URL عمومی نقض محرمانگی است؛ response/log tests release-blocking باشند.

- تفاوت legacy group name و canonical ID باید همان قاعدهٔ workflow را مصرف کند؛ دو پیاده‌سازی مستقل احتمال مجوز نادرست دارد.

- غیرفعال‌سازی حساب دسترسی آن را قطع می‌کند، اما نباید پیام/فایل را حذف کند؛ رفتار طرف فعال و اعلان گیرندهٔ غیرفعال باید با سیاست §۱ منطبق بماند.

## ۱۲. خط مبنای اجرای مرحلهٔ صفر — ۲۰۲۶-۱۲-۱۶

### Git و حفظ workspace

- Branch: `arena/589a29a1-student-project`؛ HEAD پیش از این ثبت: `1a532ae`.
- پیش از آزمون‌ها هیچ فایل staged نبود. فقط دو سند فاز ۱۷ modified بودند؛ چهار patch نامرتبط (`notification-auth-fix.patch`, `phase12.patch`, `phase14-security.patch`, `phase9-working-tree.patch`) untracked و دست‌نخورده ماندند.
- `git ls-files --deleted` خروجی نداشت؛ README حذف‌شده در وضعیت tracked فعلی ظاهر نشد و restore/ویرایش نشد.
- پس از تغییرات مستنداتی و آزمون/build، هیچ کد، Migration، ساختار دیتابیس یا فایل نامرتبطی تغییر داده یا stage/commit نشد.

### ایزوله‌بودن Backend و نتیجه

- `backend/phpunit.xml` برای تست‌ها `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `DB_URL` خالی تنظیم می‌کند؛ متغیرهای محیطی `DB_CONNECTION`, `DB_DATABASE`, `DB_URL` نیز unset بودند، و فایل `backend/.env` و config cache وجود نداشت. تست هم‌زمانی Proposal نیز دیتابیس SQLite موقت در مسیر temp ایجاد و config خود را به همان فایل تغییر می‌دهد.
- بنابراین پیکربندی مشاهده‌شده برای تست به دیتابیس اصلی اشاره نمی‌کند. بااین‌حال، PHP، Composer vendor و PHPUnit در محیط نصب نبودند (`php: command not found`)، پس اجرای تست Backend ممکن نشد؛ این مورد **blocker محیط اجرا** است، نه شکست تست. برای جایگزینی، هیچ Migration یا فرمان backend اجرا نشد.
- دیتابیس اصلی دست‌نخورده ماند.

### Frontend و بررسی diff

- `npm test`: موفق، **۱۲۴ passed / ۰ failed / ۰ skipped**.
- `npm run build`: موفق؛ Vite `8.3.8` build را کامل کرد.
- `git diff --check`: موفق، بدون whitespace error.
- build output در `frontend/dist` تولید شد (مسیر نادیده‌گرفته‌شده؛ فایل tracked/نامرتبط تغییر نکرد).

**نتیجهٔ Gate:** خط مبنای Frontend ثبت شد؛ خط مبنای Backend ناقص است تا PHP و وابستگی‌های Composer در محیط فراهم شود و تست‌ها با همان پیکربندی ایزوله اجرا شوند. مرحلهٔ صفر از نظر بررسی ایزولاسیون، Git، Frontend و diff انجام شد؛ برای تکمیل Backend باید محیط runtime آماده شود. هیچ پیاده‌سازی یا Migration آغاز نشده است.
