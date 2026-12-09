# Global API

Folder ini khusus untuk endpoint yang menjadi fondasi bersama semua aplikasi.
TTD tetap disiapkan sebagai area global karena dipakai oleh Monbis, Notaris,
dan aplikasi internal lainnya. Pada branch `develop`, route TTD dinonaktifkan
sementara karena database dan UI TTD belum menjadi dependency backend.

## Endpoint publik saat ini

| Method | Endpoint | Response utama |
|---|---|---|
| POST | `/api/auth/login` | JWT dan identitas pegawai. |
| GET | `/api/auth/whoami` | Identitas pegawai dari JWT. |
| POST | `/api/auth/change-password` | Status perubahan password. |
| POST | `/api/auth/update-profile` | Status perubahan email atau nomor telepon. |
| POST | `/api/auth/check-email` | Alamat email SIMPEG yang sudah disamarkan berdasarkan `id_peg`. |
| POST | `/api/auth/forgot-password` | Status pengiriman OTP. |
| POST | `/api/auth/resend-otp` | Status pengiriman ulang OTP. |
| POST | `/api/auth/verify-otp` | Status verifikasi OTP. |
| POST | `/api/auth/reset-password` | Status reset password. |
| POST | `/api/auth/admin-reset-password` | Password sementara dan status login. |
| POST | `/api/v1/files` | Metadata file dan URL unduh. |
| GET | `/api/v1/files/{id}` | Metadata file. |
| GET | `/api/v1/files/{id}/content` | File biner. |

Field input dan response tiap endpoint tercantum di
[katalog API](../../docs/API_REFERENCE.md) dan Swagger UI.

Untuk reset password, gunakan `POST /api/auth/check-email` dengan `id_peg`
untuk melihat email SIMPEG yang disamarkan. Lalu kirim `id_peg` ke
`POST /api/auth/forgot-password`; OTP dikirim ke alamat email SIMPEG yang
terdaftar. Input `email` tetap diterima untuk kompatibilitas aplikasi lama.

API file menyimpan file asli dan memberikan versi hasil optimasi jika ukurannya
lebih kecil. File hanya dapat diakses oleh aplikasi pemilik melalui token
aplikasi. Detail format dan batasannya ada di `global/files/README.md`.

Global API tidak menyimpan aturan bisnis spesifik Monbis atau Notaris. Ia
menyediakan identitas, akses, metadata bersama, dan kemampuan teknis umum.

Login memakai satu endpoint dengan `type=dev` atau `type=prod`. Atur jenis login
di `.env` aplikasi pemanggil sebagai `SSO_LOGIN_TYPE=dev` atau `prod`, lalu kirim
nilainya pada request. `dev` memakai `SSO_DEV_PASSWORD` dari `.env` Bank API dan
hanya diterima di environment local/development. `prod` memvalidasi password
akun seperti biasa. Pakai Bearer JWT hasil login pada endpoint lain yang
membutuhkan autentikasi pegawai.

Path di atas sengaja tetap menggunakan kontrak `/api/...` yang sudah dipakai
client. Perpindahan kode ke folder `api/global/` tidak mengubah URL, method,
atau format response.

## Rencana struktur implementasi

```text
api/global/
├── auth/
├── ttd/
├── master/
├── middleware/
└── README.md
```

Controller dan service dibuat setelah kontrak request/response disetujui.

Saat ini `api/global/routes.php` hanya mendaftarkan endpoint Auth ke
`ApiRouter`. Integrasi TTD tetap berada di `api/global/ttd/` untuk diaktifkan
setelah kontrak database/service TTD siap.

## Adapter route

Route publik tetap memakai path lama. Route tersebut boleh memanggil service
global yang sama, tetapi response-nya harus diserialisasi kembali ke format
yang sudah dipakai client.

## Dokumentasi Swagger

UI `ttd_in_bkk` tidak menjadi bagian branch backend ini. Endpoint TTD tidak
ditampilkan pada dokumentasi aktif sampai dependency database/service TTD siap.
