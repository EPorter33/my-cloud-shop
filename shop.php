<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/products.php';
require_once __DIR__ . '/product_images.php';

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit();
}

$products = [];
$catalogError = false;
$wishlistProductIds = [];
$wishlistError = false;
$stockFeed = isset($_GET['stock_feed']);
try {
    $connection = getDatabaseConnection();
    $products = getShopProducts($connection, $stockFeed);
    sqlsrv_close($connection);
} catch (RuntimeException $exception) {
    error_log($exception->getMessage());
    if (isset($connection) && is_resource($connection)) {
        sqlsrv_close($connection);
    }
    $catalogError = true;
}

if (!$catalogError && !$stockFeed) {
    try {
        $connection = getDatabaseConnection();
        $statement = sqlsrv_query(
            $connection,
            'SELECT product_id FROM dbo.shop_wishlist WHERE customer_email = ?',
            [$_SESSION['user']['email']]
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
            $wishlistProductIds[] = (int) $row['product_id'];
        }
        sqlsrv_free_stmt($statement);
        sqlsrv_close($connection);
    } catch (RuntimeException $exception) {
        error_log($exception->getMessage());
        if (isset($connection) && is_resource($connection)) {
            sqlsrv_close($connection);
        }
        $wishlistError = true;
    }
}

if ($stockFeed) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if ($catalogError) {
        http_response_code(500);
        echo json_encode(['error' => 'Stock is temporarily unavailable.']);
    } else {
        $stock = [];
        foreach ($products as $product) {
            $stock[] = [
                'id' => $product['id'],
                'quantity' => $product['stock_quantity'],
                'active' => $product['is_active']
            ];
        }
        echo json_encode(['products' => $stock]);
    }
    exit();
}

$groupedProducts = [];
foreach ($products as $product) {
    $groupedProducts[$product['category']][] = $product;
}

$cart = $_SESSION['shopping_cart'] ?? [];
$cartCount = 0;
if (is_array($cart)) {
    foreach ($cart as $quantity) {
        if (is_int($quantity) && $quantity > 0) {
            $cartCount += $quantity;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shop Antiques - Antiques Shop</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; background: #f4f4f4; color: #222; }
        header { background: #1e5631; color: white; padding: 20px; }
        .header-content { max-width: 1000px; margin: 0 auto; display: flex; justify-content: space-between; align-items: center; gap: 20px; }
        header h1 { margin: 0; }
        .top-nav { display: flex; align-items: center; gap: 18px; flex-wrap: wrap; }
        .top-nav a { color: white; text-decoration: none; }
        .top-nav a:hover { text-decoration: underline; }
        main { max-width: 1000px; margin: 30px auto; padding: 0 20px; }
        .notice { padding: 12px; background: #fff3cd; border: 1px solid #ffecb5; border-radius: 5px; }
        .category { margin: 28px 0; }
        .products { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 18px; }
        .product { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,.08); }
        .price { font-weight: bold; font-size: 1.2em; }
        button, .link-button { display: inline-block; padding: 10px 16px; border: 0; border-radius: 4px; color: white; background: #198754; text-decoration: none; cursor: pointer; }
        button:disabled { background: #6c757d; cursor: not-allowed; }
        @media (max-width: 600px) {
            .header-content { align-items: flex-start; flex-direction: column; }
        }
    </style>
</head>
<body>
<header>
    <div class="header-content">
        <div>
            <h1>Antiques Shop</h1>
            <p>Browse our sample antiques</p>
        </div>
        <nav class="top-nav" aria-label="Main navigation">
            <a href="shop.php">Browse</a>
            <a href="cart.php">Cart (<?= $cartCount ?>)</a>
            <a href="wishlist.php">Wishlist</a>
            <a href="orders.php">Orders</a>
            <a href="account.php">Manage account</a>
            <?php if (!empty($_SESSION['user']['is_admin'])): ?>
                <a href="manage_products.php">Manage catalog</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<main>
    <?php if ($wishlistError): ?>
        <p role="alert">Wishlist controls are unavailable. Run commerce_schema.sql to enable them.</p>
    <?php endif; ?>
    <p id="stock-feed-error" role="alert" hidden>Live stock updates are temporarily unavailable. Refresh to try again.</p>
    <?php if ($catalogError): ?>
        <p role="alert">The product catalog could not be loaded.</p>
    <?php elseif (!$groupedProducts): ?>
        <p>No products are currently available.</p>
    <?php else: ?>
        <?php foreach ($groupedProducts as $category => $categoryProducts): ?>
            <section class="category" aria-label="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>">
                <h2><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?></h2>
                <div class="products">
                    <?php foreach ($categoryProducts as $product): ?>
                        <article class="product">
                            <?php if (is_string($product['image_path']) && $product['image_path'] !== ''): ?>
                                <img src="<?= htmlspecialchars(getProductImageUrl($product['image_path']), ENT_QUOTES, 'UTF-8') ?>"
                                     alt="<?= htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8') ?>"
                                     loading="lazy"
                                     style="display: block; width: 100%; max-height: 220px; object-fit: contain;">
                            <?php endif; ?>
                            <h3><?= htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <p><?= htmlspecialchars($product['description'], ENT_QUOTES, 'UTF-8') ?></p>
                            <p class="price">£<?= number_format($product['price_pence'] / 100, 2) ?></p>
                            <p data-stock-for="<?= $product['id'] ?>">
                                <?= $product['stock_quantity'] ?> in stock
                            </p>
                            <form method="post" action="cart.php">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="action" value="add">
                                <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                                <button type="submit" data-add-for="<?= $product['id'] ?>" <?= $product['stock_quantity'] < 1 ? 'disabled' : '' ?>>Add to cart</button>
                            </form>
                            <?php if (!$wishlistError): ?>
                                <form method="post" action="wishlist.php">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                                    <?php if (in_array($product['id'], $wishlistProductIds, true)): ?>
                                        <input type="hidden" name="action" value="remove">
                                        <button type="submit">Remove from wishlist</button>
                                    <?php else: ?>
                                        <input type="hidden" name="action" value="add">
                                        <button type="submit">Add to wishlist</button>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
    <p><a href="index.php">Back to home</a></p>
</main>
<script>
(() => {
    const errorMessage = document.getElementById('stock-feed-error');

    async function refreshStock() {
        try {
            const response = await fetch('shop.php?stock_feed=1', { cache: 'no-store' });
            if (!response.ok) {
                throw new Error('Stock request failed.');
            }
            const result = await response.json();
            for (const product of result.products) {
                const stock = document.querySelector(`[data-stock-for="${product.id}"]`);
                const addButton = document.querySelector(`[data-add-for="${product.id}"]`);
                if (stock) {
                    stock.textContent = product.active
                        ? `${product.quantity} in stock`
                        : 'No longer available';
                }
                if (addButton) {
                    addButton.disabled = !product.active || product.quantity < 1;
                }
            }
            errorMessage.hidden = true;
        } catch (error) {
            errorMessage.hidden = false;
        }
    }

    window.setInterval(refreshStock, 15000);
})();
</script>
</body>
</html>
