# Log Perbaikan Bug Hasil System Testing (Aktivitas D2-08)

**Proyek:** InvenKopi — Sistem Informasi Manajemen Inventaris Coffeeshop OMORA  
**Divisi:** Divisi 2 — Database & Backend (PIC: Kirana Ayu Dwi Putri / 24.N1.0028)  
**Tanggal:** 2026-12-04  
**Referensi Deliverable:** `D2-08 — Perbaikan bug hasil system testing (paralel dengan pengujian)`

---

## Ringkasan Temuan & Perbaikan Bug

| ID Bug | Modul / Komponen | Deskripsi Masalah | Dampak | Perbaikan yang Diterapkan | Status |
|---|---|---|---|---|---|
| **BUG-01** | M09–M12 (`VarianceService::resolveEffectiveStock`) | Saat hasil hitungan fisik (PI Count) bernilai `0` (stok habis), pengecekan `$fallbackPiCount > 0` mengabaikan nilai `0` sehingga sistem mengambil saldo awal (`begin_stock`) dan gagal memicu alert `KRITIS`. | Stok habis tidak terdeteksi pada alert & dashboard. | Menambahkan penanda `has_pi_count` pada `VarianceService` dan mengubah kondisi menjadi `$fallbackPiCount !== null`. | SELESAI |
| **BUG-02** | M09 (`UpdateStockOpnameRequest`) | Aturan validasi `items.*.sku` memakai `required_with:items`, sehingga pembaruan draft Stock Opname yang hanya mengirim `item_id` ditolak dengan error `422`. | Gagal update draft opname via `item_id`. | Menyamakan aturan validasi dengan `StoreStockOpnameRequest` (`required_without:items.*.item_id` dan `required_without:items.*.sku`). | SELESAI |
| **BUG-03** | M09 (`StockOpnameController::update`) | Saat mengubah status draft menjadi `posted` dalam satu panggilan `PUT` dengan daftar item baru, relasi `details` belum di-refresh sebelum `recordStockOpname()`. | Penyesuaian `opname_adj` berpotensi memakai relasi lama. | Memanggil `$model->load('details')` sebelum `recordStockOpname()`. | SELESAI |
| **BUG-04** | M05–M09 (`Store*Request`) | Input `no_dokumen` kustom berhuruf kecil (mis. `wst-custom-01`) tidak dinormalisasi ke huruf kapital saat simpan, sedangkan endpoint `show`/`post`/`void` mencari huruf kapital (`404 Not Found`). | Dokumen tidak ditemukan setelah dibuat dengan kode huruf kecil. | Menambahkan normalisasi `strtoupper(trim(...))` pada `no_dokumen` di seluruh `Store*Request` (`Sale`, `Receipt`, `Transfer`, `Waste`, `StockOpname`). | SELESAI |
| **BUG-05** | M10–M12 (`VarianceService::resolveWindow`, Controllers) | Parameter `from` tanpa `to` diabaikan, rentang `from > to` atau format tanggal tidak valid memicu HTTP `500`, dan `outlet_id` yang tidak ada menghasilkan angka nol alih-alih `404`. | Filter laporan tidak konsisten & error penanganan input salah. | Mendukung filter satu sisi (`from` atau `to`), memvalidasi `from <= to` (`422`), dan memvalidasi keberadaan outlet via `Outlet::findOrFail()`. | SELESAI |
| **BUG-06** | M01 (`LoginRequest`) | Spasi di awal/akhir `username` saat login tidak di-trim sehingga ditolak dengan `401`. | Kegagalan login akibat spasi tidak disengaja di tablet barista. | Menambahkan `trim()` pada `username` di `LoginRequest::prepareForValidation()`. | SELESAI |
| **BUG-07** | M12 (`ReportExportService::buildVariancePdf`) | Karakter UTF-8 non-ASCII (seperti en-dash `–` pada `OMORA – Bar Utama`) dan daftar item > 45 baris terpotong/rusak pada ekspor PDF Type1 Courier. | Teks header PDF rusak & baris melebihi 1 halaman terpotong. | Menambahkan transliterasi WinAnsi/ASCII serta pemecahan halaman otomatis multi-page PDF (`/Count N`). | SELESAI |

---

## Verifikasi Pengujian Regresi & Konversi Satuan (Mitigasi Risiko R03)

- **Unit Test Konversi & Threshold Variance:** [UnitConversionAndVarianceTest.php](tests/Unit/Inventory/UnitConversionAndVarianceTest.php)
- **Feature Test Regresi D2-08:** [BugFixRegressionTest.php](tests/Feature/Api/BugFixRegressionTest.php)
- **Eksekusi Total Suite (`php artisan test`):** Seluruh pengujian unit & fitur lulus 100% setelah perbaikan final.
