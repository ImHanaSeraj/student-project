# فاز ۱۷ — برنامهٔ اجرایی فنی پیام‌رسان داخلی

- **وضعیت:** برنامهٔ فنی پیشنهادی برای پیاده‌سازی؛ هنوز اجرا نشده است
- **سند مبنا:** [`phase-17-internal-messaging-design.md`](phase-17-internal-messaging-design.md)
- **دامنه:** پیام‌رسان خصوصی دونفره برای `student`، `supervisor`، `department_head`، `industry_liaison` و `admin`
- **محدودیت این مرحله:** فقط این برنامهٔ مستنداتی تهیه شده است؛ کد، Migration و دیتابیس تغییر نکرده‌اند.

## ۱. اصولی که همهٔ مراحل باید رعایت کنند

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
- `source/context key` رابطه را به شناسهٔ پرونده/گروه/ارجاع و نوع منبع مشخص متصل می‌کند.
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
| `industry_liaison_student`, `industry_liaison_supervisor`, `industry_liaison_department_head` | Proposal در وضعیت `approved` و دارای رویداد `referral` است؛ مسئول ارتباط با صنعت نقش لازم دارد و به گروه canonical/legacy همان پرونده تخصیص دارد؛ طرف دیگر یکی از دانشجو، استاد تخصیص‌یافته یا مدیر گروه همان پرونده است. منبع، Proposal و رویداد ارجاع است. | حذف/لغو اعتبار ارجاع، خروج Proposal از وضعیت approved، ازبین‌رفتن تخصیص مسئول به گروه، غیرفعال‌شدن گروه، تغییر طرف پرونده/گروه، یا ازبین‌رفتن نقش لازم. |

**انطباق با Backend فعلی:** Migration `2026_12_23_000000_create_proposal_industry_events_table.php` فیلدهای `event_type`، `administrative_status` و `result_status` را از نوع `string(40)` تعریف می‌کند، نه enum/constraint؛ مقادیر مجاز در `IndustryLiaisonWorkspaceController::recordEvent` اعتبارسنجی می‌شوند. Controller اجازهٔ `event_type`های `follow_up`، `status` و `final_result` را می‌دهد؛ `referral` فقط از گردش‌کار تأیید مدیر گروه ساخته می‌شود و در این endpoint قابل ارسال نیست. برای `status` مقادیر مجاز دقیقاً `referred`، `in_progress`، `awaiting_response`، `completed` و `closed` هستند. برای `final_result`، مقادیر `result_status` عبارت‌اند از `successful`، `partially_successful`، `unsuccessful` و `cancelled`. `follow_up`، `status` و `final_result` هر سه رویدادهای مستقل‌اند؛ فقط `status`، `administrative_status` و فقط `final_result`، `result_status` لازم دارد. Model `ProposalIndustryEvent`، به‌دلیل نداشتن `updated_at`، رویدادها را append-only می‌کند و update/delete را رد می‌کند.

Migration بالا برای Proposalهای قبلاً تأییدشده‌ای که referral نداشتند، رویداد `referral` را به‌صورت backfill اضافه می‌کند؛ `down()` آن عمداً غیرقابل‌بازگشت است. این Migration در ممیزی حاضر اجرا نشده است و در پیاده‌سازی پیام‌رسان نباید به‌عنوان مسیر ایجاد یا حذف episodeهای تاریخی استفاده شود.

**قاعدهٔ پیشنهادی lifecycle:** `referred`، `in_progress` و `awaiting_response` وضعیت‌های بازند؛ `completed`، `closed` و هر `final_result` دورهٔ جاری را می‌بندند. وضعیت مؤثر برای episode جدید باید از آخرین رویداد مرتبط برحسب ترتیب ثبت append-only (شناسهٔ رویداد) به‌دست آید، نه تاریخ `occurred_at` قابل‌ورود توسط کاربر. رویداد status باز که پس از یک وضعیت پایانی ثبت شود، episode تازه می‌سازد؛ رویدادهای قدیمی و episodeهای بسته دست‌نخورده می‌مانند.

**تفاوت مهم با منطق نمایش فعلی:** برای Proposalهای `approved`، `track` و `publicTrackingWorkflow` وجودِ هر رویداد `final_result` یا هر `administrative_status` از نوع `completed/closed` را کافی برای نهایی‌شدن پیگیری می‌دانند؛ نوع `result_status` نتیجه (موفق/ناموفق/لغوشده) این شرط را عوض نمی‌کند. `publicAdministrativeStatusLabel` از سوی دیگر رویدادهای `referral/status/final_result` را با `occurred_at` و سپس شناسه مرتب و آخرین را نمایش می‌دهد. بنابراین reopen lifecycle که بالا پیشنهاد شد هنوز با منطق نمایش فعلی سازگار نیست. هنگام پیاده‌سازی باید محاسبهٔ `administrativeComplete` و برچسب/گردش‌کار در `ProposalController` به قاعدهٔ episode و ترتیب append همسو شوند، درحالی‌که `proposal_industry_events` همچنان تغییرناپذیر بماند.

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
| `PUT /proposals/{id}` | `ProposalController::update` | ارسال مجدد و تغییر وضعیت پرونده؛ predicateهای مبتنی بر وضعیت، از جمله استاد–مدیر گروه و ارتباط صنعت، دوباره ارزیابی شوند. Assignmentهای موجود در این endpoint جاری از Client تغییر نمی‌کنند، ولی تغییرات آیندهٔ تخصیص هم باید lifecycle داشته باشند. |
| `DELETE /proposals/{id}` | `ProposalController::destroy` | فقط پیش‌نویس تخصیص‌نیافته و بدون تاریخچه حذف می‌شود؛ با FK/guard رابطه و گفتگوی تاریخی حذف Proposal ممنوع باشد. تست صریح لازم است. |
| `POST /proposals/{id}/supervisor-review` | `ProposalReviewController::reviewBySupervisor` | تغییر وضعیت به supervisor-approved، revision یا rejected؛ داخل همان تراکنش relationshipهای وضعیت‌محور reconcile شوند. تأیید استاد ممکن است رابطهٔ استاد–مدیر گروه را آغاز کند. |
| `POST /proposals/{id}/department-review` | `ProposalReviewController::reviewByDepartmentHead` | تأیید نهایی رویداد `referral` append-only می‌سازد؛ پس از ایجاد referral، episodeهای مسئول صنعت با طرف‌های مجاز آغاز شوند. اصلاح/رد predicateها را می‌بندد. |
| `POST /industry-liaison/proposals/{proposalId}/tracking-events` | `IndustryLiaisonWorkspaceController::recordEvent` | statusهای `referred/in_progress/awaiting_response/completed/closed` و رویداد `final_result` تغییر دوره را تعیین می‌کنند؛ transition به وضعیت terminal یا ثبت نتیجهٔ نهایی، episode صنعت را می‌بندد؛ رویداد وضعیتِ باز پس از آن episode تازه می‌سازد. |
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

**تطبیق routeها:** در routeهای نوشتنی فعلیِ `backend/routes/api.php` مسیر mutation دیگری برای نقش، گروه، تخصیص استاد، پرونده، referral یا وضعیت اداری پیدا نشد؛ `POST /academic-groups` و `POST /admin/groups` نیز در ردیف گروه‌سازی آمده‌اند. مسیرهای ورود/خروج، تغییر گذرواژه، نمایش فهرست‌ها و دانلود فایل‌های Proposal relation را تغییر نمی‌دهند. `GET /proposals/track/{trackingCode}` هم فقط خواندنی است و مسیر قطع رابطه محسوب نمی‌شود، اما چون منطق نمایش وضعیت نهایی را دارد باید هنگام اضافه‌شدن قاعدهٔ reopen با lifecycle همسو شود.

**سیاست کامل‌بودن فهرست:** پیش از merge، تمام writeهای مستقیم روی `users.roles/role/academic_group_id/is_active`، `student_profiles.academic_group_id`، `proposals.student_id/supervisor_id/academic_group_id/status`، pivot مسئول–گروه و رویدادهای referral/status با `rg`/بازبینی مجدد پوشش داده شوند. `User::assignRoles` و هر Job، Seeder یا import آینده نباید مسیر دورزدن lifecycle داشته باشند. Seeder برای تولید پیام یا بازنشانی دادهٔ واقعی استفاده نمی‌شود.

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
| `proposal_id` | nullable FK proposals, `RESTRICT`, index | پروندهٔ منبع، در روابط پرونده‌ای |
| `academic_group_id` | nullable FK academic_groups, `RESTRICT`, index | گروه canonical مربوط |
| `referral_event_id` | nullable FK proposal_industry_events, `RESTRICT` | ارجاع مبنای رابطهٔ صنعت |
| `source_key` | char(64), index | hash پایدار از نوع + pair + منبع canonical؛ نه دادهٔ ورودی Client |
| `episode_number` | unsigned integer | دورهٔ متوالی برای همان source key |
| `started_at`, `ended_at` | timestamps; `ended_at` nullable | بازهٔ اعتبار؛ بسته‌شده immutable |
| `end_reason` | nullable varchar(80) | مانند `assignment_changed`, `group_changed`, `referral_closed`, `status_changed` |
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

- **کارها:** تثبیت predicateها/terminal statusها، truth table رابطه‌ها، قرارداد endpoint و caps فایل؛ تهیهٔ baseline تست‌های موجود در DB تست مجزا؛ بازبینی تمام نوشتن‌های مستقیم مدل‌های منبع.
- **Backend tests:** تست‌های unit برای ماتریس رابطه بر اساس fixtureهای ساختگی؛ هیچ DB اصلی/دادهٔ واقعی.
- **Frontend tests:** تست helperهای مدل status/role و مرور مسیر پنل‌ها؛ هنوز UI پیام اضافه نمی‌شود.
- **ریسک:** legacy group values و رفتار status می‌تواند تعریف رابطه را مبهم کند؛ پیش از schema باید با منطق فعلی تطبیق داده شود.

### مرحلهٔ ۱ — ledger رابطه و lifecycle hooks

- **کارها:** مدل/جدول `relationship_instances` additive؛ Resolver و LifecycleService؛ قفل و idempotency episode؛ اتصال hook به مسیرهای §۳. آزمون مسیرهای POST/PUT/DELETE واقعی با before/after؛ اضافه‌کردن وابستگی چت به `deleteUser`, `deleteGroup`, Proposal destroy و admin reset.
- **Backend tests:** transition valid→invalid، invalid→valid با episode جدید، بدون تغییر، multi-role حفظ رابطه، group rename بدون قطع، group deactivation/assignment removal، referral active→terminal/final_result→active episode تازه، عدم حذف/بازنویسی eventها، reset/delete محافظت‌شده، retry/هم‌زمانی.
- **Frontend tests:** آزمون API/helper برای mapping وضعیت relationship-open/ended، هنوز بدون ارسال واقعی.
- **ریسک:** یک مسیر mutation جاافتاده یا bulk write بیرون سرویس می‌تواند episode را دیر ببندد؛ مسیرهای بالای جدول باید به‌عنوان release checklist پوشش داده شوند.

### مرحلهٔ ۲ — schema اصلی پیام و مدل‌ها

- **کارها:** Migrationهای additive برای `conversations`, `conversation_participants`, `messages`, `message_attachments`، FKهای restrict/indexها، invariant دو عضو و مدل‌های Eloquent. اجرای تست Migration فقط در پایگاه تست خالی و تست حفظ داده با fixture؛ هیچ `migrate:fresh` روی DB اصلی.
- **Backend tests:** up/down در DB موقت (down فقط برای پایگاه تست disposable)، FK/restrict، unique/idempotency، pagination index، عضویت دقیقاً دو نفر، حفظ همهٔ جداول notification/history موجود در fixture pre-migration.
- **Frontend tests:** تست قرارداد types/serialization یا API parsing با نمونه‌های fixture.
- **ریسک:** تفاوت MySQL/SQLite در check constraints، nullable unique و JSON؛ migration باید روی DBهای واقعاً پشتیبانی‌شده verify شود، بدون دست‌کاری دادهٔ production.

### مرحلهٔ ۳ — سرویس مجوز و متن/Inbox API

- **کارها:** Authorization/Conversation/Message services، APIهای فهرست، create-or-get، تاریخچه، ارسال متن، رسید خواندن؛ routeها فقط auth+active؛ rate limiting و responseهای بی‌نشت.
- **Backend tests:** ماتریس پنج نقش/زوج مجاز، role switching با یک Inbox، admin non-member forbidden، IDOR، participant سوم، inactive account، closed history read-only، relation reactivation creates new conversation، XSS as plain text، pagination، idempotent send، read receipt فقط گیرنده، race ارسال/قطع رابطه.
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
- `backend/app/Http/Controllers/Api/IndustryLiaisonWorkspaceController.php` — `recordEvent`.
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

هیچ مرحله‌ای نباید قبل از gate مرحلهٔ قبلی به production برسد. به‌خصوص: ابتدا روشن‌شدن statusهای terminal و پوشش تمام routeهای mutation؛ سپس FKهای restrict و test preservation؛ و پیش از upload، تأیید private disk/quarantine/backup.

ریسک‌های سراسری:

- فراموش‌شدن write pathهای User/Proposal/Group، race condition یا import مستقیم DB می‌تواند stale episode بسازد؛ از mutation registry و تست‌های endpoint-based استفاده شود.

- رابطهٔ چندپرونده‌ای ممکن است برای یک زوج چند thread بسازد؛ Inbox باید threadها را با context جدا نشان دهد، نه اینکه فقط زوج کاربران را unique کند.

- FK cascade، reset پروپوزال یا hard-delete کاربر می‌تواند تاریخچه را نابود کند؛ از `RESTRICT`، وابستگی‌های reset/delete و regression preservation استفاده شود.

- پرش نقش فعال نباید Inbox تازه بسازد؛ از account ID ثابت استفاده شود.

- فاش‌شدن body از notification/activity/admin یا فایل از URL عمومی نقض محرمانگی است؛ response/log tests release-blocking باشند.

- تفاوت legacy group name و canonical ID باید همان قاعدهٔ workflow را مصرف کند؛ دو پیاده‌سازی مستقل احتمال مجوز نادرست دارد.

- غیرفعال‌سازی حساب دسترسی آن را قطع می‌کند، اما نباید پیام/فایل را حذف کند؛ رفتار طرف فعال و اعلان گیرندهٔ غیرفعال باید با سیاست §۱ منطبق بماند.

## ۱۲. وضعیت اقدام

این فایل فقط برنامهٔ فنی مرحله‌بندی‌شده است. هیچ کد، Migration، تست تغییردهندهٔ DB یا دیتابیس اصلی در تهیهٔ آن تغییر نکرده است. آغاز مرحلهٔ اجرایی، ساخت migration یا تغییر هر فایل پیاده‌سازی به تأیید جداگانه نیاز دارد.
