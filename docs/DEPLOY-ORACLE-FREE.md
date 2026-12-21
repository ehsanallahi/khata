# Deploying the Khata demo on Oracle Cloud's free tier

This guide puts Khata online as a public portfolio demo, free, on one Oracle
Cloud "Always Free" server. It is a cut-down version of [DEPLOY.md](DEPLOY.md):
it uses the database for sessions, cache and the queue instead of Redis,
which is enough for a demo. It also loads the demo company on purpose, which
DEPLOY.md says not to do for real customers.

You need:
- a card for Oracle's identity check (the free tier does not charge it);
- the GitHub repo (`github.com/ehsanallahi/khata`);
- about two hours.

Commands in grey boxes run in the server terminal over SSH unless a step says
otherwise. Replace `khata-demo.duckdns.org` with your own address throughout.

---

## Step 1: Create the Oracle Cloud account

1. Sign up at **cloud.oracle.com** and choose **Free Tier**.
2. **Home region:** pick one near you that isn't too busy. You cannot change
   it later, and free servers can only be created there. If a region keeps
   saying "out of capacity" in step 2, that is the reason.
3. Wait for the "account is ready" email (minutes to a few hours).

## Step 2: Create the server

1. In the console: **Menu → Compute → Instances → Create instance**.
2. **Name:** `khata`.
3. **Image and shape → Edit:**
   - Image: **Canonical Ubuntu 24.04** (not "Minimal").
   - Shape: **Ampere → VM.Standard.A1.Flex**, 2 OCPUs and 12 GB memory.
     The label should say "Always Free-eligible".
4. **Networking:** keep the defaults (a new virtual cloud network and public
   subnet), and make sure **Assign a public IPv4 address** is on.
5. **Add SSH keys → Generate a key pair for me → Save private key.** Keep the
   `.key` file somewhere safe. Without it you cannot log in.
6. **Create.** When the state is **Running**, copy the **Public IP address**.

If you get "Out of capacity for shape VM.Standard.A1.Flex", try another
availability domain from the same screen, or retry later. It usually clears
within a day.

## Step 3: Open ports 80 and 443

Oracle blocks web traffic in two places. You have to open both.

**In the console:**
1. Open the instance, then the **subnet** link, then its **Security List**
   ("Default Security List for …").
2. **Add Ingress Rules**, twice:
   - Source CIDR `0.0.0.0/0`, protocol TCP, destination port `80`;
   - Source CIDR `0.0.0.0/0`, protocol TCP, destination port `443`.

**On the server** you do this in step 4, after you log in.

## Step 4: Log in and prepare Ubuntu

**From your Windows machine** (PowerShell), in the folder with the key:

```powershell
icacls .\ssh-key.key /inheritance:r /grant:r "$($env:USERNAME):R"
ssh -i .\ssh-key.key ubuntu@YOUR_PUBLIC_IP
```

The first command makes the key private to you; SSH refuses a key others can
read.

**On the server:**

```sh
# Ubuntu on Oracle has its own firewall rules; let web traffic in.
sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport 80 -j ACCEPT
sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport 443 -j ACCEPT
sudo netfilter-persistent save

sudo apt update && sudo apt upgrade -y
sudo timedatectl set-timezone UTC
```

## Step 5: Install the packages

Ubuntu 24.04 ships PHP 8.3 and PostgreSQL 16 by default.

```sh
sudo apt install -y nginx postgresql postgresql-contrib unzip git \
  php8.3-fpm php8.3-cli php8.3-pgsql php8.3-intl php8.3-mbstring php8.3-zip \
  php8.3-xml php8.3-bcmath php8.3-gd php8.3-curl

# Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

# Node 24, for building the front end
curl -fsSL https://deb.nodesource.com/setup_24.x | sudo -E bash -
sudo apt install -y nodejs

php -v && psql --version && node -v
```

Check that PHP says 8.3 and psql says 16.

## Step 6: Create the database

Choose a strong password and keep it for step 8.

```sh
sudo -u postgres psql -c "create user khata with password 'CHOOSE_A_PASSWORD';" \
                      -c "create database khata owner khata;"
```

`khata` owns the database, so the migrations can create the ledger's
triggers and the `btree_gist` extension. Do not make it a superuser.

## Step 7: Get the code

```sh
sudo mkdir -p /var/www/khata && sudo chown ubuntu:www-data /var/www/khata
git clone https://github.com/ehsanallahi/khata.git /var/www/khata
cd /var/www/khata
```

**If the repo is private,** `git clone` will ask for a login. Either make the
repo public (it's a portfolio piece), or add a deploy key:

```sh
ssh-keygen -t ed25519 -f ~/.ssh/khata_deploy -N ""
cat ~/.ssh/khata_deploy.pub
```

Paste that key into GitHub → repo → **Settings → Deploy keys → Add** (read
only). Then clone with:

```sh
GIT_SSH_COMMAND="ssh -i ~/.ssh/khata_deploy" git clone git@github.com:ehsanallahi/khata.git /var/www/khata
```

## Step 8: Configure and build

```sh
cd /var/www/khata
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env
php artisan key:generate
nano .env
```

In `.env`, set these lines (leave the others as they are):

```ini
APP_NAME=Khata
APP_ENV=production
APP_DEBUG=false
APP_URL=https://khata-demo.duckdns.org

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=khata
DB_USERNAME=khata
DB_PASSWORD=CHOOSE_A_PASSWORD

SESSION_DRIVER=database
SESSION_DOMAIN=khata-demo.duckdns.org
SESSION_SECURE_COOKIE=true
SANCTUM_STATEFUL_DOMAINS=khata-demo.duckdns.org
CACHE_STORE=database
QUEUE_CONNECTION=database
MAIL_MAILER=log
KHATA_RATES_PROVIDER=frankfurter
```

Save with **Ctrl+O, Enter**, quit with **Ctrl+X**. Then:

```sh
php artisan migrate --force
php artisan db:seed --force          # the demo company, about a minute
php artisan ledger:balances          # should report no drift
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache

sudo chown -R ubuntu:www-data /var/www/khata
sudo chmod -R ug+rwX storage bootstrap/cache
```

`db:seed` creates **Demo Trading Co** with twelve months of history. Its logins
are `owner@khata.test`, `accountant@khata.test` and `viewer@khata.test`, all with
the password `password`.

## Step 9: Get a free address

1. Go to **duckdns.org** and sign in (GitHub works).
2. Add a subdomain, e.g. `khata-demo`, and set its **current ip** to your
   server's public IP.
3. Check from your PC: `ping khata-demo.duckdns.org` should show that IP.

If you own a domain, use an `A` record pointing at the IP instead.

## Step 10: nginx

```sh
sudo nano /etc/nginx/sites-available/khata
```

Paste:

```nginx
server {
    listen 80;
    server_name khata-demo.duckdns.org;
    root /var/www/khata/public;
    index index.php;
    client_max_body_size 12m;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
    location ~ /\.(?!well-known) { deny all; }
}
```

Then:

```sh
sudo ln -s /etc/nginx/sites-available/khata /etc/nginx/sites-enabled/
sudo rm /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

Open `http://khata-demo.duckdns.org`. You should see the Khata sign-in page.
Don't sign in yet: the session cookie is set to HTTPS-only, so sign-in works
after step 11.

## Step 11: HTTPS

```sh
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d khata-demo.duckdns.org --redirect -m YOUR_EMAIL --agree-tos -n
```

Certbot adds the certificate to the nginx config and renews it automatically.
Open `https://khata-demo.duckdns.org` and sign in as `viewer@khata.test`.

## Step 12: Queue worker and scheduler

```sh
sudo nano /etc/systemd/system/khata-worker.service
```

```ini
[Unit]
Description=Khata queue worker
After=network.target postgresql.service

[Service]
User=www-data
WorkingDirectory=/var/www/khata
ExecStart=/usr/bin/php artisan queue:work database --tries=3 --max-time=3600
Restart=always

[Install]
WantedBy=multi-user.target
```

```sh
sudo systemctl enable --now khata-worker
echo '* * * * * www-data cd /var/www/khata && php artisan schedule:run >> /dev/null 2>&1' | sudo tee /etc/cron.d/khata
```

The worker renders invoice PDFs and sends email jobs (to the log, with
`MAIL_MAILER=log`). The scheduler runs the nightly balance check, the daily
exchange-rate fetch and the idempotency-key cleanup.

## Step 13: Check everything

- [ ] `https://` loads with a padlock, and `http://` redirects to it.
- [ ] Sign in as owner, accountant and viewer.
- [ ] Open an invoice and download its PDF (this exercises the queue worker).
- [ ] Reports → Profit & loss → export CSV and PDF.
- [ ] `systemctl status khata-worker` says **active (running)**.

## Updating the demo later

```sh
cd /var/www/khata
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart
php artisan up
```

## Good to know

- **Visitors change the demo.** Anyone signed in as owner can post entries, and
  posted entries can't be deleted, only reversed. To start fresh:
  `php artisan migrate:fresh --force && php artisan db:seed --force`. A
  nightly `demo:reset` can be added to do this automatically.
- **Idle servers.** Oracle may reclaim Always Free servers that stay almost
  completely idle for a week. A demo with visitors is usually fine. Upgrading
  the account to Pay As You Go removes the rule; you are still not charged as
  long as you stay within the free limits.
- **Backups.** For a demo, the seeder is the backup. If you ever keep real data
  on it, add a nightly `pg_dump`.
- **Something broke?** Look in `storage/logs/laravel.log`,
  `/var/log/nginx/error.log` and `journalctl -u khata-worker`.
