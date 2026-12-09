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
Status `0` tetap memblokir login. Pegawai berstatus `non job` hanya dapat login
ke aplikasi dengan kode terdaftar `ruang_hadir`, memakai `App` dan
`X-App-Token` yang valid. JWT pegawai non-job itu juga hanya berlaku ketika
request berikutnya memakai token aplikasi `ruang_hadir`. Aplikasi lain tetap
menolak pegawai non-job. Login `dev` tetap membutuhkan App dan X-App-Token aktif,
dan tidak mengubah password akun `tb_apk.pass`.

Setiap aplikasi pemanggil mengatur `SSO_LOGIN_TYPE=dev` atau `SSO_LOGIN_TYPE=prod`
pada `.env` miliknya, lalu mengirim nilainya sebagai `type` di body login.
Gunakan `dev` hanya di environment testing. Sesudah login, kedua tipe memakai
Bearer JWT yang sama pada `GET /api/auth/whoami` dan endpoint lain yang
membutuhkan autentikasi pegawai. Jika pegawai `ruang_hadir` tidak memiliki
jabatan aktif, `whoami` tetap mengembalikan profil dasar dari SIMPEG. Jangan
gunakan kunci JWT production pada environment development.

## Reset password dengan ID pegawai

`POST /api/auth/check-email` menerima `id_peg` dan mengembalikan alamat email
SIMPEG dalam bentuk tersamarkan. `POST /api/auth/forgot-password` dan
`POST /api/auth/resend-otp` juga menerima `id_peg`, lalu mengirim OTP ke alamat
yang tersimpan di SIMPEG. Response sukses menyertakan `email_masked` agar
pengguna tahu ke inbox mana OTP dikirim tanpa membuka alamat lengkap.

Body lama berupa `email` tetap didukung pada endpoint kirim OTP. Tahap
selanjutnya tetap memakai `otp_token` dan `otp_code` di `/api/auth/verify-otp`,
lalu `reset_token` dan `new_password` di `/api/auth/reset-password`.

## Reset password oleh admin

`POST /api/auth/admin-reset-password` menerima `id_peg`, mengambil `tgl_lhr`
dari `tb_pegawai`, lalu menetapkan password sementara dengan format `ddmmyy`.
Endpoint ini menerima token dari aplikasi aktif mana pun yang sudah terdaftar
di Registry. Response mengembalikan password sementara; sampaikan secara
pribadi dan minta pegawai mengganti password setelah berhasil login.
