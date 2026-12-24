# Security

This document describes the security features and deployment requirements of Auraliya Luxe. It is not a substitute for reviewing the application and infrastructure before handling real customer data.

## Application protections

- Customer and administrator passwords are stored using PHP's `password_hash()` and checked with `password_verify()`. New passwords must be at least 12 characters. Login failures are throttled per account and client address.
- Sessions use HttpOnly and SameSite=Lax cookies, strict session IDs, session ID rotation after authentication, and idle and absolute expiry limits. Set up HTTPS so secure cookies are enabled.
- Forms and JSON endpoints validate CSRF tokens. SQL uses prepared statements, and rendered user content is HTML-escaped.
- Responses set a Content Security Policy and browser security headers. Do not add third-party scripts or loosen the policy without reviewing the impact.
- Image uploads are checked by detected MIME type and image dimensions, stored under random names, and restricted to JPEG, PNG, and WebP. The Apache uploads rules block script execution; configure equivalent restrictions if using Nginx or another server.
- Social sign-in validates OAuth state; Google and X also use PKCE. Provider emails do not silently link to existing password accounts.
- PayHere is a hosted checkout. The application encrypts the stored merchant secret with AES-256-GCM and verifies the server notification signature, currency, and amount before recording payment.

## Deployment requirements

- Use HTTPS for every public deployment and configure PHP so `$_SERVER['HTTPS']` reflects the original client connection when TLS terminates at a proxy.
- Keep the SQLite database, SQL files, application secrets, backups, and logs outside the public document root. Apache deployments must allow the included `.htaccess` rules and enable `mod_rewrite`; configure equivalent deny rules in Nginx or other servers.
- Keep database credentials, OAuth secrets, `APP_ENCRYPTION_KEY`, and payment credentials out of source control and web-accessible files. Use a least-privilege database account. Back up `APP_ENCRYPTION_KEY` securely and keep it stable; losing it prevents decrypting saved PayHere credentials.
- Keep uploaded files non-executable and writable only by the application account. Set PHP upload limits deliberately and monitor storage usage.
- The PHP built-in server is for local development only. Bind it to `127.0.0.1`; it does not apply `.htaccess` rules and must not be exposed to a network.
- Create administrator accounts with `php tools/create-admin.php`; no default administrator credentials are installed. Replace the starter policy text before deployment and review payment, privacy, and account-recovery procedures for the production business.

## Reporting a vulnerability

Do not post credentials, customer data, or exploit details in a public issue. Use the repository's private vulnerability reporting feature if it is enabled; otherwise contact the repository maintainers privately before sharing sensitive details.
