# QC Yadin

Sistem QC PT Yanmar Diesel Indonesia: **satu pintu login** untuk dua modul.

| Folder | Modul | Pemilik |
|---|---|---|
| `QCproduct/` | Modul 1 — QC Product: checksheet Test Running, Final Inspection, Packing, approval, Batch PDF | Nuria Yunika |
| `displayqc/` | Modul 2 — E-Display QC: display, order sampling, absensi, overtime, evaluation | Sintiara |
| `portal/` | Pintu login bersama + halaman pilih aplikasi | bersama |
| `shared/` | Kode bersama: akun gabungan & tiket masuk | bersama |
| `database/` | Skema tambahan untuk portal (`tiket_masuk.sql`) | bersama |

Riwayat commit kedua repo lama (`nuriayunika/QCproduct`, `szharaadv/displayqc`) ikut dibawa
(git subtree). File berisi data karyawan dan `koneksi.php` lama sudah dibersihkan dari riwayat.

## Alur login

```
NIK + password di portal/login.php  (akun gabungan, database db_qc_user)
        │
        ├── akses 1 aplikasi  → langsung ke dashboard modul itu
        ├── akses 2 aplikasi  → portal/pilih.php (pilih QC Product / E-Display)
        └── akses 0 aplikasi  → ditolak
```

- Portal membuat **tiket masuk** sekali pakai (berlaku 60 detik, hanya untuk satu modul,
  yang disimpan hanya hash-nya) lalu mengantar ke `QCproduct/masuk.php` atau
  `displayqc/auth/masuk.php`. Modul menukar tiket itu dengan sesinya sendiri.
- Akun dengan 2 akses punya tombol **Pindah Aplikasi** (QC Product) / **Switch App** (E-Display).
- Logout dari mana pun = keluar dari portal dan kedua modul.
- Akun bertanda `wajib_ganti_password` harus mengganti password di portal sebelum masuk modul.
- Kalau akses/akun dinonaktifkan dari Kelola User, sesi yang sedang berjalan di QC Product
  langsung dikeluarkan ke portal.

Data akun (satu NIK = satu akun = satu password untuk kedua modul):

```
db_qc_user.users        nik, nama_lengkap, email, password (hash), status, wajib_ganti_password
db_qc_user.user_akses   (id_user, aplikasi) -> level_akses (superadmin/admin/user), jabatan/role, aktif
db_qc_user.tiket_masuk  tiket portal -> modul
```

Akses aktif seseorang (dipakai portal, dan nanti oleh hub One Yadin):

```sql
SELECT a.aplikasi, a.jabatan, a.level_akses
FROM users u JOIN user_akses a ON a.id_user = u.id_user
WHERE u.nik = ? AND u.status = 1 AND a.aktif = 1;
```

## Kebutuhan server

- PHP 8.1+ dengan ekstensi `mysqli`, `mbstring`, `fileinfo`, `curl`, `openssl`
- MariaDB 10.4+ / MySQL 8
- Apache dengan `AllowOverride All` (dipakai `.htaccess`). Untuk PHP-FPM, `.user.ini` di tiap modul
  mengatur nama sesi.
- Composer (untuk `QCproduct/`: mPDF & PHPMailer)

## Pemasangan

1. Clone repo ini ke web root, mis. `/var/www/html/qcyadin` → `https://<server>/qcyadin/`.
2. Database bisnis (pakai data produksi yang sudah ada, atau struktur kosong):
   - `db_qc` ← `QCproduct/database/struktur_db_qc.sql`
   - `displayqc` ← `displayqc/displayqc.sql`
3. Database akun gabungan:
   ```
   mysql -u <user> -p < QCproduct/database/merger/01_db_qc_user.sql
   mysql -u <user> -p < database/tiket_masuk.sql
   ```
4. Gabungkan akun kedua modul (backup dulu; lihat `QCproduct/database/merger/README.md`):
   ```
   php QCproduct/database/merger/03_cek_integritas.php --simpan=sebelum.json
   php QCproduct/database/merger/02_gabung_user.php              # pratinjau
   php QCproduct/database/merger/02_gabung_user.php --jalankan
   php QCproduct/database/merger/03_cek_integritas.php --banding=sebelum.json
   ```
5. Konfigurasi (semua file ini di-ignore Git; salin dari contohnya):
   | File | Isi | Contoh |
   |---|---|---|
   | `shared/config.php` | koneksi `db_qc_user` (portal + kedua modul) | `shared/config.example.php` |
   | `QCproduct/koneksi.php` | koneksi `db_qc` | `QCproduct/koneksi.example.php` |
   | `QCproduct/.env` | `BREVO_API_KEY`, `APP_URL=https://<server>/qcyadin/QCproduct` | `QCproduct/.env.example` |
   | `displayqc/config/koneksi.php` | koneksi `displayqc` | `displayqc/config/koneksi.example.php` |
6. `cd QCproduct && composer install`, dan pastikan `QCproduct/uploads/` bisa ditulis web server.
7. Uji: buka `https://<server>/qcyadin/`, login dengan akun 1 akses (langsung masuk) dan akun
   2 akses (muncul pilihan).

Catatan: kalau server berada di belakang firewall yang memeriksa HTTPS (Cato Networks), sertifikat
root firewall harus dipercaya PHP (`curl.cainfo` / `openssl.cafile`) supaya email Brevo terkirim.

## Integrasi ke hub One Yadin

Hub cukup tersambung ke **portal**; modul tidak perlu diubah:

- Hub sudah memastikan identitas (NIK) → ambil akses aktif dengan query di atas →
  1 akses: buat tiket untuk modul itu dan arahkan ke URL `masuk` modul; 2 akses: tampilkan pilihan.
- Cara membuat tiket ada di `shared/akun.php` (`qy_buat_tiket()`), URL masuk tiap modul di
  `QY_APLIKASI`. Mekanisme pengiriman identitas dari hub (token/SSO) mengikuti standar IT.

## Keamanan

- Password disimpan sebagai hash (bcrypt). Tidak ada yang bisa melihat password, hanya me-reset.
- `.htaccess` memblokir akses web ke `shared/`, `database/`, `.git`, `.env`, `*.sql`, file titik.
- Cookie sesi terpisah: `QCYADINSESSID` (portal), `QCPRODUCTSESSID`, `DISPLAYQCSESSID`.
- Jangan commit `config.php`, `koneksi.php`, `.env`, atau dump database berisi data.
