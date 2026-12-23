<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/app.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('This request method is not supported.');
}

verifyCsrf();
unset($_SESSION['customer_id'], $_SESSION['pending_social_profile'], $_SESSION['social_oauth']);
rotateSession();
redirect('index.php');
