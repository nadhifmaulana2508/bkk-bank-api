# File API

## Endpoint

Semua endpoint memerlukan header `App` dan `X-App-Token` dari aplikasi yang
terdaftar. File hanya dapat diunduh oleh aplikasi yang mengunggahnya.

| Method | Endpoint | Response |
|---|---|---|
| POST | `/api/v1/files` | Metadata file, status optimasi, dan URL unduh. |
| GET | `/api/v1/files/{id}` | Metadata file. |
| GET | `/api/v1/files/{id}/content` | File biner. |

Daftar field response dan cara menampilkan data sebagai tabel di Postman ada di
[katalog API](../../../docs/API_REFERENCE.md).

Upload memakai `multipart/form-data` dengan satu field bernama `file`:

```bash
curl -X POST "https://server.example/api/v1/files" \
  -H "App: monbis" \
  -H "X-App-Token: TOKEN_APLIKASI" \
  -F "file=@dokumen.pdf"
```

Response upload berisi ID file, ukuran awal dan ukuran file yang disimpan,
status optimasi, serta URL untuk mengunduh file yang disimpan.

## Optimasi dan batasan

- Semua tipe file diterima sampai batas keras 3 MiB per file dan disimpan di
  `storage/uploads/`, bukan di web root.
- JPEG statis dapat menjadi WebP kualitas 94 jika hasilnya setidaknya 5% lebih
  kecil. Foto dengan profil warna ICC atau orientasi EXIF khusus tetap asli.
- PNG dapat dikodekan ulang secara lossless jika tidak membawa profil warna,
  metadata gamma, orientasi, atau animasi. BMP 24-bit dapat menjadi PNG
  lossless. File gambar di atas 20 juta piksel tidak diproses.
- PDF diproses oleh `qpdf` jika tersedia. File bertanda tangan digital dilewati
  agar penulisan ulang tidak merusak validasi tanda tangan. qpdf mengatur ulang
  stream dan objek PDF; ia tidak menurunkan resolusi gambar. PDF hasil scan yang
  didominasi gambar mungkin hanya berkurang sedikit.
- Format lain, termasuk GIF animasi, Office, audio, dan video, disimpan utuh.
  Tidak ada kompresi umum yang dapat membuat semua format tersebut jauh lebih
  kecil tanpa risiko merusak isi atau kualitas.
- Hanya satu file final disimpan. Jika kandidat optimasi lebih kecil, file itu
  yang disimpan; jika optimasi gagal, tidak valid, atau tidak lebih kecil, file
  upload disimpan apa adanya. File sumber sementara dibuang setelah request.

## Setup

1. Jalankan `database/migrations/009_create_api_uploaded_files.sql` pada
   database utama Bank API.
2. Pastikan PHP dapat menulis ke folder `storage/`.
3. Atur `upload_max_filesize` minimal 3M dan `post_max_size` serta batas body
   Apache/Nginx minimal 4M. Untuk gambar besar, gunakan `memory_limit` minimal
   256M.
4. Pasang qpdf dan atur `QPDF_BIN` ke nama executable atau path-nya agar PDF
   dapat dioptimalkan.

File tidak memiliki URL publik langsung. `.htaccess` sudah memblokir akses ke
`storage/`; endpoint unduh juga membatasi akses berdasarkan aplikasi pemilik.
