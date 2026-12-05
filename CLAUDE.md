# CLAUDE.md

This file guides Claude Code when working in this repository.

## What this is

This is the Laravel 12 (PHP 8.2+, runs on 8.4 in Docker) **JSON API backend** for NeonGonz, a Mexican fleet-services business. The business does work on client vehicles at "centres", sends quotes, collects purchase orders, and issues SAT-compliant electronic invoices (CFDI) through Facturapi.

- The frontend is a separate React/Vite SPA in the sibling repo `../react-neongonz-services` (React 19, react-query, Tabulator/AG Grid). Blade views here are used only for PDFs and emails.
- Domain language, UI strings, validation messages, comments and some identifiers are in **Spanish**. Keep new user-facing messages in Spanish.
- The database is **PostgreSQL**. Queries use `ILIKE`, so don't assume MySQL or SQLite compatibility.

## Commands

```bash
composer dev                 # serve + queue:listen + vite, run together
php artisan serve
php artisan queue:listen     # needed: billing, email sending, and the inbox fetch all run as jobs
php artisan schedule:work    # runs FetchInboxJob every minute and app:limpiar-proyectos daily
php artisan migrate
php artisan test             # Pest. Only the example tests exist, so there is no real coverage
vendor/bin/pint              # code style
```

## Architecture

### Routing and auth (`routes/api.php`)
- Auth uses Sanctum bearer tokens (`AuthController`: register/login/logout/forgot/reset password).
- There are two middleware groups, with aliases defined in `bootstrap/app.php`:
  - `auth:sanctum, is_admin, is_active` gives admins full CRUD on everything.
  - `auth:sanctum, is_active` gives regular active users a restricted subset: read centres, vehicles and services; create and edit projects; add and remove vehicles on projects; read photos; read the inbox.
- Several resources are registered **in both groups**, for example `apiResource('projects')` with `->except([...])`. When you change a route, check both groups.
- Inside the `invoices` prefix, specific routes are declared *before* `apiResource('invoices')` on purpose, so the resource routes don't catch them.
- `POST /api/webhooks/resend` is public and excluded from CSRF. For now it only logs.

### Domain model (`app/Models`)
- **Centre** is a client site. It belongs to a **Customer** (fiscal data: RFC/`tax_id`, `tax_system`, zip) and has many **Responsibles** (contacts who receive emails) through `centre_responsible`.
- **Vehicle** (`eco` = fleet number) belongs to a Centre and a **VehicleType**.
- **Service** is a type of work. It carries SAT keys (`sat_key_prod_serv`, `sat_unit_key`) and `is_visible`/`multiple_quantity` flags.
  - Prices live in pivot `service_vehicle_type (service_id, vehicle_type_id, centre_id, price)`.
  - A row with a `centre_id` is a centre-specific price and overrides the general row where `centre_id IS NULL` (see `Service::resolveVehicleTypePrice` and `InvoiceService::saveInvoice`).
- **Project** is a batch of work: one service at one centre. Vehicles attach through `project_vehicles`, which records `user_id`, `commentary`, `quantity` and `invoice_id`, and has **ProjectVehiclesPhoto** rows stored on the `projects/` path and served via `Storage::temporaryUrl`. `is_open` controls whether work can still be added; `LimpiarProyectos` closes projects that have been idle for 7 days.
- **Invoice** is really a *quote* ("cotización", `invoice_number = COT_{id}`), or a budget when `is_budget`. It has **InvoiceRow** line items and **InvoiceVehicle** links, and its PDF is rendered from `resources/views/invoice.blade.php` into `storage invoices/`. `is_custom` invoices are created from free-form rows instead of from project vehicles.
- **Billing** is a CFDI stamped through Facturapi.
  - `type = 'factura'` (series `FACT`) or `type = 'complemento'` (payment complement, series `COMP`).
  - It links many-to-many to invoices via `invoice_billings`.
  - `Invoice::billing()` returns the latest factura and `Invoice::complements()` returns the complements.
- **Email / EmailReply** track outgoing emails by Resend message id (polymorphic `emailable`) so replies can be threaded.
- **BusinessProfile** is a singleton row (`BusinessProfile::current()`, id=1) holding the sender name, CC email, and the branding used in PDFs and emails.
- **Product, Expense, ExpenseCategorie** are newer and simpler CRUD entities.

### Invoice status workflow
`invoices.status` is a Postgres enum, advanced by `InvoicesController::updateStatus` plus the jobs:

```
envio ──send email──▶ oc ──(enter OC number)──▶ factura ──ProcessBillingJob──▶ f
  f ──(enter f_receipt + validation_date)──▶ complemento (if billing is PPD) | finalizada (PUE)
  complemento ──ProcessComplementJob──▶ finalizada
```

Billing endpoints reject invoices that are not in the expected status. `SendInvoicesJob` reverts invoices to `envio` if the email fails.

### Services and jobs
- Business logic lives in `app/Services` (`InvoiceService`, `BillingService`). Controllers validate the request (often through `app/Http/Requests`) and then call a service or dispatch a job.
- Slow or external work is queued on the `database` queue:
  - `SendInvoicesJob` emails quote PDFs, grouped by responsible.
  - `ProcessBillingJob` stamps CFDIs through Facturapi, stores the XML and PDF, and emails them. It also handles resends.
  - `ProcessComplementJob` handles payment complements. If a payment is partial, it adds a second payment entry with `payment_form` `17` (compensation) for the remainder.
  - `FetchInboxJob` reads IMAP (webklex) every minute and caches the latest 50 headers in `Cache::forever('inbox')`, which `GET /api/inbox` serves.
- Storage paths for CFDIs come from config: `config('app.billings_path')` and `config('app.complements_path')`, each with `xml/` and `pdf/` subfolders. The Facturapi key is `config('app.facturapi_key')`.

### Email
Email is sent through **Resend** via `App\Helpers\EmailHelper::notify()`, which handles reply threading (`In-Reply-To`/`References`), always CCs the business email, and returns a message id.
- In the `local` environment, subjects are prefixed with `[CORREO DE PRUEBA]`. Real emails are still sent, so be careful with real recipient data locally.
- `App\Services\EmailService` is an older duplicate of `EmailHelper`, still used by `SendInvoicesJob`'s signature. Prefer `EmailHelper` for new code.

### Listing endpoints
Index endpoints take Tabulator-style `filters[]`, `search` and `paginate` query params. `App\Helpers\TabulatorFilter::apply` applies a whitelist of `ILIKE` filters. Some controllers, such as Invoices and Projects, build these filters inline.

## Storage
- The default disk comes from `FILESYSTEM_DISK`: `local` in dev, an S3-compatible disk in prod.
- The `private` disk is Cloudflare R2, accessed through the `AWS_*` env vars with path-style endpoints.
- The `bucket` disk is a local stand-in at `storage/app/bucket`.
- Photos are served via temporary URLs. `GET /api/photos/proxy` is a public pass-through for them.

## Deployment
- The `Dockerfile` builds php-fpm on Alpine with nginx and supervisord, which runs php-fpm, nginx, `queue:work` and `schedule:work`.
- `docker/entrypoint.sh` runs `config:cache`, `route:cache` and `migrate --force` on start.
- `docker-compose.yml` also defines separate `worker` and `scheduler` services.
- `nixpacks.toml` is an alternative build. Because config and routes are cached in prod, a new env var or route requires a redeploy or restart.

## Gotchas
- `LimpiarProyectos` and some queries compare `is_open` against the strings `'true'`/`1`. Check the column type before changing them.
- `ProcessIncomingMail` (`mail:process-incoming`, which stores replies into `email_replies`) exists but is **not scheduled**.
- `cambios.patch` in the repo root is a scratch file, not part of the app.
- Migrations are the source of truth for the schema, and several of them alter enums or check constraints (for example `payment_form`). When you add enum values, write a new migration that alters the Postgres constraint.
