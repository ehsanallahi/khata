# Deploying the Khata demo for free: Render + Neon

This guide puts Khata online as a public portfolio demo for free:

- **Render** runs the app from the repo's `Dockerfile`, and redeploys on every
  push to GitHub.
- **Neon** hosts the PostgreSQL database. Don't use Render's own free
  database: it is deleted after 30 days.

What you give up on the free plans:
- The app sleeps after 15 minutes without visitors, and the next visitor waits
  about a minute while it wakes. Step 6 keeps it awake.
- There is no background worker, so PDFs and emails are made during the
  request instead of queued.
- There is no scheduler, so the nightly balance check and exchange-rate fetch
  don't run. Neither matters for a demo.

You need: a GitHub account with the Khata repo, the demo database file
`D:\mvp\khata-demo.dump`, and about 45 minutes.

The files Render uses are in the repo: [Dockerfile](../Dockerfile),
[render.yaml](../render.yaml), [docker/](../docker/) and
[.dockerignore](../.dockerignore).

---

## Step 1: Push the deployment files to GitHub

Render builds from GitHub, so the new files have to be pushed first. In the
project folder:

```powershell
git add Dockerfile .dockerignore render.yaml docker config/khata.php app/Providers/AppServiceProvider.php docs/DEPLOY-RENDER-FREE.md
git commit -m "§9: container deployment for Render"
git push
```

## Step 2: Create the Neon database

1. Go to **neon.tech** and sign up. "Continue with GitHub" is quickest; no card
   is needed.
2. Create a project:
   - **Project name:** `khata`
   - **Postgres version:** `16`
   - **Region:** **AWS Europe Central 1 (Frankfurt)**. It must be near the
     Render region in step 4 (Frankfurt), or every page waits on the network.
3. On the project dashboard, click **Connect**.
4. Turn **Connection pooling off**. The address must not contain `-pooler`.
5. Copy the connection string. It looks like:

   ```
   postgresql://neondb_owner:AbC123xyz@ep-cool-name-123456.eu-central-1.aws.neon.tech/neondb?sslmode=require&channel_binding=require
   ```

   This contains your database password. Keep it private: don't commit it or
   paste it into chats.

## Step 3: Load the demo company into Neon

`khata-demo.dump` holds the demo company, Demo Trading Co, with twelve months of
history. Loading it takes seconds; seeding it over the internet would take
far longer.

In PowerShell, with your connection string from step 2 in the quotes:

```powershell
pg_restore --no-owner --no-privileges --no-comments --exit-on-error `
  -d "postgresql://neondb_owner:...neon.tech/neondb?sslmode=require&channel_binding=require" `
  D:\mvp\khata-demo.dump
```

No output means it worked. To check, open **Tables** in Neon's sidebar:
`journal_entries` should have 1,012 rows.

Load the dump into an **empty** database only. If you need to start again,
delete the Neon project and create a new one.

## Step 4: Create the Render service

1. In Render's dashboard, click **+ New** (top right) → **Blueprint**.
2. **Connect GitHub** and give Render access to the `khata` repository.
3. Select the repository. Render reads `render.yaml` and shows one service,
   **khata** (Docker, Free, Frankfurt).
4. It asks for **DB_URL**. Paste the Neon connection string from step 2.
5. Click **Apply** (or **Deploy Blueprint**).

The first build takes 5 to 10 minutes. Watch it under **khata → Logs**. It's
done when the log shows `apache2 -D FOREGROUND` and the service says **Live**.

**If Blueprint asks for a card or isn't available,** create the service by
hand instead:
1. **+ New → Web Service**, and pick the repository.
2. Set **Language** to **Docker**, **Region** to **Frankfurt** and
   **Instance type** to **Free**.
3. Under **Environment Variables**, add the variables in the table below.
4. Set **Health Check Path** to `/up`, then click **Create Web Service**.

| Key | Value |
| --- | --- |
| `APP_KEY` | click **Generate** |
| `DB_CONNECTION` | `pgsql` |
| `DB_URL` | the Neon connection string |
| `SESSION_DRIVER` | `database` |
| `SESSION_SECURE_COOKIE` | `true` |
| `CACHE_STORE` | `database` |
| `QUEUE_CONNECTION` | `sync` |
| `MAIL_MAILER` | `log` |
| `TRUSTED_PROXIES` | `*` |
| `KHATA_DEMO` | `true` |
| `APP_NAME` | `Khata` |

You don't need to set `APP_URL`. The container reads its own address from
Render when it starts.

## Step 5: Try it

Open the address at the top of the service page, for example
`https://khata-ab12.onrender.com`.

`KHATA_DEMO=true` puts these logins on the sign-in page, each with a
**Sign in** button. It also stops visitors changing the shared passwords.
Never set it on a real installation. The logins are:

| Login | Password | Can |
| --- | --- | --- |
| `viewer@khata.test` | `password` | see everything, change nothing |
| `accountant@khata.test` | `password` | post, but not close the year |
| `owner@khata.test` | `password` | everything |

Check an invoice PDF and a report export too.

## Step 6 (optional): Keep it awake

1. Sign up at **uptimerobot.com** (free).
2. Add an **HTTP(s)** monitor for `https://YOUR-SERVICE.onrender.com/up`,
   checking every **5 minutes**.

Render's free plan gives 750 instance hours a month. One service running all
month uses about 744, so this fits.

## Step 7: Reset the demo every night

Visitors signed in as the owner can post entries, close months and lock
periods, and none of that can be undone. Posted entries can only be reversed,
and locking is permanent. The **Reset public demo** workflow
([.github/workflows/demo-reset.yml](../.github/workflows/demo-reset.yml))
puts the demo back every night at 03:00 Pakistan time. It does three things:
1. Builds a fresh demo company from the seeder, so its dates are current.
2. Checks its balances.
3. Swaps it into Neon in one transaction. The site never sees a half-reset
   database, and if anything fails the old data stays.

It needs the Neon connection string as a repository secret:

1. On GitHub, open the repo, then **Settings → Secrets and variables →
   Actions → New repository secret**.
2. Set **Name** to `DEMO_DATABASE_URL`, and **Secret** to the Neon connection
   string from step 2 (pooling off).
3. Click **Add secret**.

To reset straight away: **Actions → Reset public demo → Run workflow**. The
run's summary shows how many journal entries the demo has afterwards. A reset
signs everyone out.

GitHub pauses scheduled workflows in a repository with no activity for 60
days. If the nightly reset stops, **Run workflow** once, or push a commit.

## Updating

Push to GitHub. Render rebuilds and deploys automatically, and runs any new
migrations on start.

## Troubleshooting

**Build fails.** The error is in **Logs**. Usually it is a dependency, so read the
last red lines.

**"APP_KEY is not set".** Add `APP_KEY` with **Generate** (step 4 table).

**"could not connect" or SSL errors.**
- Check that `DB_URL` is the Neon string from step 2, ending in
  `sslmode=require`.
- Check that pooling is off (no `-pooler` in the address).

**Sign-in returns you to the login page.** `TRUSTED_PROXIES` must be `*`, and
`SESSION_SECURE_COOKIE` must be `true`.

**Slow pages.** Check that Render and Neon are both in Frankfurt.

**Start the demo again now.** **Actions → Reset public demo → Run
workflow** (step 7).
