# Deploying FigureEdu on cPanel shared hosting

FigureEdu runs on ordinary cPanel hosting: PHP, MySQL, cron and an SSL
certificate. No Node process runs on the server; build the front-end
assets on your computer (or in CI) and upload them.

## 1. What you need

- cPanel with **PHP 8.3** (MultiPHP Manager) and these extensions: bcmath,
  ctype, curl, fileinfo, gd, intl, mbstring, openssl, pdo_mysql, tokenizer,
  xml, zip.
- **MySQL 8** (or MariaDB 10.6+) database and user.
- **SSH access** (Terminal in cPanel) and Composer. If `composer` is not on
  the path, download `composer.phar` into your home folder.
- A domain for the platform, e.g. `figureedu.ng`, with a **wildcard
  subdomain** `*.figureedu.ng` pointing at the same folder, because each
  school lives at `{slug}.figureedu.ng` and the back office at
  `admin.figureedu.ng`.

## 2. Build and upload

On your computer:

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
```

Upload the whole project (including `vendor/` and `public/build/`) to a
folder **outside** `public_html`, e.g. `~/figureedu`. Do not upload
`node_modules/`, `.env` or `storage/backups/`.

## 3. Point the domain at `public/`

In cPanel, Domains: set the document root of the platform domain and of
the wildcard subdomain `*.figureedu.ng` to `~/figureedu/public`. If your
host will not let you change the document root, replace `public_html` with
a symlink:

```bash
mv ~/public_html ~/public_html.old && ln -s ~/figureedu/public ~/public_html
```

Schools with their own domain (e.g. `portal.greenfieldschool.ng`): add it
in cPanel as an Addon Domain with the same document root, then add it to
the school in the back office (Schools, the school, Domains).

## 4. SSL

Use cPanel's **AutoSSL** (Let's Encrypt or Sectigo). Wildcard certificates
need DNS validation; most cPanel hosts issue them automatically when the
DNS is on the same server. Otherwise add each school subdomain explicitly
in Domains so AutoSSL covers it. Check that `https://admin.figureedu.ng`
and `https://demo.figureedu.ng` both show a valid padlock before going live.

## 5. Environment

Copy `.env.example` to `.env` in `~/figureedu` and set at least:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://figureedu.ng
PLATFORM_DOMAIN=figureedu.ng
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=true

DB_CONNECTION=mysql
DB_HOST=localhost
DB_DATABASE=cpaneluser_figureedu
DB_USERNAME=cpaneluser_figureedu
DB_PASSWORD=...

QUEUE_CONNECTION=database
CACHE_STORE=database
MAIL_MAILER=smtp            # cPanel mail or an SMTP provider

PAYSTACK_PUBLIC_KEY=pk_live_...
PAYSTACK_SECRET_KEY=sk_live_...
WHATSAPP_DRIVER=cloud       # and the WHATSAPP_* values
SMS_DRIVER=termii           # and TERMII_API_KEY, TERMII_SENDER_ID

SUPPORT_ONCALL_PHONE=+234...
BACKUP_DRIVER=ftp           # or s3: somewhere that is not this server
```

Then, in the project folder:

```bash
php artisan key:generate
php artisan migrate --force
php artisan figureedu:sync-roles
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Create the first Figuraid admin with `php artisan tinker`, then add
schools from `https://admin.figureedu.ng`.

## 6. Cron: scheduler and queue

Shared hosting has no long-running workers, so cron runs both the
scheduler and the queue. In cPanel, Cron Jobs, add (with your own path):

```cron
* * * * * cd ~/figureedu && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
* * * * * cd ~/figureedu && /usr/local/bin/php artisan queue:work --stop-when-empty --max-time=55 --tries=3 >> /dev/null 2>&1
```

The scheduler runs: fee reminders (10:00), backups (02:00), the Paystack
re-check for missed payments (06:00) and FigureEdu billing reminders and
read-only enforcement (09:00), all Lagos time. The queue sends WhatsApp
and SMS messages and builds report-card batches.

Use the full PHP path your host shows in MultiPHP (often
`/usr/local/bin/ea-php83` or `/opt/cpanel/ea-php83/root/usr/bin/php`).

## 7. Backups

`php artisan figureedu:backup` dumps MySQL (with `mysqldump`, gzipped) and
zips uploaded files to the `backups` disk, keeping 14 days
(`BACKUP_KEEP_DAYS`). Point the disk at storage **off this server**:

- FTP to another host: `BACKUP_DRIVER=ftp` and add `host`, `username`,
  `password`, `root` to the `backups` disk in `config/filesystems.php`
  (needs `composer require league/flysystem-ftp`).
- S3-compatible (AWS, Backblaze, Cloudflare R2): `BACKUP_DRIVER=s3` with
  the bucket settings (needs `league/flysystem-aws-s3-v3`).

**Restore drill** (do it before go-live and once a term): create an empty
database, `gunzip -c database-YYYY-MM-DD_HHMMSS.sql.gz | mysql -u user -p
newdb`, unzip the files archive into `storage/`, point a test copy's
`.env` at it and sign in.

## 8. Paystack

In the Paystack dashboard, Settings, API Keys and Webhooks, set the webhook
URL to `https://figureedu.ng/webhooks/paystack`. Each school's subaccount
code goes in its settings so fees settle to the school.

## 9. Updating

```bash
php artisan down
# upload the new build (vendor/ and public/build/ included)
php artisan migrate --force
php artisan figureedu:sync-roles
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart
php artisan up
```

## 10. Go-live checklist per school

1. Create the school in the back office (plan, modules, founding discount).
2. On the monthly visit, the proprietor works through **Getting started**
   on the dashboard: logo, classes, staff logins, subject teachers, student
   import, fees, invoices, parents invited.
3. Test a ₦100 Paystack payment end to end, then refund it.
4. Each role takes its guided tour (the health view shows who has not).
5. Record the visit in the back office; the proprietor signs it off.
