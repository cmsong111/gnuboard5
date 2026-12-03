<?php
require_once __DIR__ . '/../../common.php';

if (!function_exists('g5_oidc_require')) {
    http_response_code(404);
    exit;
}
