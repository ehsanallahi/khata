# Deploying Khata

A single Linux server: nginx, PHP 8.3-FPM, PostgreSQL 16 and Redis, with a
queue worker and the scheduler. These steps assume Ubuntu 24.04. Adapt the
paths to your setup.

## 1. Server packages

```sh
sudo apt install nginx postgresql-16 redis-server \
  php8.3-fpm php8.3-cli php8.3-pgsql php8.3-intl php8.3-mbstring php8.3-zip \
  php8.3-xml php8.3-bcmath php8.3-gd php8.3-redis php8.3-curl unzip
# Composer 2 and Node 24 from their official installers.
```

`bcmath` is required: the ledger does all money and rate arithmetic with it.

## 2. Database

```sh
sudo -u postgres psql -c "create user khata with password '…';" \
                      -c "create database khata owner khata;"
```

The migrations create the ledger's constraint triggers and the `btree_gist`
extension for an exclusion constraint. `btree_gist` is a trusted extension,
so the database owner can create it. Run the migrations as that owner. Never
grant the app role `session_replication_role` or the superuser privilege
needed to disable triggers: the triggers are what enforce the invariants
when application code has a bug.

The connection pins `timezone=UTC` (`config/database.php`). Leave that pin in
place whatever the server's own time zone is.

## 3. Application

```sh
git clone <repo> /var/www/khata && cd /var/www/khata
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env && php artisan key:generate
```

Set these in `.env`:

| Key | Production value |
| --- | --- |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_URL` | `https://books.example.com` |
| `DB_*` | the database above |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | `redis` |
| `REDIS_HOST` / `REDIS_PASSWORD` | your Redis |
| `SESSION_DOMAIN` | `books.example.com` |
| `SESSION_SECURE_COOKIE` | `true` |
| `SANCTUM_STATEFUL_DOMAINS` | `books.example.com` |
| `MAIL_*` | a real mailer (invoice emails and reminders) |
| `KHATA_DOCUMENTS_DISK`, `KHATA_ATTACHMENTS_DISK` | `s3` or another private disk; never a public one |
| `KHATA_RATES_PROVIDER` | `frankfurter` to fetch ECB rates daily, or empty to enter rates by hand |

Then:

```sh
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Do not run `db:seed` in production: it creates the demo tenant and its
`password` logins.

### The first company

There is no sign-up screen. Create each company and its owner from the
server:

```sh
php artisan tenant:create "Acme Traders" --currency=PKR --fiscal-start=7 \
  --timezone=Asia/Karachi --owner-email=owner@acme.example --owner-name="Ayesha Khan"
```

- The command asks for anything you leave out. It asks for the owner's
  password twice and never takes it as an option, so the password stays out
  of your shell history.
- If the owner's email already belongs to a user, that user becomes the
  owner, and their password is left unchanged. This is how one person owns
  several companies.
- With `--no-interaction` (for scripts), a new owner gets a generated
  password, printed once. Pass it on securely; the owner should change it
  after signing in (click their name at the top right). There is no
  forgotten-password reset yet: a lost password is reset from the server.
- The company starts with the default chart of accounts and the fiscal year
  containing today already open.
- `--currency` is the base currency every report is in. It can't be changed
  later.

## 4. nginx

Point the server root at `public/` and send everything to `index.php`. The
SPA and the API (`/api/v1`) share the domain, which is what Sanctum's cookie
authentication expects. Terminate TLS here.

```nginx
server {
    server_name books.example.com;
    root /var/www/khata/public;
    index index.php;
    client_max_body_size 12m;   # attachments are capped at 10 MB

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
}
```

## 5. Queue worker and scheduler

Invoice PDFs and emails are queued jobs. Run a worker under systemd:

```ini
# /etc/systemd/system/khata-worker.service
[Service]
User=www-data
WorkingDirectory=/var/www/khata
ExecStart=/usr/bin/php artisan queue:work redis --tries=3 --max-time=3600
Restart=always

[Install]
WantedBy=multi-user.target
```

The scheduler runs the nightly `ledger:balances` drift check, the daily
exchange-rate fetch (when a provider is set) and the idempotency-key prune:

```cron
* * * * * www-data cd /var/www/khata && php artisan schedule:run >> /dev/null 2>&1
```

A failing `ledger:balances` means the balance cache has drifted from the
journal. Investigate before running `php artisan ledger:balances --rebuild`.
The journal is the record; the cache never is.

## 6. Releasing a new version

```sh
php artisan down
git pull && composer install --no-dev --optimize-autoloader && npm ci && npm run build
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart
php artisan up
```

Migrations only add. None of them rewrites posted ledger rows, and the
triggers would refuse if one tried.

## 7. Backups

Back up PostgreSQL (`pg_dump` nightly plus WAL archiving if you need
point-in-time recovery) and the documents disk. The balance cache and the
queue can always be rebuilt; the journal, audit log and documents cannot.
