# DB-FIX-01 — MariaDB 11.4.14 verification evidence

أدلة التحقق من `2026_12_02_000000_drop_unique_indexes_from_account_phones` على MariaDB 11.4.14 (إصدار الإنتاج)، 2026-12-05. التفاصيل الكاملة في [DB-FIX-01-CLOSURE.md](../../DB-FIX-01-CLOSURE.md) (القسمان 7 و12).

| File | Content |
|---|---|
| `junit-mariadb-11.4.14.xml` | PHPUnit JUnit report: `AccountPhoneUniqueMigrationMySqlTest`، 10 tests، 175 assertions، 0 failures |
| `phpunit-mariadb-11.4.14.txt` | PHPUnit testdox output |
| `server-and-schema-evidence.txt` | Server identity (version, port, bind address, charset)، final test-database indexes، `EXPLAIN` of the login query، server-log warnings، SHA256 of the downloaded ZIP |
| `mariadbd-console.log` | Temporary server console log, start to clean shutdown |
| `sha256sums.txt` | Official checksum list from `https://archive.mariadb.org/mariadb-11.4.14/winx64-packages/` |

- **Server:** official portable ZIP `mariadb-11.4.14-winx64.zip`، SHA256 `9d9b410eb7b65f6616f29d933d76ee90cf7af4ba179a2d437e0f09f5bf6650df` (مطابق)، على `127.0.0.1:3307`، بمجلد بيانات مؤقت، دون خدمة Windows. أُوقف وحُذف بعد التحقق.
- **Test database:** `hirfah_fk_test_mariadb01` فقط؛ الاختبار يرفض أي قاعدة لا تبدأ بـ `hirfah_fk_test_`.

**Sanitization.** راجعنا الملفات قبل نسخها: لا بيانات اعتماد ولا أسرار ولا بيانات حسابات حقيقية (عناوين البريد اختبارية مثل `one@users.test`). استبدلنا التفاصيل الخاصة بالجهاز:

| Placeholder | Replaces |
|---|---|
| `{TEMP_DIR}` | المجلد المؤقت للتحقق (يتضمن اسم مستخدم Windows) |
| `{PROJECT_ROOT}` | مسار المشروع المحلي |
| `{HOSTNAME}` | اسم الجهاز |
| `{REDACTED}` | `server_uid` للخادم المؤقت |

حوّلنا نهايات الأسطر إلى LF وأزلنا المسافات الزائدة في نهاياتها، ولم نغيّر غير ذلك.
