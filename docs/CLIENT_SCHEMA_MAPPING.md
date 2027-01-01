# Client Schema Mapping — Phase 0

**Tabel Sumber:** `clients`  
**Model:** `App\Models\Client` ([Client.php](../app/Models/Client.php))  
**Migration Terkait:**
- `database/migrations/2025_04_18_155412_create_clients_table.php`
- `database/migrations/2026_12_09_104330_add_case_reporting_to_clients_table.php`

**Total Baris Live DB (saat audit):** 491 baris (477 aktif, 14 soft-deleted).  
**Catatan Privasi:** Tidak ada nilai NPWP atau PII klien yang dibaca atau dicantumkan dalam dokumen ini.

---

## 1. Pemetaan Kolom Lengkap `clients`

| Kolom Live DB | Tipe Live DB | Nullable | Key / Index | Default Live DB | Di `$fillable` Model? | Status API Daily Report | Catatan / Drift |
|---|---|---|---|---|---|---|---|
| `id` | `bigint(20) unsigned` | NO | **PRIMARY** (auto_increment) | `NULL` | — | **EXPOSE** | **Identitas eksternal utama (immutable).** Jangan gunakan `code` atau `company_name` sebagai PK. |
| `code` | `varchar(255)` | NO | **UNIQUE** (`clients_code_unique`) | `NULL` | Ya | **EXPOSE** | Unik di DB, namun di Filament memiliki aksi `regenerateCode` sehingga **bisa berubah** → bukan identitas permanen. Format otomatis: `PT-001` (`type=pt`) atau `AO-001` (`type=kkp`). |
| `company_name` | `varchar(255)` | NO | **UNIQUE** (`clients_company_name_unique`) | `NULL` | Ya | **EXPOSE** | Nama badan/klien (bisa diedit). |
| `address` | `varchar(255)` | YES | — | `NULL` | Ya | **EXPOSE** | Alamat perusahaan/klien. |
| `email` | `varchar(255)` | YES | — | `NULL` | **Tidak** | **EXPOSE** | Ada di DB & allowlist spesifikasi. Saat audit, `0` dari 491 baris terisi (seluruhnya `NULL`/kosong) dan tidak ada inputnya di Filament `ClientResource`. |
| `phone` | `varchar(255)` | YES | — | `NULL` | Ya | **EXPOSE** | Label UI: "No WA Contact Person". |
| `owner_name` | `varchar(255)` | YES | — | `NULL` | Ya | **EXPOSE** | Nama pimpinan. |
| `owner_role` | `varchar(255)` | YES | — | `NULL` | Ya | **EXPOSE** | Jabatan pimpinan. |
| `contact_person` | `varchar(255)` | YES | — | `NULL` | Ya | **EXPOSE** | Kontak person. |
| **`npwp`** | `varchar(255)` | YES | — | `NULL` | Ya | **DILARANG / EXCLUDE** | **489 dari 491 baris berisi data NPWP aktif (99,6%).** Wajib **tidak pernah** masuk `SELECT` query, resource JSON, search filter, maupun log API integrasi. |
| `jenis_wp` | `enum('perseorangan','badan')` | YES | — | `'perseorangan'` | Ya | **EXPOSE** | Drift: migration `NOT NULL`, live DB `NULL`. Distribusi: `perseorangan`=233, `badan`=258. |
| `grade` | `varchar(255)` | YES | — | `NULL` | Ya | **EXPOSE** | Free-form string; data historis mengandung nilai di luar `Client::GRADES` (lihat §3). |
| `pph_25_reporting` | `tinyint(1)` | NO | — | `'0'` | Ya | **EXPOSE** | Flag rekonsiliasi. Aktif `true`: 152 klien. |
| `pph_23_reporting` | `tinyint(1)` | NO | — | `'0'` | Ya | **EXPOSE** | Flag rekonsiliasi. Aktif `true`: 58 klien. |
| `pph_21_reporting` | `tinyint(1)` | NO | — | `'0'` | Ya | **EXPOSE** | Flag rekonsiliasi. Aktif `true`: 168 klien. |
| `pph_4_reporting` | `tinyint(1)` | NO | — | `'0'` | Ya | **EXPOSE** | PPh Final Unifikasi Reporting. Aktif `true`: 102 klien. |
| `pph_final_omset_reporting` | `tinyint(1)` | NO | — | `'0'` | Ya | **EXPOSE** | PPh Final Omset Reporting. |
| `pph_final_lainnya_reporting` | `tinyint(1)` | NO | — | `'0'` | Ya | **EXPOSE** | PPh Final Lainnya Reporting. |
| `pph_22_reporting` | `tinyint(1)` | NO | — | `'0'` | Ya | **EXPOSE** | PPh Pasal 22 Reporting. |
| `ppn_reporting` | `tinyint(1)` | NO | — | `'0'` | Ya | **EXPOSE** | Flag rekonsiliasi. Aktif `true`: 71 klien. |
| `spt_reporting` | `tinyint(1)` | NO | — | `'0'` | Ya | **EXPOSE** | Flag rekonsiliasi. Aktif `true`: 451 klien. |
| `case_reporting` | `tinyint(1)` | NO | — | `'0'` | Ya | **EXPOSE** | Kolom baru (Dec 2026). Aktif `true`: 0 klien. **Belum ada di `ClientResource` API lama.** |
| `status` | `enum('active','inactive','pending','batal')` | NO | — | `'active'` | Ya | **EXPOSE** | **Drift:** migration hanya `active,inactive,batal` default `'batal'`. Kembalikan raw status verbatim. |
| `type` | `enum('pt','kkp')` | NO | — | `'pt'` | Ya | **EXPOSE** | Distribusi: `pt`=151, `kkp`=340. |
| `deleted_at` | `timestamp` | YES | — | `NULL` | — | **EXPOSE** | Soft delete marker (14 baris terhapus). Format ISO 8601 `+07:00` atau `null`. |
| `created_at` | `timestamp` | YES | — | `NULL` | — | **EXPOSE** | 0 nilai `NULL`. Format ISO 8601 `+07:00`. |
| `updated_at` | `timestamp` | YES | — | `NULL` | — | **EXPOSE** | 0 nilai `NULL`. Format ISO 8601 `+07:00`. |

---

## 2. Explicit Field Allowlist (23 Field — Tanpa `npwp`)

Query Eloquent pada API integrasi **wajib** memakai `select([...])` eksplisit sehingga kolom `npwp` bahkan tidak ditarik dari database ke memori PHP:

```php
[
    'id',
    'code',
    'company_name',
    'address',
    'email',
    'phone',
    'owner_name',
    'owner_role',
    'contact_person',
    'jenis_wp',
    'grade',
    'pph_25_reporting',
    'pph_23_reporting',
    'pph_21_reporting',
    'pph_4_reporting',
    'pph_final_omset_reporting',
    'pph_final_lainnya_reporting',
    'pph_22_reporting',
    'ppn_reporting',
    'spt_reporting',
    'case_reporting',
    'status',
    'type',
    'deleted_at',
    'created_at',
    'updated_at',
]
```

> **Tipe data flag reporting:** `App\Models\Client` saat ini tidak memiliki `$casts` untuk kolom `*_reporting`. Di MariaDB kolom tersebut bertipe `tinyint(1)`, sehingga Eloquent mengembalikan integer `0` atau `1` — **sesuai** dengan contoh JSON pada spesifikasi v2.4 (`"spt_reporting": 1`). Pada API Resource baru, lakukan cast eksplisit `(int) $this->...` agar konsisten di semua driver DB (termasuk SQLite saat testing). Jika tim Daily Report lebih memilih boolean `true`/`false`, konfirmasi sebelum implementasi Phase 1.

---

## 3. Distribusi Nilai Enum & Kualitas Data (Tanpa PII)

### `status`
| Nilai Raw | Aktif | Soft-Deleted | Total | Catatan |
|---|---:|---:|---:|---|
| `active` | 398 | 11 | 409 | Klien aktif |
| `inactive` | 55 | 1 | 56 | Klien tidak aktif |
| `pending` | 11 | 2 | 13 | Tidak ada di migration lama, tetapi ada di DB live & Filament UI |
| `batal` | 13 | 0 | 13 | Klien batal (ada di form & infolist Filament, namun tidak ada di SelectFilter table `ClientResource.php:304`) |
| **Total** | **477** | **14** | **491** | |

### `grade`
- `Client::GRADES` hanya mendefinisikan: `E1, E2, E3, D, C, B1, B2, A1, A2, A3, A4`.
- Data aktual di live DB mengandung variasi historis: `null` (88), `""` (3), `A` (4), `A1` (1), `A2` (1), `A3` (2), `B` (14), `B1` (10), `B2` (6), `C` (19), `C1` (16), `C2` (9), `D` (71), `D1` (38), `D2` (16), `E` (24), `E1` (36), `E2` (18), `E3` (2), `F` (12), `G` (8), `H` (87), `I` (6).
- **Implikasi:** API harus mengekspos `grade` sebagai raw nullable string tanpa validasi enum ketat.

### `jenis_wp` dan `type`
- `jenis_wp`: `perseorangan` (233), `badan` (258).
- `type`: `pt` (151), `kkp` (340).

### `code` dan `id`
- `clients.id`: Auto-increment `bigint unsigned`, tidak pernah diubah aplikasi. **Wajib dipakai sebagai identitas eksternal (`source_client_id`).**
- `clients.code`: Unik di DB (`UNIQUE INDEX`), namun dapat di-regenerate di Filament (`ClientResource.php:38-73`), sehingga hanya dipakai sebagai label/atribut tampilan.

---

## 4. Relasi Model `Client`

| Relasi Eloquent | Target | Jenis | Diekspos di API Daily Report? | Alasan |
|---|---|---|---|---|
| `mous()` | `App\Models\MoU` | `hasMany` (`mous.client_id`) | Ya, melalui endpoint terpisah `/mou-records` | Menjaga payload ringan, pagination independen, dan incremental sync per resource. |
| `staff()` | `App\Models\Staff` | `belongsToMany` (`client_staff`) | **TIDAK** | Penugasan karyawan (multiple SR/JR) dikelola sepenuhnya oleh Daily Report. Selain itu tabel `staff` mengandung data sensitif HR (mis. `no_ktp`). |
| `caseProjects()` | `App\Models\CaseProject` | `hasMany` (`case_projects.client_id`) | **TIDAK (di luar MVP)** | Tidak termasuk kontrak MVP v2.4. Perlu persetujuan terpisah jika suatu saat dibutuhkan. |

### Catatan Accessor `mou_service_types` (`Client.php:91-125`)
`Client::getMouServiceTypesAttribute()` menghitung ringkasan `['Bulanan', 'Tahunan', 'Kasus']` secara dinamis berdasarkan MoU `approved` tahun berjalan dan `caseProjects`. Sesuai spesifikasi v2.4:
- **Jangan** mengganti data mentah MoU dengan accessor ini.
- Ringkasan layanan di UI Daily Report diturunkan dari data `/mou-records` lokal (dan pemetaan kategori eksplisit di Daily Report).
