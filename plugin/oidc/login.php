<?php
require_once __DIR__ . '/_common.php';

g5_oidc_require('GET');

try {
    $provider = new G5OidcProvider();
    $returnUrl = filter_input(INPUT_GET, 'url');
    if ($is_member) {
        goto_url(g5_oidc_return_url($returnUrl, $provider));
    }
    g5_oidc_start($provider, 0, $returnUrl);
} catch (RuntimeException $error) {
    error_log('[gnuboard OIDC] ' . $error->getMessage());
    g5_oidc_fail(503, '외부 계정 로그인에 연결할 수 없습니다. 잠시 뒤 다시 시도해 주세요.');
}
