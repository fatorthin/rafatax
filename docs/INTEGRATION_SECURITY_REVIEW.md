# Integration Security Review — Phase 0

**Cakupan:** Tinjauan keamanan integrasi API Read-Only untuk Daily Report Konsultan Pajak serta identifikasi temuan keamanan eksisting di repository `rafatax-v1`.  
**Prinsip Zero-Tolerance:** Field **`npwp`** dan seluruh data sensitif perpajakan/keuangan **DILARANG KERAS** diekspos melalui API integrasi atau tercatat di log integrasi.

---

## 1. Aturan Keras Klasifikasi Data & Allowlist

| Kategori Data | Contoh Kolom / Tabel | Status di API Integrasi | Catatan |
|---|---|---|---|
| **Terlarang Mutlak (PII Pajak)** | `clients.npwp` (**489 dari 491 baris terisi!**) | **BLOKIR TOTAL** | Tidak boleh masuk query `SELECT`, filter `search`, JSON response, error message, maupun log. |
| **Terlarang Mutlak (Kredensial)** | `users.password`, `remember_token`, `personal_access_tokens.token`, OTP/credential DJP, secret env | **BLOKIR TOTAL** | API integrasi tidak pernah menyentuh tabel `users` atau kredensial DJP. |
| **Terlarang Mutlak (Keuangan/Billing)** | `mous.discount_amount`, `tgl_discount`, `cancel_mou_amount`, `tgl_cancel_mou`, `percentage_restitution`, `tanggal_tagih_awal`, `tanggal_tagih_akhir`, `cost_list_mous.*`, `invoices.*`, `cost_list_invoices.*`, `cash_reports.*`, `payrolls.*`, `saldo_awal_piutangs.*` | **BLOKIR TOTAL** | Tidak di-join, tidak di-select, tidak diekspos. |
| **Terlarang Mutlak (Dokumen Pajak/Kontrak)** | `mous.link_mou`, `mous.custom_sections`, `mou_templates.*`, isi SPT, PDF invoice/MoU, `case_project_power_of_attorneys.*`, `eoffice_letters.*` | **BLOKIR TOTAL** | Berisiko memuat NPWP, NIK, atau nominal di dalam dokumen/HTML. |
| **Terlarang Mutlak (Data HR)** | `staff.*` (termasuk `no_ktp`), `client_staff.*`, `staff_attendances.*` | **BLOKIR TOTAL** | Penugasan SR/JR dikelola sepenuhnya oleh Daily Report. |
| **Diizinkan (Allowlist Terbatas)** | 23 kolom `clients` (tanpa `npwp`) dan 9+ kolom terverifikasi `mous` + `category_mou: {id, name}` | **EXPOSE** | Wajib melalui explicit `select([...])` + `JsonResource` allowlist. |

### Defense-in-Depth Anti-Kebocoran `npwp`
1. **Lapis 1 (Query Builder):** Gunakan `Client::query()->select([...allowlist tanpa npwp...])` sehingga `npwp` tidak pernah diambil dari database.
2. **Lapis 2 (Resource Serialization):** `ClientIntegrationResource::toArray()` membangun array eksplisit field-by-field (tidak pernah memakai `parent::toArray()` atau `->toArray()`).
3. **Lapis 3 (Automated Test):** Feature test memeriksa secara otomatis bahwa key `npwp` dan nilai dummy `npwp` tidak pernah muncul pada JSON response maupun log integrasi.
4. **Lapis 4 (Consumer Contract):** Sesuai spesifikasi v2.4, Daily Report juga wajib membuang field di luar allowlist.

---

## 2. Temuan Keamanan Eksisting di Repository (Risiko Tinggi / Sedang)

Temuan di bawah ini **sudah ada di repository sebelum Phase 0** dan tidak diubah pada tahap audit, namun **sangat penting diketahui** karena relevan dengan postur keamanan integrasi:

| ID | Tingkat | Temuan & Lokasi | Dampak | Rekomendasi |
|---|---|---|---|---|
| **SEC-01** | **CRITICAL** | `app/Http/Resources/ClientResource.php:26` mengekspos `'npwp' => $this->npwp`, plus relasi mentah `mous` & `staff` (baris 39–40). `ClientController.php:35` mengizinkan pencarian `LIKE` berdasarkan `npwp`. | Setiap token Sanctum aktif saat ini dapat membaca **seluruh NPWP klien**, nominal `discount_amount`/`cancel_mou_amount`, `link_mou`, dan `no_ktp` staff. | **Jangan pakai** endpoint `/api/clients` untuk Daily Report. Pertimbangkan audit terpisah untuk membatasi token lama & menghapus ekspos `npwp` bila tidak diperlukan consumer lama. |
| **SEC-02** | **HIGH** | Seluruh **46 token** di `personal_access_tokens` memiliki `abilities = ["*"]` dan `expires_at = null`. `config/sanctum.php` menetapkan `expiration = null`. | Kebocoran satu token memberi akses penuh permanen ke semua CRUD `/api/clients` dan `/api/staff` (termasuk `forceDelete`). | Gunakan **dedicated env bearer token terpisah** untuk Daily Report (Opsi A) sehingga tidak pernah diterima di `auth:sanctum`. Rencanakan audit & rotasi token lama di pekerjaan terpisah. |
| **SEC-03** | **HIGH** | **Rate limiting tidak aktif di Laravel 12.** `app/Http/Kernel.php` (sisa Laravel 10) tidak dipakai oleh `bootstrap/app.php`. Tidak ada `throttle:api` yang terdaftar. | Endpoint API rentan brute-force token dan exhaustion sumber daya (terutama pada shared hosting). | Daftarkan `RateLimiter::for('daily-report-integration', ...)` di `AppServiceProvider` dan pasang `'throttle:daily-report-integration'` di route group baru. |
| **SEC-04** | **HIGH** | `routes/web.php:236-309` memiliki secret statis hardcoded (`rafatax-secret-worker`) pada query string `/run-queue-worker`, `/run-invoice-overdue`, dan `/run-generate-depreciation`. | Kebocoran URL/access log memicu eksekusi job berulang tanpa otorisasi kuat. | Di luar cakupan API Daily Report — rekomendasikan pindah ke `.env` + header/CLI cron di task hardening terpisah. |
| **SEC-05** | **MEDIUM** | `routes/web.php:95-100, 217` mengekspos URL dokumen tanpa middleware `auth`: `/mou/{id}/print-view`, `/mou/{id}/document/{filename?}`, `/invoices/{id}/document/{filename?}`, `/memos/{id}/document/{filename?}`. | Berpotensi IDOR/enumerasi dokumen MoU/invoice/memo jika tidak dilindungi signed URL. | Di luar cakupan API Daily Report — rekomendasikan signed URL sementara di task hardening terpisah. |
| **SEC-06** | **MEDIUM** | `config/cors.php:7` menetapkan `'allowed_origins' => ['*']`, `'allowed_methods' => ['*']`, `'allowed_headers' => ['*']`. | Terlalu permisif untuk aplikasi keuangan internal. Karena integrasi Daily Report bersifat server-to-server, CORS browser tidak diperlukan. | Batasi `allowed_origins` di produksi (di luar MVP API, koordinasikan dengan frontend/consumer lama). |
| **SEC-07** | **MEDIUM** | `app/Http/Controllers/API/ClientController.php:60-62` dan `StaffController.php:55-57` meneruskan `sort_by` dan `sort_direction` langsung ke `orderBy(...)` tanpa allowlist. | Risiko error 500 / informasi skema / penyalahgunaan sorting kolom terlarang (mis. `npwp`). | Pada API integrasi baru, **tolak/abaikan** parameter sorting kustom — gunakan urutan tetap `(updated_at ASC, id ASC)`. |
| **SEC-08** | **MEDIUM** | `app/Traits/LogsActivity.php` mencatat `$model->toArray()` utuh ke tabel `activity_logs` (62.030 baris), termasuk kolom `npwp` dan data keuangan. | Data `npwp` tersalin di log internal DB. Tidak berdampak pada API read-only selama API baru **tidak** menulis ke `activity_logs`. | Pastikan API integrasi menggunakan logger terstruktur tersendiri (metadata saja, tanpa payload/header/NPWP). |
| **SEC-09** | **LOW/INFO** | Environment lokal audit menggunakan `APP_DEBUG=true`. | Jika tidak sengaja aktif di produksi, stack trace/env dapat bocor saat terjadi exception. | Pastikan produksi menjalankan `APP_ENV=production` dan `APP_DEBUG=false`, serta gunakan JSON exception response generik pada `/api/integrations/*`. |

---

## 3. Checklist Keamanan Wajib untuk Implementasi API Baru

- [ ] **Transport:** Produksi wajib **HTTPS/TLS only** (tolak/redirect HTTP di level web server/proxy).
- [ ] **Credential terpisah:** Bearer token high-entropy minimal **32 random bytes** (`base64`/`hex` dari `random_bytes(32)`), disimpan di `.env` kedua aplikasi, **bukan** di Git atau database plaintext.
- [ ] **Constant-time comparison:** Validasi token dengan `hash_equals()` terhadap hash SHA-256 token di konfigurasi.
- [ ] **Rotasi tanpa downtime:** Dukung `DAILY_REPORT_API_TOKEN` dan `DAILY_REPORT_API_PREVIOUS_TOKEN` (opsional, dengan jendela kedaluwarsa saat rotasi).
- [ ] **Read-only enforcement:** Hanya HTTP `GET` yang didaftarkan; token integrasi ditolak pada seluruh route CRUD lama.
- [ ] **Rate limiting:** `throttle:daily-report-integration` (mis. 60 req/menit) terpasang di route group.
- [ ] **IP allowlist (opsional):** Dukung env `DAILY_REPORT_ALLOWED_IPS` jika IP outbound Daily Report statis; tetap bukan satu-satunya lapis autentikasi.
- [ ] **Sanitized logging:** Catat hanya `request_id`, `timestamp`, `method`, `path`, `status`, `duration_ms`, `row_count`, `ip`. Dilarang mencatat header `Authorization`, query token, body response, `npwp`, atau PII.
- [ ] **Strict input validation:** Batasi `per_page` (`1..250`), validasi `updated_since` ISO 8601 dengan timezone, validasi `cursor` signed/opaque, dan validasi `clientId`/`recordId` integer positif.
- [ ] **Minimal `/health`:** Mengembalikan hanya `{ "status": "ok", "service": "finance-daily-report-api", "server_time": "..." }` — tidak membocorkan versi PHP/Laravel/MariaDB, host DB, maupun status config env.
- [ ] **No direct DB access:** Daily Report dilarang mengakses MySQL/MariaDB aplikasi keuangan secara langsung.

---

## 4. Kesimpulan Kelayakan Keamanan

API Read-Only `/api/integrations/daily-report/v1` dapat diimplementasikan **dengan aman** karena seluruh risiko kebocoran `npwp` dan privilege escalation dapat diisolasi penuh melalui namespace baru, explicit `select()` + `JsonResource` allowlist, dedicated env bearer token, rate limiter Laravel 12, dan sanitized audit log.

Temuan **SEC-01 s.d. SEC-05** direkomendasikan ditangani sebagai **ticket hardening keamanan terpisah** agar tidak mengganggu fokus MVP integrasi Daily Report maupun mematahkan klien API lama yang mungkin masih berjalan.
