<?php
if (!defined('_GNUBOARD_')) exit; // 개별 페이지 접근 불가

$social_login_enabled = !empty($config['cf_social_login_use']);
$additional_login_buttons = run_replace('social_login_buttons', '', $login_url ?? $outlogin_url ?? $urlencode ?? '');
if (!$social_login_enabled && $additional_login_buttons === '') {
    return;
}

$social_pop_once = false;

$self_url = G5_BBS_URL."/login.php";

//새창을 사용한다면
if( G5_SOCIAL_USE_POPUP ) {
    $self_url = G5_SOCIAL_LOGIN_URL.'/popup.php';
}

add_stylesheet('<link rel="stylesheet" href="'.get_social_skin_url().'/style.css">', 10);
?>

<div class="login-sns sns-wrap-32 sns-wrap-over" id="sns_login">
    <h3><?php echo $social_login_enabled ? '소셜계정으로 로그인' : '외부 계정으로 로그인'; ?></h3>
    <div class="sns-wrap">
        <?php if ($social_login_enabled && social_service_check('naver')) { ?>
        <a href="<?php echo $self_url;?>?provider=naver&amp;url=<?php echo $urlencode;?>" class="sns-icon social_link sns-naver" title="네이버">
            <span class="ico"></span>
            <span class="txt">네이버<i> 로그인</i></span>
        </a>
        <?php }     //end if ?>
        <?php if ($social_login_enabled && social_service_check('kakao')) { ?>
        <a href="<?php echo $self_url;?>?provider=kakao&amp;url=<?php echo $urlencode;?>" class="sns-icon social_link sns-kakao" title="카카오">
            <span class="ico"></span>
            <span class="txt">카카오<i> 로그인</i></span>
        </a>
        <?php }     //end if ?>
        <?php if ($social_login_enabled && social_service_check('facebook')) { ?>
        <a href="<?php echo $self_url;?>?provider=facebook&amp;url=<?php echo $urlencode;?>" class="sns-icon social_link sns-facebook" title="페이스북">
            <span class="ico"></span>
            <span class="txt">페이스북<i> 로그인</i></span>
        </a>
        <?php }     //end if ?>
        <?php if ($social_login_enabled && social_service_check('google')) { ?>
        <a href="<?php echo $self_url;?>?provider=google&amp;url=<?php echo $urlencode;?>" class="sns-icon social_link sns-google" title="구글">
            <span class="ico"></span>
            <span class="txt">구글<i> 로그인</i></span>
        </a>
        <?php }     //end if ?>
        <?php if ($social_login_enabled && social_service_check('twitter')) { ?>
        <a href="<?php echo $self_url;?>?provider=twitter&amp;url=<?php echo $urlencode;?>" class="sns-icon social_link sns-twitter" title="트위터">
            <span class="ico"></span>
            <span class="txt">트위터+<i> 로그인</i></span>
        </a>
        <?php }     //end if ?>
        <?php if ($social_login_enabled && social_service_check('payco')) { ?>
        <a href="<?php echo $self_url;?>?provider=payco&amp;url=<?php echo $urlencode;?>" class="sns-icon social_link sns-payco" title="페이코">
            <span class="ico"></span>
            <span class="txt">페이코<i> 로그인</i></span>
        </a>
        <?php }     //end if ?>

        <?php echo $additional_login_buttons; ?>

        <?php if ($social_login_enabled && G5_SOCIAL_USE_POPUP && !$social_pop_once) {
        $social_pop_once = true;
        ?>
        <script>
            jQuery(function($){
                $(".sns-wrap").on("click", "a.social_link", function(e){
                    e.preventDefault();

                    var pop_url = $(this).attr("href");
                    var newWin = window.open(
                        pop_url, 
                        "social_sing_on", 
                        "location=0,status=0,scrollbars=1,width=600,height=500"
                    );

                    if(!newWin || newWin.closed || typeof newWin.closed=='undefined')
                         alert('브라우저에서 팝업이 차단되어 있습니다. 팝업 활성화 후 다시 시도해 주세요.');

                    return false;
                });
            });
        </script>
        <?php } ?>

    </div>
</div>
