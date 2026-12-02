# Bills and bill notifications

## What it does

| Who | Gets told | When |
| --- | --- | --- |
| Tenant | A new bill (water, electricity, internet, other) | Right away, when the landlord sends it |
| Tenant | Rent / bill due soon | A week before the due date, and again the day before (`BILL_REMIND_DAYS`) |
| Tenant | Bill due today | On the due date |
| Tenant | Bill overdue | Once, the day after the due date |
| Tenant | Payment confirmed | When the landlord marks the bill paid |
| Landlord | Bills coming due (one notice for all tenants) | When bills first come within a week of their due date |
| Landlord | Overdue bills (one notice for all tenants) | The day bills turn overdue |
| Landlord | "Tenant says they paid" | When a tenant presses **I've paid** |

Every notice is an email plus a row in `notifications` (the bell for landlords, the Notifications box for tenants).

## How it works

* **Rent bills** are made by the daily job from each active contract, using the same "next rent day" the tenant
  dashboard already shows (`Tenancy::nextRentDue`). One is created once its due date is within a week.
* **Water / electricity / internet / other** bills are added by the landlord on **Landlord → Bills**.
* **Paid**: a tenant presses **I've paid** (bill goes to "waiting for confirmation", landlord is notified) and the landlord
  presses **Confirm paid**. The landlord can also press **Mark as paid** directly.
* Each reminder is remembered on the bill (`bills.reminders_sent`), so running the job twice, or missing a day, never
  sends duplicates and never loses a reminder.

Code: `App\Support\BillReminders` (the daily job), `App\Notifications\BillNotice` (all the messages),
`App\Models\Bill`, `LandlordBillController`, `TenantBillController`, `php artisan bills:remind`.

## Deployment: the daily job must be triggered

`routes/console.php` schedules `bills:remind` every day at 8:00 AM Manila time, **but the Render container only runs
Apache**, so nothing runs the scheduler. Add a **Render Cron Job** (same repo/Dockerfile and the same environment
variables as the web service):

* Command: `php artisan bills:remind`
* Schedule: `0 0 * * *` (Render uses UTC; 00:00 UTC = 8:00 AM in the Philippines)

Locally: `php artisan schedule:work`, or run `php artisan bills:remind` by hand.

The command is safe to run at any time and as often as you like.

## Things to know

* The existing **Payments** flow (tenant records a payment, admin verifies it) is separate and unchanged. It is not
  linked to bills, so a tenant who paid rent through it should also press **I've paid** on the rent bill
  (or the landlord can mark it paid), otherwise they still get the reminders.
* The first time the job runs after this is deployed, every active contract whose rent day is within a week gets a rent bill.
* Change how early reminders go with `BILL_REMIND_DAYS` (e.g. `14,7,1`).
