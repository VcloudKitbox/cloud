# Vcloud-Kitbox Contracts Portal

Service contracts, subscriptions and recurring billing for Vcloud-Kitbox Nigeria Ltd — Starlink, Inmarsat, VSAT and hosting —
with a customer area. **Every invoice is created in Vcloud-Kitbox Books** through its REST API; Books stays the record for
invoices, payments and the ledger. Laravel 12 / PHP 8.3, same look and sign-in (with two-factor) as Books.

## How billing works
- A **contract** belongs to a customer and has a term, renewal rule, notice period, currency and billing options
  (calendar months or anniversary periods, part periods charged by the day, payment terms, VAT, which Books bank details print).
- Each **service line** is one kit / SIM / link / server: plan, vessel or site, identifier (Kit ID, ICCID, modem serial, domain)
  and service-specific details, price × quantity, cycle (monthly, quarterly, 6-monthly, annual, one-off), billed in advance or in arrears.
  `next_period_start` is the first day not yet invoiced.
- The daily **billing run** (`php artisan billing:run`, preview with `--preview`) groups every due line — plus any **one-off charges**
  (top-ups, installation, hardware) — into one invoice per customer and currency (or per contract), and creates it in Books
  (`POST /api/v1/invoices`, issued and emailed by Books if set). Lines print in the house style:
  `50GB GLOBAL PRIORITY - MV FINISHER` / `NOVEMBER 2026`.
- No double billing: periods move on only inside the transaction that reserves them and move back if Books refuses;
  each invoice has a deterministic `external_ref` + `Idempotency-Key`, and Books is checked for that reference first.
- Books webhooks (`invoice.*`, `payment.*` → `/webhooks/vcloud-books`, HMAC-SHA256 signed) and an hourly `books:sync`
  keep the portal's copy of each invoice current — including invoices raised directly in Books for linked clients.

## Payments
- Customers pay online from the customer area (Paystack) and can save a card for **automatic payment**; `autopay:run` charges
  saved cards on the due date (or invoice date), with retries and email on decline. Staff can charge a saved card from an invoice.
- Charges carry the Books invoice id in Paystack metadata (`document_id`), so **Books' own Paystack webhook records the payment** —
  the portal never posts a second payment. Card details stay with Paystack; authorisation codes are encrypted.

## Customer area (`/my`)
Overview (amount due, services, next billing), services by type with identifiers, contracts with documents, invoices (PDF from Books,
pay online), statement of account (from Books), payment methods (saved cards, automatic payment on/off), requests (top-ups, plan
changes, suspend/cancel, support) and account settings. Contacts only ever see their own company.

## Staff area
Dashboard (MRR by service type, owed, to bill, renewals, attention list), customers, contracts, services search, plans & prices,
upcoming billing, billing runs, one-off charges, invoices, card payments, requests, settings, users (Administrator, Contracts Manager,
Billing Officer, Read Only) and activity log. Contract documents are encrypted at rest (FILES_KEY).

## Commands
| Command | Schedule |
|---|---|
| `contracts:check` — renew/expire at end date, renewal reminders | 05:30 |
| `billing:run [--date=] [--preview]` | 06:00 (Settings → Billing) |
| `autopay:run` | 10:00 |
| `books:sync [--all]` | hourly |
| `portal:admin email "Name" [--password=]` | — |

## Development
```
composer install
cp .env.example .env && php artisan key:generate   # then set DB_CONNECTION=sqlite for a quick local run
php artisan migrate && php artisan db:seed --class=DemoSeeder   # fictional demo data; admin@example.com / Password123
vendor/bin/phpunit
```
Deploy: see `DEPLOY-STEPS.txt` and `deploy.sh` (installs and upgrades from this GitHub repository). Tests run on every push (GitHub Actions).
