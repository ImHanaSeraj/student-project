# فاز ۱۵ — ممیزی تعاملی بند ۹: فرم‌ها، Dialogها و تأیید عملیات

**نتیجهٔ کوتاه:** ممیزی منبعی (JSX/JavaScript و CSS مرتبط) انجام شد؛ آزمایش واقعی مرورگر، صفحه‌کلید، Screen Reader یا رفتار فوکوس اجرا نشد. هیچ کد، CSS، Backend یا تستی تغییر نکرده است. فقط همین گزارش ایجاد شده است.

## روش و محدودیت اعتبارسنجی

- استفاده‌های `window.confirm` و ساختارهای `role="dialog"` در `frontend/src` جست‌وجو و مسیر handlerها، عناصر بازکننده/بستن، stateهای submit و validationهای فرم‌های نقش‌محور و مودال‌های مشترک بررسی شد.
- در محیط این ممیزی مرورگر اجرایی یا وابستگی browser automation مانند Playwright/Cypress در دسترس/شناسایی نشد. بنابراین هیچ‌یک از موارد «فوکوس واقعاً منتقل می‌شود»، «Tab واقعاً محصور/قابل‌استفاده است»، «Escape واقعاً می‌بندد» یا «فوکوس پس از بسته‌شدن برمی‌گردد» به‌عنوان تست موفق گزارش نمی‌شود.
- مواردی که در کد handler/ref مربوط ندارند، به‌عنوان **نبود پیاده‌سازی آشکار در منبع** ثبت شده‌اند؛ رفتار نهایی و اثر CSS همچنان نیازمند تست مرورگر است.
- هیچ تستی اجرا نشد؛ درخواست این مرحله ممیزی صرفاً خواندنی بود و تست‌های موجود نیز دست‌نخورده ماندند.

## جمع‌بندی یافته‌ها

1. Dialogهای بررسی مدیر گروه و استاد راهنما، مودال‌های مدیر سامانه، جزئیات دانشجو و Dialog مشترک، `role="dialog"` و `aria-modal="true"` دارند و عنوان به‌طور کلی متصل/نام‌گذاری شده است. این attributes به‌تنهایی focus trap، Escape یا بازگرداندن فوکوس را ایجاد نمی‌کنند.
2. در مودال‌های نقش‌محور، منبع کد انتقال اولیهٔ فوکوس، محدودسازی Tab/Shift+Tab، handler بستن با Escape یا ذخیره و بازگرداندن فوکوس کنترل بازکننده را نشان نمی‌دهد. این یک شکاف پیاده‌سازی قابل مشاهده است؛ تأیید رفتار نهایی با مرورگر انجام نشده است.
3. Dialog مشترک `Modal.jsx` هنگام بازشدن تلاش می‌کند اولین `input` یا `button.btn` را focus کند و Escape را می‌پذیرد، اما focus trap و بازگرداندن فوکوس ندارد. نام دسترس‌پذیر آن با `aria-label={title}` تأمین می‌شود.
4. تقویم شمسی یک popup غیر modal است: trigger رابطهٔ `aria-haspopup/expanded/controls` دارد، Escape آن را می‌بندد و فوکوس را به trigger برمی‌گرداند؛ نداشتن `aria-modal` برای این popup مناسب است. انتقال فوکوس هنگام بازشدن در منبع دیده نمی‌شود؛ Tab trap نیز برای popup غیر modal لازم فرض نشده است، اما رفتار واقعی آزمایش نشده.
5. پنج فراخوانی `window.confirm` در سه فایل شناسایی شد. مسیر لغو در همه با `if (!confirmed) return` متوقف می‌شود. از شواهد موجود الزام فنی برای جایگزینی آن‌ها با Dialog درون‌برنامه‌ای ثابت نمی‌شود؛ جایگزینی صرفاً برای یکسان‌سازی ظاهر توصیه نمی‌شود.
6. اشکال‌های منبعیِ نیازمند توجه: پیام خطای فرم‌های تصمیم DH/Supervisor و فرم پروپوزال نقش اعلان/ارتباط با فیلد ندارد؛ خطای ذخیره User/Group در Admin در state عمومی صفحه قرار می‌گیرد، نه داخل Dialog؛ دکمهٔ فعال/غیرفعال‌سازی liaison پس از تأیید state busy/disabled ندارد؛ overlayهای loading/error جزئیات دانشجو نقش Dialog ندارند.

---

## ۱. فهرست Dialogها و یافتهٔ هرکدام

### ۱.۱ پنل مدیر گروه — Dialog بررسی پروپوزال

- **فایل/محل:** `frontend/src/components/DepartmentHeadDashboard.jsx:150–155` بازکردن با `startReview`; `:403–440` markup و بستن؛ `:157–183` ثبت تصمیم.
- **نتیجهٔ کد:** `role="dialog"`, `aria-modal="true"` و `aria-labelledby="dh-review-title"` وجود دارند؛ `h2#dh-review-title` در همان Dialog است. دکمهٔ بستن نام دسترس‌پذیر «بستن» دارد.
- **فوکوس هنگام بازشدن:** در markup/handler/ref بررسی‌شده انتقال فوکوس صریح وجود ندارد. **تست واقعی: اجرا نشد.**
- **Tab/Shift+Tab و محصورماندن فوکوس:** handler یا focus trap صریح در این Dialog دیده نمی‌شود. عناصر فرم بومی (`select`, `textarea`, `button`) به‌ترتیب DOM قابل tab هستند، اما دسترسی واقعی و خروج‌نکردن فوکوس از Dialog **آزمایش نشد**.
- **Escape:** در این کامپوننت handler صفحه‌کلید Escape دیده نشد. بستن با دکمه و کلیک روی backdrop پیاده شده است؛ backdrop هنگام `submitting` بسته نمی‌شود.
- **بازگشت فوکوس:** مرجع opener ذخیره یا `.focus()` پس از بستن دیده نشد. **تست واقعی: اجرا نشد.**
- **فرم/خطا:** تصمیم و توضیحات labelهای متصل دارند؛ توضیحات در تصمیم غیرتأیید `required` است و handler نیز `trim()` را کنترل می‌کند (`:157–163`, `:427–436`). submit و فیلدها هنگام ارسال غیرفعال می‌شوند. خطای validation/API در `.dh-alert.dh-alert-error` داخل Dialog رندر می‌شود، اما markup آن `role="alert"`/`aria-live` ندارد و به فیلد مرتبط نشده است.
- **حفظ ورودی در خطا:** در catch، Dialog و `comments` باقی می‌مانند؛ پاک‌سازی فقط پس از موفقیت انجام می‌شود (`:172–182`). این نتیجه از منبع است، نه آزمون runtime.
- **پیشنهاد محدود:** در صورت تأیید رفتاری، focus entry/trap/restore و Escape را برای همین Dialog اضافه کنید؛ پیام خطای فرم را با semantics اعلان مناسب اعلام کنید. ساختار/ظاهر Dialog یا سیاست بستن فعلی در حین ثبت را بدون نیاز اثبات‌شده تغییر ندهید.

### ۱.۲ پنل استاد راهنما — Dialog بررسی پروپوزال

- **فایل/محل:** `frontend/src/components/SupervisorDashboard.jsx:308–320` باز/بستن; `:265–290` handler ثبت; `:585–619` markup.
- **نتیجهٔ کد:** `role="dialog"`, `aria-modal="true"`, `aria-labelledby="supx-review-title"` وجود دارند؛ عنوان `h2#supx-review-title` متصل است. بستن صریح با نام دسترس‌پذیر دارد.
- **فوکوس اولیه/Trap/Restore:** انتقال اولیه، focus trap و ذخیره/بازگرداندن فوکوس opener در منبع دیده نمی‌شود. **تست واقعی: اجرا نشد.**
- **Escape:** handler Escape در این کامپوننت دیده نشد. بستن با دکمه و backdrop ممکن است؛ `closeProposal` در زمان `submitting` بازگشت می‌کند.
- **Tab/Shift+Tab:** controls بومی و دارای label/id هستند؛ ترتیب/رفتار واقعی با صفحه‌کلید **آزمایش نشد** و محدودسازی فوکوس در کد دیده نمی‌شود.
- **فرم/خطا:** `textarea` وقتی تصمیم تأیید نیست `required` است؛ handler نیز متن خالی پس از trim را رد می‌کند (`:268–271`, `:608–614`). دکمه و کنترل‌ها هنگام submit غیرفعال می‌شوند. پیام `message` در `.supx-modal-message` رندر می‌شود، اما role اعلان/ارتباط با control در JSX ندارد.
- **حفظ داده:** در API failure مقدار `selectedProposal`, `decision` و `comments` پاک نمی‌شود؛ پاک‌سازی پس از موفقیت است (`:276–288`).
- **پیشنهاد محدود:** مشابه DH؛ فقط شکاف focus/Escape و semantics پیام فرم را هدف بگیرید، بدون تعویض Dialog.

### ۱.۳ پنل مدیر سامانه — مودال کاربر و گروه

- **فایل/محل:** `frontend/src/components/AdminDashboard.jsx:240–241` openerها؛ `:257–274` ذخیره کاربر؛ `:303–318` ذخیره گروه؛ `:798–815` `UserModal` و `GroupModal`; `:719–720` اتصال modalها به صفحه.
- **نتیجهٔ کد:** هر دو modal دارای `role="dialog"`, `aria-modal="true"` و `aria-labelledby` با عنوان موجود هستند؛ دکمهٔ بستن aria-label دارد. بستن backdrop با `onMouseDown` انجام می‌شود و هنگام `saving` مسدود است.
- **فوکوس اولیه/Trap/Escape/Restore:** در کامپوننت‌ها ref، focus call، keydown Escape یا opener ref دیده نمی‌شود. **تست واقعی همهٔ موارد: اجرا نشد.**
- **Tab/Shift+Tab:** فرم شامل ورودی‌ها، select، checkbox و دکمه‌های بومی است. ترتیب DOM قابل بررسی است، اما گردش Tab/Shift+Tab در مرورگر و محصوربودن داخل modal آزمایش نشده؛ focus trap در کد مشخص نیست.
- **Validation:** مودال کاربر HTML required/email/minLength و گروه/نقش‌های شرطی دارد (`:803–809`)، گروه required/minLength/maxLength دارد (`:814`). کنترل‌های role و managed-group در fieldset/legend نام‌گذاری شده‌اند. گروه انتخابی مسئول ارتباط با صنعت و ناسازگاری برخی نقش‌ها دکمهٔ submit را محدود می‌کنند.
- **ارسال چندباره/حفظ فرم:** submit buttons هنگام `saving` غیرفعال‌اند. در catch مودال بسته یا فرم پاک نمی‌شود، پس state کنترل‌شده باقی می‌ماند (`:257–274`, `:303–318`). قفل handler مستقل از state دیده نشد؛ رفتار double-click واقعی آزمایش نشده.
- **نقص قابل اثبات در نمایش خطا:** catchهای `submitUser`/`submitGroup`، `setError` عمومی را صدا می‌زنند؛ error banner در صفحه در `:713` رندر می‌شود، درحالی‌که modal بعدتر در `:719–720` رندر شده است. CSS `admin-dashboard.css:141` برای backdrop، `z-index:70` دارد. بنابراین خطای submit به‌صورت داخل-Dialog ارائه نشده و banner صفحه زیر لایهٔ مودال قرار می‌گیرد/در خطر پوشیده‌شدن است. لایه‌بندی بصری در مرورگر **تست نشد**، اما محل DOM و z-index در CSS قابل مشاهده است.
- **پیشنهاد محدود:** خطای submit User/Group را در دسترس و قابل‌مشاهده در context همان modal قرار دهید یا در آزمایش ثابت کنید banner همچنان قابل استفاده است؛ برای accessibility focus را به خطا/فیلد نامعتبر منتقل کنید. رفتار و ظاهر موجود حفظ شود.

### ۱.۴ پنل مدیر سامانه — جزئیات پروپوزال (read-only)

- **فایل/محل:** `frontend/src/components/AdminProposalWorkspace.jsx:62–68` opener; `:88–96` Dialog و بستن.
- **نتیجهٔ کد:** `role="dialog"`, `aria-modal="true"`, `aria-labelledby="admin-proposal-detail-title"`; دکمهٔ بستن نام‌گذاری شده و backdrop با `onMouseDown` بسته می‌شود.
- **فوکوس/صفحه‌کلید:** focus initial/trap/restore/Escape handler در component دیده نشد. **هیچ تست مرورگری اجرا نشد.** دکمه‌های فایل و بستن native هستند.
- **عنوان:** heading متصل است؛ متن heading از `proposal?.title || selected.title` می‌آید. اگر هر دو مقدار خالی باشند، محتوای عنوان خالی می‌شود؛ وقوع این داده در runtime بررسی نشده است.
- **پیشنهاد محدود:** تنها پس از تست، focus/Escape/restore را اضافه کنید؛ fallback عنوان را در صورت واقعی‌بودن دادهٔ خالی بررسی کنید. Dialog فقط نمایشی است و هیچ دلیل ممیزی برای جایگزینی آن وجود ندارد.

### ۱.۵ پنل دانشجو — جزئیات پروپوزال و overlayهای بارگذاری/خطا

- **فایل/محل:** `frontend/src/components/MyProposals.jsx:595–604` opener; `:174–205` بارگیری و بستن; `:635–661` overlayهای loading/error; `:663–694` Dialog جزئیات.
- **نتیجهٔ کد Dialog جزئیات:** `role="dialog"`, `aria-modal="true"`, `aria-labelledby="proposal-detail-title"`; عنوان و دکمهٔ بستن نام‌گذاری شده‌اند. کلیک backdrop، Dialog را می‌بندد.
- **فوکوس/صفحه‌کلید:** focus initial/trap/Escape/restore برای جزئیات در منبع دیده نمی‌شود. **تست واقعی اجرا نشد.** جزئیات پس از پایان درخواست async در state قرار می‌گیرد؛ تغییر focus بعد از پاسخ بررسی نشده است.
- **Overlayهای بارگیری/خطا:** backdropهای `:637–642` و `:647–660` محتوای loading و خطا را نشان می‌دهند، اما در JSX بررسی‌شده `role="dialog"`, `aria-modal`, accessible name یا `role="status/alert"` ندارند. خطای دریافت یک دکمهٔ بستن دارد؛ handler Escape/restore مشاهده نشد. آیا این overlayها واقعاً مانع تعامل با پس‌زمینه می‌شوند به CSS/browser وابسته است و **آزمایش نشد**.
- **پیشنهاد محدود:** ابتدا رفتار واقعی overlayها را مشخص کنید؛ اگر نقش modal دارند، semantics و چرخهٔ فوکوس لازم را تکمیل کنید؛ اگر صرفاً پیام هستند، semantics پیام مناسب بدهید و آن‌ها را Dialog معرفی نکنید.

### ۱.۶ Dialog مشترک برنامه — ورود، ثبت‌نام، تغییر رمز و پیگیری

- **فایل/محل:** `frontend/src/components/Modal.jsx:4–32`; نمونه‌های استفاده در `frontend/src/App.jsx:298–302` و `:350–388` (تغییر رمز، ورود، ثبت‌نام و پیگیری).
- **نتیجهٔ کد:** `role="dialog"` و `aria-modal="true"` وجود دارند. نام دسترس‌پذیر از `aria-label={title}` می‌آید؛ بنابراین Dialog نام دارد، هرچند `h3` به‌وسیلهٔ `aria-labelledby` متصل نشده است. backdrop با `onMouseDown` بسته می‌شود.
- **فوکوس اولیه:** effect تلاش می‌کند `input,button.btn` داخل modal را focus کند (`Modal.jsx:7–17`). نتیجه به وجود control در لحظهٔ effect وابسته است؛ محتوای App داخل `Suspense` است، پس اگر fallback زمان اجرای effect هنوز control متناظر نداشته باشد، focus call هدف ندارد. این سناریو در مرورگر آزمایش نشده است.
- **Escape:** listener صریح وجود دارد و `onClose()` را فراخوانی می‌کند.
- **Trap/Restore:** focus trap یا نگهداری opener/بازگرداندن فوکوس در cleanup دیده نمی‌شود. بدنهٔ صفحه فقط scroll-lock می‌گیرد؛ این به‌تنهایی keyboard focus containment نیست.
- **فرم‌های توکار:** `LoginForm`, `RegisterForm`, `PasswordChangeForm`, `TrackForm` در source دارای inputهای native، validationهای لازم، status/error role و دکمه‌های disabled در loading هستند؛ رفتار واقعی فرم/کلیدها تست نشده است. `LoginForm` recovery/login را در همان form تغییر می‌دهد.
- **پیشنهاد محدود:** حفظ wrapper فعلی؛ در صورت تأیید، focus restoration/trap را در همین abstraction مشترک اضافه کنید و اطمینان حاصل کنید focus اولیه پس از mount شدن lazy content نیز به‌درستی اعمال می‌شود.

### ۱.۷ تقویم فارسی — popup نقش Dialog، نه modal

- **فایل/محل:** `frontend/src/components/PersianDatePicker.jsx:80–97` listenerهای Escape/outside; `:123–184` trigger و calendar.
- **نتیجهٔ کد:** trigger دکمهٔ بومی با `aria-haspopup="dialog"`, `aria-expanded`, `aria-controls` است. Popup `role="dialog"` و `aria-label="انتخاب تاریخ فارسی"` دارد. `aria-modal` وجود ندارد؛ با توجه به popup غیر modal، این نبود به‌خودی‌خود نقص نیست.
- **Escape/بازگشت:** handler Escape، popup را می‌بندد و trigger را focus می‌کند (`:85–89`). کلیک بیرون آن را می‌بندد؛ focus صریح در این مسیر وجود ندارد.
- **فوکوس اولیه/Tab:** open با کلیک trigger انجام می‌شود، ولی هنگام بازشدن focus به calendar منتقل نمی‌شود. روزها و کنترل‌های ماه دکمه‌های native هستند؛ Tab sequence، انتخاب با کلیدها و screen reader **تست نشد**. این popup non-modal است، بنابراین trap کردن فوکوس به‌طور پیش‌فرض توصیه نمی‌شود.
- **پیشنهاد محدود:** رفتار فعلی Escape را حفظ کنید؛ با keyboard test تعیین کنید آیا focus به روز منتخب/امروز انتقال یابد و کنترل‌های تقویم با صفحه‌کلید به‌اندازهٔ کافی قابل‌استفاده‌اند.

---

## ۲. همهٔ `window.confirm`ها

جست‌وجوی همهٔ `frontend/src` پنج فراخوانی پیدا کرد؛ مورد دیگری در مسیرهای جست‌وجوشده پیدا نشد.

| فایل/خط | عملیات | کنترل لغو/تأیید در کد | ارزیابی و نیاز به جایگزینی |
|---|---|---|---|
| `frontend/src/components/AdminDashboard.jsx:276–300` (confirm `:278–280`) | حذف/غیرفعال‌سازی امن حساب کاربر؛ حساب محافظت‌شده یا خود مدیر قبل از confirm رد می‌شود. | لغو با `if (!confirmed) return`; تأیید وارد API و state busy می‌شود. | جریان کدی تأیید/لغو روشن است. رفتار native مرورگر **تست نشد**. Dialog جدید صرفاً برای یکسانی ظاهر لازم نیست. |
| `AdminDashboard.jsx:334–350` (confirm `:335–337`) | حذف گروه آموزشی، فقط پس از پیام محدودیت وابستگی‌ها. | لغو return؛ تأیید API و `busyGroupId`. | از کد guard روشن است؛ موفقیت/لغو واقعی اجرا نشد. جایگزینی ضروری اثبات نشد. |
| `AdminDashboard.jsx:359–386` (confirm `:363–365`) | reset پروپوزال‌های غیرردنهایی؛ علاوه بر این confirm، عبارت دقیق `RESET NON-REJECTED PROPOSALS` لازم است (`:405–420`). | submit تا عبارت دقیق نرسد return/disabled؛ لغو confirm return؛ تأیید وارد عملیات reset می‌شود. | destructive و دو مرحلهٔ تأیید دارد. نگه‌داشتن safeguards مهم است؛ native confirm را فقط به‌دلیل ظاهر جایگزین نکنید. رفتار runtime اجرا نشد. |
| `frontend/src/components/MyProposals.jsx:107–134` (confirm `:116–119`) | حذف دائمی draft فقط وقتی status=`draft` و supervisor/submission ندارد. | خارج از شرط واجد شرایط return؛ لغو confirm return؛ تأیید busy id و API. | guard در source موجود؛ لغو/تأیید واقعی تست نشد. نیاز به Dialog سفارشی اثبات نشده است. |
| `frontend/src/components/IndustryLiaisonDashboard.jsx:658–680` (confirm `:661–665`) | فعال‌سازی/غیرفعال‌سازی عضو، متن نام و وضعیت مقصد را نشان می‌دهد. | لغو return؛ تأیید update API و سپس refresh. | flow تأیید/لغو کدی روشن دارد؛ اما بعد از تأیید state busy یا `disabled` روی همان دکمه دیده نمی‌شود (`:1157–1166`)، پس تکرار کلیک همزمان در انتظار پاسخ **ریسک منبعی** است؛ واقعاً بازتولید نشده. اصلاح محدود پیشنهادی: فقط در صورت تأیید، قفل busy همان عضو را اضافه کنید؛ نیازی به تعویض confirm ندارد. |

**حکم دربارهٔ جایگزینی:** هیچ شاهدی نشان نمی‌دهد native confirm از نظر کارکرد تأیید/لغو خراب است؛ API بومی مرورگر dialog مسدودکننده و کنترل تأیید/لغوی خودش را فراهم می‌کند. در این مرحله تعویض هیچ‌کدام لازم یا مجاز فرض نمی‌شود. اگر محصول بعداً قابلیت لغو عملیات، محتوای richer یا کنترل ظاهر بخواهد، آن نیاز جداگانه باید تعریف شود و حفاظ‌های فعلی حذف نشوند.

---

## ۳. ممیزی فرم‌ها: validation، خطا، ارسال تکراری، حفظ داده و صفحه‌کلید

> موارد زیر نتایج **بازرسی منبع** هستند. اجرای Tab، Shift+Tab، Enter، خطای شبکه، double-click سریع و حفظ state در UI واقعی انجام نشد.

### فرم‌های تصمیم در پنل‌های علمی

- **DH:** `DepartmentHeadDashboard.jsx:157–183, 427–437`. توضیح برای revision/reject هم با HTML `required` و هم `trim()` در handler کنترل می‌شود. هنگام submit دکمه و کنترل‌های تصمیم/comment غیرفعال هستند. API failure پیام را می‌گذارد و modal/valueها باقی می‌مانند. اشکال منبعی: پیام `.dh-alert.dh-alert-error` role/aria-live ندارد؛ focus به پیام/فیلد منتقل نمی‌شود.
- **Supervisor:** `SupervisorDashboard.jsx:265–290, 608–615`. شرط توضیح در handler و `required` روی textarea با تصمیم جاری؛ busy disable برای کنترل‌ها و submit. در خطا انتخاب و comment باقی می‌ماند. پیام `.supx-modal-message` role/aria-live ندارد؛ focus error management دیده نشد.
- **ورودی صفحه‌کلید:** select/textarea/button بومی و labelها با `htmlFor` متصل‌اند؛ این وجود native semantics را ثابت می‌کند، نه ترتیب یا کارکرد واقعی key-navigation. تست نشد.

### مدیر سامانه

- **کاربر و گروه:** `AdminDashboard.jsx:257–318, 798–815`. required/email/minLength/maxLength و قواعد مشروط role/group وجود دارند. `saving` دکمه‌ها را غیرفعال می‌کند؛ catch فرم را reset/close نمی‌کند. اشکال: error فرم در banner عمومی `:713` قرار می‌گیرد، نه در dialog؛ backdrop با `z-index:70` در `styles/admin-dashboard.css:141` است و ممکن است banner را بپوشاند. کد این پیام را به ورودی خطادار وصل نمی‌کند.
- **Reset پروپوزال:** `AdminDashboard.jsx:359–386, 394–425`. عبارت دقیق، disabled gate، confirm دوم و state `resettingProposals` وجود دارند. state عبارت تنها پس از موفقیت پاک می‌شود (`:374`)؛ این حفظ مقدار در خطای API از کد قابل مشاهده است.
- **تنظیمات عمومی:** `AdminSettingsPanel.jsx:26–49`. نام required/minLength، ایمیل type=email؛ submit غیرفعال هنگام saving؛ error با `role="alert"`; inputهای controlled و failure catch مقدارها را پاک نمی‌کند.

### مسئول ارتباط با صنعت

- **افزودن گروه:** `IndustryLiaisonDashboard.jsx:441–503, 834–859`. trim validation و required/maxLength؛ busy disable؛ خطای API مقدار را حفظ می‌کند، موفقیت نام را پاک می‌کند. خطا در state مشترک اعلان صفحه است.
- **ساخت حساب staff:** `:592–650, 978–1093`. required، email، رمز حداقل ۸ حرف، group و roleهای لازم؛ submit disabled بر اساس `saving` و نقش. failure state را نگه می‌دارد؛ success فرم را پاک و پنهان می‌کند. هیچ‌یک از Tab/keyboard paths اجرا نشد.
- **ثبت رویداد پیگیری:** `:387–435, 1502–1546`. تاریخ/زمان و فیلدهای وابسته به نوع رویداد بررسی می‌شوند؛ required/maxlength در markup، تبدیل تاریخ و validation سفارشی وجود دارد؛ `saving` submit را غیرفعال می‌کند؛ failure مقدارها را پاک نمی‌کند و پاک‌سازی بعضی فیلدها پس از موفقیت است (`:420–428`). خطای تاریخ نامعتبر از `setError` عمومی می‌آید.
- **تغییر وضعیت عضو:** `:658–680, 1157–1166`; پس از confirm busy/disabled state برای همان button وجود ندارد؛ ریسک duplicate request در زمان انتظار ثبت شد.
- **پیام خطا/موفقیت عمومی پنل:** همان `IndustryLiaisonDashboard.jsx:1677–1696` اکنون دارای `role="alert"` برای error و `role="status"` برای success است. این بخش در commit قبلی اصلاح شده؛ در این ممیزی تغییری داده نشد.

### دانشجو

- **پروفایل:** `StudentProfile.jsx:77–118, 141–240`. گروه required، ورودی‌های عددی حد/تلفن maxLength دارند؛ همهٔ controlها label wrapping دارند. `saving` submit را disable می‌کند؛ API error فرم را reset نمی‌کند؛ error/status roles موجودند. هیچ keyboard/runtime validation انجام نشد.
- **پروپوزال/ویرایش:** `ProposalForm.jsx:357–500, 625–680, 1222–1272`. validation سفارشی برای فیلدهای لازم، متن توضیح، تاریخ، keywords تکراری، انتخاب استاد و تطبیق بازه‌ها وجود دارد؛ requiredهای بومی نیز در markup هستند. error و success در `:1222–1236` role اعلان ندارند و به فیلد مشخص متصل نشده‌اند. دکمه هنگام `loading` غیرفعال است، اما `loading` state هم برای بارگذاری و هم submit به‌کار می‌رود؛ guard صریحِ دوباره‌واردنشدن ابتدای `handleSubmit` دیده نشد. catch خطا را می‌گذارد و state فرم را حفظ می‌کند؛ پاک‌سازی فقط در موفقیت (`:472–482`). double-submit واقعی آزمایش نشد.
- **جزئیات/پیوست‌ها:** `MyProposals.jsx:207–222, 801–827`. input فایل هنگام شروع upload مقدار DOM خود را خالی می‌کند تا انتخاب همان فایل دوباره change ایجاد کند؛ خطا جدا نگه داشته می‌شود و پس از failure انتخاب مجدد لازم است. این فرم submit کلاسیک نیست؛ کنترل file native/labelدار است. keyboard/file-picker runtime تست نشد.

### فرم‌های داخل Dialog مشترک

- **فایل‌ها:** `LoginForm.jsx`, `RegisterForm.jsx`, `PasswordChangeForm.jsx`, `PasswordResetForm.jsx`, `TrackForm.jsx`; بارگذاری/قرارگیری داخل مودال در `App.jsx:298–302, 350–388`.
- **شواهد کد:** required، type=email، minLength رمزها، خطاهای role=alert و وضعیت‌های مناسب در بخشی از فرم‌ها؛ دکمه‌های submit هنگام loading disabled هستند. محتوای lazy فرم و زمان اجرای focus اولیهٔ Modal با هم تعامل دارند.
- **نتیجه:** validation در source موجود است، اما keyboard submit، focus پس از خطا، حفظ مقدارها در شکست API و double-click در browser آزمایش نشده است. این گزارش اثبات نمی‌کند که هر فرم در runtime موفق یا ناموفق است.

---

## ۴. فهرست نقص‌ها و پیشنهادهای محدود

### نقص‌های پیاده‌سازی قابل مشاهده در منبع

1. **Focus management ناکامل در modalهای سفارشی نقش‌محور:** Department Head، Supervisor، User/Group Admin، Admin Proposal detail و MyProposals detail فاقد focus initial/trap/Escape/restore صریح‌اند. `aria-modal="true"` به‌تنهایی فوکوس را محدود نمی‌کند.
   - **اصلاح محدود پیشنهادی:** هر modal را مستقل یا از abstraction مناسب، با انتقال فوکوس اولیهٔ قابل‌پیش‌بینی، trap درست Tab/Shift+Tab، Escape سازگار با عملیات درحال‌اجرا، و بازگرداندن فوکوس به opener پیاده کنید؛ پس از تعیین رفتار فعلی با تست مرورگر. هیچ modalی صرفاً برای هماهنگی ظاهری جایگزین نشود.
2. **خطای User/Group در Admin خارج از context modal:** catchها error عمومی می‌سازند و صفحهٔ مدیر قبل از modal رندر می‌شود؛ backdrop z70 دارد. خطا را در context Dialog قابل‌دیدن/قابل‌شنیدن کنید یا لایه‌بندی را در browser اثبات کنید.
3. **پیام‌های خطای فرم DH/Supervisor و ProposalForm بدون live semantics/ارتباط واضح:** role/aria-live و focus error در markup مربوط دیده نمی‌شود؛ کاربر screen reader ممکن است متوجه خطا نشود. پیشنهاد محدود: semantics مناسب پیام و در صورت نیاز اتصال به ورودی/انتقال focus، بدون تغییر متن/ظاهر.
4. **Status-change مسئول ارتباط با صنعت فاقد busy guard:** دکمهٔ اقدام در حین درخواست غیرفعال نمی‌شود. پس از تأیید، double activation ممکن است چند درخواست بفرستد. پیشنهاد: busy state فقط برای همان عضو و disable در حین درخواست؛ confirm فعلی بماند.
5. **Overlayهای loading/error دانشجو بی‌نقش:** در JSX شبیه backdrop/modal ساخته شده‌اند اما dialog semantics ندارند. ابتدا با browser بررسی شود آیا واقعاً تعامل پس‌زمینه را می‌بندند؛ سپس مطابق نقش واقعی semantics بگیرند.

### مواردی که فقط با مرورگر قابل تعیین‌اند و فعلاً بررسی‌نشده‌اند

- جابه‌جایی فوکوس در لحظهٔ بازشدن/بعد از lazy loading؛
- خروج یا محصورماندن Tab و Shift+Tab؛
- تأثیر backdrop/CSS و z-index واقعی بر دیدن خطاها؛
- بستن یا عدم بستن هنگام Escape، انصراف، backdrop و submit در حال اجرا؛
- بازگشت focus پس از بسته‌شدن یا success path؛
- اعتبارسنجی native در مرورگر، مسیر keyboard-only همهٔ کنترل‌ها، حفظ دقیق مقادیر پس از API failure و پاسخ به double-click سریع؛
- رفتار واقعی native `window.confirm` در مرورگر/سیستم مقصد و فهم متن فارسی آن توسط screen reader.

## ۵. پیشنهاد ترتیب تست دستی بعدی

1. برای هر Modal/Dialog بالا با mouse و keyboard-only باز کنید؛ `document.activeElement` قبل/بعد را ثبت کنید.
2. Tab و Shift+Tab را از اولین تا آخرین کنترل و از مرزها ادامه دهید؛ بررسی کنید focus به پشت modal نرود و بعد از close به trigger برگردد.
3. Escape را جداگانه در حالت عادی، هنگام submit و برای calendar popup آزمایش کنید؛ انتظار فعلی هر مورد را ثبت کنید.
4. برای DH/Supervisor و admin forms، validation خالی/نامعتبر، خطای API، دوبار کلیک، حفظ داده و بستن پس از خطا را با mock یا محیط تست انجام دهید.
5. برای هر `window.confirm`، حالت Cancel را با اطمینان از عدم ارسال درخواست و حالت OK را در دادهٔ آزمایشی بررسی کنید؛ reset فقط در محیط دادهٔ مجاز و کنترل‌شده انجام شود.
6. screen reader را برای عنوان Dialog، پیام خطا، پیام موفقیت، focus restore و overlayهای loading/error استفاده کنید.

**محدودهٔ تغییرات:** هیچ فایل کد، CSS، تست یا Backend تغییر نکرده است. هیچ Dialog یا `window.confirm` جایگزین نشده، تست اجرا/تغییر نشده و هیچ Commit یا Push انجام نشده است.
