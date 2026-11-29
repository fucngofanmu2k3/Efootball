# Efootball Store

A PHP and MariaDB website for browsing football products, placing orders, managing inventory and using a community forum.

## Run locally with XAMPP

1. Put the project in `C:\xampp\htdocs\Efootball` and start Apache and MySQL from XAMPP.
2. Import `database.sql` using phpMyAdmin. The script creates `efootball_db` and adds the initial product categories.
3. In `config`, copy `db.example.php` to `db.php`, `email.example.php` to `email.php`, and `payment.example.php` to `payment.php`. Set the local connection details in those copies or through the environment variables listed in the examples.
4. Open `http://localhost/Efootball/`. Register an account through the site. To create a local administrator, set the `role` of that specific account to `admin` in the `users` table using phpMyAdmin, then sign in again. Add products and sizes through Inventory Management.

Mail delivery and the VietQR payment screen require their own local settings. The PHP examples can be committed with the project. Keep the configured copies on your machine.

## Local checks

Use PHP 8.1 or newer with `pdo_mysql`, `fileinfo` and `dom`, and Node.js for the JavaScript checks.

```text
php tests/checkout_regression.php
php tests/pages_regression.php
node tests/cart_regression.js
node tests/validation_regression.js
```
