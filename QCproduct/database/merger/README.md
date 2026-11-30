# Merger akun QC Product + E-Display QC

Sejak merger, kedua aplikasi memakai **satu daftar akun bersama** di database `db_qc_user`:
satu orang = satu NIK = satu password untuk QC Product dan E-Display QC. Hak akses diatur
per aplikasi. Data bisnis (checksheet, order, sampling, absensi, overtime) **tidak dipindah**
dan tetap di `db_qc` dan `displayqc`.

```
db_qc_user
├── users          NIK, nama, email, password (hash), status akun, wajib_ganti_password
├── user_akses     (akun, aplikasi) -> level_akses (superadmin/admin/user), jabatan/role, aktif
├── aplikasi       qcproduct, displayqc
└── password_reset token "Lupa password" (hanya hash token)
```

- **QC Product**: login, Ganti Password, Lupa Password, dan Kelola User membaca `db_qc_user`.
  Kelola User = satu-satunya tempat mengatur akun & akses kedua aplikasi.
- **E-Display QC** (cabang `merger-user` di repo displayqc): login & ganti password memakai
  `db_qc_user`. Tabel `users` lokal e-display **tetap ada** (id-nya dipakai semua riwayat) dan
  diselaraskan otomatis (`config/user_pusat.php`). Halaman Users e-display tetap untuk role,
  aktif/nonaktif, dan tim foreman.

## Langkah pemasangan di server (urut)

1. **Backup** `db_qc` dan `displayqc` (lengkap).
2. Pasang kode QC Product versi ini dan kode E-Display dari cabang `merger-user` (setelah PR di-merge).
3. Buat database akun gabungan:
   ```
   mysql -u <user> -p < database/merger/01_db_qc_user.sql
   ```
4. Catat kondisi data sebelum merger:
   ```
   php database/merger/03_cek_integritas.php --simpan=sebelum.json
   ```
5. Pratinjau penggabungan akun (tidak menulis apa pun), periksa daftarnya:
   ```
   php database/merger/02_gabung_user.php
   ```
6. Jalankan penggabungan:
   ```
   php database/merger/02_gabung_user.php --jalankan
   ```
7. Bandingkan — semua tabel harus `sama`, dan baris `gabungan:... tanpa akses` harus `0`:
   ```
   php database/merger/03_cek_integritas.php --banding=sebelum.json
   ```
8. Konfigurasi koneksi ke `db_qc_user`:
   - QC Product: `.env` -> `DB_USER_HOST`, `DB_USER_USER`, `DB_USER_PASS`, `DB_USER_NAME`
     (lihat `.env.example`; kalau kosong dipakai kredensial `koneksi.php`).
   - E-Display: `config/koneksi.php` -> `$DB_USER` (lihat `config/koneksi.example.php`).
9. Uji login satu akun per role di kedua aplikasi.

Semua skrip hanya bisa dijalankan dari command line (diblokir dari browser).
Skrip 02 hanya menulis ke `db_qc_user`; `db_qc` dan `displayqc` hanya dibaca.
Bisa dijalankan ulang: akun/akses yang sudah ada tidak ditimpa.

## Catatan keamanan

- Semua akun hasil merger **wajib ganti password** saat login pertama (password lama QC Product
  masih default bersama, dan password lama e-display pernah terbuka di repo publik).
  Disarankan admin memberi password sementara baru ke tiap orang lewat Kelola User.
- `.htaccess` di kedua aplikasi memblokir akses web ke `.env`, file `*.sql`, folder `.git`,
  dan memisahkan nama cookie session (`QCPRODUCTSESSID` / `DISPLAYQCSESSID`).
  Untuk server PHP-FPM, pengaturan session ada di `.user.ini`.
- Data e-display bawaan: ada riwayat (order/sampling) yang menunjuk user id 1–5 yang sudah
  dihapus sebelum merger (data uji coba Maret–April 2026). Skrip 03 melaporkannya; merger tidak
  mengubahnya.

## Membatalkan

1. Kembalikan kode QC Product ke commit sebelum merger dan revert PR e-display.
2. Kembalikan backup `displayqc` (kolom password lokal e-display diganti penanda saat login
   pertama setelah merger).
3. `db_qc_user` boleh dihapus; `db_qc.users` tidak pernah diubah oleh merger.
