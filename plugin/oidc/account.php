<?php
require_once __DIR__ . '/_common.php';

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
g5_oidc_require($isPost ? 'POST' : 'GET');
if (!$is_member || !g5_oidc_member_allowed($member)) {
    g5_oidc_fail(403, '계정 관리에는 그누보드 로그인이 필요합니다.');
}

$accountUrl = g5_oidc_url('account');
$memberNo = (int) $member['mb_no'];
try {
    $provider = new G5OidcProvider();
    $identity = g5_oidc_find_identity($provider->issuer, $memberNo);

    if ($isPost) {
        check_token(600);
        $password = isset($_POST['password']) && is_string($_POST['password']) ? trim($_POST['password']) : '';
        if ($password === '' || !login_password_check($member, $password, $member['mb_password'])) {
            g5_oidc_fail(403, '그누보드 비밀번호를 확인해 주세요.', $accountUrl);
        }

        $action = filter_input(INPUT_POST, 'action');
        if ($action === 'unlink') {
            unset($_SESSION['ss_g5_oidc_flow']);
            if (!g5_oidc_unbind($memberNo, $provider->issuer)) {
                throw new RuntimeException('OIDC identity could not be removed');
            }
            goto_url($accountUrl);
        }
        if ($action === 'link' && !$identity) {
            g5_oidc_start($provider, $memberNo, '');
        }
        g5_oidc_fail(409, '계정 연결 상태가 변경되었습니다. 새로고침해 주세요.', $accountUrl);
    }
} catch (RuntimeException $error) {
    error_log('[gnuboard OIDC] ' . $error->getMessage());
    g5_oidc_fail(503, '계정 연결을 처리할 수 없습니다. 관리자에게 OIDC 설정과 DB 업그레이드를 확인해 달라고 요청해 주세요.', G5_URL);
}

$oidc_settings = g5_oidc_settings();
$provider_name = htmlspecialchars($oidc_settings['display_name'], ENT_QUOTES, 'UTF-8');
$g5['title'] = $provider_name . ' 계정 관리';
include G5_PATH . '/head.sub.php';
?>
<main class="new_win">
    <h1 class="win_tit"><?php echo $g5['title']; ?></h1>
    <div class="new_win_con">
        <p><?php echo $identity ? '외부 계정이 연결되어 있습니다.' : '그누보드 비밀번호를 확인한 후 연결할 외부 계정으로 로그인해 주세요.'; ?></p>
        <form method="post" action="<?php echo htmlspecialchars($accountUrl, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="token" value="<?php echo get_token(); ?>">
            <label for="oidc_password">그누보드 비밀번호</label>
            <input type="password" name="password" id="oidc_password" class="frm_input" autocomplete="current-password" required>
            <button type="submit" class="btn_submit" name="action" value="<?php echo $identity ? 'unlink' : 'link'; ?>">
                <?php echo $identity ? '계정 연결 해제' : '계정 연결'; ?>
            </button>
        </form>
    </div>
</main>
<?php
include G5_PATH . '/tail.sub.php';
