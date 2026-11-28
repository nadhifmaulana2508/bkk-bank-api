# Global SSO

`SsoService` menjadi implementasi pusat untuk login, identitas pegawai,
perubahan profil, perubahan password, dan reset password.

`api/legacy/AuthController.php` hanya adapter agar endpoint lama tetap memakai
path, request, response, dan status code yang sama.

Login memakai satu endpoint `POST /api/auth/login` dan menerima `id_peg`,
`password`, serta `type` (`dev` atau `prod`). `type` boleh tidak dikirim untuk
client lama; nilainya dianggap `prod`.

Untuk testing, atur `APP_ENV=local` dan `SSO_DEV_PASSWORD` pada `.env` milik
Bank API. Login `type=dev` hanya diterima dari localhost ketika `APP_ENV=local`
atau pada server ber-`APP_ENV=development`; production selalu menolak mode ini.
Akun harus memiliki status login aktif dan jabatan aktif. App dan X-App-Token
aktif tetap wajib untuk login `dev`, dan password akun `tb_apk.pass` tidak
diubah.

Setiap aplikasi pemanggil mengatur `SSO_LOGIN_TYPE=dev` atau `SSO_LOGIN_TYPE=prod`
pada `.env` miliknya, lalu mengirim nilainya sebagai `type` di body login.
Gunakan `dev` hanya di environment testing. Sesudah login, kedua tipe memakai
Bearer JWT yang sama pada `GET /api/auth/whoami` atau `POST /api/auth/whoami`.
Jangan gunakan kunci JWT production pada environment development.

## Reset password oleh admin

`POST /api/auth/admin-reset-password` menerima `id_peg`, mengambil `tgl_lhr`
dari `tb_pegawai`, lalu menetapkan password sementara dengan format `ddmmyy`.
Endpoint ini menerima token dari aplikasi aktif mana pun yang sudah terdaftar
di Registry. Response mengembalikan password sementara; sampaikan secara
pribadi dan minta pegawai mengganti password setelah berhasil login.
