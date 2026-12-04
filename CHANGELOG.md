# Changelog — InvenKopi OMORA

## [v1.0.0] — 2026-12-04 (Rilis Divisi 2 — Backend & Database)

### Fitur & Modul
- **D2-01 s.d. D2-04:** Setup environment Laravel 13, perancangan ERD & skema 18 tabel, seeder master & simulasi transaksi 7 hari (`MasterDataSeeder`, `DemoTransactionSeeder`), kontrak API v1.0, dan review desain teknis.
- **D2-05 (M01–M04):** Autentikasi Laravel Sanctum + RBAC (`owner`, `supervisor`, `staff`), CRUD user & log aktivitas (`t_log_aktivitas`), CRUD master item (`m_item`), CRUD menu & sinkronisasi resep BOM (`t_bom`), serta CRUD outlet & supplier.
- **D2-06 (M05–M08):** Transaksi penjualan & kalkulasi usage BOM otomatis, penerimaan barang dengan konversi `utuh -> ecer`, transfer stok antar-outlet (`trf_out` & `trf_in`), pencatatan waste, penomoran dokumen standar (`SAL-`, `RCV-`, `TRF-`, `WST-`), serta pencatatan mutasi saldo berjalan pada `t_stock_ledger` dengan dukungan `draft -> posted -> void`.
- **D2-07 (M09–M12):** Form Stock Opname (`PI-`) dengan *auto-calculate* `total_ecer` dan penyesuaian `opname_adj`, analisis variance stok & DOI, peringatan stok minimum (`KRITIS`/`MENIPIS`) & rekomendasi order kemasan utuh, ringkasan dashboard eksekutif, serta ekspor laporan `.xlsx` dan `.pdf`.
- **D2-08:** Perbaikan 7 bug hasil audit & system testing (`BUG-01` s.d. `BUG-07`), pengujian unit konversi satuan (`R03`), serta pengujian regresi penuh.
- **D2-09:** Perangkat deployment & migrasi data riil (`php artisan omora:import-master`, `php artisan omora:preflight`), templat CSV master data, panduan deployment, serta skrip backup/restore Linux (`.sh`) & Windows PowerShell (`.ps1`).
- **D2-10:** Pengujian UAT end-to-end berbasis token Bearer riil (`EndToEndUatWorkflowTest`) dan finalisasi dokumentasi teknis `v1.0`.
