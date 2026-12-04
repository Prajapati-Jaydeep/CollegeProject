# Password recovery setup

## PHPMailer and Gmail SMTP

Install the declared dependency during deployment:

```powershell
composer install --no-interaction --prefer-dist
```

Composer needs the PHP `zip` extension or an `unzip`/`7z` executable to extract package archives.

PHPMailer connects to `smtp.gmail.com` using STARTTLS on port `587` by default. Port `465` uses implicit TLS. In the Google account used to send mail, enable 2-Step Verification and create an App Password. Do not use the account's normal Gmail password.

Provide these environment variables to PHP/Apache; do not put credentials in source control:

```text
CQ2_SMTP_USERNAME=sender@gmail.com
CQ2_SMTP_APP_PASSWORD=the-16-character-app-password
CQ2_MAIL_FROM=sender@gmail.com
CQ2_MAIL_FROM_NAME=Q2 Academic Community
CQ2_SMTP_HOST=smtp.gmail.com
CQ2_SMTP_PORT=587
```

`CQ2_MAIL_FROM` defaults to `CQ2_SMTP_USERNAME`. With XAMPP, set the variables in the Apache service/virtual-host environment and restart Apache. The app password may be entered with or without spaces.

## OTP storage

The `password_resets` table is already included in `database/cq2_database.sql` for new databases. Apply `sql/password_resets.sql` to existing `cq2_portal` and `cq2_college_*` databases that need recovery. OTPs are stored as password hashes, expire after 10 minutes, allow at most five attempts, and use the row creation time to enforce the 60-second resend cooldown.

This project stores both account roles in the `users` table, scoped by role and college tenant; it does not have separate `admins` and `students` tables. Recovery resolves students through their roster and tenant, and administrators through the tenant-admin/application mappings.

## Session and persistent login

PHP sessions use HttpOnly, SameSite=Lax cookies, with Secure enabled when the request is HTTPS. The recovery flow rotates the session ID when a request starts and after OTP verification. It does not create a persistent login cookie.

If persistent login is added later, issue a random selector and validator. Store only a hash of the validator with the selector in the database; put the selector and raw validator in a Secure, HttpOnly, SameSite cookie. Rotate the validator on use and revoke all persistent tokens after a password reset. Never store the password or a reusable validator in a cookie.
