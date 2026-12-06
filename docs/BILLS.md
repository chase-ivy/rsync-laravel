# Bills and bill reminders

Ported from the `billsNotification` branch (R3im0n) into the current design: landlords get a **Bills** tab in the
top bar, tenants see their bills on **Payments**, and a bill that is due soon or late shows in **My room → Needs your
attention**. Every notice also goes to the bell.

## What it does

| Who | Gets told | When |
| --- | --- | --- |
| Tenant | A new bill (water, electricity, internet, other) | Right away, when the landlord sends it |
| Tenant | Rent or a bill is due soon | A week before the due date, and again the day before (`BILL_REMIND_DAYS`) |
| Tenant | Bill due today | On the due date |
| Tenant | Bill late | Once, the first run after the due date |
| Tenant | Payment confirmed | When the landlord marks the bill paid |
| Landlord | Bills coming due (one notice for all tenants) | When bills first come within a week of their due date |
| Landlord | Late bills (one notice for all tenants) | The day bills turn late |
| Landlord | "Tenant says they paid" | When a tenant presses **I've paid** |

Every notice is an email plus a row in `notifications` (the bell, for landlords and tenants).
Links: tenants go to `/tenant/payments#bill-<id>`, landlords to `/landlord/bills#bill-<id>`.

## How it works

* **Rent bills** are made by the daily job from each active contract, on the same rent day the tenant pages show
  (`TenantAttention::nextDue`: the contract's last day is not a rent day). One is made once its due date is within
  a week.
* **Water / electricity / internet / other** bills are sent by the landlord on **Bills → Send a bill**, only to their
  own current tenants.
* **Paid**: the tenant presses **I've paid** (the bill waits for confirmation, the landlord is told) and the landlord
  presses **Confirm paid**. The landlord can also press **Mark as paid** directly. A bill sent by mistake can be
  removed (not rent, not paid ones).
* Each reminder is remembered on the bill (`bills.reminders_sent`), so running the job twice, or missing a day,
  never sends duplicates and never loses a reminder.

Code: `App\Support\BillReminders` (the daily job), `App\Notifications\BillNotice` (all the messages),
`App\Models\Bill`, `LandlordBillController`, `TenantBillController`, `BillCronController`, `php artisan bills:remind`.
Table: `bills` (migration `2026_12_03_100001_create_bills_table.php`, additive, locked down on Supabase like the others).

## Daily job

The daily job does four things, in this order, every time it runs:

1. **Ends contracts whose early-end day has come** (`Terminations::endDue`): a request both sides confirmed, or a
   request whose notice period passed without a confirmation. The room is freed, unpaid rent bills after the last day
   are removed, and both sides get a notice. (A landlord's request based on "the tenant agrees" never ends by itself.)
2. **Makes rent bills** for running contracts whose rent day is within a week.
3. **Sends the reminders** to tenants and one summary to each landlord.
4. **Removes old records** as the Privacy notice says (`App\Support\Retention`): used or expired reset codes after a
   day, read bell notices after 6 months, room questions after 12 months.

The same job runs from all three starters below: `php artisan bills:remind`, **`POST /cron/bills`** (its JSON answer
includes `contracts_ended` and `removed`), and the first page visit of the day. A contract page also ends its own
contract when it is opened after its last day, so nobody ever sees it out of date.

### Starting it

The job is `php artisan bills:remind`. It is safe to run at any time and as often as you like.
`routes/console.php` schedules it every day at 8:00 AM Manila time, but a schedule only runs when something calls
`php artisan schedule:run` every minute. **The Render container only runs Apache, and the free plan has no cron**, so
there are three ways. They can be combined; nothing is ever sent twice.

1. **A free outside scheduler (recommended): `POST /cron/bills`.** Set `BILLS_CRON_TOKEN` on Render to a long random secret (at least
   20 characters), then have a daily job (for example cron-job.org, or a GitHub Actions `schedule:` workflow) send:

   ```
   curl -X POST https://<your-app>.onrender.com/cron/bills -H "Authorization: Bearer <BILLS_CRON_TOKEN>"
   ```

   Pick 00:00 UTC (8:00 AM in the Philippines). Without the token setting, or with a wrong token, the address
   answers 404. The call also wakes a sleeping free instance.
2. **On the first page visit of the day (off by default).** `BILLS_RUN_ON_VISIT=true` runs the job once on the
   first landlord or tenant page visit of the day (My room, Payments, Bills), with a lock so two visits don't run it
   together. Limitation found in testing: under Apache (the Dockerfile) the browser keeps waiting until the job and
   its emails finish, so that one visit can take up to a minute. Use only if you can't set up option 1.
3. **A Render Cron Job (paid).** Same repo and Dockerfile and the same environment variables as the web service.
   Command: `php artisan bills:remind`. Schedule: `0 0 * * *` (Render uses UTC). Then you may set
   leave `BILLS_RUN_ON_VISIT` off.

On your computer: `php artisan bills:remind` by hand, or `php artisan schedule:work` to run the schedule.

## Settings

| Setting | Default | What it does |
| --- | --- | --- |
| `BILL_REMIND_DAYS` | `7,1` | Days before the due date a tenant is reminded (e.g. `14,7,1`) |
| `BILLS_RUN_ON_VISIT` | `false` | Run the daily job on the first page visit of the day (can slow that visit) |
| `BILLS_CRON_TOKEN` | empty | Secret for `POST /cron/bills`; empty = the address does not exist |

## Things to know

* The older **Payments → Record a payment** flow (the tenant records rent, the landlord confirms it on Money) is separate
  and unchanged. It is not linked to bills, so a tenant who recorded rent there should also press **I've paid** on the
  rent bill (or the landlord marks it paid), otherwise the rent reminders continue. On **My room**, a rent bill is
  not listed twice: when the rent line is already shown, the rent bill is left out.
* The first time the job runs after this is deployed, every active contract whose rent day is within a week gets a
  rent bill.
