# Modul SIMPEG

SIMPEG menjadi sumber data pegawai, jabatan, unit kerja, dan cabang.

Struktur routing modul:

```text
api/modules/simpeg/
├── routes.php
├── controllers/
│   ├── EmployeeController.php
│   ├── DirectoryController.php
│   └── HierarchyController.php
├── DirectoryService.php
├── HierarchyService.php
├── EmployeeService.php
└── AoService.php
```

Route pusat hanya memuat `modules/simpeg/routes.php`; endpoint SIMPEG tidak
ditulis ulang di `api/routes.php`.

Modul ini tidak boleh membuat salinan password atau mengambil alih autentikasi
SSO. Integrasi dapat menggunakan API SIMPEG atau adapter database yang
terisolasi, tergantung sumber data yang tersedia.

## Endpoint pencarian pegawai

Endpoint ini tidak memakai Bearer JWT, tetapi tetap memerlukan header `App`
dan `X-App-Token`. Response berisi data ringkas untuk pilihan pegawai.

| Method | Endpoint | Input |
|---|---|---|
| GET | `/api/simpeg/pegawai/search` | Salah satu query `id_peg` atau `nama`. |

Isi salah satu parameter `id_peg` atau `nama`. Hasil maksimal 50 data.

| Field `data[]` | Sumber/keterangan |
|---|---|
| `employee_id`, `full_name` | ID pegawai dan nama. |
| `kode`, `job_position` | Kode jabatan dan nama jabatan. |
| `unit_kerja` | `tb_master_jabatan.nama_unit_kerja`. |

## Direktori unit kerja untuk KPI

Endpoint unit kerja bersifat read-only dan wajib memakai header `App` serta
`X-App-Token` dari aplikasi terdaftar. Kode dikembalikan sebagai string.
Pagination memakai `page` (default `1`) dan `per_page` (default `100`, maksimum
`200`). Endpoint ini menerima `updated_since` dalam ISO 8601; perubahan dengan
timestamp sama dapat terulang, jadi client sebaiknya melakukan upsert berdasarkan
kode unit.

| Endpoint | Data utama |
|---|---|
| `GET /api/simpeg/unit-kerja` | Master unit kerja. |

| Endpoint | Isi response dan catatan sinkronisasi |
|---|---|
| `unit-kerja` | Memetakan level `KP`, `KW`, `KC`, `KK` menjadi `PUSAT`, `KANWIL`, `KC`, `KK`. Tabel `tb_kantor` tidak memiliki kolom parent unit. |

## Nominatif pegawai

| Endpoint | Data utama |
|---|---|
| `GET /api/simpeg/list-pegawai-aktif` | Semua pegawai dengan jabatan aktif terbaru; tanpa pagination. |
| `GET /api/simpeg/list-pegawai-aktif/cabang?kode_cabang=all` | Endpoint baru; semua cabang atau satu cabang terpilih. |

Endpoint ini wajib memakai header `App` dan `X-App-Token` dari aplikasi
terdaftar. Endpoint mengembalikan semua pegawai yang memiliki jabatan dengan
`status_jab = 'Aktif'`, satu baris per pegawai. Jika ada beberapa jabatan aktif,
diambil yang memiliki `tmt_jabatan` terbaru; tanggal yang sama diurutkan memakai
`id_jab` terbesar.

Endpoint filter cabang menerima `kode_cabang=all` (default) atau kode cabang
numerik, misalnya `kode_cabang=018`. Kode satu atau dua digit dinormalisasi
menjadi tiga digit. Response sama dengan nominatif aktif dan menambahkan
`meta.kode_cabang` untuk menunjukkan filter yang dipakai.

| Field response nominatif | Keterangan |
|---|---|
| `kode_cabang`, `kode_kantor_detail`, `branch_name` | Kode cabang, kode kantor, dan nama kantor. |
| `employee_id`, `full_name`, `tgl_lahir` | Identitas pegawai. |
| `telp`, `email` | Kontak pegawai. |
| `unit_kerja`, `job_position`, `level`, `group_jabatan` | Informasi jabatan yang dipilih. |

Response memakai envelope API biasa: array data ada di `data`, dan jumlah baris
ada di `meta.total`.

## Mengubah status login SSO

| Method | Endpoint | Input |
|---|---|---|
| POST | `/api/simpeg/pegawai/status` | JSON: `id_peg`, `status`. |

Kirim header `App` dan `X-App-Token` dari aplikasi aktif mana pun yang sudah
terdaftar di Registry, lalu body JSON berikut:

```json
{
  "id_peg": "102-119",
  "status": "non job"
}
```

Nilai `"0"` memblokir semua login dan request dengan JWT yang sudah terbit.
Nilai `"non job"` membatasi login ke aplikasi `ruang_hadir`; JWT-nya juga hanya
berlaku untuk request dengan token aplikasi tersebut. Nilai `"1"` mengizinkan
login ke semua aplikasi terdaftar.

| Field `data` | Keterangan |
|---|---|
| `id_peg`, `nama` | Identitas pegawai dari `tb_pegawai`. |
| `status` | Status login terbaru. |
| `can_login` | Apakah pegawai dapat login ke setidaknya satu aplikasi. |
| `login_scope` | `none`, `ruang_hadir`, atau `all_registered_apps`. |

## Endpoint AO

AO termasuk data SIMPEG. URL lama tetap dipertahankan dan membutuhkan Bearer
token:

| Method | Endpoint | Query | Auth |
|---|---|---|---|
| GET | `/api/simpeg/ao/list` | `type_ao`, `kode_kantor` | Bearer JWT dan App token. |

Jika `kode_kantor=000`, API mengambil seluruh AO dari kantor `001` sampai
`028`.

| Field `data[]` | Keterangan |
|---|---|
| `employee_id`, `full_name` | Identitas AO. |
| `kode_cabang`, `branch_name` | Kode dan nama kantor. |
| `job_position` | Jabatan AO. |

Tabel field response seluruh endpoint SIMPEG tersedia di
[katalog API](../../../docs/API_REFERENCE.md).

## API KPI: katalog jabatan dan rantai atasan

Kredensial untuk endpoint berikut adalah kredensial server-to-server aplikasi
terdaftar: header `App` dan `X-App-Token`. Semua endpoint bersifat read-only.

### Katalog master jabatan

`GET /api/simpeg/jabatan?page=1&per_page=100` membaca `tb_master_jabatan`
langsung, sehingga jabatan kosong juga muncul. Response berisi
`kode_jabatan`, `nama_jabatan`, `nama_unit_kerja`, `level`, `lingkup`,
`group_jabatan`, `kuota`, dan `parent_kode_jabatan`. Kode dikirim sebagai
string. Pagination menerima `page` minimal 1 dan `per_page` 1 sampai 200.

### Penempatan dan rantai atasan per tanggal

`GET /api/simpeg/pegawai/{id_peg}/atasan?as_of=YYYY-MM-DD` memerlukan tanggal
`as_of`; untuk siklus KPI, gunakan tanggal mulai periode. Penempatan yang
berlaku memenuhi `tmt_jabatan <= as_of` dan (`sampai_tgl` kosong, `0000-00-00`,
atau `sampai_tgl >= as_of`). Kedua batas tanggal inklusif. Status pegawai dan
jabatan saat ini tidak dipakai untuk menyaring penempatan historis.

Response mengandung `pegawai.penempatan_efektif`, `rantai_atasan` dari atasan
langsung ke atas, dan `updated_at` terakhir dari record penempatan yang
tercakup. Field penting tiap penempatan meliputi `id_jab`, `id_peg`,
`kode_jabatan`, `nama_jabatan`, `group_jabatan`, `level`, `kode_unit`,
`nama_unit`, `kode_kantor_detail`, `kode_cabang`, `nama_kantor`,
`level_kantor`, `atasan_id_peg`, `tmt_jabatan`, dan `sampai_tgl`. Kode dan ID
tetap berupa string.

Jika ada lebih dari satu penempatan efektif atau lebih dari satu pemegang
jabatan atasan pada unit dan tanggal yang sama, API mengembalikan `409` agar
konflik data diperbaiki, bukan memilih record secara diam-diam. Jabatan kosong
dilewati dengan melanjutkan traversal ke parent berikutnya. Untuk Kepala
Cabang (PE), atasan pertama adalah Kepala Kantor Wilayah sesuai pemetaan
sementara cabang 001-028 yang dijelaskan pada kontrak API. Tera tetap menentukan
slot P1/P2 dari rantai ini dan menyimpan snapshot untuk tiap siklus.

Error: `404` bila pegawai atau penempatannya tidak ada pada tanggal tersebut,
`409` bila ada penempatan/pemegang jabatan ganda, `422` bila `as_of` kosong atau
tidak valid, dan `503` bila data atau pemetaan hirarki SIMPEG tidak tersedia.
