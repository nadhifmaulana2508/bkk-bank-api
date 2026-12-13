# Amount Call PH untuk Visitin

Endpoint server-to-server yang merangkum pembayaran dari `dpk.transaksi_ph`.
Semua aplikasi yang sudah terdaftar dan aktif di Registry dapat memakainya;
Visitin adalah salah satu contoh integrasi yang menggabungkan hasil dengan
snapshot PH lokal berdasarkan `kode_kantor` dan `no_rekening`.

## Endpoint

```http
POST /amount-call-ph/
App: <kode_aplikasi_terdaftar>
X-App-Token: <token aktif aplikasi dari Registry>
Content-Type: application/json
```

Isi `App` dengan kode aplikasi pemanggil dan `X-App-Token` dengan token aktifnya.
Kredensial dikirim dari backend aplikasi, bukan React/browser. Setiap aplikasi
harus terdaftar dan aktif di Registry.

## Request

```json
{
  "closing_date": "2026-11-30",
  "actual_date": "2026-12-13",
  "kode_kantor": ["001", "002", "003"]
}
```

- Kedua tanggal harus valid dengan format `YYYY-MM-DD`; `closing_date` tidak
  boleh melewati `actual_date`.
- Query memakai `tanggal_transaksi > closing_date` dan
  `tanggal_transaksi <= actual_date`.
- `kode_kantor` harus berupa array berisi 1 sampai 100 string. Angka di depan
  seperti `001` harus dipertahankan.
- Backend aplikasi menghitung kantor dari scope akses pengguna sebelum memanggil API.
  Kirim kode kantor eksplisit, termasuk semua kode yang diizinkan untuk pilihan
  “Semua kantor”; endpoint tidak menyediakan request tanpa filter kantor.
- Mapping Korwil yang menjadi dasar helper Visitin: `001`–`007` Semarang Raya,
  `008`–`014` Solo Raya, `015`–`021` Banyumas Raya, dan `022`–`028`
  Pekalongan Raya. Perbarui helper Visitin bila mapping kantor berubah.

## Response

Response sukses berisi maksimal satu baris per pasangan kantor dan rekening.
`amount_call` adalah `SUM(total)` untuk seluruh transaksi pada rentang tanggal.
`last_payment` berisi transaksi pada tanggal terbaru; jika ada beberapa
transaksi pada tanggal terbaru yang sama, nilainya dijumlahkan. Keduanya
dikirim sebagai string dua desimal agar angka besar tidak kehilangan presisi.

```json
{
  "status": 200,
  "message": "OK",
  "data": {
    "closing_date": "2026-11-30",
    "actual_date": "2026-12-13",
    "items": [
      {
        "no_rekening": "002000001379",
        "kode_kantor": "002",
        "amount_call": "125000.00",
        "last_payment": {
          "tanggal_transaksi": "2026-12-12",
          "total": "50000.00"
        }
      }
    ]
  }
}
```

Rekening tanpa transaksi pada rentang tersebut tidak dikirim. Aplikasi pemanggil harus
melakukan left join dan mengisi `amount_call: "0.00"` serta
`last_payment: null` saat tidak menemukan pasangan rekening dan kantor.
Visitin dapat menyimpan hasil bulk berdasarkan kombinasi kode kantor dan kedua
tanggal agar pencarian serta pagination tidak mengulang request dengan filter
yang sama.

## Rekap PH per kantor

Endpoint ini menyediakan agregasi pokok, bunga, dan total untuk aplikasi lain
yang perlu menampilkan nominatif ringkas PH per cabang.

```http
POST /rekap-ph/
App: <kode_aplikasi_terdaftar>
X-App-Token: <token aktif aplikasi dari Registry>
Content-Type: application/json
```

Request memakai `closing_date`, `actual_date`, dan `kode_kantor` seperti
`/amount-call-ph/`. Periode yang dijumlahkan adalah
`tanggal_transaksi > closing_date` dan `tanggal_transaksi <= actual_date`.
Backend pemanggil tetap harus membatasi kode kantor sesuai scope pengguna.

```json
{
  "closing_date": "2026-11-30",
  "actual_date": "2026-12-13",
  "kode_kantor": ["001", "002"]
}
```

| Field item | Isi |
|---|---|
| `kode_kantor` | Kode kantor yang diminta. |
| `cabang` | Nama kantor dari master `kode_kantor`, atau `null` bila tidak ditemukan. |
| `pokok` | Jumlah kolom `pokok` sebagai string desimal. |
| `bunga` | Jumlah kolom `bunga` sebagai string desimal. |
| `total` | Jumlah kolom `total` sebagai string desimal. |

Nilai dijumlahkan dari kolom `pokok`, `bunga`, dan `total` di
`dpk.transaksi_ph`. Nama `cabang` diambil dari master `kode_kantor`; bila
kantor tidak ditemukan di master, nilainya `null`. Setiap kode kantor yang
diminta tetap dikembalikan; tanpa transaksi pada rentang tersebut semua nilai
nominalnya `"0.00"`. Envelope response tetap memakai `status`, `message`,
dan `data`.

## Database dan performa

Koneksi memakai konfigurasi `BANK_API_DPK_DB_*` dengan database default `dpk`;
host, port, user, dan password dapat memakai fallback konfigurasi `DB_*`.
Gunakan akun database yang hanya memiliki izin `SELECT` yang diperlukan.

Query memakai CTE sehingga sumber yang dibaca hanya transaksi pada rentang
tanggal dan kode kantor yang dikirim. Untuk tabel besar, periksa rencana query
dan indeks yang ada. Indeks gabungan `(kode_kantor, tanggal_transaksi,
no_rekening)` dapat dipertimbangkan bila pengukuran menunjukkan query perlu
dioptimalkan; endpoint tidak mengubah skema database.

## Status error

| HTTP | Arti |
|---:|---|
| 400 | Body, tanggal, atau daftar kode kantor tidak valid. |
| 401 | Header `App` atau `X-App-Token` belum dikirim. |
| 403 | Aplikasi tidak terdaftar, tidak aktif, atau token tidak valid. |
| 413 | Body request melebihi batas ukuran JSON API. |
| 503 | Koneksi atau query database DPK tidak tersedia. |
