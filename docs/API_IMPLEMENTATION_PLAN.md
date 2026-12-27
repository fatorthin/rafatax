# API Implementation Plan — Phase 0

**Target Namespace:** `/api/integrations/daily-report/v1`  
**Prinsip Utama:** Read-only, terisolasi total dari API CRUD lama (`/api/clients`, `/api/staff`), explicit field allowlist, zero `npwp`, zero data keuangan.  
**Status:** Rencana implementasi final — 5 keputusan telah dikonfirmasi (27 Desember 2026). Menunggu persetujuan eksekusi kode.

### Keputusan Terkonfirmasi
1. **Autentikasi:** Opsi A — dedicated env bearer token (≥32 byte, terpisah dari `auth:sanctum` & `users`).
2. **MoU Piutang Lama:** Dikecualikan (`mou_piutang_lama = 0 OR mou_piutang_lama IS NULL`).
3. **Status MoU:** Hanya `status = 'approved'` yang dikembalikan pada `/mou-records` dan `/mou-records/{recordId}`. *(Mitigasi drift status `approved -> cancel/unapproved`: Daily Report menjalankan rekonsiliasi snapshot penuh berkala ~931 baris / 4 halaman.)*
4. **Field `/mou-records`:** Minimum sesuai contoh spesifikasi v2.4 (10 field: `id`, `client_id`, `mou_number`, `category_mou`, `tahun_pajak`, `approved_date`, `status`, `created_at`, `updated_at`, `deleted_at`).
5. **Flag reporting `clients`:** JSON boolean `true` / `false` (explicit `(bool)` cast untuk 7 kolom `*_reporting`).

---

## 1. Keputusan Arsitektur

1. **Bangun namespace baru yang terisolasi sepenuhnya** di `routes/api.php` dengan prefix `integrations/daily-report/v1` — **jangan** memodifikasi atau menggunakan ulang `App\Http\Controllers\API\ClientController` maupun `App\Http\Resources\ClientResource` lama agar tidak mengganggu consumer eksisting sekaligus mencegah kebocoran `npwp` dan relasi mentah.
2. **Read-only ketat:** Hanya route `GET` yang didaftarkan. Semua HTTP verb tulis (`POST`, `PUT`, `PATCH`, `DELETE`) otomatis ditolak (`405 Method Not Allowed` atau `404`).
3. **Explicit `select([...])` di level Query Builder** ditambah **explicit `JsonResource`** (defense-in-depth dua lapis): kolom `npwp`, nominal biaya, `custom_sections`, `link_mou`, dll. tidak pernah diambil dari MariaDB ke memori aplikasi.
4. **Tidak mengubah struktur tabel produksi untuk MVP.** Kolom `id`, `updated_at`, `created_at`, `deleted_at`, serta foreign key yang dibutuhkan sudah tersedia di live DB.

---

## 2. Daftar Endpoint MVP

Base path: `/api/integrations/daily-report/v1`

| Method | Path | Controller Method | Keterangan |
|---|---|---|---|
| `GET` | `/health` | `HealthController@show` | Cek ketersediaan API & konektivitas DB minimal (tanpa membocorkan config, versi software detail, atau secret). |
| `GET` | `/clients` | `ClientIntegrationController@index` | Daftar klien paginasi keyset cursor; mendukung full sync & incremental sync. |
| `GET` | `/clients/{clientId}` | `ClientIntegrationController@show` | Detail satu klien berdasarkan `clients.id` (validasi integer positif; dukung `include_deleted`). |
| `GET` | `/mou-records` | `MouRecordIntegrationController@index` | Daftar baris `mous` paginasi keyset cursor; filter `client_id`, watermark `updated_since`, `include_deleted`. |
| `GET` | `/mou-records/{recordId}` | `MouRecordIntegrationController@show` | Detail satu baris `mous` berdasarkan `mous.id` (validasi integer positif; dukung `include_deleted`). |
| *(Opsional)* | `GET /categories` | `CategoryIntegrationController@index` | Referensi 14 baris `category_mous` (`id`, `name`, timestamps) untuk menangkap rename kategori tanpa perlu refresh seluruh MoU. |

---

## 3. Desain Query Parameters, Pagination & Sync

### Query Parameters (Validated via FormRequest)
- `per_page`: integer, default `100`, min `1`, max `250`. (Nilai di luar rentang → `422 Unprocessable Entity`.)
- `cursor`: string opaque (base64url JSON berisi `{"u":"ISO-8601","i":123}` atau ditandatangani HMAC `APP_KEY` untuk mencegah manipulasi). Format invalid → `422`.
- `updated_since`: tanggal/waktu ISO 8601 **dengan timezone** (wajib eksplisit offset/Z, dinormalisasi ke `Asia/Jakarta` sebelum query DB). Semantik **inklusif (`>=`)** agar tidak melewatkan update di batas detik.
- `include_deleted`: boolean (`true`/`false`/`1`/`0`), default `false` (atau rekomendasikan consumer selalu mengirim `include_deleted=true` saat sinkronisasi penuh & inkremental).
- `client_id` *(khusus `/mou-records`)*: integer positif opsional.
- Parameter tidak dikenal (`sort_by`, `search`, dll.) **diabaikan / tidak boleh** diteruskan ke query SQL.

### Strategi Keyset/Cursor Pagination Deterministik
1. Ordering tetap (hardcoded allowlist): `ORDER BY updated_at ASC, id ASC`.
2. Ambil `per_page + 1` baris untuk menentukan `has_more` tanpa menjalankan `COUNT(*)` yang mahal.
3. Jika `has_more === true`, buat `next_cursor` dari `(updated_at, id)` baris terakhir yang dikembalikan.
4. Ketika `cursor` dikirim:
   ```sql
   WHERE (updated_at > :cursor_updated_at)
      OR (updated_at = :cursor_updated_at AND id > :cursor_id)
   ```
5. Kombinasi `updated_since` (inklusif `>=`) + cursor komposit `(updated_at, id)` menjamin:
   - **Tidak ada baris hilang atau duplikat** di halaman berikutnya, termasuk untuk 3 grup `clients` yang memiliki `updated_at` identik pada detik yang sama.
   - Tidak ada degradasi offset pagination (`OFFSET N`).
6. Format `meta` di setiap list response:
   ```json
   {
     "per_page": 100,
     "next_cursor": "eyJ...",
     "has_more": true,
     "server_time": "2026-12-27T19:00:00+07:00"
   }
   ```
7. Seluruh timestamp diformat eksplisit dengan timezone aplikasi (`Asia/Jakarta` → `+07:00`) via helper `->setTimezone(config('app.timezone'))->toIso8601String()`, dan `approved_date` diformat `Y-m-d` (nullable).

---

## 4. Rencana Struktur File Baru (Fase Implementasi)

Tidak ada perubahan file lama kecuali penambahan blok route di `routes/api.php`, rate limiter di `AppServiceProvider.php`, dan konfigurasi env di `config/services.php` / `.env.example`.

```text
app/Http/
├── Controllers/API/Integrations/DailyReport/V1/
│   ├── HealthController.php
│   ├── ClientIntegrationController.php
│   └── MouRecordIntegrationController.php
├── Middleware/
│   ├── AuthenticateDailyReportIntegration.php   # Bearer token >=32 bytes hash_equals (env) ATAU Sanctum scoped ability
│   └── LogIntegrationApiAccess.php              # Audit log terstruktur tanpa Authorization header, body, NPWP, PII
├── Requests/Integrations/DailyReport/V1/
│   ├── ClientSyncRequest.php
│   └── MouRecordSyncRequest.php
├── Resources/Integrations/DailyReport/V1/
│   ├── ClientIntegrationResource.php            # Explicit 23-field allowlist (NO npwp!)
│   └── MouRecordIntegrationResource.php         # Explicit allowlist (NO financial/contract fields!)
└── Support/
    └── KeysetCursor.php                         # Encode/decode & validasi cursor opaque (HMAC-signed)

config/
└── services.php                                 # Tambah blok 'daily_report_integration' (token hash/env, rate limit, allowed IPs opsional)

routes/
└── api.php                                      # Tambah Route::prefix('integrations/daily-report/v1')->middleware([...])

tests/Feature/Integrations/DailyReport/V1/
├── AuthenticationTest.php
├── ClientIntegrationApiTest.php
└── MouRecordIntegrationApiTest.php
```

---

## 5. Rencana Autentikasi (2 Opsi — Pilih 1 Sebelum Implementasi)

| Aspek | Opsi A: Dedicated Env Bearer Token (Rekomendasi MVP) | Opsi B: Sanctum Scoped Token |
|---|---|---|
| Mekanisme | Env `DAILY_REPORT_API_TOKEN` (≥32 byte acak, disarankan simpan hash SHA-256 atau dukung dual-token untuk rotasi tanpa downtime) diverifikasi dengan `hash_equals()`. | Token di `personal_access_tokens` milik dedicated non-human service account dengan ability tunggal `['daily-report:read']` + middleware `abilities:daily-report:read` + `expires_at` terisi. |
| Pemisahan dari kredensial manusia | **100% terpisah** dari tabel `users` dan token Sanctum eksisting (yang saat ini semua `["*"]`). | Perlu buat user service khusus & jaga agar tidak bisa login panel Filament (`/admin`, `/app`). |
| Kesesuaian dengan spec v2.4 §5 | **Sangat sesuai** ("high-entropy bearer token stored in environment variables on both apps, with rotation/revocation"). | Sesuai jika ability + expiry dipaksa ketat. |
| Kemudahan rotasi di Hostinger | Mudah melalui `.env` (`DAILY_REPORT_API_TOKEN` & `DAILY_REPORT_API_PREVIOUS_TOKEN`) + `config:cache`. | Mudah melalui Artisan command `sanctum` / revoke baris DB. |

> **Rekomendasi:** **Opsi A** untuk MVP (paling aman dari privilege escalation ke `/api/clients` atau `/api/staff` CRUD lama karena token env **tidak valid** di `auth:sanctum`!).

---

## 6. Rate Limiting & Logging

1. **Rate limiter Laravel 12:** Definisikan di `AppServiceProvider::boot()`:
   ```php
   RateLimiter::for('daily-report-integration', function (Request $request) {
       return Limit::perMinute(60)->by('daily-report-integration:' . $request->ip());
   });
   ```
   *(Catatan: `app/Http/Kernel.php` tidak aktif di Laravel 12; rate limit harus dipasang langsung pada route group melalui `'throttle:daily-report-integration'`.)*
2. **Audit log khusus:** Channel log terpisah (`storage/logs/integration_daily_report.log`, daily rotation) yang hanya mencatat:
   - `timestamp`, `request_id`, `method`, `path`, `status_code`, `duration_ms`, `row_count`, `ip`, `has_updated_since`, `include_deleted`.
   - **Dilarang mencatat:** header `Authorization`, token, query raw jika sensitif, response body, `npwp`, `phone`, `address`, `email`, atau nama pemilik.
   - **Jangan** memicu `App\Traits\LogsActivity` untuk request GET ini.

---

## 7. Strategi Pengujian & Mitigasi Schema Drift

Karena `phpunit.xml` memakai `sqlite :memory:` sementara file migration mengandung schema drift:
1. **Jangan** mengubah migration produksi lama pada task API ini.
2. Untuk Feature Test PHPUnit terisolasi di SQLite `:memory:`, gunakan setup skema eksplisit (`Schema::create` minimal yang mencerminkan **struktur live DB aktual** termasuk enum `pending`/`cancel` dan kolom `approved_date`) di helper test trait, **atau** tambahkan test suite berbasis staging MariaDB read-only.
3. Cakupan test wajib sesuai spesifikasi v2.4 §8:
   - Token valid → `200`; tanpa token / token salah / token lama dicabut → `401`.
   - Token integrasi ditolak pada `/api/clients` (CRUD lama) & `/api/staff`.
   - Verb `POST`/`PUT`/`PATCH`/`DELETE` pada route integrasi → `405`/`404`.
   - Assertion ketat bahwa string `'npwp'` maupun nilai dummy NPWP **tidak pernah muncul** di response body JSON maupun file log.
   - Assertion ketat bahwa field finansial (`discount_amount`, `cancel_mou_amount`, `percentage_restitution`, `cost_lists`, `link_mou`, `custom_sections`) tidak muncul di response `/mou-records`.
   - Keyset cursor pagination tanpa hilang/duplikat pada kasus `updated_at` sama-detik.
   - `updated_since` inklusif + `include_deleted=true|false` + soft-deleted `clients` dan `mous`.
   - `mous` dengan `approved_date = null`, `tahun_pajak = null`, dan `client_id` merujuk ke client soft-deleted.
   - Validasi input (`per_page=251`, `per_page=0`, `updated_since` tanpa timezone, `cursor` rusak → `422`).
   - Rate limit (`429`) saat melebihi ambang.

---

## 8. Tahapan Eksekusi Pasca-Persetujuan

1. **Konfirmasi keputusan terbuka** (lihat `MOU_SCHEMA_MAPPING.md` §6 dan opsi auth di §5 di atas).
2. **Phase 1 — Fondasi:** Config `services.php`, `KeysetCursor`, middleware auth + rate limiter + audit log, endpoint `/health`.
3. **Phase 2 — Resource & Controller:** `ClientIntegrationResource`, `MouRecordIntegrationResource`, FormRequest validasi, controller `index`/`show`, pendaftaran route di `routes/api.php`.
4. **Phase 3 — Automated Testing:** Jalankan seluruh test suite integrasi baru + verifikasi regresi `ClientMouServiceTypesTest`.
5. **Phase 4 — Staging Contract Test:** Deploy ke staging/dummy, terbitkan token ≥32 byte via env, uji sinkronisasi awal (`clients` lalu `mou-records`) dan inkremental bersama aplikasi Daily Report.
6. **Phase 5 — Production Rollout:** Konfigurasi HTTPS, IP allowlist (opsional di reverse proxy/middleware), rotasi jadwal token, dan monitoring log audit.
