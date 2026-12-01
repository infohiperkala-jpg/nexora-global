<?php

declare(strict_types=1);

/**
 * cPanel public_html bridge.
 * Keep the Laravel application in the sibling directory ../nexora_app.
 */
$applicationIndex = dirname(__DIR__).'/nexora_app/public/index.php';

if (! is_file($applicationIndex)) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    exit("NEXORA application not found. Expected ../nexora_app/public/index.php");
}

require $applicationIndex;
