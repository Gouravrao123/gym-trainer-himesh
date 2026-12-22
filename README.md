# Trainer Studio (stage 1)
Needs PHP 8.2+ (pdo_mysql, mbstring), MySQL 8+, Apache with HTTPS.

## cPanel setup
1. Upload the folder outside `public_html`; point the domain's document root at `public/`.
2. In phpMyAdmin, import `database/database.sql`. cPanel usually prefixes database names: create the database first, then delete the first line of the file.
3. Create a database user with only SELECT, INSERT, UPDATE, DELETE.
4. Copy `.env.example` to `.env`, fill it in, chmod 600. Make `storage/logs` writable (750).
5. In Terminal run `php bin/create_trainer.php`.
6. Turn on AutoSSL. Back up the database daily, encrypted, and keep a copy off the server.

## Working now
Sign in/out, registration, password change, trainer client list/search/add/activate, client weight log and chart.

## Not built yet
Password reset, profiles and editing, workouts, diets, memberships, payments and receipts, appointments, enquiries, announcements, progress photos and uploads, public content pages, revenue charts, mobile bottom navigation, custom error pages, automated tests. Their tables exist in most cases.
