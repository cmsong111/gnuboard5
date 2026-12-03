<?php
if (!defined('_GNUBOARD_')) exit;

require_once __DIR__ . '/provider.php';

function g5_oidc_enabled()
{
    return g5_oidc_settings()['enabled'];
}

function g5_oidc_url($script)
{
    return G5_PLUGIN_URL . '/oidc/' . $script . '.php';
}

function g5_oidc_add_login_button($buttons, $returnUrl)
{
    static $button_rendered = false;
    if ($button_rendered) {
        return $buttons;
    }
    $button_rendered = true;

    $stylesheet = get_versioned_asset_url(G5_PLUGIN_URL . '/oidc/login.css');
    add_stylesheet('<link rel="stylesheet" href="' . htmlspecialchars($stylesheet, ENT_QUOTES, 'UTF-8') . '">', 11);
    $url = G5OidcProvider::appendQuery(g5_oidc_url('login'), array('url' => $returnUrl));
    $settings = g5_oidc_settings();
    $name = htmlspecialchars($settings['display_name'], ENT_QUOTES, 'UTF-8');
    $logo = $settings['logo_url'] === '' ? '<i class="fa fa-key" aria-hidden="true"></i>'
        : '<img src="' . htmlspecialchars($settings['logo_url'], ENT_QUOTES, 'UTF-8') . '" alt="" width="22" height="22" referrerpolicy="no-referrer">';
    return $buttons . '<a class="oidc-login-button" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
        . '<span class="oidc-login-symbol">' . $logo . '</span><span class="oidc-login-label">' . $name . ' 로그인</span></a>';
}

function g5_oidc_render_login_button($returnUrl)
{
    $button = g5_oidc_add_login_button('', $returnUrl);
    if ($button !== '') {
        echo '<div class="oidc-login-option">' . $button . '</div>';
    }
}

function g5_oidc_account_button($mode)
{
    if ($mode === 'u') {
        $settings = g5_oidc_settings();
        $name = htmlspecialchars($settings['display_name'], ENT_QUOTES, 'UTF-8');
        echo '<p class="btn_confirm"><a class="btn btn_02" href="' . htmlspecialchars(g5_oidc_url('account'), ENT_QUOTES, 'UTF-8') . '">' . $name . ' 계정 관리</a></p>';
    }
}

function g5_oidc_fail($status, $message, $destination = '')
{
    http_response_code($status);
    alert($message, $destination ?: G5_BBS_URL . '/login.php');
}

function g5_oidc_require($method)
{
    if (!g5_oidc_enabled()) {
        g5_oidc_fail(404, 'OIDC 로그인이 설정되어 있지 않습니다.');
    }
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        header('Allow: ' . $method);
        g5_oidc_fail(405, '올바른 방법으로 이용해 주십시오.');
    }
    header('Referrer-Policy: no-referrer');
}

function g5_oidc_return_url($url, $provider)
{
    if (!is_string($url) || $url === '') {
        return G5_URL;
    }

    // 로그인 주소에 중첩 인코딩된 경로가 들어오는 경우 실제 이동할 URL을 검사한다.
    $candidate = html_entity_decode($url, ENT_QUOTES, 'UTF-8');
    $origin = G5OidcProvider::origin($provider->redirectUri);
    for ($i = 0; $i < 4; $i++) {
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $candidate) || substr($candidate, 0, 2) === '//') {
            return G5_URL;
        }
        if (substr($candidate, 0, 1) === '/') {
            return $origin . $candidate;
        }
        if (preg_match('~^https?://~i', $candidate) && filter_var($candidate, FILTER_VALIDATE_URL)) {
            $parts = parse_url($candidate);
            return !isset($parts['user']) && !isset($parts['pass'])
                && G5OidcProvider::origin($candidate) === $origin ? $candidate : G5_URL;
        }
        $decoded = rawurldecode($candidate);
        if ($decoded === $candidate) {
            break;
        }
        $candidate = $decoded;
    }
    return G5_URL;
}

function g5_oidc_start($provider, $memberNo, $returnUrl)
{
    $metadata = $provider->discover();
    $flow = array(
        'issuer' => $provider->issuer,
        'client_id' => $provider->clientId,
        'state' => bin2hex(random_bytes(32)),
        'nonce' => bin2hex(random_bytes(32)),
        'verifier' => bin2hex(random_bytes(32)),
        'expires' => time() + 600,
        'member_no' => $memberNo,
        'return_url' => g5_oidc_return_url($returnUrl, $provider),
        'expect_iss' => ($metadata['authorization_response_iss_parameter_supported'] ?? false) === true,
    );
    set_session('ss_g5_oidc_flow', $flow);
    goto_url($provider->authorizationUrl($metadata, $flow));
}

function g5_oidc_find_identity($issuer, $memberNo = 0, $subject = '')
{
    $table = G5_TABLE_PREFIX . 'oidc_identity';
    $issuerHex = bin2hex($issuer);
    $condition = $memberNo ? 'mb_no = ' . (int) $memberNo : "subject = UNHEX('" . bin2hex($subject) . "')";
    $result = sql_query("SELECT identity_id, mb_no FROM `{$table}` WHERE issuer = UNHEX('{$issuerHex}') AND {$condition}", false);
    if (!$result) {
        throw new RuntimeException('OIDC identity lookup failed. Check the database migration');
    }
    return sql_fetch_array($result);
}

function g5_oidc_bind($issuer, $subject, $memberNo)
{
    $table = G5_TABLE_PREFIX . 'oidc_identity';
    $issuerHex = bin2hex($issuer);
    $subjectHex = bin2hex($subject);
    $memberNo = (int) $memberNo;
    if (sql_query("INSERT INTO `{$table}` (issuer, subject, mb_no, linked_at)
                   VALUES (UNHEX('{$issuerHex}'), UNHEX('{$subjectHex}'), {$memberNo}, CURRENT_TIMESTAMP)", false)) {
        return true;
    }

    $identity = g5_oidc_find_identity($issuer, 0, $subject);
    return (int) ($identity['mb_no'] ?? 0) === $memberNo;
}

function g5_oidc_unbind($memberNo, $issuer = '')
{
    $table = G5_TABLE_PREFIX . 'oidc_identity';
    $memberNo = (int) $memberNo;
    $where = $issuer === '' ? '' : " AND issuer = UNHEX('" . bin2hex($issuer) . "')";
    return sql_query("DELETE FROM `{$table}` WHERE mb_no = {$memberNo}{$where}", false);
}

function g5_oidc_member_leave($member)
{
    if (!empty($member['mb_no'])) {
        g5_oidc_unbind($member['mb_no']);
    }
}

function g5_oidc_member_delete($memberId)
{
    g5_oidc_member_leave(get_member($memberId, 'mb_no'));
}

function g5_oidc_member_allowed($member)
{
    $today = date('Ymd', G5_SERVER_TIME);
    return !empty($member['mb_no']) && !empty($member['mb_password'])
        && (empty($member['mb_intercept_date']) || $member['mb_intercept_date'] > $today)
        && (empty($member['mb_leave_date']) || $member['mb_leave_date'] > $today)
        && (!is_use_email_certify() || preg_match('/[1-9]/', $member['mb_email_certify']));
}

function g5_oidc_logout_url($url, $member)
{
    $session = get_session('ss_g5_oidc_session');
    if (!$session || (int) ($member['mb_no'] ?? 0) !== $session['member_no']) {
        return $url;
    }
    try {
        $provider = new G5OidcProvider();
        if ($session['issuer'] === $provider->issuer && $session['client_id'] === $provider->clientId) {
            return $provider->logoutUrl($session['logout_endpoint']) ?: $url;
        }
    } catch (RuntimeException $error) {
        error_log('[gnuboard OIDC] ' . $error->getMessage());
    }
    return $url;
}

function g5_oidc_check_login_session()
{
    global $member;

    $session = get_session('ss_g5_oidc_session');
    if ((int) ($member['mb_no'] ?? 0) !== $session['member_no']) {
        unset($_SESSION['ss_g5_oidc_session']);
        return;
    }

    try {
        $settings = g5_oidc_settings();
        if ($settings['enabled'] && $settings['issuer'] === $session['issuer']
            && $settings['client_id'] === $session['client_id'] && g5_oidc_member_allowed($member)) {
            $identity = g5_oidc_find_identity($session['issuer'], $session['member_no']);
            if (isset($identity['identity_id']) && (string) $identity['identity_id'] === $session['identity_id']) {
                return;
            }
        }
    } catch (RuntimeException $error) {
        error_log('[gnuboard OIDC] ' . $error->getMessage());
    }

    unset($_SESSION['ss_g5_oidc_session'], $_SESSION['ss_mb_id'], $_SESSION['ss_mb_key'], $_SESSION['ss_mb_token_key']);
    goto_url(G5_BBS_URL . '/login.php');
}
