<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/app.php';

$provider = inputString($_GET, 'provider');
$intent = inputString($_GET, 'intent');
if (!in_array($provider, ['google', 'facebook', 'x'], true)) {
    http_response_code(404);
    exit('Social provider not found.');
}
if ($intent !== 'link') {
    $intent = 'login';
}

$config = socialProviderConfig($provider);
$baseUrl = appBaseUrl();
if ($config === null || $baseUrl === null) {
    setFlash('error', 'This social sign-in option is not configured yet.');
    redirect('../login.php');
}

$customer = customerRecord();
if ($intent === 'link' && $customer === null) {
    setFlash('error', 'Sign in to your Auraliya account before connecting a social account.');
    redirect('../login.php');
}
if ($intent === 'login' && $customer !== null) {
    setFlash('error', 'You are already signed in. Connect social accounts from your account settings.');
    redirect('../account.php');
}

$state = bin2hex(random_bytes(32));
$verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
$challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
$callbackUrl = $baseUrl . '/auth/callback.php?provider=' . rawurlencode($provider);
$_SESSION['social_oauth'] = [
    'provider' => $provider,
    'intent' => $intent,
    'customer_id' => $customer === null ? null : (int) $customer['id'],
    'state' => $state,
    'verifier' => $verifier,
    'created_at' => time(),
    'callback_url' => $callbackUrl,
];

if ($provider === 'google') {
    $authorizationUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id' => $config['client_id'],
        'redirect_uri' => $callbackUrl,
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'state' => $state,
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
    ], '', '&', PHP_QUERY_RFC3986);
} elseif ($provider === 'facebook') {
    $authorizationUrl = 'https://www.facebook.com/v23.0/dialog/oauth?' . http_build_query([
        'client_id' => $config['client_id'],
        'redirect_uri' => $callbackUrl,
        'response_type' => 'code',
        'scope' => 'email,public_profile',
        'state' => $state,
    ], '', '&', PHP_QUERY_RFC3986);
} else {
    $authorizationUrl = 'https://x.com/i/oauth2/authorize?' . http_build_query([
        'client_id' => $config['client_id'],
        'redirect_uri' => $callbackUrl,
        'response_type' => 'code',
        'scope' => 'users.read tweet.read',
        'state' => $state,
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
    ], '', '&', PHP_QUERY_RFC3986);
}

header('Location: ' . $authorizationUrl, true, 302);
exit;
