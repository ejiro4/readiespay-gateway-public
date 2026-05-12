# ReadiesPay Ledger — Schema, Settings & Invariants (v0.2, PHP/Laravel)

The ledger is the single source of truth for money. It is the highest-risk artifact in the 10-day plan: every other component (dashboard, webhooks, settlement, reconciliation, disputes) reads from or writes through this schema. Errors here cost money and destroy trust; errors elsewhere can be re-shipped.

Policy dimensions that used to be open questions — pricing, settlement timing, hold windows, negative-balance handling — are now **settings-driven**. Platform admins set defaults; merchants override within allowed ranges; the ledger reads the effective value at posting time.

## Principles

1. **Double-entry.** Every financial event produces ≥2 postings. Sum of debits = sum of credits per transaction. No single-sided writes.
2. **Append-only.** The `postings` table has no UPDATE or DELETE path. Corrections are booked as reversing transactions; history is immutable.
3. **Integer minor units.** All amounts are `BIGINT` in the smallest unit of the currency (kobo for NGN). Money operations in PHP go through `Brick\Money\Money` — never `float`, never `(int)($amount * 100)`.
4. **Idempotency at the edge.** Every write path requires a caller-supplied idempotency key. Duplicate keys return the prior result; they do not double-post.
5. **Currency-aware.** Accounts are single-currency. Cross-currency movements are two linked transactions with an FX leg (deferred from day 1).
6. **SERIALIZABLE isolation + row locks.** MySQL 8 InnoDB. Inside `DB::transaction()`: `DB::statement('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE')` + `->lockForUpdate()` on affected `account_balances` rows, locked in ascending `account_id` order to avoid deadlock.
7. **Policy is configuration.** Pricing, settlement timing, hold windows, and negative-balance rules live in `platform_settings` + `merchant_settings`. Code reads effective values; no hard-coded numbers in posting logic.

## Chart of accounts (day-1 minimum)

| Account code | Type | Normal side | Purpose |
|---|---|---|---|
| `nip_clearing` | ASSET | DR | NIBSS settlement position — inbound not yet credited to merchant, outbound queued |
| `isw_receivable` | ASSET | DR | Card sales not yet settled from Interswitch |
| `bank_operating` | ASSET | DR | The MFB's own operating bank account |
| `merchant_wallet:<id>` | LIABILITY | CR | One per merchant — spendable balance we owe them |
| `merchant_pending:<id>` | LIABILITY | CR | Inbound in risk/hold window, not yet spendable |
| `merchant_reserve:<id>` | LIABILITY | CR | Chargeback reserve held per `reserve.*` settings |
| `settlement_payable` | LIABILITY | CR | Batched payouts queued to leave our bank |
| `fee_income` | INCOME | CR | ReadiesPay's take, computed per fee schedule |
| `scheme_expense` | EXPENSE | DR | Fees we pay Interswitch/NIBSS/card schemes |
| `chargeback_loss` | EXPENSE | DR | Unrecovered disputes |
| `suspense` | EQUITY | CR | Unknown inbound, held until ops investigates |
| `rounding` | EQUITY | CR | Sub-kobo rounding remainder |

## Settings model

Two-layer with deterministic precedence:

```
  effective value = first non-null of:
    1. merchant_settings (merchant_id, rail, key)   -- per-merchant, per-rail override
    2. merchant_settings (merchant_id, NULL, key)   -- per-merchant override
    3. platform_settings (NULL, rail, key)          -- per-rail platform default
    4. platform_settings (NULL, NULL, key)          -- global platform default
    5. hard-coded fallback in code                  -- last resort
```

Cached in Laravel's `Cache` facade with TTL 60s; `settings_set` bumps a global `settings:version` counter, appended to cache keys so writes are visible immediately.

### `platform_settings`

```sql
CREATE TABLE platform_settings (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  scope_rail ENUM('nip','card','ussd','qr','internal') NULL,  -- NULL = applies to all rails
  key_name   VARCHAR(128) NOT NULL,
  value      JSON         NOT NULL,
  value_type ENUM('string','int','decimal','bool','enum','json') NOT NULL,
  updated_by BIGINT UNSIGNED NULL,                             -- admin user id
  updated_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (id),
  UNIQUE KEY uk_platform_settings (scope_rail, key_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### `merchant_settings`

```sql
CREATE TABLE merchant_settings (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  merchant_id  BIGINT UNSIGNED NOT NULL,
  scope_rail   ENUM('nip','card','ussd','qr','internal') NULL,
  key_name     VARCHAR(128) NOT NULL,
  value        JSON         NOT NULL,
  value_type   ENUM('string','int','decimal','bool','enum','json') NOT NULL,
  reason       VARCHAR(255) NULL,                              -- why this override exists
  updated_by   BIGINT UNSIGNED NULL,
  updated_at   TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  created_at   TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (id),
  UNIQUE KEY uk_merchant_settings (merchant_id, scope_rail, key_name),
  CONSTRAINT fk_merchant_settings_merchant FOREIGN KEY (merchant_id) REFERENCES merchants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### `fee_schedules` and `fee_rules`

Fees are complex enough to deserve their own tables — a merchant is assigned to a named schedule; each schedule has per-rail rules.

```sql
CREATE TABLE fee_schedules (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(64)  NOT NULL,              -- 'default', 'enterprise_tier_1', 'startup', etc.
  name        VARCHAR(255) NOT NULL,
  description TEXT         NULL,
  is_default  BOOLEAN      NOT NULL DEFAULT FALSE,
  created_at  TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at  TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (id),
  UNIQUE KEY uk_fee_schedules_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE fee_rules (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  fee_schedule_id     BIGINT UNSIGNED NOT NULL,
  rail                ENUM('nip','card','ussd','qr','internal') NOT NULL,
  currency            CHAR(3)      NOT NULL,
  flat_minor          BIGINT       NOT NULL DEFAULT 0,         -- additive flat fee
  percentage_bps      INT UNSIGNED NOT NULL DEFAULT 0,         -- basis points (1% = 100 bps)
  cap_minor           BIGINT       NULL,                       -- max fee, if capped
  floor_minor         BIGINT       NULL,                       -- min fee, if floored
  min_amount_minor    BIGINT       NULL,                       -- rule applies above this gross
  max_amount_minor    BIGINT       NULL,                       -- ... and up to this gross (NULL = infinity)
  scheme_expense_bps  INT UNSIGNED NOT NULL DEFAULT 0,         -- what we pay the scheme; informational, posted to scheme_expense
  scheme_expense_flat_minor BIGINT NOT NULL DEFAULT 0,
  effective_from      TIMESTAMP(6) NOT NULL,
  effective_to        TIMESTAMP(6) NULL,
  PRIMARY KEY (id),
  KEY idx_fee_rules_schedule (fee_schedule_id, rail, currency, effective_from),
  CONSTRAINT fk_fee_rules_schedule FOREIGN KEY (fee_schedule_id) REFERENCES fee_schedules(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Merchants reference a schedule via `merchants.fee_schedule_id` or override via a `merchant_settings` entry with `key_name = 'fee.schedule_code'`. Per-rail overrides use `scope_rail`.

### Fee computation formula

```
fee_minor = clamp(
    flat_minor + floor(gross_minor * percentage_bps / 10000),
    floor_minor,
    cap_minor
)
```

All arithmetic in integer kobo; no floats. Sub-kobo remainders from division are taken by the `rounding` account.

### Settings catalog (day-1)

| Key | Type | Default (hard fallback) | Per-merchant override? | Per-rail override? | Notes |
|---|---|---|---|---|---|
| `fee.schedule_code` | string | `default` | ✓ | ✓ | Which `fee_schedules.code` a merchant uses |
| `settlement.cycle` | enum | `t_plus_1` | ✓ | ✓ | `t_plus_0`, `t_plus_1`, `t_plus_2`, `manual` |
| `settlement.cutoff_time_wat` | string | `17:00` | ✓ | ✗ | HH:MM in WAT; funds posted before cutoff fall into today's batch |
| `settlement.auto_payout` | bool | `true` | ✓ | ✗ | If false, merchant initiates payouts manually from dashboard |
| `settlement.min_payout_minor` | int | `100000` (₦1,000) | ✓ | ✗ | Don't fire payout under this |
| `reserve.enabled` | bool | `false` | ✓ | ✓ | Master switch for chargeback reserve |
| `reserve.percentage_bps` | int | `0` | ✓ | ✓ | 500 = 5% of every inbound held |
| `reserve.duration_days` | int | `30` | ✓ | ✓ | How many days until reserve releases |
| `reserve.cap_minor` | int | NULL | ✓ | ✓ | Total reserve never exceeds this; overflow goes straight to wallet |
| `hold.pending_duration_minutes` | int | `0` | ✓ | ✓ | Minutes inbound sits in `merchant_pending` before moving to `merchant_wallet` (fraud-hold window; 0 = instant) |
| `wallet.allow_negative` | bool | `false` | ✓ | ✗ | If false, chargebacks that exceed balance book directly to `chargeback_loss`; if true, wallet can go negative up to `wallet.negative_cap_minor` |
| `wallet.negative_cap_minor` | int | `0` | ✓ | ✗ | Max negative balance allowed when `allow_negative=true` |
| `wallet.writeoff_account` | string | `chargeback_loss` | ✗ | ✗ | Account code that absorbs shortfall; admin-only |
| `limits.single_txn_minor` | int | `50000000` (₦500k) | ✓ | ✓ | Max single transaction |
| `limits.daily_volume_minor` | int | NULL | ✓ | ✓ | Daily merchant volume cap; NULL = no cap |

These seed rows go into `006_seed_platform_settings.sql`.

## Core tables

### `accounts`

```sql
CREATE TABLE accounts (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code         VARCHAR(64)     NOT NULL,
  owner_type   ENUM('system','merchant','customer') NOT NULL,
  owner_id     BIGINT UNSIGNED NULL,
  type         ENUM('asset','liability','income','expense','equity') NOT NULL,
  normal_side  ENUM('debit','credit') NOT NULL,
  currency     CHAR(3)         NOT NULL,
  status       ENUM('active','frozen','closed') NOT NULL DEFAULT 'active',
  metadata     JSON            NULL,
  created_at   TIMESTAMP(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at   TIMESTAMP(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (id),
  UNIQUE KEY uk_accounts_code (code),
  KEY idx_accounts_owner (owner_type, owner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### `transactions`

Business-level grouping. One payment / payout / refund = one transaction regardless of how many postings it produces.

```sql
CREATE TABLE transactions (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference           CHAR(26)        NOT NULL,          -- ULID
  type                ENUM('payment','payout','refund','chargeback','fee','reversal','fx','adjustment','reserve_release') NOT NULL,
  status              ENUM('pending','posted','reversed','failed') NOT NULL DEFAULT 'pending',
  merchant_id         BIGINT UNSIGNED NULL,
  rail                ENUM('nip','card','ussd','qr','internal') NULL,
  gross_amount_minor  BIGINT          NOT NULL,
  fee_amount_minor    BIGINT          NOT NULL DEFAULT 0,
  net_amount_minor    BIGINT          NOT NULL,
  currency            CHAR(3)         NOT NULL,
  idempotency_key     VARCHAR(128)    NULL,
  external_reference  VARCHAR(128)    NULL,
  narration           VARCHAR(255)    NULL,
  settings_snapshot   JSON            NULL,              -- effective settings at posting time (audit)
  metadata            JSON            NULL,
  posted_at           TIMESTAMP(6)    NULL,
  reversed_at         TIMESTAMP(6)    NULL,
  reversed_by         BIGINT UNSIGNED NULL,
  created_at          TIMESTAMP(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at          TIMESTAMP(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (id),
  UNIQUE KEY uk_transactions_reference (reference),
  UNIQUE KEY uk_transactions_idempotency (merchant_id, idempotency_key),
  KEY idx_transactions_merchant (merchant_id, created_at),
  KEY idx_transactions_external (external_reference),
  KEY idx_transactions_status (status, created_at),
  CONSTRAINT fk_transactions_reversed_by FOREIGN KEY (reversed_by) REFERENCES transactions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

`settings_snapshot` stores the effective policy values at posting time — if settings later change, historical postings remain auditable against the rules that actually applied.

### `postings` (append-only)

```sql
CREATE TABLE postings (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  transaction_id  BIGINT UNSIGNED NOT NULL,
  account_id      BIGINT UNSIGNED NOT NULL,
  side            ENUM('debit','credit') NOT NULL,
  amount_minor    BIGINT          NOT NULL,             -- always positive
  currency        CHAR(3)         NOT NULL,
  sequence        SMALLINT UNSIGNED NOT NULL,
  posted_at       TIMESTAMP(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (id),
  UNIQUE KEY uk_postings_tx_seq (transaction_id, sequence),
  KEY idx_postings_account_time (account_id, posted_at, id),
  CONSTRAINT fk_postings_transaction FOREIGN KEY (transaction_id) REFERENCES transactions(id),
  CONSTRAINT fk_postings_account FOREIGN KEY (account_id) REFERENCES accounts(id),
  CONSTRAINT ck_postings_amount_positive CHECK (amount_minor > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

**UPDATE and DELETE on this table are not permitted for the app user.** Enforced at MySQL grant level:

```sql
GRANT SELECT, INSERT ON <database>.postings TO '<app_user>'@'%';
-- NO UPDATE, NO DELETE, ever.
```

### `account_balances` (denormalized cache)

```sql
CREATE TABLE account_balances (
  account_id     BIGINT UNSIGNED NOT NULL,
  balance_minor  BIGINT          NOT NULL DEFAULT 0,
  currency       CHAR(3)         NOT NULL,
  version        BIGINT UNSIGNED NOT NULL DEFAULT 0,
  updated_at     TIMESTAMP(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (account_id),
  CONSTRAINT fk_balances_account FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Balance is **always derivable** from `SUM(postings)`. The cache is a read-optimization; the nightly `ledger_cache_audit` job reconciles cache vs. sum and pages ops on drift.

### `idempotency_keys`

```sql
CREATE TABLE idempotency_keys (
  merchant_id       BIGINT UNSIGNED NOT NULL,
  key_value         VARCHAR(128)    NOT NULL,
  request_hash      CHAR(64)        NOT NULL,           -- SHA-256 of canonical request body
  transaction_id    BIGINT UNSIGNED NOT NULL,
  response_snapshot JSON            NULL,
  created_at        TIMESTAMP(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  expires_at        TIMESTAMP(6)    NOT NULL,
  PRIMARY KEY (merchant_id, key_value),
  KEY idx_idempotency_expiry (expires_at),
  CONSTRAINT fk_idempotency_transaction FOREIGN KEY (transaction_id) REFERENCES transactions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Collision on `(merchant_id, key_value)` with a **different** `request_hash` → `409 IDEMPOTENCY_KEY_MISUSE`. Same hash → return `response_snapshot`.

### `reserve_releases` (scheduler queue)

Tracks when held funds should move from `merchant_reserve:<id>` → `merchant_wallet:<id>`. A cron job (`release:due` artisan command) scans this every minute.

```sql
CREATE TABLE reserve_releases (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  merchant_id    BIGINT UNSIGNED NOT NULL,
  source_tx_id   BIGINT UNSIGNED NOT NULL,
  amount_minor   BIGINT          NOT NULL,
  currency       CHAR(3)         NOT NULL,
  release_at     TIMESTAMP(6)    NOT NULL,
  released_tx_id BIGINT UNSIGNED NULL,
  released_at    TIMESTAMP(6)    NULL,
  status         ENUM('scheduled','released','cancelled') NOT NULL DEFAULT 'scheduled',
  created_at     TIMESTAMP(6)    NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (id),
  KEY idx_reserve_due (status, release_at),
  CONSTRAINT fk_reserve_source FOREIGN KEY (source_tx_id) REFERENCES transactions(id),
  CONSTRAINT fk_reserve_released FOREIGN KEY (released_tx_id) REFERENCES transactions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

## Worked examples (settings-driven)

All amounts in kobo. NGN. Merchant `M123`.

### Example 1: NIP inbound ₦10,000, no reserve, no hold

Effective settings for M123 on NIP:
- `fee.schedule_code = "default"` → flat 0, percentage 150 bps (1.5%), cap ₦2,000, floor 0
- `reserve.enabled = false`
- `hold.pending_duration_minutes = 0`

Computed: `fee = min(cap, max(floor, 0 + 1_000_000 * 150 / 10000)) = 15_000`.

Transaction `type=payment`, `rail=nip`, `gross=1_000_000`, `fee=15_000`, `net=985_000`.

| seq | account | side | amount |
|---|---|---|---|
| 0 | `nip_clearing` | DR | 1,000,000 |
| 1 | `merchant_wallet:M123` | CR | 985,000 |
| 2 | `fee_income` | CR | 15,000 |

### Example 2: NIP inbound ₦10,000 with 5% reserve for 30 days + 10-min fraud hold

Effective settings for M123 on NIP:
- Same fee rule → `fee = 15_000`
- `reserve.enabled = true`, `reserve.percentage_bps = 500`, `reserve.duration_days = 30`
- `hold.pending_duration_minutes = 10`

Reserve on net (after fee): `reserve = 985_000 * 500 / 10000 = 49_250`. Spendable net: `985_000 - 49_250 = 935_750`. But first 10 minutes of spendable goes to `merchant_pending`.

Transaction `type=payment`:

| seq | account | side | amount |
|---|---|---|---|
| 0 | `nip_clearing` | DR | 1,000,000 |
| 1 | `merchant_pending:M123` | CR | 935,750 |
| 2 | `merchant_reserve:M123` | CR | 49,250 |
| 3 | `fee_income` | CR | 15,000 |

Debits = 1,000,000. Credits = 935,750 + 49,250 + 15,000 = 1,000,000. ✓

Two follow-up transactions get scheduled:
- T+10min: `type=adjustment` moving `merchant_pending:M123` → `merchant_wallet:M123` for ₦9,357.50 (hold expiry)
- T+30d: `type=reserve_release` moving `merchant_reserve:M123` → `merchant_wallet:M123` for ₦492.50 (via `reserve_releases` row)

### Example 3: Card sale ₦20,000 — fee 1.5% = ₦300, scheme expense 1% = ₦200 (we absorb)

| seq | account | side | amount |
|---|---|---|---|
| 0 | `isw_receivable` | DR | 1,980,000 |
| 1 | `scheme_expense` | DR | 20,000 |
| 2 | `merchant_wallet:M123` | CR | 1,970,000 |
| 3 | `fee_income` | CR | 30,000 |

### Example 4: Refund ₦3,000 of a card sale

| seq | account | side | amount |
|---|---|---|---|
| 0 | `merchant_wallet:M123` | DR | 300,000 |
| 1 | `isw_receivable` | CR | 300,000 |

### Example 5: Chargeback ₦5,000 — merchant has ₦10,000 balance, `wallet.allow_negative = false`

Wallet has enough; book against wallet:

| seq | account | side | amount |
|---|---|---|---|
| 0 | `merchant_wallet:M123` | DR | 500,000 |
| 1 | `isw_receivable` | CR | 500,000 |

### Example 6: Chargeback ₦5,000 — wallet only has ₦2,000, `wallet.allow_negative = false`

Settings say no negative. Debit what wallet has, write off the rest:

| seq | account | side | amount |
|---|---|---|---|
| 0 | `merchant_wallet:M123` | DR | 200,000 |
| 1 | `chargeback_loss` | DR | 300,000 |
| 2 | `isw_receivable` | CR | 500,000 |

### Example 7: Chargeback ₦5,000 — `wallet.allow_negative = true`, `wallet.negative_cap_minor = 1_000_000` (₦10k)

Wallet has ₦2,000; going negative to ₦-3,000 is within the ₦-10k cap. Book straight against wallet:

| seq | account | side | amount |
|---|---|---|---|
| 0 | `merchant_wallet:M123` | DR | 500,000 |
| 1 | `isw_receivable` | CR | 500,000 |

Merchant wallet ends at ₦-3,000; collections queue picks up from next inbound.

## Write path (Laravel)

```php
<?php

namespace App\Ledger;

use Brick\Money\Money;
use Illuminate\Support\Facades\DB;

class LedgerPoster
{
    public function post(Transaction $tx, array $postings): PostingResult
    {
        $this->assertBalanced($postings);

        return DB::transaction(function () use ($tx, $postings) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');

            // 1. Idempotency check
            $existing = DB::table('idempotency_keys')
                ->where('merchant_id', $tx->merchantId)
                ->where('key_value', $tx->idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->request_hash !== $tx->requestHash) {
                    throw new IdempotencyKeyMisuseException();
                }
                return PostingResult::fromSnapshot($existing->response_snapshot);
            }

            // 2. Lock affected account_balances rows, ascending id order
            $accountIds = collect($postings)
                ->pluck('account_id')
                ->unique()
                ->sort()
                ->values();

            DB::table('account_balances')
                ->whereIn('account_id', $accountIds)
                ->orderBy('account_id')
                ->lockForUpdate()
                ->get();

            // 3. Snapshot effective settings for audit
            $tx->settingsSnapshot = app(SettingsResolver::class)
                ->effectiveFor($tx->merchantId, $tx->rail);

            // 4. Insert transaction
            $txId = DB::table('transactions')->insertGetId($tx->toRow());

            // 5. Insert postings (append-only)
            foreach ($postings as $i => $p) {
                DB::table('postings')->insert(
                    $p->withTxId($txId)->withSequence($i)->toRow()
                );
            }

            // 6. Update cached balances (signed delta per normal_side)
            foreach ($postings as $p) {
                DB::table('account_balances')
                    ->where('account_id', $p->accountId)
                    ->update([
                        'balance_minor' => DB::raw('balance_minor + ' . $this->signedDelta($p)),
                        'version'       => DB::raw('version + 1'),
                    ]);
            }

            // 7. Record idempotency
            DB::table('idempotency_keys')->insert([
                'merchant_id'       => $tx->merchantId,
                'key_value'         => $tx->idempotencyKey,
                'request_hash'      => $tx->requestHash,
                'transaction_id'    => $txId,
                'response_snapshot' => json_encode(['transaction_ref' => $tx->reference]),
                'expires_at'        => now()->addDays(30),
            ]);

            // 8. Schedule any follow-ups (hold expiry, reserve release) — see ScheduleFollowUps job

            return new PostingResult($txId, $tx->reference);
        }, attempts: 3);  // Laravel auto-retries on serialization failure (SQLSTATE 40001)
    }

    private function assertBalanced(array $postings): void
    {
        $debits  = collect($postings)->where('side', 'debit')->sum('amount_minor');
        $credits = collect($postings)->where('side', 'credit')->sum('amount_minor');
        if ($debits !== $credits) {
            throw new UnbalancedTransactionException($debits, $credits);
        }
    }

    private function signedDelta(Posting $p): int
    {
        // Debit-normal accounts: debits increase, credits decrease.
        // Credit-normal accounts: credits increase, debits decrease.
        $normal = $p->account->normal_side;
        $isIncrease = ($normal === 'debit' && $p->side === 'debit')
            || ($normal === 'credit' && $p->side === 'credit');
        return $isIncrease ? $p->amount_minor : -$p->amount_minor;
    }
}
```

Money arithmetic always via `Brick\Money\Money::ofMinor(...)`; never `(float)` or `(int)($x * 100)`. Serialization failures retry up to 3 times automatically.

## Services (Laravel layer)

- `SettingsResolver` — resolves effective value for `(merchant_id?, rail?, key)` with 60s cache keyed to `settings:version`
- `FeeCalculator::compute(merchant, rail, gross, currency)` — returns `{fee_minor, breakdown}` using the merchant's assigned `fee_schedule_id` + rules
- `PostingBuilder` — knows how to assemble `postings[]` arrays for each transaction type (payment, payout, refund, chargeback, reserve_release) using effective settings
- `LedgerPoster` — the code above; the only class that writes to `postings`
- `ScheduleFollowUps` — queue job dispatched post-commit that inserts `reserve_releases` rows and schedules hold-expiry moves

## Invariants (enforced + audited)

| Invariant | Enforcement |
|---|---|
| Sum of debit postings = sum of credit postings per transaction | App pre-insert; nightly audit re-checks |
| `postings` append-only | MySQL `GRANT` excludes UPDATE/DELETE on `postings` for app user |
| `amount_minor > 0` | `CHECK` constraint |
| Idempotency key uniqueness | PK `(merchant_id, key_value)` |
| Same key + different request = client error | App check against stored `request_hash` |
| `account_balances` matches `SUM(postings)` | Nightly `ledger_cache_audit` via `readies-db-mcp` |
| Merchant wallets respect `wallet.allow_negative` / `wallet.negative_cap_minor` | App check using effective settings; cap breach → book overflow to `wallet.writeoff_account` |
| Settings snapshot is frozen on the transaction | `transactions.settings_snapshot` set at post time; audit trail immune to later setting changes |
| Currency match across a transaction | App check; postings within one tx must share currency |

## Migration plan (Day 2 deliverables)

```
2026_04_22_000001_create_accounts_table.php
2026_04_22_000002_create_transactions_table.php
2026_04_22_000003_create_postings_table.php
2026_04_22_000004_create_account_balances_table.php
2026_04_22_000005_create_idempotency_keys_table.php
2026_04_22_000006_create_platform_settings_table.php
2026_04_22_000007_create_merchant_settings_table.php
2026_04_22_000008_create_fee_schedules_table.php
2026_04_22_000009_create_fee_rules_table.php
2026_04_22_000010_create_reserve_releases_table.php
2026_04_22_000011_seed_system_accounts.php            -- nip_clearing, isw_receivable, fee_income, suspense, rounding, ...
2026_04_22_000012_seed_platform_settings.php          -- hard defaults from the settings catalog table
2026_04_22_000013_seed_default_fee_schedule.php       -- 'default' schedule + NIP/card rules
2026_04_22_000014_lock_postings_grants.php            -- GRANT SELECT, INSERT only on postings for the app DB user
```

Applied via `readies-db-mcp.migration_apply` (which itself wraps `php artisan migrate --force` via the deploy MCP). `migration_verify` checksums each file against Laravel's `migrations` table so drift is caught.

## Out of scope for day 1 (explicit)

- Multi-currency FX transactions — `fx` type stubbed, flow deferred
- Historical backfill — no history to import
- Subledger / journal separation — single journal is fine at day-1 volume
- Account hierarchies (parent-child) — flat codes are sufficient
- Materialized views beyond `account_balances`
- Event sourcing / CDC — may revisit on Hetzner migration
- Per-merchant custom fee formulas — fee schedule + rules cover ~95% of what merchants actually need

## Admin UX for settings (day 1+)

The dashboard needs:
- **Platform settings editor** (admin-only) — key/value/rail grid with audit trail via `spatie/laravel-activitylog`
- **Merchant settings override panel** (admin + support roles) — with `reason` field required for each override
- **Fee schedule editor** — create/edit schedules, per-rail rules with effective_from dating
- **"Effective settings" viewer** per merchant — shows resolved values with source (platform / merchant / per-rail) for debugging

Day 1 ships an admin-only UI; merchant self-service settings (e.g., "adjust my auto-payout cutoff") come post-launch.
