# NexaLife

NexaLife is a responsive PHP/MySQL personal life management application.

## Run locally

1. Install XAMPP and start Apache and MySQL.
2. Copy this project folder to `C:\xampp\htdocs\nexalife`.
3. Import `database.sql` with phpMyAdmin (or run it in MySQL).
4. Confirm `config/database.php` uses the local MySQL credentials.
5. Open `http://localhost/nexalife/login.php`.

The default application URL assumes the folder is named `nexalife`. Update all `/nexalife/` paths if installed under another name.

## Demo account

The SQL seed includes `demo@nexalife.test` with password `password`.

## Security

Passwords use PHP `password_hash()`, database access uses PDO prepared statements, CSRF tokens protect forms, and output is HTML-escaped. Document uploads are limited to PDF/JPEG/PNG and 5 MB.

## MongoDB authentication

The application data remains in MySQL. MongoDB support is available separately for features that need authenticated MongoDB access.

1. Install the PHP MongoDB extension and run `composer install` in the project directory.
2. Create a MongoDB user and grant it access to the application database.
3. Set `MONGODB_HOST`, `MONGODB_PORT`, `MONGODB_DATABASE`, `MONGODB_AUTH_DATABASE`, `MONGODB_USERNAME`, and `MONGODB_PASSWORD` for the web/PHP process. Alternatively set `MONGODB_URI` to a complete authenticated MongoDB URI.
4. Open `mongodb-test.php` locally to verify authentication.

For Apache, environment variables can be set in an appropriate virtual-host configuration, for example:

```apache
SetEnv MONGODB_HOST 127.0.0.1
SetEnv MONGODB_PORT 27017
SetEnv MONGODB_DATABASE nexalife
SetEnv MONGODB_AUTH_DATABASE admin
SetEnv MONGODB_USERNAME nexalife_app
SetEnv MONGODB_PASSWORD "replace-with-a-secret"
```

Never commit real database passwords. [config/mongodb.php](config/mongodb.php) does not load [.env.example](.env.example); the example is documentation of the variables expected by PHP's process environment.

## Password reset OTP delivery

Set these variables in the Apache/PHP process environment:

- `TWILIO_ACCOUNT_SID`
- `TWILIO_AUTH_TOKEN`
- `TWILIO_FROM_NUMBER` (a Twilio SMS-enabled sender in E.164 format)

Email OTP delivery uses PHP `mail()`. Configure XAMPP/PHP's mail transport (for example, SMTP via a mail server or sendmail-compatible transport) for production use; OTP delivery will report an error if mail cannot be sent.

## Implemented modules

Authentication/profile, dashboard, tasks, expenses, bills, shopping, documents and goals, plus in-page reminders. This foundation does not claim closed-browser notifications or real payment processing.
