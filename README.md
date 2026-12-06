# SIMPELFAS — Sistem Informasi Pelaporan Fasilitas

Aplikasi web berbasis PHP dan PostgreSQL untuk mencatat, memantau, dan menindaklanjuti keluhan fasilitas (seperti AC, proyektor, toilet, listrik, meja/kursi, dan jaringan).

## Fitur Utama

- **Daftar & Ringkasan Tiket (`public/index.php`)**: Menampilkan statistik jumlah tiket (`Total`, `Open`, `Diproses`, `Selesai`), filter berdasarkan status dan prioritas, serta pencarian berdasarkan judul atau lokasi.
- **Buat Tiket & Upload Lampiran (`public/create.php`)**: Form pelaporan keluhan lengkap dengan validasi input dan unggah lampiran opsional (`JPG`, `PNG`, `WEBP`, `PDF`, maksimal 2 MB).
- **Detail, Ubah Status & Hapus Tiket (`public/detail.php`, `public/update_status.php`, `public/delete.php`)**: Menampilkan detail lengkap beserta preview/tautan lampiran, pembaruan status (`Open` → `Diproses` → `Selesai`) dengan proteksi CSRF, serta penghapusan tiket yang berstatus `Selesai` atau ditandai `Tidak Valid` (sekaligus membersihkan file lampiran terkait).

## Struktur Proyek

```text
SIMPELFAS/
├── config/
│   └── db.php                  # Koneksi PDO PostgreSQL + loader .env
├── public/
│   ├── assets/style.css        # Stylesheet antarmuka
│   ├── uploads/.gitkeep        # Penyimpanan file lampiran tiket
│   ├── index.php               # Halaman utama & filter tiket
│   ├── create.php              # Form tambah tiket & upload lampiran
│   ├── detail.php              # Halaman detail tiket
│   ├── update_status.php       # Handler ubah status tiket (POST)
│   └── delete.php              # Handler hapus tiket & lampiran (POST)
├── sql/
│   └── init.sql                # Skema tabel tickets & 3 data awal
├── src/
│   └── ticket_repository.php   # Fungsi query CRUD tiket
├── Dockerfile                  # Image web PHP 8.3 + Apache + pdo_pgsql
├── compose.yaml                # Orkestrasi container web, PostgreSQL, & volume
├── .dockerignore               # Daftar file yang dikecualikan dari build context
├── .env.example                # Template variabel lingkungan
└── README.md
```

## Arsitektur Docker

`compose.yaml` menjalankan dua layanan:

| Layanan | Image / Build | Port | Fungsi |
| :--- | :--- | :--- | :--- |
| `web` | Build dari `Dockerfile` (`php:8.3-apache`) | `${APP_PORT:-8080}:80` | Menyajikan aplikasi PHP dengan document root `/var/www/html/public` |
| `db` | `postgres:16-alpine` | Internal `5432` | Database PostgreSQL; otomatis menjalankan `sql/init.sql` saat inisialisasi pertama |

Volume persisten yang digunakan:
- `pgdata` → `/var/lib/postgresql/data` (data tabel `tickets` tetap tersimpan saat container di-restart).
- `uploads_data` → `/var/www/html/public/uploads` (file lampiran yang diunggah tetap tersimpan saat container di-restart).

## Cara Menjalankan dengan Docker Compose

### Prasyarat

- [Docker Desktop](https://www.docker.com/products/docker-desktop/) (atau Docker Engine + Docker Compose plugin).

### Langkah Menjalankan

1. Clone repository dan masuk ke folder proyek:
   ```bash
   git clone <url-repository>
   cd SIMPELFAS
   ```

2. Buat file `.env` dari template:
   - **Windows (PowerShell):**
     ```powershell
     Copy-Item .env.example .env
     ```
   - **Linux / macOS / Git Bash:**
     ```bash
     cp .env.example .env
     ```
   *(Opsional: ubah `APP_PORT`, `DB_USER`, `DB_PASS`, atau `DB_NAME` di `.env` jika diperlukan.)*

3. Build image dan jalankan container:
   ```bash
   docker compose up -d --build
   ```

4. Tunggu hingga service `db` berstatus healthy, lalu buka browser ke:
   ```text
   http://localhost:8080
   ```
   Tiga tiket contoh dari `sql/init.sql` akan langsung tampil di halaman utama.

### Perintah Docker yang Sering Dipakai

- Lihat status container:
  ```bash
  docker compose ps
  ```
- Lihat log aplikasi atau database:
  ```bash
  docker compose logs -f web
  docker compose logs -f db
  ```
- Hentikan container (data database & lampiran tetap aman di volume):
  ```bash
  docker compose down
  ```
- Hentikan container dan hapus seluruh data volume (reset database ke kondisi awal `sql/init.sql`):
  ```bash
  docker compose down -v
  ```

## Alternatif: Menjalankan Lokal Tanpa Docker

Jika ingin menjalankan aplikasi langsung dengan PHP lokal dan database PostgreSQL eksternal (misalnya Supabase):

1. Pastikan PHP 8.1+ terpasang dengan ekstensi `pdo_pgsql` dan `fileinfo` aktif.
2. Jalankan isi `sql/init.sql` sekali pada database PostgreSQL/Supabase tujuan.
3. Isi `.env` dengan kredensial database eksternal dan atur `DB_SSLMODE=require`.
4. Jalankan built-in server PHP dengan document root ke folder `public`:
   ```bash
   php -S localhost:8000 -t public
   ```
5. Buka `http://localhost:8000` di browser.

## Daftar Uji Coba (Untuk Verifikasi & Demo)

1. **Tampilan awal**: Buka `http://localhost:8080`, pastikan 3 tiket contoh dari `sql/init.sql` tampil dan filter status/prioritas berfungsi.
2. **Buat tiket + lampiran**: Buka **Buat Tiket**, isi seluruh field dan unggah gambar (`JPG`/`PNG`/`WEBP`) atau `PDF` di bawah 2 MB, lalu simpan.
3. **Ubah status**: Buka detail tiket yang baru dibuat, ubah status dari `Open` → `Diproses` → `Selesai`.
4. **Cek persistensi volume**: Jalankan `docker compose down` lalu `docker compose up -d`, muat ulang browser, dan pastikan tiket beserta lampirannya masih ada.
5. **Hapus tiket**: Buka detail tiket berstatus `Selesai` (atau tandai tidak valid), klik hapus, lalu pastikan tiket menghilang dari daftar.
