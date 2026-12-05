# DB-FIX-01-CLOSURE — إصلاح Migration فهارس هاتف الحسابات

| البند | القيمة |
|---|---|
| Version | 1.0 |
| Task | `DB-FIX-01` — Account Phone Migration Repair |
| Status | **ACCEPTED & VERIFIED** |
| Closure date | 2026-12-05 |
| Local application database | **MIGRATED** (batch 27، نفّذه المالك) |
| Production deployment | **PENDING** |
| New regressions | NONE |
| Project | HIRFAH |
| Baseline | `54825d2` (`main`) |
| Migration | `database/migrations/2026_12_02_000000_drop_unique_indexes_from_account_phones.php` |
| Scope | الفهارس على عمود `phone` في جداول الحسابات الخمسة: `users` و`customers` و`admins` و`vendors` و`delivery_drivers` |
| References | [HIRFAH-REVIEW-FINDINGS.md](HIRFAH-REVIEW-FINDINGS.md) (DB-FIX-01) / [HIRFAH-CPANEL-HOSTING.md](../deployment/HIRFAH-CPANEL-HOSTING.md) / أدلة MariaDB: [evidence/DB-FIX-01/](evidence/DB-FIX-01/) |

> وثيقة إغلاق. التغيير محصور في الـ Migration المعلّقة واختباراتها؛ لم يتغير سلوك الدخول ولا سياسة تكرار الهاتف ولا الإشعارات ولا أي Migration أخرى. لم يُنفَّذ Commit أو Push أو نشر؛ يتولى المالك الـ Commit والـ Push يدويًا.
>
> الإغلاق **لا يعني** تنفيذ الـ Migration في الإنتاج. متطلبات النشر في القسم 11.

---

## 1. القرار

| # | القرار | الأثر |
|---|---|---|
| 1 | قبول DB-FIX-01 بالحالة **ACCEPTED & VERIFIED** بتاريخ 2026-12-05 | هذه الوثيقة |
| 2 | تصحيح الـ Migration المعلّقة نفسها بدل إضافة Migration ثانية لا يمكن أن تعمل قبل نجاح الأولى | القسم 3 |
| 3 | فهرس عادي (غير فريد) على `phone` في الجداول الخمسة ضمن الـ Migration نفسها | القسم 4 |
| 4 | التحقق على SQLite وMySQL 8.4.3 وMariaDB 11.4.14 (إصدار الإنتاج) | القسمان 6 و7 |
| 5 | الإخفاقات السبعة السابقة والملاحظات خارج النطاق تُسجَّل بنودًا مستقلة غير محلولة، ولا تُصلَح ضمن DB-FIX-01 | القسمان 9 و10 |
| 6 | النشر الإنتاجي **معلّق**، ويُنفَّذ يدويًا بيد المالك وفق القسم 11 | القسم 11 |

---

## 2. المشكلة والسبب الجذري

**العَرَض.** تشغيل `php artisan migrate` محليًا على `multi_vendor_commerce` فشل بالخطأ:

```text
SQLSTATE[42000]: 1091 Can't DROP 'customers_phone_unique'; check that column/key exists
```

بقيت الـ Migration بحالة Pending، لكن أول عملية DDL فيها (حذف `users_phone_unique`) كانت قد طُبِّقت.

**السبب.**

- الـ Migration الأصلية استخدمت `$table->dropUnique(['phone'])`، وهي **تشتق** اسم الفهرس بالصيغة `{table}_phone_unique` ولا تقرأ الاسم الفعلي.
- جدول `customers` أُنشئ أصلًا باسم `owners` (Migration `2026_07_07_100000_create_owners_table` كما في `cbfc1ad`)، ثم أُعيدت تسميته بـ `2026_09_22_000000_rename_owners_table_to_customers`. إعادة التسمية لا تغيّر أسماء الفهارس، فبقي الفهرس باسم `owners_phone_unique`.
- MySQL وMariaDB يثبّتان كل `ALTER TABLE` فورًا (Implicit commit)، فبقي حذف فهرس `users` مطبَّقًا بعد فشل `customers`.

---

## 3. أسماء الفهارس التاريخية والقياسية

| الجدول | قاعدة بُنيت بالسلسلة التاريخية (مثل القاعدة المحلية) | قاعدة جديدة (Fresh) | الإنتاج (أكّده المالك) |
|---|---|---|---|
| `users` | `users_phone_unique` | `users_phone_unique` | `users_phone_unique` |
| `customers` | **`owners_phone_unique`** و`owners_email_unique` | `customers_phone_unique` و`customers_email_unique` | **`customers_phone_unique`** |
| `admins` | `admins_phone_unique` | `admins_phone_unique` | `admins_phone_unique` |
| `vendors` | `vendors_phone_unique` | `vendors_phone_unique` | `vendors_phone_unique` |
| `delivery_drivers` | `delivery_drivers_phone_unique` | `delivery_drivers_phone_unique` | `delivery_drivers_phone_unique` |

- ملف `create_owners_table` عُدِّل لاحقًا لينشئ `customers` مباشرة، فالقاعدة الجديدة تحمل الأسماء القياسية، أما القواعد التي مرّت بالسلسلة القديمة فتحمل أسماء `owners_*`.
- حالة القاعدة المحلية قبل الإصلاح (قراءة فقط): `users` بلا فهرس فريد للهاتف (طُبِّق جزئيًا)، و`customers` بـ `owners_phone_unique`، والجداول الثلاثة الأخرى بأسمائها القياسية.

---

## 4. التنفيذ

الملف الوحيد المعدَّل في التطبيق: `database/migrations/2026_12_02_000000_drop_unique_indexes_from_account_phones.php`.

### 4.1 UP

- **اكتشاف الأسماء لا اشتقاقها:** `Schema::getIndexes()` لكل جدول، ثم تصنيف الفهارس غير الأساسية (non-primary) المكوّنة من عمود `phone` وحده إلى فريدة وعادية.
- لكل جدول، بحسب حالته الحالية:

| حالة الجدول | ما يفعله UP |
|---|---|
| فهرس فريد للهاتف، ولا فهرس عادي | يحذف الفريد (باسمه الفعلي، `owners_*` أو `customers_*` أو غيره) ويضيف `{table}_phone_lookup_index` |
| لا فريد ولا عادي (حالة `users` المحلية) | يضيف فهرس البحث فقط |
| يوجد فهرس عادي أحادي العمود على `phone` بأي اسم | يُعاد استخدامه ولا يُضاف فهرس ثانٍ |
| مطبَّق بالكامل | لا DDL إطلاقًا |

- **MySQL/MariaDB:** عبارة `ALTER TABLE` واحدة لكل جدول، مثل `ALTER TABLE customers DROP INDEX owners_phone_unique, ADD INDEX customers_phone_lookup_index (phone)`. العبارة ذرّية على مستوى الجدول، فلا يمر وقت يبقى فيه `phone` دون فهرس.
- **SQLite:** عبر الـ Schema Builder، والـ Migration كلها داخل معاملة واحدة.
- يتحقق أولًا من وجود الجداول الخمسة وعمود `phone` في كل منها، وإلا يتوقف برسالة «Nothing was changed». أخطاء قاعدة البيانات غير المتوقعة لا تُكتم.
- لا تُمَس المفاتيح الأساسية ولا فهارس البريد الفريدة ولا الفهارس المركّبة ولا المفاتيح الأجنبية.

### 4.2 فهارس البحث العادية على الهاتف

- **السبب:** الدخول (`GuardLoginService::resolveUser`) يبحث بـ `email = ? OR phone = ?`. دون فهرس على `phone` يُقرأ الجدول كاملًا عند كل دخول. مع الفهرس، `EXPLAIN` على MySQL 8.4.3 وMariaDB 11.4.14 يُظهر `index_merge` (`Using union(customers_email_unique, customers_phone_lookup_index)`).
- **الاسم والملكية:** `{table}_phone_lookup_index` اسم لا تستخدمه أي Migration أخرى، فهو دليل الملكية. اختير بدل الاسم الافتراضي في Laravel (`{table}_phone_index`) لأن الاسم الافتراضي لا يثبت من أنشأه.
- **المعادل:** يُعتبر معادلًا الفهرس العادي **أحادي العمود** على `phone` فقط. الفهرس المركّب الذي يبدأ بـ `phone` لا يُحتسب (اختيار متحفظ؛ أسوأ احتمال فهرس إضافي واحد).
- بحث الإدارة بـ `LIKE '%…%'` لا يستفيد من أي فهرس، ولم يتغير.

### 4.3 الاسترداد من الحالة الجزئية الحالية

- الـ Migration لا تفترض وجود أي فهرس؛ كل خطوة تُقرَّر من المخطط الحالي جدولًا جدولًا.
- على القاعدة المحلية: `users` يأخذ فهرس البحث فقط، و`customers` يُحذف منه `owners_phone_unique` ويُضاف له `customers_phone_lookup_index`، والجداول الثلاثة الباقية تُعالَج عاديًا، ثم يسجّل Laravel الـ Migration.
- إعادة التشغيل بعد أي توقف جزئي تُكمل الباقي، وإعادة التشغيل بعد الاكتمال لا تُصدر أي DDL.

---

## 5. التراجع (DOWN): الضمانات والقيود

### 5.1 الضمانات

1. **فحص مسبق لكل الجداول قبل أي تعديل:** عدّ قيم الهاتف المكررة في الجداول الخمسة. إن وُجد تكرار يُرفض التراجع برسالة تحدد الجداول والأعداد فقط، مثل `customers (1 phone values shared by 3 accounts)`، وتنتهي بـ «Nothing was changed». **لا تظهر أرقام الهواتف** في الرسالة، ولا يُحذف أو يُدمج أو يُعدَّل أي حساب.
2. فشل الفحص المسبق يترك الجداول الخمسة دون أي تغيير، ويبقى سجل الـ Migration بدفعته (مُتحقَّق: لا DDL صادر).
3. لكل جدول `ALTER` واحد على MySQL/MariaDB: يحذف فهرس البحث **المملوك فقط** ويعيد الفهرس الفريد بالاسم التاريخي: `owners_phone_unique` على `customers` إذا كان لا يزال يحمل `owners_email_unique`، و`{table}_phone_unique` في غير ذلك.
4. الفهرس الذي أعاد UP استخدامه، أو أي فهرس هاتف آخر غير مملوك، يبقى بعد التراجع.
5. **استرداد التراجع الجزئي:** الجدول المستعاد يُتخطى، والجدول المستعاد الذي بقي فيه الفهرس المملوك يُحذف منه هذا الفهرس فقط. إعادة تشغيل التراجع تُكمل العمل.
6. مقارنة التكرار تتبع Collation العمود (`utf8mb4_unicode_ci`)، وهي القاعدة نفسها التي يطبقها الفهرس الفريد، فيكشف الفحص التكرارات نفسها التي سيرفضها الفهرس.

### 5.2 القيود

- **ذرّية DDL في MySQL/MariaDB:** كل `ALTER` ذرّي لجدوله، لكن كل عبارة DDL تُثبَّت فورًا، فلا يمكن تعديل الجداول الخمسة في معاملة واحدة. الفحص المسبق هو ما يضمن أن الرفض لا يغيّر شيئًا.
- **سباق التكرار:** إن أُدخل هاتف مكرر بين الفحص المسبق والـ `ALTER`، يفشل ذلك الجدول بالخطأ 1062، وتبقى الجداول السابقة مستعادة، ويبقى سجل الـ Migration. بعد معالجة البيانات تُكمل إعادة التشغيل الباقي. **التوصية:** أي تراجع في الإنتاج يُنفَّذ في نافذة صيانة.
- **بعد قبول هواتف مكررة فعليًا** سيُرفض التراجع إلى أن تُعالَج البيانات يدويًا بقرار من المالك. البديل في الإنتاج هو الاستعادة من النسخة الاحتياطية.
- `migrate --pretend` **مضلِّل** لهذه الـ Migration: في وضع Pretend تُرجع استعلامات الفهارس نتيجة فارغة، فلا تظهر أي عبارة. لا يُستخدم للمعاينة.
- `{table}_phone_lookup_index` ليس الاسم الافتراضي في Laravel؛ أي Migration مستقبلية يجب أن تحذفه باسمه الصريح.

---

## 6. نتائج التحقق

| التشغيل | البيئة | النتيجة |
|---|---|---|
| اختبارات DB-FIX-01 (10) | SQLite (ملف مؤقت لكل اختبار) | **10 passed، 144 assertions** |
| اختبارات DB-FIX-01 (10) | MySQL 8.4.3، قاعدة معزولة `hirfah_fk_test_dbfix01` | **10 passed، 175 assertions** |
| اختبارات DB-FIX-01 (10) | **MariaDB 11.4.14**، خادم مؤقت معزول، قاعدة `hirfah_fk_test_mariadb01` | **10 passed، 175 assertions**، 0 failures، 0 skipped |
| اختبارات الدخول والتسجيل (16 ملفًا، 251 اختبارًا) | SQLite | 250 passed، 1 failed (سابق: PRE-06) |
| المجموعة الكاملة (مرة واحدة، قبل إضافة فهارس البحث) | SQLite، `php -d memory_limit=2G vendor/bin/phpunit` | 3,145 tests: **7 failures** (كلها سابقة، القسم 9)، 87 skipped (اختبارات MySQL المعزولة) |
| Red check | الـ Migration الأصلية من `54825d2` | 6 من 9 اختبارات (قبل إضافة فهارس البحث) تفشل، منها الخطأ المحلي نفسه |
| Laravel Pint | الملفات المعدَّلة | PASS |

**الملفات:**

- `tests/Feature/AccountPhoneUniqueMigrationTestCase.php`: السيناريوهات المشتركة عبر أوامر `migrate` و`migrate:rollback` الحقيقية.
- `tests/Feature/AccountPhoneUniqueMigrationSqliteTest.php`: يعمل دائمًا.
- `tests/Feature/AccountPhoneUniqueMigrationMySqlTest.php`: يعمل فقط مع `CATEGORY_FK_MYSQL_DATABASE` لقاعدة `hirfah_fk_test_*`، ويرفض الأسماء المحمية، ويُتخطى دونها.
- `tests/Fixtures/migrations/legacy-owners/2026_07_07_100000_create_owners_table.php`: النسخة الأصلية من `cbfc1ad` لإعادة بناء أسماء `owners_*` التاريخية.

**ملاحظات البيئة:**

- `php` في PATH هو Ampps PHP 8.2.27 بحد ذاكرة 128 MB. `php artisan test` يشغّل PHPUnit في عملية جديدة لا ترث `-d memory_limit`، لذا تُشغَّل المجموعة الكاملة عبر `vendor/bin/phpunit` مباشرة.
- اختبارات MySQL/MariaDB تُعيد بناء السلسلة كاملة في كل اختبار، فتستغرق قرابة 2–3 دقائق للفئة.

---

## 7. التحقق على MariaDB 11.4.14

| البند | الدليل |
|---|---|
| المصدر | `https://archive.mariadb.org/mariadb-11.4.14/winx64-packages/mariadb-11.4.14-winx64.zip` (97,165,882 bytes) |
| SHA256 | `9d9b410eb7b65f6616f29d933d76ee90cf7af4ba179a2d437e0f09f5bf6650df`، مطابق لـ `sha256sums.txt` الرسمي، وتُحقق منه قبل الفك |
| التشغيل | ZIP محمول في مجلد مؤقت خارج المستودع، دون خدمة Windows ودون تعديل PATH، بمجلد بيانات مؤقت مستقل |
| العزل | `bind_address = 127.0.0.1`، المنفذ 3307 (كان متاحًا قبل البدء)، المستمع الوحيد هو `mariadbd.exe` المؤقت |
| اتصال الاختبار | host `127.0.0.1`، port `3307`، database `hirfah_fk_test_mariadb01` (فارغة عند البدء)، الإصدار من الاتصال نفسه: **`11.4.14-MariaDB`** |
| الترميز | `utf8mb4` / `utf8mb4_unicode_ci` |
| الـ Driver | `mysql` في Laravel. الـ Migration تعامل الـ Driver `mysql` و`mariadb` بالطريقة نفسها |
| النتيجة | **10 tests، 175 assertions، 0 failures**. عبارات `DROP INDEX …, ADD INDEX …` و`DROP INDEX …, ADD UNIQUE INDEX …` مقبولة، واختبارات «ALTER واحد لكل جدول» نجحت |
| المخطط النهائي | `{table}_phone_lookup_index` واحد لكل جدول، ولا فهرس فريد للهاتف، وفهارس البريد والمفاتيح الأساسية سليمة |
| التنظيف | إيقاف طبيعي (`Shutdown complete`)، لا عملية ولا مستمع على 3307، حُذفت ملفات الخادم والبيانات والتنزيل، ولا متغيرات بيئة باقية |
| تحذيرات السجل | تحذيران فقط عن تجاهل مدخلات اسم المضيف بسبب `--skip-name-resolve`، وهما غير مؤثرين |

**الأدلة المحفوظة** في [evidence/DB-FIX-01/](evidence/DB-FIX-01/)، بعد مراجعتها واستبدال التفاصيل الخاصة بالجهاز (القسم 12).

---

## 8. معايير القبول

| ID | السيناريو | SQLite | MySQL 8.4.3 | MariaDB 11.4.14 |
|---|---|---|---|---|
| DB-AC01 | السلسلة الجديدة كاملة تنجح | PASS | PASS | PASS |
| DB-AC02 | الترقية من المخطط الأصلي تنجح | PASS | PASS | PASS |
| DB-AC03 | حذف `owners_phone_unique` التاريخي | PASS | PASS | PASS |
| DB-AC04 | حذف `customers_phone_unique` القياسي (حالة الإنتاج) | PASS | PASS | PASS |
| DB-AC05 | الاسترداد من الحالة الجزئية الحالية | PASS | PASS | PASS |
| DB-AC06 | التكرار آمن (لا DDL عند إعادة التشغيل، ودورتا تراجع وترحيل) | PASS | PASS | PASS |
| DB-AC07 | قبول الهواتف المكررة بعد الـ Migration | PASS | PASS | PASS |
| DB-AC08 | فهارس البريد الفريدة وغير المرتبطة دون تغيير | PASS | PASS | PASS |
| DB-AC09 | التراجع ينجح دون تكرار، ويستعيد الأسماء التاريخية، ويُكمل التراجع الجزئي | PASS | PASS | PASS |
| DB-AC10 | التراجع يُرفض عند التكرار قبل أي تغيير في المخطط | PASS | PASS | PASS |
| DB-AC11 | بيانات الحسابات دون تغيير | PASS | PASS | PASS |
| DB-AC12 | سجل الـ Migrations متسق مع المخطط الناتج | PASS | PASS | PASS |

إضافة إلى ذلك: إعادة استخدام فهرس عادي موجود دون إضافة فهرس زائد، وبقاء الفهارس غير المملوكة بعد التراجع (PASS على المحركات الثلاثة).

---

## 9. الإخفاقات السابقة (بنود مستقلة غير محلولة)

سبعة إخفاقات في المجموعة الكاملة، **سابقة لـ DB-FIX-01**: تفشل بالطريقة نفسها عند إرجاع الـ Migration الأصلية. لم يُعدَّل أي منها ولا أي سلوك مرتبط بها.

| ID | الاختبار | رسالة الفشل | التصنيف |
|---|---|---|---|
| **DB-FIX-01-PRE-01** | `AdminDocumentTitleTest::test_title_resolution_creates_no_translation_rows` (السطر 136) | `Failed asserting that 280 is identical to 276.` | عرض صفحات الإدارة صار ينشئ 4 صفوف ترجمة. على الأرجح من مفاتيح `t()` أضافتها تعديلات الإشعارات الأخيرة إلى Layout الإدارة (`3b3c645`، `4b1d9a9`)؛ **المفاتيح غير مؤكدة** |
| **DB-FIX-01-PRE-02** | `AdminLoginLocalizationTest::test_default_arabic_renders_lang_ar_and_rtl` (السطر 36) | الصفحة لا تحتوي «مرحبًا بعودتك» | عنوان دخول الإدارة صار نصًا عربيًا ثابتًا |
| **DB-FIX-01-PRE-03** | `AdminLoginLocalizationTest::test_switching_to_english_persists_in_session_and_renders_ltr` (السطر 49) | الصفحة لا تحتوي «Welcome back» | كما في PRE-02 |
| **DB-FIX-01-PRE-04** | `AdminLoginLocalizationTest::test_arabic_ui_comes_from_seeded_translation_values` (السطر 91) | الصفحة لا تحتوي «أهلًا بك مجددًا» | كما في PRE-02 |
| **DB-FIX-01-PRE-05** | `AdminLoginLocalizationTest::test_missing_translation_follows_the_fallback_contract_without_db_writes` (السطر 137) | الصفحة لا تحتوي «Welcome back» | كما في PRE-02 |
| **DB-FIX-01-PRE-06** | `AdminLoginPageTest::test_hirfah_branding_is_shown` (السطر 61) | الصفحة لا تحتوي «مرحبًا بعودتك» | كما في PRE-02 |
| **DB-FIX-01-PRE-07** | `VendorApprovalEnforcementTest::test_the_http_checks_request_every_method_of_every_gated_route` (السطر 365) | `Failed asserting that two arrays are identical.` (قائمة المسارات المحمية ≠ قائمة الطلبات المختبرة) | **توقع اختبار قديم**، لا ثغرة صلاحيات (التفصيل أدناه) |

**PRE-02 إلى PRE-06:** في `54825d2` استُبدل `t('dashboard.Welcome_Back', 'Welcome back')` في `resources/views/auth/admin/login.blade.php` بالنص الثابت «تسجيل دخول الإدارة». نتيجة ذلك أن صفحة دخول الإدارة بالإنجليزية تعرض عنوانًا عربيًا، وهو أقرب إلى **Regression في الترجمة** منه إلى اختبارات قديمة. القرار (إعادة مفتاح الترجمة أو تحديث الاختبارات) للمالك.

**PRE-07:** الفرق الوحيد هو مساران جديدان: `GET vendor.dashboard.notifications.visit` و`DELETE vendor.dashboard.notifications.destroy`.

- كلاهما خلف `web` و`auth:vendor` و`vendor.approved` (تُحقق منه بـ `route:list`).
- `VendorOrderNotificationController` لا يحمّل إلا إشعارات البائع المسجَّل نفسه من النوع `VendorOrderPlaced`، و`visit` يتحقق أيضًا من أن الطلب الفرعي يخص البائع.
- التصنيف: **توقع اختبار قديم** (قائمة `operationalRequests()` لم تُحدَّث). ليس تصنيف مسار ناقصًا، وليس Regression في الصلاحيات. الإصلاح المقترح: إضافة الطلبين إلى القائمة، ويحتاج موافقة.

---

## 10. ملاحظات خارج نطاق DB-FIX-01

ملاحظات ظهرت أثناء DB-FIX-01. لا تمثل مراجعة كاملة للدخول أو الإشعارات، وتبقى **OPEN** دون تنفيذ.

| ID | الملاحظة | التفصيل | الإجراء المقترح |
|---|---|---|---|
| **DB-FIX-01-OBS-01** | غموض الدخول عند تكرار الهاتف | سياسة السماح بتكرار الهاتف مقصودة (`54825d2`). `GuardLoginService::resolveUser` يجلب كل الحسابات المطابقة للبريد أو الهاتف ضمن الحارس نفسه، ثم يختار **أول** حساب تطابق كلمة مروره، دون `ORDER BY`. إذا اشترك حسابان في جدول واحد بالهاتف **وكلمة المرور نفسها**، يكون الحساب الذي يُدخَل إليه غير محدد. الحسابات في جداول مختلفة لا تتأثر لأن لكل جدول حارسًا مستقلًا. استعادة كلمة المرور بالبريد لا تتأثر | قرار من المالك: ترتيب حتمي، أو رفض الدخول بالهاتف عند تعدد المطابقات، أو قبول الوضع الحالي. لم يُغيَّر أي سلوك |
| **DB-FIX-01-OBS-02** | مسارات إشعارات البائع غير مغطاة في اختبار البوابة | انظر PRE-07؛ المساران محميان، والفجوة في التغطية فقط | تحديث `operationalRequests()` بعد الموافقة |
| **DB-FIX-01-OBS-03** | إنشاء صفوف ترجمة من Layout الإدارة | انظر PRE-01؛ يُرجَّح أنها مفاتيح هيدر إشعارات الإدارة، وتحتاج تأكيدًا | تحديد المفاتيح ثم زرعها في Seeder أو منع الإنشاء التلقائي، بعد الموافقة |

أي نتائج من مراجعة الإشعارات التي يجريها المالك بشكل منفصل تُضاف إلى هذا القسم أو إلى السجل المركزي.

---

## 11. التنفيذ المحلي، وتوافق الإنتاج، ومتطلبات النشر

### 11.1 التنفيذ على قاعدة التطبيق المحلية (أفاد به المالك، وتُحقق منه بالقراءة فقط)

- نفّذ المالك `php artisan migrate`: نجح في **556.83 ms**، وسُجِّلت الـ Migration بحالة Ran في **batch 27**، ولا Migrations معلّقة.
- المخطط بعد التنفيذ (قراءة فقط، 2026-12-05): 67 سجل Migration، أحدث دفعة 27. لكل جدول `{table}_phone_lookup_index` (غير فريد) ولا فهرس فريد للهاتف. فهارس البريد الفريدة والمفاتيح الأساسية سليمة. `customers` يحتفظ بـ `owners_email_unique` التاريخي، وهو متوقع وغير مُمَس.
- بقيت قاعدة التطبيق مطابقة لهذه الحالة طوال التحقق على MariaDB.

### 11.2 توافق قاعدة الإنتاج (أفاد به المالك)

- المحرك: **MariaDB 11.4.14**، وهو الإصدار نفسه الذي اختُبر في القسم 7.
- الفهارس الفريدة الخمسة للهاتف بالأسماء القياسية، **ومنها `customers_phone_unique`**، وهي حالة DB-AC04 المغطاة على المحركات الثلاثة. لا حالة جزئية في الإنتاج.
- النسخة الاحتياطية للإنتاج أُنشئت ونجح فحص سلامة gzip. (التحقق من تسليم SMTP أفاد به المالك أيضًا، وهو خارج نطاق DB-FIX-01.)
- لم يُوصَل إلى الإنتاج ضمن DB-FIX-01.

### 11.3 متطلبات النشر الإنتاجي (الحالة: PENDING)

ينفّذها المالك يدويًا (نشر حزمة Vite، ثم Migrations يدوية):

1. **ينشر الكود والـ Migration معًا.** كود `54825d2` يقبل الهواتف المكررة. نشره دون تنفيذ الـ Migration يجعل التسجيل بهاتف مكرر يصطدم بالفهرس الفريد (خطأ 1062 ثم 500). تُنفَّذ الـ Migration مباشرة بعد نشر الكود.
2. نسخة احتياطية حديثة مُتحقق منها قبل التنفيذ مباشرة، ويُفضَّل تفعيل وضع الصيانة ([HIRFAH-SITE-AVAILABILITY-DESIGN.md](../deployment/HIRFAH-SITE-AVAILABILITY-DESIGN.md)).
3. `php artisan migrate:status`: التأكد من قائمة الـ Migrations المعلّقة كاملة، لأن `migrate` ينفّذ كل المعلّق بالترتيب، لا DB-FIX-01 وحده.
4. فحص قراءة فقط قبل التنفيذ: الفهارس على `phone` في الجداول الخمسة يجب أن تكون `{table}_phone_unique` الخمسة.
5. `php artisan migrate --force`. **لا يُستخدم `--pretend`** (القسم 5.2).
6. فحص بعد التنفيذ: لا فهرس فريد للهاتف، و`{table}_phone_lookup_index` واحد لكل جدول، وفهارس البريد الفريدة والمفاتيح الأساسية سليمة، والـ Migration مسجّلة بحالة Ran.
7. اختبار دخول بالبريد وبالهاتف لكل نوع حساب بعد النشر.
8. **التراجع:** يُرفض تلقائيًا متى وُجدت هواتف مكررة. البديل المعتمد هو الاستعادة من النسخة الاحتياطية، ويُنفَّذ أي تراجع في نافذة صيانة.

---

## 12. الأدلة المحفوظة

المسار: [docs/reviews/evidence/DB-FIX-01/](evidence/DB-FIX-01/)

| الملف | المحتوى |
|---|---|
| `junit-mariadb-11.4.14.xml` | تقرير JUnit: 10 tests، 175 assertions، 0 failures |
| `phpunit-mariadb-11.4.14.txt` | مخرجات PHPUnit (testdox) |
| `server-and-schema-evidence.txt` | هوية الخادم، والمخطط النهائي لقاعدة الاختبار، و`EXPLAIN` استعلام الدخول، وتحذيرات السجل، وSHA256 |
| `mariadbd-console.log` | سجل الخادم المؤقت من البدء إلى الإيقاف |
| `sha256sums.txt` | قائمة SHA256 الرسمية من أرشيف MariaDB |
| `README.md` | الوصف وقواعد التنقية |

**المراجعة قبل النسخ:** لا بيانات اعتماد، ولا أسرار، ولا بيانات حسابات حقيقية؛ البيانات كلها اختبارية مثل `one@users.test`. التفاصيل الخاصة بالجهاز استُبدلت بـ:

- `{TEMP_DIR}`: المجلد المؤقت واسم مستخدم Windows.
- `{PROJECT_ROOT}`: مسار المشروع المحلي.
- `{HOSTNAME}`: اسم الجهاز.
- `{REDACTED}`: `server_uid` للخادم.

حُوِّلت نهايات الأسطر إلى LF، وتحقق أن ملف XML صالح.

---

## 13. حالة المستودع

- Baseline: `main` = `54825d2`. لم يُنفَّذ Commit أو Push؛ يتولاهما المالك عبر GitHub Desktop.
- المعدَّل: الـ Migration (`database/migrations/2026_12_02_000000_drop_unique_indexes_from_account_phones.php`) و[HIRFAH-REVIEW-FINDINGS.md](HIRFAH-REVIEW-FINDINGS.md) (إضافة DB-FIX-01).
- الجديد:
  - الاختبارات الثلاثة والـ Fixture (القسم 6).
  - هذه الوثيقة.
  - مجلد الأدلة `docs/reviews/evidence/DB-FIX-01/`.
- الـ Migration هي التغيير الوحيد في المخطط، ولا Seeders.
- قاعدة الاختبار المعزولة `hirfah_fk_test_dbfix01` على MySQL المحلي باقية (قابلة للحذف عند الرغبة)؛ قاعدة MariaDB المؤقتة حُذفت مع خادمها.

---

## 14. سجل التغييرات

| Version | التاريخ | التغيير |
|---|---|---|
| 1.0 | 2026-12-05 | إنشاء الوثيقة: DB-FIX-01 **ACCEPTED & VERIFIED**، والنشر الإنتاجي **PENDING**. السبب الجذري، والأسماء التاريخية والقياسية، والتنفيذ والاسترداد، وفهارس البحث، وضمانات التراجع وقيوده، والتحقق على SQLite وMySQL 8.4.3 وMariaDB 11.4.14، ومعايير القبول الـ12، والتنفيذ المحلي، وتوافق الإنتاج، والإخفاقات السابقة PRE-01..07، والملاحظات OBS-01..03، ومتطلبات النشر |
