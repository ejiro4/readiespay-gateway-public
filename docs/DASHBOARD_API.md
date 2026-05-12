# ReadiesPay Dashboard API — Frontend Onramp

> This doc is the prose companion to `openapi.yaml`. Read this to build a mental
> model of the portal's auth + data flow; open `openapi.yaml` when you need
> exact request/response shapes.

## Audience

Frontend engineers building (or re-building) the merchant portal at
`dashboard.readiespay.com`. You are **not** building an integration on top of
the public payments API — that's a different surface with different auth. See
[Two API surfaces](#two-api-surfaces) below.

## Two API surfaces

ReadiesPay serves two distinct API surfaces from the same base URL
(`https://api.readiespay.com/v1`):

| Surface | Caller | Auth | Tags in openapi.yaml |
|---|---|---|---|
| **Public API** | Merchant's own backend | `Bearer sk_live_*` / `sk_test_*` | `Transactions`, `Transfers`, `Customers`, `Refunds`, `Balance`, `Virtual Accounts`, `Settings`, `Fees`, `Webhooks` |
| **Dashboard API** | ReadiesPay portal (this doc) | `Bearer <sanctum_pat>` from `/auth/login` | `Dashboard - *` |

The portal **only** talks to the Dashboard API. Never ship a `sk_*` key to the
browser — they grant full merchant account access and are issued to the
merchant's backend, not to users.

## Auth flow

The full merchant-portal auth surface is five endpoints, all under `/auth/*`:

```
POST /auth/signup            → create merchant + owner user, return sandbox keys
POST /auth/login             → exchange email+password for a Sanctum token
POST /auth/logout            → revoke the current token (requires auth)
POST /auth/forgot-password   → email a reset link
POST /auth/reset-password    → consume reset token, set new password
```

### Happy path: signup → first render

1. User fills signup form (`email`, `password`, `accepted_tos`).
2. `POST /auth/signup` returns `{ status, merchant, user, api_keys }`. The
   `sk_test_*` key's plaintext is in `api_keys[].key` and is returned **only
   here** — show it to the user and tell them to copy it.
3. Redirect to `/login` (or auto-log-in by immediately calling `/auth/login`
   with the same credentials — it's one extra round-trip but keeps signup and
   session logic decoupled).

### Happy path: login → authenticated render

1. User fills login form.
2. `POST /auth/login` returns `{ token, user, merchant }`.
3. Persist `token` in `localStorage` (key: `readiespay_dashboard_token`).
4. Attach `Authorization: Bearer <token>` to every subsequent request.
5. Keep `user` and `merchant` in a React context (e.g. `AuthContext`) so pages
   don't each re-fetch them.

### Token lifecycle

- **Issuance.** Tokens are issued by `/auth/login` only. One token per
  successful login; calling login again issues a new one (old ones remain
  valid until revoked).
- **Attachment.** Send `Authorization: Bearer <token>` on every dashboard
  request. The public-API endpoints ignore this token — they require `sk_*`
  keys — so a leaked portal token cannot move money on its own.
- **Expiry.** No server-side expiry by default. The token lives until:
  - the user calls `/auth/logout` (revokes just that token), or
  - the user completes `/auth/reset-password` (revokes **all** tokens for that
    user), or
  - an admin manually revokes it (operational concern, not exposed in API).
- **401 handling.** If any request returns `401 UNAUTHENTICATED`, treat it as
  "session over": clear localStorage, drop the in-memory user/merchant,
  redirect to `/login`. Do not retry with the same token.

### Password reset flow

```
  User                Portal                 API                     Email
   │                    │                     │                       │
   │ clicks "forgot"    │                     │                       │
   │───────────────────>│                     │                       │
   │ enters email       │                     │                       │
   │───────────────────>│                     │                       │
   │                    │ POST /forgot-password                       │
   │                    │────────────────────>│                       │
   │                    │                     │ generate token (60m)  │
   │                    │                     │──────────────────────>│
   │                    │     200 { status }  │                       │
   │                    │<────────────────────│                       │
   │ "check your inbox" │                     │                       │
   │<───────────────────│                     │                       │
   │                    │                     │                       │
   │ clicks link in email                     │                       │
   │──────────────────────────────────────────────────────────────────│
   │                    │ /reset-password?token=…&email=…             │
   │                    │<─── (deep link, portal route)               │
   │ enters new password│                     │                       │
   │───────────────────>│                     │                       │
   │                    │ POST /reset-password                        │
   │                    │────────────────────>│                       │
   │                    │                     │ revoke all tokens     │
   │                    │     200 { status }  │                       │
   │                    │<────────────────────│                       │
   │ redirected to /login                     │                       │
   │<───────────────────│                     │                       │
```

Key properties:

- The reset link points at **the portal**, not the API — it's a deep link like
  `https://dashboard.readiespay.com/reset-password?token=<token>&email=<email>`.
  The portal reads the query params and POSTs them to the API.
- `/auth/forgot-password` **always returns 200**, even for unknown emails.
  This prevents an attacker using the endpoint to probe which emails have
  accounts. Render the same "check your inbox" UI either way.
- After `/auth/reset-password` succeeds, every existing token for that user is
  revoked. If the user was logged in elsewhere, those sessions are killed —
  this is deliberate and correct.

## Error shape

Every error response conforms to the `Error` schema:

```json
{
  "status": "error",
  "code": "VALIDATION_FAILED",
  "message": "The email or password is incorrect.",
  "request_id": "req_01HWXY0123456789ABCDEFGHJK",
  "details": [
    { "field": "email", "message": "The email field is required." }
  ]
}
```

- `code` is **stable and machine-readable** — key UI logic off this, not the
  message.
- `message` is human-readable; safe to surface directly to the user.
- `details[]` is populated on `422` validation errors. Map `field` → form input
  to render inline errors.
- `request_id` should be included in any support ticket the user files.

### Error codes the dashboard will actually see

| HTTP | Code | When | What the portal should do |
|---|---|---|---|
| 401 | `UNAUTHENTICATED` | Token missing/invalid/revoked | Clear state, redirect to `/login` |
| 401 | `INVALID_CREDENTIALS` | Wrong email/password at login | Show inline error; do not redirect |
| 422 | `VALIDATION_FAILED` | Request body fails validation | Render `details[]` as per-field errors |
| 429 | `TOO_MANY_REQUESTS` | Rate-limited (login, forgot-password) | Show "try again in N seconds" using `Retry-After` header |
| 500 | `INTERNAL_ERROR` | Unexpected server fault | Show generic error; include `request_id` if user opens support |

## Rate limits

Dashboard auth endpoints are rate-limited **per IP** to slow brute-force:

- `/auth/login` — 6 req/min
- `/auth/forgot-password` — 6 req/min

Both return `429 TOO_MANY_REQUESTS` with `Retry-After` in seconds. Other
dashboard endpoints are not rate-limited beyond the default per-user
throttle (60 req/min).

## curl quickstart

```bash
# 1. Sign up
curl -sX POST https://api.readiespay.com/v1/auth/signup \
  -H 'Content-Type: application/json' \
  -d '{
    "email": "jane@acmeltd.ng",
    "password": "correct horse battery staple",
    "accepted_tos": true
  }'

# 2. Log in
curl -sX POST https://api.readiespay.com/v1/auth/login \
  -H 'Content-Type: application/json' \
  -d '{
    "email": "jane@acmeltd.ng",
    "password": "correct horse battery staple"
  }'
# → { "token": "42|xGqOZ…", "user": {...}, "merchant": {...} }

# 3. Hit a protected endpoint
TOKEN='42|xGqOZ…'
curl -s https://api.readiespay.com/v1/auth/logout \
  -X POST \
  -H "Authorization: Bearer $TOKEN"
```

## Redesign notes

If you're **redesigning** the portal rather than building the first cut, these
are the constraints you cannot change without a coordinated backend change:

- The five `/auth/*` endpoints and their request/response shapes are the
  contract. Forms can be redesigned, flows cannot.
- Password reset **must** deep-link back to the portal (not the API). The email
  body is controlled by Laravel and the URL root is
  `https://dashboard.readiespay.com/reset-password`; changing this requires a
  backend config change, not just a portal change.
- Token storage mechanism (localStorage / sessionStorage / cookie) is a portal
  decision — the API only cares that the token arrives in the
  `Authorization: Bearer` header. If you switch to HttpOnly cookies, you'll
  need CSRF handling that the current Sanctum-PAT flow does not require.
- API keys (`pk_test_*`, `sk_test_*`) are surfaced once on signup. The "show
  again" path requires a future `/merchant/keys/*` endpoint (Users & Roles
  module is ahead of API Keys module in backlog). Until then, copy-to-clipboard
  at signup is the only chance the user gets.

## Transactions

Two endpoints under `/v1/transactions/*` serve the dashboard's transactions
module. Both are dual-auth: they accept a Sanctum PAT from `/auth/login` (what
the portal sends) OR a public `sk_*` API key (what a merchant's backend sends).

```
GET /v1/transactions                    → paginated list, filters below
GET /v1/transactions/{reference}        → single transaction detail
```

### Filters on the list endpoint

All filters are optional; combine freely. The server ANDs them together.

| Param | Meaning | Example |
|---|---|---|
| `status` | `pending` / `posted` / `reversed` / `failed` | `?status=posted` |
| `rail` | Payment rail — `nip` / `card` / `ussd` / `qr` / `internal` | `?rail=card` |
| `channel` | Alias for `rail` (the PDF uses this name) | `?channel=card` |
| `reference` | **Prefix** match on the 26-char ULID reference | `?reference=01HWXY` |
| `customer_email` | Exact match, case-insensitive | `?customer_email=jane@acme.ng` |
| `date_from` | Inclusive `created_at >=` | `?date_from=2026-04-01` |
| `date_to` | Inclusive `created_at <=` | `?date_to=2026-04-30T23:59:59Z` |
| `page` | 1-indexed page number, default `1` | `?page=2` |
| `limit` | 1–100, default `25` | `?limit=50` |

Invalid values (e.g. `status=bogus`) return `422 VALIDATION_FAILED` with the
offending field under `details[]`.

### Response shape

```json
{
  "data": [
    {
      "reference": "01HWXY0123456789ABCDEFGHJK",
      "type": "payment",
      "status": "posted",
      "rail": "card",
      "gross": { "amount_minor": 500000, "currency": "NGN" },
      "fee":   { "amount_minor":   7500, "currency": "NGN" },
      "net":   { "amount_minor": 492500, "currency": "NGN" },
      "customer": {
        "email": "jane@acme.ng",
        "name": "Jane Okafor",
        "phone": null
      },
      "narration": "Order #4502",
      "external_reference": null,
      "metadata": { "order_id": "4502" },
      "created_at": "2026-04-22T10:14:31+00:00",
      "posted_at":  "2026-04-22T10:14:33+00:00",
      "reversed_at": null
    }
  ],
  "meta": {
    "page": 1,
    "limit": 25,
    "total": 137,
    "last_page": 6
  }
}
```

### Single transaction

```
GET /v1/transactions/{reference}
```

Returns `{ data: Transaction }`. A reference belonging to another merchant
returns `404 NOT_FOUND` (never leaks existence across tenants).

### Money fields

`gross` / `fee` / `net` are always `{ amount_minor, currency }`. Minor units
are kobo for NGN — integer, never floats. Display these by dividing by 100 and
formatting to the currency's locale.

### curl quickstart

```bash
TOKEN='42|xxx…'  # from /auth/login

# List recent card charges
curl -s "https://api.readiespay.com/v1/transactions?rail=card&limit=10" \
  -H "Authorization: Bearer $TOKEN"

# Filter by date range + status
curl -s "https://api.readiespay.com/v1/transactions?status=posted&date_from=2026-04-01&date_to=2026-04-30" \
  -H "Authorization: Bearer $TOKEN"

# Single transaction
curl -s "https://api.readiespay.com/v1/transactions/01HWXY0123456789ABCDEFGHJK" \
  -H "Authorization: Bearer $TOKEN"
```

## Settings (merchant profile)

Two endpoints under `/v1/merchant/profile` manage the merchant's public business
profile — the fields that show up on receipts, email templates, and the support
surface.

```
GET   /v1/merchant/profile        → current profile + editable_fields hint
PATCH /v1/merchant/profile        → partial update (owner-only)
```

### What's editable

| Field | Type | Constraint |
|---|---|---|
| `business_name` | string \| null | ≤ 255 chars |
| `industry_mcc` | string \| null | Exactly 4 digits (ISO 18245 MCC) |
| `website` | string \| null | Valid **HTTPS** URL |
| `support_email` | string \| null | Valid email |
| `support_phone` | string \| null | E.164, e.g. `+2348031234567` |
| `expected_volume_band` | enum \| null | `lt_5m` / `5m_50m` / `50m_500m` / `gt_500m` |

### What's read-only (surfaced but not patchable)

`id`, `type`, `status`, `kyc_tier_current`, `kyc_tier_target`,
`live_activation_requested_at`, `created_at`. These move through the activation
and KYC flows, not the profile edit.

### Partial update semantics

Only the keys in the request body are touched. Unknown keys and read-only keys
are **silently ignored** — not an error — so clients can safely send a
round-tripped `MerchantProfile` and expect only the editable subset to change.

### curl

```bash
TOKEN='42|xxx…'  # owner token from /auth/login
BASE=https://api.readiespay.com/v1

curl -s "$BASE/merchant/profile" -H "Authorization: Bearer $TOKEN"

curl -sX PATCH "$BASE/merchant/profile" \
  -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/json' \
  -d '{
    "business_name": "Acme Nigeria Ltd",
    "industry_mcc": "5411",
    "website": "https://acme.ng",
    "support_email": "help@acme.ng",
    "support_phone": "+2348031234567",
    "expected_volume_band": "5m_50m"
  }'
```

## Settlement accounts + split groups

Two related resources under `/v1/merchant/*` let merchants configure how
collected money is distributed:

```
GET    /v1/merchant/settlement-accounts              → list own bank accounts
POST   /v1/merchant/settlement-accounts              → add (owner)
DELETE /v1/merchant/settlement-accounts/{id}         → soft remove (owner)

GET    /v1/merchant/split-groups                     → list groups with entries
POST   /v1/merchant/split-groups                     → create (owner)
PATCH  /v1/merchant/split-groups/{id}                → replace config (owner)
DELETE /v1/merchant/split-groups/{id}                → delete (owner)
POST   /v1/merchant/split-groups/{id}/preview        → compute breakdown for {amount, fee}
```

### Mental model

- **Settlement accounts** are bank accounts the merchant owns. Adding one
  registers the NUBAN; NIBSS name-enquiry will verify it when creds land.
  One is always marked default — this is where the merchant's own take-home
  lands when a collection is split across subaccounts.
- **Split groups** are named templates like "Marketplace 70/30". Each entry
  says *"send X (percentage or flat) to this settlement account"*. The
  **bearer** field decides who pays the processing fee.

### Bearer modes

| `bearer_type` | Who pays the fee |
|---|---|
| `account` (default) | **Merchant residual** — their net is reduced by the full fee. Subaccounts receive exactly their configured share. |
| `subaccount` | **One named subaccount** (via `bearer_subaccount_id`) absorbs the fee from their share. |
| `all` | Fee is **prorated across all subaccounts** in proportion to their share of the split sum. Any rounding remainder lands on the merchant residual so totals reconcile exactly. |

### Entry modes

- `percentage` — `value` is basis points. `10000 = 100%`. Sum of percentages across entries must be ≤ 100%.
- `flat` — `value` is minor units (kobo). Sum of flat amounts + percentage shares must be ≤ gross.

### Preview

```bash
curl -sX POST "$BASE/merchant/split-groups/7/preview" \
  -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/json' \
  -d '{"amount_minor": 1000000, "fee_minor": 15000}'
```

Response:
```json
{
  "data": {
    "gross_minor": 1000000,
    "fee_minor": 15000,
    "bearer_type": "account",
    "merchant": {
      "gross_minor": 800000,
      "fee_borne_minor": 15000,
      "net_minor": 785000
    },
    "subaccount_payout_minor": 200000,
    "lines": [
      {
        "subaccount_id": 12,
        "label": "Vendor A",
        "mode": "percentage",
        "value": 2000,
        "raw_minor": 200000,
        "fee_borne_minor": 0,
        "net_minor": 200000
      }
    ]
  }
}
```

The invariant: `merchant.gross_minor + subaccount_payout_minor == gross_minor`
and `merchant.fee_borne_minor + sum(lines[].fee_borne_minor) == fee_minor`.

### Stub: NIBSS name-enquiry

Settlement accounts are not yet verified end-to-end. `verified_at` stays null;
the account_name field accepts whatever the merchant supplied. When NIBSS
integration lands, account creation will become async (pending verification)
and the dashboard will show a verification state per account.

## Webhooks

Five endpoints under `/v1/merchant/webhooks/*` manage the merchant's webhook
receiver. Dashboard-auth for all; mutations are owner-only. One URL per merchant
in Phase 1 (the endpoint returns an array to leave room for multi-URL later).

```
GET    /v1/merchant/webhooks                      → current config (0 or 1)
POST   /v1/merchant/webhooks                      → create or update URL
POST   /v1/merchant/webhooks/test                 → fire test event
DELETE /v1/merchant/webhooks/{id}                 → remove config
POST   /v1/merchant/webhooks/{id}/rotate-secret   → new signing secret
```

### Signature

Every delivery carries two headers:

- `X-Readies-Event-Id` — opaque event identifier (use for idempotency)
- `X-Readies-Signature: t=<unix_ts>,v1=<hex_hmac>` — HMAC-SHA512 of
  `"${t}.${raw_body}"` using the webhook's signing secret

Reject requests where `t` is more than 300 seconds from your clock, or where
`v1` doesn't match when you recompute it. Node example:

```javascript
import crypto from 'node:crypto'

function verify(rawBody, signatureHeader, secret, tolerance = 300) {
  const parts = Object.fromEntries(signatureHeader.split(',').map(s => s.split('=')))
  const { t, v1 } = parts
  if (!t || !v1) return false
  if (Math.abs(Date.now() / 1000 - Number(t)) > tolerance) return false

  const expected = crypto.createHmac('sha512', secret).update(`${t}.${rawBody}`).digest('hex')
  return crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(v1))
}
```

### Test-fire flow

`POST /v1/merchant/webhooks/test` synchronously sends a sample
`charge.success` to your URL and returns the result:

```json
{
  "delivery": {
    "status": 200,
    "latency_ms": 134,
    "event_id": "evt_01HWXY0123456789ABCDEFGHJK",
    "body_excerpt": "ok",
    "error": null,
    "succeeded": true
  },
  "webhook": { /* updated MerchantWebhook */ }
}
```

When your receiver is unreachable: `status = null`, `error` contains a
short diagnostic (connection refused, DNS failure, TLS error).

### Rotation

- Secret is returned plaintext at creation AND on subsequent `GET`s (we store
  it so you can recover it from the dashboard at any time — this is a
  convenience tradeoff vs. secret-at-rest security)
- `POST /merchant/webhooks/{id}/rotate-secret` generates a new one and
  invalidates the old immediately. Stage receiver updates around this —
  there's no overlap window
- Rotating on a successful compromise-confirmation is the right call; don't
  rotate "for hygiene" without a reason

### curl quickstart

```bash
TOKEN='42|xxx…'
BASE=https://api.readiespay.com/v1

# Register a webhook
curl -sX POST "$BASE/merchant/webhooks" \
  -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/json' \
  -d '{"url":"https://merchantsite.com/webhooks/readies"}'

# Fire a test event
curl -sX POST "$BASE/merchant/webhooks/test" \
  -H "Authorization: Bearer $TOKEN"

# Rotate secret
curl -sX POST "$BASE/merchant/webhooks/7/rotate-secret" \
  -H "Authorization: Bearer $TOKEN"
```

## API keys

Four endpoints under `/v1/merchant/keys/*` manage API key lifecycle from the
dashboard. Every request is dashboard-auth (Sanctum PAT); mutations are
owner-only.

```
GET    /v1/merchant/keys/test              → list sandbox keys
GET    /v1/merchant/keys/live              → list live keys + activation state
POST   /v1/merchant/keys/{id}/rotate       → revoke + reissue (owner)
POST   /v1/merchant/keys/live/request      → request live activation (owner)
```

### How keys work

- **Publishable** (`pk_*`) — safe to embed in browser/mobile SDKs. The portal
  can re-read them at any time; `GET /keys/test` returns the full plaintext in
  `data[].key`.
- **Secret** (`sk_*`) — server-side only. We hash them at rest; `GET /keys/*`
  returns `data[].key = null`. To obtain a new plaintext, **rotate**:
  `POST /merchant/keys/{id}/rotate` revokes the old key and returns the new
  plaintext **once** in the response. Save it immediately.

### Activation flow

```
  Owner                Portal                 API
    │                    │                      │
    │  clicks "Request activation"              │
    │─────────────────────>                     │
    │                    │ POST /keys/live/request
    │                    │─────────────────────>│
    │                    │                      │ merchant.status
    │                    │                      │   = under_review
    │                    │ 202 { … }            │
    │                    │<─────────────────────│
    │  "under review"    │                      │
    │<─────────────────────                     │
    │                                           │
    │  (out-of-band human compliance review)    │
    │                                           │
    │  … eventually merchant.status = live      │
    │  and pk_live_* / sk_live_* appear in      │
    │  GET /merchant/keys/live                  │
```

Before activation, `GET /merchant/keys/live` returns:
```json
{
  "environment": "live",
  "data": [],
  "activation": {
    "merchant_status": "sandbox",
    "requested_at": null
  }
}
```

After `POST /merchant/keys/live/request`, `activation.merchant_status`
flips to `under_review` and `requested_at` gets a timestamp. Requesting twice
returns `422` to prevent accidental double-submit.

### Rotation semantics

- A rotated key's `id` changes — the old row is soft-revoked (`revoked_at`
  set, never returned by list endpoints), and a new row is issued with a new
  `id`, `prefix`, `last_four`.
- The `name` label is preserved across rotation so any tagging remains
  consistent.
- Rotating a **publishable** key invalidates any client-side embeds
  immediately; plan rotation during a maintenance window or use key names to
  stage a rotation.

### curl quickstart

```bash
TOKEN='42|xxx…'
BASE=https://api.readiespay.com/v1

# List sandbox keys
curl -s "$BASE/merchant/keys/test" -H "Authorization: Bearer $TOKEN"

# Request live activation
curl -sX POST "$BASE/merchant/keys/live/request" -H "Authorization: Bearer $TOKEN"

# Rotate key id 7
curl -sX POST "$BASE/merchant/keys/7/rotate" -H "Authorization: Bearer $TOKEN"
# → { "data": { "id": 42, "key": "sk_test_new-plaintext-here", … } }
```

## Team management

Three endpoints under `/v1/merchant/users` let the owner of a merchant org
manage who else can log in. Non-owners see the list but can't change anything.

```
GET    /v1/merchant/users           → list team (any authenticated user)
POST   /v1/merchant/users           → invite (owner only)
DELETE /v1/merchant/users/{id}      → disable (owner only)
```

### Roles

| Role | What it means today |
|---|---|
| `owner` | Full account control, including managing the team. Every merchant has ≥1 active owner. |
| `developer` | Can view transactions, keys, webhooks, etc. Cannot invite/disable users. |
| `support` | Read-only viewing of transactions and events. |
| `viewer` | Same as `support` today; reserved for further narrowing. |

Role enforcement is currently only enforced on team-management endpoints.
Finer-grained authorisation lands as each module's PATCH/write endpoints ship.

### Invitation flow

Inviting a user does **not** ask the inviter to set a password. Instead, we
reuse the password-reset flow:

```
  Inviter             Portal              API                     Email
    │                    │                  │                       │
    │ fills invite form  │                  │                       │
    │───────────────────>│                  │                       │
    │                    │ POST /merchant/users                     │
    │                    │─────────────────>│                       │
    │                    │                  │ create user row       │
    │                    │                  │ (random unusable pwd) │
    │                    │                  │ generate reset token  │
    │                    │                  │──────────────────────>│
    │                    │ 201 { data: … }  │                       │
    │                    │<─────────────────│                       │
    │ "invite sent"      │                  │                       │
    │<───────────────────│                  │                       │
    │                                                               │
    │ New user clicks link in email ────────────────────────────────│
    │                    │ /reset-password?token=…&email=…          │
    │                    │<─── (deep link, portal route)            │
    │ enters password    │                  │                       │
    │───────────────────>│                  │                       │
    │                    │ POST /auth/reset-password                │
    │                    │─────────────────>│                       │
    │                    │ 200              │                       │
    │                    │<─────────────────│                       │
    │ redirected to /login                                          │
```

Key properties:

- The created user row is **real immediately** — they appear in the team list
  with `email_verified_at` set but no working password until they consume the
  invite.
- The invite email expires in 60 minutes, same as any reset link. If it
  expires, the owner can invite again — on a duplicate email the API returns
  `422`, so if the user was never activated, use the forgot-password endpoint
  to resend.
- The reset flow terminates their invite token AND any legacy sessions, so
  there's no way to smuggle the invite token into a hostile session.

### Disabling a user

`DELETE /v1/merchant/users/{id}` is **soft** — it sets `disabled_at` and
revokes every Sanctum PAT the user holds. Login fails after that. The row
stays in the team list greyed-out so you can see who was removed (and when).
Re-enabling requires admin tooling (not exposed via the dashboard API yet).

Guards the server enforces:

- `422` if actor tries to disable self — use another owner to do it
- `422` if the target is the last active owner — promote someone else first
  (role-change endpoint coming with a later module)
- `404` if the target belongs to a different merchant

### curl quickstart

```bash
TOKEN='42|xxx…'  # owner token from /auth/login

# List team
curl -s https://api.readiespay.com/v1/merchant/users \
  -H "Authorization: Bearer $TOKEN"

# Invite a developer
curl -sX POST https://api.readiespay.com/v1/merchant/users \
  -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/json' \
  -d '{"name":"Devon Developer","email":"devon@acme.ng","role":"developer"}'

# Disable user id 7
curl -sX DELETE https://api.readiespay.com/v1/merchant/users/7 \
  -H "Authorization: Bearer $TOKEN"
```

## Onboarding + KYC (added 2026-04-23)

Three merchant-facing endpoints drive the full onboarding loop — type picker,
profile, and sole-prop KYC. LTD and aggregator KYC branches are planned.

```
PATCH /merchant/profile              → set type, business details (sandbox-only for type)
POST  /merchant/kyc/documents        → multipart upload, returns opaque document_id + path
POST  /merchant/kyc/submissions      → submit with BVN + document refs
GET   /merchant/kyc/submissions      → merchant's own submissions, newest first
```

### Type picker

- `PATCH /merchant/profile` with `{ "type": "sole_prop" }` (or `developer | ltd
  | aggregator`). `mda` and `bank` are manual-only — don't send them from the
  UI. The server returns 422 if you do.
- Type can only be set while `status=sandbox`. Once KYC is submitted and the
  merchant moves to `under_review` or `live`, the field is frozen.
- The `data.editable_fields` array on the profile GET includes `type` iff the
  merchant is in sandbox — use it to drive form enable/disable state instead
  of hard-coding the sandbox check in the portal.

### KYC documents

- `POST /merchant/kyc/documents` is multipart. One file per request. Fields:
  `kind` (one of `government_id`, `utility_bill`, `selfie`, `cac_certificate`,
  `memart`, `bank_statement`), `file` (image/PDF, ≤ 8 MB).
- Response: `{ document_id, kind, filename, path, size, mime, sha256,
  uploaded_at }`. The `document_id` is the merchant-facing handle; `path` is
  the storage-relative location used on the submission payload. Both are
  scoped to the merchant via the auth token.
- Content-Type: do **not** set `Content-Type: application/json`. Let the
  browser set the multipart boundary. The portal client detects `FormData`
  bodies and skips the header automatically.

### KYC submission (sole-prop)

- `POST /merchant/kyc/submissions` body:

  ```json
  {
    "bvn": "22345678901",
    "documents": {
      "government_id": { "document_id": "...", "path": "kyc/12/uuid_government_id.pdf" },
      "utility_bill":  { "document_id": "...", "path": "..." },
      "selfie":        { "document_id": "...", "path": "..." }
    }
  }
  ```

- Server verifies the BVN synchronously. The `BvnVerifier` binding is
  env-gated in `AppServiceProvider`: `DojahBvnVerifier` (calls Dojah's
  `/kyc/bvn/basic`) when `DOJAH_API_KEY` is set, `StubBvnVerifier`
  (deterministic, trailing-digit branching) otherwise. The same pattern
  applies to `CacVerifier` for LTD submissions. On success the
  submission's `bvn_verified_at` is set and the merchant flips to
  `status=under_review`. On failure the submission still lands, but gets a
  `risk_flags` entry (`code=bvn_mismatch`) and the compliance admin sees it
  highlighted in the queue.
- Status banner on `/onboarding/kyc` reads from `risk_flags` and
  `rejection_reasons` — surface those strings directly; they're safe for
  merchant display.
- Resubmission: a merchant can only have one open submission at a time. If
  they have one in `pending` or `under_review`, the endpoint 422s. After a
  rejection, the merchant is back in `sandbox` and can resubmit.

## Admin console (added 2026-04-23)

The admin console shares the portal bundle under `/admin/*` but
uses a **separate auth realm** — `admin_users` table, separate token storage
(`readiespay_admin_token` localStorage key), separate `AdminAuthContext`.
Admin users never see merchant data on any merchant-scoped endpoint, and vice
versa — the middleware `EnsureAdmin` rejects non-`AdminUser` tokens with 401,
and merchant-scoped controllers don't trust admin tokens either.

```
POST /admin/auth/login                     → { token, admin }
GET  /admin/me
POST /admin/logout
GET  /admin/kyc-submissions                → queue (defaults to open)
GET  /admin/kyc-submissions/{id}           → detail + merchant snapshot
POST /admin/kyc-submissions/{id}/approve   → LivePromotion → pk_live_/sk_live_
POST /admin/kyc-submissions/{id}/reject    → merchant back to sandbox
GET  /admin/kyc-submissions/{id}/documents/{kind}  → streams the file for preview
```

- Only `super_admin` and `compliance` roles can review; `support` gets read
  access. Approval also requires review capability. The checks live on
  `AdminUser::canReviewKyc()` and `canApproveLivePromotion()`.
- Approve is **idempotent on keys** — a second call on an already-approved
  submission 422s, and the `live` key pair is only issued on first approval.
- Reject requires `reasons: [{ message: string, field?: string }]` with at
  least one entry. Set `needs_corrections: true` to mark the submission as
  correctable (merchant can fix and resubmit); otherwise it's a hard reject.
  Either way the merchant returns to `status=sandbox`.

## Out of scope for this doc

- **Public API integration.** If you're wiring a merchant's backend to accept
  payments, see the `Transactions`, `Charges`, `Refunds`, etc. tags in
  `openapi.yaml` — not this doc.
- **LTD + aggregator KYC branches.** Sole-prop only for now; the other
  branches reuse the same submissions table but add CAC lookup and
  directors' BVN verification.

## Related docs

- `docs/openapi.yaml` — single source of truth for request/response shapes
- `docs/MERCHANT_ONBOARDING.md` — KYC tiering, signup policy
- `docs/PROJECT_LAYOUT.md` — where code lives in the repo
