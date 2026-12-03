<?php
if (!defined('G5_IS_ADMIN') || $is_admin !== 'super') exit;

$oidc_settings = g5_oidc_settings();
?>
<section id="anc_cf_oidc">
    <h3>OIDC</h3>
    <?php if (!array_key_exists('cf_oidc_settings', $config)) { ?>
        <p class="local_desc01 local_desc">설정을 저장하려면 <a href="<?php echo G5_ADMIN_URL; ?>/dbupgrade.php">DB 업그레이드</a>에서 OIDC 설정 마이그레이션을 적용해 주세요.</p>
    <?php } else { ?>
        <?php
        $oidc_fields = array(
            'display_name' => array('표시 이름', '로그인 버튼과 계정 관리에 표시할 이름입니다. 비워 두면 SSO로 표시합니다.', 48),
            'logo_url' => array('로고 URL', '사이트의 /img/company-sso.png 같은 경로나 HTTPS 이미지 URL을 입력합니다. 비워 두면 기본 아이콘을 표시합니다.', 2048),
            'issuer' => array('발급자 URL', '예를 들어 https://sso.company.example/realms/company 형식입니다.', 255),
            'client_id' => array('클라이언트 ID', 'OIDC 공급자에 등록한 클라이언트의 ID입니다.', 255),
            'redirect_uri' => array('콜백 URL', '이 주소를 OIDC 공급자의 로그인 리디렉션 URI 목록에 등록합니다.', 2048),
            'post_logout_uri' => array('로그아웃 후 복귀 URL', '사용하는 경우 OIDC 공급자의 로그아웃 후 리디렉션 URI 목록에도 등록합니다.', 2048),
            'discovery_url' => array('Discovery URL', '비워 두면 발급자의 표준 Discovery URL을 사용합니다.', 2048),
        );
        $oidc_has_secret = $oidc_settings['secret'] !== '';
        ?>
        <div>
            <p class="local_desc01 local_desc">현재 상태 <strong><?php echo $oidc_settings['enabled'] ? '사용 중' : '사용 안 함'; ?></strong></p>
            <div class="tbl_frm01 tbl_wrap">
                <table>
                    <caption>OIDC 설정</caption>
                    <tbody>
                        <?php foreach ($oidc_fields as $field => list($label, $help, $length)) { ?>
                            <tr>
                                <th scope="row"><label for="oidc_<?php echo $field; ?>"><?php echo $label; ?></label></th>
                                <td>
                                    <?php echo help($help); ?>
                                    <input form="foidcconfig" type="text" name="<?php echo $field; ?>" id="oidc_<?php echo $field; ?>" value="<?php echo htmlspecialchars($oidc_settings[$field], ENT_QUOTES, 'UTF-8'); ?>" maxlength="<?php echo $length; ?>" size="65" class="frm_input" autocomplete="off">
                                </td>
                            </tr>
                        <?php } ?>
                        <tr>
                            <th scope="row"><label for="oidc_client_secret">클라이언트 시크릿</label></th>
                            <td>
                                <?php echo help($oidc_has_secret ? '시크릿이 설정되어 있습니다. 발급자, 클라이언트 ID, Discovery URL이 같으면 빈칸으로 두어 기존 시크릿을 유지할 수 있습니다.' : 'OIDC 공급자가 발급한 클라이언트 시크릿을 입력합니다.'); ?>
                                <input form="foidcconfig" type="password" name="client_secret" id="oidc_client_secret" maxlength="4096" size="65" class="frm_input" autocomplete="new-password">
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="btn_confirm">
                <button form="foidcconfig" type="submit" class="btn_submit btn" name="oidc_action" value="save">OIDC 설정 저장</button>
                <?php if ($oidc_settings['enabled']) { ?>
                    <button form="foidcconfig" type="submit" class="btn btn_02" name="oidc_action" value="disable">OIDC 사용 중지</button>
                <?php } ?>
            </div>
        </div>
    <?php } ?>
</section>
