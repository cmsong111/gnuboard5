<?php
if (PHP_SAPI !== 'cli') exit;

use Firebase\JWT\JWT;

define('_GNUBOARD_', true);
define('G5_URL', 'https://board.example.test');
define('G5_TOKEN_ENCRYPTION_KEY', 'oidc-test-installation-key');
require __DIR__ . '/../plugin/oidc/oidc.lib.php';
require getenv('G5_OIDC_AUTOLOAD') ?: __DIR__ . '/../plugin/oidc/vendor/autoload.php';

function oidc_assert($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

putenv('G5_OIDC_ISSUER=https://ignored.example.test');
putenv('G5_OIDC_CLIENT_ID=ignored');
putenv('G5_OIDC_CLIENT_SECRET=ignored');
putenv('G5_OIDC_ALLOW_HTTP_DEV');
oidc_assert(!g5_oidc_enabled(), 'OIDC must remain disabled until configured in the administrator page');
$settings = array_replace(g5_oidc_settings(), array(
    'enabled' => true,
    'issuer' => 'https://sso.example.test/realms/company',
    'client_id' => 'gnuboard',
));
$config['cf_oidc_settings'] = json_encode($settings);
oidc_assert(!g5_oidc_enabled(), 'OIDC settings without a saved secret must remain disabled');
oidc_assert(g5_oidc_client_secret($settings) === '', 'An environment secret must not fill an empty administrator setting');
$settings['secret'] = g5_oidc_encrypt_secret('override-secret', $settings);
$config['cf_oidc_settings'] = json_encode($settings);
oidc_assert(g5_oidc_enabled(), 'OIDC must be enabled after valid administrator settings are saved');
oidc_assert(g5_oidc_settings()['display_name'] === 'SSO', 'OIDC must have a provider-neutral default display name');

foreach (array('', '/img/sso.png', 'https://assets.example.test/sso.png') as $logo) {
    oidc_assert(g5_oidc_valid_logo_url($logo), 'A local path or HTTPS logo URL must be accepted');
}
foreach (array('//assets.example.test/sso.png', '/\\assets.example.test/sso.png', 'http://assets.example.test/sso.png', 'data:image/png;base64,AAAA', 'https://user@assets.example.test/sso.png') as $logo) {
    oidc_assert(!g5_oidc_valid_logo_url($logo), 'An invalid or ambiguous logo URL must be rejected');
}

$provider = new G5OidcProvider();
$privateKey = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA));
$rsa = openssl_pkey_get_details($privateKey)['rsa'];
$keys = array('keys' => array(array(
    'kid' => 'test-signing-key', 'alg' => 'RS256', 'kty' => 'RSA', 'use' => 'sig',
    'n' => JWT::urlsafeB64Encode($rsa['n']), 'e' => JWT::urlsafeB64Encode($rsa['e']),
)));
$nonce = bin2hex(random_bytes(32));
$claims = array(
    'iss' => $provider->issuer, 'aud' => array('gnuboard'), 'azp' => 'gnuboard',
    'iat' => time() - 5, 'exp' => time() + 60, 'nonce' => $nonce, 'sub' => 'company-user-123',
);
$token = JWT::encode($claims, $privateKey, 'RS256', 'test-signing-key');
oidc_assert($provider->verifyIdToken($token, $keys, $nonce) === 'company-user-123', 'A valid ID token must return its subject');

foreach (array(
    'iss' => 'https://sso.example.test/realms/other',
    'aud' => array('gnuboard', 'untrusted-audience'),
    'azp' => 'other-client',
    'exp' => time() - 1,
    'iat' => time() + 1,
    'nonce' => 'different-nonce',
    'sub' => str_repeat('a', 256),
) as $name => $value) {
    $invalid = JWT::encode(array_replace($claims, array($name => $value)), $privateKey, 'RS256', 'test-signing-key');
    try {
        $provider->verifyIdToken($invalid, $keys, $nonce);
    } catch (RuntimeException $error) {
        continue;
    }
    throw new RuntimeException('Invalid ID token accepted for claim ' . $name);
}

$otherKey = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA));
$invalid = JWT::encode($claims, $otherKey, 'RS256', 'test-signing-key');
try {
    $provider->verifyIdToken($invalid, $keys, $nonce);
    $rejected = false;
} catch (RuntimeException $error) {
    $rejected = true;
}
oidc_assert($rejected, 'An ID token signed with a different key must be rejected');

$target = G5_URL . '/bbs/board.php?bo_table=free';
oidc_assert(g5_oidc_return_url(rawurlencode($target), $provider) === $target, 'The original board destination should be preserved');
foreach (array('//other.example.test', '%252f%252fother.example.test', 'https://board.example.test:444/', 'https://user@board.example.test/') as $url) {
    oidc_assert(g5_oidc_return_url($url, $provider) === G5_URL, 'An untrusted destination must return to the board homepage');
}

$settings = g5_oidc_settings();
oidc_assert(g5_oidc_client_secret($settings) === 'override-secret', 'An encrypted administrator secret must round-trip');
$branded = array_replace($settings, array('display_name' => '사내 로그인', 'logo_url' => '/img/sso.png'));
oidc_assert(g5_oidc_client_secret($branded) === 'override-secret', 'Branding changes must preserve the saved OIDC secret');
oidc_assert($settings['secret'] !== g5_oidc_encrypt_secret('override-secret', $settings), 'Secret encryption must use a fresh nonce');
try {
    g5_oidc_client_secret(array_replace($settings, array('client_id' => 'other')));
    $rejected = false;
} catch (RuntimeException $error) {
    $rejected = true;
}
oidc_assert($rejected, 'An encrypted client secret must be bound to the provider configuration');
$config['cf_oidc_settings'] = json_encode(array_replace($settings, array('enabled' => false)));
oidc_assert(!g5_oidc_enabled(), 'Administrator disable must turn off OIDC');

echo "OIDC token, return URL and administrator settings tests passed\n";
