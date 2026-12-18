# My Antiques Shop

A PHP antiques catalog and shopping application backed by Azure SQL and Azure
Blob Storage. It includes account registration and login, product browsing,
cart and wishlist management, order history, and administrator product and
order management.

## Features

- User registration and password-based sign-in
- Microsoft sign-in entry point
- Antiques catalog with category filtering and live stock updates
- Session-based cart and simulated checkout
- Customer wishlist and order history
- Product image uploads to Azure Blob Storage
- Administrator tools for products and order statuses

## Requirements

- PHP 8.3 or later
- Composer
- PHP SQLSRV, cURL, and Fileinfo extensions
- Azure SQL Database
- Azure Blob Storage container for product images

## Login and registration

The login and registration pages use the Azure SQL `shopusers` table with
`name`, `email`, and `password` columns. Passwords must be stored as hashes
created by PHP's `password_hash()`; login verifies them with
`password_verify()`.

Configure these environment variables for the PHP web server:

- `SHOP_DB_SERVER` — SQL Server endpoint, for example `tcp:myserver.database.windows.net,1433`
- `SHOP_DB_DATABASE` — database name
- `SHOP_DB_USERNAME` — database login
- `SHOP_DB_PASSWORD` — database password

The PHP SQLSRV extension must be enabled. Configure a unique index on the
`email` column to prevent duplicate accounts, and rotate any database
credentials that were previously stored in PHP source files.

Signed-in users can change their own password from `account.php` by entering
their current password and confirming a new password. There is no email-based
recovery flow; a user who has forgotten their password needs an administrator
to help them.

## Microsoft sign-in

The login page has a "Sign in with Microsoft" button, and the Microsoft-hosted
sign-in step can authenticate an account and return to the app.
`login-microsoft.php` starts that redirect, but the application-side callback
is incomplete: `Auth/callback.php` only checks that a `code` parameter exists
and then signs in the same placeholder user (`Microsoft User`) for every
account. It does not exchange or validate the code, verify an identity token,
or retrieve the Microsoft user's profile. The app therefore does not know
which Microsoft account signed in; do not rely on this flow for secure,
account-specific authentication.

If Microsoft Entra ID prompts for Microsoft Authenticator, Entra handles that
MFA challenge during sign-in. The app does not issue or verify Authenticator
codes, and this MFA setup is separate from exchanging and validating the OAuth
code in the callback.

The Microsoft client ID, tenant ID, and redirect URI are currently hard-coded
in `login-microsoft.php`. Although the Entra app registration can have a client
secret and Microsoft Graph permissions configured, this PHP code does not use
the secret, exchange the authorization code for tokens, or call Microsoft
Graph. When completing the integration, keep any client secret in server-side
environment configuration rather than committing it to the repository.

## Antiques shop setup

After sign-in, users land on `shop.php`, where the header links to the catalog,
cart, wishlist, order history, and account management. Stock availability
refreshes while the catalog is open and is checked again during checkout.
Users can manage a session-based cart in `cart.php`. Run
`product_catalog_schema.sql` against the Azure SQL database before deploying
the catalog changes. If the catalog is already installed, rerun this script to
add the product image column. Register your account, then promote it to a
catalog administrator by running this query with your email:

```sql
UPDATE dbo.shopusers SET is_admin = 1 WHERE email = N'your-email@example.com';
```

Sign out and back in after making yourself an administrator. Administrators
can add and edit products, set stock, assign fixed categories, and deactivate
products in `manage_products.php`.

Install PHP dependencies with Composer:

```bash
composer install
```

For local development, start the PHP development server from the repository
root:

```bash
php -S localhost:8000
```

Open `http://localhost:8000/` and confirm that all required environment
variables are configured before using database-backed pages.

## Product images

The catalog supports one image per product. Administrators can upload JPEG,
PNG, or WebP images up to 5 MB from `manage_products.php`; the shop and
wishlist display them. Images are stored in Azure Blob Storage.

Configure these Azure App Settings (environment variables) for the PHP app:

- `SHOP_BLOB_CONTAINER_URL` — HTTPS URL of the product-images container, for example `https://account.blob.core.windows.net/product-images`
- `SHOP_BLOB_UPLOAD_SAS` — container-scoped SAS with create and delete permissions; keep this secret in App Settings and use HTTPS only

Set the container's anonymous access level to **Blob** so shoppers can view
images without being able to list the container. Enable the PHP cURL and
Fileinfo extensions, and allow uploads of at least 5 MB in the PHP configuration.

Run `commerce_schema.sql` after `product_catalog_schema.sql` to add order and
wishlist storage. Customers can save products to a wishlist, choose a clearly
labeled simulated payment method at checkout, and view order status in
`orders.php`. The simulated checkout validates the chosen method and records an
order while deducting stock in one database transaction. It never requests card
details or contacts a payment provider. Administrators can update an order's
status from the same order page; customers see status changes refresh while
their order page is open.
