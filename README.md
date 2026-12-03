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

## Hosting store (`/store`) — ResellerClub
A public shop for domains, web hosting, WordPress hosting, business email, SSL and VPS, sold through the company's ResellerClub account.
- **Prices and plans come from ResellerClub** (`products/customer-price`, `products/plan-details`, cached 6 hours): the customer selling prices
  set in the RC panel are charged as they are, in the RC account's selling currency (Settings → Hosting Store). The browser never sends a price.
- **The API key never reaches the browser.** Every RC call goes from this server, whose IP must be whitelisted in RC → Settings → API.
- Visitors search domains, add hosting/email/SSL/VPS for a domain, then **sign up at checkout** (becoming a customer here, with a customer-area login)
  and pay by Paystack. The order gets an invoice in Books (`VCKP-STORE-{id}`) whose id rides in the Paystack metadata, so Books records the payment.
- **Nothing is ordered at RC until Paystack confirms payment.** Then each item is placed (domains first) with `invoice-option=NoInvoice`, so RC
  debits the reseller account's funds. The RC customer and registrant contact are created once per customer.
- If RC refuses an item (most often: not enough funds), the order shows under **Store Orders → Needs Attention**, staff are emailed, and
  **Retry Set-Up** finishes it. Retries first ask RC whether the domain/product already exists for that customer, so a set-up that went through but
  timed out is adopted, never ordered twice. Renewals check the expiry date the same way.
- Customers manage everything under **Domains & Hosting** in `/my`: nameservers, details (control panel link, IP), renewals (through the cart and
  Paystack), and their orders.
- `store:reconcile` (every 10 min) confirms payments whose customer never came back from Paystack and finishes interrupted orders;
  `store:sync` (04:30) refreshes expiry dates from RC and emails renewal reminders. `store:check` tests the connection and prints what will be sold.
- Product keys and API paths live in `config/store.php`. If `store:check` shows a product NOT FOUND, put the key your RC account uses there.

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
| `store:reconcile` — confirm store payments, finish interrupted orders, cancel unpaid ones after 7 days | every 10 min |
| `store:sync [--no-remind]` — refresh RC services, renewal reminders | 04:30 |
| `store:check [--domain=]` — test ResellerClub and list products, plans and prices | — |
| `portal:admin email "Name" [--password=]` | — |

## Development
```
composer install
cp .env.example .env && php artisan key:generate   # then set DB_CONNECTION=sqlite for a quick local run
php artisan migrate && php artisan db:seed --class=DemoSeeder   # fictional demo data; admin@example.com / Password123
vendor/bin/phpunit
```
Deploy: see `DEPLOY-STEPS.txt` and `deploy.sh` (installs and upgrades from this GitHub repository). Tests run on every push (GitHub Actions).
