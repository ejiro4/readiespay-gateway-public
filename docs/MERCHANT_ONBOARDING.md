# ReadiesPay Merchant Onboarding — Flow Wireframe (v0.1)

> **As-built status (2026-05-10).** This doc was the original spec. All
> self-service KYC variants are functional end to end — sole proprietor,
> registered business (BN/LTD/PLC/LLP), and platform/aggregator. The
> pre-KYC gate on live activation is enforced both at the API Keys page
> tab toggle and in the backend (`KeysController::requestLive`). MDA + bank
> partner remain manual provisioning by design. **As of 2026-05-10**, the
> "Sandbox-first" core principle below is fully realised: sandbox merchants
> can call `POST /v1/transactions/initialize` against a deterministic mock
> collections layer and receive signed webhooks across all four rails (NIP,
> card, USSD, QR), without provider credentials. See
> `docs/QUICKSTART.md` for the dev integration path and
> `docs/SANDBOX_TESTING.md` for the magic-input catalogue. Live keys
> (`sk_live_*`) are accepted but every collection endpoint returns
> `503 LIVE_MODE_UNAVAILABLE` until real rails ship (NIBSS + Interswitch).

Onboarding is **unbundled**: developers testing the API, sole proprietors, LTDs, MDAs, aggregators, and bank partners each walk a different path at different pace. A single merchant record can be promoted across tiers (dev → sole prop → LTD) without re-signing up — progressive KYC unlocks progressive rails.

## Core principles

1. **Sandbox-first.** Email + password = test keys in under 60 seconds. No KYC gate for sandbox.
2. **Progressive collection.** Only ask for what the current tier/limit needs. Upsell KYC when the merchant tries to take real money.
3. **Resumable.** Every partially-completed step is saved; magic link resumes from where they stopped.
4. **Transparent.** The dashboard always shows what rails are unlocked and what's needed to unlock more.
5. **One record, many promotions.** Moving from sandbox-only to sole-prop to LTD doesn't require a new account.

## Merchant types and KYC requirements

| Type | Sandbox access | Live access gate | Typical limits (day-1 seed) |
|---|---|---|---|
| **Developer** | Email verify only | Cannot take real money; sandbox-only | N/A |
| **Sole Proprietor** | Email verify | BVN + government ID + utility bill + NUBAN | ₦500k/txn, ₦5m/day |
| **Registered Business (BN/LTD/PLC/LLP)** | Email verify | CAC certificate + TIN (optional) + directors' BVN + bank statement + utility. MEMART required for LTD/PLC/LLP only. | ₦5m/txn, ₦50m/day |
| **Revenue Collector / MDA** | Manual provision | MoU + gazette + official mandate letter | Configured per MDA |
| **Aggregator / Sub-merchant platform** | Email verify | Registered-business package + signed platform agreement (5th doc) | Custom (per contract) |
| **Bank / FI partner** | Manual provision | Legal + technical MoU | Custom (per contract) |

## High-level flow (all types)

```
┌──────────────────────────────────────────────────────────────────┐
│  1. SIGNUP          email + password                             │
│  2. VERIFY EMAIL    click magic link → sandbox keys issued       │
│  3. BUSINESS TYPE   pick: dev / sole_prop / ltd / ...            │
│     ├─ DEV       → skip to 7 (sandbox dashboard only)            │
│     └─ others    → continue to 4                                 │
│  4. BUSINESS PROFILE  name, industry, website, support email     │
│  5. KYC             type-specific documents (see below)          │
│  6. SETTLEMENT LINK NUBAN + name-match verify via NIBSS          │
│  7. SANDBOX DASHBOARD  test keys visible, docs linked            │
│  ★  INTEGRATE        sandbox-first: build against sk_test_* in   │
│                      parallel with steps 4–8 (since 2026-05-10)  │
│  8. LIVE PROMOTION  compliance review → live keys issued         │
│  9. SWAP KEY        merchant flips env var sk_test_* → sk_live_* │
│ 10. GO-LIVE         first real transaction flows                 │
└──────────────────────────────────────────────────────────────────┘
```

> Step `★ INTEGRATE` was previously gated until step 9 (live keys issued).
> Since the sandbox mock collections layer shipped on 2026-05-10, dev work
> can proceed in parallel with KYC — step 9 is now just an env-var swap.

## Screen-by-screen — common path

### Screen 1 — Landing (marketing site)

```
┌───────────────────────────────────────────────────────────────┐
│                         ReadiesPay                            │
│         Nigerian payments infrastructure, unbundled.          │
│                                                               │
│                    [Start building — it's free]               │
│                    [Sign in]                                  │
└───────────────────────────────────────────────────────────────┘
```

CTAs → `/signup` and `/login`.

### Screen 2 — Signup

```
┌────────────────────────────────────────────┐
│  Create your account                       │
│  ──────────────────────────────────        │
│  Work email:   [_______________________]   │
│  Password:     [_______________________]   │
│  [ ] I agree to the ToS and Privacy        │
│                                            │
│              [Create account]              │
│                                            │
│  Already registered? Sign in               │
└────────────────────────────────────────────┘
```

Fields: `email`, `password`, `accepted_tos_at`. Email gets a verification link within 10 seconds.

### Screen 3 — Verify email (magic link landing)

```
┌────────────────────────────────────────────┐
│            Email verified ✓                │
│                                            │
│  Your sandbox API keys are ready:          │
│                                            │
│  Publishable: pk_test_a1b2c3...            │
│  Secret:      sk_test_x9y8z7...  [Reveal]  │
│                                            │
│  [Copy as cURL example]  [Open dashboard]  │
└────────────────────────────────────────────┘
```

At this point the merchant is a `developer` type. They can call the sandbox API immediately. If they never come back, that's fine — it costs us nothing.

### Screen 4 — Business type picker (first dashboard visit)

```
┌─────────────────────────────────────────────────────────────┐
│  Welcome to ReadiesPay. What best describes you?            │
│                                                             │
│  ┌──────────────────────┐  ┌──────────────────────┐         │
│  │ Just exploring       │  │ Solo business        │         │
│  │ the API              │  │ (sole proprietor)    │         │
│  │ → Sandbox only       │  │ → Live w/ BVN KYC    │         │
│  │ [Stay in sandbox]    │  │ [Continue]           │         │
│  └──────────────────────┘  └──────────────────────┘         │
│                                                             │
│  ┌──────────────────────┐  ┌──────────────────────┐         │
│  │ Registered company   │  │ Govt / MDA           │         │
│  │ (LTD, PLC, LLP)      │  │ collections          │         │
│  │ → Live w/ CAC KYC    │  │ → Contact us         │         │
│  │ [Continue]           │  │ [Request setup]      │         │
│  └──────────────────────┘  └──────────────────────┘         │
│                                                             │
│  Building a platform? → [I'm an aggregator]                 │
└─────────────────────────────────────────────────────────────┘
```

This determines the KYC branch. Pick is reversible from settings ("promote to LTD").

### Screen 5 — Business profile (for sole-prop / LTD / aggregator)

```
┌────────────────────────────────────────────┐
│  Tell us about your business               │
│  ───────────────────────────────────       │
│  Business name:     [_________________]    │
│  Industry / MCC:    [ select ▼        ]    │
│  Website:           [_________________]    │
│  Support email:     [_________________]    │
│  Support phone:     [_________________]    │
│  Expected monthly   [ select ▼        ]    │
│  volume:            (< ₦5m / ₦5-50m / ...)  │
│                                            │
│          [Save and continue]               │
└────────────────────────────────────────────┘
```

MCC drives risk scoring + reserve defaults later. "Expected volume" is self-declared, used for fraud triage not limits.

### Screen 6a — KYC: Sole Proprietor

```
┌────────────────────────────────────────────┐
│  Identity verification                     │
│  ───────────────────────────────────       │
│  BVN:               [___________]          │
│  [Verify BVN]  →  ✓ matched (Automated)    │
│                                            │
│  Government ID:     [ select type ▼ ]      │
│                     [ upload image   ]     │
│  Selfie liveness:   [ Start liveness ]     │
│                                            │
│  Proof of address:  [ upload utility bill] │
│                                            │
│  Submit for review  [Submit]               │
└────────────────────────────────────────────┘
```

BVN verified real-time via Dojah's `/kyc/bvn/basic` endpoint (returns first/last name + masked mobile; we case-insensitive-match against the supplied name). NIBSS-direct remains an option if Dojah pricing creeps. ID + liveness + address go to a compliance queue; auto-approve for low-risk MCC + BVN match; manual otherwise.

### Screen 6b — KYC: Registered Business (LTD)

```
┌────────────────────────────────────────────┐
│  Business verification                     │
│  ───────────────────────────────────       │
│  RC Number:         [___________]          │
│  [Verify with CAC]  →  ✓ name matched      │
│                                            │
│  TIN:               [___________]          │
│                                            │
│  Directors (from CAC record):              │
│    • <name> — BVN [___________]  [Verify]  │
│    • <name> — BVN [___________]  [Verify]  │
│                                            │
│  Certificate of Incorporation (PDF):       │
│                     [ upload ]             │
│  Memart / CAC status report:               │
│                     [ upload ]             │
│  6-month bank statement:                   │
│                     [ upload ]             │
│                                            │
│              [Submit for review]           │
└────────────────────────────────────────────┘
```

CAC number lookup pulls directors' names → merchant enters BVNs → BVN-to-name match via NIBSS. Any director mismatch blocks submission.

### Screen 7 — Settlement bank linking

```
┌────────────────────────────────────────────┐
│  Where should we settle your payouts?      │
│  ───────────────────────────────────       │
│  Bank:              [ select ▼        ]    │
│  Account number:    [___________]          │
│  [Verify]  →  ✓ "<account name>"           │
│                                            │
│  Account name must match your business     │
│  name (sole prop) or CAC record (LTD).     │
│                                            │
│              [Save and continue]           │
└────────────────────────────────────────────┘
```

NIP name-enquiry confirms NUBAN resolves to a name matching the merchant record. Mismatch = cannot proceed until resolved.

### Screen 8 — Compliance review (async)

```
┌────────────────────────────────────────────┐
│  Under review ⏳                           │
│                                            │
│  We're verifying your documents.           │
│  Typical review: 2 hours for sole prop,    │
│  1 business day for LTD.                   │
│                                            │
│  Sandbox is fully available meanwhile —    │
│  keep building against your test keys.     │
│                                            │
│  [Go to sandbox dashboard]                 │
└────────────────────────────────────────────┘
```

Status notifications via email + dashboard banner. If documents need redo, merchant gets specific rejection reasons (not "something's wrong").

### Screen 9 — Live keys issued

```
┌────────────────────────────────────────────┐
│  You're live 🎉                           │
│                                            │
│  Your production API keys:                 │
│  Publishable: pk_live_...  [Reveal] [Copy] │
│  Secret:      sk_live_...  [Reveal] [Copy] │
│                                            │
│  Rails unlocked:  NIP ✓   Cards ✓          │
│  Default limits:  ₦5m/txn, ₦50m/day        │
│  Settlement:      T+1, daily at 17:00 WAT  │
│                                            │
│  [Read integration guide]  [Go to dashboard]│
└────────────────────────────────────────────┘
```

Also sent by email with the same content.

---

## Dashboard layout (post-onboarding, all types)

```
┌─────────────────────────────────────────────────────────────────┐
│ ReadiesPay     [Test ↔ Live]     merchant@co.ng         [⚙︎]   │
├──────────┬──────────────────────────────────────────────────────┤
│ Overview │  Balance:  ₦12,480,300 wallet  ₦480,000 pending      │
│ Txns     │  Today:    128 txns  ₦3.2m     Success rate 97.6%    │
│ Virtual  │                                                      │
│  Accts   │  [Chart: 7-day volume by rail]                       │
│ Transfers│                                                      │
│ Refunds  │  Recent activity:                                    │
│ Customers│    • NIP credit  ₦45,000     2m ago                  │
│ Settle-  │    • Card charge ₦12,500     5m ago                  │
│  ments   │    • Payout      ₦500,000   12m ago                  │
│ Webhooks │    • Refund      ₦3,000     18m ago                  │
│ Settings │                                                      │
│ API keys │                                                      │
│ Team     │                                                      │
│ Docs →   │                                                      │
└──────────┴──────────────────────────────────────────────────────┘
```

Top-right **Test ↔ Live toggle** with visible color band (yellow when Test, green when Live) so no merchant accidentally hits prod from a sandbox flow.

## Promotion path (dev → sole prop → LTD)

A merchant who signs up as `developer`, later wants to take real money as a sole prop, and eventually incorporates as an LTD does **not** create new accounts:

```
dev  ─[promote to sole_prop]→  sole_prop w/ KYC
         ↓ submit BVN + ID
     sole_prop live
         │
         ↓ incorporate business
sole_prop  ─[promote to ltd]→  ltd w/ additional KYC
         ↓ submit CAC + directors' BVNs + bank statement
     ltd live, limits lifted
```

At each promotion, historical data (transactions, keys, saved cards, virtual accounts) carries forward. Only the tier + limits change.

## Data model touch-points

| Screen | Writes to |
|---|---|
| 2 Signup | `merchant_users`, `merchants` (type='developer', status='sandbox') |
| 3 Verify email | `merchant_users.email_verified_at`, `api_keys` (pk_test_ / sk_test_) |
| 4 Business type | `merchants.type`, `merchants.kyc_tier_target` |
| 5 Business profile | `merchants.business_name`, `merchants.industry_mcc`, `merchants.website`, etc. |
| 6 KYC submission | `kyc_submissions`, document uploads to S3-like object store, audit to `activity_log` |
| 7 Settlement bank | `merchant_settlement_accounts` (one active, many historical) |
| 8 Compliance review | `kyc_submissions.status`, optional `merchants.risk_flags` |
| 9 Live promotion | `merchants.status='live'`, `api_keys` (pk_live_ / sk_live_), rails enabled via `merchant_settings` |

## Components needed (Day 3–7)

| Component | Where | Day |
|---|---|---|
| Signup/login/email-verify | `Http/Controllers/Auth/` + Next.js auth pages | 3 |
| Magic-link resume | Laravel `Notification` + signed URLs | 3 |
| Business type picker | Dashboard route `/onboarding/type` | 3 |
| Business profile form | Dashboard route `/onboarding/profile` | 3 |
| KYC submission (sole prop + LTD) | Dashboard `/onboarding/kyc/*` + `KycSubmissionService` + `BvnVerifier` (`DojahBvnVerifier`/`StubBvnVerifier`) + `CacVerifier` (`DojahCacVerifier`/`StubCacVerifier`) | 7 |
| Compliance queue (admin) | Admin-only route `/admin/kyc-queue` | 7 |
| Settlement bank linking | Dashboard `/onboarding/settlement` + NIBSS name-enquiry | 6 |
| Live promotion job | `Domain/Merchants/Services/LivePromotion` + dual-approval workflow | 7 |
| Dashboard shell | Next.js, wraps all the above | 3 |

## Admin console UI (day 8)

```
┌─────────────────────────────────────────────────────────────┐
│ Compliance queue — 12 pending                               │
├─────────────────────────────────────────────────────────────┤
│ Acme Ventures (LTD)   submitted 2h ago    risk: low    [→] │
│ John Okoro (Sole)     submitted 3h ago    risk: low    [→] │
│ RiskyCo (LTD)         submitted 5h ago    risk: high   [→] │
│ ...                                                         │
└─────────────────────────────────────────────────────────────┘
```

Detail view shows: the submission data, auto-check results (BVN match ✓, CAC match ✓, NUBAN name match ✓), uploaded docs with redacted previews, and a two-button [Approve] [Request corrections] footer. High-risk MCC or mismatched auto-checks require a second approver (dual control).

## What's NOT in day-1 scope

- Multi-user team management (invite co-workers to a merchant account) — week 2
- Fine-grained role permissions within a merchant — week 2
- Self-service fee schedule view — week 2
- Merchant-initiated KYC re-uploads without support ticket — week 2
- API key granular scoping (only Read / only Charge / only Payout) — week 2
- Multi-currency merchant wallets — deferred

## Open questions

1. **Branding on cardholder-facing screens.** The Interswitch hosted-field redirect displays our merchant descriptor. Do we show "ReadiesPay" or "Readies MFB" to cardholders? Affects trust + dispute handling.
2. **Sandbox data wipe cadence.** Do sandbox transactions live forever, or purge after 90 days?
3. **Merchant self-service promotion.** Can a sole prop self-promote to LTD by uploading CAC in the dashboard, or does that always need a support ticket?
4. **Live-key issuance approval.** One approver or dual control required for *all* live promotions, or only high-risk MCCs?
