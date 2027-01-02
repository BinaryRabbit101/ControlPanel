---
name: controlpanel
description: Operate the ControlPanel app — the sixth Laravel site on the mini-PC (port 85), a login-gated LAN-only dashboard that runs predefined actions (wake/sleep/ping Gemini (the owner's PC) and Franklin (her PC), start/end a Claude remote-control session on Gemini, deploy sites, rebuild caches, reboot the box). Use to deploy/health-check/log/monitor ControlPanel, manage its queue worker, read its action_logs, toggle actions on/off, reset the admin password, or understand its privilege bridge. For ADDING or CHANGING an action use controlpanel-actions. Builds on minipc-ssh, minipc-sites, minipc-admin.
---

# controlpanel — operate the ControlPanel dashboard

ControlPanel is the 6th Laravel site on the mini-PC. It presents a login-gated, **LAN-only**
dashboard of **predefined actions** (no free-form command box) in three collapsible sections,
two cards per row: **Gemini** (the owner's PC: Wake | Sleep, Start Session | End Session, Ping),
**Franklin** (her PC, `192.168.0.108`, user `TinyM`: Wake | Sleep, Ping; no Claude sessions) and
**Mini-PC** (Health check, Deploy, Rebuild caches, Reboot). Reload Nginx / Restart PHP-FPM and the
generic LAN wake/ping section were removed 2026-09-25. It runs like the other sites (Nginx + PHP-FPM 8.5 + SQLite)
plus a Redis queue worker for slow actions. All remote commands use SSH — see `minipc-ssh`.

## Key facts

| Fact | Value |
|---|---|
| Port | **85** (UFW: LAN-only, `192.168.0.0/24`) |
| Path (box) | `/home/gemini/websites/ControlPanel/` |
| Local dev repo | `C:\Users\binar\Documents\websites\ControlPanel` |
| DB | SQLite `database/database.sqlite` (owner `gemini:www-data`) + `action_logs` table |
| Queue | Redis + Supervisor program `controlpanel-worker` (async deploy/cache actions) |
| Auth | single seeded admin; **registration disabled**. Creds in `.env` `CP_ADMIN_*` |
| GitHub remote? | **yes** — `github.com/BinaryRabbit101/ControlPanel` on the box; deploy does `git fetch` + `git reset --hard origin/main` |

Registry of actions lives in code: `app/Support/ControlPanel/ActionRegistry.php`. Instance config
(Windows MAC/host, LAN devices, VSCode projects, disabled actions) lives in
`config/control_panel.php` + `.env` `CP_*`.

## Privilege bridge (how it runs system commands)

php-fpm runs as **www-data**, which has NO general sudo. ControlPanel only runs fixed, root-owned
wrapper scripts via a narrow sudoers grant:

- Scripts: `/opt/controlpanel/bin/*.sh` (root:root, 0755, NOT www-data-writable).
- Sudoers: `/etc/sudoers.d/controlpanel` (0440) — NOPASSWD for exactly those scripts.
- Windows control: dedicated **www-data-owned** SSH key `/opt/controlpanel/ssh/id_ed25519`; host/user
  in `/opt/controlpanel/bin/config.env`.
- WoL is pure PHP (no script, no sudo).

The repo ships all of this under `provisioning/` (scripts, sudoers, nginx, supervisor, README).
First-time setup follows `provisioning/README.md`. To add/modify a capability, use
**controlpanel-actions** — never widen sudoers by hand without following that recipe.

## Deploy

Once ControlPanel is added to `deploy.sh` (site allowlist), deploy like any other site:
```bash
ssh gemini@192.168.0.164 "bash /home/gemini/websites/deploy.sh ControlPanel"
```
The box **has** a `.git` with a GitHub `origin`, so `deploy.sh` runs `git fetch` +
`git reset --hard origin/main` before composer/npm/build/migrate/cache/queue:restart
(see `minipc-sites`).

> **Push before you deploy.** Because the reset is hard, **any hand-edited or `scp`'d file on the box
> that is git-tracked will be reverted** to whatever is on `origin/main`. This is the opposite of
> `LittlePocketMeseum`, which has no `.git` and so keeps hand-copied files. Land local work on
> `origin/main` first (`git push`), then deploy. Untracked files and `.env` are safe — `deploy.sh`
> backs up and restores `.env`.

**First-ever install** (Nginx block, UFW, sudoers, scripts, worker) is the one-time
procedure in `C:\Users\binar\Documents\websites\ControlPanel\provisioning\README.md`.

## Health check

```bash
ssh gemini@192.168.0.164 "curl -s -o /dev/null -w 'HTTP %{http_code}\n' http://127.0.0.1:85/"
```
Expect `302` (redirects to `/login`). The app also exposes `/up` (Laravel health) → `200`.

## Logs

```bash
# application log
ssh gemini@192.168.0.164 "tail -50 /home/gemini/websites/ControlPanel/storage/logs/laravel.log"
# queue worker log (async actions: deploy, rebuild-cache)
ssh gemini@192.168.0.164 "tail -50 /home/gemini/websites/ControlPanel/storage/logs/worker.log"
```
Nginx errors need sudo — see `minipc-admin`.

## The queue worker (async actions)

Async actions (deploy, rebuild-cache) run through Supervisor program `controlpanel-worker`.
```bash
# status / restart (sudo — see minipc-admin for the SUDO_PASSWORD pattern)
ssh gemini@192.168.0.164 "echo '<SUDO_PASSWORD>' | sudo -S supervisorctl status controlpanel-worker:*"
ssh gemini@192.168.0.164 "echo '<SUDO_PASSWORD>' | sudo -S supervisorctl restart controlpanel-worker:*"
```
After a code deploy, `deploy.sh` runs `queue:restart` so the worker reloads. If async actions sit in
`pending`/`running` forever, the worker is down — check its status and the worker log.

## Read the action audit log

Every action (who/what/arg/exit code/output) is written to the `action_logs` table.
```bash
ssh gemini@192.168.0.164 "cd /home/gemini/websites/ControlPanel && php artisan tinker" <<'EOF'
foreach (App\Models\ActionLog::latest()->limit(10)->get() as $l) {
    echo "{$l->created_at} {$l->action_id} ".($l->arg ?? '-')." => {$l->status} (exit {$l->exit_code})".PHP_EOL;
}
EOF
```

## Turn actions on/off (no code change)

Grey out actions via env (comma-separated ids), e.g. to hide destructive ones until ready:
```bash
# in /home/gemini/websites/ControlPanel/.env
CP_DISABLED_ACTIONS=mini.reboot,win.sleep
```
Then `php artisan config:cache`. Disabled actions render greyed and are refused server-side (403).

## Reset / change the admin login

The only account is the seeded admin. Change the password by updating `.env` `CP_ADMIN_PASSWORD`
then re-seeding (idempotent), or directly via tinker:
```bash
ssh gemini@192.168.0.164 "cd /home/gemini/websites/ControlPanel && php artisan db:seed --force"
# or set a one-off password:
ssh gemini@192.168.0.164 "cd /home/gemini/websites/ControlPanel && php artisan tinker" <<'EOF'
$u = App\Models\User::first();
$u->password = Illuminate\Support\Facades\Hash::make('NEW-PASSWORD-HERE');
$u->save();
echo "updated ".$u->email.PHP_EOL;
EOF
```
(For app-user management on the *other* sites, use `minipc-users`.)

## Safety

- Probe read-only first; announce destructive/system changes. `mini.reboot` takes the box (and the
  panel) offline; suspend-the-host is intentionally not offered.
- Never echo `SUDO_PASSWORD`, the www-data SSH private key, or admin passwords into logs/files.
- Keep the `sites` allowlist in `config/control_panel.php` in sync with the `case` allowlist inside
  `deploy-site.sh` / `rebuild-cache.sh`.
- Editing `provisioning/bin/*.sh` is **not** picked up by a deploy — those run from
  `/opt/controlpanel/bin/` (root:root). After deploying, install them as root, or the app and the
  wrappers will disagree about which sites are allowed (the app 422s, or the wrapper exits 2).
- To change what actions exist or what they run, use **controlpanel-actions** — do not hand-edit
  sudoers or add shell strings to the app.

## Backups card (Lifeboat)

Below the Mini-PC section, a read-only **Backups** card (2026-10-20) shows one headline (green
"All backups healthy" / amber "Needs attention" / red "Backups are failing") with the reasons in
plain words, the mini-PC's nightly run and Gemini's daily pull, a facts row and a collapsed
"Every site" list (late databases on top). Built by `app/Support/ControlPanel/BackupStatus.php`
from Lifeboat's `box.json` + `pc.json` in `control_panel.backups.status_dir` (`CP_BACKUP_STATUS_DIR`,
default `/home/gemini/backups/status`; times read as `CP_BACKUP_TIMEZONE`, default America/Chicago).
Red: box run failed, or older than 26 h, or no box.json. Amber: no pull for 48 h, disk ≥ 85 %, or a
database (never uploads/settings) more than 2 days old. **www-data must be able to read that
directory** — `/home/gemini/backups` itself is 0700, so give it `o+x` (traverse only) and the
status dir/files world- or www-data-readable. A missing or broken file reads as "no status yet".

## iPhone Shortcut API (wake / sleep / status / Claude session)

`POST /api/shortcut/wake`, `POST /api/shortcut/sleep`, `GET /api/shortcut/status` — token-authed
(`X-Api-Token` = the account's token from Profile → "API token"; sha256 stored), LAN/tailnet-gated, logged to `action_logs` as
the token owner. Base URL from the phone: `https://minipc.jackal-hippocampus.ts.net:448`. Sleep triggers the
Windows Scheduled Task `ControlPanel_SleepPC` (registered by `provisioning/windows/register-sleep-task.ps1`,
on each PC). Every verb **requires** `pc=gemini` or `pc=franklin` (case-insensitive, `shortcut.pcs` in
config); a missing, blank or unknown `pc` is a 422, never a default. Replies name the PC ("Waking Gemini.").
`GET /api/shortcut/projects` (labels A–Z) + `POST /api/shortcut/session` (`project` = label or key)
start a Claude session on Gemini from the phone via `win.launch-claude` (2026-09-27).
`GET /api/shortcut/recent?project=` + `POST /api/shortcut/resume` (`project`, `session` = a UUID from
recent) bring back a project's earlier session (`claude --resume <uuid> --remote-control`), or
reconnect a running one whose app link dropped; the dashboard's Start Session card has the same
"Resume recent" list (2026-10-14). Without `project`, `recent` lists ~30 Remote Control sessions
across all projects in one Windows call (`"Title · Project · 2h ago"`) and `resume` takes just
`session` (win.recent-all-claude). Lists show Remote Control sessions only. Recipe: runbook § "Resume a recent session".
After a power cut or crash Gemini reopens its Remote Control sessions by itself at sign-in
(2026-10-19, Windows-only): `ControlPanel_SnapshotSessions` records the open ones every minute,
`ControlPanel_RestoreSessions` resumes them after an unexpected shutdown; log in
`C:\ProgramData\ControlPanel\restore.log`. Runbook § "Reopen sessions after a power cut".
End Session and Resume recent list every Remote Control session in two groups, "Started from
ControlPanel" / "Started elsewhere" (2026-10-20); End can stop one started in a terminal (Windows
re-checks Claude's own session file). Who launched what: `C:\ProgramData\ControlPanel\launched-sessions.json`.
Runbook § "Who started a session".
`GET /api/shortcut/running` lists the Remote Control sessions running on Gemini right now (the End
Session list: `sessions[]` with `pid`, `origin`, `name`, `project`, `model`, `started`,
`session_id`; read-only, not logged; an unreachable Gemini is `ok:false` "Couldn't reach Gemini. Is
it awake?"). `POST /api/shortcut/end` with `pid` (1–7 digits, from running) runs `win.end-claude`,
logged as the token's user; a missing or malformed `pid` is a 422 (2026-11-16, added for Butler).
**Butler** (`websites\Butler`, the household's Claude connector) calls every verb here as a
ControlPanel service account named Butler with its own `X-Api-Token`, so its actions land in
`action_logs` as that account.
**Gerald** (`websites\Gerald`, Open session on its rows) has its own service key instead of an
account: `GERALD_SERVICE_TOKEN` in `.env` (empty = off), sent as the same `X-Api-Token`,
compared in constant time (2026-12-30). It opens only `GET projects`, `POST session`, `POST resume`;
every other verb gets 401 "Gerald's key only opens Claude sessions." Its calls are logged with
`user_id` null and `action_logs.via` = `gerald` (the dashboard's log column shows "—" for them).
`POST /api/shortcut/session` also takes `dir` (a Windows path, either slash, any case): the project
whose `dir` in `config/control_panel.php` `projects` is that folder or its nearest parent; `dir`
wins over `project`; a folder no project lists, a relative path or a `..` segment is a 422 and
nothing runs. Each project's `dir` mirrors its `LaunchClaudeSession_<key>` task's `-Dir`; keep
the two in step. Windows still gets only the key.
`POST /api/shortcut/session` also takes `gerald_message` (2026-12-30; Gerald's key only, refused
with a 422 from an account token; a whole number 1–999999999). It runs the hidden action
`win.launch-claude-gerald` (same wrapper, arg2 `gerald-<N>`; refused while `win.launch-claude`
is disabled) → `prep-launch -GeraldMessage <N>` → a stamped `next-gerald-<key>.txt` sentinel →
`launch` adds ONE fixed first prompt with only N in it ("Opened from Gerald for message N. First
run: py …\Gerald\scripts\gerald.py show N …"). Digits are checked in Laravel, the wrapper and
twice on Windows; never on a resume. No number = exactly the old launch.
It also takes `gerald_waiting` (2027-01-01; the same rules, and a 422 together with
`gerald_message`): the key of an item on Gerald's "Waiting on you" list,
`^[a-z0-9][a-z0-9-]{1,79}$`. Hidden action `win.launch-claude-waiting`, arg2 `waiting-<key>` →
`prep-launch -GeraldWaiting <key>` → a stamped `next-waiting-<key>.txt` sentinel (that `<key>` is the
project's) → a different fixed first prompt: run `gerald.py waiting show <key>`, then **begin the
item's work**; the tap covers that task only, and the session never ticks the item. The pattern is
checked in Laravel (twice), the wrapper and twice on Windows. Both parts outside the site must be
installed by hand: `claude-session.ps1` on Gemini and `win-launch-claude.sh` on the box.
Full recipe: `provisioning/windows-actions-runbook.md` § "iPhone Shortcut".

## Claude connector (moved to Butler)

The Claude connector lives in Butler (`websites\Butler`); it calls this Shortcut API as the
account 'Butler'. ControlPanel itself is LAN-only again (2026-11-17): no MCP, no OAuth, and any
request carrying Cloudflare's `Cf-Ray` / `Cf-Connecting-Ip` headers gets 403 from `lan`.

## Tests

- **Feature (PHPUnit):** `php artisan test` — 3 known failures on `main` (Breeze registration tests +
  the stock ExampleTest; registration is deliberately disabled) — everything else must be green.
- **Browser (Dusk, estate standard):** `tests/Browser/`. Recipe (same as Reminders / Studio):
  ```bash
  cp .env .env.pretest-backup && cp .env.dusk.local .env      # first time: cp .env.dusk.example .env.dusk.local, set APP_KEY
  php artisan migrate:fresh --force && rm -f public/hot
  php artisan serve --host=127.0.0.1 --port=8085 &             # APP_URL in .env.dusk.local
  PAO_DISABLE=1 php artisan dusk                               # PAO misparses Dusk output
  cp .env.pretest-backup .env && rm .env.pretest-backup
  ```
  Address buttons by `dusk="…"` selectors, not label — the button components render `uppercase`,
  so the text a browser reports is `GENERATE`, and `press('Generate')` / `waitForText('Your new
  token')` never match. Failure screenshots land in `tests/Browser/screenshots/`.
