# InvenKopi — Sistem Informasi Manajemen Inventaris Coffeeshop OMORA (v1.0)

Sistem Informasi Manajemen Inventaris berbasis web untuk **OMORA Coffeeshop** yang dikembangkan menggunakan **Laravel 13**, **Laravel Sanctum**, **MySQL 8.x**, dan **Bootstrap 5**.

Repositori ini mendukung operasional outlet OMORA dengan seluruh modul backend **M01–M12** (65 endpoint REST API `/api/v1`) yang terintegrasi dengan kartu stok (`t_stock_ledger`) dan kontrol hak akses berbasis peran (RBAC).

---

## 🚀 Panduan Setup Singkat (Local Development)

1. **Clone Repositori & Masuk Direktori**
   ```bash
   git clone https://github.com/24n10010-grace/Omora-Coffeeshop.git
   cd Omora-Coffeeshop
   git checkout develop
   ```

2. **Salin & Sesuaikan Konfigurasi Environment**
   ```bash
   cp .env.example .env
   ```
   Sesuaikan koneksi MySQL pada `.env`:
   ```ini
   APP_TIMEZONE=Asia/Jakarta
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=db_invenkopi_omora
   DB_USERNAME=invenkopi_dev
   DB_PASSWORD=
   ```

3. **Instalasi Dependensi & Generate Key**
   ```bash
   composer install
   npm install
   php artisan key:generate
   ```

4. **Migrasi & Seeding Database**
   ```bash
   php artisan migrate:fresh --seed
   ```
   - `MasterDataSeeder`: Mengisi 2 outlet, 3 akun pengguna resmi, 3 supplier, 10 SKU bahan baku, 7 menu, dan 33 baris resep BOM.
   - `DemoTransactionSeeder`: Mengisi simulasi transaksi 7 hari yang menghasilkan angka *Variance* 100% presisi terhadap sheet *Proto Variance*.

5. **Impor Data Riil CSV & Pre-flight Check (Opsional Produksi/Staging)**
   ```bash
   php artisan omora:import-master --dir=database/data/templates --outlet=OUT001 --periode=2026-12 --dry-run
   php artisan omora:preflight
   ```

6. **Jalankan Server Lokal & Uji Otomatis**
   ```bash
   php artisan serve
   npm run dev
   php artisan test
   ```

---

## 🔐 Kredensial Akun Awal (Data Seeder Master)

| Peran (Role) | Username | Password | Nama Pengguna / Keterangan |
|---|---|---|---|
| **Owner** | `owner_omora` | `password123` | **Michelle Aurellia (Owner)** — Dashboard eksekutif, laporan variance, manajemen pengguna & audit log |
| **Supervisor** | `supervisor_omora` | `password123` | **Kirana Ayu Dwi Putri (Supervisor Bar)** — Master data, BOM, approval stock opname, void transaksi & order |
| **Staf / Barista** | `barista_omora` | `password123` | **Grace Febriani S. P (Barista)** — Input penjualan shift, penerimaan, transfer, waste & form PI stock opname |

> **Perhatian:** Segera ubah password bawaan sebelum operasional di server uji/produksi.

---

## 📡 Dokumentasi Teknis, API & Deployment

- **Dokumentasi Teknis Lengkap v1.0:** [`docs/TECHNICAL_DOCUMENTATION_v1.0.md`](docs/TECHNICAL_DOCUMENTATION_v1.0.md)
- **Kontrak Desain API Lengkap (M01–M12):** [`docs/API_DESIGN.md`](docs/API_DESIGN.md)
- **Koleksi Postman v1:** [`docs/OMORA.postman_collection.json`](docs/OMORA.postman_collection.json)
- **Desain Database & ERD:** [`docs/database/DATABASE_DESIGN.md`](docs/database/DATABASE_DESIGN.md), [`docs/database/ERD.md`](docs/database/ERD.md), [`docs/database/schema.sql`](docs/database/schema.sql)
- **Panduan Deployment & Migrasi Data Riil:** [`docs/DEPLOYMENT_GUIDE.md`](docs/DEPLOYMENT_GUIDE.md)
- **SOP Backup & Restore:** [`docs/BACKUP_SOP.md`](docs/BACKUP_SOP.md)
- **Log Perbaikan Bug System Testing:** [`docs/BUGFIX_LOG_D2-08.md`](docs/BUGFIX_LOG_D2-08.md)

---

## 👥 Tim Proyek

- **Michelle Aurellia (24.N1.0021)** — Project Manager & Analis Sistem (PIC D1)
- **Kirana Ayu Dwi Putri (24.N1.0028)** — Database Administrator & Backend Developer (PIC D2)
- **Grace Febriani S. P (24.N1.0010)** — UI/UX Designer, Frontend Developer & QA Tester (PIC D3)

Program Studi Sistem Informasi, Fakultas Ilmu Komputer, Universitas Katolik Soegijapranata Semarang (2026/2027)
