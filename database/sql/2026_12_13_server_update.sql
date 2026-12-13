-- =====================================================================
-- به‌روزرسانی دیتابیس سرور - تغییرات ۱۴۰۵/۰۹/۲۲ (2026-12-13)
--
-- ۱) محاسبه‌ی مجدد سود نهایی سرویس‌های نصب: اقلام مصرفی دیگر دو بار کم نمی‌شوند
--    (migration: 2026_12_13_000001_recalculate_profit_without_double_counted_items)
-- ۲) اصلاحیه‌ی قرارداد امضا شده (افزایش / کاهش) و بایگانی نسخه‌های امضا شده
--    (migration: 2026_12_13_000002_create_automation_contract_revisions)
--
-- پیش از اجرا: از دیتابیس نسخه‌ی پشتیبان بگیرید و کد جدید بک‌اند را روی سرور قرار دهید.
-- این فایل فقط یک بار اجرا شود. در پایان، دو migration در جدول migrations ثبت می‌شوند
-- تا دستور php artisan migrate دوباره آن‌ها را اجرا نکند.
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- ۱) اصلاحیه‌ی قرارداد: ستون‌های جدید قرارداد + جدول نسخه‌های امضا شده
-- ---------------------------------------------------------------------

ALTER TABLE `automation_contracts`
    ADD `revision` SMALLINT UNSIGNED NOT NULL DEFAULT '0' COMMENT 'شماره اصلاحیه؛ ۰ = قرارداد اصلی' AFTER `status`,
    ADD `amendment_reason` TEXT NULL COMMENT 'علت اصلاحیه‌ی جاری' AFTER `revision`;

CREATE TABLE `automation_contract_revisions` (
    `id` CHAR(36) NOT NULL,
    `contract_id` CHAR(36) NOT NULL,
    `revision` SMALLINT UNSIGNED NOT NULL COMMENT 'شماره نسخه‌ی بایگانی شده؛ ۰ = قرارداد اصلی',
    `snapshot` JSON NOT NULL COMMENT 'متن امضا شده‌ی این نسخه',
    `amendment_reason` TEXT NULL COMMENT 'علت اصلاحیه‌ی این نسخه (برای نسخه‌ی ۰ خالی)',
    `approved_by` CHAR(36) NULL,
    `approved_at` TIMESTAMP NULL,
    `signer_name` VARCHAR(100) NULL,
    `signature` LONGTEXT NULL,
    `signer_ip` VARCHAR(45) NULL,
    `signed_at` TIMESTAMP NULL,
    `archived_by` CHAR(36) NULL COMMENT 'کاربری که اصلاحیه‌ی بعدی را باز کرد',
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `automation_contract_revisions_contract_id_revision_unique` (`contract_id`, `revision`),
    CONSTRAINT `automation_contract_revisions_contract_id_foreign`
        FOREIGN KEY (`contract_id`) REFERENCES `automation_contracts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `automation_contract_revisions_approved_by_foreign`
        FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `automation_contract_revisions_archived_by_foreign`
        FOREIGN KEY (`archived_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) DEFAULT CHARACTER SET utf8mb4 COLLATE 'utf8mb4_unicode_ci';

-- ---------------------------------------------------------------------
-- ۲) محاسبه‌ی مجدد سود نهایی همه‌ی سرویس‌های نصب (همان فرمول ProjectProfitService)
--
-- سود قبل از سهم معرف = مبلغ نهایی فاکتور (فقط خرید از ما) + دریافتی‌های جانبی
--     − قیمت خرید کالاهای فاکتور (غیر خدمت) به‌جز کالاهایی که نصاب مصرفشان را اعلام کرده
--     − اقلام اعلامی نصاب (مقدار × قیمت خرید واحد)
--     − دستمزدها − هزینه‌های جانبی
-- سهم معرف فقط در «تکمیل نهایی» (stage = 6) و فقط اگر سود مثبت باشد = درصد معرف × سود
-- اقلام پیش‌نیاز (type = 1) دیگر در سود حساب نمی‌شوند.
-- ---------------------------------------------------------------------

DROP TEMPORARY TABLE IF EXISTS `tmp_profit`;

CREATE TEMPORARY TABLE `tmp_profit` AS
SELECT b.id,
       b.is_final,
       b.referrer_percent,
       b.profit_before,
       CASE
           WHEN b.is_final = 1 AND COALESCE(b.referrer_percent, 0) <> 0 AND b.profit_before > 0
               THEN ROUND(b.profit_before * b.referrer_percent / 100)
           ELSE 0
       END AS referrer_amount
FROM (
    SELECT s.id,
           (s.stage = 6) AS is_final,
           a.referrer_percent,
           -- مبلغ فروش (فقط خرید از ما)
           CAST(COALESCE(a.final_price, 0) AS DECIMAL(22, 2))
           -- دریافتی‌های جانبی
           + COALESCE((SELECT SUM(f.amount) FROM installation_service_finance_items f
                       WHERE f.installation_service_id = s.id AND f.direction = 2), 0)
           -- قیمت خرید کالاهای فاکتور، به‌جز کالاهایی که نصاب اعلام کرده
           - COALESCE((SELECT SUM(ROUND(CAST(o.count AS DECIMAL(20, 4)) * COALESCE(o.purchase_price, 0)))
                       FROM orders o
                       JOIN products p ON p.id = o.product_id
                       WHERE a.id IS NOT NULL
                         AND o.automation_id = a.id
                         AND (p.kind IS NULL OR p.kind <> 2)
                         AND o.product_id NOT IN (SELECT u.product_id FROM installation_service_items u
                                                  WHERE u.installation_service_id = s.id AND u.type = 2)), 0)
           -- اقلام اعلامی نصاب
           - COALESCE((SELECT SUM(ROUND(i.quantity * COALESCE(i.unit_purchase_price, 0)))
                       FROM installation_service_items i
                       WHERE i.installation_service_id = s.id AND i.type = 2), 0)
           -- دستمزدها
           - COALESCE((SELECT SUM(e.amount) FROM user_project_earnings e
                       WHERE e.installation_service_id = s.id), 0)
           -- هزینه‌های جانبی
           - COALESCE((SELECT SUM(f.amount) FROM installation_service_finance_items f
                       WHERE f.installation_service_id = s.id AND f.direction = 1), 0)
               AS profit_before
    FROM installation_services s
    LEFT JOIN automation a ON a.id = s.automation_id AND s.purchase_source = 1
) b;

UPDATE installation_services s
JOIN tmp_profit t ON t.id = s.id
SET s.final_profit    = t.profit_before - t.referrer_amount,
    s.referrer_amount = CASE WHEN t.is_final = 1 AND COALESCE(t.referrer_percent, 0) <> 0 THEN t.referrer_amount END;

DROP TEMPORARY TABLE IF EXISTS `tmp_profit`;

-- ---------------------------------------------------------------------
-- ۳) ثبت migrationها تا php artisan migrate آن‌ها را دوباره اجرا نکند
-- ---------------------------------------------------------------------

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_13_000001_recalculate_profit_without_double_counted_items', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_13_000002_create_automation_contract_revisions', MAX(`batch`) FROM `migrations`;
