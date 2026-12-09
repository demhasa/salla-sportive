# Salla Sportive

A gym management web app that replaces the notebook and the spreadsheet: members, memberships, payments, attendance and trainers. Staff work in an admin panel; members have their own area with a QR entry code. The interface is in Albanian.

**Author and owner:** Elvion Hakaj

![Admin dashboard](docs/screenshots/admin-dashboard.png)

| Member area | Entry code | Payment | Phone |
|---|---|---|---|
| ![Member dashboard](docs/screenshots/client-dashboard.png) | ![QR code](docs/screenshots/client-qr.png) | ![Payment form](docs/screenshots/payment.png) | ![Admin on a phone](docs/screenshots/admin-phone.png) |

The people in the screenshots are fictional.

## What it does

**Administrator**

- Dashboard with live figures: active and expired memberships, visits today, people inside now, revenue this month, memberships ending within 7 days.
- Entry desk: type a name, press Enter, and the entry is registered or refused.
- Members: add, edit, delete, search by name, email or phone, filter by status and trainer, full profile.
- Payments: plan, amount, date and method, with a preview of the new expiry date. Search, date filter, totals. The last payment of a member can be cancelled if it was a mistake.
- Attendance: today, history, filter by date and member, exits, QR scanner that uses the camera.
- Trainers with their members, plan prices, own password.

**Member**

- Registers alone, and sees plan, expiry date, days left, status and trainer.
- Own payments, own visits, weekly figures.
- QR entry code that changes every 30 seconds.
- Changes phone number and password.

**Rules enforced on the server**

| Rule | Detail |
|---|---|
| A payment extends the membership | Monthly +1, quarterly +3, annual +12 calendar months |
| Still active | Continues from the current expiry date, so no days are lost |
| Expired or never paid | Starts from the payment date |
| Payment and extension | One database transaction: both or neither. Sending the same form twice charges once |
| Entry | Refused if the membership is expired or unpaid, at the desk and at the scanner. The expiry date itself is still valid |
| Deleting a member | Removes the person and the visits; payments stay without a name, so revenue stays correct |

## Technology

HTML, CSS and JavaScript without a framework or build step, PHP 8.2+ with PDO, MySQL 8+ or MariaDB 10.4+, and a PWA (manifest and service worker). There is nothing to install with npm or Composer.

```
api/index.php       the only PHP file reachable from the web; routes every request
includes/           sessions, security, validation, business rules
  membership.php    payment and entry rules
  routes/           auth, admin, client and qr APIs
  views/            page shells, sent only after the role check
public/             static files: css, js, icons, fonts, sw.js, manifest.json
database/           schema.sql and the optional migration from version 1
bin/setup.php       creates the tables and the administrator
tests/              unit and API tests
```

## Run it locally

You need PHP 8.2+ and MySQL or MariaDB. [XAMPP](https://www.apachefriends.org) has both; on Windows, use `C:\xampp\php\php.exe` if `php` is not found.

1. Create an empty database, for example `salla_sportive` (phpMyAdmin > New, collation `utf8mb4_unicode_ci`).
2. Copy `.env.example` to `.env` and fill in the database values. Generate `APP_KEY` with:
   ```
   php -r "echo bin2hex(random_bytes(32));"
   ```
3. Create the tables, the three plans and your administrator account:
   ```
   php bin/setup.php
   ```
4. Start the app and open <http://localhost:8000>:
   ```
   php -S localhost:8000 -t public api/index.php
   ```

`bin/setup.php` can be run again at any time. With the email of an existing administrator it sets a new password.

The default prices (25, 65 and 220 €) are only starting values. Change them in the panel under **Planet**.

### Environment variables

| Name | Required | Meaning |
|---|---|---|
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` | yes | Database connection |
| `APP_KEY` | yes | 32+ random characters; signs sessions and QR codes |
| `DB_SSL` | hosted databases | `true` encrypts the connection and checks the certificate |
| `DB_SSL_CA` | some providers | The provider's CA certificate: a path, or the text on one line with `\n` |
| `APP_TIMEZONE` | no | Decides what "today" is. Default `Europe/Tirane` |
| `ANTHROPIC_API_KEY` | no | Lets Claude write the weekly motivational message. Only visit counts are sent |

## Deploy to Vercel

Vercel does not run PHP by itself. `vercel.json` uses the community runtime [`vercel-php`](https://github.com/vercel-community/php) (PHP 8.4). Vercel also has no MySQL, so the database has to be hosted somewhere else.

1. **Create a MySQL database** at a provider that accepts connections from the internet, such as Aiven, Railway or TiDB Cloud. Choose a region close to the Vercel function region.
2. **Prepare it from your computer:** put its credentials in your local `.env`, with `DB_SSL=true`, and run `php bin/setup.php`.
3. **Import the repository** in Vercel (Add New > Project). Keep the settings as they are; `vercel.json` contains them.
4. **Add the environment variables** from the table above under Settings > Environment Variables. Use a new `APP_KEY` for production.
5. **Deploy**, open the address and sign in.

Sessions are stored in MySQL because serverless functions have no permanent disk.

If it does not work, look at the function's log in Vercel. `APP_KEY must be set` or a database connection error points to the environment variables. After changing a variable, deploy again.

### Moving data from version 1

`database/migrate_from_legacy.sql` copies members, passwords, trainers, plans, payments and visits from the old tables (`anetaret`, `pagesat`, ...). Make a backup, import the old database into the new server, import `schema.sql`, then this file. The old data is not deleted.

## Security

- `password_hash()` and `password_verify()`; a password change signs out every other device.
- Every API route checks session and role on the server. The member API takes the user id only from the session, so there is no id to tamper with.
- CSRF token on every change; `HttpOnly`, `SameSite=Lax` and (on HTTPS) `Secure` cookies; a new session id at login.
- Prepared statements everywhere; all output is escaped by default; a strict Content Security Policy without inline scripts or third-party hosts.
- Login, registration and password changes are throttled. IP addresses are stored only as keyed hashes.
- The service worker stores a fixed list of static files. Pages and API answers with personal data are never cached.
- `.env` is ignored by Git and by Vercel uploads.

## Tests

```
php tests/unit.php
php tests/api.php
```

`tests/api.php` starts the app and checks it over HTTP: roles, every payment rule, entry, QR codes, privacy between members, throttling. It uses the server from `.env`, but its own database, `salla_test`, which it deletes and creates each time. GitHub Actions runs both on every push, on PHP 8.4 and MySQL 8.

## Ideas for later

- Revenue charts and deeper payment and attendance analytics.
- A receptionist role: add it to the `role` column and to the `require_role()` calls it may use.
- Email: password reset, expiry reminders.
- A captcha on registration if spam becomes a problem.

## Credits

Copyright © 2026 Elvion Hakaj. Bundled third-party work is listed in [THIRD_PARTY_LICENSES.md](THIRD_PARTY_LICENSES.md).
