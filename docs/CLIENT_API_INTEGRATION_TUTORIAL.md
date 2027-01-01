# Tutorial Integrasi API Data Klien (Read-Only)

Panduan praktis untuk menghubungkan aplikasi lain (seperti **Daily Report Konsultan Pajak**) ke API data klien milik aplikasi Keuangan Rafatax.

> **Penting:** Gunakan API integrasi terversi (`/api/integrations/daily-report/v1`), **bukan** API CRUD lama (`/api/clients`). API integrasi bersifat **read-only**, tidak mengekspos `npwp`, dan tidak mengekspos data keuangan maupun dokumen perpajakan.

---

## 1. Base URL & Daftar Endpoint

**Base URL:**
- **Lokal (contoh `php artisan serve`):** `http://127.0.0.1:8000/api/integrations/daily-report/v1`
- **Produksi:** `https://<domain-aplikasi-keuangan>/api/integrations/daily-report/v1` *(wajib HTTPS)*

| Method | Endpoint | Fungsi |
|---|---|---|
| `GET` | `/health` | Mengecek ketersediaan API & koneksi database (minimal, tanpa info sensitif) |
| `GET` | `/clients` | Mengambil daftar klien (mendukung pagination cursor & incremental sync) |
| `GET` | `/clients/{clientId}` | Mengambil detail 1 klien berdasarkan `clients.id` |
| `GET` | `/mou-records` | *(Bonus integrasi)* Mengambil daftar MoU `approved` non-piutang lama |
| `GET` | `/mou-records/{recordId}` | *(Bonus integrasi)* Mengambil detail 1 MoU |

Semua HTTP method tulis (`POST`, `PUT`, `PATCH`, `DELETE`) ditolak dengan status `405 Method Not Allowed`.

---

## 2. Autentikasi & Konfigurasi Environment

### 2.1 Di Aplikasi Keuangan (Penyedia Data)

Generate token acak minimal 32 byte (64 karakter hex):

```bash
php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
```

Isi di `.env` aplikasi Keuangan:

```env
DAILY_REPORT_API_TOKEN=PASTE_TOKEN_64_HEX_DI_SINI
DAILY_REPORT_API_PREVIOUS_TOKEN=
DAILY_REPORT_ALLOWED_IPS=
DAILY_REPORT_RATE_LIMIT=60
DAILY_REPORT_REQUIRE_HTTPS=true
```

*(Untuk testing lokal via HTTP, gunakan `DAILY_REPORT_REQUIRE_HTTPS=false`. Setelah mengubah `.env`, jalankan `php artisan config:clear`.)*

### 2.2 Di Aplikasi Konsumen (Aplikasi Lain yang Anda Buat)

Simpan URL dan token di `.env` aplikasi konsumen — **jangan** di-hardcode di kode sumber dan **jangan** dipanggil langsung dari browser/frontend:

```env
FINANCE_API_BASE_URL=https://keu.rafatax.id/api/integrations/daily-report/v1
FINANCE_API_TOKEN=TOKEN_YANG_SAMA_DENGAN_APLIKASI_KEUANGAN
FINANCE_API_TIMEOUT=15
```

### 2.3 Header Wajib Setiap Request

```http
Authorization: Bearer <FINANCE_API_TOKEN>
Accept: application/json
```

> **Rotasi token tanpa downtime:** Saat ingin mengganti token, pindahkan token lama ke `DAILY_REPORT_API_PREVIOUS_TOKEN` di aplikasi Keuangan, isi token baru ke `DAILY_REPORT_API_TOKEN`, update token di aplikasi konsumen, lalu kosongkan `DAILY_REPORT_API_PREVIOUS_TOKEN` setelah verifikasi selesai.

---

## 3. Query Parameters (`GET /clients`)

| Parameter | Tipe | Default | Wajib? | Keterangan |
|---|---|---|---|---|
| `per_page` | integer | `100` | Tidak | Jumlah data per halaman (`1` s.d. `250`) |
| `cursor` | string | `null` | Tidak | Token opaque dari `meta.next_cursor` halaman sebelumnya (bertanda tangan HMAC) |
| `updated_since` | string (ISO 8601) | `null` | Tidak | **Wajib menyertakan timezone** (`Z` atau `+07:00`). Semantik **inklusif (`>=`)** |
| `include_deleted` | boolean | `false` | Tidak | Terima `true`, `false`, `1`, atau `0`. Jika `true`, klien yang sudah di-soft-delete ikut dikembalikan dengan `deleted_at` terisi |

Untuk `GET /clients/{clientId}`, parameter yang didukung adalah `include_deleted` (`true`/`false`/`1`/`0`).

> **Catatan URL encoding:** Jika memakai offset `+07:00` pada query string, encode tanda `+` menjadi `%2B` (mis. `2026-01-01T00:00:00%2B07:00`), atau gunakan format UTC `Z` (mis. `2026-01-01T00:00:00Z`).

---

## 4. Format Response JSON

### 4.1 Daftar Klien (`GET /clients`)

```json
{
  "data": [
    {
      "id": 1,
      "code": "AO-001",
      "company_name": "CONTOH KLIEN PT",
      "address": "Jl. Contoh No. 1, Indonesia",
      "email": null,
      "phone": "+62 800-0000-0000",
      "owner_name": "Nama Pemilik Contoh",
      "owner_role": "OWNER",
      "contact_person": "Kontak Contoh",
      "jenis_wp": "perseorangan",
      "grade": "H",
      "pph_25_reporting": false,
      "pph_23_reporting": false,
      "pph_21_reporting": false,
      "pph_4_reporting": false,
      "pph_final_omset_reporting": false,
      "pph_final_lainnya_reporting": false,
      "pph_22_reporting": false,
      "ppn_reporting": false,
      "spt_reporting": true,
      "case_reporting": false,
      "status": "active",
      "type": "kkp",
      "deleted_at": null,
      "created_at": "2025-11-12T10:52:38+07:00",
      "updated_at": "2026-03-13T04:53:36+07:00"
    }
  ],
  "meta": {
    "per_page": 100,
    "next_cursor": "eyJyIjoiY2xpZW50cyIs...",
    "has_more": true,
    "server_time": "2026-12-27T20:30:00+07:00"
  }
}
```

### 4.2 Detail Satu Klien (`GET /clients/{clientId}`)

```json
{
  "data": {
    "id": 1,
    "code": "AO-001",
    "company_name": "CONTOH KLIEN PT",
    "status": "active",
    "type": "kkp",
    "...": "23 field allowlist yang sama (tanpa npwp)"
  },
  "meta": {
    "server_time": "2026-12-27T20:30:00+07:00"
  }
}
```

### 4.3 Catatan Penting Nilai Field
- **`id`:** Identitas utama permanen (`source_client_id`). Gunakan ini untuk *upsert*, **jangan** gunakan `code` atau `company_name` karena keduanya dapat diubah di aplikasi Keuangan.
- **`npwp`:** **Tidak pernah dikirim** oleh API ini.
- **`pph_*_reporting`, `ppn_reporting`, `spt_reporting`, `case_reporting`:** Selalu bertipe boolean (`true`/`false`).
- **`status`:** Nilai raw dari database: `active`, `inactive`, `pending`, atau `batal`.
- **`jenis_wp`:** `perseorangan`, `badan`, atau `null`.
- **`type`:** `pt` atau `kkp`.
- **`grade`:** String bebas nullable (bisa berisi `null`, `""`, `A`, `A1`..`A3`, `B`..`I`, dll.) — jangan dipaksa validasi enum ketat di konsumen.
- **`deleted_at`, `created_at`, `updated_at`:** ISO 8601 dengan offset `+07:00` (`Asia/Jakarta`).

---

## 5. Contoh Kode Integrasi

### 5.1 Contoh Laravel (Server-to-Server)

Tambahkan konfigurasi di `config/services.php` aplikasi konsumen:

```php
'finance_api' => [
    'base_url' => rtrim((string) env('FINANCE_API_BASE_URL'), '/'),
    'token' => env('FINANCE_API_TOKEN'),
    'timeout' => (int) env('FINANCE_API_TIMEOUT', 15),
],
```

Buat service class `app/Services/FinanceClientSyncService.php`:

```php
<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class FinanceClientSyncService
{
    private const ALLOWED_FIELDS = [
        'id', 'code', 'company_name', 'address', 'email', 'phone',
        'owner_name', 'owner_role', 'contact_person', 'jenis_wp', 'grade',
        'pph_25_reporting', 'pph_23_reporting', 'pph_21_reporting',
        'pph_4_reporting', 'pph_final_omset_reporting',
        'pph_final_lainnya_reporting', 'pph_22_reporting', 'ppn_reporting',
        'spt_reporting', 'case_reporting',
        'status', 'type', 'deleted_at', 'created_at', 'updated_at',
    ];

    public function fetchAllClients(?CarbonImmutable $updatedSince = null, bool $includeDeleted = true): array
    {
        $baseUrl = config('services.finance_api.base_url');
        $token = config('services.finance_api.token');
        $timeout = config('services.finance_api.timeout', 15);

        $all = [];
        $cursor = null;
        $serverTime = null;

        do {
            $query = [
                'per_page' => 250,
                'include_deleted' => $includeDeleted ? 'true' : 'false',
            ];

            if ($updatedSince !== null) {
                // Format UTC ISO 8601 agar aman di query string
                $query['updated_since'] = $updatedSince->utc()->format('Y-m-d\TH:i:s\Z');
            }

            if ($cursor !== null) {
                $query['cursor'] = $cursor;
            }

            $response = Http::baseUrl($baseUrl)
                ->withToken($token)
                ->acceptJson()
                ->timeout($timeout)
                ->retry(3, 500, function (\Throwable $e) {
                    // Retry hanya untuk error jaringan / 429 / 5xx
                    return $e instanceof RequestException
                        && in_array($e->response->status(), [429, 500, 502, 503, 504], true);
                })
                ->get('/clients', $query)
                ->throw();

            $json = $response->json();

            foreach ($json['data'] ?? [] as $row) {
                // Defense-in-depth: buang field di luar allowlist
                $all[] = array_intersect_key($row, array_flip(self::ALLOWED_FIELDS));
            }

            $serverTime = $json['meta']['server_time'] ?? $serverTime;
            $hasMore = (bool) ($json['meta']['has_more'] ?? false);
            $cursor = $json['meta']['next_cursor'] ?? null;
        } while ($hasMore && $cursor !== null);

        return [
            'items' => $all,
            'server_time' => $serverTime,
        ];
    }

    public function fetchClientById(int $clientId, bool $includeDeleted = true): ?array
    {
        $response = Http::baseUrl(config('services.finance_api.base_url'))
            ->withToken(config('services.finance_api.token'))
            ->acceptJson()
            ->timeout(config('services.finance_api.timeout', 15))
            ->get("/clients/{$clientId}", [
                'include_deleted' => $includeDeleted ? 'true' : 'false',
            ]);

        if ($response->status() === 404) {
            return null;
        }

        $response->throw();
        $row = $response->json('data', []);

        return array_intersect_key($row, array_flip(self::ALLOWED_FIELDS));
    }
}
```

### 5.2 Contoh Node.js / JavaScript (`fetch`, Server-Side)

```javascript
const BASE_URL = process.env.FINANCE_API_BASE_URL.replace(/\/$/, "");
const TOKEN = process.env.FINANCE_API_TOKEN;

async function fetchAllClients({ updatedSince = null, includeDeleted = true } = {}) {
  const results = [];
  let cursor = null;
  let serverTime = null;

  do {
    const params = new URLSearchParams({
      per_page: "250",
      include_deleted: String(includeDeleted),
    });

    if (updatedSince) {
      params.set("updated_since", new Date(updatedSince).toISOString());
    }
    if (cursor) {
      params.set("cursor", cursor);
    }

    const res = await fetch(`${BASE_URL}/clients?${params.toString()}`, {
      method: "GET",
      headers: {
        Authorization: `Bearer ${TOKEN}`,
        Accept: "application/json",
      },
    });

    if (!res.ok) {
      throw new Error(`Finance API error HTTP ${res.status}`);
    }

    const json = await res.json();
    results.push(...(json.data ?? []));

    serverTime = json.meta?.server_time ?? serverTime;
    cursor = json.meta?.has_more ? json.meta?.next_cursor : null;
  } while (cursor);

  return { items: results, serverTime };
}
```

### 5.3 Contoh cURL (Linux / macOS / Git Bash / `curl.exe` Windows)

```bash
curl -sS \
  -H "Authorization: Bearer $FINANCE_API_TOKEN" \
  -H "Accept: application/json" \
  "$FINANCE_API_BASE_URL/clients?per_page=10&include_deleted=true"
```

---

## 6. Strategi Sinkronisasi yang Direkomendasikan

1. **Initial Full Sync:**
   - Jalankan `GET /clients?per_page=250&include_deleted=true` sampai `has_more === false`.
   - Lakukan **upsert** ke database lokal berdasarkan `source_client_id = item.id`.
   - Simpan `meta.server_time` dari respons terakhir sebagai *watermark* sinkronisasi berikutnya.
   - *(Jika ikut menyinkronkan MoU, jalankan `/clients` terlebih dahulu sebelum `/mou-records` karena ada MoU aktif yang merujuk ke klien yang sudah di-soft-delete.)*
2. **Incremental Sync:**
   - Kurangi watermark terakhir sebesar **2 menit** (overlap window aman) untuk mengantisipasi perbedaan clock atau transaksi yang commit terlambat.
   - Panggil `GET /clients?updated_since=<watermark_minus_2m>&include_deleted=true`.
   - Karena upsert memakai `id` yang sama, data duplikat akibat overlap window tetap **idempoten** (aman).
3. **Penanganan Soft Delete:**
   - Jika `deleted_at !== null`, tandai record klien di aplikasi lokal sebagai *archived / inactive* — **jangan** melakukan hard-delete agar histori penugasan dan laporan harian tetap utuh.
4. **Catatan Rekonsiliasi MoU (jika ikut digunakan):**
   - Karena `/mou-records` hanya mengembalikan `status = 'approved'` dan non-piutang lama (`mou_piutang_lama = 0/NULL`), lakukan snapshot penuh berkala (mis. 1×/hari) untuk mendeteksi MoU yang berubah menjadi `cancel`/`unapproved` atau ditandai piutang lama.

---

## 7. Daftar Kode Status & Troubleshooting

| Status HTTP | Penyebab Umum | Tindakan |
|---|---|---|
| `200 OK` | Request berhasil | Proses `data` dan simpan `meta.next_cursor` / `meta.server_time` |
| `401 Unauthorized` | Header `Authorization: Bearer ...` kosong atau token salah | Cek kesamaan token di `.env` kedua aplikasi |
| `403 Forbidden` | Request produksi memakai HTTP (bukan HTTPS) atau IP tidak ada di `DAILY_REPORT_ALLOWED_IPS` | Pastikan pakai `https://` dan cek IP outbound server konsumen |
| `404 Not Found` | `clientId` tidak ditemukan (atau soft-deleted saat `include_deleted=false`) | Tambahkan `?include_deleted=true` bila mencari klien terhapus |
| `405 Method Not Allowed` | Memakai method selain `GET` | API ini read-only — hanya gunakan `GET` |
| `422 Unprocessable Entity` | `per_page` di luar `1..250`, `updated_since` tanpa timezone, `include_deleted` bukan boolean, atau `cursor` invalid/terpotong | Periksa pesan `errors` pada body JSON |
| `429 Too Many Requests` | Melebihi batas `DAILY_REPORT_RATE_LIMIT` (default 60 req/menit per IP) | Gunakan `per_page=250`, tambah jeda/exponential backoff |
| `503 Service Unavailable` | `DAILY_REPORT_API_TOKEN` di server Keuangan belum diisi / < 32 karakter, atau DB gangguan | Lengkapi token di `.env` server Keuangan & jalankan `php artisan config:clear` |

---

## 8. Checklist Keamanan Sebelum Go-Live

- [ ] Base URL produksi memakai **HTTPS**.
- [ ] Token acak minimal 32 byte, tidak tersimpan di repository Git.
- [ ] Request hanya dilakukan **server-to-server** (tidak pernah dari JavaScript browser).
- [ ] Aplikasi konsumen memfilter field dengan **allowlist** dan tidak menyimpan/mencatat header `Authorization`.
- [ ] Set `DAILY_REPORT_REQUIRE_HTTPS=true` dan `APP_DEBUG=false` di produksi.
- [ ] *(Opsional)* Isi `DAILY_REPORT_ALLOWED_IPS` jika server konsumen memiliki IP publik statis.
