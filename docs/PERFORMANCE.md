# Speed settings (remote Supabase)

From the Philippines every database round trip to Supabase costs 150-300 ms, so settings that cut round trips
matter more than anything else. Placeholders in `<...>`; never commit real passwords.

## Database (Supabase)

Use the **Supavisor pooler**, not the direct host `db.<ref>.supabase.co` (IPv6-only without the add-on; it can
stall for 20 s or more on IPv4 connections). Pick a project region close to the users (ap-southeast-1, Singapore).

| Setting | Transaction pooler (recommended) | Session pooler |
|---|---|---|
| `DB_HOST` | `aws-0-<region>.pooler.supabase.com` | same |
| `DB_PORT` | `6543` | `5432` |
| `DB_USERNAME` | `postgres.<project-ref>` | same |
| `DB_SSLMODE` | `require` | `require` |
| `DB_EMULATE_PREPARES` | `true` (**required**: this pooler cannot keep prepared statements) | `true` (one round trip per query instead of two) |
| `DB_PERSISTENT` | `true` on Render (keeps the TLS connection per Apache worker); optional on Herd | same |
| `DB_TIMEZONE` / `DB_SEARCH_PATH` | empty, after running once in the SQL editor: `ALTER ROLE postgres SET timezone = 'Asia/Manila';` (check with `show timezone;` in a new connection) | leave the defaults |

Why empty on 6543: the transaction pooler shares server connections between clients, so a per-connection `SET` can
leak to other clients or be lost. The role setting applies to every connection. With the defaults, the app sends
`set time zone` and `set search_path` as **one** statement per request (`App\Database\PostgresConnector`).

Check from the client machine with `php db-latency.php` (copy it from the QA folder): `connect_ms` should be well
under 1 s and `query_emulated_ms` about one round trip.

## Sessions, cache and throttles

| | Local (Herd) | Render |
|---|---|---|
| `SESSION_DRIVER` | `file` (or `cookie`) | `database` (keep: Render's disk is wiped on every deploy/restart, so `file` would log everyone out). `cookie` is the fast alternative that survives restarts (session data lives in the encrypted cookie, max 4 KB). |
| `CACHE_STORE` | `file` | `file` (only short-lived data is cached: the room list for 60 s, "verification link sent" for 10 min; losing it on restart is harmless) |
| `CACHE_LIMITER` | not needed with `CACHE_STORE=file` | `file` if you keep `CACHE_STORE=database` (throttle counters off the database) |

The live search (`/rooms/suggest`) has no session, and the public room list, live search and login numbers are
read from one cached list, so with `CACHE_STORE=file` those pages need no database query at all.

## Production / local PHP

- Render: `APP_DEBUG=false`, `LOG_LEVEL=warning`. `docker/start.sh` runs `php artisan optimize` (config, events,
  routes and views cached) on every start.
- Herd (Windows): make sure OPcache is on (`php --ri "Zend OPcache"` should say `Opcode Caching => Up and Running`;
  otherwise set `opcache.enable=1` in Herd's php.ini, keep `opcache.validate_timestamps=1` while developing).
  Exclude the project folder from Windows Defender real-time scanning. `php artisan config:cache` when not editing
  `.env` (run `php artisan config:clear` after changing it).
- `BREVO_TIMEOUT` (default 10 s): the longest an email send may wait for Brevo. The verification email on login is
  sent after the response.
