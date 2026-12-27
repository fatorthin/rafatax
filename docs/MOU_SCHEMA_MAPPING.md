# MoU & Category Schema Mapping — Phase 0

**Tabel Sumber Utama:** `mous`, `category_mous`  
**Model Terkait:**
- `App\Models\MoU` ([MoU.php](../app/Models/MoU.php))
- `App\Models\CategoryMou` ([CategoryMou.php](../app/Models/CategoryMou.php))
- `App\Models\CostListMou` ([CostListMou.php](../app/Models/CostListMou.php)) — **DIKECUALIKAN (data keuangan)**
- `App\Models\ChecklistMou` ([ChecklistMou.php](../app/Models/ChecklistMou.php)) — **DIKECUALIKAN (jadwal penagihan/invoice)**
- `App\Models\MouTemplate` ([MouTemplate.php](../app/Models/MouTemplate.php)) — **DIKECUALIKAN (template dokumen)**

**Total Baris Live DB (saat audit):**
- `mous`: **1.642** baris (1.158 aktif, 484 soft-deleted)
- `category_mous`: **14** baris (14 aktif, 0 soft-deleted)

---

## 1. Jawaban Arsitektural: Struktur Tabel `mous`

Berdasarkan pemeriksaan migration, model, relasi, Filament UI (`MouResource`, `ClientDetail`, `ListCostMou`), dan struktur live DB:

1. **`mous` adalah FLAT RECORD per perikatan layanan (BUKAN tabel header+child layanan).**
   - Setiap baris `mous` langsung mengikat:
     - `id` (primary key record layanan)
     - `client_id` → `clients.id`
     - `category_mou_id` → `category_mous.id`
     - `mou_number` (nomor dokumen MoU)
     - `tahun_pajak`
     - `status` & `approved_date`
   - **Implikasi API:** Sesuai spesifikasi v2.4 §3.2, ekspos setiap baris `mous` sebagai satu record mandiri pada `/mou-records`. **Jangan membuat `parent_id` fiktif**, dan **jangan menggabungkan** baris berdasarkan `mou_number`, `category_mou_id`, atau `tahun_pajak`.
2. **Apa fungsi `cost_list_mous` (1.702 baris)?**
   - Tabel rincian **biaya/nominal tagihan** per MoU yang terhubung ke `coa` (Chart of Accounts) dengan kolom `amount`, `quantity`, `satuan_quantity`, `total_amount`.
   - **TIDAK BOLEH diekspos** melalui API integrasi Daily Report (mengandung nominal billing/keuangan).
3. **Apa fungsi `checklist_mous` (7.690 baris)?**
   - Tabel jadwal **penagihan/invoice** per MoU (`invoice_id`, `checklist_date`, `status`: `pending|completed|overdue|canceled`).
   - **TIDAK BOLEH diekspos** karena merupakan proses billing internal keuangan, bukan penugasan kerja pajak.
4. **Kardinalitas `clients` ↔ `mous`:**
   - Relasi `1 : N` (`mous.client_id` → `clients.id`, FK constraint aktif di DB).
   - 424 klien memiliki lebih dari 1 MoU (maksimum **22 MoU** untuk 1 klien).
   - 54 kombinasi `(client_id, tahun_pajak)` aktif memiliki lebih dari 1 MoU pada tahun pajak yang sama (mis. Bulanan + SPT + SP2DK).
   - 0 orphan `client_id`, 0 orphan `category_mou_id`.
   - **1 MoU aktif merujuk ke `client_id` yang sudah di-soft-delete.** Consumer Daily Report harus menangani kasus ini tanpa error fatal.

---

## 2. Pemetaan Kolom Lengkap `mous`

| Kolom Live DB | Tipe Live DB | Nullable | Key / FK | Status API Daily Report | Alasan / Catatan |
|---|---|---|---|---|---|
| `id` | `bigint(20) unsigned` | NO | **PRIMARY** | **EXPOSE** | **Identitas eksternal utama (`source_record_id`).** Catatan: terdapat index duplikat non-unique bernama `id` di live DB (tidak mengganggu query, tapi menunjukkan perubahan manual). |
| `client_id` | `bigint(20) unsigned` | NO | FK → `clients.id` | **EXPOSE** | Relasi ke klien. 0 orphan. |
| `mou_number` | `varchar(255)` | NO | **Tidak UNIQUE di live DB** | **EXPOSE** | Format otomatis `NNN/PT\|KKP/KODE/ROMAWI/YYYY` (`MouResource::generateMouNumber`). 18 duplikat lintas active+soft-deleted, 0 duplikat pada active. **Bukan identitas permanen.** |
| `category_mou_id` | `bigint(20) unsigned` | NO | FK → `category_mous.id` | **EXPOSE** (via objek `category_mou: {id, name}`) | Relasi ke jenis layanan. 0 orphan, 0 kategori soft-deleted. |
| `tahun_pajak` | `year(4)` | YES | — | **EXPOSE** | Integer 4 digit atau `null`. Semua 1.158 MoU aktif memiliki nilai; 379 dari 484 MoU soft-deleted bernilai `NULL`. |
| `approved_date` | `datetime` | YES | — | **EXPOSE** | Tidak ada di migration awal, ada di live DB. Format rekomendasi: `Y-m-d` (sesuai contoh spec `"2025-12-31"` karena di Filament berupa `DatePicker`). Lihat §5 untuk anomali. |
| `status` | `enum('approved','unapproved','cancel')` | NO | — | **EXPOSE (raw)** | Drift: migration hanya `approved,unapproved`. Kembalikan verbatim. |
| `created_at` | `timestamp` | YES | — | **EXPOSE** | 0 nilai `NULL`. Format ISO 8601 `+07:00`. |
| `updated_at` | `timestamp` | YES | — | **EXPOSE** | 0 nilai `NULL`. Format ISO 8601 `+07:00`. |
| `deleted_at` | `timestamp` | YES | — | **EXPOSE** | 484 baris soft-deleted. Format ISO 8601 `+07:00` atau `null`. |
| `type` | `enum('pt','kkp')` | NO | — | Opsional (pertimbangkan saat review) | Entitas penerbit MoU (`pt`=527, `kkp`=1.115). Tidak mengandung data sensitif. |
| `start_date` | `date` | NO | — | Opsional (pertimbangkan saat review) | Tanggal awal pengerjaan (0 nilai `NULL`). |
| `end_date` | `date` | NO | — | Opsional (pertimbangkan saat review) | Tanggal akhir pengerjaan (0 nilai `NULL`). |
| `description` | `varchar(255)` | NO | — | Opsional (evaluasi isi sebelum expose) | Deskripsi perikatan; pastikan tidak memuat informasi nominal/biaya sebelum dimasukkan allowlist. |
| `mou_piutang_lama` | `tinyint(4)` | YES | — | **Perlu Keputusan PO** (lihat §6) | 141 MoU aktif memiliki flag `1` (piutang lama historis). Saat ini **disembunyikan** dari `MouResource` utama dan dipindah ke `MouPiutangLamaResource`. |
| `mou_template_id` | `bigint(20) unsigned` | YES | FK → `mou_templates.id` | **EXCLUDE** | Internal template generator PDF. |
| `has_custom_builder` | `tinyint(1)` | NO | — | **EXCLUDE** | Internal PDF builder (0 baris aktif). |
| `custom_sections` | `longtext` (JSON) | YES | — | **EXCLUDE** | Berisi teks klausul/HTML kontrak lengkap. |
| `percentage_restitution` | `double` | YES | — | **EXCLUDE** | **Data keuangan / fee.** |
| `link_mou` | `text` | YES | — | **EXCLUDE** | Link dokumen kontrak eksternal (potensi ekspos dokumen/NPWP di dalam file PDF). |
| `tanggal_tagih_awal` | `timestamp` | YES | — | **EXCLUDE** | Internal jadwal penagihan/billing. |
| `tanggal_tagih_akhir` | `timestamp` | YES | — | **EXCLUDE** | Internal jadwal penagihan/billing. |
| `is_send_mou` | `tinyint(4)` | YES | — | **EXCLUDE** | Status administratif pengiriman WhatsApp/billing. |
| `send_mou_date` | `datetime` | YES | — | **EXCLUDE** | Tanggal kirim dokumen. |
| `discount_amount` | `double` | YES | — | **EXCLUDE** | **Nominal keuangan / billing.** |
| `tgl_discount` | `datetime` | YES | — | **EXCLUDE** | Data transaksi diskon. |
| `cancel_mou_amount` | `double` | YES | — | **EXCLUDE** | **Nominal keuangan / billing.** |
| `tgl_cancel_mou` | `datetime` | YES | — | **EXCLUDE** | Tanggal pembatalan finansial. |
| `is_make_case_project` | `tinyint(4)` | YES | — | **EXCLUDE** | Workflow internal bonus payroll/case project. |
| `case_project_id` | `bigint(20)` | YES | (tanpa FK) | **EXCLUDE** | Legacy reverse pointer (0 dari 1.642 baris terisi). Relasi aktual ada di `case_projects.mou_id`. |

---

## 3. Pemetaan Tabel `category_mous`

| Kolom Live DB | Tipe | Status API | Catatan |
|---|---|---|---|
| `id` | `bigint(20) unsigned` (PK) | **EXPOSE** (di `category_mou.id`) | ID stabil kategori layanan. |
| `name` | `varchar(255)` | **EXPOSE** (di `category_mou.name`) | Ekspos **verbatim** (tidak diubah/dikelompokkan di sisi Finance App). |
| `format_mou_pt` | `varchar(255)` nullable | **EXCLUDE** | Template penomoran internal PT. |
| `format_mou_kkp` | `varchar(255)` nullable | **EXCLUDE** | Template penomoran internal KKP. |
| `created_at` / `updated_at` / `deleted_at` | `timestamp` nullable | **EXCLUDE** (atau hanya jika `/categories` ditambahkan) | 0 kategori terhapus saat audit. |

### Daftar Lengkap 14 Kategori Layanan Live DB

| `id` | `name` (verbatim) | Kode di `MouResource::generateMouNumber` | Catatan Pemetaan Tampilan di Daily Report |
|---:|---|---|---|
| 1 | `SPT Perusahaan` | `TH` | Dikelola oleh Daily Report (mis. keluarga `Tahunan`) |
| 2 | `SPT Perorangan` | `TH` | Dikelola oleh Daily Report (mis. keluarga `Tahunan`) |
| 3 | `Bulanan Perusahaan` | `BTH` | Dikelola oleh Daily Report (mis. keluarga `Bulanan`) |
| 4 | `Bulanan Perorangan` | `BTH` | Dikelola oleh Daily Report (mis. keluarga `Bulanan`) |
| 5 | `SP2DK` | `SP` | Dikelola oleh Daily Report (mis. keluarga `Kasus`) |
| 6 | `Pembetulan` | `PBT` | Dikelola oleh Daily Report (mis. keluarga `Kasus`) |
| 7 | `Pemeriksaan` | `PMK` | Dikelola oleh Daily Report (mis. keluarga `Kasus`) |
| 8 | `Restitusi` | `RS` | Dikelola oleh Daily Report (mis. keluarga `Kasus`) |
| 9 | `Keberatan` | `KB` | Dikelola oleh Daily Report (mis. keluarga `Kasus`) |
| 10 | `Konsultasi` | `KS` | Dikelola oleh Daily Report (mis. keluarga `Kasus`) |
| 11 | `Pembukuan` | `PBK` | Tidak masuk pengelompokan `Client::getMouServiceTypesAttribute()` — perlu pemetaan eksplisit di Daily Report |
| 12 | `Pelatihan` | `PL` | Tidak masuk pengelompokan `Client::getMouServiceTypesAttribute()` — perlu pemetaan eksplisit di Daily Report |
| 13 | `Lainnya` | `LN` | Tidak masuk pengelompokan `Client::getMouServiceTypesAttribute()` — perlu pemetaan eksplisit di Daily Report |
| 14 | `Supervisi Laporan Keuangan` | fallback `LN` | Kategori baru — **belum** ada di `match` penomoran maupun helper `Client.php`. Perlu pemetaan eksplisit di Daily Report |

---

## 4. Definisi Status MoU (Live DB & Kode)

| Nilai Raw `mous.status` | Aktif (Regular) | Aktif (`piutang_lama=1`) | Soft-Deleted | Total | Makna di Aplikasi Sumber |
|---|---:|---:|---:|---:|---|
| `approved` | 931 | 136 | 83 | 1.150 | MoU disetujui (default filter di `MouResource`) |
| `unapproved` | 19 | 5 | 400 | 424 | MoU belum disetujui (default saat buat baru) |
| `cancel` | 67 | 0 | 1 | 68 | MoU dibatalkan (ada di `MouResource`, tidak ada di `MouPiutangLamaResource` & migration) |
| **Total** | **1.017** | **141** | **484** | **1.642** | |

### Distribusi `tahun_pajak` pada MoU Aktif (1.158 baris)
`2015`: 1 | `2019`: 7 | `2020`: 13 | `2021`: 38 | `2022`: 68 | `2023`: 74 | `2024`: 67 | `2025`: 463 | `2026`: 427 | `NULL`: 0.

---

## 5. Anomali Data yang Harus Diantisipasi Consumer

1. **58 MoU `approved` memiliki `approved_date = NULL`.**
   - Jangan mewajibkan `approved_date` non-null pada kontrak konsumen; terima `null`.
2. **27 MoU non-`approved` (`unapproved`/`cancel`) memiliki `approved_date` tidak `NULL`.**
   - Eligibility penugasan di Daily Report **wajib** berdasarkan pemetaan eksplisit `status`, bukan keberadaan `approved_date`.
3. **379 MoU soft-deleted memiliki `tahun_pajak = NULL`.**
   - Saat `include_deleted=true`, konsumen wajib mengizinkan `tahun_pajak: null`.
4. **1 MoU aktif merujuk ke klien yang sudah soft-deleted.**
   - Sinkronisasi `clients` sebaiknya mengikutsertakan `include_deleted=true` agar mirror lokal memiliki referensi klien tersebut (berstatus archived/soft-deleted) sehingga foreign key di Daily Report tidak gagal.
5. **18 duplikat `mou_number` di seluruh tabel (0 duplikat pada baris aktif).**
   - Terjadi akibat penghapusan lunak (soft delete) lalu pembuatan ulang nomor MoU. **Wajib** upsert berdasarkan `mous.id`, bukan `mou_number`.
6. **Perubahan nama `category_mous.name` tidak memperbarui `mous.updated_at`.**
   - Perlu strategi sinkronisasi kategori (endpoint `/categories` opsional atau observer/job untuk touch `mous.updated_at`).

---

## 6. Keputusan Terbuka untuk Product Owner

Sebelum Phase 1 dimulai, mohon konfirmasi 3 hal:
1. **`mou_piutang_lama = 1` (141 MoU aktif):** Apakah record MoU piutang lama historis ini **harus diikutsertakan** di `/mou-records` (dengan atau tanpa flag `mou_piutang_lama`), atau **dikecualikan** seperti halaman `Daftar MoU` utama?
2. **Field tambahan opsional non-finansial:** Apakah Daily Report memerlukan `start_date`, `end_date`, `type` (`pt`/`kkp`) pada response `/mou-records`? (Disarankan ditambahkan jika dibutuhkan filter periode/entitas; `description` perlu dikonfirmasi bersih dari nominal.)
3. **Status `mous.status` pada `include_deleted=false`:** Apakah `/mou-records` mengembalikan **semua status** (`approved`, `unapproved`, `cancel`) agar Daily Report sendiri yang melakukan pemetaan & non-aktifkan assignment saat status berubah menjadi `cancel`? *(Rekomendasi arsitektur: YA, kembalikan semua status — jangan difilter hanya `approved` di sumber agar perubahan `approved -> cancel` terdeteksi saat sync!)*
