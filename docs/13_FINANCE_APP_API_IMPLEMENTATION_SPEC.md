# Finance Application Read-only API Implementation Specification — v2.4

## 1. Purpose and dependency

The existing Finance Application is the source of truth for client master data and structured MoU records. It currently has no REST API for these records. This document defines the source-side API that must be built in the Finance Application repository before Daily Report can perform automated synchronization.

This is a separate workstream from Daily Report. Do not implement it in the Daily Report repository by reaching directly into the Finance Application database. Inspect the Finance Application framework, repository, route conventions, authentication facilities, and exact MoU schema before implementation.

## 2. Scope and non-goals

MVP source API is read-only and serves only data needed by Daily Report:
- Client list and detail.
- Structured MoU/service records associated with clients.
- Source status, soft-delete markers, timestamps, and stable identifiers.
- Paginated full sync and incremental sync using `updated_since` or opaque cursor.

Not in scope: write access to clients/MoUs; NPWP or taxpayer document contents; financial transactions/billing amounts; SPT contents; DJP credentials/OTP; webhooks in MVP.

## 3. Source schema mapping requirements

### 3.1 Known `clients` fields

The source `clients` table sample contains: `id`, `code`, `company_name`, `address`, `email`, `phone`, `owner_name`, `owner_role`, `contact_person`, `npwp`, `jenis_wp`, `grade`, `pph_25_reporting`, `pph_23_reporting`, `pph_21_reporting`, `pph_4_reporting`, `pph_final_omset_reporting`, `pph_final_lainnya_reporting`, `pph_22_reporting`, `ppn_reporting`, `spt_reporting`, `case_reporting`, `status`, `type`, `deleted_at`, `created_at`, `updated_at`.

Expose this allow-list:
- `id`, `code`, `company_name`, `address`, `email`, `phone`, `owner_name`, `owner_role`, `contact_person`, `jenis_wp`, `grade`, `pph_25_reporting`, `pph_23_reporting`, `pph_21_reporting`, `pph_4_reporting`, `pph_final_omset_reporting`, `pph_final_lainnya_reporting`, `pph_22_reporting`, `ppn_reporting`, `spt_reporting`, `case_reporting`, `status`, `type`, `deleted_at`, `created_at`, `updated_at`.

**Never expose `npwp` to this integration.** Daily Report must discard unapproved additional fields. Confirm `clients.id` immutability and whether `code` is unique; use `clients.id` as external identity, not name/code.

### 3.2 Known MoU display fields

The supplied UI shows a structured MoU detail table with fields equivalent to source row identity, `mou_number`, `category_mous.name` (and category ID if available), `tahun_pajak`, `approved_date`, `status`, source timestamps, and client relationship.

This is not a complete schema definition. Inspect Finance Application migrations/models/relations and determine whether `mous` is a header table, a detail/service-record table, or a combined record. Preserve stable primary keys and relationships. Do not fabricate signed/effective dates or separate header IDs when those columns do not exist. The UI overview must support Code, Company Name, Phone, Jenis WP, Grade, Type, MoU service summary, Status, and a Staff summary derived by Daily Report from its own assignments. The MoU detail list must support `mou_number`, `category_mous.name`, `tahun_pajak`, `approved_date`, and raw `status`.

If source contains a parent MoU header and multiple service detail records, expose parent and children. If each `mous` row already represents one accepted service record, expose each row as a distinct source record and include `mou_number` on each row; do not create a fictitious parent ID. Do not collapse distinct records based only on `mou_number`, category name, or tax year.

## 4. Proposed API contract

Exact route prefix can follow current Finance Application conventions, but keep a stable versioned namespace. Proposed base path: `/api/integrations/daily-report/v1`.

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/clients` | Paginated client list; full and incremental sync |
| GET | `/clients/{clientId}` | Read one client by source ID |
| GET | `/mou-records` | Paginated MoU/service records; filter by client and watermark |
| GET | `/mou-records/{recordId}` | Read one MoU/service record |
| GET | `/health` | Minimal integration health (no secret/config disclosure) |

No POST/PATCH/DELETE endpoints for these resources in MVP.

### 4.1 Query parameters

For `/clients` and `/mou-records`:
- `per_page`: default 100, maximum 250 subject to source resource testing.
- `page` or opaque `cursor`; prefer cursor/keyset pagination for large datasets.
- `updated_since`: ISO 8601 timestamp with timezone, inclusive semantics documented.
- `include_deleted`: boolean; includes soft-deleted rows with `deleted_at` for archiving in consumer.
- `/mou-records` also accepts `client_id`.

Return stable order (e.g. updated_at then primary key), explicit `has_more`, `next_cursor`, and server time. Avoid offset pagination for large datasets if reliable keyset pagination can be implemented.

### 4.2 Client response example

```json
{
  "data": [{
    "id": 1,
    "code": "AO-1",
    "company_name": "CONTOH KLIEN PT",
    "address": "Alamat contoh, Indonesia",
    "email": null,
    "phone": "+62 800-0000-0000",
    "owner_name": "Nama Pemilik Contoh",
    "owner_role": "OWNER",
    "contact_person": "Kontak Contoh",
    "jenis_wp": "perseorangan",
    "grade": "H",
    "pph_25_reporting": 0,
    "pph_23_reporting": 0,
    "pph_21_reporting": 0,
    "pph_4_reporting": 0,
    "pph_final_omset_reporting": 0,
    "pph_final_lainnya_reporting": 0,
    "pph_22_reporting": 0,
    "ppn_reporting": 0,
    "spt_reporting": 1,
    "case_reporting": 0,
    "status": "active",
    "type": "kkp",
    "deleted_at": null,
    "created_at": "2025-11-12T10:52:38+07:00",
    "updated_at": "2026-03-13T04:53:36+07:00"
  }],
  "meta": {"per_page": 100, "next_cursor": "opaque-cursor-value", "has_more": false, "server_time": "2026-12-27T19:00:00+07:00"}
}
```

Illustrative only. The real API must not include `npwp`, even if it exists in source table.

### 4.3 MoU/service record response example

```json
{
  "data": [{
    "id": 123,
    "client_id": 1,
    "mou_number": "MOU-CONTOH-2025",
    "category_mou": {"id": 5, "name": "SPT Perorangan"},
    "tahun_pajak": 2025,
    "approved_date": "2025-12-31",
    "status": "approved",
    "created_at": "2025-12-01T09:00:00+07:00",
    "updated_at": "2025-12-31T10:00:00+07:00",
    "deleted_at": null
  }],
  "meta": {"per_page": 100, "next_cursor": null, "has_more": false, "server_time": "2026-12-27T19:00:00+07:00"}
}
```

This is a normalized proposal. Rename/add fields to match verified schema, but preserve stable source IDs, client relation, MoU number, category, tax year, approved date, raw source status, and source timestamps where they exist. If parent/child tables exist, include parent identity and service line identity separately. The source status must be returned verbatim; Daily Report applies a separately approved local mapping for normalized status and assignment eligibility. An unmapped status must not be considered eligible for new assignments.

## 5. Authentication and security

- HTTPS/TLS only.
- Use a dedicated service credential for Daily Report, separate from human credentials.
- Baseline: high-entropy bearer token (at least 32 random bytes) stored in environment variables on both apps, with rotation/revocation. HMAC request signing may be used if both apps can implement it consistently.
- Credential is read-only and scoped to these endpoints.
- Rate-limit requests by integration client. Log endpoint, time, status and row count without response bodies or secrets.
- Optionally IP-allowlist Daily Report server if outbound IP is stable; do not rely on IP allowlist as sole authentication.
- Never log Authorization headers, API keys, NPWP, or full personal-data payloads.
- Audit integration API access. Validate `per_page`, filters, cursors and do not allow arbitrary SQL/order fields.

## 6. Incremental sync correctness

- Every resource must have stable primary ID and `updated_at` where possible.
- `updated_since` must be inclusive, support deleted rows when requested, and use stable secondary sort key.
- Consumer applies small overlap window or opaque cursor and upserts idempotently by source ID.
- If timestamp sync cannot guarantee all updates (bulk changes, same-second updates, no reliable updated_at), implement a source integration change-log/sequence cursor. Do not guess.
- Initial sync order: clients first, then MoU/service records. Unresolved client refs are logged safely and retried.
- Source soft-deletes/deactivations are included; consumer archives/deactivates local mirror without deleting assignments/report history.

## 7. Data ownership and category display mapping

- Finance App owns client master and MoU source records.
- Daily Report owns staff assignments, tasks, report activity, review/version history, and local category-to-display mappings.
- Daily Report never writes back client/MoU data through this API.
- NPWP is excluded from the integration.
- Preserve exact source category labels such as `SPT Perorangan` and `Pembetulan`. Local mapping may group them into display families such as `Tahunan` and `Kasus`; mapping must be explicit/audited and never rewrite source data.
- Reporting flags are indicators for reconciliation only.

## 8. Testing requirements

- Valid credential succeeds; missing/invalid/revoked credential fails.
- Integration cannot create/update/delete clients or MoUs.
- NPWP never appears in response or API logs.
- Pagination has no missing/duplicate rows across pages.
- Incremental sync returns updated and soft-deleted rows.
- MoU/service records preserve correct client relationship and category join.
- Auth, rate-limit, request validation, timestamp/cursor semantics are tested.

## 9. Delivery dependency checklist

1. Product Owner grants access to Finance Application repository and approves source API changes.
2. Source audit identifies framework/runtime/version, routes, auth, model/table relations, and deployment method.
3. Actual schema mapping for `clients`, `mous`, and category/service lookup tables is documented.
4. API endpoints are implemented and tested in Finance Application.
5. API credentials are issued securely and configured in Daily Report environment.
6. Contract tests and initial sync run on dummy/staging data.
7. Cursor, retry, status/deactivation behavior and logs are validated.

If Finance Application repository is not available, AI Agent may complete Daily Report-side planning/mock contract tests, but must mark source API and end-to-end sync as blocked. Do not use direct MySQL credentials as a shortcut.
