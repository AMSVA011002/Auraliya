# Auraliya Luxe

A modern Sri Lankan batik storefront with product galleries, customer accounts, order tracking, social sign-in, and a protected store-management dashboard. Built with PHP, MySQL, Bootstrap, CSS, and vanilla JavaScript.

## Requirements

- PHP 8.1+ with `pdo_mysql`, `fileinfo`, and `openssl` enabled
- `allow_url_fopen=On` for Google, Facebook, and X OAuth HTTP requests
- MySQL 8.4+ for a regular install; `pdo_sqlite` is optional for local previews
- Writable `uploads/products` and `uploads/profiles` directories
- Bootstrap 5.3.9 and Bootstrap Icons 1.13.2 are loaded from jsDelivr
- HTTPS for production deployments

## Run with MySQL

1. For a fresh install, create the database and full schema:

   ```sh
   mysql -u root -p < database/schema.sql
   ```

   The schema seeds four starter products. To add the remaining sample items for a 100-product local catalog, run this from the project directory:

   ```sh
   php tools/seed-sample-products.php
   ```

   On XAMPP, use `C:\xampp\php\php.exe tools\seed-sample-products.php`. The seeder is safe to re-run; it skips sample SKUs that already exist.

2. Set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASSWORD` if the defaults (`127.0.0.1`, `3306`, `auraliya_luxe`, `root`, and an empty password) do not apply. Use a dedicated database account outside local development.

3. If upgrading an existing database, back it up first. For the original minimal schema, run both migrations in order:

   ```sh
   mysql -u root -p auraliya_luxe < database/upgrade.sql
   mysql -u root -p auraliya_luxe < database/upgrade-store-expansion.sql
   ```

   If the existing database already has customer accounts and the expanded product/order schema, run only `upgrade-store-expansion.sql`. Migrations are one-time operations; do not re-run them.

   Existing installations should also apply the login-throttling migration:

   ```sh
   mysql -u root -p auraliya_luxe < database/upgrade-security.sql
   ```

   Existing installations should also apply the admin profile image migration once:

   ```sh
   mysql -u root -p < database/upgrade-admin-profile.sql
   ```

   Apply the catalog-management migration once to enable editable categories and the shared artwork library:

   ```sh
   mysql -u root -p < database/upgrade-catalog-management.sql
   ```

   Apply the newsletter unsubscribe-token migration once before using promotional email on an existing database:

   ```sh
   mysql -u root -p < database/upgrade-newsletter-unsubscribe.sql
   ```

4. Create the first admin account from a terminal. No default admin credentials are installed:

   ```sh
   php tools/create-admin.php admin@example.com "Store Manager" "Use-a-unique-password-12"
   ```

5. Configure a stable application key and canonical URL in the PHP process environment. Keep these out of source control:

   ```powershell
   $env:APP_BASE_URL = "http://127.0.0.1:8000"
   $env:APP_ENCRYPTION_KEY = (& php -r "echo base64_encode(random_bytes(32));")
   ```

   Keep the same `APP_ENCRYPTION_KEY` after saving PayHere credentials or SMTP passwords, and back it up securely. Changing or losing it makes stored secrets unreadable. Use an HTTPS `APP_BASE_URL` in production.

6. Start PHP from the project directory and open the storefront:

   ```sh
   php -S 127.0.0.1:8000
   ```

   Storefront: <http://127.0.0.1:8000> · Admin: <http://127.0.0.1:8000/admin/login.php>

### Local-only XAMPP demo accounts

For local development only, create this sample admin from the project directory:

```powershell
C:\xampp\php\php.exe tools\create-admin.php demo.admin@example.test "Preview Administrator" "Local-Preview-Only-2026!"
```

Create the sample customer once through <http://localhost/register.php> using first name `Preview`, last name `Customer`, email `preview.customer@example.test`, and password `Local-Customer-Only-2026!`.

| Account | Sign-in page | Email | Password |
| --- | --- | --- | --- |
| Admin | <http://localhost/admin/login.php> | `demo.admin@example.test` | `Local-Preview-Only-2026!` |
| Customer | <http://localhost/login.php> | `preview.customer@example.test` | `Local-Customer-Only-2026!` |

These are public sample credentials for a local, non-production XAMPP instance only. They are not added by `database/schema.sql`. Never use them on a public or production deployment; remove these accounts before exposing a local instance to a network.

## Local preview with SQLite

MySQL remains the default and recommended database. For a local preview, enable PHP's `pdo_sqlite`, `fileinfo`, and `openssl` extensions and set `DB_DSN` to a database file outside the web root:

```powershell
$env:DB_DSN = "sqlite:$env:TEMP\auraliya-local.sqlite"
$env:APP_BASE_URL = "http://127.0.0.1:8000"
php tools\init-sqlite.php
php tools\seed-sample-products.php
php tools\create-admin.php admin@example.com "Store Manager" "Use-a-unique-password-12"
php -S 127.0.0.1:8000
```

`tools/init-sqlite.php` initializes a new database or upgrades an existing preview database with the current payment, gallery, category, artwork-library, customer/admin profile-image, tracking, and newsletter unsubscribe schema. Existing product categories are added to the managed category list. Keep the SQLite file outside the web root.

The preview creates sample products, but no accounts. To add a local sample admin after initializing the database, run:

```powershell
php tools\create-admin.php demo.admin@example.test "Preview Administrator" "Local-Preview-Only-2026!"
```

Sign in at <http://127.0.0.1:8000/admin/login.php> with `demo.admin@example.test` / `Local-Preview-Only-2026!`. To try customer sign-in, create an account at <http://127.0.0.1:8000/register.php> using `preview.customer@example.test` / `Local-Customer-Only-2026!`. These are sample values for a loopback-only preview; they are not pre-seeded accounts and must never be used on a public deployment.

Keep the preview bound to `127.0.0.1`; PHP's development server does not apply Apache `.htaccess` protections and is not suitable for a public or production deployment.

## Store management

- The admin dashboard manages products, inventory, customer accounts, orders, payment methods, storefront copy, policy pages, and contact messages.
- Admins can add, rename, and remove product categories from **Categories**. Categories used by products must be reassigned before removal.
- Reusable product artwork is managed in **Artwork library**; images can be added, renamed, replaced, and removed when no product uses them. Product forms and product galleries can select library artwork.
- New products receive a unique SKU generated from their name. Admins can upload up to 20 JPEG, PNG, or WebP images per product in the product form, preview them, and tick one to select the cover. Uploaded product photos are stored under `uploads/products/<SKU>/` and named `AureliaLuxe_<product-name>_<sequence>.<extension>`. Each image must be smaller than 4 MB and no larger than 8,000 × 8,000 pixels.
- Admins can update their own name, sign-in email, and profile photo from the dashboard profile page, and can change their password after confirming the current password. They can also create additional admin accounts from **Admin users**.
- Product galleries support up to 20 JPEG, PNG, or WebP images per product. Each upload must be **smaller than 4 MB** and no larger than 8,000 × 8,000 pixels. Customers may upload or remove a profile photo under the same per-image limit.
- PHP upload settings must allow 20 files and a request body large enough for a full gallery. A suitable starting point is `upload_max_filesize=4M`, `post_max_size=90M`, and `max_file_uploads=20`.
- Ensure the web server can write to both upload folders and blocks script execution there. The included `uploads/.htaccess` protects Apache deployments; configure equivalent rules in Nginx or another server. Uploaded files are ignored by Git.
- PHP responses set a restrictive Content Security Policy and standard browser security headers. Sessions use HttpOnly, SameSite=Lax cookies, secure cookies over HTTPS, and expire after 30 minutes idle or 12 hours total. If TLS terminates at a reverse proxy, configure PHP so `$_SERVER['HTTPS']` correctly reflects the secure client connection.
- Customer and admin password sign-ins are rate-limited per account and client address: five failed attempts within 15 minutes trigger a 15-minute cooldown. Successful sign-in clears the corresponding failure record.
- Customers can edit their details, review order history, and follow the tracking number/link added by an admin. Order status changes are recorded in the order timeline.
- Editable About, Privacy, Terms, Shipping, and Returns pages are seeded with starter copy. Policy text is a draft template, not legal advice; replace it with details reviewed for your business before publishing.
- Contact-form submissions are stored in the admin Messages inbox.
- **Email settings** manages separate SMTP profiles for customer/admin notifications and promotional campaigns. A profile sends only when all required connection fields and its SMTP password are configured.
- Admins can send image-attached promotional emails from **Messages** to newsletter subscribers, subscribed customer accounts, or both. Customer accounts that have not separately subscribed to the newsletter are excluded. Each address receives an individual email with an unsubscribe link.
- See [SECURITY.md](SECURITY.md) for security controls and deployment guidance.

## Email delivery setup

Install the mailer dependency from the project directory:

```powershell
composer install
```

Set `APP_ENCRYPTION_KEY` and `APP_BASE_URL` in the PHP/Apache process as described above, then sign in as an admin and open **Email settings**. Enter the SMTP server, port, encryption mode, authentication username, sender address/name, and password for each profile you want to use. SMTP passwords are encrypted in the database with `APP_ENCRYPTION_KEY` and are never displayed again.

The **Customer and admin notifications** profile sends order confirmations, customer order/payment updates, new-order alerts, contact-form alerts, and customer acknowledgements. Set its admin recipient to the mailbox that should receive store alerts. The **Promotional campaigns** profile is separate and is used only by campaigns sent from **Messages**. Leave either profile incomplete to disable its email sending.

For the supplied mailbox, use `mail.susithavirajaravindatest.xyz`, SMTP port `465`, and SSL/TLS with the mailbox address as the SMTP username; enter its password in the admin form. IMAP and POP3 settings are not needed for outbound mail. Use the SMTP details supplied by your email provider and an HTTPS `APP_BASE_URL` in production. Promotional sends require a valid `APP_BASE_URL` so unsubscribe links work. Promotional images may be attached as JPEG, PNG, or WebP files (up to five, each smaller than 4 MB, with a 15 MB combined limit). Newsletter recipients can remove their address from future campaigns through the included unsubscribe link.

## Payments

Cash on delivery and bank transfer are available as manual methods. Enable or disable them and set bank-transfer instructions under **Admin → Payments**.

PayHere uses its hosted checkout so card details never pass through this app:

1. Enable PHP `openssl` and set `APP_ENCRYPTION_KEY` to a base64-encoded 32-byte key.
2. In **Admin → Payments**, enter the PayHere merchant ID and secret, and select sandbox mode for testing.
3. The application creates the checkout hash server-side and supplies the notification endpoint at `{APP_BASE_URL}/payment/payhere-notify.php`.
4. Payment is marked complete only after the server verifies PayHere's notification signature, currency, and amount. A browser return page is not treated as proof of payment.
5. Test the sandbox end-to-end before switching to live. Keep the encryption key stable and do not rotate merchant credentials while payments are in flight.
6. Unpaid PayHere orders expire after 30 minutes; failed/cancelled notifications release reserved inventory immediately. Schedule `php tools/expire-pending-payhere-orders.php` every 15 minutes in production. New checkout attempts and payment-return visits also expire stale orders, so reservations are reconciled on demand if a scheduler is not configured. If PayHere confirms payment after an order expires, the order remains cancelled and its history flags it for fulfillment or refund review.

The admin payment-status field is for recording/manual reconciliation; refunds must be processed in the PayHere merchant account.

## Social sign-in

Google, Facebook, and X sign-in buttons are shown only when the provider credentials and `APP_BASE_URL` are configured. Add these environment variables to the PHP process:

```text
GOOGLE_CLIENT_ID
GOOGLE_CLIENT_SECRET
FACEBOOK_CLIENT_ID
FACEBOOK_CLIENT_SECRET
X_CLIENT_ID
X_CLIENT_SECRET
APP_BASE_URL
```

Register the matching callback URI with each provider:

```text
{APP_BASE_URL}/auth/callback.php?provider=google
{APP_BASE_URL}/auth/callback.php?provider=facebook
{APP_BASE_URL}/auth/callback.php?provider=x
```

Use HTTPS outside localhost. OAuth state is validated for every callback, and Google/X use PKCE. A provider email is never used to silently attach a social identity to an existing password account: customers must sign into the existing account and explicitly connect the provider from account settings. X does not provide an email address, so new X sign-ins are asked for a contact email.

## Photography credits

The Sri Lankan batik workshop photos are by Peter van der Sluijs and are shared under
[CC BY-SA 3.0](https://creativecommons.org/licenses/by-sa/3.0/):

- [Edges painting batik factory, Sri Lanka](https://commons.wikimedia.org/wiki/File:Edges_painting_batik_factory_Sri_Lanka.JPG)
- [Woman batik painting, Sri Lanka](https://commons.wikimedia.org/wiki/File:Woman_batik_painting_Sri_Lanka.JPG)
- [Batik Sri Lanka](https://commons.wikimedia.org/wiki/File:Batik_Sri_Lanka.JPG)
