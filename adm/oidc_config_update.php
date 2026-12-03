<?php
$sub_menu = '100100';
require_once './_common.php';

check_demo();
auth_check_menu($auth, $sub_menu, 'w');

if ($is_admin !== 'super' || !function_exists('g5_oidc_settings')) {
    http_response_code(403);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

$oidc_config_url = G5_ADMIN_URL . '/config_form.php#anc_cf_oidc';
$post_token = filter_input(INPUT_POST, 'token');
$session_token = get_session('ss_admin_token');
if (!$session_token || !is_string($post_token) || !hash_equals($session_token, $post_token)) {
    alert('올바른 방법으로 이용해 주십시오.', $oidc_config_url);
}
$_REQUEST['token'] = $post_token;
check_admin_token();

if (!array_key_exists('cf_oidc_settings', $config)) {
    alert('OIDC 설정 DB 업그레이드가 필요합니다.', G5_ADMIN_URL . '/dbupgrade.php');
}
$previous = $config['cf_oidc_settings'];
$revision = filter_input(INPUT_POST, 'revision');
if (!is_string($revision) || !hash_equals(hash('sha256', (string) $previous), $revision)) {
    alert('OIDC 설정이 변경되었습니다. 최신 설정을 확인해 주세요.', $oidc_config_url);
}

$settings = g5_oidc_settings();
$action = filter_input(INPUT_POST, 'oidc_action');
switch ($action) {
    case 'save':
        $candidate = array('enabled' => true, 'secret' => '');
        foreach (array('issuer' => 255, 'client_id' => 255, 'redirect_uri' => 2048, 'post_logout_uri' => 2048, 'discovery_url' => 2048) as $field => $limit) {
            $value = filter_input(INPUT_POST, $field);
            if (!is_string($value) || strlen($value) > $limit || preg_match('/[\x00-\x1f\x7f]/', $value)) {
                alert('OIDC 설정값을 확인해 주세요.', $oidc_config_url);
            }
            $candidate[$field] = trim($value);
        }
        $display_name = filter_input(INPUT_POST, 'display_name') ?? $settings['display_name'];
        $logo_url = filter_input(INPUT_POST, 'logo_url') ?? $settings['logo_url'];
        if (!is_string($display_name) || !preg_match('/\A[^\p{C}<>]{0,48}\z/u', $display_name)) {
            alert('표시 이름은 48자 이하의 한 줄 텍스트로 입력해 주세요.', $oidc_config_url);
        }
        if (!is_string($logo_url) || !g5_oidc_valid_logo_url(trim($logo_url))) {
            alert('로고는 사이트 내 이미지 경로나 HTTPS 이미지 URL로 입력해 주세요.', $oidc_config_url);
        }
        $candidate['display_name'] = trim($display_name);
        $candidate['logo_url'] = trim($logo_url);

        $secret = filter_input(INPUT_POST, 'client_secret');
        if (!is_string($secret) || strlen($secret) > 4096 || preg_match('/[\x00-\x1f\x7f]/', $secret)) {
            alert('클라이언트 시크릿을 확인해 주세요.', $oidc_config_url);
        }

        if (g5_oidc_secret_context($candidate) === g5_oidc_secret_context($settings)) {
            $candidate['secret'] = $settings['secret'];
        }
        try {
            if ($secret !== '') {
                $candidate['secret'] = g5_oidc_encrypt_secret($secret, $candidate);
            } elseif ($candidate['secret'] === '') {
                alert('이 OIDC 공급자 설정에 사용할 클라이언트 시크릿을 입력해 주세요.', $oidc_config_url);
            }
            new G5OidcProvider($candidate);
        } catch (RuntimeException $error) {
            error_log('[gnuboard OIDC settings] ' . $error->getMessage());
            alert('OIDC URL과 클라이언트 설정을 확인해 주세요. 시크릿을 저장하려면 OpenSSL과 설치 토큰 키가 필요합니다.', $oidc_config_url);
        }
        $settings = $candidate;
        break;
    case 'disable':
        $settings['enabled'] = false;
        break;
    default:
        alert('올바른 방법으로 이용해 주십시오.', $oidc_config_url);
}

$encoded = json_encode($settings, JSON_UNESCAPED_SLASHES);
if ($encoded === false) {
    alert('OIDC 설정값을 저장할 수 없습니다.', $oidc_config_url);
}
if ($encoded !== $previous) {
    $value = "UNHEX('" . bin2hex($encoded) . "')";
    $expected = $previous === null ? 'NULL' : "UNHEX('" . bin2hex($previous) . "')";
    if (!sql_query("UPDATE {$g5['config_table']} SET cf_oidc_settings = {$value} WHERE BINARY cf_oidc_settings <=> {$expected}", false)
        || get_sql_affected_rows() !== 1) {
        alert('OIDC 설정을 저장하지 못했습니다. 최신 설정을 확인해 주세요.', $oidc_config_url);
    }
}

goto_url($oidc_config_url);
