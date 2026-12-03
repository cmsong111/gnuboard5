<?php
if (!defined('_GNUBOARD_')) exit;

// 운영 환경에서는 공급자를 설정했을 때만 로그인과 계정 연결을 노출한다.
if (PHP_VERSION_ID >= 80000) {
    require_once G5_PLUGIN_PATH . '/oidc/oidc.lib.php';

    if (g5_oidc_enabled()) {
        add_replace('social_login_buttons', 'g5_oidc_add_login_button', G5_HOOK_DEFAULT_PRIORITY, 2);
        add_event('member_login_tail', 'g5_oidc_render_login_button', G5_HOOK_DEFAULT_PRIORITY, 1);
        add_event('outlogin_provider_buttons', 'g5_oidc_render_login_button', G5_HOOK_DEFAULT_PRIORITY, 1);
        add_event('register_form_after', 'g5_oidc_account_button', G5_HOOK_DEFAULT_PRIORITY, 1);
        add_replace('member_logout_provider_url', 'g5_oidc_logout_url', G5_HOOK_DEFAULT_PRIORITY, 2);
    }

    if (get_session('ss_g5_oidc_session')) {
        add_event('common_header', 'g5_oidc_check_login_session');
    }

    add_event('member_leave', 'g5_oidc_member_leave', G5_HOOK_DEFAULT_PRIORITY, 1);
    add_event('member_delete_after', 'g5_oidc_member_delete', G5_HOOK_DEFAULT_PRIORITY, 1);
}
