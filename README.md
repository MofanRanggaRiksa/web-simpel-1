# 🛒 RANGGA MART — Aplikasi Toko Kebutuhan Harian

![PHP](https://img.shields.io/badge/PHP-MySQL-777BB4)
![JavaScript](https://img.shields.io/badge/JavaScript-vanilla-yellow)
![HTML5](https://img.shields.io/badge/HTML5-CSS3-orange)
![WhatsApp](https://img.shields.io/badge/order-via%20WhatsApp-25D366)

Aplikasi web toko kelontong sederhana: pelanggan bisa melihat katalog produk, memasukkan barang ke keranjang, lalu menyelesaikan pesanan lewat **WhatsApp**. Admin mengelola produk, pesanan, dan informasi toko dari dashboard tersendiri. Tanpa framework dan tanpa proses build — cukup server PHP + MySQL seperti XAMPP.

---

## ✨ Fitur

### Untuk pelanggan

- 🛍️ **Katalog produk** — produk aktif dari database, lengkap dengan kategori, harga, satuan, deskripsi, dan foto.
- 🧺 **Keranjang belanja** — tambah/kurang jumlah, pilih sebagian barang untuk checkout, tersimpan di browser (`localStorage`).
- 👤 **Akun pelanggan** — daftar, login, dan ubah profil (nama, nomor WhatsApp, alamat) agar checkout lebih cepat.
- 📱 **Pesan via WhatsApp** — pesanan tersimpan ke database, lalu diteruskan sebagai pesan WhatsApp berisi daftar barang dan total belanja.
- 🏪 **Info toko dinamis** — alamat, jam operasional, dan nomor WhatsApp toko diambil dari database.

### Untuk admin

- 📊 **Dashboard penjualan** — ringkasan produk, pesanan selesai, omzet, barang terjual, dan grafik penjualan harian/bulanan.
- 📦 **Kelola produk** — tambah, ubah, dan nonaktifkan produk; foto bisa di-upload (maks. 3 MB, tersimpan di `uploads/`) atau memakai URL gambar.
- 🧾 **Kelola pesanan** — ubah status pesanan: `Baru` → `Diproses` → `Diantar` → `Selesai` / `Dibatalkan`.
- ⚙️ **Info toko** — ubah alamat, jam operasional, dan nomor WhatsApp toko dari dashboard.

## 🏗️ Cara Kerja

```mermaid
flowchart LR
    P["Pelanggan"] -->|"lihat katalog + keranjang"| W["index.html + app.js"]
    W -->|"fetch JSON"| A["api.php"]
    A <--> DB[("MySQL<br/>tokokelontong")]
    W -->|"checkout"| WA["WhatsApp toko"]
    AD["Admin"] -->|"login + dashboard"| A
```

## 📁 Struktur File

| File | Fungsi |
| :--- | :--- |
| `index.html` | Halaman toko, keranjang, profil, checkout, dan modal login/registrasi. |
| `style.css` | Seluruh tampilan toko dan dashboard admin. |
| `app.js` | Logika katalog, keranjang, akun pelanggan, checkout WhatsApp, dan dashboard admin. |
| `api.php` | API JSON + dashboard admin: produk, pesanan, pelanggan, admin, dan info toko. |
| `schema.sql` | Struktur database MySQL — import sebelum menjalankan aplikasi. |
| `uploads/.htaccess` | Melarang eksekusi file PHP di folder upload foto produk. |
| `rangga_store.jpeg` | Foto hero toko. **Tidak ikut di repo ini** (file biner) — salin manual ke folder aplikasi, atau upload lewat GitHub web (**Add file → Upload files**). Tanpa file ini, gambar hero di beranda akan kosong. |

## 🧰 Prasyarat

- **PHP** dengan ekstensi PDO MySQL (XAMPP/Laragon sudah termasuk).
- **MySQL / MariaDB**.
- Browser modern. Tidak perlu Node.js dan tidak ada proses build.

## 🚀 Cara Menjalankan (XAMPP)

1. Salin folder aplikasi ini ke `htdocs`, misalnya `htdocs/web-simpel-1`.
2. Nyalakan **Apache** dan **MySQL** di XAMPP.
3. Buka phpMyAdmin, lalu import **`schema.sql`** — database `tokokelontong` dan semua tabelnya dibuat otomatis.
4. Atur password admin awal lewat environment variable **`ADMIN_PASSWORD`** (minimal 10 karakter). Di Apache lokal, cara paling gampang adalah menambahkan baris ini ke konfigurasi virtual host / `httpd.conf`, lalu restart Apache:

   ```apache
   SetEnv ADMIN_PASSWORD "password-admin-kamu"
   ```

   Jangan tulis password asli ke file yang ikut ter-commit.
5. Buka **<http://localhost/web-simpel-1>** — akun admin pertama dibuat otomatis saat aplikasi pertama kali diakses.
6. Login admin dari tombol **Login Admin** di halaman toko, dengan username bawaan **`mofan`** (bisa diganti lewat environment variable `ADMIN_USERNAME`) dan password dari langkah 4.
7. Tambahkan produk pertama dari dashboard admin, lalu produk langsung tampil di katalog.

> Setelah akun admin terbentuk, `ADMIN_PASSWORD` tidak dipakai lagi untuk login — password tersimpan sebagai hash di database. Mengganti environment variable tidak mengubah password yang sudah tersimpan.

### Environment variable

| Variabel | Bawaan | Fungsi |
| :--- | :--- | :--- |
| `DB_HOST` | `localhost` | Host MySQL |
| `DB_NAME` | `tokokelontong` | Nama database |
| `DB_USER` | `root` | User MySQL |
| `DB_PASS` | *(kosong)* | Password MySQL |
| `ADMIN_USERNAME` | `mofan` | Username admin awal |
| `ADMIN_PASSWORD` | *(wajib saat pertama kali)* | Password admin awal, minimal 10 karakter |

Nilai bawaan database cocok untuk XAMPP lokal. Di hosting, atur semuanya lewat panel environment variable penyedia hosting.

## 🔌 API

Semua aksi dipanggil lewat `api.php?aksi=<nama>` dan membalas JSON.

| Aksi | Metode | Akses | Fungsi |
| :--- | :--- | :--- | :--- |
| `info_toko` | GET | Publik | Alamat, jam operasional, WhatsApp toko |
| `produk` | GET | Publik | Daftar produk aktif |
| `pesan` | POST | Publik/pelanggan | Simpan pesanan, balas kode + total |
| `pelanggan_daftar`, `pelanggan_login`, `pelanggan_logout` | POST | Publik | Akun pelanggan |
| `pelanggan_status`, `pelanggan_profil_simpan` | GET/POST | Pelanggan | Status sesi & ubah profil |
| `admin_login`, `admin_logout` | POST | Publik/admin | Sesi admin |
| `admin_data` | GET | Admin | Data dashboard + statistik penjualan |
| `produk_simpan`, `produk_hapus` | POST | Admin | Tambah/ubah/nonaktifkan produk |
| `pesanan_status` | POST | Admin | Ubah status pesanan |
| `info_toko_simpan` | POST | Admin | Ubah info toko |
| `buat_admin` | POST | Admin | Buat akun admin tambahan |

## 🔐 Catatan Keamanan

- Password pelanggan dan admin disimpan sebagai **hash** (`password_hash`), dan query database memakai prepared statement PDO.
- Membuat admin tambahan (`buat_admin`) wajib login sebagai admin terlebih dahulu.
- Upload foto dibatasi ukuran dan tipe gambar, dan folder `uploads/` melarang eksekusi PHP lewat `.htaccess`.
- Nomor WhatsApp tujuan checkout diatur di konstanta `ADMIN_WA` pada `app.js`, sedangkan nomor yang ditampilkan berasal dari info toko di database — **pastikan keduanya nomor yang sama** agar pesanan masuk ke nomor yang benar.
- Di hosting publik, ganti user/password database bawaan XAMPP dan gunakan HTTPS.

## 📄 Lisensi

Belum ditentukan — sesuaikan dengan kebutuhan proyek/tugas kamu.
