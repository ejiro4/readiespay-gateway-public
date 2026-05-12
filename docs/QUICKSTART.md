# ReadiesPay Quickstart

Build an end-to-end collection (initialize → customer pays → webhook → status check) against ReadiesPay's sandbox in **under 10 minutes**, without provider credentials. Real-money rails ship later; the public API and developer experience match what production will look like.

This guide assumes you're comfortable with HTTP and have Node.js (or any language with an HTTP client) on hand.

---

## 1. Sign up

You only need an email + password. No KYC, no card on file.

```bash
curl -X POST https://api.readiespay.com/api/v1/auth/signup \
  -H "Content-Type: application/json" \
  -d '{
    "email": "you@yourcompany.ng",
    "password": "correct horse battery staple",
    "accepted_tos": true
  }'
```

Response:

```json
{
  "status": "ok",
  "merchant": { "id": 42, "status": "sandbox", ... },
  "user":     { "id": 17, "email": "you@yourcompany.ng", "role": "owner" },
  "api_keys": [
    { "key_type": "publishable", "plaintext": "pk_test_..." },
    { "key_type": "secret",      "plaintext": "sk_test_xxxxxxxxxxxxxxxxxxxxxxxxxx" }
  ]
}
```

> **Copy your `sk_test_*` key now.** ReadiesPay never returns secret keys again — only the hash is stored. If you lose it, rotate it from the dashboard at `https://dashboard.readiespay.com/keys`.

---

## 2. Set up a webhook receiver (optional but recommended)

When a customer pays, we POST a `charge.success` (or `charge.failed`) event to a URL you configure. Without it, you'd have to poll `GET /v1/transactions/{reference}` instead.

### 2a. Stand up a tiny receiver

For local development, expose a public URL with a tunnel like ngrok:

```bash
# Stand up a quick echo server
node -e "require('http').createServer((q,r)=>q.on('data',c=>process.stdout.write(c.toString())).on('end',()=>r.end('ok'))).listen(4000)"
ngrok http 4000   # copy the https://....ngrok.io URL
```

### 2b. Register the URL with ReadiesPay

This call uses your **dashboard token** (Sanctum), not your `sk_test_*` key. Log in first:

```bash
TOKEN=$(curl -s -X POST https://api.readiespay.com/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"you@yourcompany.ng","password":"correct horse battery staple"}' \
  | jq -r .token)

curl -X POST https://api.readiespay.com/api/v1/merchant/webhooks \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"url":"https://yourtunnel.ngrok.io/webhooks/readies"}'
```

The response includes `signing_secret` — **save it**. You'll use it to verify webhook authenticity.

> Or skip the curl and do this from the dashboard: `Webhooks → Add URL`.

---

## 3. Initialize a charge from your app

This is the only call your app makes per payment. It runs against your **secret key** (`sk_test_*`). Pick a rail (`nip`, `card`, `ussd`, `qr`) that fits your UX.

### Bank transfer (NIP) — easiest to demo

```js
import { randomUUID } from "node:crypto";

const res = await fetch(
  "https://api.readiespay.com/api/v1/transactions/initialize",
  {
    method: "POST",
    headers: {
      Authorization: `Bearer ${process.env.READIES_SECRET_KEY}`,
      "Content-Type": "application/json",
      "Idempotency-Key": randomUUID(),
    },
    body: JSON.stringify({
      amount_minor: 250000,           // ₦2,500.00 in kobo
      currency: "NGN",
      rail: "nip",
      customer_email: "buyer@example.com",
      customer_name: "Aisha Bello",
    }),
  },
);

const charge = await res.json();
// charge.reference          → "01HWXY..."
// charge.virtual_account    → { nuban, bank_name, expected_amount, ... }
```

Show your customer the `virtual_account` details. They open their bank app, transfer the amount, and within seconds your webhook fires `charge.success`.

### Card

```js
body: JSON.stringify({
  amount_minor: 150000,
  currency: "NGN",
  rail: "card",
  customer_email: "buyer@example.com",
  callback_url: "https://yourshop.com/payments/return",
})
// Response includes `authorization_url` — redirect the customer there.
```

The customer lands on a hosted page, enters their PAN, and is redirected back to `callback_url` when done.

### USSD / QR

Pass `rail: "ussd"` or `rail: "qr"`. The response includes a `ussd_code` or `qr_payload` you display in your UI.

---

## 4. Receive and verify the webhook

When the customer pays (or in sandbox: 3 seconds after `initialize`), we POST to your webhook URL:

```http
POST /webhooks/readies HTTP/1.1
X-Readies-Signature: t=1715000000,v1=<hex_hmac_sha512>
X-Readies-Event-Id: evt_01HWXY...
Content-Type: application/json

{
  "event": "charge.success",
  "data": {
    "reference": "01HWXY...",
    "status": "success",
    "rail": "nip",
    "mode": "sandbox",
    "gross": { "amount_minor": 250000, "currency": "NGN" },
    ...
  }
}
```

**Always verify the signature** before trusting the body:

```js
import crypto from "node:crypto";

function verifyWebhook(req, secret) {
  const sig = req.headers["x-readies-signature"];        // "t=...,v1=..."
  const parts = Object.fromEntries(sig.split(",").map(p => p.split("=")));
  const t  = parts.t;
  const v1 = parts.v1;

  // Reject signatures older than 5 minutes (replay protection).
  if (Math.abs(Date.now() / 1000 - Number(t)) > 300) return false;

  const expected = crypto
    .createHmac("sha512", secret)
    .update(`${t}.${req.rawBody}`)            // raw body, not parsed JSON
    .digest("hex");

  return crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(v1));
}
```

> `req.rawBody` is the unparsed request body. If you're using Express, use `express.raw({ type: 'application/json' })` for the webhook route — `express.json()` parses + re-stringifies and the bytes won't match.

Once verified, mark the order as paid and respond `200 OK`. Any 2xx stops retries; non-2xx triggers backoff retries (5s, 30s, 2min, 10min, 1h).

---

## 5. Look up a transaction directly

If you need to poll (or the webhook hasn't arrived yet), call:

```bash
curl https://api.readiespay.com/api/v1/transactions/01HWXY... \
  -H "Authorization: Bearer sk_test_..."
```

Returns the same `Transaction` object that's embedded in webhook bodies.

---

## 6. Test specific outcomes

The sandbox is deterministic. Use magic inputs to drive specific outcomes:

| Scenario | How to trigger |
|---|---|
| Successful NIP transfer | `amount_minor: 100000` (or any amount not in the magic table) |
| Insufficient funds | `amount_minor: 100001` |
| Pending → success | `amount_minor: 100002` |
| Customer abandoned | `amount_minor: 100003` |
| Card declined | `pan: "5060 6666 6666 6666 666"` at the hosted checkout |
| OTP-required card | `pan: "4084 0000 0000 4081"` (then OTP `123456`) |

Full table: [`docs/SANDBOX_TESTING.md`](./SANDBOX_TESTING.md).

For CI environments where you can't run a queue worker, force-settle a pending sandbox charge synchronously:

```bash
curl -X POST https://api.readiespay.com/api/v1/sandbox/transactions/01HWXY.../settle \
  -H "Authorization: Bearer sk_test_..."
```

---

## 7. A complete minimal Express app

```js
import express from "express";
import crypto from "node:crypto";

const app = express();
const SECRET_KEY = process.env.READIES_SECRET_KEY;     // sk_test_*
const WEBHOOK_SECRET = process.env.READIES_WEBHOOK_SECRET;

// Endpoint your storefront calls when a customer clicks "Pay".
app.post("/checkout", express.json(), async (req, res) => {
  const charge = await fetch("https://api.readiespay.com/api/v1/transactions/initialize", {
    method: "POST",
    headers: {
      Authorization: `Bearer ${SECRET_KEY}`,
      "Content-Type": "application/json",
      "Idempotency-Key": crypto.randomUUID(),
    },
    body: JSON.stringify({
      amount_minor: req.body.amountMinor,
      currency: "NGN",
      rail: "nip",
      customer_email: req.body.email,
    }),
  }).then(r => r.json());

  // Persist (charge.reference, orderId) so the webhook can match it.
  res.json({ reference: charge.reference, virtualAccount: charge.virtual_account });
});

// Endpoint ReadiesPay calls when the payment settles.
app.post("/webhooks/readies", express.raw({ type: "application/json" }), (req, res) => {
  const sig = req.headers["x-readies-signature"];
  const parts = Object.fromEntries(sig.split(",").map(p => p.split("=")));
  const expected = crypto
    .createHmac("sha512", WEBHOOK_SECRET)
    .update(`${parts.t}.${req.body.toString()}`)
    .digest("hex");

  if (!crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(parts.v1))) {
    return res.status(400).send("invalid signature");
  }

  const event = JSON.parse(req.body.toString());
  if (event.event === "charge.success") {
    // Look up your order by event.data.reference, mark it paid.
  } else if (event.event === "charge.failed") {
    // Notify the customer; offer retry.
  }

  res.status(200).send("ok");
});

app.listen(4000);
```

That's a complete, working integration. Run it, hit `/checkout` with a sandbox amount, and watch your `/webhooks/readies` receive a verified `charge.success`.

---

## 8. Going live

The sandbox surface above is identical to live — same endpoints, same payloads, same webhook shapes. To enable real-money collections:

1. **Complete KYC** in the dashboard. Type-specific docs (BVN for sole prop, CAC + directors' BVN for LTD, etc.) — see [`docs/MERCHANT_ONBOARDING.md`](./MERCHANT_ONBOARDING.md).
2. **Link a settlement account** (your business NUBAN). We name-match it via NIBSS.
3. **Request live keys** from the API Keys page. Compliance reviews and issues `sk_live_*` (typically same business day for sole prop, 2–3 days for LTD).
4. **Swap the key** in your environment variable. Same code, same endpoints — only the bearer token changes.

Until live rails are wired up, `sk_live_*` keys return `503 LIVE_MODE_UNAVAILABLE` on collection endpoints. You can complete KYC and receive your live key in advance; just keep using `sk_test_*` for integration work.

---

## 9. Reference

- **API spec:** `docs/openapi.yaml` (Scalar-rendered at `https://docs.readiespay.com/reference`)
- **Sandbox magic inputs:** [`docs/SANDBOX_TESTING.md`](./SANDBOX_TESTING.md)
- **Onboarding & KYC requirements:** [`docs/MERCHANT_ONBOARDING.md`](./MERCHANT_ONBOARDING.md)
- **Status, errors, idempotency conventions:** OpenAPI `components.responses` section
