# Dokumentasi API NORA

Dokumentasi ini menjelaskan endpoint untuk mencari rekening debitur, membaca detail kredit, dan mengambil seluruh agunan rekening.
Katalog endpoint dan waktu respons ada di [Referensi API berbentuk tabel](API_REFERENCE.md).

## URL dokumentasi

```text
http://localhost/bank-api/admin/docs/nora
https://devsso.bkkjateng.co.id/admin/docs/nora
```

Halaman dokumentasi memakai session Control Plane yang sama. User harus memiliki permission `docs.simontok` (permission tersimpan lama agar hak akses yang ada tetap berlaku).

## Sumber data

- Data rekening dan agunan dibaca dari database `db_bank_api`.
- Master cabang dibaca dari database `dpk`, tabel `kode_kantor`.
- Nama tabel database tidak dikirim ke aplikasi pemanggil.

## Header request

Semua endpoint membutuhkan kredensial aplikasi jika `APP_TOKEN_REQUIRED=true`:

```http
App: nora
X-App-Token: <TOKEN_APLIKASI_NORA>
```

Endpoint rekening juga membutuhkan JWT pegawai:

```http
Authorization: Bearer <JWT_HASIL_API_AUTH_LOGIN>
```

Kode aplikasi pada JWT harus sama dengan nilai header `App`.

## Ringkasan endpoint

| Method | Endpoint | Input | Response `data` |
|---|---|---|---|
| GET | `/api/v1/nora/credit-accounts` | `query`, `branch_code`, `limit` | Daftar rekening dan ringkasan kredit. |
| GET | `/api/v1/nora/credit-accounts/{account_id}` | Path `account_id` | Rekening dan jumlah agunan. |
| GET | `/api/v1/nora/credit-accounts/{account_id}/collaterals` | Path `account_id` | Daftar agunan. |
| GET | `/api/v1/nora/branches` | `active` | Daftar cabang. |

## Detail response

### Cari rekening

```http
GET /api/v1/nora/credit-accounts?query={keyword}&branch_code={kode_cabang}&limit=20
```

`query` dapat berisi nomor rekening atau nama nasabah dan minimal 3 karakter. `limit` bernilai 20 secara default dan dibatasi maksimal 50.

| Field `data[]` | Tipe | Keterangan |
|---|---|---|
| `account_id` | string | ID rekening internal API untuk request detail. |
| `account_number` | string | Nomor rekening; nol di depan dipertahankan. |
| `customer_id`, `customer_name` | string | Identitas dan nama nasabah. |
| `marital_status` | string/null | Status pernikahan jika tersedia. |
| `collateral_count` | integer | Jumlah agunan. |
| `plafond` | string/number | Plafond kredit. |
| `status_kredit`, `kolek` | string | Status kredit dan kolektibilitas. |
| `tgl_realisasi`, `tgl_jatuh_tempo` | date | Tanggal realisasi dan jatuh tempo. |
| `branch` | object | `code`, `name`, dan `is_active`. |
| `selectable` | boolean | Penanda apakah item dapat dipilih client. |
| `meta.limit`, `meta.count` | integer | Batas dan jumlah hasil. |

Nomor rekening selalu dikirim sebagai string agar angka nol di depan tetap tersimpan.

### Detail rekening

```http
GET /api/v1/nora/credit-accounts/{account_id}
```

`account_id` harus memakai nilai dari response pencarian. Endpoint ini hanya mengembalikan identitas rekening, jumlah agunan, dan seluruh agunan yang terhubung.

| Field `data` | Tipe | Keterangan |
|---|---|---|
| `account_id` | string | ID rekening internal API. |
| `account_number` | string | Nomor rekening. |
| `collateral_count` | integer | Jumlah semua agunan yang terhubung. |
| `collaterals` | array | Daftar seluruh agunan rekening. |

`collateral_count` dihitung dari seluruh baris `list_agunan` dengan pasangan `kode_cabang` dan `no_rekening` yang sama.

### Daftar agunan

```http
GET /api/v1/nora/credit-accounts/{account_id}/collaterals
```

Endpoint ini mengembalikan seluruh agunan rekening. Jika satu rekening memiliki lima agunan, array `data` berisi lima objek agunan.

| Field `data[]` | Tipe | Keterangan |
|---|---|---|
| `collateral_id`, `collateral_code` | string | ID dan kode agunan. |
| `type_code`, `type_name` | string | Kode dan nama jenis agunan. |
| `description` | string/null | Deskripsi agunan. |
| `legal_reference` | string/null | Referensi dokumen legal. |
| `value` | string/number | Nilai agunan. |
| `account_id` | string | ID rekening internal API. |
| `meta.count` | integer | Jumlah agunan pada response. |

### Master cabang

```http
GET /api/v1/nora/branches?active=true
```

Endpoint ini hanya membutuhkan token aplikasi. Nilai `code` berasal dari `dpk.kode_kantor`.

| Field `data[]` | Tipe | Keterangan |
|---|---|---|
| `code` | string | Kode kantor. |
| `name` | string | Nama kantor. |
| `is_active` | boolean | Status aktif cabang. |

## Aturan akses cabang

- User cabang hanya dapat mencari rekening pada kode cabangnya sendiri.
- User pusat dengan kode cabang `000` dapat mencari lintas cabang jika parameter `branch_code` dikosongkan.
- User pusat dapat membatasi hasil dengan `branch_code` tertentu.
- API tetap memeriksa cabang dari JWT di backend. Filter dari frontend tidak dianggap sebagai otorisasi.

## Contoh testing PowerShell

```powershell
$baseUrl = "http://localhost/bank-api"
$headers = @{
  App = "nora"
  "X-App-Token" = "<TOKEN_APLIKASI_NORA>"
  Authorization = "Bearer <JWT_HASIL_LOGIN>"
}

Invoke-RestMethod `
  -Method Get `
  -Uri "$baseUrl/api/v1/nora/credit-accounts?query=001&limit=20" `
  -Headers $headers
```

Gunakan `account_id` dari hasil pencarian untuk menguji detail dan daftar agunan. Token aplikasi dan JWT jangan ditulis ke source code atau repository.
