<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/app.php';
require_once __DIR__ . '/../includes/email.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    jsonResponse(405, ['message' => 'This request method is not supported.']);
}

verifyRequest();
$data = requestData();
$name = trim(is_string($data['name'] ?? null) ? $data['name'] : '');
$email = filter_var(trim(is_string($data['email'] ?? null) ? $data['email'] : ''), FILTER_VALIDATE_EMAIL);
$phone = trim(is_string($data['phone'] ?? null) ? $data['phone'] : '');
$address = trim(is_string($data['address'] ?? null) ? $data['address'] : '');
$city = trim(is_string($data['city'] ?? null) ? $data['city'] : '');
$paymentMethodCode = trim(is_string($data['payment_method'] ?? null) ? $data['payment_method'] : '');
$items = $data['items'] ?? null;
$customer = customerRecord();

if ($name === '' || strlen($name) > 161 || $email === false || strlen($email) > 254
    || $phone === '' || strlen($phone) > 30 || $address === '' || strlen($address) > 1000
    || $city === '' || strlen($city) > 80) {
    jsonResponse(422, ['message' => 'Please complete each field with valid details.']);
}
if ($customer !== null) {
    $name = trim($customer['first_name'] . ' ' . $customer['last_name']);
    $email = $customer['email'];
}
if (!is_array($items) || count($items) < 1 || count($items) > 20) {
    jsonResponse(422, ['message' => 'Your bag is empty or contains too many different items.']);
}

$availableMethods = enabledPaymentMethods();
$selectedMethod = null;
foreach ($availableMethods as $method) {
    if ($method['code'] === $paymentMethodCode) {
        $selectedMethod = $method;
        break;
    }
}
if ($selectedMethod === null) {
    jsonResponse(422, ['message' => 'Choose a payment method currently offered by the store.']);
}

$gateway = null;
$baseUrl = appBaseUrl();
if ($paymentMethodCode === 'payhere') {
    try {
        if ($baseUrl === null) {
            throw new RuntimeException('APP_BASE_URL must be set to the HTTPS storefront address before PayHere checkout is available.');
        }
        $gateway = payHereCredentials();
        $baseParts = parse_url($baseUrl);
        if ($gateway['mode'] === 'live' && (!is_array($baseParts) || strtolower((string) ($baseParts['scheme'] ?? '')) !== 'https')) {
            throw new RuntimeException('Live PayHere checkout requires an HTTPS APP_BASE_URL.');
        }
    } catch (RuntimeException $exception) {
        error_log('Auraliya PayHere checkout could not start: ' . $exception->getMessage());
        jsonResponse(503, ['message' => 'PayHere checkout is temporarily unavailable. Please choose another payment method or contact us.']);
    }
}

$quantities = [];
foreach ($items as $item) {
    if (!is_array($item) || !isset($item['id'], $item['quantity'])
        || !is_scalar($item['id']) || !is_scalar($item['quantity'])
        || filter_var($item['id'], FILTER_VALIDATE_INT) === false
        || filter_var($item['quantity'], FILTER_VALIDATE_INT) === false) {
        jsonResponse(422, ['message' => 'One or more items in your bag are invalid.']);
    }
    $id = (int) $item['id'];
    $quantity = (int) $item['quantity'];
    if ($id < 1 || $quantity < 1 || $quantity > 20 || isset($quantities[$id])) {
        jsonResponse(422, ['message' => 'One or more item quantities are invalid.']);
    }
    $quantities[$id] = $quantity;
}

$pdo = database();
try {
    $pdo->beginTransaction();
    expireStalePayHereOrders($pdo);
    $placeholders = implode(',', array_fill(0, count($quantities), '?'));
    $productQuery = $pdo->prepare(
        "SELECT id, name, price_lkr FROM products WHERE is_active = 1 AND id IN ($placeholders)"
    );
    $productQuery->execute(array_keys($quantities));
    $products = $productQuery->fetchAll();

    if (count($products) !== count($quantities)) {
        $pdo->rollBack();
        jsonResponse(422, ['message' => 'One or more items are no longer available. Please refresh your bag.']);
    }

    $total = 0;
    foreach ($products as $product) {
        $total += (int) $product['price_lkr'] * $quantities[(int) $product['id']];
    }

    $initialPaymentStatus = $paymentMethodCode === 'payhere' ? 'pending' : 'unpaid';
    $orderStatement = $pdo->prepare(
        'INSERT INTO orders (customer_id, customer_name, email, phone, delivery_address, city, total_lkr, payment_method, payment_status)
         VALUES (:customer_id, :name, :email, :phone, :address, :city, :total, :payment_method, :payment_status)'
    );
    $orderStatement->execute([
        'customer_id' => $customer['id'] ?? null,
        'name' => $name,
        'email' => $email,
        'phone' => $phone,
        'address' => $address,
        'city' => $city,
        'total' => $total,
        'payment_method' => $paymentMethodCode,
        'payment_status' => $initialPaymentStatus,
    ]);
    $orderId = (int) $pdo->lastInsertId();

    $itemStatement = $pdo->prepare(
        'INSERT INTO order_items (order_id, product_id, product_name, quantity, unit_price_lkr)
         VALUES (:order_id, :product_id, :product_name, :quantity, :unit_price)'
    );
    foreach ($products as $product) {
        $productId = (int) $product['id'];
        $stockStatement = $pdo->prepare(
            'UPDATE products SET stock_quantity = stock_quantity - :quantity_to_subtract
             WHERE id = :id AND is_active = 1 AND stock_quantity >= :minimum_quantity'
        );
        $stockStatement->execute([
            'quantity_to_subtract' => $quantities[$productId],
            'minimum_quantity' => $quantities[$productId],
            'id' => $productId,
        ]);
        if ($stockStatement->rowCount() !== 1) {
            $pdo->rollBack();
            jsonResponse(422, ['message' => 'One or more items no longer have enough stock. Please refresh your bag.']);
        }
        $itemStatement->execute([
            'order_id' => $orderId,
            'product_id' => $productId,
            'product_name' => $product['name'],
            'quantity' => $quantities[$productId],
            'unit_price' => $product['price_lkr'],
        ]);
    }

    $pdo->prepare(
        'INSERT INTO order_status_history (order_id, status, note) VALUES (:order_id, :status, :note)'
    )->execute(['order_id' => $orderId, 'status' => 'pending', 'note' => 'Order placed']);

    if ($customer !== null) {
        $pdo->prepare('UPDATE customers SET phone = :phone WHERE id = :id')
            ->execute(['phone' => $phone, 'id' => $customer['id']]);
    }

    $payment = null;
    if ($paymentMethodCode === 'payhere' && $gateway !== null && $baseUrl !== null) {
        $nameParts = preg_split('/\s+/', trim($name), 2) ?: [$name];
        $firstName = $nameParts[0] ?? $name;
        $lastName = $nameParts[1] ?? $firstName;
        $orderNumber = (string) $orderId;
        $amount = number_format($total, 2, '.', '');
        $currency = 'LKR';
        $fields = [
            'merchant_id' => $gateway['merchant_id'],
            'return_url' => $baseUrl . '/payment-return.php?order_id=' . rawurlencode($orderNumber),
            'cancel_url' => $baseUrl . '/payment-return.php?order_id=' . rawurlencode($orderNumber) . '&cancelled=1',
            'notify_url' => $baseUrl . '/payment/payhere-notify.php',
            'order_id' => $orderNumber,
            'items' => implode(', ', array_column($products, 'name')),
            'currency' => $currency,
            'amount' => $amount,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'phone' => $phone,
            'address' => $address,
            'city' => $city,
            'country' => 'Sri Lanka',
        ];
        $fields['hash'] = strtoupper(md5(
            $gateway['merchant_id'] . $orderNumber . $amount . $currency . strtoupper(md5($gateway['merchant_secret']))
        ));
        $payment = [
            'action' => $gateway['mode'] === 'live' ? 'https://www.payhere.lk/pay/checkout' : 'https://sandbox.payhere.lk/pay/checkout',
            'fields' => $fields,
        ];
    }

    $pdo->commit();
    $itemLinesHtml = '';
    $itemLinesText = [];
    foreach ($products as $product) {
        $quantity = $quantities[(int) $product['id']];
        $itemLinesHtml .= '<li>' . e($product['name']) . ' × ' . $quantity . '</li>';
        $itemLinesText[] = $product['name'] . ' × ' . $quantity;
    }
    $paymentDescription = $paymentMethodCode === 'payhere'
        ? 'Payment is pending confirmation from PayHere.'
        : 'Payment status: unpaid.';
    $bankInstructions = $paymentMethodCode === 'bank_transfer'
        ? '<p>' . nl2br(e($selectedMethod['instructions']), false) . '</p>'
        : '';
    $orderHtml = '<h1>Thank you for your order</h1><p>Hello ' . e($name) . ',</p><p>We received order #'
        . $orderId . ' for ' . e(moneyLkr($total)) . '.</p><ul>' . $itemLinesHtml . '</ul><p>'
        . e($paymentDescription) . '</p>' . $bankInstructions;
    $orderText = "Hello {$name},\n\nWe received order #{$orderId} for " . moneyLkr($total) . ".\n"
        . implode("\n", $itemLinesText) . "\n{$paymentDescription}";
    sendConfiguredEmail(
        'notifications',
        (string) $email,
        $name,
        'Order #' . $orderId . ' received',
        $orderHtml,
        $orderText
    );
    sendAdminNotificationEmail(
        'New order #' . $orderId,
        '<h1>New order received</h1><p>Order #' . $orderId . ' · ' . e(moneyLkr($total)) . '</p><p>'
            . e($name) . ' · ' . e((string) $email) . ' · ' . e($phone) . '</p><ul>' . $itemLinesHtml . '</ul>',
        "New order #{$orderId} · " . moneyLkr($total) . "\n{$name} · {$email} · {$phone}\n"
            . implode("\n", $itemLinesText)
    );

    $response = ['message' => 'Your order has been received.', 'order_id' => $orderId];
    if ($payment !== null) {
        $response['payment'] = $payment;
    } elseif ($paymentMethodCode === 'bank_transfer') {
        $response['payment_instructions'] = $selectedMethod['instructions'];
    }
    jsonResponse(201, $response);
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Auraliya order submission failed: ' . $exception->getMessage());
    jsonResponse(503, ['message' => 'We couldn’t place your order just now. Please try again soon.']);
}
