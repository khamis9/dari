# Deploying Dari

Two ways to put the app online: **(A)** a VPS with Nginx, PHP and MySQL, or **(B)** shared hosting with
cPanel. Both end behind **Cloudflare** with SSL set to **Full (strict)**. Do the steps in order.

## What the server needs

| | |
|---|---|
| PHP | **8.4 or newer** (the minimum; `composer.json` requires `^8.4`) |
| PHP extensions | ctype, curl, dom, fileinfo, filter, hash, iconv, json, mbstring, openssl, pcre, pdo_mysql, session, tokenizer, xml, zip, zlib. Optional, faster Web Push: gmp or bcmath |
| Database | MySQL 8.0+ or MariaDB 10.6+, utf8mb4 |
| Tools | Composer 2, `mysqldump` (daily backup). Node 22 only where the front end is built (can be your own computer) |
| Cron | one line, every minute (step 8) |

Settings live in `.env`; `.env.example` is a complete production template with a comment on every value.

---

## A. VPS (Ubuntu 24.04, Nginx, PHP-FPM, MySQL)

### 1. Packages

```bash
sudo add-apt-repository ppa:ondrej/php -y && sudo apt update
sudo apt install -y nginx mysql-server unzip git \
  php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-gmp php8.4-zip
# Composer: https://getcomposer.org/download/ (install to /usr/local/bin/composer)
# Node 22 (to build the front end on the server): https://github.com/nodesource/distributions
```

### 2. Database

```bash
sudo mysql
```
```sql
CREATE DATABASE dari CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'dari'@'localhost' IDENTIFIED BY 'a-long-random-password';
GRANT ALL PRIVILEGES ON dari.* TO 'dari'@'localhost';
FLUSH PRIVILEGES;
```

### 3. Code

```bash
sudo mkdir -p /var/www/dari && sudo chown $USER:www-data /var/www/dari
git clone <repository-url> /var/www/dari
cd /var/www/dari
composer install --no-dev --optimize-autoloader
npm ci && npm run build          # or build on your computer and upload public/build
cp .env.example .env
php artisan key:generate
```

### 4. `.env`

Edit `.env` (`nano .env`):

- `APP_URL=https://your-domain` (https, no trailing slash)
- `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` from step 2
- `ADMIN_NAME`, `ADMIN_USERNAME`, `ADMIN_PHONE`, `ADMIN_PASSWORD` (step 9)
- `TRUSTED_PROXIES` (step 7)
- Keep: `APP_ENV=production`, `APP_DEBUG=false`, `APP_TIMEZONE=UTC`, `SESSION_SECURE_COOKIE=true`,
  `QUEUE_CONNECTION=database`, `MONTHLY_REMINDER_AT=10:00`

Then:

```bash
php artisan migrate --force
php artisan storage:link
php artisan optimize            # caches config, routes, views and events
```

### 5. File permissions

The web server (`www-data`) writes only to `storage/` and `bootstrap/cache/`; `.env` is readable by it and nobody else.

```bash
cd /var/www/dari
sudo chown -R $USER:www-data .
find . -type d -exec chmod 755 {} \;
find . -type f -exec chmod 644 {} \;
chmod -R ug+rwX storage bootstrap/cache
chmod 640 .env
chmod 750 storage/app/private      # backups live here
```

### 6. Nginx

PHP must accept the uploads too (`public/.user.ini` sets this; PHP re-reads it every 5 minutes):
`upload_max_filesize = 6M`, `post_max_size = 40M`.

`/etc/nginx/sites-available/dari`:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name your-domain;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name your-domain;
    root /var/www/dari/public;
    index index.php;

    ssl_certificate     /etc/ssl/cloudflare/your-domain.pem;   # step 7
    ssl_certificate_key /etc/ssl/cloudflare/your-domain.key;

    client_max_body_size 40M;   # photos: up to 6 of 5 MB are uploaded together
    charset utf-8;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    # The service worker must never be cached by the browser for long.
    location = /sw.js { add_header Cache-Control "no-cache"; try_files $uri =404; }

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* { deny all; }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/dari /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

### 7. Cloudflare DNS and SSL (Full strict)

1. Add the domain to Cloudflare and switch the registrar's nameservers to the two Cloudflare gives you.
2. **DNS**: an `A` record for the domain (and `AAAA` if the VPS has IPv6) pointing to the VPS IP, **Proxied** (orange cloud).
3. **Origin certificate**: Cloudflare → SSL/TLS → Origin Server → *Create Certificate* (default settings, 15 years).
   Save the certificate as `/etc/ssl/cloudflare/your-domain.pem` and the private key as
   `/etc/ssl/cloudflare/your-domain.key` (`sudo chmod 600` the key), then `sudo systemctl reload nginx`.
4. **SSL/TLS → Overview**: mode **Full (strict)**.
5. **SSL/TLS → Edge Certificates**: *Always Use HTTPS* on. HSTS can stay off there: the app sends it itself.
6. **Firewall** (recommended): accept ports 80/443 only from Cloudflare (`ufw` rules from
   <https://www.cloudflare.com/ips/>). Then set `TRUSTED_PROXIES=*` in `.env`.
   Without that firewall, list Cloudflare's ranges instead (check the current list at <https://www.cloudflare.com/ips/>):

   ```
   TRUSTED_PROXIES=173.245.48.0/20,103.21.244.0/22,103.22.200.0/22,103.31.4.0/22,141.101.64.0/18,108.162.192.0/18,190.93.240.0/20,188.114.96.0/20,197.234.240.0/22,198.41.128.0/17,162.158.0.0/15,104.16.0.0/13,104.24.0.0/14,172.64.0.0/13,131.0.72.0/22,2400:cb00::/32,2606:4700::/32,2803:f800::/32,2405:b500::/32,2405:8100::/32,2a06:98c0::/29,2c0f:f248::/32
   ```

   This is what lets login throttling see each visitor's own IP instead of Cloudflare's.
   Run `php artisan optimize` after changing `.env`.

### 8. Cron: the only one

Everything scheduled (Web Push queue, monthly balance reminder, daily backup) runs from one entry.
`crontab -e` as the user that owns the files:

```
* * * * * cd /var/www/dari && php artisan schedule:run >> /dev/null 2>&1
```

Check it: `php artisan schedule:list` shows `backup:database` (03:00), `notifications:monthly-reminder`
(last day of the month, `MONTHLY_REMINDER_AT`) and `queue:work` (every minute).

### 9. First admin

The seeder creates the admin from `ADMIN_*` in `.env`, and nothing else: no demo owners, buildings or money,
in any environment. In production the password needs 12+ characters with upper and lower case, a number and
a symbol, and must not appear in a known data breach.

```bash
php artisan db:seed --force
```

Then remove `ADMIN_PASSWORD` from `.env` and run `php artisan optimize` (running the seeder again never
changes an existing admin's password). Log in at `https://your-domain` with the username or phone and that password.

### 10. Phone notifications (VAPID keys)

Once per environment (production gets its own pair; never reuse your local keys):

```bash
php artisan webpush:vapid --force   # writes VAPID_PUBLIC_KEY and VAPID_PRIVATE_KEY to .env (--force: production)
php artisan optimize
```

- The private key exists only in `.env`. Never commit it. Changing the keys later disconnects every phone that turned notifications on.
- `VAPID_SUBJECT` defaults to `APP_URL` (must be https; Apple rejects `localhost`).
- **Generating on Windows** (then copying both lines to the server's `.env`): PHP needs OpenSSL's config file.
  In PowerShell, with Herd:
  ```powershell
  $env:OPENSSL_CONF = "$HOME\.config\herd\bin\php84\extras\ssl\openssl.cnf"
  php artisan webpush:vapid --show
  ```
  (`php85` instead of `php84` if that is the PHP you run.)

Without keys the app still works; notifications stay in the app only. More in `docs/notifications.md`.

### 11. Check

- `https://your-domain/up` answers 200.
- Log in as the admin, add a building with a photo (checks `storage:link` and permissions).
- Photo uploads: go through [Photo uploads: check after every deploy](#photo-uploads-check-after-every-deploy).
- `php artisan backup:database` once by hand: it prints the two files it wrote (database and uploads).

---

## B. Shared hosting with cPanel

Same app, done through cPanel. Paths below use `/home/USER/dari`; replace `USER`.

1. **PHP version**: cPanel → *MultiPHP Manager* (or *Select PHP Version*): set the domain to **PHP 8.4**.
   In *Select PHP Version → Extensions* make sure pdo_mysql, mbstring, curl, openssl, fileinfo, xml (dom), and gmp
   or bcmath are ticked.
2. **Database**: *MySQL Databases*: create a database and a user, add the user with **All Privileges**.
   Note the full names (cPanel prefixes them: `USER_dari`).
3. **Build on your computer** (shared hosts rarely have Node, often not Composer either), with PHP 8.4:
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   ```
   Zip the project **including** `vendor/` and `public/build/`, **without** `node_modules/`, `.env`, `.git/`
   and `database/database.sqlite`.
4. **Upload**: *File Manager*: upload the zip to `/home/USER/` and extract it to `/home/USER/dari`.
   The app must be **outside** `public_html`; only its `public/` folder is served.
5. **Point the domain at `public/`**: *Domains* → your domain → *Manage* → Document Root `dari/public`.
   If the main domain's root cannot be changed: rename `public_html` to `public_html_old`, then in *Terminal*:
   `ln -s /home/USER/dari/public /home/USER/public_html`.
6. **`.env`**: in File Manager copy `.env.example` to `.env` and edit it as in A.4 (DB names with the cPanel prefix,
   `DB_HOST=localhost`). Set its permissions to `600`.
7. **Commands**: cPanel → *Terminal* (or SSH):
   ```bash
   cd ~/dari
   php artisan key:generate
   php artisan migrate --force
   php artisan storage:link
   php artisan db:seed --force          # first admin, see A.9
   php artisan webpush:vapid --force    # see A.10
   php artisan optimize
   ```
   If `php` is not PHP 8.4 there, use the full path, e.g. `/opt/cpanel/ea-php84/root/usr/bin/php`.
   If `storage:link` fails (symlinks disabled): `ln -s ~/dari/storage/app/public ~/dari/public/storage`.
8. **Permissions**: on cPanel PHP runs as your own user: folders `755`, files `644`, `.env` `600`,
   `storage/app/private` `700`. Nothing needs 777.
9. **Cron**: *Cron Jobs* → *Add New Cron Job*, Common Settings *Once Per Minute*, command:
   ```
   cd /home/USER/dari && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
   ```
   (use the PHP 8.4 path from step 7 if `/usr/local/bin/php` is another version).
10. **SSL and Cloudflare**: first let cPanel issue a certificate (*SSL/TLS Status* → *Run AutoSSL*) while the DNS
    still points straight at the host. Then add the domain to Cloudflare as in A.7 (A record to the host's IP,
    proxied, **Full (strict)**, Always Use HTTPS). If AutoSSL cannot renew once proxied, install a Cloudflare
    Origin Certificate instead: *SSL/TLS* → *Manage SSL sites* → paste the certificate and key.
    Shared hosting has no firewall you control: use the Cloudflare ranges for `TRUSTED_PROXIES` (never `*`).
11. **Backups**: run `php artisan backup:database` once in Terminal. If it reports that `mysqldump` is missing,
    set `BACKUP_MYSQLDUMP` to its full path (`which mysqldump`). If the host blocks running programs from PHP,
    rely on cPanel's own *Backup* (daily, download them) and tell your host.

---

## Photos

Building photos are in `storage/app/public`, announcement photos (private, served only to their readers) in
`storage/app/private/announcements`. The daily backup includes both.

## Photo uploads: check after every deploy

A photo goes up in two steps: the browser sends it to a temporary folder as soon as it is picked, then the
form saves it. If the server refuses the first step, the admin sees "This photo could not be uploaded. Try
again, or choose a smaller photo." under the photo button, whatever the photo. Check after the first deploy, after
every PHP upgrade, and after moving host:

1. **PHP's upload settings, as the web server runs PHP** (the command line can read another php.ini). VPS:
   ```bash
   php-fpm8.4 -i | grep -E 'file_uploads|upload_tmp_dir|upload_max_filesize|post_max_size|max_file_uploads'
   ```
   cPanel: *MultiPHP INI Editor* (or *Select PHP Version → Options*) for the domain. You need:

   | Setting | Value |
   |---|---|
   | `file_uploads` | On |
   | `upload_max_filesize` | 6M or more (a photo is at most 5 MB) |
   | `post_max_size` | 40M or more (up to 6 photos are sent together) |
   | `max_file_uploads` | 6 or more (default 20) |
   | `upload_tmp_dir` | empty (the system's `/tmp`) or a folder that exists |

   `public/.user.ini` sets the two sizes, but only where PHP runs as FPM or CGI and the host allows it; if the
   values above stay lower, set them in the PHP-FPM pool or the host's PHP settings instead.
2. **The temporary folder is writable by the PHP user** (`www-data` on the VPS, your own user on cPanel):
   ```bash
   sudo -u www-data php -r '$d = ini_get("upload_tmp_dir") ?: sys_get_temp_dir(); echo $d, is_writable($d) ? " writable" : " NOT WRITABLE", PHP_EOL;'
   sudo -u www-data test -w storage/app/private && echo "storage/app/private writable"
   ```
   (cPanel: run the same `php -r` line in *Terminal*, without `sudo -u www-data`.) Uploads wait in
   `storage/app/private/livewire-tmp` until the form is saved; building photos end in `storage/app/public`,
   announcement photos in `storage/app/private/announcements`.
3. **Nginx and Cloudflare let the request through**: `client_max_body_size 40M` (step A.6); Cloudflare's plans
   accept at least 100 MB per request.
4. **Try it**: as the admin, add a building photo, then an announcement with two photos and a "before" and
   "after" photo. Open the announcement as one of the building's owners: the photos show.

If it still fails, `storage/logs/laravel.log` and the PHP-FPM / Nginx error logs (`/var/log/nginx/error.log`,
cPanel *Errors*) name the cause: "413 Request Entity Too Large" is Nginx's limit, "failed to open stream" or
"Permission denied" a folder that is not writable, "POST Content-Length exceeds the limit" `post_max_size`.

## Daily backup

`php artisan backup:database` runs every night at `BACKUP_AT` (03:00 Beirut) from the cron line and writes two
files in `storage/app/private/backups/`:

- `backup-YYYY-MM-DD-HHMMSS.sql.gz`: a gzipped `mysqldump` (consistent snapshot, no table locks).
- `backup-YYYY-MM-DD-HHMMSS-files.zip`: every uploaded file under `storage/app` (building photos, announcement
  photos), without the backups themselves.

Backups older than `BACKUP_KEEP_DAYS` (14) are deleted. They are never served over the web. Each zip is a full
copy, so keep free disk space for about 15 times the size of the photos.

**Keep copies off the server**: a backup on the same disk does not survive losing the server. At least weekly,
download the newest two files (SFTP, or cPanel File Manager), or pull them from another machine:
```bash
rsync -a user@server:/var/www/dari/storage/app/private/backups/ ~/dari-backups/
```

**Restore** (into an empty database, or after `php artisan down`):
```bash
gunzip < backup-2026-12-08-030000.sql.gz | mysql -u dari -p dari
unzip -o backup-2026-12-08-030000-files.zip -d storage/app     # the photos
php artisan optimize:clear && php artisan up
```

## Updating the app later

```bash
cd /var/www/dari                      # ~/dari on cPanel
php artisan down --retry=60            # visitors see the "Back soon" page
php artisan backup:database            # a fresh backup before migrating
git pull                               # cPanel: upload and extract the new zip over the old files (keep .env and storage/)
composer install --no-dev --optimize-autoloader
npm ci && npm run build                # cPanel: build locally, public/build is in the zip
php artisan migrate --force
php artisan optimize
php artisan up
```

Queue workers are started by the scheduler every minute and exit when done, so they pick up the new code by
themselves; nothing to restart.

## Security checklist

- `APP_ENV=production`, `APP_DEBUG=false`: errors show the branded pages, never details. Logs: `storage/logs` (14 days).
- HTTPS only: the app makes every link `https://`, sends HSTS, and its session cookie is `Secure`, `HttpOnly`, `SameSite=Lax`.
- `.env` is never in git or in `public/`; the web root is `public/` only.
- Login is limited to 5 tries a minute per account and 20 per IP. A new password (set by the owner or by the admin)
  logs that user out everywhere else.

## Demo data: local only

`php artisan demo:showcase` fills a database with a year of fictional data (buildings, clients, tenants, payments,
maintenance, photos...) so every screen looks used, for screenshots in the user guides. **Never run it on the
server.** It wipes the whole database first (after a confirmation; `--force` skips it) and refuses to run when
`APP_ENV=production`. Do not set `DEMO_PASSWORD` in the production `.env`.
The main admin comes from `ADMIN_*` in `.env`, and one client who owes money gets `DEMO_OWNER_PHONE`; both are in the
table of logins it prints at the end.
