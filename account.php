<?php
require_once __DIR__ . '/auth.php';

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit();
}

$user = $_SESSION['user'];
$passwordMessages = [
    'success' => 'Your password has been updated.',
    'invalid' => 'Enter a new password of at least 6 characters and make sure both new-password fields match.',
    'current' => 'Your current password is incorrect. No changes were made.',
    'session' => 'Your session expired. Please try again.',
    'server' => 'Unable to update your password right now. Please try again later.'
];
$passwordStatus = $_GET['password'] ?? '';
$passwordMessage = is_string($passwordStatus) && isset($passwordMessages[$passwordStatus])
    ? $passwordMessages[$passwordStatus]
    : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your Account - Antiques Shop</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; background: #f4f4f4; color: #222; }
        header { background: #1e5631; color: white; padding: 20px; }
        header h1 { max-width: 900px; margin: 0 auto; }
        main { max-width: 900px; margin: 30px auto; padding: 0 20px; }
        .account-card,
        .password-card { background: white; padding: 20px; margin: 18px 0; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,.08); }
        .account-card h2,
        .password-card h2 { margin-top: 0; }
        .account-links { display: flex; flex-wrap: wrap; gap: 8px; }
        .account-links a,
        .link-button { display: inline-block; padding: 9px 14px; border-radius: 4px; color: white; background: #198754; text-decoration: none; }
        .account-links a:hover,
        .link-button:hover,
        button:hover { background: #146c43; }
        label { display: block; font-weight: bold; margin-bottom: 5px; }
        input[type="password"] { width: 100%; max-width: 400px; box-sizing: border-box; padding: 10px; border: 1px solid #ddd; border-radius: 4px; }
        button { padding: 10px 16px; border: 0; border-radius: 4px; color: white; background: #198754; cursor: pointer; }
        .status { padding: 12px; border-radius: 5px; margin: 12px 0; }
        .status.success { background: #d1e7dd; color: #0f5132; }
        .status.error { background: #f8d7da; color: #842029; }
        .logout-form { display: inline-block; margin: 8px 0 16px; }
        .account-footer { margin-top: 8px; }
        @media (max-width: 600px) {
            main { margin: 20px auto; }
            .account-links { flex-direction: column; }
            .account-links a { text-align: center; }
        }
    </style>
</head>
<body>
    <header><h1>Your account</h1></header>
    <main>
        <section class="account-card">
            <h2>Welcome, <?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?></h2>
            <p><?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?></p>
            <nav class="account-links" aria-label="Account navigation">
                <a href="shop.php">Browse items</a>
                <a href="cart.php">View cart</a>
                <a href="wishlist.php">Wishlist</a>
                <a href="orders.php"><?= !empty($user['is_admin']) ? 'Manage orders' : 'Your orders' ?></a>
                <?php if (!empty($user['is_admin'])): ?>
                    <a href="manage_products.php">Manage catalog</a>
                <?php endif; ?>
            </nav>
        </section>
        <section class="password-card">
            <h2>Change your password</h2>
            <?php if ($passwordMessage !== ''): ?>
                <p class="status <?= $passwordStatus === 'success' ? 'success' : 'error' ?>">
                    <?= htmlspecialchars($passwordMessage, ENT_QUOTES, 'UTF-8') ?>
                </p>
            <?php endif; ?>
            <form method="post" action="process_change_password.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <p>
                    <label for="current_password">Current password</label><br>
                    <input id="current_password" type="password" name="current_password" autocomplete="current-password" required>
                </p>
                <p>
                    <label for="new_password">New password</label><br>
                    <input id="new_password" type="password" name="new_password" minlength="6" autocomplete="new-password" required>
                </p>
                <p>
                    <label for="confirm_password">Confirm new password</label><br>
                    <input id="confirm_password" type="password" name="confirm_password" minlength="6" autocomplete="new-password" required>
                </p>
                <button type="submit">Update password</button>
            </form>
        </section>
        <form class="logout-form" method="post" action="logout.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit">Log out</button>
        </form>
        <p class="account-footer"><a class="link-button" href="index.php">Back to home</a></p>
    </main>
</body>
</html>
