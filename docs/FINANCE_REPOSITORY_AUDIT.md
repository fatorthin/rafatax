# Finance Application Repository Audit — Phase 0

**Tanggal Audit:** 27 Desember 2026  
**Repository:** `d:\laragon\www\rafatax-v1`  
**Dokumen Referensi:** [13_FINANCE_APP_API_IMPLEMENTATION_SPEC.md](13_FINANCE_APP_API_IMPLEMENTATION_SPEC.md) (v2.4)  
**Cakupan:** Audit read-only (tidak ada perubahan kode aplikasi, skema database, atau deployment).

---

## 1. Ringkasan Eksekutif & Penilaian Kelayakan

**Kesimpulan utama:** Spesifikasi API Read-Only v2.4 **DAPAT diterapkan** pada aplikasi keuangan Rafatax saat ini, **dengan beberapa penyesuaian penting** terkait realitas skema database, keberadaan API CRUD lama, rate limiting Laravel 12, dan kualitas data historis.

### Temuan Kunci vs. Asumsi Spesifikasi

| Area | Asumsi pada Spesifikasi v2.4 | Kondisi Aktual di Repository & Database | Dampak |
|---|---|---|---|
| API yang sudah ada | "It currently has no REST API for these records." | **Sudah ada** REST API CRUD penuh di `routes/api.php` untuk `/api/clients` dan `/api/staff` (`auth:sanctum`). Belum ada API untuk MoU dan belum ada namespace read-only terversi. | API lama **tidak boleh dipakai** oleh Daily Report karena mengekspos `npwp`, relasi `mous` mentah (termasuk nominal keuangan), `staff`, dan mengizinkan operasi tulis. Bangun namespace baru `/api/integrations/daily-report/v1`. |
| Granularitas tabel `mous` | Perlu diverifikasi apakah header+detail atau flat record. | **Flat record per perikatan layanan.** Satu baris `mous` merepresentasikan satu nomor MoU, satu `client_id`, satu `category_mou_id`, satu `tahun_pajak`, dan satu `status`. Tidak ada tabel header terpisah. | Ekspos setiap baris `mous` sebagai satu record mandiri tanpa membuat `parent_id` fiktif. |
| Status `clients` & `mous` | Perlu verifikasi definisi status aktual. | `clients.status` aktual di DB: `active`, `inactive`, `pending`, `batal` (migration lama belum mencantumkan `pending`). `mous.status` aktual di DB: `approved`, `unapproved`, `cancel` (migration lama belum mencantumkan `cancel`). | Kembalikan raw status apa adanya sesuai DB. |
| Schema drift migration vs live DB | Diasumsikan migration = skema aktual. | **Terdapat schema drift signifikan** antara file migration dan tabel MariaDB live (mis. `approved_date`, `mou_piutang_lama`, `cancel_mou_amount`, `tgl_cancel_mou`, `tgl_discount`, enum status, serta ketiadaan unique index `mou_number`). | Jangan mengandalkan migration semata untuk kontrak API atau testing SQLite `RefreshDatabase`. |
| Keunikan `mou_number` | Tidak diklaim unik. | Di live DB **tidak ada** unique index pada `mous.mou_number`; ada 18 grup duplikat lintas data aktif + soft-deleted (0 duplikat pada data aktif). | Gunakan `mous.id` sebagai identitas eksternal utama, bukan `mou_number`. |
| Timezone & `updated_at` | Membutuhkan `updated_at` yang andal + ISO 8601. | `APP_TIMEZONE=Asia/Jakarta`, MariaDB `SYSTEM`. Tidak ada `updated_at` bernilai `NULL` pada `clients` (491 baris) maupun `mous` (1.642 baris). Terdapat 3 grup timestamp sama-detik di `clients` (maks 14 baris). | Wajib gunakan keyset/cursor komposit `(updated_at, id)` dan `updated_since` inklusif. |
| Autentikasi & Rate Limit | Sanctum/bearer scoped + rate limit. | `laravel/sanctum ^4.0` sudah terpasang, tetapi `bootstrap/app.php` (Laravel 12) **belum mendaftarkan middleware `throttle:api`**. File `app/Http/Kernel.php` adalah sisa Laravel 10 yang tidak aktif. | Wajib daftarkan rate limiter khusus untuk group `/api/integrations/daily-report/v1`. |

---

## 2. Stack Teknologi & Runtime

| Komponen | Versi / Nilai Terverifikasi | Sumber Verifikasi |
|---|---|---|
| Framework | Laravel Framework **12.14.1** (`laravel/framework: ^12.0`) | `php artisan --version`, `composer.json` |
| Admin Panel | Filament **^3.3** (`filament/filament: ^3.3`), Livewire **^3.6** | `composer.json` |
| API Auth Package | Laravel Sanctum **^4.0** (`laravel/sanctum: ^4.0`) | `composer.json`, `config/sanctum.php` |
| PHP Runtime (CLI) | **PHP 8.4.2** (ZTS Visual C++ 2022 x64), constraint `^8.4` | `php -v`, `composer.json` |
| Database Server | **MariaDB 12.3.4-MariaDB-log** | Query `SELECT VERSION()` |
| Database Driver Default | `mysql` (`DB_CONNECTION=mysql` di environment lokal; fallback default di `config/database.php` adalah `sqlite`) | `config/database.php`, runtime config |
| Timezone Aplikasi | `Asia/Jakarta` (`+07:00`) | `config/app.php:68` |
| Timezone Database | `global = SYSTEM`, `session = SYSTEM` | Query `SELECT @@global.time_zone, @@session.time_zone` |
| Locale | `id` (fallback `id`) | `config/app.php:81-85` |
| Paket Pendukung Utama | `barryvdh/laravel-dompdf ^3.1`, `phpoffice/phpspreadsheet ^5.7`, `spatie/browsershot ^5.1`, `spatie/eloquent-sortable ^5.0` | `composer.json` |
| Testing | PHPUnit **^11.5.3** (`phpunit.xml` memakai `sqlite` `:memory:`) | `composer.json`, `phpunit.xml` |
| Environment Lokal Saat Audit | `APP_ENV=local`, `APP_DEBUG=true` | Runtime config |
| Indikasi Hosting Produksi | Terdapat route cron HTTP khusus Hostinger di `routes/web.php` (komentar menyebutkan `keu.rafatax.id` dan keterbatasan cron CLI) | `routes/web.php:236-309` |

---

## 3. Struktur Repository

Struktur utama mengikuti konvensi Laravel 12 + Filament 3 dengan beberapa sisa struktur Laravel 10:

```text
d:\laragon\www\rafatax-v1\
├── app/
│   ├── Filament/Resources/          # Admin UI (ClientResource, MouResource, MouPiutangLamaResource, CategoryMouResource, dll.)
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── API/                 # AuthController.php, ClientController.php, StaffController.php (API CRUD lama)
│   │   │   └── ...                  # Controller web/export/PDF (InvoicePrint, MouPrintView, MemoPrint, dll.)
│   │   ├── Kernel.php               # SISA LARAVEL 10 (tidak dipakai Laravel 12 bootstrap/app.php)
│   │   ├── Middleware/              # AdminAccessMiddleware, AdminOnly, Authenticate, CheckRole, dll.
│   │   ├── Requests/                # StaffStoreRequest, StaffUpdateRequest
│   │   └── Resources/               # ClientResource.php (ekspos NPWP!), StaffResource.php, StaffCollection.php
│   ├── Models/                      # 41 model Eloquent (Client, MoU, CategoryMou, CostListMou, ChecklistMou, MouTemplate, CaseProject, User, dll.)
│   ├── Providers/                   # AppServiceProvider, AuthServiceProvider, Filament/{Admin,App}PanelProvider
│   ├── Services/                    # Service bisnis & integrasi (termasuk KpiApiService.php)
│   └── Traits/                      # HasPermissions.php, LogsActivity.php
├── bootstrap/app.php                # Konfigurasi routing & middleware aktif Laravel 12
├── config/                          # app, auth, cache, cors, database, filament, logging, queue, sanctum, services, session
├── database/migrations/             # 74 file migration (57 tercatat di tabel migrations live DB -> indikasi drift)
├── docs/                            # 13_FINANCE_APP_API_IMPLEMENTATION_SPEC.md, ERD_Rafatax.pdf, dokumen audit Phase 0
├── routes/                          # api.php (15 route terdaftar), web.php (310 baris), console.php
└── tests/                           # Feature/ (3 file), Unit/ (7 file termasuk ClientMouServiceTypesTest.php)
```

> **Catatan kebersihan repo (tidak diubah saat audit):** Di root terdapat file dokumentasi API lama (`CLIENT_API_DOCUMENTATION.md`, `CLIENT_API_QUICK_REFERENCE.md`, `STAFF_API_DOCUMENTATION.md`) serta file sisa seperti `scratch_mou.php` dan file tak sengaja bernama `h origin main --force`.

---

## 4. Konfigurasi Database & Kondisi Sinkronisasi

### 4.1 Konfigurasi (`config/database.php`)
- Koneksi default runtime: `mysql` (driver `mysql`, host/port/db via `.env`, `charset=utf8mb4`, `collation=utf8mb4_unicode_ci`, `strict=true`).
- Nilai kredensial `.env` tidak disalin ke dokumentasi ini.
- Live database menjalankan **MariaDB 12.3.4-MariaDB-log**.
- Tabel `migrations` live mencatat **57** batch/row sementara di disk terdapat **74** file migration.

### 4.2 Schema Drift Utama yang Terdeteksi

Perbandingan antara file migration dan `SHOW FULL COLUMNS` pada live DB menunjukkan perubahan manual/eksternal di luar migration:

1. **`clients`:**
   - Kolom `status`: Migration `2025_04_18_155412_create_clients_table.php` mendefinisikan `enum('active','inactive','batal') DEFAULT 'batal'`. Live DB mendefinisikan `enum('active','inactive','pending','batal') DEFAULT 'active'`.
   - Kolom `jenis_wp`: Migration mendefinisikan `NOT NULL DEFAULT 'perseorangan'`. Live DB mendefinisikan `NULL DEFAULT 'perseorangan'`.
2. **`mous`:**
   - Kolom `mou_number`: Migration mendefinisikan `->unique()`. Live DB **tidak memiliki unique index** pada `mou_number`.
   - Kolom `status`: Migration mendefinisikan `enum('approved','unapproved')`. Live DB mendefinisikan `enum('approved','unapproved','cancel')`.
   - Kolom yang **ada di live DB dan `MoU::$fillable`, tetapi tidak ada di migration:** `approved_date` (`datetime`), `mou_piutang_lama` (`tinyint(4)`), `tgl_discount` (`datetime`), `cancel_mou_amount` (`double`), `tgl_cancel_mou` (`datetime`).
   - Tipe kolom yang berbeda: `tanggal_tagih_awal` & `tanggal_tagih_akhir` adalah `date` di migration, tetapi `timestamp` di live DB; `send_mou_date` adalah `date` di migration, tetapi `datetime` di live DB; `case_project_id` memiliki FK di migration (dan merujuk `case_projects` yang timestamp migration-nya lebih baru: `2025_10_30_144422`), tetapi di live DB `bigint(20)` signed tanpa FK!
3. **`checklist_mous`:**
   - Kolom `status`: Migration `enum('pending','completed','overdue')`, live DB `enum('pending','completed','overdue','canceled')`.

> **Implikasi Testing:** `phpunit.xml` mengonfigurasi `DB_CONNECTION=sqlite` dan `DB_DATABASE=:memory:`. Migration yang ada kemungkinan besar **gagal** dijalankan dengan `RefreshDatabase` (karena urutan FK `mous.case_project_id -> case_projects.id` dan perbedaan enum/kolom). Rencana pengujian harus mengantisipasi hal ini (lihat `API_IMPLEMENTATION_PLAN.md`).

---

## 5. Konfigurasi Authentication, Middleware & Existing API Routes

### 5.1 Auth & Sanctum
- Guard default: `web` (driver `session`, provider `eloquent` dengan model `App\Models\User`) — `config/auth.php`.
- `App\Models\User` menggunakan trait `Laravel\Sanctum\HasApiTokens` (`app/Models/User.php:18`).
- Tabel `personal_access_tokens` tersedia di live DB dengan **46 token aktif**.
  - **Temuan keamanan:** Seluruh 46 token memiliki `abilities = ["*"]` (wildcard penuh) dan `expires_at = null` (tidak pernah kedaluwarsa), dengan nama `api` (44 token) dan `rafatax_client` (2 token).
- `config/sanctum.php`: `expiration` bernilai `null`. `stateful` mencakup domain localhost dan app URL.
- Roles yang tersedia di tabel `roles`: `admin`, `staff`, `cash-manager`, `mou-manager`, `viewer`, `hrd-manager`, `admin-hrd`, `inventory-admin`.

### 5.2 Routing & Middleware (`bootstrap/app.php` & `routes/api.php`)
- `bootstrap/app.php` mendaftarkan `routes/api.php` (prefix otomatis `/api`), `routes/web.php`, `routes/console.php`, dan healthcheck bawaan Laravel `/up`.
- **Tidak ada** konfigurasi custom middleware di `withMiddleware(...)` pada `bootstrap/app.php` — artinya:
  - `throttle:api` dari `app/Http/Kernel.php:43` **TIDAK berjalan** di Laravel 12.
  - Tidak ada custom exception JSON rendering global yang dikonfigurasi di `bootstrap/app.php`.
- Daftar route API aktif saat ini (`php artisan route:list --path=api` — 15 route):
  - `POST /api/auth/login`, `POST /api/auth/logout` (`auth:sanctum`)
  - `GET /api/user` (`auth:sanctum`)
  - `apiResource('staff', StaffController::class)` (`auth:sanctum`) — GET/POST/PUT/PATCH/DELETE
  - `apiResource('clients', ClientController::class)` (`auth:sanctum`) — GET/POST/PUT/PATCH/DELETE
  - `POST /api/clients/{id}/restore`, `DELETE /api/clients/{id}/force` (`auth:sanctum`)

### 5.3 Mengapa Existing `/api/clients` Tidak Layak untuk Integrasi Daily Report
1. **Melanggar aturan NPWP:** `app/Http/Resources/ClientResource.php:26` secara eksplisit mengembalikan `'npwp' => $this->npwp`, dan `ClientController.php:35` mengizinkan pencarian berdasarkan `npwp`.
2. **Mengekspos data keuangan & dokumen mentah:** `ClientResource.php:39-40` memanggil `$this->whenLoaded('mous')` dan `$this->whenLoaded('staff')` tanpa filter allowlist, sehingga seluruh kolom `mous` (termasuk `discount_amount`, `cancel_mou_amount`, `percentage_restitution`, `link_mou`, `custom_sections`) dan seluruh kolom `staff` ikut keluar.
3. **Bukan read-only:** Membuka endpoint POST/PUT/PATCH/DELETE/restore/forceDelete tanpa ability/scope check.
4. **Celah validasi query:** `ClientController.php:60-62` menerima `sort_by` dan `sort_direction` langsung dari request ke `orderBy(...)` tanpa allowlist kolom; `per_page` tidak memiliki batas maksimum.
5. **Tidak lengkap untuk spec:** `ClientResource.php` tidak mengembalikan `email` dan `case_reporting`, tidak mendukung `updated_since`, `include_deleted`, maupun cursor pagination.

---

## 6. Mekanisme Soft Delete & Kesiapan Incremental Sync

| Tabel | Soft Delete (`SoftDeletes` trait + `deleted_at`) | Total Baris | Aktif | Soft-Deleted | `updated_at` NULL | Grup `updated_at` Sama-Detik | Rentang `updated_at` |
|---|---:|---:|---:|---:|---:|---:|---|
| `clients` | Ya (`deleted_at` timestamp nullable) | 491 | 477 | 14 | 0 | 3 grup (maks 14 baris) | `2025-11-12 10:52:38` s.d. `2026-12-24 11:59:12` |
| `mous` | Ya (`deleted_at` timestamp nullable) | 1.642 | 1.158 | 484 | 0 | 0 grup | `2025-12-23 13:23:40` s.d. `2026-12-24 15:01:07` |
| `category_mous` | Ya (`deleted_at` timestamp nullable) | 14 | 14 | 0 | — | — | maks `2026-09-04 13:27:17` |
| `cost_list_mous` | Ya (di luar cakupan API) | 1.702 | — | — | — | — | maks `2026-12-23 09:56:01` |
| `checklist_mous` | Ya (di luar cakupan API) | 7.690 | — | — | — | — | — |

### Evaluasi Kesiapan Incremental Sync
1. **Timestamp-based cursor layak dengan syarat:** Baik `clients` maupun `mous` tidak memiliki baris dengan `updated_at = NULL`, dan keduanya memakai Eloquent `timestamps` + `SoftDeletes`. Pencarian di `app/` juga tidak menemukan query mass-update `DB::table('clients'|'mous')->update(...)` (hanya ada pembacaan di `JurnalPendapatanService.php:622`).
2. **Syarat wajib untuk keamanan cursor:**
   - Karena `clients` memiliki **3 grup baris dengan `updated_at` identik pada detik yang sama** (terbesar 14 baris pada `2025-11-12 11:10:15`), query **wajib** memakai pengurutan deterministik `(updated_at ASC, id ASC)` dan cursor keyset komposit `(updated_at, id)` atau `updated_since` inklusif (`>=`).
3. **Catatan penting tentang `category_mous.name`:**
   - `mous` hanya menyimpan `category_mou_id`. Jika nama kategori diubah di tabel `category_mous`, `mous.updated_at` **tidak otomatis berubah**.
   - Jumlah baris `category_mous` hanya 14. Rekomendasi: Daily Report melakukan refresh berkala atau Finance App menambahkan endpoint ringan `/categories` (opsional) atau observer untuk menyentuh `updated_at` pada MoU terkait saat rename kategori (perlu persetujuan sebelum implementasi).
4. **Catatan tentang `mous.cost_list_mous`:**
   - Terdapat 17 baris `cost_list_mous` dengan `updated_at > mous.updated_at`, namun tidak berdampak pada Daily Report karena `cost_list_mous` (data nominal biaya) **tidak diekspos**.
5. **Catatan `include_deleted`:**
   - Terdapat **14 klien** dan **484 MoU** berstatus soft-deleted. Parameter `include_deleted=true` wajib memakai `withTrashed()` agar konsumen dapat mengarsipkan mirror lokal tanpa kehilangan riwayat penugasan.
   - **Anomali relasi:** Ditemukan **1 MoU aktif** yang masih merujuk ke `client_id` yang sudah di-soft-delete.

---

## 7. Ringkasan Kesiapan untuk Implementasi

- **Status:** **Siap dilanjutkan ke Phase 1 setelah persetujuan Product Owner / stakeholder**, dengan catatan penyelarasan kecil pada kontrak JSON & mekanisme kredensial (lihat `API_IMPLEMENTATION_PLAN.md` dan `INTEGRATION_SECURITY_REVIEW.md`).
- **Perubahan skema database diperlukan?** **Tidak wajib untuk MVP.** Disarankan mempertimbangkan penambahan composite index `(updated_at, id)` pada `clients` dan `mous` jika volume membesar di masa depan (opsional, belum mendesak untuk <2.000 baris).
