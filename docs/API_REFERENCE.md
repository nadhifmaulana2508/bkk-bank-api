# Katalog API BKK

Katalog ini merangkum endpoint aktif yang tercatat di `swagger.json`. Detail
request dan contoh JSON per endpoint tetap tersedia di Swagger UI.

## Cara membaca waktu respons

| Pengukuran | Satuan | Arti |
|---|---:|---|
| [Postman `Time`](https://learning.postman.com/docs/use/send-requests/response-data/responses) | ms | Waktu dari sisi client, termasuk jaringan dan transfer response. |
| Header `X-Response-Time-Ms` | ms | Waktu proses aplikasi PHP sampai response JSON siap dikirim. Untuk unduhan file, waktunya sampai stream dimulai. |

Waktu sangat dipengaruhi jaringan, ukuran response, database, dan beban server.
Bandingkan beberapa request ke environment yang sama. Jika Postman lambat tetapi
`X-Response-Time-Ms` rendah, cek jaringan atau ukuran data. Jika waktu server
konsisten di atas 1.000 ms, tinjau query database dan proses backend. Ambang ini
hanya peringatan awal, bukan bukti bahwa endpoint pasti belum optimal.

## Bentuk response JSON

Semua response JSON memakai envelope berikut. Endpoint unduh file mengembalikan
isi file langsung.

| Field | Tipe | Keterangan |
|---|---|---|
| `status` | integer | HTTP status code. |
| `message` | string | Pesan hasil request. |
| `data` | object, array, atau `null` | Data utama endpoint. |
| `meta` | object (opsional) | Metadata seperti jumlah hasil atau pagination. |

## Header autentikasi

| Header | Kapan dipakai |
|---|---|
| `App` | Kode aplikasi yang terdaftar. |
| `X-App-Token` | Token aplikasi aktif. |
| `Authorization: Bearer <JWT>` | Endpoint yang membaca atau mengubah data atas nama pegawai yang sedang login. |

## Daftar endpoint

| Method | Endpoint | Autentikasi | Input utama | Bentuk `data` pada response sukses |
|---|---|---|---|---|
| POST | `/api/auth/login` | App + X-App-Token | JSON: `id_peg`, `password`, `type` | `token`; pegawai non-job hanya untuk `ruang_hadir` |
| GET | `/api/auth/whoami` | App token + Bearer JWT | Header Bearer | Identitas; `ruang_hadir` non-job mendapat profil dasar tanpa jabatan |
| POST | `/api/auth/change-password` | App token + Bearer JWT | JSON: `old_password`, `new_password` | Hasil perubahan; lihat contoh Swagger |
| POST | `/api/auth/update-profile` | App token + Bearer JWT | JSON: `email`, `telp` | Hasil perubahan; lihat contoh Swagger |
| POST | `/api/auth/check-email` | App + X-App-Token | JSON: `id_peg` | Email SIMPEG tersamarkan: `email_masked` |
| POST | `/api/auth/forgot-password` | App + X-App-Token | JSON: `id_peg` (email tetap didukung untuk client lama) | `otp_token`, `email_masked` |
| POST | `/api/auth/resend-otp` | App + X-App-Token | JSON: `id_peg` (email tetap didukung untuk client lama) | `otp_token`, `email_masked` |
| POST | `/api/auth/verify-otp` | App + X-App-Token | JSON: `otp_token`, `otp_code` | Hasil verifikasi |
| POST | `/api/auth/reset-password` | App + X-App-Token | JSON: `reset_token`, `new_password` | Hasil reset password |
| POST | `/api/auth/admin-reset-password` | App + X-App-Token | JSON: `id_peg` | `id_peg`, `nama`, `temporary_password`, `password_format`, `can_login` |
| GET | `/api/simpeg/ao/list` | App token + Bearer JWT | Query: `type_ao`, `kode_kantor` | Array: `employee_id`, `full_name`, `kode_cabang`, `branch_name`, `job_position` |
| GET | `/api/simpeg/pegawai/search` | App + X-App-Token | Query: `id_peg` atau `nama` | Array: `employee_id`, `full_name`, `kode`, `job_position`, `unit_kerja` |
| POST | `/api/simpeg/pegawai/status` | App + X-App-Token | JSON: `id_peg`, `status` | `status`, `can_login`, `login_scope` |
| GET | `/api/simpeg/list-pegawai-aktif` | App + X-App-Token | Tanpa pagination | `kode_cabang`, `kode_kantor_detail`, `employee_id`, `full_name`, `branch_name`, `tgl_lahir`, `telp`, `email`, `unit_kerja`, `job_position`, `level`, `group_jabatan`; satu jabatan aktif terbaru per pegawai |
| GET | `/api/simpeg/list-pegawai-aktif/cabang` | App + X-App-Token | Query `kode_cabang=all` (default) atau kode cabang seperti `018` | Data nominatif aktif sesuai cabang; `meta.kode_cabang` menunjukkan filter |
| GET | `/api/simpeg/unit-kerja` | App + X-App-Token | Query: `page`, `per_page`, `updated_since` | `kode_unit`, `nama_unit`, `jenis_unit`, `kode_cabang`, `updated_at` |
| GET | `/api/simpeg/jabatan` | App + X-App-Token | Query: `page`, `per_page` | Katalog semua jabatan SIMPEG, termasuk posisi kosong; `kode_jabatan`, `nama_jabatan`, `nama_unit_kerja`, `level`, `lingkup`, `group_jabatan`, `kuota`, `parent_kode_jabatan` |
| GET | `/api/simpeg/pegawai/{id_peg}/atasan` | App + X-App-Token | Query wajib: `as_of=YYYY-MM-DD` | Penempatan efektif dan rantai atasan pada tanggal siklus; konflik penempatan mengembalikan `409` |
| POST | `/amount-call-ph/` | App terdaftar + X-App-Token valid | JSON: `closing_date`, `actual_date`, `kode_kantor[]` | `{ closing_date, actual_date, items[] }`; ringkasan `amount_call` dan `last_payment` per kantor/rekening dari `dpk.transaksi_ph` |
| POST | `/rekap-ph/` | App terdaftar + X-App-Token valid | JSON: `closing_date`, `actual_date`, `kode_kantor[]` | `{ closing_date, actual_date, items[] }`; `kode_kantor`, `cabang`, `pokok`, `bunga`, `total` per kantor dari `dpk.transaksi_ph` |
| GET | `/api/v1/visitin/collection/{segment}/summary` | App token + Bearer JWT | Query: `closing_date`, `actual_date`, `hitung_berdasarkan=baki_debet`, filter scope, `status_pembayaran` | Ringkasan agregat tanpa item; segment `ALL` menyertakan breakdown eksklusif `by_segment` |
| GET | `/api/v1/nora/credit-accounts` | App token + Bearer JWT | Query: `query`, `branch_code`, `limit` | `account_id`, `account_number`, `customer_id`, `customer_name`, `marital_status`, `collateral_count`, `plafond`, `status_kredit`, `tgl_realisasi`, `tgl_jatuh_tempo`, `kolek`, `branch`, `selectable` |
| GET | `/api/v1/nora/credit-accounts/{account_id}` | App token + Bearer JWT | Path: `account_id` | `account_id`, `account_number`, `collateral_count`, `collaterals` |
| GET | `/api/v1/nora/credit-accounts/{account_id}/collaterals` | App token + Bearer JWT | Path: `account_id` | `collateral_id`, `collateral_code`, `type_code`, `type_name`, `description`, `legal_reference`, `value`, `account_id` |
| GET | `/api/v1/nora/branches` | App + X-App-Token | Query: `active` | `code`, `name`, `is_active` |

Alur lupa password: cek alamat dengan `id_peg` melalui `/api/auth/check-email`,
kirim OTP melalui `/api/auth/forgot-password`, verifikasi OTP, lalu atur password
baru dengan reset token. API hanya menampilkan email yang sudah disamarkan.

Endpoint `/amount-call-ph/` menerima daftar kode kantor eksplisit. Backend
pemanggil harus membatasi daftar itu sesuai akses pengguna, lalu menggabungkan
response ke snapshot PH lokal dengan left join `(kode_kantor, no_rekening)`.
Filter tanggalnya `tanggal_transaksi > closing_date` dan
`tanggal_transaksi <= actual_date`; kredensial aplikasi pemanggil hanya dikirim
dari server-side. Mapping Korwil yang dipakai helper Visitin: `001`–`007` Semarang Raya,
`008`–`014` Solo Raya, `015`–`021` Banyumas Raya, dan `022`–`028`
Pekalongan Raya.

Endpoint `/rekap-ph/` memakai rentang tanggal dan daftar kantor yang sama,
lalu menjumlahkan kolom `pokok`, `bunga`, dan `total` per kantor. Nilai
nominal dikembalikan sebagai string desimal; response juga menyertakan nama
cabang dari master `kode_kantor`.

Untuk field lengkap dan contoh nilai, gunakan bagian `Responses` pada endpoint
yang sama di Swagger UI. Response list yang memakai pagination menyertakan
metadata pagination di `meta`.

## Menampilkan response sebagai tabel di Postman

Body API tetap JSON untuk menjaga kompatibilitas client. Runner pada halaman
dokumentasi juga membuka response dalam JSON secara default; tampilan tabel bisa
dipilih bila diperlukan. Untuk melihat array `data` sebagai tabel di
[Postman Visualizer](https://learning.postman.com/docs/use/send-requests/response-data/visualizer/), pasang script ini pada collection di bagian
**Scripts → Post-response**, lalu buka tab **Visualize** setelah request selesai.
Visualizer menampilkan waktu total dan waktu server. Jika waktu server melewati
1.000 ms, hasil diberi saran untuk meninjau optimasi; ambang ini panduan awal.

```javascript
let payload;
try {
  payload = pm.response.json();
} catch (error) {
  payload = { data: "Response bukan JSON (misalnya unduhan file)." };
}

const source = payload && Object.prototype.hasOwnProperty.call(payload, "data")
  ? payload.data
  : payload;
const rows = Array.isArray(source)
  ? source
  : source && typeof source === "object"
    ? [source]
    : source == null
      ? []
      : [source];
const headers = rows.length && rows[0] && typeof rows[0] === "object"
  ? Object.keys(rows[0])
  : ["value"];
const tableRows = rows.map((row) => ({
  cells: headers.map((key) => {
    const value = row && typeof row === "object" ? row[key] : row;
    return value == null
      ? String(value)
      : typeof value === "object"
        ? JSON.stringify(value)
        : String(value);
  }),
}));
const serverHeader = pm.response.headers.get("X-Response-Time-Ms");
const serverTime = Number(serverHeader);
const hasServerTime = serverHeader !== undefined
  && serverHeader !== null
  && serverHeader !== ""
  && Number.isFinite(serverTime);
let advice = "Waktu server tidak tersedia; performa backend belum bisa dinilai.";
if (hasServerTime && serverTime >= 1000) {
  advice = "Waktu server tinggi. Jika konsisten di beberapa hit, endpoint mungkin belum optimal dan masih bisa dioptimalkan.";
} else if (hasServerTime && serverTime >= 500) {
  advice = "Waktu server perlu dipantau; jika konsisten, tinjau query dan proses backend.";
} else if (hasServerTime && pm.response.responseTime >= 2000) {
  advice = "Waktu server rendah, tetapi total hit tinggi; cek jaringan atau ukuran response.";
} else if (hasServerTime) {
  advice = "Tidak ada indikasi proses server lambat pada hit ini; bandingkan beberapa hit.";
}

pm.visualizer.set(
  `<p>HTTP {{status}} | total {{duration}} ms | server {{serverDuration}}</p>
   <p>{{advice}}</p>
   {{#if count}}
   <table border="1" cellpadding="6" cellspacing="0">
     <thead><tr>{{#each headers}}<th>{{this}}</th>{{/each}}</tr></thead>
     <tbody>{{#each rows}}<tr>{{#each cells}}<td>{{this}}</td>{{/each}}</tr>{{/each}}</tbody>
   </table>
   {{else}}<p>Tidak ada baris data.</p>{{/if}}`,
  {
    status: pm.response.code,
    duration: pm.response.responseTime,
    serverDuration: hasServerTime ? `${serverTime.toFixed(1)} ms` : "tidak tersedia",
    advice,
    count: tableRows.length,
    headers,
    rows: tableRows,
  }
);
```
