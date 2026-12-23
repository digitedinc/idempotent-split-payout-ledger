# Idempotent Split-Payout & Audit Ledger Engine (PHP 8 / MySQL)

A lightweight, framework-agnostic reference engine demonstrating how high-throughput service marketplaces and SaaS platforms safely process retried payment webhooks, enforce atomic idempotency guards, compute penny-exact platform/vendor split payouts, and log tamper-evident SHA-256 audit hashes.

> **Live Interactive Demo:** Test duplicate webhook replays and split calculations directly inside **Digited Inc Labs** (`https://digitedinc.com`).

---

## Key Architectural Guarantees

1. **Atomic Idempotency Guard (`event_id` Deduplication)**
   * Payment gateways (Stripe, PayPal, mobile money APIs) routinely retry webhooks on network timeouts.
   * Every incoming event is checked against a `UNIQUE` database index (`event_id`) inside a transaction—returning `200 DUPLICATE_IGNORED` on retries so a vendor is never paid twice.
2. **Penny-Exact Split Payout Math**
   * Floating-point rounding errors can cause split ledgers to drift by $0.01 over thousands of transactions.
   * Platform commission is rounded to 2 decimal places first (`round($gross * ($feePct / 100), 2)`), and net vendor payout is derived strictly via subtraction (`round($gross - $fee, 2)`) so `fee + net === gross` holds on every row.
3. **HMAC-SHA256 Payload Verification & Audit Hashing**
   * Validates webhook authenticity using timing-safe `hash_equals()` over HMAC-SHA256 signatures and persists a deterministic SHA-256 fingerprint (`event_id | gross | net`) on every committed ledger entry.

---

## Database Schema (`schema.sql`)

```sql
CREATE TABLE split_payout_ledger (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id VARCHAR(120) NOT NULL,
    order_ref VARCHAR(64) NOT NULL,
    gross_amount DECIMAL(12,2) NOT NULL,
    platform_fee DECIMAL(12,2) NOT NULL,
    vendor_net DECIMAL(12,2) NOT NULL,
    audit_hash CHAR(64) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_event_id (event_id),
    KEY idx_order_ref (order_ref)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

---

## Architected By

**Digited Inc** — Principal Full-Stack Systems Architecture & Engineering Pod  
Specializing in multi-tenant marketplaces, strict Role-Based Access Control (RBAC) portals, and idempotent payment engines.

