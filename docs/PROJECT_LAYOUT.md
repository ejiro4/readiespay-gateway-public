# ReadiesPay Gateway — Laravel Project Layout (v0.1)

Laravel's default skeleton (`app/Http/Controllers`, `app/Models`, flat `app/Services`) is too thin for a payment gateway. Without a disciplined structure, by day 5 you have 400 files in `app/Services/` and can't find the NIP handler.

This doc fixes the shape **once**, so:
- Each domain (Ledger, Rails, Settings, Fees, Merchants, Webhooks, Settlement, KYC) is self-contained
- New rails (USSD, QR) are a new folder, not a refactor
- Extracting a domain to Go later (Hetzner migration) has a clean seam — no cross-domain reach-ins
- Tests mirror the source tree

## Repo

```
readies-gateway/
├── app/
├── bootstrap/
├── config/
├── database/
├── docs/                    ← specs (MCP, ledger, openapi, this file)
├── public/
├── resources/
├── routes/
├── storage/
├── tests/
├── .env.example
├── artisan
├── composer.json
└── README.md
```

## `app/` tree

```
app/
├── Console/
│   └── Commands/
│       ├── LedgerTrialBalance.php          # php artisan ledger:trial-balance
│       ├── LedgerCacheAudit.php            # php artisan ledger:audit-cache
│       ├── SettlementRun.php               # php artisan settlement:run --for=2026-04-30
│       ├── ReserveReleaseDue.php           # runs every minute via scheduler
│       ├── HoldExpireDue.php               # runs every minute
│       ├── NibssInboundListen.php          # long-running; under supervisor
│       └── WebhookDispatchRetry.php        # runs every minute
│
├── Domain/
│   ├── Ledger/
│   │   ├── Models/
│   │   │   ├── Account.php
│   │   │   ├── Transaction.php
│   │   │   ├── Posting.php
│   │   │   └── AccountBalance.php
│   │   ├── Services/
│   │   │   ├── LedgerPoster.php            # the ONLY writer to `postings`
│   │   │   ├── PostingBuilder.php          # assembles posting[] per tx type, reads settings
│   │   │   ├── TrialBalanceCalculator.php
│   │   │   └── ReserveReleaseScheduler.php
│   │   ├── Exceptions/
│   │   │   ├── UnbalancedTransactionException.php
│   │   │   ├── IdempotencyKeyMisuseException.php
│   │   │   └── NegativeBalanceBlockedException.php
│   │   └── ValueObjects/
│   │       ├── PostingDraft.php            # immutable struct before INSERT
│   │       └── TransactionDraft.php
│   │
│   ├── Settings/
│   │   ├── Models/
│   │   │   ├── PlatformSetting.php
│   │   │   └── MerchantSetting.php
│   │   ├── Services/
│   │   │   └── SettingsResolver.php        # 5-level precedence + cache
│   │   └── SettingKeys.php                 # const enum of every known key
│   │
│   ├── Fees/
│   │   ├── Models/
│   │   │   ├── FeeSchedule.php
│   │   │   └── FeeRule.php
│   │   └── Services/
│   │       └── FeeCalculator.php           # clamp(flat + floor(gross*bps/10000), floor, cap)
│   │
│   ├── Merchants/
│   │   ├── Models/
│   │   │   ├── Merchant.php
│   │   │   ├── MerchantUser.php
│   │   │   ├── ApiKey.php                  # pk_test_ / pk_live_ / sk_test_ / sk_live_
│   │   │   └── KycSubmission.php
│   │   ├── Services/
│   │   │   ├── MerchantOnboarding.php      # unbundled per MerchantType
│   │   │   ├── ApiKeyIssuer.php
│   │   │   └── LivePromotion.php           # sandbox → live gate
│   │   └── Enums/
│   │       ├── MerchantType.php            # developer, sole_prop, ltd, mda, aggregator, bank
│   │       └── KycTier.php                 # tier1, tier2, tier3
│   │
│   ├── Rails/
│   │   ├── Contracts/
│   │   │   └── PaymentRail.php             # interface: initialize(), verify(), refund()
│   │   ├── Nip/
│   │   │   ├── NipRail.php                 # implements PaymentRail
│   │   │   ├── NibssClient.php             # HTTP wrapper
│   │   │   ├── VirtualAccountIssuer.php
│   │   │   ├── InboundCreditHandler.php
│   │   │   └── OutboundTransferClient.php
│   │   ├── Card/
│   │   │   ├── CardRail.php                # implements PaymentRail
│   │   │   ├── InterswitchClient.php
│   │   │   ├── HostedSessionFactory.php
│   │   │   ├── TokenVault.php              # maps our token ↔ Interswitch token
│   │   │   └── WebhookVerifier.php         # HMAC verify
│   │   ├── Ussd/                           # stubbed for day 1
│   │   ├── Qr/                             # stubbed for day 1
│   │   └── Sandbox/                        # added 2026-05-10; deterministic mock collections
│   │       ├── OutcomeResolver.php         # pure: rail+amount/PAN → SandboxOutcome
│   │       ├── SandboxOutcome.php          # value object
│   │       ├── SandboxChargeService.php    # orchestrates initialize + queues webhook
│   │       ├── SandboxCheckoutService.php  # card PAN/OTP/force-settle handlers
│   │       ├── SandboxChargeState.php      # Eloquent model (sandbox_charge_state aux table)
│   │       └── InitializeChargeResult.php  # value object returned to controller
│   │
│   ├── Transactions/
│   │   ├── Services/
│   │   │   ├── TransactionInitializer.php  # orchestrates rail → posting builder → LedgerPoster
│   │   │   ├── TransactionVerifier.php
│   │   │   └── RefundService.php
│   │   └── Enums/
│   │       ├── TransactionType.php
│   │       └── TransactionStatus.php
│   │
│   ├── Settlement/
│   │   ├── Services/
│   │   │   ├── SettlementBatcher.php       # group by merchant per settlement.cycle
│   │   │   └── PayoutExecutor.php          # dispatch NIP transfer via NipRail
│   │   └── Models/
│   │       └── SettlementBatch.php
│   │
│   ├── Webhooks/
│   │   ├── Services/
│   │   │   ├── WebhookDispatcher.php       # outbound, queued
│   │   │   ├── SignatureSigner.php         # X-Readies-Signature
│   │   │   └── EventPayloadBuilder.php
│   │   └── Models/
│   │       ├── WebhookEndpoint.php
│   │       └── WebhookEvent.php
│   │
│   ├── Kyc/
│   │   ├── Providers/
│   │   │   ├── BvnVerifier.php             # interface
│   │   │   ├── BvnVerificationResult.php   # value object
│   │   │   ├── DojahBvnVerifier.php        # real impl (Dojah /kyc/bvn/basic)
│   │   │   ├── StubBvnVerifier.php         # deterministic dev/test impl
│   │   │   ├── CacVerifier.php             # interface
│   │   │   ├── CacVerificationResult.php   # value object
│   │   │   ├── DojahCacVerifier.php        # real impl (Dojah /kyc/cac/basic)
│   │   │   └── StubCacVerifier.php         # deterministic dev/test impl
│   │   ├── Services/
│   │   │   └── KycSubmissionService.php    # submitSoleProp + submitLtd
│   │   └── Models/
│   │       └── KycSubmission.php
│   │
│   │   # NOTE: split into BvnVerifier + CacVerifier interfaces (one impl per
│   │   # provider per check) instead of a single KycProvider, because BVN and
│   │   # CAC have very different request/response shapes and a unified
│   │   # interface would have leaked rail-specific args. Real impls today are
│   │   # Dojah-only; NIBSS-direct BVN remains an option if Dojah pricing creeps.
│   │
│   └── Admin/                              # added 2026-04-23 (admin console — KYC review + future ops)
│       └── Models/
│           └── AdminUser.php               # separate table from merchant_users
│
├── Http/
│   ├── Controllers/
│   │   └── Api/
│   │       └── V1/
│   │           ├── TransactionController.php
│   │           ├── VirtualAccountController.php
│   │           ├── TransferController.php
│   │           ├── RefundController.php
│   │           ├── CustomerController.php
│   │           ├── BalanceController.php
│   │           ├── SettlementController.php
│   │           ├── FeeQuoteController.php
│   │           ├── SettingsController.php
│   │           ├── WebhookEventController.php
│   │           ├── WebhookTestController.php
│   │           └── Admin/                  # added 2026-04-23
│   │               ├── AdminAuthController.php          # login, me, logout
│   │               └── AdminKycSubmissionsController.php # queue + approve/reject + doc stream
│   ├── Middleware/
│   │   ├── AuthenticatePublicApiKey.php    # added 2026-05-10; alias `public-api-key` (also `:api-key-only` flag).
│   │   │                                   # Dual-auth: sk_*/pk_* → API key path; otherwise → Sanctum personal-access-token.
│   │   │                                   # Sets `merchant_id`, `api_key_environment` (sandbox/live), `auth_mode` on request attrs.
│   │   ├── RequestId.php                   # sets X-Request-Id on every response — TODO
│   │   ├── OpenApiValidate.php             # validates req/res against docs/openapi.yaml — TODO
│   │   ├── RateLimitByKey.php              # TODO
│   │   └── EnsureAdmin.php                 # added 2026-04-23; alias `admin`
│   ├── Requests/                           # form requests = validation
│   │   └── V1/
│   │       ├── InitializeTransactionRequest.php
│   │       ├── CreateRefundRequest.php
│   │       ├── CreateTransferRequest.php
│   │       └── ...
│   └── Resources/                          # response transformers (Transaction → JSON)
│       └── V1/
│           ├── TransactionResource.php
│           ├── TransferResource.php
│           ├── BalanceResource.php
│           └── ...
│
├── Jobs/
│   ├── DispatchSandboxChargeWebhook.php    # added 2026-05-10; flips status, signs+POSTs charge.* via WebhookDispatcher.
│   │                                       # The eventual generic DispatchWebhook job (live rails) will share this shape.
│   ├── RunSettlementBatch.php              # per-merchant batch run — TODO
│   ├── ReleaseReserve.php                  # reserve → wallet move — TODO
│   ├── ExpireMerchantPendingHold.php       # pending → wallet move after hold window — TODO
│   ├── RetryFailedNipInbound.php           # TODO
│   └── VerifyCardAfterRedirect.php         # post-3DS verification poller — TODO
│
├── Providers/
│   ├── AppServiceProvider.php
│   ├── DomainServiceProvider.php           # binds all domain service interfaces
│   ├── RailServiceProvider.php             # binds PaymentRail → Nip/Card impls
│   └── RouteServiceProvider.php
│
├── Support/
│   ├── Money.php                           # Brick\Money wrapper with ReadiesPay conventions
│   ├── Ulid.php                            # transaction references
│   ├── CanonicalJson.php                   # deterministic JSON for idempotency hash
│   └── ErrorEnvelope.php                   # single source for error-response shape
│
└── Exceptions/
    ├── Handler.php                         # maps ApiException subclasses → OpenAPI Error shape
    └── Api/
        ├── ApiException.php                # base
        ├── ValidationFailed.php
        ├── Unauthorized.php
        ├── NotFound.php
        ├── IdempotencyKeyMisuseException.php
        ├── CardDeclined.php
        ├── NipRejected.php
        └── RateLimited.php
```

## Domain boundaries — who calls whom

```
HTTP Controller
  → TransactionInitializer (Transactions)
      → PaymentRail impl (Rails/Nip or Rails/Card)
          → NibssClient / InterswitchClient
      → PostingBuilder (Ledger)
          ← SettingsResolver (Settings)
          ← FeeCalculator (Fees)
      → LedgerPoster (Ledger)
      → dispatch(DispatchWebhook) job (Webhooks)
```

**Rule:** controllers never touch `LedgerPoster` directly and never build postings. They call a domain service (usually in `Transactions/Services/`) that orchestrates the flow.

**Rule:** domain services under `Domain/*/Services/` never inject controllers, never touch `request()`, never care about HTTP. They take plain PHP value objects.

**Rule:** domain services don't cross horizontally without going through a Service. E.g., `Rails/Nip/NipRail` does **not** call `Ledger/LedgerPoster`. The orchestrator in `Transactions/Services/TransactionInitializer` calls both.

This is the seam that makes the Go migration clean later: we lift `Ledger` out as a standalone service, and `Transactions/Services/TransactionInitializer` just changes which implementation it calls (HTTP client vs in-process).

## Key conventions

### Money

```php
use App\Support\Money;

$gross = Money::ofMinor(1_000_000, 'NGN');     // ₦10,000.00
$fee   = $feeCalculator->compute($merchant, 'nip', $gross);
$net   = $gross->minus($fee);
```

No raw ints crossing function boundaries. No `(int)($x * 100)`. No floats. The only place `amount_minor` appears as a bare int is at the DB row boundary and the API JSON boundary — both crossings go through `Money::ofMinor()` / `->getMinorAmount()->toInt()`.

### Errors

Every API error is thrown as a subclass of `App\Exceptions\Api\ApiException`, which the `Handler` renders as:

```json
{
  "status": "error",
  "code": "CARD_DECLINED",
  "message": "Issuing bank declined the charge.",
  "request_id": "req_01HWXY...",
  "details": []
}
```

Controllers never `return response()->json([...], 422)` directly — that bypasses the envelope.

### Idempotency

Middleware `IdempotencyKey`:
1. If `Idempotency-Key` header present, looks up `(merchant_id, key)` in `idempotency_keys`
2. If hit with matching `request_hash` → returns cached `response_snapshot`
3. If hit with different hash → throws `IdempotencyKeyMisuseException` (409)
4. If miss → passes through; `LedgerPoster` writes the key + snapshot on commit

Controllers that mutate state accept an `Idempotency-Key` header (see OpenAPI). Non-mutating GETs ignore it.

### Rail interface

```php
namespace App\Domain\Rails\Contracts;

interface PaymentRail
{
    public function initialize(InitializeRequest $req): InitializeResult;
    public function verify(string $reference): VerifyResult;
    public function refund(string $reference, ?Money $amount): RefundResult;
    public function supports(string $feature): bool;
}
```

Adding USSD = new `Rails/Ussd/UssdRail.php` implementing this interface, one binding added in `RailServiceProvider`. No change to `TransactionInitializer`.

### Queue jobs over inline async

Anything that can fail, take time, or needs retry is a `ShouldQueue` job:
- Webhook dispatch (5 retries: 1m, 5m, 30m, 2h, 12h — see `DispatchWebhook`)
- Settlement batch run (per-merchant, idempotent)
- Reserve release, hold expiry (scheduled from `reserve_releases` table)
- Card verify-after-redirect poller (falls back from webhook)

Workers run via SiteGround cron: `* * * * * cd <app> && php artisan schedule:run`. The scheduler dispatches `queue:work --stop-when-empty --max-time=55`. Week 2 we add a second entry for longer-running workers if needed.

### Routes

```php
// routes/api.php
Route::prefix('v1')
    ->middleware(['api.request_id', 'api.key', 'api.openapi', 'api.rate_limit'])
    ->group(function () {
        Route::post('/transactions/initialize', [TransactionController::class, 'initialize'])
            ->middleware('api.idempotency');
        Route::get('/transactions/{reference}', [TransactionController::class, 'show']);
        Route::get('/transactions', [TransactionController::class, 'index']);

        Route::post('/charges', [TransactionController::class, 'charge'])
            ->middleware('api.idempotency');

        Route::post('/refunds', [RefundController::class, 'store'])
            ->middleware('api.idempotency');

        Route::apiResource('/virtual-accounts', VirtualAccountController::class)
            ->only(['index', 'store', 'show']);

        Route::post('/transfers', [TransferController::class, 'store'])
            ->middleware('api.idempotency');
        Route::get('/transfers/{id}', [TransferController::class, 'show']);
        Route::post('/transfers/recipient-verify', [TransferController::class, 'verifyRecipient']);

        Route::apiResource('/customers', CustomerController::class)
            ->only(['store', 'show']);
        Route::get('/customers/{id}/cards', [CustomerController::class, 'cards']);

        Route::get('/balance', [BalanceController::class, 'show']);
        Route::get('/settlements', [SettlementController::class, 'index']);
        Route::get('/settlements/{id}', [SettlementController::class, 'show']);

        Route::post('/fees/quote', [FeeQuoteController::class, 'quote']);

        Route::get('/settings', [SettingsController::class, 'show']);
        Route::patch('/settings', [SettingsController::class, 'update']);

        Route::get('/webhook-events', [WebhookEventController::class, 'index']);
        Route::post('/webhooks/test', [WebhookTestController::class, 'fire']);
    });
```

## `config/` map

| File | Contents |
|---|---|
| `config/readies.php` | Environment flags, API versioning, reference prefix, webhook signing algo, request-id header name |
| `config/rails.php` | Rail-specific config: Interswitch URLs/IDs, NIBSS URLs/institution code, sandbox vs live switch |
| `config/fees.php` | Hard-fallback fee values used only when no DB rule matches (seed-of-last-resort) |
| `config/queue.php` | Queue connections (default: database on day 1, redis later) |
| `config/database.php` | MySQL connection (single application DB day 1) |
| `config/services.php` | External service creds: Dojah, CAC, NIMC |

Secrets (API keys, HMAC secrets, DB passwords) live in `.env` — never in config files.

## `database/` contents

- `migrations/` — one file per table per the list in `LEDGER_SCHEMA.md`, plus merchant/user/api_key tables
- `seeders/`:
  - `SystemAccountsSeeder.php` — `nip_clearing`, `isw_receivable`, `fee_income`, `suspense`, `rounding`, `scheme_expense`, `chargeback_loss`, `settlement_payable`, `bank_operating`
  - `PlatformSettingsSeeder.php` — the 14 day-1 keys from the settings catalog
  - `DefaultFeeScheduleSeeder.php` — `default` schedule + NIP/card rules
- `factories/` — test fixtures per domain model

## `tests/` tree

```
tests/
├── Unit/
│   ├── Ledger/
│   │   ├── LedgerPosterTest.php            # double-entry balance, idempotency, serializable retry
│   │   ├── FeeCalculatorTest.php           # cap/floor/bps math, edge cases
│   │   ├── PostingBuilderTest.php          # reserve + hold splits
│   │   └── SettingsResolverTest.php        # 5-level precedence
│   ├── Rails/
│   │   ├── Nip/VirtualAccountIssuerTest.php
│   │   └── Card/HostedSessionFactoryTest.php
│   └── Support/
│       └── MoneyTest.php
├── Feature/
│   ├── Api/
│   │   ├── TransactionControllerTest.php   # POST /transactions/initialize happy + error paths
│   │   ├── TransferControllerTest.php
│   │   └── ...
│   └── Webhooks/
│       └── SignatureVerifyTest.php
├── Integration/
│   ├── NibssSandboxTest.php                # hits NIBSS sandbox via MCP creds
│   ├── InterswitchSandboxTest.php
│   └── EndToEndNipFlowTest.php             # virtual account issue → simulate credit → verify → webhook
└── TestCase.php                            # base: in-memory DB, seeded accounts, fake queues
```

Unit tests hit no network. Feature tests use Laravel's in-memory SQLite for fast runs. Integration tests need `.env.test` with sandbox creds and are run on Day 9 via the apitest MCP.

## Adding a new thing — cheat sheet

| You want to... | You touch |
|---|---|
| Add a new endpoint | `Http/Controllers/Api/V1/`, `Http/Requests/`, `Http/Resources/`, `routes/api.php`, `docs/openapi.yaml`, corresponding domain service |
| Add a new rail (USSD, QR) | `Domain/Rails/<Name>/<Name>Rail.php` implementing `PaymentRail`; binding in `RailServiceProvider`; rule rows in `fee_rules`; nothing else changes |
| Add a new webhook event | New event name in `Domain/Webhooks/Events.php` enum; builder case in `EventPayloadBuilder`; dispatch point in relevant service; document under `webhooks:` in `openapi.yaml` |
| Change a fee | Update a `fee_rules` row — no code change; `fee_schedule_compute` MCP tool confirms the new math |
| Change a policy (reserve, settlement cycle, negative balance) | Update `platform_settings` or `merchant_settings` — no code change |
| Add a new KYC provider | New class in `Domain/Kyc/Providers/` implementing `KycProvider`; binding; provider selector in `KycVerifier` |
| Extract a domain to Go (later) | Wrap the domain's public Services with HTTP clients; controllers call those; old in-process impl stays as a fallback behind a feature flag |

## Composer dependencies (day 1)

```
"require": {
    "php": "^8.3",
    "laravel/framework": "^11.0",
    "brick/money": "^0.9",
    "guzzlehttp/guzzle": "^7.9",
    "laravel/sanctum": "^4.0",
    "spatie/laravel-activitylog": "^4.8",
    "symfony/uid": "^7.1",
    "league/openapi-psr7-validator": "^0.22",
    "ramsey/uuid": "^4.7"
}
```

`laravel/horizon` (queue UI) and `laravel/pennant` (feature flags) come in week 2 when we have Redis.

## `.env.example` outline

```
APP_NAME=ReadiesPay
APP_ENV=production
APP_KEY=
APP_URL=https://api.readiespay.com
APP_DEBUG=false

DB_CONNECTION=mysql
DB_HOST=
DB_PORT=3306
DB_DATABASE=
DB_USERNAME=
DB_PASSWORD=

QUEUE_CONNECTION=database
CACHE_STORE=database

READIES_ENV=production                        # or sandbox
READIES_REFERENCE_PREFIX=RP

# Interswitch
ISW_BASE_URL=
ISW_MERCHANT_ID=
ISW_CLIENT_ID=
ISW_CLIENT_SECRET=
ISW_TERMINAL_ID=
ISW_WEBHOOK_SECRET=

# NIBSS
NIBSS_BASE_URL=
NIBSS_CLIENT_ID=
NIBSS_CLIENT_SECRET=
NIBSS_INSTITUTION_CODE=
NIBSS_SIGNING_KEY_PATH=/path/to/nibss.pem

# KYC (Dojah BVN + CAC)
DOJAH_APP_ID=
DOJAH_API_KEY=
DOJAH_BASE_URL=https://sandbox.dojah.io   # flip to https://api.dojah.io once business approval lands

# Webhook signing
READIES_WEBHOOK_SIGNING_SECRET=
```

All placeholders on Day 1; real values land Day 2 per the brief.
