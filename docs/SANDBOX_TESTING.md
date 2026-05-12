# Sandbox testing

Every ReadiesPay merchant gets sandbox API keys (`sk_test_*`, `pk_test_*`) the moment they sign up. The sandbox is a **deterministic mock collections layer** — you build and debug your integration end-to-end (initialize → customer pays → webhook → status check) without touching real money or waiting on real provider credentials.

Live keys (`sk_live_*`) are accepted by the API surface but every collection endpoint returns `503 LIVE_MODE_UNAVAILABLE` until live rails ship.

This document is the catalogue of magic inputs. Use it alongside `docs/openapi.yaml`.

---

## TL;DR

```bash
curl -X POST https://api.readiespay.com/api/v1/transactions/initialize \
  -H "Authorization: Bearer sk_test_xxxxxxxxxxxxxxxxxxxxxxxxxx" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: $(uuidgen)" \
  -d '{
    "amount_minor": 250000,
    "currency": "NGN",
    "rail": "nip",
    "customer_email": "buyer@example.com"
  }'
```

Returns `201` with `status: "pending"` and a `virtual_account` you can show to the customer. Three seconds later, your configured webhook receives `charge.success` with the full `Transaction`. `GET /v1/transactions/{reference}` then returns `status: "success"`.

---

## Magic amounts (apply to every rail)

The amount is in minor units (kobo for NGN). Any amount NOT in this table maps to the **default success** outcome.

| `amount_minor` | Outcome | Webhook event | Notes |
|---|---|---|---|
| `100000` (₦1,000.00) | success after 3s | `charge.success` | Same as default |
| `100001` | failed (`insufficient_funds`) | `charge.failed` | |
| `100002` | pending → success after 5s | `charge.success` | Use to test polling |
| `100003` | abandoned (no webhook for 60s, then failed) | `charge.failed` | Use to test timeout/UX |
| `100004` | failed (`processing_error`) | `charge.failed` | Use to test merchant-side retry |

> **Tip:** to settle `100002` immediately without waiting for the queue worker, call `POST /v1/sandbox/transactions/{reference}/settle` (sandbox keys only).

---

## Magic test cards (`rail: card`)

`POST /v1/transactions/initialize` with `rail: card` returns an `authorization_url` like `https://api.readiespay.com/api/v1/sandbox/checkout/<reference>`. Your customer (or test script) submits a PAN to that URL via `POST /v1/sandbox/checkout/{reference}` with body `{ "pan", "expiry", "cvv" }`.

| PAN | Outcome | Webhook event | Notes |
|---|---|---|---|
| `4084 0840 8408 4081` | success after 1s | `charge.success` | Default success card |
| `5060 6666 6666 6666 666` | failed (`do_not_honour`) | `charge.failed` | Verve declined |
| `4111 1111 1111 1111` | failed (`insufficient_funds`) | `charge.failed` | |
| `5060 0000 0000 0000 008` | failed (`invalid_card`) inline at submit | none | No webhook fires |
| `4084 0000 0000 4081` | requires OTP — `123456` succeeds, anything else fails | `charge.success` / `charge.failed` | Tests the OTP step |
| anything else | success after 1s | `charge.success` | Falls through to magic-amount overrides |

OTP submission goes to `POST /v1/sandbox/checkout/{reference}/otp` with body `{ "otp": "..." }`. The magic OTP is `123456`.

> Spaces in PAN are stripped before matching. Same is true of the card number on real Interswitch when that ships.

---

## Bank transfer (`rail: nip`)

`POST /v1/transactions/initialize` with `rail: nip` returns:

```json
{
  "reference": "01HWXY...",
  "status": "pending",
  "rail": "nip",
  "virtual_account": {
    "nuban": "9234560123",
    "bank_code": "999998",
    "bank_name": "Readies Sandbox Bank",
    "expected_amount": { "amount_minor": 250000, "currency": "NGN" },
    "expires_at": "2026-05-10T13:30:00+00:00"
  },
  "expires_at": "2026-05-10T13:30:00+00:00"
}
```

The NUBAN is deterministically derived from the reference, so retried calls with the same idempotency key return the same NUBAN. The webhook fires after `SANDBOX_WEBHOOK_DELAY_SECONDS` (default 3s) according to the magic-amount table.

---

## USSD (`rail: ussd`)

`POST /v1/transactions/initialize` with `rail: ussd` returns a synthesized `ussd_code: "*999*<short_ref>#"`. Webhook timing follows the magic-amount table.

## QR (`rail: qr`)

`POST /v1/transactions/initialize` with `rail: qr` returns a `qr_payload` string. Webhook timing follows the magic-amount table.

---

## Idempotency

Pass `Idempotency-Key: <unique_string>` (recommended: a UUID). Same key + same payload returns the cached response with the original reference. Same key + different payload returns `409 IDEMPOTENCY_KEY_MISUSE`.

Without the header, every call creates a new transaction.

---

## Webhook signatures

Every webhook delivery carries:

```
X-Readies-Signature: t=<unix_timestamp>,v1=<hmac_sha512>
X-Readies-Event-Id: evt_01HWXY...
```

Verify on your side:

```js
const expected = crypto.createHmac("sha512", SIGNING_SECRET).update(`${t}.${rawBody}`).digest("hex");
if (!crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(v1))) reject();
```

The signing secret is rotated via `POST /v1/merchant/webhooks/{id}/rotate-secret` — store the value returned at creation; ReadiesPay does not.

---

## Force settle (CI helper)

`POST /v1/sandbox/transactions/{reference}/settle` (sandbox bearer key required) flips a pending transaction to its planned terminal state synchronously and dispatches the webhook in-process. Use this in environments that can't run a queue worker.

```bash
curl -X POST https://api.readiespay.com/api/v1/sandbox/transactions/01HWXY.../settle \
  -H "Authorization: Bearer sk_test_xxxxxxxxxxxxxxxxxxxxxxxxxx"
```

Idempotent: a second call on an already-terminal charge is a no-op.

---

## Going live

When live rails ship, real provider sandboxes (Interswitch test cards for card, NIBSS test BVN for NIP) replace the deterministic mock layer for `sk_test_*` keys. Magic amounts/PANs documented here will continue to work for backward compatibility with merchant integration tests.
