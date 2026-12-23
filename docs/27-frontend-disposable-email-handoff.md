# 27 — Frontend Disposable Email Activations Handoff (`korak-api` ➔ `korak-web`)

Specification for integrating **Instant Disposable Email Activations** (`/api/v1/emails/*`) into `korak-web`.

---

## 1. Base Configuration

* **Base URL (Live):** `https://backend.korakdigital.com`
* **Base URL (Local):** `http://localhost:8070`
* **Auth Strategy:** Laravel Sanctum Session Cookie (`withCredentials: true`, `withXSRFToken: true`)
* **Service Availability Code:** `disposable_emails` (If disabled in Admin, endpoints protected by `EnsureEmailServiceActive` return `503 Service Unavailable`).

---

## 2. Endpoints

### 2.1 List Available Domains & NGN Pricing
Fetches available temporary email domains, stock count, and NGN pricing for a target website/service.

* **Method:** `GET`
* **Path:** `/api/v1/emails/domains?site=telegram.com`
* **Auth Required:** No (Service must be active)
* **Query Params:**
  * `site` (`required`, string, max 120, e.g., `telegram.com`, `instagram.com`, `openai.com`)
* **Success Response (`200 OK`):**
```json
{
  "data": [
    {
      "name": "gmail.com",
      "count": 420,
      "price_kobo": 15000,
      "price_ngn": 150,
      "currency": "NGN"
    },
    {
      "name": "outlook.com",
      "count": 185,
      "price_kobo": 12000,
      "price_ngn": 120,
      "currency": "NGN"
    }
  ],
  "meta": {}
}
```
> **UI Note:** Disable domains with `count <= 0`.

---

### 2.2 Purchase Single Disposable Email
Debits the customer's NGN wallet atomically and allocates a disposable email address. Automatically refunds the wallet if the upstream provider fails.

* **Method:** `POST`
* **Path:** `/api/v1/emails/activations`
* **Auth Required:** Yes (`auth:customer`)
* **Rate Limit:** `throttle:transactions` (10 req/min)
* **Request Body:**
```json
{
  "site": "telegram.com",
  "domain": "gmail.com"
}
```
*(Optional: `max_price_usd` numeric >= `0.0001`)*

* **Success Response (`201 Created`):**
```json
{
  "data": {
    "id": "01JMD1A2B3C4D5E6F7G8H9J0K1",
    "reference": "EML-A1B2C3D4E5",
    "batch_reference": null,
    "site": "telegram.com",
    "domain": "gmail.com",
    "email_address": "temp.user91@gmail.com",
    "verification_code": null,
    "email_message": null,
    "amount_kobo": 15000,
    "amount_ngn": "150.00",
    "currency": "NGN",
    "status": "waiting_email",
    "status_label": "Waiting Email",
    "is_open": true,
    "received_at": null,
    "cancelled_at": null,
    "completed_at": null,
    "refunded_at": null,
    "created_at": "2026-12-23T18:00:00+00:00"
  },
  "meta": {
    "message": "Disposable email allocated successfully."
  }
}
```

---

### 2.3 Purchase Batch Disposable Emails (1 to 10)
Allocates 1–10 disposable email addresses in a single transaction.

* **Method:** `POST`
* **Path:** `/api/v1/emails/activations/batch`
* **Auth Required:** Yes (`auth:customer`)
* **Rate Limit:** `throttle:transactions`
* **Request Body:**
```json
{
  "site": "instagram.com",
  "domain": "outlook.com",
  "count": 3
}
```
* **Validation:** `count` integer `1..10`.
* **Success Response (`201 Created`):**
```json
{
  "data": {
    "batch_reference": "EMLB-9X8Y7Z6W",
    "count": 3,
    "activations": [
      {
        "id": "01JMD1...",
        "reference": "EML-1111111111",
        "batch_reference": "EMLB-9X8Y7Z6W",
        "site": "instagram.com",
        "domain": "outlook.com",
        "email_address": "user1@outlook.com",
        "verification_code": null,
        "email_message": null,
        "amount_kobo": 12000,
        "amount_ngn": "120.00",
        "currency": "NGN",
        "status": "waiting_email",
        "status_label": "Waiting Email",
        "is_open": true,
        "received_at": null,
        "cancelled_at": null,
        "completed_at": null,
        "refunded_at": null,
        "created_at": "2026-12-23T18:00:00+00:00"
      }
    ]
  },
  "meta": {
    "message": "3 disposable email(s) allocated successfully."
  }
}
```

---

### 2.4 List Customer Email Activations
* **Method:** `GET`
* **Path:** `/api/v1/emails/activations`
* **Auth Required:** Yes (`auth:customer`)
* **Query Params (optional):**
  * `status`: `waiting_email` | `completed` | `cancelled` | `failed`
  * `batch_reference`: filter by batch
  * `per_page`: 1–50 (default `15`)
* **Response (`200 OK`):** Standard paginated envelope (`data` array + `meta.pagination`).

---

### 2.5 Get Single Email Activation (Auto-Syncs OTP / Message)
Poll this endpoint (e.g., every 4–5 seconds while `is_open === true`) to check for incoming verification codes/messages. When `status` is `waiting_email`, the backend automatically syncs with the upstream provider.

* **Method:** `GET`
* **Path:** `/api/v1/emails/activations/{reference}`
* **Auth Required:** Yes (`auth:customer`)
* **Success Response (`200 OK`):**
```json
{
  "data": {
    "id": "01JMD1A2B3C4D5E6F7G8H9J0K1",
    "reference": "EML-A1B2C3D4E5",
    "batch_reference": null,
    "site": "telegram.com",
    "domain": "gmail.com",
    "email_address": "temp.user91@gmail.com",
    "verification_code": "482910",
    "email_message": "Your verification code is 482910",
    "amount_kobo": 15000,
    "amount_ngn": "150.00",
    "currency": "NGN",
    "status": "completed",
    "status_label": "Completed",
    "is_open": false,
    "received_at": "2026-12-23T18:01:12+00:00",
    "cancelled_at": null,
    "completed_at": "2026-12-23T18:01:12+00:00",
    "refunded_at": null,
    "created_at": "2026-12-23T18:00:00+00:00"
  },
  "meta": {}
}
```

---

### 2.6 Reorder Existing Email Activation
Re-activates/reorders an existing email activation and charges the wallet atomically.

* **Method:** `POST`
* **Path:** `/api/v1/emails/activations/{reference}/reorder`
* **Auth Required:** Yes (`auth:customer`)
* **Rate Limit:** `throttle:transactions`
* **Success Response (`201 Created`):** Returns the new `EmailActivation` resource with `meta.message: "Email activation reordered successfully."`.

---

### 2.7 Cancel & Refund Waiting Email Activation
Cancels an unused (`waiting_email`) activation and refunds the customer's NGN wallet.

* **Method:** `POST`
* **Path:** `/api/v1/emails/activations/{reference}/cancel`
* **Auth Required:** Yes (`auth:customer`)
* **Success Response (`200 OK`):** Returns updated `EmailActivation` with `status: "cancelled"`, `status_label: "Cancelled & Refunded"`, `is_open: false`, and `refunded_at`.

---

## 3. Error Codes Summary

| HTTP | Code | Meaning |
| --- | --- | --- |
| `404` | `email_activation_not_found` | Activation reference not found or does not belong to customer |
| `422` | `insufficient_balance` | Customer NGN wallet balance is too low |
| `422` | `validation_failed` | Invalid/missing `site`, `domain`, or `count` |
| `502` | `email_domains_failed` / `provider_connection_error` | Upstream provider unreachable or returned an error |
| `503` | `service_unavailable` | `disposable_emails` service disabled in Admin |

---

## 4. Ready-to-Use TypeScript Client (`src/features/emails/api.ts`)

```typescript
import { apiClient } from '@/lib/api/client';

export type EmailActivationStatus = 'waiting_email' | 'completed' | 'cancelled' | 'failed';

export interface EmailDomainOffer {
  name: string;
  count: number;
  price_kobo: number;
  price_ngn: number;
  currency: 'NGN';
}

export interface EmailActivation {
  id: string;
  reference: string;
  batch_reference: string | null;
  site: string;
  domain: string;
  email_address: string;
  verification_code: string | null;
  email_message: string | null;
  amount_kobo: number;
  amount_ngn: string;
  currency: string;
  status: EmailActivationStatus;
  status_label: string;
  is_open: boolean;
  received_at: string | null;
  cancelled_at: string | null;
  completed_at: string | null;
  refunded_at: string | null;
  created_at: string;
}

export async function getEmailDomains(site: string) {
  const { data } = await apiClient.get<{ data: EmailDomainOffer[] }>('/api/v1/emails/domains', {
    params: { site },
  });
  return data.data;
}

export async function purchaseEmailActivation(payload: { site: string; domain: string }) {
  const { data } = await apiClient.post<{ data: EmailActivation }>('/api/v1/emails/activations', payload);
  return data.data;
}

export async function purchaseEmailBatch(payload: { site: string; domain: string; count: number }) {
  const { data } = await apiClient.post<{
    data: { batch_reference: string | null; count: number; activations: EmailActivation[] };
  }>('/api/v1/emails/activations/batch', payload);
  return data.data;
}

export async function getEmailActivations(params?: { status?: EmailActivationStatus; batch_reference?: string; per_page?: number }) {
  const { data } = await apiClient.get<{ data: EmailActivation[]; meta: Record<string, unknown> }>(
    '/api/v1/emails/activations',
    { params }
  );
  return data;
}

export async function getEmailActivation(reference: string) {
  const { data } = await apiClient.get<{ data: EmailActivation }>(`/api/v1/emails/activations/${reference}`);
  return data.data;
}

export async function reorderEmailActivation(reference: string) {
  const { data } = await apiClient.post<{ data: EmailActivation }>(`/api/v1/emails/activations/${reference}/reorder`);
  return data.data;
}

export async function cancelEmailActivation(reference: string) {
  const { data } = await apiClient.post<{ data: EmailActivation }>(`/api/v1/emails/activations/${reference}/cancel`);
  return data.data;
}
```
