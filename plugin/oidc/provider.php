<?php
if (!defined('_GNUBOARD_')) exit;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;

require_once __DIR__ . '/settings.php';

final class G5OidcProvider
{
    public $issuer;
    public $clientId;
    public $redirectUri;
    private $clientSecret;
    private $discoveryUrl;
    private $postLogoutUri;
    private $allowDevHttp;

    public function __construct($settings = null)
    {
        $settings = $settings ?? g5_oidc_settings();
        $this->allowDevHttp = getenv('G5_OIDC_ALLOW_HTTP_DEV') === '1';
        $this->issuer = $this->validateUrl($settings['issuer']);
        $this->clientId = $settings['client_id'];
        $this->clientSecret = g5_oidc_client_secret($settings);
        $this->redirectUri = $this->validateUrl($settings['redirect_uri']);
        $this->discoveryUrl = $this->validateUrl($settings['discovery_url']
            ?: rtrim($this->issuer, '/') . '/.well-known/openid-configuration', true);
        $this->postLogoutUri = $settings['post_logout_uri'];
        if ($this->postLogoutUri && self::origin($this->validateUrl($this->postLogoutUri)) !== self::origin($this->redirectUri)) {
            throw new RuntimeException('Logout redirect has a different origin from the callback');
        }
        if (!$this->clientId || !$this->clientSecret || strlen($this->issuer) > 255 || parse_url($this->issuer, PHP_URL_QUERY) !== null) {
            throw new RuntimeException('Invalid OpenID Connect client configuration');
        }
    }

    public static function origin($url)
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        return $scheme . '://' . strtolower($parts['host']) . ':' . $port;
    }

    private function validateUrl($url, $backchannel = false)
    {
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)
            || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            throw new RuntimeException('Invalid OpenID Connect URL');
        }
        $parts = parse_url($url);
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            throw new RuntimeException('Invalid OpenID Connect URL components');
        }
        if ($parts['scheme'] === 'https') {
            return $url;
        }
        $local = in_array($parts['host'], array('127.0.0.1', 'localhost', '[::1]'), true);
        $compose = $backchannel && $parts['host'] === 'keycloak' && ($parts['port'] ?? null) === 8080;
        if ($this->allowDevHttp && $parts['scheme'] === 'http' && ($local || $compose)) {
            return $url;
        }
        throw new RuntimeException('OpenID Connect URLs require HTTPS');
    }

    private function requestJson($url, $form = null)
    {
        $this->validateUrl($url, true);
        if (!function_exists('curl_init')) {
            throw new RuntimeException('The cURL PHP extension is required');
        }

        $body = '';
        $curl = curl_init($url);
        curl_setopt_array($curl, array(
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => array('Accept: application/json'),
            CURLOPT_WRITEFUNCTION => static function ($curl, $chunk) use (&$body) {
                if (strlen($body) + strlen($chunk) > 262144) {
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ));
        g5_curl_tls_verify($curl);
        if ($form !== null) {
            $credentials = base64_encode(urlencode($this->clientId) . ':' . urlencode($this->clientSecret));
            curl_setopt_array($curl, array(
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query($form, '', '&'),
                CURLOPT_HTTPHEADER => array(
                    'Accept: application/json',
                    'Content-Type: application/x-www-form-urlencoded',
                    'Authorization: Basic ' . $credentials,
                ),
            ));
        }

        $success = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        if (!$success || $status !== 200) {
            throw new RuntimeException('OpenID Connect endpoint request failed (HTTP ' . $status . ')');
        }
        $decoded = json_decode($body, true, 32);
        if (!is_array($decoded)) {
            throw new RuntimeException('Invalid OpenID Connect endpoint response');
        }
        return $decoded;
    }

    public function discover()
    {
        $metadata = $this->requestJson($this->discoveryUrl);
        if (($metadata['issuer'] ?? null) !== $this->issuer
            || !in_array('RS256', (array) ($metadata['id_token_signing_alg_values_supported'] ?? array()), true)
            || !in_array('S256', (array) ($metadata['code_challenge_methods_supported'] ?? array()), true)
            || !in_array('client_secret_basic', (array) ($metadata['token_endpoint_auth_methods_supported'] ?? array('client_secret_basic')), true)) {
            throw new RuntimeException('OpenID Connect discovery metadata does not match the configured client');
        }
        $this->validateUrl($metadata['authorization_endpoint'] ?? null);
        $this->validateUrl($metadata['token_endpoint'] ?? null, true);
        $this->validateUrl($metadata['jwks_uri'] ?? null, true);
        return $metadata;
    }

    public static function appendQuery($url, $parameters)
    {
        return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }

    public function authorizationUrl($metadata, $flow)
    {
        $parameters = array(
            'response_type' => 'code',
            'response_mode' => 'query',
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'scope' => 'openid',
            'state' => $flow['state'],
            'nonce' => $flow['nonce'],
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $flow['verifier'], true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        );
        if ($flow['member_no']) {
            $parameters['prompt'] = 'login';
        }
        return self::appendQuery($metadata['authorization_endpoint'], $parameters);
    }

    public function verifyCode($metadata, $code, $flow)
    {
        $autoload = getenv('G5_OIDC_AUTOLOAD') ?: __DIR__ . '/vendor/autoload.php';
        if (!is_readable($autoload)) {
            throw new RuntimeException('OpenID Connect Composer dependencies are missing');
        }
        require_once $autoload;

        $response = $this->requestJson($metadata['token_endpoint'], array(
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri,
            'code_verifier' => $flow['verifier'],
        ));
        if (!isset($response['id_token']) || !is_string($response['id_token'])) {
            throw new RuntimeException('The token endpoint did not return an ID token');
        }

        $jwks = $this->requestJson($metadata['jwks_uri']);
        return $this->verifyIdToken($response['id_token'], $jwks, $flow['nonce']);
    }

    public function verifyIdToken($idToken, $jwks, $nonce)
    {
        $keys = array();
        foreach ((array) ($jwks['keys'] ?? array()) as $key) {
            if (($key['kty'] ?? null) === 'RSA' && ($key['alg'] ?? 'RS256') === 'RS256'
                && ($key['use'] ?? 'sig') === 'sig' && in_array('verify', (array) ($key['key_ops'] ?? array('verify')), true)) {
                $keys[] = $key;
            }
        }

        try {
            $claims = JWT::decode($idToken, JWK::parseKeySet(array('keys' => $keys), 'RS256'));
        } catch (Throwable $error) {
            throw new RuntimeException('ID token signature or validity check failed');
        }

        if (($claims->iss ?? null) !== $this->issuer || (array) ($claims->aud ?? array()) !== array($this->clientId)
            || (property_exists($claims, 'azp') && $claims->azp !== $this->clientId)
            || !is_int($claims->exp ?? null) || !is_int($claims->iat ?? null)
            || $claims->iat > time() || $claims->iat >= $claims->exp || $claims->exp <= time()
            || !is_string($claims->nonce ?? null) || !hash_equals($nonce, $claims->nonce)
            || !is_string($claims->sub ?? null) || !preg_match('/\A[\x21-\x7e]{1,255}\z/', $claims->sub)) {
            throw new RuntimeException('Invalid OpenID Connect ID token claims');
        }
        return $claims->sub;
    }

    public function logoutUrl($endpoint)
    {
        if (!$endpoint) {
            return '';
        }
        $parameters = array('client_id' => $this->clientId);
        if ($this->postLogoutUri) {
            $parameters['post_logout_redirect_uri'] = $this->postLogoutUri;
        }
        return self::appendQuery($this->validateUrl($endpoint), $parameters);
    }
}
