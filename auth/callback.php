<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/app.php';

function socialProviderRequest(string $method, string $url, array $fields = [], array $headers = []): array
{
    if ($method === 'GET' && $fields !== []) {
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($fields, '', '&', PHP_QUERY_RFC3986);
    }
    $requestHeaders = array_merge(['Accept: application/json'], $headers);
    $options = [
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $requestHeaders),
            'timeout' => 12,
            'ignore_errors' => true,
            'follow_location' => 0,
            'max_redirects' => 0,
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ];
    if ($method === 'POST') {
        $options['http']['header'] .= "\r\nContent-Type: application/x-www-form-urlencoded";
        $options['http']['content'] = http_build_query($fields, '', '&', PHP_QUERY_RFC3986);
    }

    $context = stream_context_create($options);
    set_error_handler(static function (int $severity, string $message): never {
        throw new RuntimeException('The identity provider request failed: ' . $message);
    });
    try {
        $response = file_get_contents($url, false, $context);
    } finally {
        restore_error_handler();
    }
    if (!is_string($response)) {
        throw new RuntimeException('The identity provider returned no response.');
    }
    $statusLine = $http_response_header[0] ?? '';
    if (preg_match('/\s([0-9]{3})\s/', $statusLine, $matches) !== 1
        || (int) $matches[1] < 200 || (int) $matches[1] >= 300) {
        throw new RuntimeException('The identity provider rejected the sign-in request.');
    }
    try {
        $decoded = json_decode($response, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        throw new RuntimeException('The identity provider returned an unreadable response.', 0, $exception);
    }
    if (!is_array($decoded)) {
        throw new RuntimeException('The identity provider returned an unreadable response.');
    }
    return $decoded;
}

function socialProviderProfile(string $provider, array $config, string $code, array $oauth): array
{
    $callbackUrl = (string) $oauth['callback_url'];
    if ($provider === 'google') {
        $token = socialProviderRequest('POST', 'https://oauth2.googleapis.com/token', [
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'code' => $code,
            'code_verifier' => $oauth['verifier'],
            'grant_type' => 'authorization_code',
            'redirect_uri' => $callbackUrl,
        ]);
        if (!is_string($token['access_token'] ?? null)) {
            throw new RuntimeException('Google did not return an access token.');
        }
        $profile = socialProviderRequest('GET', 'https://openidconnect.googleapis.com/v1/userinfo', [], [
            'Authorization: Bearer ' . $token['access_token'],
        ]);
        return [
            'subject' => $profile['sub'] ?? null,
            'email' => $profile['email'] ?? null,
            'email_verified' => ($profile['email_verified'] ?? false) === true,
            'name' => $profile['name'] ?? '',
            'given_name' => $profile['given_name'] ?? '',
            'family_name' => $profile['family_name'] ?? '',
        ];
    }

    if ($provider === 'facebook') {
        $token = socialProviderRequest('GET', 'https://graph.facebook.com/v23.0/oauth/access_token', [
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'code' => $code,
            'redirect_uri' => $callbackUrl,
        ]);
        if (!is_string($token['access_token'] ?? null)) {
            throw new RuntimeException('Facebook did not return an access token.');
        }
        $profile = socialProviderRequest('GET', 'https://graph.facebook.com/v23.0/me', [
            'fields' => 'id,name,email',
        ], ['Authorization: Bearer ' . $token['access_token']]);
        return [
            'subject' => $profile['id'] ?? null,
            'email' => $profile['email'] ?? null,
            'email_verified' => is_string($profile['email'] ?? null) && $profile['email'] !== '',
            'name' => $profile['name'] ?? '',
            'given_name' => '',
            'family_name' => '',
        ];
    }

    $authorization = 'Basic ' . base64_encode($config['client_id'] . ':' . $config['client_secret']);
    $token = socialProviderRequest('POST', 'https://api.x.com/2/oauth2/token', [
        'code' => $code,
        'grant_type' => 'authorization_code',
        'redirect_uri' => $callbackUrl,
        'code_verifier' => $oauth['verifier'],
    ], ['Authorization: ' . $authorization]);
    if (!is_string($token['access_token'] ?? null)) {
        throw new RuntimeException('X did not return an access token.');
    }
    $profile = socialProviderRequest('GET', 'https://api.x.com/2/users/me', [
        'user.fields' => 'name',
    ], ['Authorization: Bearer ' . $token['access_token']]);
    $user = $profile['data'] ?? [];
    return [
        'subject' => $user['id'] ?? null,
        'email' => null,
        'email_verified' => false,
        'name' => $user['name'] ?? '',
        'given_name' => '',
        'family_name' => '',
    ];
}

function socialNamePart(string $value, int $maximum = 80): string
{
    $characters = preg_split('//u', trim($value), -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($characters)) {
        return substr(trim($value), 0, $maximum);
    }
    return implode('', array_slice($characters, 0, $maximum));
}

function socialNameParts(array $profile): array
{
    $given = is_string($profile['given_name'] ?? null) ? trim($profile['given_name']) : '';
    $family = is_string($profile['family_name'] ?? null) ? trim($profile['family_name']) : '';
    $full = is_string($profile['name'] ?? null) ? trim($profile['name']) : '';
    if ($given === '') {
        $parts = preg_split('/\s+/u', $full, 2) ?: [];
        $given = $parts[0] ?? '';
        $family = $family !== '' ? $family : ($parts[1] ?? '');
    }
    return [
        socialNamePart($given !== '' ? $given : 'Auraliya'),
        socialNamePart($family !== '' ? $family : 'Guest'),
    ];
}

function socialSignInCustomer(int $customerId): never
{
    $statement = database()->prepare('SELECT id, is_active FROM customers WHERE id = :id');
    $statement->execute(['id' => $customerId]);
    $customer = $statement->fetch();
    if ($customer === false || (int) $customer['is_active'] !== 1) {
        setFlash('error', 'This customer account is not available. Please contact the store.');
        redirect('../login.php');
    }
    rotateSession();
    unset($_SESSION['admin_id'], $_SESSION['pending_social_profile']);
    $_SESSION['customer_id'] = (int) $customer['id'];
    redirect('../account.php');
}

$provider = inputString($_GET, 'provider');
$oauth = $_SESSION['social_oauth'] ?? null;
$state = inputString($_GET, 'state');
$code = inputString($_GET, 'code');
if (!is_array($oauth) || !in_array($provider, ['google', 'facebook', 'x'], true)
    || ($oauth['provider'] ?? null) !== $provider
    || !is_string($oauth['state'] ?? null) || $state === ''
    || !hash_equals($oauth['state'], $state)
    || !is_int($oauth['created_at'] ?? null) || time() - $oauth['created_at'] > 900) {
    unset($_SESSION['social_oauth']);
    setFlash('error', 'The social sign-in request expired or could not be verified. Please try again.');
    redirect('../login.php');
}
$intent = ($oauth['intent'] ?? '') === 'link' ? 'link' : 'login';
$currentCustomer = customerRecord();
if ($intent === 'link' && ($currentCustomer === null || (int) $currentCustomer['id'] !== (int) ($oauth['customer_id'] ?? 0))) {
    unset($_SESSION['social_oauth']);
    setFlash('error', 'Sign in again before connecting a social account.');
    redirect('../login.php');
}
unset($_SESSION['social_oauth']);

if (inputString($_GET, 'error') !== '') {
    setFlash('error', 'The social sign-in was not completed.');
    redirect($intent === 'link' ? '../account.php' : '../login.php');
}
if ($code === '' || strlen($code) > 2048) {
    setFlash('error', 'The identity provider did not return a valid sign-in code.');
    redirect($intent === 'link' ? '../account.php' : '../login.php');
}

$config = socialProviderConfig($provider);
if ($config === null) {
    setFlash('error', 'This social sign-in option is not configured yet.');
    redirect($intent === 'link' ? '../account.php' : '../login.php');
}
try {
    $profile = socialProviderProfile($provider, $config, $code, $oauth);
} catch (RuntimeException $exception) {
    error_log('Auraliya ' . $provider . ' OAuth exchange failed: ' . $exception->getMessage());
    setFlash('error', 'We could not verify that sign-in with the provider. Please try again.');
    redirect($intent === 'link' ? '../account.php' : '../login.php');
}

$subject = $profile['subject'] ?? null;
if (!is_string($subject) || $subject === '' || strlen($subject) > 191) {
    setFlash('error', 'The identity provider did not return a valid account ID.');
    redirect($intent === 'link' ? '../account.php' : '../login.php');
}
$pdo = database();
$linkedQuery = $pdo->prepare(
    'SELECT customer_id FROM customer_social_accounts WHERE provider = :provider AND provider_subject = :provider_subject'
);
$linkedQuery->execute(['provider' => $provider, 'provider_subject' => $subject]);
$linkedCustomerId = $linkedQuery->fetchColumn();

if ($intent === 'link') {
    if ($linkedCustomerId !== false && (int) $linkedCustomerId !== (int) $currentCustomer['id']) {
        setFlash('error', 'That provider account is already connected to another Auraliya account.');
        redirect('../account.php');
    }
    $providerAccountQuery = $pdo->prepare(
        'SELECT provider_subject FROM customer_social_accounts WHERE customer_id = :customer_id AND provider = :provider'
    );
    $providerAccountQuery->execute(['customer_id' => $currentCustomer['id'], 'provider' => $provider]);
    $existingSubject = $providerAccountQuery->fetchColumn();
    if ($existingSubject !== false && !hash_equals((string) $existingSubject, $subject)) {
        setFlash('error', 'A different ' . ucfirst($provider) . ' account is already connected.');
        redirect('../account.php');
    }
    if ($linkedCustomerId === false) {
        try {
            $pdo->prepare(
                'INSERT INTO customer_social_accounts (customer_id, provider, provider_subject)
                 VALUES (:customer_id, :provider, :provider_subject)'
            )->execute([
                'customer_id' => $currentCustomer['id'],
                'provider' => $provider,
                'provider_subject' => $subject,
            ]);
        } catch (PDOException $exception) {
            error_log('Auraliya social account link failed: ' . $exception->getMessage());
            setFlash('error', 'We could not connect that social account. It may already be linked elsewhere.');
            redirect('../account.php');
        }
    }
    setFlash('success', ucfirst($provider) . ' is now connected to your account.');
    redirect('../account.php');
}

if ($linkedCustomerId !== false) {
    socialSignInCustomer((int) $linkedCustomerId);
}

$email = is_string($profile['email'] ?? null) ? strtolower(trim($profile['email'])) : '';
$emailVerified = ($profile['email_verified'] ?? false) === true;
if ($emailVerified && filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($email) <= 254) {
    $existingEmailQuery = $pdo->prepare('SELECT id FROM customers WHERE LOWER(email) = :email');
    $existingEmailQuery->execute(['email' => $email]);
    if ($existingEmailQuery->fetchColumn() !== false) {
        setFlash('error', 'An account already uses that email. Sign in with it first, then connect ' . ucfirst($provider) . ' from your account settings.');
        redirect('../login.php');
    }
} else {
    $email = '';
}

if ($email === '') {
    $_SESSION['pending_social_profile'] = [
        'provider' => $provider,
        'subject' => $subject,
        'name' => is_string($profile['name'] ?? null) ? $profile['name'] : '',
        'given_name' => is_string($profile['given_name'] ?? null) ? $profile['given_name'] : '',
        'family_name' => is_string($profile['family_name'] ?? null) ? $profile['family_name'] : '',
        'created_at' => time(),
    ];
    redirect('../complete-social-signup.php');
}

[$firstName, $lastName] = socialNameParts($profile);
try {
    $pdo->beginTransaction();
    $pdo->prepare(
        'INSERT INTO customers (first_name, last_name, email, password_hash)
         VALUES (:first_name, :last_name, :email, :password_hash)'
    )->execute([
        'first_name' => $firstName,
        'last_name' => $lastName,
        'email' => $email,
        'password_hash' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
    ]);
    $customerId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        'INSERT INTO customer_social_accounts (customer_id, provider, provider_subject)
         VALUES (:customer_id, :provider, :provider_subject)'
    )->execute(['customer_id' => $customerId, 'provider' => $provider, 'provider_subject' => $subject]);
    $pdo->commit();
    socialSignInCustomer($customerId);
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Auraliya social account creation failed: ' . $exception->getMessage());
    setFlash('error', 'We could not create your account. Sign in with an existing account or try again.');
    redirect('../login.php');
}
