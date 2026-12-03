<?php
require_once __DIR__ . '/_common.php';

g5_oidc_require('GET');

$flow = get_session('ss_g5_oidc_flow');
$state = filter_input(INPUT_GET, 'state');
if (!$flow || !$state || !hash_equals($flow['state'], $state)) {
    g5_oidc_fail(400, '유효한 로그인 요청이 없습니다. 로그인을 다시 시작해 주세요.');
}
unset($_SESSION['ss_g5_oidc_flow']);

$destination = $flow['member_no'] ? g5_oidc_url('account') : G5_BBS_URL . '/login.php';
if ($flow['expires'] < time()) {
    g5_oidc_fail(400, '로그인 요청이 만료되었습니다. 처음부터 다시 진행해 주세요.', $destination);
}
if (isset($_GET['error'])) {
    g5_oidc_fail(400, '외부 계정 인증이 완료되지 않았습니다.', $destination);
}

$code = filter_input(INPUT_GET, 'code');
$issuer = filter_input(INPUT_GET, 'iss');
if (!$code || strlen($code) > 4096 || (($flow['expect_iss'] || isset($_GET['iss'])) && $issuer !== $flow['issuer'])) {
    g5_oidc_fail(400, '외부 계정 인증 응답을 확인할 수 없습니다.', $destination);
}

$memberNo = (int) ($member['mb_no'] ?? 0);
if ($flow['member_no'] !== $memberNo || ($memberNo && !g5_oidc_member_allowed($member))) {
    g5_oidc_fail(403, '계정 연결 중 로그인 상태가 바뀌었습니다. 다시 시도해 주세요.', $destination);
}

try {
    $provider = new G5OidcProvider();
    if ($provider->issuer !== $flow['issuer'] || $provider->clientId !== $flow['client_id']) {
        throw new RuntimeException('OIDC provider changed during authorization');
    }
    $metadata = $provider->discover();
    $subject = $provider->verifyCode($metadata, $code, $flow);

    if ($memberNo) {
        if (!g5_oidc_bind($provider->issuer, $subject, $memberNo)) {
            g5_oidc_fail(409, '이 외부 계정 또는 그누보드 회원에 이미 다른 연결이 있습니다.', $destination);
        }
        goto_url($destination);
    }

    $identity = g5_oidc_find_identity($provider->issuer, 0, $subject);
    if (!$identity) {
        g5_oidc_fail(403, '연결된 그누보드 회원이 없습니다. 기존 계정으로 로그인한 후 외부 계정을 연결해 주세요.');
    }
    $mb = sql_fetch("SELECT * FROM {$g5['member_table']} WHERE mb_no = " . (int) $identity['mb_no']);
    if (!g5_oidc_member_allowed($mb)) {
        g5_oidc_fail(403, '이 그누보드 계정으로 로그인할 수 없습니다. 계정 상태를 확인해 주세요.');
    }

    run_event('login_session_before', $mb, false);
    if (!g5_start_member_login_session($mb, true)) {
        throw new RuntimeException('Could not regenerate the member session');
    }
    set_session('ss_g5_oidc_session', array(
        'issuer' => $provider->issuer,
        'client_id' => $provider->clientId,
        'identity_id' => (string) $identity['identity_id'],
        'member_no' => (int) $mb['mb_no'],
        'logout_endpoint' => $metadata['end_session_endpoint'] ?? '',
    ));
    if (function_exists('shop_restore_login_cart')) {
        shop_restore_login_cart($mb, $flow['return_url']);
    }
    run_event('member_login_check', $mb, $flow['return_url'], false);
    goto_url($flow['return_url']);
} catch (RuntimeException $error) {
    error_log('[gnuboard OIDC] ' . $error->getMessage());
    g5_oidc_fail(400, '외부 계정 인증을 처리할 수 없습니다. 처음부터 다시 시도해 주세요.', $destination);
}
