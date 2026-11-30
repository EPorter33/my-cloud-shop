<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/database.php';

if (!isset($_SESSION['user'])) {
    if (isset($_GET['status_feed'])) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Sign in to view order updates.']);
        exit();
    }
    header('Location: login.php');
    exit();
}

$isAdmin = !empty($_SESSION['user']['is_admin']);
$customerEmail = $_SESSION['user']['email'];
$allowedStatuses = ['processing', 'shipped', 'delivered'];

if (isset($_GET['status_feed'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        $connection = getDatabaseConnection();
        $sql = 'SELECT order_id, order_status, CONVERT(varchar(19), updated_at, 126) AS updated_at '
            . 'FROM dbo.shop_orders';
        $parameters = [];
        if (!$isAdmin) {
            $sql .= ' WHERE customer_email = ?';
            $parameters[] = $customerEmail;
        }
        $sql .= ' ORDER BY created_at DESC';
        $statement = sqlsrv_query($connection, $sql, $parameters);
        if ($statement === false) {
            throw new RuntimeException('Order status lookup failed: ' . print_r(sqlsrv_errors(), true));
        }
        $statuses = [];
        while (($row = sqlsrv_fetch_array($statement, SQLSRV_FETCH_ASSOC)) !== null) {
            if ($row === false) {
                $errors = sqlsrv_errors();
                sqlsrv_free_stmt($statement);
                throw new RuntimeException('Order status fetch failed: ' . print_r($errors, true));
            }
            $statuses[] = [
                'id' => (int) $row['order_id'],
                'status' => $row['order_status'],
                'updated_at' => $row['updated_at']
            ];
        }
        sqlsrv_free_stmt($statement);
        sqlsrv_close($connection);
        echo json_encode(['orders' => $statuses]);
    } catch (RuntimeException $exception) {
        error_log($exception->getMessage());
        if (isset($connection) && is_resource($connection)) {
            sqlsrv_close($connection);
        }
        http_response_code(500);
        echo json_encode(['error' => 'Order updates are temporarily unavailable.']);
    }
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isAdmin) {
        http_response_code(403);
        exit('You do not have permission to update order status.');
    }
    if (!hasValidCsrfToken($_POST['csrf_token'] ?? null)) {
        header('Location: orders.php?error=session');
        exit();
    }

    $orderId = filter_var(
        $_POST['order_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $status = $_POST['order_status'] ?? '';
    if ($orderId === false || !is_string($status)
        || !in_array($status, $allowedStatuses, true)) {
        header('Location: orders.php?error=invalid');
        exit();
    }

    try {
        $connection = getDatabaseConnection();
    } catch (RuntimeException $exception) {
        error_log($exception->getMessage());
        header('Location: orders.php?error=server');
        exit();
    }
    $statement = sqlsrv_query(
        $connection,
        'UPDATE dbo.shop_orders SET order_status = ?, updated_at = SYSUTCDATETIME() WHERE order_id = ?',
        [$status, $orderId]
    );
    if ($statement === false) {
        error_log('Order status update failed: ' . print_r(sqlsrv_errors(), true));
        sqlsrv_close($connection);
        header('Location: orders.php?error=server');
        exit();
    }
    $affectedRows = sqlsrv_rows_affected($statement);
    sqlsrv_free_stmt($statement);
    sqlsrv_close($connection);
    if ($affectedRows === false || $affectedRows === 0) {
        header('Location: orders.php?error=order');
        exit();
    }
    header('Location: orders.php?saved=1');
    exit();
}

$orders = [];
$loadError = false;
try {
    $connection = getDatabaseConnection();
    $sql = 'SELECT order_id, customer_name, customer_email, total_pence, payment_method, '
        . 'payment_status, order_status, created_at, updated_at FROM dbo.shop_orders';
    $parameters = [];
    if (!$isAdmin) {
        $sql .= ' WHERE customer_email = ?';
        $parameters[] = $customerEmail;
    }
    $sql .= ' ORDER BY created_at DESC';
    $statement = sqlsrv_query($connection, $sql, $parameters);
    if ($statement === false) {
        throw new RuntimeException('Order lookup failed: ' . print_r(sqlsrv_errors(), true));
    }
    while (($row = sqlsrv_fetch_array($statement, SQLSRV_FETCH_ASSOC)) !== null) {
        if ($row === false) {
            $errors = sqlsrv_errors();
            sqlsrv_free_stmt($statement);
            throw new RuntimeException('Order result fetch failed: ' . print_r($errors, true));
        }
        $orders[] = $row;
    }
    sqlsrv_free_stmt($statement);

    foreach ($orders as &$order) {
        $itemStatement = sqlsrv_query(
            $connection,
            'SELECT product_name, quantity, unit_price_pence, item_total_pence '
                . 'FROM dbo.shop_order_items WHERE order_id = ? ORDER BY order_item_id',
            [(int) $order['order_id']]
        );
        if ($itemStatement === false) {
            throw new RuntimeException('Order item lookup failed: ' . print_r(sqlsrv_errors(), true));
        }
        $order['items'] = [];
        while (($item = sqlsrv_fetch_array($itemStatement, SQLSRV_FETCH_ASSOC)) !== null) {
            if ($item === false) {
                $errors = sqlsrv_errors();
                sqlsrv_free_stmt($itemStatement);
                throw new RuntimeException('Order item fetch failed: ' . print_r($errors, true));
            }
            $order['items'][] = $item;
        }
        sqlsrv_free_stmt($itemStatement);
    }
    unset($order);
    sqlsrv_close($connection);
} catch (RuntimeException $exception) {
    error_log($exception->getMessage());
    if (isset($connection) && is_resource($connection)) {
        sqlsrv_close($connection);
    }
    $loadError = true;
}

$statusLabels = [
    'processing' => 'Processing',
    'shipped' => 'Shipped',
    'delivered' => 'Delivered'
];
$paymentLabels = [
    'demo_card' => 'Demo card',
    'demo_wallet' => 'Demo wallet',
    'demo_bank_transfer' => 'Demo bank transfer'
];
$errorMessages = [
    'session' => 'Your session expired. Please try again.',
    'invalid' => 'The order status was not valid.',
    'server' => 'The order status could not be updated.',
    'order' => 'That order could not be found.'
];
$errorCode = $_GET['error'] ?? '';
$error = is_string($errorCode) && isset($errorMessages[$errorCode])
    ? $errorMessages[$errorCode]
    : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $isAdmin ? 'Manage orders' : 'Your orders' ?> - Antiques Shop</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; background: #f4f4f4; color: #222; }
        main { max-width: 900px; margin: 30px auto; padding: 0 20px; }
        article { background: white; padding: 16px; margin: 12px 0; border-radius: 6px; }
        button { padding: 9px 14px; border: 0; border-radius: 4px; color: white; background: #198754; cursor: pointer; }
    </style>
</head>
<body>
<main>
    <h1><?= $isAdmin ? 'Order tracking' : 'Your orders' ?></h1>
    <p><a href="shop.php">Browse items</a> | <a href="account.php">Your account</a></p>
    <?php if ($error !== ''): ?>
        <p role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>
    <?php if (isset($_GET['placed'])): ?>
        <p role="status">Demo order #<?= (int) $_GET['placed'] ?> created. No real payment was taken.</p>
    <?php elseif (isset($_GET['saved'])): ?>
        <p role="status">Order status updated.</p>
    <?php endif; ?>
    <p id="status-feed-error" role="alert" hidden>Live order updates are temporarily unavailable. Refresh to try again.</p>
    <?php if ($loadError): ?>
        <p role="alert">Orders could not be loaded.</p>
    <?php elseif (!$orders): ?>
        <p>No orders yet.</p>
    <?php else: ?>
        <?php foreach ($orders as $order): ?>
            <?php $orderId = (int) $order['order_id']; ?>
            <article>
                <h2>Order #<?= $orderId ?></h2>
                <?php if ($isAdmin): ?>
                    <p>Customer: <?= htmlspecialchars($order['customer_name'], ENT_QUOTES, 'UTF-8') ?>
                        (<?= htmlspecialchars($order['customer_email'], ENT_QUOTES, 'UTF-8') ?>)</p>
                <?php endif; ?>
                <p>Placed: <?= htmlspecialchars($order['created_at']->format('Y-m-d H:i:s'), ENT_QUOTES, 'UTF-8') ?> UTC</p>
                <p>Payment: <?= htmlspecialchars($paymentLabels[$order['payment_method']] ?? 'Demo payment', ENT_QUOTES, 'UTF-8') ?>
                    (simulated; no payment was processed)</p>
                <p>Status: <strong data-order-status="<?= $orderId ?>"><?= htmlspecialchars($statusLabels[$order['order_status']] ?? 'Processing', ENT_QUOTES, 'UTF-8') ?></strong></p>
                <p>Last updated: <time data-order-updated="<?= $orderId ?>"><?= htmlspecialchars($order['updated_at']->format('Y-m-d H:i:s'), ENT_QUOTES, 'UTF-8') ?> UTC</time></p>
                <ul>
                    <?php foreach ($order['items'] as $item): ?>
                        <li>
                            <?= htmlspecialchars($item['product_name'], ENT_QUOTES, 'UTF-8') ?>
                            × <?= (int) $item['quantity'] ?> —
                            £<?= number_format((int) $item['item_total_pence'] / 100, 2) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p>Total: £<?= number_format((int) $order['total_pence'] / 100, 2) ?></p>
                <?php if ($isAdmin): ?>
                    <form method="post" action="orders.php">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="order_id" value="<?= $orderId ?>">
                        <label>
                            Update status
                            <select name="order_status">
                                <?php foreach ($statusLabels as $value => $label): ?>
                                    <option value="<?= $value ?>" <?= $order['order_status'] === $value ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button type="submit">Save status</button>
                    </form>
                <?php endif; ?>
            </article>
            <hr>
        <?php endforeach; ?>
    <?php endif; ?>
</main>
<script>
(() => {
    const statusLabels = {
        processing: 'Processing',
        shipped: 'Shipped',
        delivered: 'Delivered'
    };
    const errorMessage = document.getElementById('status-feed-error');

    async function refreshOrderStatuses() {
        try {
            const response = await fetch('orders.php?status_feed=1', { cache: 'no-store' });
            if (!response.ok) {
                throw new Error('Order status request failed.');
            }
            const result = await response.json();
            for (const order of result.orders) {
                const status = document.querySelector(`[data-order-status="${order.id}"]`);
                const updated = document.querySelector(`[data-order-updated="${order.id}"]`);
                if (status && statusLabels[order.status]) {
                    status.textContent = statusLabels[order.status];
                }
                if (updated && order.updated_at) {
                    updated.textContent = `${order.updated_at.replace('T', ' ')} UTC`;
                }
            }
            errorMessage.hidden = true;
        } catch (error) {
            errorMessage.hidden = false;
        }
    }

    window.setInterval(refreshOrderStatuses, 15000);
})();
</script>
</body>
</html>
