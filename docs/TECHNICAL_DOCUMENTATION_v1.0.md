# Dokumentasi Teknis Sistem v1.0 — InvenKopi OMORA

**Versi Rilis:** `v1.0.0`  
**Tanggal Rilis:** 2026-12-04  
**Disusun oleh:** Kirana Ayu Dwi Putri (24.N1.0028) — Divisi 2 (Database & Backend)  
**Deliverable:** `D2-10 — Rilis v1.0 & dokumen teknis`

---

## 1. Ringkasan Arsitektur & Teknologi

| Komponen | Spesifikasi |
|---|---|
| Framework Backend | Laravel 13 (PHP `>= 8.3`, diuji pada PHP `8.4.27`) |
| Autentikasi & RBAC | Laravel Sanctum `^4.0` (Bearer Token) + Middleware `role` (`EnsureUserHasRole`) |
| Basis Data | MySQL `8.x` (`utf8mb4_unicode_ci`, InnoDB) — 18 tabel terstruktur (3NF + kartu stok) |
| Pengujian Otomatis | PHPUnit 12 (SQLite `:memory:`, `RefreshDatabase`) — 27 test cases |
| Zona Waktu Baku | `Asia/Jakarta` (WIB / `+07:00`) |

---

## 2. Struktur Kode Backend (`app/`)

- **`app/Enums/`**:
  - `UserRole` (`owner`, `supervisor`, `staff`)
  - `MaterialType` (`DRY`, `FRS`, `FRZ`, `PKG`)
  - `UnitEcer` (`G`, `ML`, `PC`)
  - `UnitUtuh` (`POC`, `PAC`, `BOX`, `CAR`)
  - `TransactionStatus` (`draft`, `posted`, `void`)
  - `ShiftType` (`pagi`, `siang`, `malam`)
  - `MutationType` (`begin_stock`, `receive`, `trf_in`, `trf_out`, `waste`, `usage`, `opname_adj`)
- **`app/Support/ApiResponse.php`**: Pembungkus respons JSON standar (`success`, `message`, `data`, `errors`, `meta.version`, `meta.timestamp`, `meta.pagination`).
- **`app/Http/Middleware/EnsureUserHasRole.php`**: Validasi akun aktif (`is_active = true`) dan hak akses peran (`401`/`403`).
- **`app/Services/ActivityLogService.php`**: Pencatatan audit trail ke `t_log_aktivitas`.
- **`app/Services/Inventory/`**:
  - `DocumentNumberService`: Penomoran otomatis `SAL-`, `RCV-`, `TRF-`, `WST-`, `PI-YYYYMMDD-NNN`.
  - `StockLedgerService`: Pencatatan running balance (`saldo_ecer`) di `t_stock_ledger` serta pembalikan (`reverseByReferences`) saat dokumen di-*void*.
  - `VarianceService`: Agregasi `Begin + Receive + Trf In - Trf Out - Waste - Usage`, `Std. End Stock`, `PI Count`, `% Variance`, klasifikasi, dan `DOI`.
  - `ReportExportService`: Generator biner OOXML `.xlsx` dan multi-page PDF 1.4 (`.pdf`) tanpa ketergantungan eksternal.
- **`app/Http/Controllers/Api/V1/`**: `AuthController`, `UserController`, `ActivityLogController`, `ItemController`, `MenuController`, `OutletController`, `SupplierController`, `SaleController`, `ReceiptController`, `TransferController`, `WasteController`, `StockOpnameController`, `VarianceController`, `InventoryController`, `DashboardController`.
- **`app/Console/Commands/`**: `ImportOmoraMasterCommand` (`omora:import-master`) dan `SystemHealthCheckCommand` (`omora:preflight`).

---

## 3. Ringkasan Skema Basis Data (18 Tabel)

1. **Master Data (5 tabel):** `m_outlet`, `m_user`, `m_supplier`, `m_item`, `m_menu` (seluruhnya memakai kolom `is_active` untuk *soft-disable* dan proteksi `ON DELETE RESTRICT` pada relasi historis).
2. **Resep BOM (1 tabel):** `t_bom` dengan constraint unik `(menu_id, item_id)` dan validasi kesesuaian `satuan` terhadap `m_item.satuan_ecer`.
3. **Transaksi Inventaris (9 tabel):** `t_penjualan` + `t_penjualan_detail`, `t_penerimaan` + `t_penerimaan_detail`, `t_transfer` + `t_transfer_detail`, `t_waste`, `t_stock_opname` + `t_stock_opname_detail`.
4. **Stok & Audit (3 tabel):** `r_begin_stock`, `t_stock_ledger`, `t_log_aktivitas` (ditambah `personal_access_tokens` untuk Sanctum).

---

## 4. Rumus Bisnis Baku (Terverifikasi)

1. **Konversi Kemasan Utuh ke Ecer (M06 & M09):**
   $$\text{Total Ecer} = (\text{Qty Utuh} \times \text{pack\_standard}) + \text{Qty Ecer}$$
2. **Pemakaian Bahan Berdasarkan Penjualan (M05):**
   $$\text{Usage}_{\text{SKU}} = \sum (\text{Qty Menu Terjual}_{\text{posted}} \times \text{qty\_per\_porsi}_{\text{BOM}})$$
3. **Stok Akhir Standar (M10):**
   $$\text{Std. End Stock} = \max\left(0,\; \text{Begin} + \text{Receive} + \text{Trf In} - \text{Trf Out} - \text{Waste} - \text{Usage}\right)$$
4. **Variance & Klasifikasi (M10):**
   - $\text{Variance} = \text{PI Count} - \text{Std. End Stock}$
   - $\%\text{ Variance} = \frac{\text{Variance}}{\text{Std. End Stock}} \times 100\%$ (jika `Std. End Stock = 0` dan `PI Count > 0`, bernilai `100%`)
   - Klasifikasi berdasarkan $|\%\text{ Variance}|$: `0%` = `No Var`, `<= 5%` = `Low Var`, `<= 20%` = `Medium Var`, `> 20%` = `High Var`.
5. **Days of Inventory & Reorder (M11):**
   - $\text{DOI (hari)} = \frac{\text{Stok Saat Ini / PI Count}}{\text{Usage} / \text{Jumlah Hari Periode}}$
   - Status stok minimum: `KRITIS` (`<= 0` atau `<= 50%` stok minimum), `MENIPIS` (`<=` stok minimum), `AMAN` (`>` stok minimum).
   - Rekomendasi order kemasan utuh: $\lceil \max(0, \max(1.5 \times \text{stok\_minimum}, \text{rata\_usage} \times \text{target\_doi}) - \text{sisa\_stok}) / \text{pack\_standard} \rceil$.

---

## 5. Daftar Dokumen Pendukung Rilis v1.0

- Kontrak & Spesifikasi Endpoint API (65 rute `/api/v1`): [`docs/API_DESIGN.md`](API_DESIGN.md)
- Koleksi Pengujian API Postman: [`docs/OMORA.postman_collection.json`](OMORA.postman_collection.json)
- Desain Database & ERD: [`docs/database/DATABASE_DESIGN.md`](database/DATABASE_DESIGN.md), [`docs/database/ERD.md`](database/ERD.md), [`docs/database/schema.sql`](database/schema.sql)
- Log Perbaikan Bug System Testing (D2-08): [`docs/BUGFIX_LOG_D2-08.md`](BUGFIX_LOG_D2-08.md)
- Panduan Deployment & Migrasi Data Riil (D2-09): [`docs/DEPLOYMENT_GUIDE.md`](DEPLOYMENT_GUIDE.md)
- SOP Backup & Restore (Linux & Windows): [`docs/BACKUP_SOP.md`](BACKUP_SOP.md)
