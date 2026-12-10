# Panduan Deployment Server Uji & Migrasi Data Riil — InvenKopi OMORA (D2-09)

**Disusun oleh:** Kirana Ayu Dwi Putri (Divisi 2 — Database Administrator & Backend Developer)  
**Target Aktivitas:** `D2-09 — Deployment ke server uji & migrasi data riil`  
**Prasyarat:** `D2-08` (lulus system testing & regresi), `D1-07` (data master riil OMORA siap impor)

---

## 1. Spesifikasi Server Uji (Staging)

- **PHP:** `>= 8.3` dengan ekstensi `pdo`, `pdo_mysql`, `mbstring`, `openssl`, `zip`, `bcmath`, `json`, `ctype`, `fileinfo`
- **Database:** MySQL `8.x` (`utf8mb4_unicode_ci`) atau MariaDB setara
- **Web Server:** Nginx / Apache (`DocumentRoot` diarahkan ke `public/`)
- **Node.js & npm:** untuk build aset frontend (`npm run build`)

---

## 2. Langkah Deployment Kode ke Server Uji

1. **Clone / Pull Kode Stabil (`develop` / `main` rilis):**
   ```bash
   git clone https://github.com/24n10010-grace/Omora-Coffeeshop.git
   cd Omora-Coffeeshop
   git checkout develop
   ```
2. **Instalasi Dependensi & Build Aset:**
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci
   npm run build
   ```
3. **Konfigurasi `.env` Server Uji:**
   Salin `.env.example` menjadi `.env`, lalu sesuaikan:
   ```ini
   APP_ENV=staging
   APP_DEBUG=false
   APP_TIMEZONE=Asia/Jakarta
   APP_URL=https://staging-invenkopi.omora.local

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=db_invenkopi_omora
   DB_USERNAME=invenkopi_dev
   DB_PASSWORD=<ISI_PASSWORD_KUAT>
   ```
   Generate application key:
   ```bash
   php artisan key:generate
   ```
4. **Pastikan Proteksi Git (`.gitignore`):**
   ```bash
   bash scripts/ensure_gitignore.sh
   ```

---

## 3. Migrasi Skema & Data Riil OMORA

1. **Backup Database Sebelum Migrasi** (jika sudah ada data sebelumnya):
   - Linux: `bash scripts/backup_db.sh`
   - Windows/XAMPP: `.\scripts\backup_db.ps1`
2. **Jalankan Migrasi Tabel (18 Tabel):**
   ```bash
   php artisan migrate --force
   ```
3. **Buat Akun Pengguna Awal (Owner / Supervisor / Staf):**
   ```bash
   php artisan db:seed --class=MasterDataSeeder --force
   ```
   > **Catatan Keamanan:** Segera ganti password default `password123` melalui endpoint/halaman manajemen akun setelah login pertama kali pada server uji.
4. **Validasi & Impor Data Riil OMORA (dari D1-07):**
   Siapkan 6 berkas CSV sesuai format pada `database/data/templates/` (`outlets.csv`, `suppliers.csv`, `items.csv`, `menus.csv`, `bom.csv`, `begin_stock.csv`).
   - Lakukan **Dry Run** untuk memvalidasi format, enum, dan konsistensi satuan ecer BOM tanpa menulis ke database:
     ```bash
     php artisan omora:import-master --dir=database/data/templates --outlet=OUT001 --periode=2026-12 --dry-run
     ```
   - Jika valid, jalankan impor sesungguhnya:
     ```bash
     php artisan omora:import-master --dir=database/data/templates --outlet=OUT001 --periode=2026-12
     ```
5. **Pemeriksaan Kesiapan Sistem (Pre-flight Check):**
   ```bash
   php artisan omora:preflight
   ```
6. **Optimasi Cache Laravel (Opsional untuk Staging/Produksi):**
   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

---

## 4. Smoke Test Pasca-Deployment

1. Cek health endpoint: `GET /api/v1/ping` → harus mengembalikan `{"success":true,"data":{"status":"ok","app":"InvenKopi OMORA"}}`.
2. Cek login Owner (`POST /api/v1/auth/login`) dan pastikan token Sanctum dapat mengakses `GET /api/v1/items`, `GET /api/v1/menus`, `GET /api/v1/dashboard/summary`, dan `GET /api/v1/variance`.
3. Lakukan satu kali backup awal pasca-migrasi data riil dan uji restore ke database kosong (`db_invenkopi_omora_test`) sesuai `docs/BACKUP_SOP.md`.
