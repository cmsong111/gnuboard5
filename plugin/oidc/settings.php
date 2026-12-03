<?php
if (!defined('_GNUBOARD_')) exit;

function g5_oidc_settings()
{
    global $config;

    $defaults = array(
        'enabled' => false,
        'issuer' => '',
        'client_id' => '',
        'redirect_uri' => rtrim(G5_URL, '/') . '/plugin/oidc/callback.php',
        'post_logout_uri' => rtrim(G5_URL, '/') . '/',
        'discovery_url' => '',
        'secret' => '',
        'display_name' => 'SSO',
        'logo_url' => '',
    );
    $saved = json_decode($config['cf_oidc_settings'] ?? '', true);
    $settings = is_array($saved) ? $saved + $defaults : $defaults;
    $settings['enabled'] = $settings['enabled'] === true && $settings['secret'] !== '';
    $settings['display_name'] = is_string($settings['display_name']) && trim($settings['display_name']) !== ''
        ? $settings['display_name'] : $defaults['display_name'];
    if (!g5_oidc_valid_logo_url($settings['logo_url'])) {
        $settings['logo_url'] = '';
    }
    return $settings;
}

function g5_oidc_valid_logo_url($url)
{
    if ($url === '') {
        return true;
    }
    if (!is_string($url) || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
        return false;
    }
    if ($url[0] === '/') {
        return substr($url, 0, 2) !== '//';
    }
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }
    $parts = parse_url($url);
    return ($parts['scheme'] ?? '') === 'https' && isset($parts['host'])
        && !isset($parts['user']) && !isset($parts['pass']);
}

function g5_oidc_secret_context($settings)
{
    $discovery = $settings['discovery_url'] ?: rtrim($settings['issuer'], '/') . '/.well-known/openid-configuration';
    return $settings['issuer'] . "\0" . $settings['client_id'] . "\0" . $discovery;
}

function g5_oidc_secret_key()
{
    if (!defined('G5_TOKEN_ENCRYPTION_KEY') || !G5_TOKEN_ENCRYPTION_KEY || !extension_loaded('openssl')) {
        throw new RuntimeException('OIDC secret encryption requires the installation token key and OpenSSL');
    }
    return hash_hkdf('sha256', G5_TOKEN_ENCRYPTION_KEY, 32, 'gnuboard oidc client secret');
}

function g5_oidc_encrypt_secret($secret, $settings)
{
    $iv = random_bytes(12);
    $context = g5_oidc_secret_context($settings);
    $ciphertext = openssl_encrypt($secret, 'aes-256-gcm', g5_oidc_secret_key(), OPENSSL_RAW_DATA, $iv, $tag, $context);
    if ($ciphertext === false) {
        throw new RuntimeException('Could not encrypt the OIDC client secret');
    }
    return base64_encode($iv . $tag . $ciphertext);
}

function g5_oidc_client_secret($settings)
{
    if ($settings['secret'] === '') {
        return '';
    }
    $data = base64_decode($settings['secret'], true);
    if ($data === false || strlen($data) <= 28) {
        throw new RuntimeException('Invalid encrypted OIDC client secret');
    }
    $context = g5_oidc_secret_context($settings);
    $secret = openssl_decrypt(substr($data, 28), 'aes-256-gcm', g5_oidc_secret_key(), OPENSSL_RAW_DATA,
        substr($data, 0, 12), substr($data, 12, 16), $context);
    if ($secret === false) {
        throw new RuntimeException('Could not decrypt the OIDC client secret');
    }
    return $secret;
}
