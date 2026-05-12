# ReadiesPay Gateway

A Nigerian payment gateway built on Laravel 11 + React/Vite. Public API for collections (NIP transfers, cards, USSD, QR), merchant dashboard, KYC flow, and an admin console.

## Status

Sandbox layer is live. `POST /v1/transactions/initialize` works deterministically across all four rails (NIP, card, USSD, QR) without provider credentials — see `docs/SANDBOX_TESTING.md` for the magic-input catalogue. Live keys (`sk_live_*`) are accepted but every collection endpoint returns `503 LIVE_MODE_UNAVAILABLE` until real rails ship (NIBSS + Interswitch).

Tests: 175 passing.

## Docs

- `docs/QUICKSTART.md` — end-to-end sandbox integration in under 10 minutes
- `docs/SANDBOX_TESTING.md` — magic amounts, test PANs, deterministic outcomes
- `docs/openapi.yaml` — full public + dashboard + admin API spec
- `docs/PROJECT_LAYOUT.md` — domain-driven Laravel layout
- `docs/LEDGER_SCHEMA.md` — double-entry ledger, invariants, MySQL grants
- `docs/MERCHANT_ONBOARDING.md` — KYC tiers and onboarding flow
- `docs/DASHBOARD_API.md` — merchant portal frontend onramp

## Stack

- **Backend:** PHP 8.3, Laravel 11, MySQL 8, Laravel Sanctum
- **Portal:** React 18, Vite, TypeScript, TailwindCSS
- **Docs site:** Scalar (OpenAPI viewer)
- **Money math:** `brick/money` — integer minor units, never floats

## Local development

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve

cd portal
npm install
npm run dev
```

Tests:

```bash
php artisan test
```

## License

All rights reserved. This repository is shared as source-available for reference; no license is granted to use, modify, or redistribute the code.
