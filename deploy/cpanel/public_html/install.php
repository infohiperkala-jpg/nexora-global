<?php
declare(strict_types=1);

/**
 * NEXORA GLOBAL cPanel public_html installer bridge.
 * Place this file at /home/CPANEL_USER/public_html/install.php.
 * The private application directory must be a sibling named nexora_app.
 */
$installer = dirname(__DIR__) . '/nexora_app/public/install.php';

if (!is_file($installer)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    exit("NEXORA installer not found. Expected private app at ../nexora_app/public/install.php");
}

require $installer;
