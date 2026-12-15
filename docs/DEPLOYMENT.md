# SmartBarangay deployment (Hostinger, Git-based)

Production: `https://smartbarangay.site`. The layout follows
`docs/archive/prehosting-security-review.md` ("Precise fixed-public-root Hostinger layout").

```text
~/domains/smartbarangay.site/
  smartbarangay/app/  private Laravel application: artisan, .env, vendor/, storage/ (never public)
    public/           its own public folder; public/index.php is the real entry point and
                      Laravel reads public/build/manifest.json from here
  public_html/        document root: index.php (only requires smartbarangay/app/public/index.php),
                      .htaccess, build/ (what browsers download), images/, favicon, robots
~/smartbarangay-repo/ Git clone of main, used only as the deployment source
~/.smartbarangay-deploy/
  current             deployed commit
  backups/<time>-<commit>/   files replaced by each deploy (for rollback)
```

The deployment script is [`deploy/hostinger-deploy.sh`](../deploy/hostinger-deploy.sh).
It runs on the server, never locally.

## What a deploy does

1. Fetches `origin/main` into `~/smartbarangay-repo` (a clean clone; never edit it).
2. Stops if database migrations are pending, unless `--with-migrations` is given.
3. Puts the site in maintenance mode.
4. Copies application code to the private folder. Every replaced file is backed up first.
   Never copied: `.git`, `firmware/`, `tests/`, `docs/`, `artifacts/`, `deploy/`, `node_modules/`.
   Never touched: `.env`, `vendor/`, `storage/`, `bootstrap/cache/`.
5. Runs `composer install --no-dev --optimize-autoloader` only when `composer.lock` changed.
6. Publishes `public/build` to `public_html/build` and other public files (images,
   favicon, robots). `public_html/index.php` (the adapter) and `public_html/.htaccess`
   are never replaced; `check` warns when `.htaccess` differs from Git.
7. Rebuilds caches (`optimize:clear`, then `optimize`: config, events, routes, views).
8. Leaves maintenance mode, records the commit and smoke-tests `/`, `/login` and the CSS.

Node.js is not needed on the server: `public/build` is built locally and committed.

## 1. Before every deploy (laptop)

```powershell
npm run build
php artisan test
git add -f public/build/manifest.json public/build/assets
git add -u public/build
git status --short
```

Commit, merge into `main` and push. `public/build` is in `.gitignore`, so new build
files need `git add -f`; `git add -u public/build` stages deleted old assets.

## 2. First time only (server SSH)

```bash
git clone --branch main https://github.com/roninjacob/smartbarangay.git ~/smartbarangay-repo
```

## 3. Every deploy (server SSH)

Preview, changes nothing:

```bash
bash ~/smartbarangay-repo/deploy/hostinger-deploy.sh check
```

Read the lists. On the first Git deployment, files under "Application files that
will be added or replaced" that you did not expect may be server-side edits that
are not in Git; copy them into the repository first or they will be replaced
(the backup keeps them either way).

Deploy:

```bash
bash ~/smartbarangay-repo/deploy/hostinger-deploy.sh deploy
```

If it stops with pending migrations: export a database backup from hPanel
(phpMyAdmin), then:

```bash
bash ~/smartbarangay-repo/deploy/hostinger-deploy.sh deploy --with-migrations
```

## Automatic deploy from GitHub

[`.github/workflows/deploy.yml`](../.github/workflows/deploy.yml) runs on every push
to `main`: the PHP and JavaScript test suites first, then (only if they pass) it
connects to Hostinger over SSH and runs `hostinger-deploy.sh deploy` for exactly
that pushed commit. The deploy job stays off until it is enabled (step 5), and it
still stops on pending migrations; run those by hand with `--with-migrations`.

One-time setup:

1. Do the first `check` and `deploy` by hand (sections 2 and 3) and confirm the site works.
2. Create a key pair used only for deploys, on the laptop. Press Enter twice when
   asked for a passphrase (GitHub Actions cannot type one):

   ```powershell
   ssh-keygen -t ed25519 -f "$env:USERPROFILE\.ssh\smartbarangay_deploy" -C "github-actions-deploy"
   ```

3. hPanel > Advanced > SSH Access: enable SSH, note the IP, port (usually 65002)
   and username, and add the contents of `smartbarangay_deploy.pub` under SSH keys.
   Record the server's host key:

   ```powershell
   ssh-keyscan -p 65002 <SSH-IP>
   ```

4. GitHub > repository > Settings > Secrets and variables > Actions > New repository secret:

   | Secret | Value |
   |---|---|
   | `HOSTINGER_HOST` | SSH IP from hPanel |
   | `HOSTINGER_PORT` | SSH port from hPanel |
   | `HOSTINGER_USER` | SSH username from hPanel |
   | `HOSTINGER_SSH_KEY` | full contents of the private key file `smartbarangay_deploy` |
   | `HOSTINGER_KNOWN_HOSTS` | the full `ssh-keyscan` output |

5. Same page, Variables tab: add `HOSTINGER_DEPLOY` = `enabled`.
6. Optional: Settings > Environments > `production` > Required reviewers, to approve
   each deploy with one click before it runs.

Follow a deploy under the repository's Actions tab. A red test job means nothing
was deployed. Never commit the private key; delete it from the laptop after
step 4 if nobody else needs it. To stop automatic deploys, set `HOSTINGER_DEPLOY`
to anything else.

## Rollback

```bash
bash ~/smartbarangay-repo/deploy/hostinger-deploy.sh rollback
```

Restores the files replaced by the last deploy (or pass a folder from
`~/.smartbarangay-deploy/backups/`). Files that the deploy added, Composer packages
and database migrations are not reverted.

## Scheduler (one-time hPanel setting)

hPanel > Advanced > Cron Jobs, every minute:

```text
cd /home/<account>/domains/smartbarangay.site/smartbarangay/app && php artisan schedule:run >> /dev/null 2>&1
```

`check` warns when no `schedule:run` cron exists. It drives IoT nonce/scanner
cleanup, preview cleanup and password-reset cleanup. Since 03g it also runs
`smartbarangay:admin-daily-summary` (07:00 PHT) and
`smartbarangay:resident-reminders` (18:00 PHT). Since 04b it also runs
`smartbarangay:sync-office-hours` (00:30 PHT), which adds the office-hours
sessions for the next 60 days; no extra cron entry is needed. After deploying
04b, run the migration (adds `office_hours` and `schedules.source`), then save
the office hours once on the Schedules page.

Since 08D it also sends the waiting emails: `queue:work database --queue=emails --stop-when-empty --max-time=50`
every minute, then it stops. Shared hosting does not allow a program that keeps running, and sending during the
request would make an office action wait for Gmail. There is **no new cron entry and no new `.env` key**. The emails
wait in the existing `jobs` table; after three failed tries an email moves to `failed_jobs` and is removed after 30
days. To look at them: `php artisan queue:failed`; to send them again: `php artisan queue:retry all`.

## Email that lands in the inbox (08D)

The app sends through a Gmail account over SMTP.

- `MAIL_FROM_ADDRESS` must be the same address as the Gmail `MAIL_USERNAME`. Gmail replaces or distrusts any other one.
  The sender name is always "SmartBarangay – Barangay Calayo", whatever `MAIL_FROM_NAME` says.
- `APP_URL` must be the public `https://` address. The logo and every link in an email are built from it.
- A normal Gmail account may send to about 500 recipients per day. The app sends one email per event, at most one
  office-message email per conversation per 15 minutes, and at most 5 optional emails per resident per 24 hours.
- The App Password stops working when the Gmail password changes or 2-Step Verification is turned off. Create a new
  one, put it in `.env` on the server and run `php artisan config:cache`. Agree in the team who keeps it; never put
  it in a chat or in Git.
- A new sender often lands in spam first. Ask residents to open the first email and choose **Not spam**.

Test after every change of the mail settings:

```bash
php artisan smartbarangay:mail-test you@example.com
```

It sends one sample right away and shows only the mailer and the From address. For a score, open mail-tester.com, copy
the address shown there, run the command with it, and read the result on that page.

### Later, optional: a smartbarangay.site mailbox

An address such as `no-reply@smartbarangay.site` is trusted more than a Gmail address. Create the mailbox in hPanel,
then set `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` and `MAIL_FROM_ADDRESS` to the values hPanel shows.
In the DNS zone add the records hPanel gives for that mailbox: **SPF** (one TXT record that names the mail server),
**DKIM** (the public signing key) and **DMARC** (a TXT record at `_dmarc`; start with `v=DMARC1; p=none`). Keep only
one SPF record. Test again with the command above.

## Admin locked out, or an admin who left (08C)

The website never manages admin accounts. Use SSH, in the app folder. No email is needed.

```bash
cd ~/domains/smartbarangay.site/smartbarangay/app
php artisan smartbarangay:admin-password admin@example.com
```

1. Type the new password twice (nothing is shown while typing). It needs at least the normal sign-up strength and at
   most 72 characters. Never put a password in the command itself; it would stay in the shell history.
2. The admin is signed out everywhere. Sign in with the new password.
3. If somebody else typed it, change it under Profile.

It works only for an existing, active, verified admin. To block an admin or let them back in:

```bash
php artisan smartbarangay:admin-status admin@example.com --deactivate
php artisan smartbarangay:admin-status admin@example.com --activate
```

Both ask for confirmation. Deactivation ends that admin's sessions at once and keeps their past records. The last
active, verified admin can never be deactivated. Every change is in the Activity log as "System (SSH)".
If `php` on the server is the wrong version, use `/opt/alt/php83/usr/bin/php artisan ...`.

## Unverified account cleanup (08C)

Every day at 02:00 (PHT) the scheduler now **really deletes** resident accounts whose email was not verified within
7 days and that have no requests, uploads, payments, reviews or other office records. The profile photo is deleted too.
**Before the first scheduled run**, back up the database and look at the counts; this changes nothing:

```bash
php artisan smartbarangay:cleanup-unverified-users --dry-run
```

To pause the deletion, change `--execute` back to `--dry-run` in `routes/console.php` and deploy.

## Privacy Notice label (08C)

The "Draft" label on `/privacy` stays until Barangay Calayo approves the text. Then set the default of
`privacy_notice_draft` in `config/accounts.php` to `false` and deploy.

## Real visitor IP behind a proxy (06H)

The Activity log stores the IP address of sign-in events. If Hostinger's CDN or proxy sits in front of the site,
every visitor can look like the same proxy address. Laravel only reads the forwarded `X-Forwarded-For` header from
proxies you list; by default it trusts none, so a visitor cannot fake an address.

1. **Check first.** On your phone, switch off Wi-Fi, open a "what is my IP" site and note the address. Then
   sign in to SmartBarangay on that phone with a wrong password once. On the laptop, open
   **Activity log**, choose the category **Sign-in & security**, open the **Failed sign-in** entry and read
   **IP address**.
   - Same address as the phone: nothing to do. Leave `TRUSTED_PROXIES` empty.
   - A different address (often the same one for every visitor): that is the proxy. Go on to step 2.
2. **Add the proxy to the server `.env`** (hPanel > File Manager, or SSH, in
   `~/domains/smartbarangay.site/smartbarangay/app/.env`). Edit it yourself; it is never in Git:

   ```dotenv
   TRUSTED_PROXIES=203.0.113.10
   ```

   Use the address from step 1 (several are separated by commas; CIDR ranges such as `203.0.113.0/24` also
   work). If the proxy address changes between visits, ask Hostinger support for the CDN's IP ranges and list
   those. Never use `*`: the setting ignores it on purpose.
3. **Reload the configuration** on the server:

   ```bash
   cd ~/domains/smartbarangay.site/smartbarangay/app && php artisan optimize:clear && php artisan optimize
   ```

4. **Verify:** repeat step 1. The Failed sign-in entry now shows the phone's address. A forwarded header from
   any address that is not listed is still ignored (tested in `TrustedProxyActivityTest`).

## Not part of a web deploy

- ESP32 firmware is flashed over USB from `firmware/` (see `firmware/README.md`);
  it is never uploaded to the server.
- `.env`, the APP_KEY, database credentials and IoT device credentials stay private
  and are edited by hand on the server only.
- Use the settings override variables at the top of the script (`SB_PHP`,
  `SB_APP_DIR`, ...) if the account layout differs.
