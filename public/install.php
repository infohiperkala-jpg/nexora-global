<?php

declare(strict_types=1);

/**
 * NEXORA GLOBAL first-run installer.
 * Run only over HTTPS, against a brand-new empty MySQL database.
 * Delete/rename this file after successful installation as an extra precaution.
 */
$basePath = dirname(__DIR__);
$lockPath = $basePath.'/storage/app/nexora-installed.lock';
$envPath = $basePath.'/.env';
$sqlPath = $basePath.'/database/sql/INSTALL_ALL.sql';
$errors = [];
$success = is_file($lockPath);
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
if (!$isHttps && !$success) {
    $errors[] = 'برای جلوگیری از ارسال رمز دیتابیس و مدیر، ابتدا SSL دامنه را فعال کنید و فقط با HTTPS وارد نصب شوید.';
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    session_start();
}
if (empty($_SESSION['nexora_install_csrf'])) {
    $_SESSION['nexora_install_csrf'] = bin2hex(random_bytes(32));
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function envValue(string $value): string
{
    return '"'.str_replace(["\\", '"', "\n", "\r"], ["\\\\", '\\"', '\\n', ''], $value).'"';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$success) {
    $csrf = (string) ($_POST['_token'] ?? '');
    if (!hash_equals((string) $_SESSION['nexora_install_csrf'], $csrf)) {
        $errors[] = 'درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.';
    }
    if (is_file($envPath) || !is_file($sqlPath) || !is_file($basePath.'/vendor/autoload.php')) {
        $errors[] = 'فایل‌های برنامه کامل نیستند یا فایل .env از قبل وجود دارد. نصب متوقف شد.';
    }

    $requiredExtensions = ['pdo', 'pdo_mysql', 'openssl', 'mbstring', 'fileinfo', 'tokenizer', 'xml', 'ctype', 'curl', 'dom'];
    foreach ($requiredExtensions as $extension) {
        if (!extension_loaded($extension)) {
            $errors[] = 'افزونه PHP فعال نیست: '.$extension;
        }
    }
    if (PHP_VERSION_ID < 80300) {
        $errors[] = 'نسخه PHP باید 8.3 یا بالاتر باشد.';
    }

    $dbHost = trim((string) ($_POST['db_host'] ?? 'localhost'));
    $dbPort = trim((string) ($_POST['db_port'] ?? '3306'));
    $dbName = trim((string) ($_POST['db_name'] ?? ''));
    $dbUser = trim((string) ($_POST['db_user'] ?? ''));
    $dbPass = (string) ($_POST['db_pass'] ?? '');
    $siteUrl = rtrim(trim((string) ($_POST['site_url'] ?? '')), '/');
    $adminName = trim((string) ($_POST['admin_name'] ?? ''));
    $adminEmail = strtolower(trim((string) ($_POST['admin_email'] ?? '')));
    $adminPass = (string) ($_POST['admin_password'] ?? '');

    if (!preg_match('/^[a-zA-Z0-9_.-]{1,190}$/', $dbName) || $dbUser === '' || $dbHost === '' || !ctype_digit($dbPort)) {
        $errors[] = 'مشخصات دیتابیس معتبر نیست.';
    }
    if (!filter_var($siteUrl, FILTER_VALIDATE_URL) || !in_array(parse_url($siteUrl, PHP_URL_SCHEME), ['https', 'http'], true)) {
        $errors[] = 'آدرس سایت معتبر نیست. پس از فعال‌شدن SSL از https استفاده کنید.';
    }
    if ($adminName === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || strlen($adminPass) < 12) {
        $errors[] = 'نام مدیر، ایمیل معتبر و رمز عبور حداقل ۱۲ کاراکتری الزامی است.';
    }
    if (!$errors) {
        try {
            $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";
            $pdo = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_MULTI_STATEMENTS => true,
            ]);
            $tableCount = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn();
            if ($tableCount !== 0) {
                throw new RuntimeException('دیتابیس خالی نیست. برای جلوگیری از حذف اطلاعات، دیتابیس جدید و خالی بسازید.');
            }

            $key = 'base64:'.base64_encode(random_bytes(32));
            $env = implode("\n", [
                'APP_NAME="NEXORA GLOBAL"',
                'APP_ENV=production',
                'APP_KEY='.$key,
                'APP_DEBUG=false',
                'APP_URL='.envValue($siteUrl),
                'APP_LOCALE=fa',
                'APP_FALLBACK_LOCALE=fa',
                'APP_FAKER_LOCALE=fa_IR',
                'APP_TIMEZONE=Asia/Tehran',
                'LOG_CHANNEL=stack',
                'LOG_LEVEL=warning',
                'DB_CONNECTION=mysql',
                'DB_HOST='.envValue($dbHost),
                'DB_PORT='.$dbPort,
                'DB_DATABASE='.envValue($dbName),
                'DB_USERNAME='.envValue($dbUser),
                'DB_PASSWORD='.envValue($dbPass),
                'SESSION_DRIVER=file',
                'SESSION_LIFETIME=120',
                'SESSION_ENCRYPT=true',
                'CACHE_STORE=file',
                'QUEUE_CONNECTION=sync',
                'MAIL_MAILER=log',
                'PAYMENT_PROVIDER_STATUS=not_configured',
                'SMS_PROVIDER_STATUS=not_configured',
                'CURRENCY_RATE_PROVIDER_STATUS=not_configured',
                'SHIPPING_PROVIDER_STATUS=not_configured',
                '',
            ]);
            if (file_put_contents($envPath, $env, LOCK_EX) === false) {
                throw new RuntimeException('امکان ایجاد فایل تنظیمات خصوصی .env وجود ندارد.');
            }
            @chmod($envPath, 0600);

            $sql = file_get_contents($sqlPath);
            if ($sql === false) {
                throw new RuntimeException('فایل ساختار دیتابیس خوانده نشد.');
            }
            $pdo->exec($sql);

            $roleId = $pdo->query("SELECT id FROM roles WHERE slug = 'super-admin' LIMIT 1")->fetchColumn();
            if (!$roleId) {
                throw new RuntimeException('نقش Super Admin در ساختار دیتابیس پیدا نشد.');
            }
            $insert = $pdo->prepare('INSERT INTO users (name, email, password, status, email_verified_at, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW(), NOW())');
            $insert->execute([$adminName, $adminEmail, password_hash($adminPass, PASSWORD_DEFAULT), 'active']);
            $userId = (int) $pdo->lastInsertId();
            $pivot = $pdo->prepare('INSERT INTO user_roles (user_id, role_id, assigned_at) VALUES (?, ?, NOW())');
            $pivot->execute([$userId, (int) $roleId]);

            $lockDirectory = dirname($lockPath);
            if (!is_dir($lockDirectory) && !mkdir($lockDirectory, 0700, true) && !is_dir($lockDirectory)) {
                throw new RuntimeException('پوشه قفل نصب ساخته نشد.');
            }
            $lockData = json_encode(['installed_at' => gmdate(DATE_ATOM), 'version' => '0.1.0-dev'], JSON_THROW_ON_ERROR);
            $tempLock = $lockPath.'.tmp';
            if (file_put_contents($tempLock, $lockData, LOCK_EX) === false || !rename($tempLock, $lockPath)) {
                throw new RuntimeException('ثبت قفل نصب ناموفق بود. صفحه را دوباره اجرا نکنید و با پشتیبانی تماس بگیرید.');
            }
            @chmod($lockPath, 0600);
            $success = true;
        } catch (Throwable $exception) {
            $errors[] = 'نصب کامل نشد: '.$exception->getMessage();
            // SQL DDL may have partially applied. Never auto-drop tables or retry against a non-empty DB.
        }
    }
}
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>راه‌اندازی NEXORA GLOBAL</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f3f5f8;color:#182230;font-family:Tahoma,Arial,sans-serif;line-height:1.8}.wrap{max-width:760px;margin:36px auto;padding:18px}.panel{background:#fff;border:1px solid #e1e6ed;border-radius:16px;padding:26px;box-shadow:0 12px 35px #1822300b}h1{font-size:23px;margin-top:0}.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}label{display:block;font-size:13px;font-weight:bold;margin:8px 0 4px}input{width:100%;padding:12px;border:1px solid #cbd5e1;border-radius:9px;font:inherit;direction:ltr}button{margin-top:20px;padding:13px 22px;background:#172b4d;color:#fff;border:0;border-radius:9px;font:inherit;cursor:pointer;width:100%}.note,.error,.ok{padding:12px 14px;border-radius:9px;margin:12px 0}.note{background:#eef4ff}.error{background:#fff0f0;color:#9b1c1c}.ok{background:#edfff3;color:#176b36}.muted{color:#64748b;font-size:13px}@media(max-width:600px){.grid{grid-template-columns:1fr}.wrap{margin:8px auto;padding:10px}.panel{padding:18px}}
</style></head>
<body><main class="wrap"><section class="panel">
<h1>NEXORA GLOBAL — نصب اولیه</h1>
<p class="muted">راه‌انداز مخصوص هاست cPanel بدون SSH · PHP 8.4</p>
<?php if ($success): ?>
<div class="ok"><strong>قفل نصب فعال است.</strong><br>راه‌اندازی اولیه ثبت شده است. برای امنیت، فایل public/install.php را از هاست حذف کنید و وارد صفحه ورود سایت شوید.</div>
<?php else: ?>
<div class="note">فقط روی دیتابیس کاملاً خالی اجرا کنید. قبل از ادامه، SSL دامنه را فعال کنید. این راه‌انداز هیچ جدول موجودی را حذف نمی‌کند.</div>
<?php foreach ($errors as $error): ?><div class="error"><?= h($error) ?></div><?php endforeach; ?>
<form method="post" autocomplete="off">
<input type="hidden" name="_token" value="<?= h((string) $_SESSION['nexora_install_csrf']) ?>">
<h3>اتصال MySQL</h3><div class="grid">
<div><label>Database Host</label><input name="db_host" value="<?= h((string) ($_POST['db_host'] ?? 'localhost')) ?>" required></div>
<div><label>Database Port</label><input name="db_port" value="<?= h((string) ($_POST['db_port'] ?? '3306')) ?>" required></div>
<div><label>Database Name</label><input name="db_name" value="<?= h((string) ($_POST['db_name'] ?? '')) ?>" required></div>
<div><label>Database Username</label><input name="db_user" value="<?= h((string) ($_POST['db_user'] ?? '')) ?>" required></div>
<div style="grid-column:1/-1"><label>Database Password</label><input type="password" name="db_pass" required></div>
</div>
<h3>آدرس سایت و مدیر اصلی</h3><div class="grid">
<div style="grid-column:1/-1"><label>آدرس کامل سایت</label><input name="site_url" placeholder="https://example.com" value="<?= h((string) ($_POST['site_url'] ?? '')) ?>" required></div>
<div><label>نام مدیر</label><input name="admin_name" value="<?= h((string) ($_POST['admin_name'] ?? '')) ?>" required></div>
<div><label>ایمیل مدیر</label><input type="email" name="admin_email" value="<?= h((string) ($_POST['admin_email'] ?? '')) ?>" required></div>
<div style="grid-column:1/-1"><label>رمز عبور مدیر (حداقل ۱۲ کاراکتر)</label><input type="password" name="admin_password" minlength="12" required></div>
</div>
<button type="submit">بررسی و نصب NEXORA GLOBAL</button>
</form>
<?php endif; ?>
</section></main></body></html>
