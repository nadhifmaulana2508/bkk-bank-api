# Rancangan Dokumentasi Indikator KPI

Status: draf awal. Dokumen ini mencatat indikator yang akan disiapkan dan
rumus awal yang perlu disepakati sebelum implementasi. Sumber data dan pemetaan
akun belum dikunci.

## Tujuan

Menjadi acuan bersama untuk menghitung dan menampilkan indikator KPI. Setiap
hasil perlu dapat ditelusuri ke periode, pegawai atau unit kerja, target, nilai
realisasi, dan sumber datanya.

## Daftar indikator

| Indikator | Definisi/rumus draf | Satuan | Hal yang perlu dipastikan |
| --- | --- | --- | --- |
| RR | Belum ditetapkan. Kepanjangan dan rumus harus dikonfirmasi sebelum dihitung. | Menunggu definisi | Arti RR, pembilang, penyebut, sumber data, dan apakah hasil berupa nilai atau persentase. |
| Realisasi | Nilai aktual yang tercatat untuk indikator pada periode dan cakupan yang dipilih. Jika dibandingkan dengan target, capaian dapat dihitung sebagai `realisasi / target × 100%` selama target lebih besar dari nol. | Mengikuti indikator; capaian dalam persen | Sumber nilai aktual dan target, perlakuan target nol, serta apakah indikator bertipe semakin tinggi semakin baik atau sebaliknya. |
| Laba | `pendapatan − beban` untuk periode dan cakupan yang sama. | Rupiah | Kelompok akun pendapatan dan beban, perlakuan koreksi, serta apakah laba yang dipakai laba operasional atau laba bersih. |
| Beban | Penjumlahan nilai beban dari kelompok akun yang disepakati untuk periode dan cakupan yang sama. | Rupiah | Pemetaan akun, jenis beban yang masuk, dan perlakuan nilai debit/kredit. |
| BOPO | `beban operasional / pendapatan operasional × 100%`. | Persen | Pemetaan akun operasional, periode yang sama untuk pembilang dan penyebut, serta respons jika pendapatan operasional nol atau tidak tersedia. |

Rumus di atas adalah rancangan, bukan keputusan final. Penamaan dan definisi
internal yang sudah berlaku harus menjadi acuan ketika disepakati.

## Aturan perhitungan bersama

1. Gunakan periode yang sama untuk target, realisasi, pendapatan, dan beban.
2. Gunakan cakupan organisasi yang sama, misalnya pegawai, jabatan, unit kerja,
   cabang, atau keseluruhan perusahaan.
3. Bedakan nilai realisasi dari persentase capaian terhadap target.
4. Jangan mengubah data yang tidak tersedia menjadi nol. Tandai sebagai kosong
   atau tidak tersedia agar berbeda dari hasil hitung nol.
5. Jika penyebut nol atau tidak tersedia, hasil rasio ditampilkan sebagai tidak
   tersedia dan tidak dihitung sebagai nol persen.
6. Simpan nilai dasar pembilang dan penyebut bersama hasil rasio agar hasil
   dapat diperiksa kembali.
7. Tetapkan pembulatan dan format tampilan per jenis satuan sebelum UI dibuat.

## Data minimum setiap indikator

Sebelum sebuah indikator diimplementasikan, catat:

- kode dan nama indikator;
- definisi bisnis dan rumus yang disetujui;
- satuan dan arah penilaian;
- periode dan tingkat agregasi;
- sumber data beserta filter atau kelompok akun;
- sumber target dan nilai aktual;
- aturan untuk data kosong, nilai negatif, penyebut nol, dan koreksi data;
- cara pembulatan serta contoh hitung yang sudah divalidasi pemilik KPI.

## Pertanyaan yang perlu dijawab

1. Apa kepanjangan `RR` dan rumus yang dipakai organisasi?
2. `Realisasi` yang dimaksud berupa nilai nominal, jumlah transaksi, atau
   persentase pencapaian target?
3. Untuk `Laba`, yang dihitung laba operasional atau laba bersih?
4. Kelompok akun apa saja yang masuk `Beban`, pendapatan operasional, dan beban
   operasional BOPO?
5. Indikator dihitung per pegawai, jabatan, unit kerja, cabang, atau beberapa
   tingkat sekaligus?
6. Periode penilaian, arah penilaian, presisi pembulatan, dan aturan koreksi
   data apa yang berlaku?

Setelah definisi tersebut disepakati, rumus draf dapat dikunci dan dibuatkan
contoh perhitungan untuk validasi sebelum implementasi.

## Sumber data SIMPEG untuk siklus KPI

Login dan profil pegawai tetap memakai `POST /api/auth/login` dan
`GET /api/auth/whoami`. Untuk konfigurasi indikator, aplikasi KPI memakai
`GET /api/simpeg/jabatan` agar admin dapat memilih `kode_jabatan`, termasuk
jabatan yang belum memiliki pegawai. Untuk menentukan penempatan dan rantai
atasan satu siklus, aplikasi memakai
`GET /api/simpeg/pegawai/{id_peg}/atasan?as_of=YYYY-MM-DD` dengan `as_of` sama
dengan tanggal mulai siklus.

Aplikasi KPI menyimpan response lookup sebagai snapshot periode. Mutasi yang
efektif setelah tanggal mulai siklus berlaku untuk siklus berikutnya. Kontrak
endpoint lengkap berada di dokumentasi API Simpeg; definisi indikator dan
perhitungan KPI tetap dicatat di dokumen ini.
