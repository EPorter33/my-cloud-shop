<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/product_images.php';

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit();
}

$customerEmail = $_SESSION['user']['email'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hasValidCsrfToken($_POST['csrf_token'] ?? null)) {
        header('Location: wishlist.php?error=session');
        exit();
    }

    $action = $_POST['action'] ?? '';
    $productId = filter_var(
        $_POST['product_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    if (!is_string($action) || !in_array($action, ['add', 'remove'], true)
        || $productId === false) {
        header('Location: wishlist.php?error=invalid');
        exit();
    }

    try {
        $connection = getDatabaseConnection();
    } catch (RuntimeException $exception) {
        error_log($exception->getMessage());
        header('Location: wishlist.php?error=server');
        exit();
    }

    if ($action === 'add') {
        $availableStatement = sqlsrv_query(
            $connection,
            'SELECT product_id FROM dbo.shop_products WHERE product_id = ? AND is_active = 1',
            [$productId]
        );
        if ($availableStatement === false) {
            error_log('Wishlist product lookup failed: ' . print_r(sqlsrv_errors(), true));
            sqlsrv_close($connection);
            header('Location: wishlist.php?error=server');
            exit();
        }
        $availableProduct = sqlsrv_fetch_array($availableStatement, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($availableStatement);
        if ($availableProduct === false) {
            error_log('Wishlist product result fetch failed: ' . print_r(sqlsrv_errors(), true));
            sqlsrv_close($connection);
            header('Location: wishlist.php?error=server');
            exit();
        }
        if ($availableProduct === null) {
            sqlsrv_close($connection);
            header('Location: wishlist.php?error=product');
            exit();
        }

        $statement = sqlsrv_query(
            $connection,
            'INSERT INTO dbo.shop_wishlist (customer_email, product_id) '
                . 'SELECT ?, p.product_id FROM dbo.shop_products p '
                . 'WHERE p.product_id = ? AND p.is_active = 1 '
                . 'AND NOT EXISTS (SELECT 1 FROM dbo.shop_wishlist w '
                . 'WHERE w.customer_email = ? AND w.product_id = p.product_id)',
            [$customerEmail, $productId, $customerEmail]
        );
    } else {
        $statement = sqlsrv_query(
            $connection,
            'DELETE FROM dbo.shop_wishlist WHERE customer_email = ? AND product_id = ?',
            [$customerEmail, $productId]
        );
    }

    if ($statement === false) {
        error_log('Wishlist update failed: ' . print_r(sqlsrv_errors(), true));
        sqlsrv_close($connection);
        header('Location: wishlist.php?error=server');
        exit();
    }

    sqlsrv_free_stmt($statement);
    sqlsrv_close($connection);
    header('Location: wishlist.php?saved=1');
    exit();
}

$items = [];
$loadError = false;
try {
    $connection = getDatabaseConnection();
    $statement = sqlsrv_query(
        $connection,
        'SELECT p.product_id, p.name, p.description, p.category, p.price_pence, '
            . 'p.stock_quantity, p.is_active, p.image_path '
            . 'FROM dbo.shop_wishlist w JOIN dbo.shop_products p ON p.product_id = w.product_id '
            . 'WHERE w.customer_email = ? ORDER BY p.category, p.name',
        [$customerEmail]
    );
    if ($statement === false) {
        throw new RuntimeException('Wishlist lookup failed: ' . print_r(sqlsrv_errors(), true));
    }

    while (($row = sqlsrv_fetch_array($statement, SQLSRV_FETCH_ASSOC)) !== null) {
        if ($row === false) {
            $errors = sqlsrv_errors();
            sqlsrv_free_stmt($statement);
            throw new RuntimeException('Wishlist result fetch failed: ' . print_r($errors, true));
        }
        $items[] = $row;
    }
    sqlsrv_free_stmt($statement);
    sqlsrv_close($connection);
} catch (RuntimeException $exception) {
    error_log($exception->getMessage());
    if (isset($connection) && is_resource($connection)) {
        sqlsrv_close($connection);
    }
    $loadError = true;
}

$errorMessages = [
    'session' => 'Your session expired. Please try again.',
    'invalid' => 'That wishlist action could not be completed.',
    'product' => 'That product is no longer available to save.',
    'server' => 'The wishlist could not be updated.'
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
    <title>Your wishlist - Antiques Shop</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; background: #f4f4f4; color: #222; }
        main { max-width: 900px; margin: 30px auto; padding: 0 20px; }
        article { background: white; padding: 16px; margin: 12px 0; border-radius: 6px; }
        button { padding: 9px 14px; border: 0; border-radius: 4px; color: white; background: #198754; cursor: pointer; }
    </style>
</head>
<body>
<main>
    <h1>Your wishlist</h1>
    <p><a href="shop.php">Browse items</a> | <a href="account.php">Your account</a></p>
    <?php if ($error !== ''): ?>
        <p role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>
    <?php if (isset($_GET['saved'])): ?>
        <p>Wishlist updated.</p>
    <?php endif; ?>
    <?php if ($loadError): ?>
        <p role="alert">The wishlist could not be loaded.</p>
    <?php elseif (!$items): ?>
        <p>Your wishlist is empty.</p>
    <?php else: ?>
        <?php foreach ($items as $item): ?>
            <article>
                <?php if (is_string($item['image_path']) && $item['image_path'] !== ''): ?>
                    <img src="<?= htmlspecialchars(getProductImageUrl($item['image_path']), ENT_QUOTES, 'UTF-8') ?>"
                         alt="<?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>"
                         loading="lazy"
                         style="display: block; width: 100%; max-width: 320px; max-height: 220px; object-fit: contain;">
                <?php endif; ?>
                <h2><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?></h2>
                <p><?= htmlspecialchars($item['description'], ENT_QUOTES, 'UTF-8') ?></p>
                <p>Category: <?= htmlspecialchars($item['category'], ENT_QUOTES, 'UTF-8') ?></p>
                <p>Price: £<?= number_format((int) $item['price_pence'] / 100, 2) ?></p>
                <p><?= $item['is_active'] && (int) $item['stock_quantity'] > 0
                    ? 'In stock: ' . (int) $item['stock_quantity']
                    : 'Currently unavailable' ?></p>
                <form method="post" action="wishlist.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="remove">
                    <input type="hidden" name="product_id" value="<?= (int) $item['product_id'] ?>">
                    <button type="submit">Remove from wishlist</button>
                </form>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</main>
</body>
</html>
