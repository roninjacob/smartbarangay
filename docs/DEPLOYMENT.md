# Paano i-deploy ang SmartBarangay (Hostinger)

Live site: `https://smartbarangay.site`. Git ang gamit namin sa pag-deploy.

## Ayos ng folders sa server

```text
~/domains/smartbarangay.site/
  smartbarangay/app/  ang Laravel app mismo: artisan, .env, vendor/, storage/ (hindi public)
    public/           sariling public folder; dito ang totoong public/index.php at
                      dito binabasa ang public/build/manifest.json
  public_html/        document root: index.php (tinatawag lang ang smartbarangay/app/public/index.php),
                      .htaccess, build/, images/, favicon, robots
~/smartbarangay-repo/ Git clone ng main, source lang ng deploy (huwag i-edit)
~/.smartbarangay-deploy/
  current             commit na naka-deploy ngayon
  backups/<oras>-<commit>/   mga file na napalitan sa bawat deploy (para sa rollback)
```

Ang script ay [`deploy/hostinger-deploy.sh`](../deploy/hostinger-deploy.sh). Sa server lang ito
pinapatakbo, hindi sa laptop.

## Ano ang ginagawa ng isang deploy

1. Kinukuha ang `origin/main` papunta sa `~/smartbarangay-repo`.
2. Humihinto kapag may migration na hindi pa natatakbo, maliban kung may `--with-migrations`.
3. Nilalagay sa maintenance mode ang site.
4. Kinokopya ang code sa private folder. Bina-backup muna ang bawat file na papalitan.
   Hindi kinokopya: `.git`, `firmware/`, `tests/`, `docs/`, `artifacts/`, `deploy/`, `node_modules/`.
   Hindi ginagalaw: `.env`, `vendor/`, `storage/`, `bootstrap/cache/`.
5. `composer install --no-dev --optimize-autoloader` kapag nagbago lang ang `composer.lock`.
6. Kinokopya ang `public/build` papunta sa `public_html/build` pati images, favicon at robots.
   Hindi pinapalitan ang `public_html/index.php` at `public_html/.htaccess`.
7. Nire-rebuild ang cache (`optimize:clear`, tapos `optimize`).
8. Inaalis sa maintenance mode, sinusulat ang commit, at chine-check ang `/`, `/login` at ang CSS.

Walang Node.js sa server. Sa laptop binubuild ang `public/build` at kasama ito sa commit.

## 1. Bago mag-deploy (sa laptop)

```powershell
npm run build
php artisan test
git add -f public/build/manifest.json public/build/assets
git add -u public/build
git status --short
```

I-commit, i-merge sa `main`, tapos i-push. Naka-`.gitignore` ang `public/build`, kaya kailangan ng
`git add -f` sa bagong build files, at `git add -u public/build` para sa mga lumang natanggal.

## 2. Unang beses lang (SSH sa server)

```bash
git clone --branch main https://github.com/roninjacob/smartbarangay.git ~/smartbarangay-repo
```

## 3. Bawat deploy (SSH sa server)

Silip muna, walang binabago:

```bash
bash ~/smartbarangay-repo/deploy/hostinger-deploy.sh check
```

Basahin ang listahan. Kapag may file na papalitan na hindi mo inaasahan, baka in-edit iyon
diretso sa server; ilagay muna sa repo (may backup pa rin naman).

Deploy:

```bash
bash ~/smartbarangay-repo/deploy/hostinger-deploy.sh deploy
```

Kapag huminto dahil may migration: mag-export muna ng database backup sa hPanel (phpMyAdmin), tapos:

```bash
bash ~/smartbarangay-repo/deploy/hostinger-deploy.sh deploy --with-migrations
```

## Automatic deploy galing GitHub

Ang [`.github/workflows/deploy.yml`](../.github/workflows/deploy.yml) ay tumatakbo sa bawat push sa
`main`: PHP at JS tests muna, at kung pasado, nag-SSH ito sa Hostinger at pinapatakbo ang
`hostinger-deploy.sh deploy` para sa commit na iyon. Naka-off ito hangga't hindi naka-enable
(step 5), at humihinto pa rin kapag may migration.

Setup (isang beses):

1. Gawin muna nang mano-mano ang `check` at `deploy` (sections 2 at 3).
2. Gumawa ng key pair para sa deploy lang. Enter lang nang dalawang beses sa passphrase:

   ```powershell
   ssh-keygen -t ed25519 -f "$env:USERPROFILE\.ssh\smartbarangay_deploy" -C "github-actions-deploy"
   ```

3. hPanel > Advanced > SSH Access: i-enable ang SSH, kunin ang IP, port (madalas 65002) at
   username, at idagdag ang laman ng `smartbarangay_deploy.pub` sa SSH keys. Kunin ang host key:

   ```powershell
   ssh-keyscan -p 65002 <SSH-IP>
   ```

4. GitHub > Settings > Secrets and variables > Actions > New repository secret:

   | Secret | Laman |
   |---|---|
   | `HOSTINGER_HOST` | SSH IP galing hPanel |
   | `HOSTINGER_PORT` | SSH port galing hPanel |
   | `HOSTINGER_USER` | SSH username galing hPanel |
   | `HOSTINGER_SSH_KEY` | buong laman ng private key na `smartbarangay_deploy` |
   | `HOSTINGER_KNOWN_HOSTS` | buong output ng `ssh-keyscan` |

5. Sa Variables tab: `HOSTINGER_DEPLOY` = `enabled`.
6. Optional: Settings > Environments > `production` > Required reviewers, para may approval
   bago tumakbo ang deploy.

Makikita ang deploy sa Actions tab. Kapag pula ang test job, walang na-deploy. Huwag i-commit
ang private key. Para patayin ang automatic deploy, palitan ang `HOSTINGER_DEPLOY` ng ibang value.

## Rollback

```bash
bash ~/smartbarangay-repo/deploy/hostinger-deploy.sh rollback
```

Binabalik ang mga file na pinalitan ng huling deploy (o magbigay ng folder galing
`~/.smartbarangay-deploy/backups/`). Hindi binabalik ang mga bagong file, Composer packages at migrations.

## Scheduler (isang beses sa hPanel)

hPanel > Advanced > Cron Jobs, bawat minuto:

```text
cd /home/<account>/domains/smartbarangay.site/smartbarangay/app && php artisan schedule:run >> /dev/null 2>&1
```

Nagwa-warning ang `check` kapag wala ito. Ang scheduler ang nagpapatakbo ng:

- paglilinis ng IoT nonces, scanner state, previews at password resets;
- `smartbarangay:admin-daily-summary` (07:00) at `smartbarangay:resident-reminders` (18:00);
- `smartbarangay:sync-office-hours` (00:30), na gumagawa ng sessions para sa susunod na 60 araw;
- `queue:work database --queue=emails --stop-when-empty --max-time=50` bawat minuto para sa emails;
- `smartbarangay:cleanup-unverified-users` (02:00).

Isang cron entry lang ang kailangan. Kapag disabled ang `proc_open`, sa mismong PHP process ng
scheduler tatakbo ang mga command. Gamitin ang parehong PHP version ng website.
Sa production, puwede ring kumuha ng isang job sa `emails` queue pagkatapos ng HTTP response
na nag-queue ng email. Puwedeng i-off gamit ang `MAIL_WORK_AFTER_RESPONSE=false`.
Kailangan pa rin ang cron para sa 18:00 Manila reminders, bulk actions at retries.

Bago i-activate ang worker, tingnan ang `php artisan queue:monitor database:emails`.
Kung may lumang pending messages, suriin muna kung dapat pa silang ipadala.
Uunahin ng worker ang mga naghihintay na job, kasama ang mga posibleng luma nang notice.
Pagkatapos ng deploy at dalawang minuto ng cron, patakbuhin ang `php artisan smartbarangay:mail-status`.
Tingnan kung sariwa ang huling scheduled run at bumababa ang pending count.
Ang successful run ay hindi garantiya ng pagdating sa inbox. Pagkatapos ng tatlong bigong
subok, lilipat ang job sa `failed_jobs`. Tingnan ang `php artisan queue:failed` at piliin
lang ang kailangan pang ipadala gamit ang `php artisan queue:retry <uuid>`.

## Email

Gmail SMTP ang gamit.

- Dapat pareho ang `MAIL_FROM_ADDRESS` at ang Gmail `MAIL_USERNAME`.
- Dapat `https://` na public address ang `APP_URL`; dito kinukuha ang logo at links sa email.
- Kapag pinalitan ang Gmail password o pinatay ang 2-Step Verification, hindi na gagana ang App
  Password. Gumawa ng bago, ilagay sa `.env` sa server, tapos `php artisan config:cache`.
  Huwag ilagay sa chat o sa Git.
- Madalas sa spam muna ang bagong sender. Sabihan ang residents na i-"Not spam" ang unang email.

Pang-test pagkatapos baguhin ang mail settings:

```bash
php artisan smartbarangay:mail-test you@example.com
```

## Naka-lock na admin, o admin na umalis

Hindi sa website inaayos ang admin accounts. Sa SSH, sa app folder:

```bash
cd ~/domains/smartbarangay.site/smartbarangay/app
php artisan smartbarangay:admin-password admin@example.com
```

Itype ang bagong password nang dalawang beses (walang lumalabas habang nagta-type). Masa-sign out
ang admin sa lahat ng device. Para i-block o ibalik ang isang admin:

```bash
php artisan smartbarangay:admin-status admin@example.com --deactivate
php artisan smartbarangay:admin-status admin@example.com --activate
```

Hindi puwedeng i-deactivate ang huling active at verified na admin. Nakalista sa Activity log ang
bawat pagbabago bilang "System (SSH)". Kung mali ang version ng `php`, gamitin ang
`/opt/alt/php83/usr/bin/php artisan ...`.

## Paglilinis ng unverified accounts

Tuwing 02:00, binubura ng scheduler ang resident accounts na hindi na-verify ang email sa loob ng
7 araw at walang kahit anong record. Bago ang unang takbo, mag-backup at tingnan muna ang bilang:

```bash
php artisan smartbarangay:cleanup-unverified-users --dry-run
```

Para itigil, palitan ang `--execute` ng `--dry-run` sa `routes/console.php` at i-deploy.

## "Draft" label ng Privacy Notice

Nandiyan ang "Draft" sa `/privacy` hangga't hindi pa aprubado ng barangay ang text. Pagka-aprubado,
gawing `false` ang `privacy_notice_draft` sa `config/accounts.php` at i-deploy.

## Totoong IP ng bisita kapag may proxy

Sine-save ng Activity log ang IP ng sign-in. Kapag may CDN o proxy sa harap ng site, puwedeng
iisang address lang ang lumabas para sa lahat.

1. **Check muna.** Sa phone (naka-data, hindi Wi-Fi), alamin ang IP mo sa isang "what is my IP"
   site. Mag-sign in nang mali nang isang beses. Sa Activity log > Sign-in & security, buksan ang
   **Failed sign-in** at tingnan ang **IP address**. Kapag pareho, wala nang gagawin.
2. Kapag iba, iyon ang proxy. Idagdag sa `.env` sa server (ikaw mismo ang mag-edit):

   ```dotenv
   TRUSTED_PROXIES=203.0.113.10
   ```

   Puwede ang ilang address na hinihiwalay ng comma, o CIDR. Huwag gumamit ng `*`.
3. I-reload ang config:

   ```bash
   cd ~/domains/smartbarangay.site/smartbarangay/app && php artisan optimize:clear && php artisan optimize
   ```

4. Ulitin ang step 1; dapat IP na ng phone ang lumalabas.

## Hindi kasama sa web deploy

- Ang ESP32 firmware ay ini-flash sa USB galing `firmware/` (tingnan ang `firmware/README.md`).
- Ang `.env`, APP_KEY, database credentials at IoT device credentials ay sa server lang
  ine-edit, mano-mano.
- Kung iba ang ayos ng account, gamitin ang mga variable sa taas ng script (`SB_PHP`, `SB_APP_DIR`, ...).
