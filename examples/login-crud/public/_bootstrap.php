<?php
declare(strict_types=1);

// Serve this directory directly, or copy its contents into public_html.
// In the second layout, keep PHP_Helper as a sibling of public_html.
define('DEMO_PUBLIC_ROOT', __DIR__);
$privateBootstrap = dirname(__DIR__) . '/bootstrap.php';
if (!is_file($privateBootstrap)) {
    $privateBootstrap = dirname(__DIR__) . '/PHP_Helper/examples/login-crud/bootstrap.php';
}
if (!is_file($privateBootstrap)) {
    http_response_code(503);
    exit('Private application files not found. Check deployment layout.');
}
require_once $privateBootstrap;
