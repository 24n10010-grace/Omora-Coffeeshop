<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>InvenKopi OMORA — Sistem Informasi Manajemen Inventaris</title>
    <link rel="icon" type="image/jpeg" href="{{ asset('images/omora-logo.jpg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/omora.css', 'resources/js/omora.js'])
</head>
<body>
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- SIDEBAR -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <div class="brand-lockup">
                <div class="brand-emblem">
                    <img src="{{ asset('images/omora-logo.jpg') }}" alt="OMORA Coffee" class="brand-logo-img">
                </div>
                <div>
                    <h1>InvenKopi</h1>
                    <span>OMORA Coffee</span>
                </div>
            </div>
        </div>

        @php
            $can = fn (string $sec) => in_array($sec, $allowedSections, true);
            $hasAny = fn (array $secs) => count(array_intersect($secs, $allowedSections)) > 0;
        @endphp
        <nav class="sidebar-scroll" aria-label="Navigasi Utama">
            @if ($can('dashboard'))
                <div class="nav-group">
                    <div class="nav-group-label">Ringkasan</div>
                    <button class="nav-btn" data-section="dashboard">
                        <span class="nav-btn-left">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/></svg>
                            <span>Dashboard</span>
                        </span>
                    </button>
                </div>
            @endif

            @if ($hasAny(['penjualan', 'penerimaan', 'transfer', 'waste', 'stock-opname']))
                <div class="nav-group">
                    <div class="nav-group-label">Operasional Harian</div>
                    @if ($can('penjualan'))
                        <button class="nav-btn" data-section="penjualan">
                            <span class="nav-btn-left">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                                <span>Penjualan &amp; Usage</span>
                            </span>
                        </button>
                    @endif
                    @if ($can('penerimaan'))
                        <button class="nav-btn" data-section="penerimaan">
                            <span class="nav-btn-left">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                                <span>Penerimaan Barang</span>
                            </span>
                        </button>
                    @endif
                    @if ($can('transfer'))
                        <button class="nav-btn" data-section="transfer">
                            <span class="nav-btn-left">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="m17 2 4 4-4 4"/><path d="M3 11v-1a4 4 0 0 1 4-4h14"/><path d="m7 22-4-4 4-4"/><path d="M21 13v1a4 4 0 0 1-4 4H3"/></svg>
                                <span>Transfer Stok</span>
                            </span>
                        </button>
                    @endif
                    @if ($can('waste'))
                        <button class="nav-btn" data-section="waste">
                            <span class="nav-btn-left">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
                                <span>Waste &amp; Spoilage</span>
                            </span>
                        </button>
                    @endif
                    @if ($can('stock-opname'))
                        <button class="nav-btn" data-section="stock-opname">
                            <span class="nav-btn-left">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="m9 11 3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                                <span>Stock Opname (PI)</span>
                            </span>
                            <span class="nav-badge" id="badgeDraftPi" style="display:none;">0</span>
                        </button>
                    @endif
                </div>
            @endif

            @if ($hasAny(['variance', 'rekomendasi-order']))
                <div class="nav-group">
                    <div class="nav-group-label">Analisis &amp; Laporan</div>
                    @if ($can('variance'))
                        <button class="nav-btn" data-section="variance">
                            <span class="nav-btn-left">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><line x1="18" x2="18" y1="20" y2="10"/><line x1="12" x2="12" y1="20" y2="4"/><line x1="6" x2="6" y1="20" y2="14"/></svg>
                                <span>Analisis Variance</span>
                            </span>
                            <span class="nav-badge danger" id="badgeHighVar" style="display:none;">0</span>
                        </button>
                    @endif
                    @if ($can('rekomendasi-order'))
                        <button class="nav-btn" data-section="rekomendasi-order">
                            <span class="nav-btn-left">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" x2="12" y1="9" y2="13"/><line x1="12" x2="12.01" y1="17" y2="17"/></svg>
                                <span>DOI &amp; Rekomendasi Order</span>
                            </span>
                            <span class="nav-badge" id="badgeOrderCount" style="display:none;">0</span>
                        </button>
                    @endif
                </div>
            @endif

            @if ($hasAny(['items', 'menus-bom', 'suppliers-outlets']))
                <div class="nav-group">
                    <div class="nav-group-label">Master Data</div>
                    @if ($can('items'))
                        <button class="nav-btn" data-section="items">
                            <span class="nav-btn-left">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
                                <span>Master Bahan (SKU)</span>
                            </span>
                        </button>
                    @endif
                    @if ($can('menus-bom'))
                        <button class="nav-btn" data-section="menus-bom">
                            <span class="nav-btn-left">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"/></svg>
                                <span>Menu &amp; Resep (BOM)</span>
                            </span>
                        </button>
                    @endif
                    @if ($can('suppliers-outlets'))
                        <button class="nav-btn" data-section="suppliers-outlets">
                            <span class="nav-btn-left">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                                <span>Supplier &amp; Outlet</span>
                            </span>
                        </button>
                    @endif
                </div>
            @endif

            @if ($can('users'))
                <div class="nav-group">
                    <div class="nav-group-label">Administrasi</div>
                    <button class="nav-btn" data-section="users">
                        <span class="nav-btn-left">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                            <span>Pengguna &amp; Log</span>
                        </span>
                    </button>
                </div>
            @endif
        </nav>

        <div class="sidebar-footer">
            <div class="user-chip">
                <div class="user-avatar" id="userAvatar">OM</div>
                <div class="user-meta">
                    <div class="u-name" id="userName">{{ $bootstrapData['user']['nama_lengkap'] }}</div>
                    <div class="u-role" id="userRole">{{ $bootstrapData['user']['role_label'] }}</div>
                </div>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn-logout" title="Keluar dari sistem" aria-label="Keluar">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/></svg>
                </button>
            </form>
        </div>
    </aside>

    <!-- MAIN SHELL -->
    <div class="main-shell">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Buka menu">
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="18" y2="18"/></svg>
                </button>
                <div class="page-heading">
                    <h2 id="pageTitle">Dashboard Inventaris</h2>
                    <p id="pageSubtitle">Ringkasan stok, pemakaian BOM, variance, dan ketahanan persediaan OMORA</p>
                </div>
            </div>

            <div class="topbar-right">
                <div class="search-box">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#8e7f75" stroke-width="2.3"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                    <input type="text" id="globalSearch" placeholder="Cari SKU, menu..." autocomplete="off">
                    <span class="search-kbd">Ctrl K</span>
                    <div class="search-dropdown" id="searchDropdown"></div>
                </div>

                <div class="outlet-select-wrap" title="Pilih Outlet Aktif">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                    <select id="outletSelect" class="outlet-select" aria-label="Pilih Outlet Aktif"></select>
                </div>

                <div class="outlet-select-wrap period-select-wrap" title="Pilih Bulan / Periode Laporan">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect width="18" height="18" x="3" y="4" rx="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                    <input type="month" id="periodeSelect" class="outlet-select period-select" aria-label="Periode Laporan">
                </div>

                <button type="button" class="icon-action-btn" id="refreshBtn" title="Muat ulang data terbaru" aria-label="Segarkan data">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/></svg>
                </button>

                @if ($can('rekomendasi-order'))
                    <button type="button" class="icon-action-btn" id="alertJumpBtn" title="Lihat peringatan stok menipis" aria-label="Peringatan stok">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                        <span class="alert-dot" id="topbarAlertDot" style="display:none;"></span>
                    </button>
                @endif
            </div>
        </header>

        <main class="canvas" id="appCanvas"></main>
    </div>

    <!-- SLIDE-OVER DRAWER -->
    <div class="drawer-backdrop" id="drawerBackdrop"></div>
    <aside class="drawer" id="drawer" aria-hidden="true">
        <div class="drawer-header">
            <div>
                <h3 class="card-title" id="drawerTitle">Formulir</h3>
                <p class="card-subtitle" id="drawerSubtitle"></p>
            </div>
            <button type="button" class="icon-action-btn" id="drawerCloseBtn" aria-label="Tutup panel">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" x2="6" y1="6" y2="18"/><line x1="6" x2="18" y1="6" y2="18"/></svg>
            </button>
        </div>
        <div class="drawer-body" id="drawerBody"></div>
        <div class="drawer-footer" id="drawerFooter"></div>
    </aside>

    <!-- TOAST STACK -->
    <div class="toast-stack" id="toastStack"></div>

    <script>
        window.__OMORA_INIT__ = {
            initialSection: @json($initialSection),
            bootstrap: @json($bootstrapData),
            exportUrl: @json(route('reports.variance.export')),
            csrfToken: @json(csrf_token()),
        };
    </script>
</body>
</html>

