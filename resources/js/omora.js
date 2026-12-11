/* ============================================================================
   InvenKopi OMORA — Interactive SPA Engine (Modul M01 - M12)
   Tanpa emoji; dilengkapi micro-interactions, live calculation, dan RBAC penuh.
   ============================================================================ */

const INIT = window.__OMORA_INIT__;
let STATE = INIT.bootstrap;
let CURRENT_SECTION = INIT.initialSection || 'dashboard';

const UI = {
    varianceFilter: 'ALL',
    itemTypeFilter: 'ALL',
    piTypeFilter: 'ALL',
    menuCatFilter: 'ALL',
    salesTab: 'input',       // 'input' | 'usage' | 'bom' | 'history'
    supOutletTab: 'suppliers',
    usersTab: 'accounts',
    periode: STATE.filters?.periode || todayISO().slice(0, 7),
    targetHari: STATE.filters?.target_hari || 7,
    hariPeriode: STATE.filters?.hari_periode || 7,
    outletId: STATE.filters?.outlet_id || 1,
    itemQuery: '',
    menuQuery: '',
    logQuery: '',
    highlightKey: null,
    piDraftValues: {},       // item_id -> { utuh, ecer }
    salesDraftQty: {},       // menu_id -> qty
};

const SECTION_META = {
    'dashboard':         { title: 'Dashboard Inventaris', subtitle: 'Ringkasan stok, pemakaian bahan, selisih opname, dan ketahanan persediaan OMORA' },
    'penjualan':         { title: 'Penjualan & Pemakaian Bahan', subtitle: 'Input penjualan menu dan hitung otomatis pemakaian bahan baku sesuai resep' },
    'penerimaan':        { title: 'Penerimaan Barang', subtitle: 'Catat barang masuk dari supplier dengan konversi otomatis satuan kemasan ke ecer' },
    'transfer':          { title: 'Transfer Stok Antar Lokasi', subtitle: 'Kelola perpindahan stok masuk dan keluar antara Bar Utama dan Gudang' },
    'waste':             { title: 'Waste & Spoilage', subtitle: 'Pencatatan bahan terbuang, kedaluwarsa, tumpah, atau kalibrasi beserta alasannya' },
    'stock-opname':      { title: 'Stock Opname (Hitung Fisik)', subtitle: 'Input sisa fisik stok per bahan (kemasan utuh + ecer) dan persetujuan Supervisor' },
    'variance':          { title: 'Analisis Variance (Selisih Stok)', subtitle: 'Perbandingan stok hitungan sistem terhadap stok fisik nyata beserta ketahanan stok' },
    'rekomendasi-order': { title: 'Stok Minimum & Rekomendasi Order', subtitle: 'Peringatan bahan menipis, perkiraan hari tahan stok (DOI), dan saran pembelian' },
    'items':             { title: 'Master Bahan Baku (SKU)', subtitle: 'Daftar bahan baku & kemasan, isi per kemasan, dan batas stok minimum' },
    'menus-bom':         { title: 'Menu & Resep Takaran (BOM)', subtitle: 'Pengelolaan menu minuman/makanan dan takaran bahan baku per porsi' },
    'suppliers-outlets': { title: 'Master Supplier & Outlet', subtitle: 'Data pemasok bahan baku dan lokasi outlet/gudang operasional OMORA' },
    'users':             { title: 'Pengguna & Log Aktivitas', subtitle: 'Manajemen akun sesuai peran dan catatan riwayat aktivitas sistem' },
};

// ----------------------------
// Helpers
// ----------------------------
const esc = (str) => String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');

const fmtNum = (val, decimals = 0) => {
    const n = Number(val ?? 0);
    if (Number.isNaN(n)) return '0';
    return n.toLocaleString('id-ID', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    });
};

const fmtRp = (val) => 'Rp ' + fmtNum(val, 0);

const todayISO = () => {
    const d = new Date();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${d.getFullYear()}-${m}-${day}`;
};

const initials = (name) => {
    const parts = String(name || 'OM').replace(/\(.*?\)/g, '').trim().split(/\s+/);
    return ((parts[0]?.[0] || '') + (parts[1]?.[0] || parts[0]?.[1] || '')).toUpperCase();
};

const varianceBadge = (status) => {
    const map = {
        'No Var':     'badge-ok',
        'Low Var':    'badge-low',
        'Medium Var': 'badge-med',
        'High Var':   'badge-high',
    };
    return `<span class="badge ${map[status] || 'badge-neutral'}"><span class="badge-dot"></span>${esc(status)}</span>`;
};

const stockBadge = (status) => {
    const map = {
        'Aman':    'badge-ok',
        'Menipis': 'badge-med',
        'Kritis':  'badge-high',
    };
    return `<span class="badge ${map[status] || 'badge-neutral'}"><span class="badge-dot"></span>${esc(status)}</span>`;
};

const typeTag = (t) => `<span class="badge type-${String(t || 'dry').toLowerCase()}">${esc(t)}</span>`;

const flashEl = (el) => {
    if (!el) return;
    el.classList.remove('value-flash');
    void el.offsetWidth;
    el.classList.add('value-flash');
    setTimeout(() => el.classList.remove('value-flash'), 340);
};

// Animated count-up for KPI values
function animateCounters(scope = document) {
    scope.querySelectorAll('[data-count]').forEach((el) => {
        const target = parseFloat(el.dataset.count);
        const decimals = parseInt(el.dataset.decimals || '0', 10);
        if (Number.isNaN(target)) return;
        const duration = 520;
        const start = performance.now();

        const step = (now) => {
            const p = Math.min(1, (now - start) / duration);
            const eased = 1 - Math.pow(1 - p, 3);
            el.textContent = fmtNum(target * eased, decimals);
            if (p < 1) requestAnimationFrame(step);
            else el.textContent = fmtNum(target, decimals);
        };
        requestAnimationFrame(step);
    });
}

// Toast Notification (No Emoji, crisp SVG + progress drain)
function showToast(message, isError = false) {
    const stack = document.getElementById('toastStack');
    const toast = document.createElement('div');
    toast.className = 'toast' + (isError ? ' error' : '');
    const icon = isError
        ? '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#ffb4ab" stroke-width="2.3"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>'
        : '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#7fe3b1" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>';

    toast.innerHTML = `${icon}<span>${esc(message)}</span><span class="toast-bar"></span>`;
    stack.appendChild(toast);

    setTimeout(() => {
        toast.style.transition = 'opacity 0.25s ease, transform 0.25s ease';
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(8px)';
        setTimeout(() => toast.remove(), 260);
    }, 3600);
}

// API Fetch Wrapper
async function apiRequest(url, method = 'GET', body = null) {
    const opts = {
        method,
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': INIT.csrfToken,
        },
        credentials: 'same-origin',
    };
    if (body !== null) {
        opts.headers['Content-Type'] = 'application/json';
        opts.body = JSON.stringify(body);
    }

    const res = await fetch(url, opts);
    const data = await res.json().catch(() => ({ success: false, message: 'Respon server tidak valid.' }));

    if (!res.ok) {
        const firstErr = data.errors ? Object.values(data.errors).flat()[0] : null;
        throw new Error(firstErr || data.message || `Terjadi kesalahan (${res.status}).`);
    }

    return data;
}

function syncPeriodeFromDate(dateStr) {
    if (typeof dateStr === 'string' && /^\d{4}-\d{2}/.test(dateStr)) {
        const nextPeriode = dateStr.slice(0, 7);
        if (nextPeriode !== UI.periode) {
            UI.periode = nextPeriode;
        }
    }
}

async function refreshState(silent = false) {
    const refreshBtn = document.getElementById('refreshBtn');
    const canvas = document.getElementById('appCanvas');
    refreshBtn?.classList.add('spinning');
    canvas?.classList.add('is-loading');
    try {
        const params = new URLSearchParams({
            outlet_id: String(UI.outletId),
            periode: UI.periode || STATE.filters?.periode || todayISO().slice(0, 7),
            hari_periode: String(UI.hariPeriode),
            target_hari: String(UI.targetHari),
        });
        const res = await apiRequest(`/app-api/state?${params.toString()}`);
        STATE = res.data;
        UI.periode = STATE.filters?.periode || UI.periode;
        syncShellBadges();
        renderSection(CURRENT_SECTION, false);
        if (!silent) showToast('Data inventaris berhasil diperbarui.');
    } catch (err) {
        showToast(err.message, true);
    } finally {
        refreshBtn?.classList.remove('spinning');
        canvas?.classList.remove('is-loading');
    }
}

// ----------------------------
// Drawer Controller
// ----------------------------
const drawerEl = document.getElementById('drawer');
const drawerBackdrop = document.getElementById('drawerBackdrop');
const drawerTitle = document.getElementById('drawerTitle');
const drawerSubtitle = document.getElementById('drawerSubtitle');
const drawerBody = document.getElementById('drawerBody');
const drawerFooter = document.getElementById('drawerFooter');

function openDrawer({ title, subtitle = '', bodyHtml, footerHtml = '' }) {
    drawerTitle.textContent = title;
    drawerSubtitle.textContent = subtitle;
    drawerBody.innerHTML = bodyHtml;
    drawerFooter.innerHTML = footerHtml;
    drawerBackdrop.classList.add('open');
    drawerEl.classList.add('open');
    drawerEl.setAttribute('aria-hidden', 'false');
}

function closeDrawer() {
    drawerBackdrop.classList.remove('open');
    drawerEl.classList.remove('open');
    drawerEl.setAttribute('aria-hidden', 'true');
}

function openConfirmDrawer({ title, subtitle = '', message, confirmLabel = 'Ya, Lanjutkan', confirmClass = 'btn-primary', onConfirm }) {
    openDrawer({
        title,
        subtitle,
        bodyHtml: `<p style="font-size:13.5px; line-height:1.6; color:var(--ink-700);">${esc(message)}</p>`,
        footerHtml: `
            <button type="button" class="btn btn-outline" id="confirmCancelBtn">Batal</button>
            <button type="button" class="btn ${confirmClass}" id="confirmOkBtn">${esc(confirmLabel)}</button>
        `,
    });
    document.getElementById('confirmCancelBtn')?.addEventListener('click', closeDrawer);
    document.getElementById('confirmOkBtn')?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        btn.classList.add('is-loading');
        try {
            await onConfirm();
            closeDrawer();
        } catch (err) {
            showToast(err.message, true);
            btn.classList.remove('is-loading');
        }
    });
}

document.getElementById('drawerCloseBtn')?.addEventListener('click', closeDrawer);
drawerBackdrop?.addEventListener('click', closeDrawer);
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        closeDrawer();
        document.getElementById('searchDropdown')?.classList.remove('open');
    }
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        document.getElementById('globalSearch')?.focus();
    }
});

// ----------------------------
// Shell Navigation & Badges
// ----------------------------
const isAllowedSection = (sec) => {
    const list = STATE.allowed_sections || Object.keys(SECTION_META);
    return list.includes(sec);
};

function syncShellBadges() {
    const u = STATE.user;
    document.getElementById('userAvatar').textContent = initials(u.nama_lengkap);
    document.getElementById('userName').textContent = u.nama_lengkap;
    document.getElementById('userRole').textContent = u.role_label;

    const kpi = STATE.dashboard.kpi;
    const badgeDraft = document.getElementById('badgeDraftPi');
    const badgeHigh = document.getElementById('badgeHighVar');
    const badgeOrder = document.getElementById('badgeOrderCount');
    const topDot = document.getElementById('topbarAlertDot');

    if (badgeDraft) {
        badgeDraft.style.display = kpi.draft_opname_count > 0 ? '' : 'none';
        badgeDraft.textContent = kpi.draft_opname_count;
    }
    if (badgeHigh) {
        badgeHigh.style.display = kpi.high_var_count > 0 ? '' : 'none';
        badgeHigh.textContent = kpi.high_var_count;
    }

    const alertTotal = kpi.stok_kritis_count + kpi.stok_menipis_count;
    if (badgeOrder) {
        badgeOrder.style.display = kpi.perlu_order_count > 0 ? '' : 'none';
        badgeOrder.textContent = kpi.perlu_order_count;
    }
    if (topDot) {
        topDot.style.display = alertTotal > 0 ? '' : 'none';
    }

    // Outlet dropdown & periode selector
    const outletSelect = document.getElementById('outletSelect');
    if (outletSelect) {
        outletSelect.innerHTML = STATE.outlets
            .filter((o) => o.is_active)
            .map((o) => `<option value="${o.id}" ${Number(o.id) === Number(UI.outletId) ? 'selected' : ''}>${esc(o.nama_outlet)}</option>`)
            .join('');
    }
    const periodeSelect = document.getElementById('periodeSelect');
    if (periodeSelect && UI.periode) {
        periodeSelect.value = UI.periode;
    }
}

function navigateTo(section, pushHistory = true) {
    const allowed = STATE.allowed_sections || Object.keys(SECTION_META);
    if (!SECTION_META[section] || !allowed.includes(section)) {
        section = allowed[0] || 'dashboard';
    }
    CURRENT_SECTION = section;

    document.querySelectorAll('.nav-btn').forEach((btn) => {
        btn.classList.toggle('active', btn.dataset.section === section);
    });

    const meta = SECTION_META[section];
    if (section === 'dashboard' && STATE.user.role === 'staff') {
        document.getElementById('pageTitle').textContent = 'Dashboard Operasional Barista';
        document.getElementById('pageSubtitle').textContent = 'Ringkasan shift harian, status stok bahan di bar, dan akses cepat operasional';
    } else {
        document.getElementById('pageTitle').textContent = meta.title;
        document.getElementById('pageSubtitle').textContent = meta.subtitle;
    }

    if (pushHistory && window.location.pathname !== '/' + section) {
        window.history.pushState({ section }, '', '/' + section);
    }

    closeMobileSidebar();
    renderSection(section, true);
}

function closeMobileSidebar() {
    document.getElementById('sidebar')?.classList.remove('mobile-open');
    document.getElementById('sidebarOverlay')?.classList.remove('open');
}

document.getElementById('mobileMenuBtn')?.addEventListener('click', () => {
    document.getElementById('sidebar')?.classList.toggle('mobile-open');
    document.getElementById('sidebarOverlay')?.classList.toggle('open');
});
document.getElementById('sidebarOverlay')?.addEventListener('click', closeMobileSidebar);

document.querySelectorAll('.nav-btn').forEach((btn) => {
    btn.addEventListener('click', () => navigateTo(btn.dataset.section));
});

document.getElementById('outletSelect')?.addEventListener('change', (e) => {
    UI.outletId = Number(e.target.value);
    UI.piDraftValues = {};
    refreshState(false);
});

document.getElementById('periodeSelect')?.addEventListener('change', (e) => {
    if (e.target.value) {
        UI.periode = e.target.value;
        refreshState(false);
    }
});

document.getElementById('refreshBtn')?.addEventListener('click', () => refreshState(false));
document.getElementById('alertJumpBtn')?.addEventListener('click', () => navigateTo('rekomendasi-order'));

window.addEventListener('popstate', (e) => {
    const sec = e.state?.section || window.location.pathname.replace(/^\//, '') || 'dashboard';
    navigateTo(sec, false);
});

// Global Search (Ctrl+K)
const searchInput = document.getElementById('globalSearch');
const searchDropdown = document.getElementById('searchDropdown');

searchInput?.addEventListener('input', () => {
    const q = searchInput.value.trim().toLowerCase();
    if (!q) {
        searchDropdown.classList.remove('open');
        return;
    }

    const hits = [];
    if (isAllowedSection('items')) {
        STATE.items.forEach((it) => {
            if (it.sku.toLowerCase().includes(q) || it.nama_item.toLowerCase().includes(q)) {
                hits.push({ title: `${it.sku} — ${it.nama_item}`, sub: `Master Bahan (${it.tipe_material})`, section: 'items', key: it.sku });
            }
        });
    }
    if (isAllowedSection('menus-bom')) {
        STATE.bom.menus.forEach((m) => {
            if (m.kode_menu.toLowerCase().includes(q) || m.nama_menu.toLowerCase().includes(q)) {
                hits.push({ title: `${m.kode_menu} — ${m.nama_menu}`, sub: `Menu & Resep (${m.kategori})`, section: 'menus-bom', key: m.kode_menu });
            }
        });
    }
    if (isAllowedSection('suppliers-outlets')) {
        STATE.suppliers.forEach((s) => {
            if (s.nama_supplier.toLowerCase().includes(q) || s.kode_supplier.toLowerCase().includes(q)) {
                hits.push({ title: s.nama_supplier, sub: `Supplier (${s.kode_supplier})`, section: 'suppliers-outlets', key: s.kode_supplier, tab: 'suppliers' });
            }
        });
    }
    if (isAllowedSection('stock-opname')) {
        STATE.opnames.forEach((o) => {
            if (o.no_dokumen.toLowerCase().includes(q)) {
                hits.push({ title: o.no_dokumen, sub: `Stock Opname (${o.status})`, section: 'stock-opname', key: o.no_dokumen });
            }
        });
    }

    if (!hits.length) {
        searchDropdown.innerHTML = `<div class="empty-state" style="padding:14px;">Tidak ada hasil untuk "${esc(q)}".</div>`;
    } else {
        searchDropdown.innerHTML = hits.slice(0, 8).map((h) => `
            <button type="button" class="search-result-item" data-jump="${h.section}" data-hit-key="${esc(h.key || '')}" data-hit-tab="${esc(h.tab || '')}">
                <div>
                    <div class="search-result-title">${esc(h.title)}</div>
                    <div class="search-result-sub">${esc(h.sub)}</div>
                </div>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#8e7f75" stroke-width="2.2"><polyline points="9 18 15 12 9 6"/></svg>
            </button>
        `).join('');
        searchDropdown.querySelectorAll('[data-jump]').forEach((el) => {
            el.addEventListener('click', () => {
                searchDropdown.classList.remove('open');
                searchInput.value = '';
                const sec = el.dataset.jump;
                UI.highlightKey = el.dataset.hitKey || null;
                if (sec === 'items') {
                    UI.itemTypeFilter = 'ALL';
                    UI.itemQuery = '';
                } else if (sec === 'menus-bom') {
                    UI.menuCatFilter = 'ALL';
                    UI.menuQuery = '';
                } else if (sec === 'suppliers-outlets' && el.dataset.hitTab) {
                    UI.supOutletTab = el.dataset.hitTab;
                }
                navigateTo(sec);
            });
        });
    }
    searchDropdown.classList.add('open');
});

document.addEventListener('click', (e) => {
    if (!e.target.closest('.search-box')) {
        searchDropdown?.classList.remove('open');
    }
});

// ----------------------------
// Master Renderer Router
// ----------------------------
function renderSection(section, animate = true) {
    const canvas = document.getElementById('appCanvas');
    let html = '';

    switch (section) {
        case 'dashboard':         html = renderDashboard(); break;
        case 'penjualan':         html = renderPenjualan(); break;
        case 'penerimaan':        html = renderPenerimaan(); break;
        case 'transfer':          html = renderTransfer(); break;
        case 'waste':             html = renderWaste(); break;
        case 'stock-opname':      html = renderStockOpname(); break;
        case 'variance':          html = renderVariance(); break;
        case 'rekomendasi-order': html = renderRekomendasiOrder(); break;
        case 'items':             html = renderItems(); break;
        case 'menus-bom':         html = renderMenusBom(); break;
        case 'suppliers-outlets': html = renderSuppliersOutlets(); break;
        case 'users':             html = renderUsers(); break;
        default:                  html = renderDashboard(); break;
    }

    canvas.innerHTML = `<div class="view-panel">${html}</div>`;
    bindSectionEvents(section);
    if (animate) animateCounters(canvas);

    if (UI.highlightKey) {
        const target = Array.from(canvas.querySelectorAll('[data-search-key]'))
            .find((el) => el.dataset.searchKey === UI.highlightKey);
        UI.highlightKey = null;
        if (target) {
            target.classList.add('row-highlight');
            target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }
}

// ============================================================================
// VIEW 1: DASHBOARD (M12 — Executive untuk Owner/Supervisor, Operasional untuk Barista)
// ============================================================================
function renderBaristaDashboard() {
    const d = STATE.dashboard;
    const kpi = d.kpi;
    const op = d.latest_opname;
    const wasteCount = STATE.waste.length;
    const lowItems = d.low_stock_alerts || [];
    const topMenus = d.top_menus || [];

    return `
        <div class="kpi-grid">
            <div class="kpi-card" data-jump="penjualan">
                <div class="kpi-top">
                    <span class="kpi-label">Total Menu Terjual</span>
                    <span class="kpi-icon caramel">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                    </span>
                </div>
                <div>
                    <div class="kpi-value" data-count="${kpi.total_porsi}">${fmtNum(kpi.total_porsi)}</div>
                    <div class="kpi-sub">Porsi terjual pada outlet aktif</div>
                </div>
            </div>

            <div class="kpi-card ${lowItems.length > 0 ? 'is-alert' : ''}" data-jump="items">
                <div class="kpi-top">
                    <span class="kpi-label">Bahan Perlu Diwaspadai</span>
                    <span class="kpi-icon warn">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" x2="12" y1="9" y2="13"/><line x1="12" x2="12.01" y1="17" y2="17"/></svg>
                    </span>
                </div>
                <div>
                    <div class="kpi-value" data-count="${lowItems.length}">${lowItems.length}</div>
                    <div class="kpi-sub">${kpi.stok_kritis_count} kritis, ${kpi.stok_menipis_count} mulai menipis di bar</div>
                </div>
            </div>

            <div class="kpi-card" data-jump="penerimaan">
                <div class="kpi-top">
                    <span class="kpi-label">Dokumen Penerimaan</span>
                    <span class="kpi-icon ok">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                    </span>
                </div>
                <div>
                    <div class="kpi-value" data-count="${kpi.penerimaan_count}">${kpi.penerimaan_count}</div>
                    <div class="kpi-sub">Penerimaan barang dari supplier</div>
                </div>
            </div>

            <div class="kpi-card" data-jump="waste">
                <div class="kpi-top">
                    <span class="kpi-label">Catatan Waste</span>
                    <span class="kpi-icon danger">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
                    </span>
                </div>
                <div>
                    <div class="kpi-value" data-count="${wasteCount}">${wasteCount}</div>
                    <div class="kpi-sub">Kejadian bahan terbuang tercatat</div>
                </div>
            </div>
        </div>

        <!-- Barista Quick Action Ribbon -->
        <div class="card" style="padding: 16px 20px; display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap;">
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <span class="badge badge-neutral">Status Form PI Terakhir</span>
                <span style="font-size:12.5px; font-weight:600; color:var(--ink-700);">
                    ${op ? `<span class="mono">${esc(op.no_dokumen)}</span> (${esc(op.tanggal)}) — ${op.status === 'posted' ? '<strong style="color:var(--status-ok-text);">Sudah Disetujui Supervisor</strong>' : '<strong style="color:var(--status-med-text);">Draft (Menunggu Approval)</strong>'}` : 'Belum ada Stock Opname pada outlet ini'}
                </span>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <button class="btn btn-caramel btn-sm" data-jump="stock-opname">Mulai Stock Opname (PI)</button>
                <button class="btn btn-primary btn-sm" data-jump="penjualan">Input Penjualan Shift</button>
                <button class="btn btn-outline btn-sm" data-jump="penerimaan">Catat Penerimaan</button>
                <button class="btn btn-outline btn-sm" data-jump="waste">Catat Waste</button>
            </div>
        </div>

        <!-- 2-Column Operational Workspace -->
        <div class="grid-2">
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Bahan Stok Menipis di Bar</div>
                        <div class="card-subtitle">Segera infokan Supervisor jika bahan di bawah ini mendekati habis</div>
                    </div>
                    <button class="btn btn-soft btn-sm" data-jump="items">Lihat Semua SKU</button>
                </div>
                <div class="alert-list">
                    ${lowItems.length ? lowItems.slice(0, 6).map((r) => `
                        <div class="alert-row">
                            <div>
                                <div style="font-weight:700; font-size:13px;"><span class="mono" style="color:var(--ink-500); margin-right:6px;">${esc(r.sku)}</span>${esc(r.nama_item)}</div>
                                <div style="font-size:11.5px; color:var(--ink-500); margin-top:2px;">
                                    Sisa Fisik: <strong class="mono">${fmtNum(r.has_pi ? r.pi_count : r.std_end_stock)} ${esc(r.satuan)}</strong> | Min: <span class="mono">${fmtNum(r.stok_minimum)} ${esc(r.satuan)}</span>
                                </div>
                            </div>
                            <div>${stockBadge(r.status_stok)}</div>
                        </div>
                    `).join('') : '<div class="empty-state">Seluruh stok bahan di bar dalam kondisi aman.</div>'}
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Referensi Cepat Menu &amp; Takaran BOM</div>
                        <div class="card-subtitle">Panduan cepat komposisi resep per porsi untuk menjaga konsistensi bar</div>
                    </div>
                    <button class="btn btn-soft btn-sm" data-jump="menus-bom">Semua Resep</button>
                </div>
                <div class="alert-list">
                    ${topMenus.length ? topMenus.map((m) => `
                        <div class="alert-row" style="flex-direction:column; align-items:flex-start; gap:7px;">
                            <div style="width:100%; display:flex; justify-content:space-between; align-items:center;">
                                <strong style="font-size:13px;"><span class="mono" style="color:var(--caramel-600); margin-right:6px;">${esc(m.kode_menu)}</span>${esc(m.nama_menu)}</strong>
                                <span class="badge badge-neutral mono">${fmtNum(m.terjual)} porsi</span>
                            </div>
                            <div class="bom-chip-list">
                                ${m.resep.map((r) => `<span class="bom-chip"><span class="mono">${esc(r.sku)}</span> ${fmtNum(r.qty_per_porsi)} ${esc(r.satuan)}</span>`).join('')}
                            </div>
                        </div>
                    `).join('') : '<div class="empty-state">Belum ada data menu aktif.</div>'}
                </div>
            </div>
        </div>
    `;
}

function renderDashboard() {
    if (STATE.user.role === 'staff') {
        return renderBaristaDashboard();
    }

    const d = STATE.dashboard;
    const kpi = d.kpi;
    const vc = d.variance_counts;
    const totalSku = Math.max(1, kpi.total_sku);
    const p = STATE.permissions;

    // SVG Donut segments
    const radius = 52;
    const circumference = 2 * Math.PI * radius;
    const segments = [
        { key: 'No Var',     label: 'No Var. (0%)',        count: vc.no_var,     color: '#291C0E' },
        { key: 'Low Var',    label: 'Low Var. (<= 5%)',    count: vc.low_var,    color: '#A78D78' },
        { key: 'Medium Var', label: 'Medium Var. (<=20%)', count: vc.medium_var, color: '#6E473B' },
        { key: 'High Var',   label: 'High Var. (> 20%)',   count: vc.high_var,   color: '#9E2A1F' },
    ];

    let offset = 0;
    const svgSegments = segments.map((s) => {
        const len = (s.count / totalSku) * circumference;
        const dash = `${len} ${circumference - len}`;
        const curOffset = -offset;
        offset += len;
        return `<circle class="donut-segment" data-var-jump="${s.key}" data-var-count="${s.count}" data-var-label="${s.key}"
            cx="72" cy="72" r="${radius}" fill="none" stroke="${s.color}" stroke-width="15"
            stroke-dasharray="${dash}" stroke-dashoffset="${curOffset}" transform="rotate(-90 72 72)" />`;
    }).join('');

    const op = d.latest_opname;

    return `
        <div class="kpi-grid">
            <div class="kpi-card" ${isAllowedSection('items') ? 'data-jump="items"' : 'data-jump="variance"'}>
                <div class="kpi-top">
                    <span class="kpi-label">Total Material Aktif</span>
                    <span class="kpi-icon ok">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/></svg>
                    </span>
                </div>
                <div>
                    <div class="kpi-value" data-count="${kpi.total_sku}">${kpi.total_sku}</div>
                    <div class="kpi-sub">SKU terdaftar dengan pack standard</div>
                </div>
            </div>

            <div class="kpi-card" data-jump="penjualan">
                <div class="kpi-top">
                    <span class="kpi-label">Total Menu Terjual</span>
                    <span class="kpi-icon caramel">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                    </span>
                </div>
                <div>
                    <div class="kpi-value" data-count="${kpi.total_porsi}">${fmtNum(kpi.total_porsi)}</div>
                    <div class="kpi-sub">Porsi terjual (periode ${UI.hariPeriode} hari)</div>
                </div>
            </div>

            <div class="kpi-card ${kpi.high_var_count > 0 ? 'is-alert' : ''}" data-jump="variance">
                <div class="kpi-top">
                    <span class="kpi-label">Item High Variance</span>
                    <span class="kpi-icon danger">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" x2="18" y1="20" y2="10"/><line x1="12" x2="12" y1="20" y2="4"/><line x1="6" x2="6" y1="20" y2="14"/></svg>
                    </span>
                </div>
                <div>
                    <div class="kpi-value" data-count="${kpi.high_var_count}">${kpi.high_var_count}</div>
                    <div class="kpi-sub">${kpi.medium_var_count} item Medium Variance perlu tinjauan</div>
                </div>
            </div>

            <div class="kpi-card ${kpi.stok_kritis_count > 0 ? 'is-alert' : ''}" data-jump="rekomendasi-order">
                <div class="kpi-top">
                    <span class="kpi-label">Stok Kritis &amp; Menipis</span>
                    <span class="kpi-icon warn">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" x2="12" y1="9" y2="13"/><line x1="12" x2="12.01" y1="17" y2="17"/></svg>
                    </span>
                </div>
                <div>
                    <div class="kpi-value" data-count="${kpi.stok_kritis_count + kpi.stok_menipis_count}">${kpi.stok_kritis_count + kpi.stok_menipis_count}</div>
                    <div class="kpi-sub">${kpi.stok_kritis_count} kritis, ${kpi.perlu_order_count} SKU disarankan order</div>
                </div>
            </div>
        </div>

        <!-- Quick Actions Ribbon -->
        <div class="card" style="padding: 14px 18px; display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <span class="badge badge-neutral">Status PI Terakhir</span>
                <span style="font-size:12.5px; font-weight:600; color:var(--ink-700);">
                    ${op ? `<span class="mono">${esc(op.no_dokumen)}</span> (${esc(op.tanggal)}) oleh ${esc(op.petugas)} — ${op.status === 'posted' ? '<strong style="color:var(--status-ok-text);">Posted</strong>' : '<strong style="color:var(--status-med-text);">Menunggu Persetujuan</strong>'}` : 'Belum ada Stock Opname pada outlet ini'}
                </span>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                ${p.input_opname ? `<button class="btn btn-caramel btn-sm" data-jump="stock-opname">Mulai Stock Opname (PI)</button>` : ''}
                ${p.input_transactions ? `<button class="btn btn-outline btn-sm" data-jump="penjualan">Input Penjualan</button>` : ''}
                <button class="btn btn-primary btn-sm" data-jump="variance">Lihat Laporan Variance</button>
                <a class="btn btn-outline btn-sm" href="${INIT.exportUrl}?outlet_id=${UI.outletId}&periode=${encodeURIComponent(UI.periode)}&hari_periode=${UI.hariPeriode}&target_hari=${UI.targetHari}">Ekspor CSV</a>
            </div>
        </div>

        <!-- Middle Analytical Grid -->
        <div class="grid-3">
            <!-- Donut Klasifikasi Variance -->
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Distribusi Klasifikasi Selisih</div>
                        <div class="card-subtitle">Klik kategori untuk membuka rincian Analisis Selisih</div>
                    </div>
                </div>
                <div class="donut-layout">
                    <div class="donut-svg-wrap">
                        <svg viewBox="0 0 144 144" width="144" height="144">${svgSegments}</svg>
                        <div class="donut-center">
                            <strong id="donutCenterVal">${kpi.total_sku}</strong>
                            <span id="donutCenterLbl">Total SKU</span>
                        </div>
                    </div>
                    <div class="legend-stack">
                        ${segments.map((s) => `
                            <button type="button" class="legend-btn" data-var-jump="${s.key}">
                                <span class="legend-left">
                                    <span class="legend-swatch" style="background:${s.color};"></span>
                                    <span>${s.label}</span>
                                </span>
                                <span class="mono" style="font-weight:700;">${s.count}</span>
                            </button>
                        `).join('')}
                    </div>
                </div>
            </div>

            <!-- Top 5 Pemakaian Bahan (BOM Usage) -->
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Top 5 Pemakaian Bahan (Usage BOM)</div>
                        <div class="card-subtitle">Akumulasi pemakaian dari penjualan menu periode ${UI.hariPeriode} hari</div>
                    </div>
                    <button class="btn btn-soft btn-sm" data-jump="penjualan">Rincian</button>
                </div>
                <div class="bar-list">
                    ${d.top_usage.map((u, idx) => `
                        <div>
                            <div class="bar-row-top">
                                <span style="font-weight:700; color:var(--ink-900);"><span class="mono" style="color:var(--ink-400); margin-right:6px;">${esc(u.sku)}</span>${esc(u.nama_item)}</span>
                                <span class="mono" style="font-weight:700; color:var(--espresso-800);">${fmtNum(u.usage)} ${esc(u.satuan)}</span>
                            </div>
                            <div class="bar-track">
                                <div class="bar-fill" style="width:${Math.max(4, u.pct)}%; animation-delay:${idx * 70}ms;"></div>
                            </div>
                        </div>
                    `).join('')}
                </div>
            </div>

            <!-- Aktivitas Terbaru -->
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Aktivitas Sistem Terbaru</div>
                        <div class="card-subtitle">Catatan aktivitas pengguna secara real-time</div>
                    </div>
                    ${isAllowedSection('users') ? '<button class="btn btn-soft btn-sm" data-jump="users">Semua</button>' : ''}
                </div>
                <div class="feed-list">
                    ${d.recent_logs.length ? d.recent_logs.slice(0, 6).map((l) => `
                        <div class="feed-item">
                            <span class="feed-dot"></span>
                            <div style="min-width:0;">
                                <div style="font-weight:700; color:var(--ink-900);">${esc(l.modul)} <span class="badge badge-neutral" style="margin-left:4px; font-size:9.5px; padding:1px 6px;">${esc(l.aksi)}</span></div>
                                <div style="color:var(--ink-500); margin-top:2px;">${esc(l.keterangan)}</div>
                                <div style="color:var(--ink-400); font-size:10.5px; margin-top:2px;">${esc(l.user)} - ${esc(l.created_at)}</div>
                            </div>
                        </div>
                    `).join('') : '<div class="empty-state">Belum ada log aktivitas tercatat.</div>'}
                </div>
            </div>
        </div>

        <!-- Bottom Actionable Alerts -->
        <div class="grid-2">
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Item High &amp; Medium Variance</div>
                        <div class="card-subtitle">Selisih di atas 5% antara PI Count dan Std. End Stock</div>
                    </div>
                    <button class="btn btn-outline btn-sm" data-jump="variance">Analisis Lengkap</button>
                </div>
                <div class="alert-list">
                    ${d.high_medium_alerts.length ? d.high_medium_alerts.map((r) => `
                        <div class="alert-row">
                            <div>
                                <div style="font-weight:700; font-size:13px;"><span class="mono" style="color:var(--ink-500); margin-right:6px;">${esc(r.sku)}</span>${esc(r.nama_item)}</div>
                                <div style="font-size:11.5px; color:var(--ink-500); margin-top:2px;">
                                    Std. End: <span class="mono">${fmtNum(r.std_end_stock)}</span> | PI: <span class="mono">${fmtNum(r.pi_count)}</span> ${esc(r.satuan)}
                                </div>
                            </div>
                            <div style="text-align:right;">
                                <div class="mono" style="font-weight:700; color:var(--status-high-text); margin-bottom:4px;">${r.variance > 0 ? '+' : ''}${fmtNum(r.variance)} (${r.persen_variance > 0 ? '+' : ''}${r.persen_variance}%)</div>
                                ${varianceBadge(r.status)}
                            </div>
                        </div>
                    `).join('') : '<div class="empty-state">Seluruh item berada dalam batas toleransi variance.</div>'}
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Peringatan Stok Menipis &amp; DOI Rendah</div>
                        <div class="card-subtitle">Prioritas pemesanan ulang ke supplier (target ${UI.targetHari} hari)</div>
                    </div>
                    <button class="btn btn-outline btn-sm" data-jump="rekomendasi-order">Daftar Order</button>
                </div>
                <div class="alert-list">
                    ${d.low_stock_alerts.length ? d.low_stock_alerts.slice(0, 6).map((r) => `
                        <div class="alert-row">
                            <div>
                                <div style="font-weight:700; font-size:13px;"><span class="mono" style="color:var(--ink-500); margin-right:6px;">${esc(r.sku)}</span>${esc(r.nama_item)}</div>
                                <div style="font-size:11.5px; color:var(--ink-500); margin-top:2px;">
                                    Stok Aktual: <span class="mono">${fmtNum(r.has_pi ? r.pi_count : r.std_end_stock)} ${esc(r.satuan)}</span> | DOI: <strong class="mono">${r.doi_hari !== null ? r.doi_hari + ' hari' : '-'}</strong>
                                </div>
                            </div>
                            <div style="text-align:right;">
                                <div style="margin-bottom:4px;">${stockBadge(r.status_stok)}</div>
                                <div class="mono" style="font-size:11.5px; font-weight:700; color:var(--espresso-800);">Order: ${r.rekomendasi_order_utuh} ${esc(r.satuan_utuh)}</div>
                            </div>
                        </div>
                    `).join('') : '<div class="empty-state">Semua stok bahan baku dalam kondisi aman.</div>'}
                </div>
            </div>
        </div>
    `;
}

// ============================================================================
// VIEW 2: PENJUALAN & USAGE (M05)
// ============================================================================
function renderPenjualan() {
    const canInput = STATE.permissions.input_transactions;
    const menus = STATE.bom.menus;
    const bomLines = STATE.bom.bom_lines;

    if (!canInput && UI.salesTab === 'input') {
        UI.salesTab = 'usage';
    }

    const tabs = `
        <div class="pill-bar">
            ${canInput ? `<button class="pill ${UI.salesTab === 'input' ? 'active' : ''}" data-sales-tab="input">Input Penjualan Shift</button>` : ''}
            <button class="pill ${UI.salesTab === 'usage' ? 'active' : ''}" data-sales-tab="usage">Ringkasan Pemakaian Bahan</button>
            <button class="pill ${UI.salesTab === 'bom' ? 'active' : ''}" data-sales-tab="bom">Rincian Resep &amp; Pemakaian</button>
            <button class="pill ${UI.salesTab === 'history' ? 'active' : ''}" data-sales-tab="history">Riwayat Dokumen (${STATE.penjualan.length})</button>
        </div>
    `;

    let body = '';
    if (UI.salesTab === 'input' && canInput) {
        body = `
            <div class="grid-asymmetric">
                <div class="card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">Catat Penjualan Menu Harian</div>
                            <div class="card-subtitle">Atur jumlah porsi terjual; pemakaian bahan baku (BOM) dihitung otomatis secara live</div>
                        </div>
                    </div>
                    <div class="field-grid" style="margin-bottom:16px;">
                        <div class="field">
                            <label>Tanggal Penjualan</label>
                            <input type="date" id="salesTanggal" class="input" value="${todayISO()}">
                        </div>
                        <div class="field">
                            <label>Shift Operasional</label>
                            <select id="salesShift" class="select">
                                <option value="pagi">Shift Pagi</option>
                                <option value="siang" selected>Shift Siang</option>
                                <option value="malam">Shift Malam</option>
                            </select>
                        </div>
                        <div class="field full">
                            <label>Catatan (Opsional)</label>
                            <input type="text" id="salesCatatan" class="input" placeholder="Contoh: Penjualan akhir pekan / promo kopi susu">
                        </div>
                    </div>

                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Kode</th>
                                    <th>Nama Menu</th>
                                    <th>Kategori</th>
                                    <th class="text-right">Harga</th>
                                    <th class="text-right">Qty Terjual (Porsi)</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${menus.map((m) => `
                                    <tr>
                                        <td class="mono" style="font-weight:700;">${esc(m.kode_menu)}</td>
                                        <td style="font-weight:700;">${esc(m.nama_menu)}</td>
                                        <td><span class="badge badge-neutral">${esc(m.kategori)}</span></td>
                                        <td class="text-right mono">${fmtRp(m.harga)}</td>
                                        <td class="text-right">
                                            <div class="stepper">
                                                <button type="button" class="stepper-btn" data-sale-step="-1" data-menu-id="${m.id}">-</button>
                                                <input type="number" min="0" step="1" class="stepper-input sale-qty-input" data-menu-id="${m.id}" value="${UI.salesDraftQty[m.id] || 0}">
                                                <button type="button" class="stepper-btn" data-sale-step="1" data-menu-id="${m.id}">+</button>
                                            </div>
                                        </td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>

                    <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:16px;">
                        <button type="button" class="btn btn-outline" id="resetSalesBtn">Reset Jumlah</button>
                        <button type="button" class="btn btn-primary" id="submitSalesBtn">Simpan &amp; Hitung Usage</button>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">Pratinjau Pemakaian Bahan (Live BOM)</div>
                            <div class="card-subtitle">Rumus: Qty Terjual x Qty per Porsi BOM</div>
                        </div>
                    </div>
                    <div id="liveBomPreview"></div>
                </div>
            </div>
        `;
    } else if (UI.salesTab === 'usage') {
        body = `
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Total Pemakaian Bahan Baku (Material Usage)</div>
                        <div class="card-subtitle">Akumulasi otomatis dari seluruh penjualan posted pada outlet aktif</div>
                    </div>
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Tipe</th>
                                <th>SKU</th>
                                <th>Nama Material</th>
                                <th class="text-right">Total Usage Periode</th>
                                <th class="text-right">Rata-rata / Hari</th>
                                <th>UoM</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${STATE.variance.map((r) => `
                                <tr>
                                    <td>${typeTag(r.tipe_material)}</td>
                                    <td class="mono" style="font-weight:700;">${esc(r.sku)}</td>
                                    <td style="font-weight:600;">${esc(r.nama_item)}</td>
                                    <td class="text-right mono" style="font-weight:700;">${fmtNum(r.usage)}</td>
                                    <td class="text-right mono">${fmtNum(r.rata_usage_harian, 1)}</td>
                                    <td class="mono">${esc(r.satuan)}</td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            </div>
        `;
    } else if (UI.salesTab === 'bom') {
        body = `
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Rincian Resep &amp; Pemakaian per Menu</div>
                        <div class="card-subtitle">Perhitungan otomatis: Jumlah Terjual x Takaran Resep per Porsi</div>
                    </div>
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Kode Menu</th>
                                <th>Nama Menu</th>
                                <th>SKU Bahan</th>
                                <th>Nama Bahan</th>
                                <th class="text-right">Takaran / Porsi</th>
                                <th><span class="th-tip" title="Unit of Measure (Satuan Ecer)">Satuan</span></th>
                                <th class="text-right">Terjual</th>
                                <th class="text-right">Total Pakai</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${bomLines.map((b) => `
                                <tr>
                                    <td class="mono" style="font-weight:700;">${esc(b.kode_menu)}</td>
                                    <td style="font-weight:600;">${esc(b.nama_menu)}</td>
                                    <td class="mono">${esc(b.sku)}</td>
                                    <td>${esc(b.nama_item)}</td>
                                    <td class="text-right mono">${fmtNum(b.qty_per_porsi, 0)}</td>
                                    <td class="mono">${esc(b.satuan)}</td>
                                    <td class="text-right mono">${fmtNum(b.terjual)}</td>
                                    <td class="text-right mono" style="font-weight:700; color:var(--espresso-800);">${fmtNum(b.usage)}</td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            </div>
        `;
    } else {
        body = `
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Riwayat Dokumen Penjualan</div>
                        <div class="card-subtitle">Klik rincian untuk melihat komposisi menu terjual per dokumen</div>
                    </div>
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>No. Dokumen</th>
                                <th>Tanggal</th>
                                <th>Shift</th>
                                <th>Petugas</th>
                                <th class="text-right">Total Porsi</th>
                                <th class="text-right">Nilai Penjualan</th>
                                <th>Status</th>
                                <th class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${STATE.penjualan.length ? STATE.penjualan.map((p) => `
                                <tr>
                                    <td class="mono" style="font-weight:700;">${esc(p.no_dokumen)}</td>
                                    <td>${esc(p.tanggal_fmt)}</td>
                                    <td style="text-transform:capitalize;">${esc(p.shift)}</td>
                                    <td>${esc(p.user)}</td>
                                    <td class="text-right mono" style="font-weight:700;">${fmtNum(p.total_porsi)}</td>
                                    <td class="text-right mono">${fmtRp(p.total_nilai)}</td>
                                    <td><span class="badge badge-ok">${esc(p.status)}</span></td>
                                    <td class="text-right"><button class="btn btn-outline btn-sm" data-sale-detail="${p.id}">Rincian</button></td>
                                </tr>
                            `).join('') : '<tr><td colspan="8" class="empty-state">Belum ada transaksi penjualan pada outlet ini.</td></tr>'}
                        </tbody>
                    </table>
                </div>
            </div>
        `;
    }

    return `${!canInput ? '<div class="readonly-banner">Mode baca untuk Owner. Input penjualan shift dilakukan oleh Supervisor atau Barista.</div>' : ''}${tabs}${body}`;
}

function updateLiveBomPreview() {
    const box = document.getElementById('liveBomPreview');
    if (!box) return;

    const totals = {};
    let totalPorsi = 0;
    let totalOmzet = 0;

    STATE.bom.menus.forEach((m) => {
        const qty = Number(UI.salesDraftQty[m.id] || 0);
        if (qty <= 0) return;
        totalPorsi += qty;
        totalOmzet += qty * m.harga;
        m.resep.forEach((r) => {
            if (!totals[r.sku]) {
                totals[r.sku] = { sku: r.sku, nama: r.nama_item, satuan: r.satuan, qty: 0 };
            }
            totals[r.sku].qty += qty * r.qty_per_porsi;
        });
    });

    const rows = Object.values(totals).sort((a, b) => b.qty - a.qty);
    if (!rows.length) {
        box.innerHTML = `<div class="empty-state">Masukkan jumlah porsi menu di sebelah kiri untuk melihat estimasi pemakaian bahan baku secara otomatis.</div>`;
        return;
    }

    box.innerHTML = `
        <div style="display:flex; justify-content:space-between; padding:12px 14px; background:var(--cream-50); border:1px solid var(--cream-200); border-radius:12px; margin-bottom:14px;">
            <div>
                <div style="font-size:11px; color:var(--ink-500); font-weight:700;">TOTAL PORSI</div>
                <div class="mono" style="font-size:20px; font-weight:700;">${fmtNum(totalPorsi)}</div>
            </div>
            <div style="text-align:right;">
                <div style="font-size:11px; color:var(--ink-500); font-weight:700;">ESTIMASI OMZET</div>
                <div class="mono" style="font-size:20px; font-weight:700; color:var(--espresso-800);">${fmtRp(totalOmzet)}</div>
            </div>
        </div>
        <div class="alert-list">
            ${rows.map((r) => `
                <div class="alert-row">
                    <div>
                        <div style="font-weight:700; font-size:12.5px;">${esc(r.nama)}</div>
                        <div class="mono" style="font-size:11px; color:var(--ink-500);">${esc(r.sku)}</div>
                    </div>
                    <span class="calc-pill value-flash">${fmtNum(r.qty)} ${esc(r.satuan)}</span>
                </div>
            `).join('')}
        </div>
    `;
}

// ============================================================================
// VIEW 3: PENERIMAAN BARANG (M06)
// ============================================================================
function renderPenerimaan() {
    const canInput = STATE.permissions.input_transactions;
    return `
        ${!canInput ? `<div class="readonly-banner">Mode baca untuk Owner. Pencatatan penerimaan barang dilakukan oleh Supervisor atau Staf Gudang/Barista.</div>` : ''}
        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title">Riwayat Penerimaan Barang (Receive)</div>
                    <div class="card-subtitle">Barang masuk dari supplier otomatis menambah saldo stok dan tercatat pada kartu stok</div>
                </div>
                ${canInput ? `<button class="btn btn-primary" id="btnAddReceive">+ Catat Penerimaan</button>` : ''}
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>No. Dokumen</th>
                            <th>Tanggal</th>
                            <th>Supplier</th>
                            <th>Petugas</th>
                            <th class="text-center">Jumlah SKU</th>
                            <th>Catatan</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${STATE.penerimaan.length ? STATE.penerimaan.map((p) => `
                            <tr>
                                <td class="mono" style="font-weight:700;">${esc(p.no_dokumen)}</td>
                                <td>${esc(p.tanggal_fmt)}</td>
                                <td style="font-weight:600;">${esc(p.supplier)}</td>
                                <td>${esc(p.user)}</td>
                                <td class="text-center"><span class="badge badge-low">${p.jumlah_sku} SKU</span></td>
                                <td style="color:var(--ink-500);">${esc(p.catatan || '-')}</td>
                                <td class="text-right"><button class="btn btn-outline btn-sm" data-rcv-detail="${p.id}">Rincian</button></td>
                            </tr>
                        `).join('') : '<tr><td colspan="7" class="empty-state">Belum ada dokumen penerimaan barang pada outlet ini.</td></tr>'}
                    </tbody>
                </table>
            </div>
        </div>
    `;
}

// ============================================================================
// VIEW 4: TRANSFER STOK (M07)
// ============================================================================
function renderTransfer() {
    const canInput = STATE.permissions.input_transactions;
    return `
        ${!canInput ? `<div class="readonly-banner">Mode baca untuk Owner. Perpindahan stok antar lokasi dicatat oleh Supervisor atau Staf.</div>` : ''}
        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title">Riwayat Transfer Stok (Trf. In / Trf. Out)</div>
                    <div class="card-subtitle">Mengurangi stok outlet asal dan menambah stok outlet tujuan secara atomik</div>
                </div>
                ${canInput ? `<button class="btn btn-primary" id="btnAddTransfer">+ Catat Transfer Stok</button>` : ''}
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>No. Dokumen</th>
                            <th>Tanggal</th>
                            <th>Arah</th>
                            <th>Outlet Asal</th>
                            <th>Outlet Tujuan</th>
                            <th>Bahan &amp; Jumlah</th>
                            <th>Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${STATE.transfer.length ? STATE.transfer.map((t) => `
                            <tr>
                                <td class="mono" style="font-weight:700;">${esc(t.no_dokumen)}</td>
                                <td>${esc(t.tanggal_fmt)}</td>
                                <td><span class="badge ${t.arah === 'Trf. In' ? 'badge-ok' : 'badge-med'}">${esc(t.arah)}</span></td>
                                <td>${esc(t.outlet_asal)}</td>
                                <td>${esc(t.outlet_tujuan)}</td>
                                <td>
                                    ${t.details.map((d) => `<span class="bom-chip"><span class="mono">${esc(d.sku)}</span> ${fmtNum(d.qty_ecer)} ${esc(d.satuan_ecer)}</span>`).join(' ')}
                                </td>
                                <td style="color:var(--ink-500);">${esc(t.catatan || '-')}</td>
                            </tr>
                        `).join('') : '<tr><td colspan="7" class="empty-state">Belum ada riwayat transfer stok.</td></tr>'}
                    </tbody>
                </table>
            </div>
        </div>
    `;
}

// ============================================================================
// VIEW 5: WASTE & SPOILAGE (M08)
// ============================================================================
function renderWaste() {
    const canInput = STATE.permissions.input_transactions;
    const wasteSummary = STATE.variance.filter((r) => r.waste > 0);

    return `
        ${!canInput ? `<div class="readonly-banner">Mode baca untuk Owner. Pencatatan waste harian dilakukan oleh Barista/Staf atau Supervisor.</div>` : ''}
        <div class="grid-asymmetric">
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Riwayat Waste &amp; Spoilage</div>
                        <div class="card-subtitle">Catatan bahan terbuang yang otomatis memengaruhi Std. End Stock</div>
                    </div>
                    ${canInput ? `<button class="btn btn-primary" id="btnAddWaste">+ Catat Waste</button>` : ''}
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>No. Dokumen</th>
                                <th>Tanggal</th>
                                <th>Bahan (SKU)</th>
                                <th class="text-right">Jumlah</th>
                                <th>Alasan</th>
                                <th>Petugas</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${STATE.waste.length ? STATE.waste.map((w) => `
                                <tr>
                                    <td class="mono" style="font-weight:700;">${esc(w.no_dokumen)}</td>
                                    <td>${esc(w.tanggal_fmt)}</td>
                                    <td><span class="mono" style="color:var(--ink-500); margin-right:6px;">${esc(w.sku)}</span><strong>${esc(w.nama_item)}</strong></td>
                                    <td class="text-right mono" style="font-weight:700; color:var(--status-high-text);">-${fmtNum(w.qty_ecer)} ${esc(w.satuan_ecer)}</td>
                                    <td><span class="badge badge-med">${esc(w.alasan)}</span></td>
                                    <td>${esc(w.user)}</td>
                                </tr>
                            `).join('') : '<tr><td colspan="6" class="empty-state">Belum ada catatan waste pada outlet ini.</td></tr>'}
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Total Waste per Material</div>
                        <div class="card-subtitle">Akumulasi bahan terbuang pada periode berjalan</div>
                    </div>
                </div>
                <div class="alert-list">
                    ${wasteSummary.length ? wasteSummary.map((r) => `
                        <div class="alert-row">
                            <div>
                                <div style="font-weight:700; font-size:13px;">${esc(r.nama_item)}</div>
                                <div class="mono" style="font-size:11px; color:var(--ink-500);">${esc(r.sku)}</div>
                            </div>
                            <span class="badge badge-high mono">${fmtNum(r.waste)} ${esc(r.satuan)}</span>
                        </div>
                    `).join('') : '<div class="empty-state">Tidak ada waste tercatat pada periode ini.</div>'}
                </div>
            </div>
        </div>
    `;
}

// ============================================================================
// VIEW 6: STOCK OPNAME / FORM PI (M09)
// ============================================================================
function renderStockOpname() {
    const canInput = STATE.permissions.input_opname;
    const canApprove = STATE.permissions.approve_opname;

    // Seed draft inputs from latest posted PI counts for convenience
    STATE.variance.forEach((r) => {
        if (!UI.piDraftValues[r.item_id]) {
            UI.piDraftValues[r.item_id] = {
                utuh: r.sisa_utuh_terakhir || 0,
                ecer: r.sisa_ecer_terakhir || 0,
            };
        }
    });

    const filteredRows = STATE.variance.filter((r) => UI.piTypeFilter === 'ALL' || r.tipe_material === UI.piTypeFilter);

    return `
        ${canInput ? `
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Form Hitung Fisik — Physical Inventory (PI Form)</div>
                        <div class="card-subtitle">Rumus otomatis: Total Ecer = (Sisa Utuh x Pack Standard) + Sisa Ecer. Tekan Enter untuk pindah ke baris berikutnya.</div>
                    </div>
                    <div style="display:flex; gap:10px; align-items:center;">
                        <input type="date" id="piTanggal" class="input" style="width:auto;" value="${todayISO()}">
                    </div>
                </div>

                <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px;">
                    <div class="pill-bar">
                        ${['ALL', 'DRY', 'FRS', 'FRZ', 'PKG'].map((cat) => {
                            const cnt = cat === 'ALL' ? STATE.variance.length : STATE.variance.filter((r) => r.tipe_material === cat).length;
                            const label = cat === 'ALL' ? 'Semua Kategori' : cat;
                            return `<button type="button" class="pill ${UI.piTypeFilter === cat ? 'active' : ''}" data-pi-filter="${cat}">${label} <span class="pill-count">${cnt}</span></button>`;
                        }).join('')}
                    </div>
                    <input type="text" id="piCatatan" class="input" style="max-width:300px;" placeholder="Catatan stock opname (mis. Akhir shift malam)">
                </div>

                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>SKU</th>
                                <th>Nama Material</th>
                                <th>Tipe</th>
                                <th>Pack Standard</th>
                                <th class="text-right">Sisa Utuh</th>
                                <th class="text-right">Sisa Ecer</th>
                                <th class="text-right">Total Fisik (Ecer)</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${filteredRows.map((r) => {
                                const cur = UI.piDraftValues[r.item_id] || { utuh: 0, ecer: 0 };
                                const total = (Number(cur.utuh) * Number(r.pack_standard)) + Number(cur.ecer);
                                return `
                                    <tr data-pi-row="${r.item_id}" data-pack="${r.pack_standard}" data-uom="${esc(r.satuan)}">
                                        <td class="mono" style="font-weight:700;">${esc(r.sku)}</td>
                                        <td style="font-weight:600;">${esc(r.nama_item)}</td>
                                        <td>${typeTag(r.tipe_material)}</td>
                                        <td class="mono" style="color:var(--ink-500);">1 ${esc(r.satuan_utuh)} = ${fmtNum(r.pack_standard)} ${esc(r.satuan)}</td>
                                        <td class="text-right">
                                            <div class="stepper">
                                                <button type="button" class="stepper-btn" data-pi-step="-1" data-field="utuh" data-item="${r.item_id}">-</button>
                                                <input type="number" min="0" step="1" class="stepper-input pi-num-input" data-field="utuh" data-item="${r.item_id}" value="${cur.utuh}">
                                                <button type="button" class="stepper-btn" data-pi-step="1" data-field="utuh" data-item="${r.item_id}">+</button>
                                            </div>
                                        </td>
                                        <td class="text-right">
                                            <div class="stepper">
                                                <button type="button" class="stepper-btn" data-pi-step="-10" data-field="ecer" data-item="${r.item_id}">-</button>
                                                <input type="number" min="0" step="any" class="stepper-input pi-num-input" data-field="ecer" data-item="${r.item_id}" value="${cur.ecer}">
                                                <button type="button" class="stepper-btn" data-pi-step="10" data-field="ecer" data-item="${r.item_id}">+</button>
                                            </div>
                                        </td>
                                        <td class="text-right">
                                            <span class="calc-pill" id="piTotal-${r.item_id}">${fmtNum(total)} ${esc(r.satuan)}</span>
                                        </td>
                                    </tr>
                                `;
                            }).join('')}
                        </tbody>
                    </table>
                </div>

                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-top:16px;">
                    <span style="font-size:12px; color:var(--ink-500);">
                        ${STATE.user.role === 'staff' ? 'Submit dari Barista akan masuk sebagai Draft untuk ditinjau dan disetujui Supervisor.' : 'Sebagai Supervisor, Anda dapat langsung memposting hasil PI ke laporan Variance.'}
                    </span>
                    <div style="display:flex; gap:10px;">
                        <button type="button" class="btn btn-outline" id="btnSavePiDraft">Simpan sebagai Draft</button>
                        <button type="button" class="btn btn-caramel" id="btnSubmitPi">
                            ${canApprove ? 'Submit &amp; Post ke Variance' : 'Submit ke Supervisor'}
                        </button>
                    </div>
                </div>
            </div>
        ` : `<div class="readonly-banner">Mode baca untuk Owner. Input Form PI dilakukan oleh Barista dan disetujui oleh Supervisor.</div>`}

        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title">Riwayat Dokumen Stock Opname (PI)</div>
                    <div class="card-subtitle">Dokumen berstatus Draft dapat disetujui oleh Supervisor agar langsung memperbarui laporan Variance</div>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>No. Dokumen</th>
                            <th>Tanggal PI</th>
                            <th>Petugas</th>
                            <th class="text-center">Jumlah SKU</th>
                            <th>Status</th>
                            <th>Catatan</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${STATE.opnames.length ? STATE.opnames.map((o) => `
                            <tr data-search-key="${esc(o.no_dokumen)}">
                                <td class="mono" style="font-weight:700;">${esc(o.no_dokumen)}</td>
                                <td>${esc(o.tanggal_fmt)}</td>
                                <td>${esc(o.user)}</td>
                                <td class="text-center"><span class="badge badge-neutral">${o.jumlah_sku} SKU</span></td>
                                <td><span class="badge ${o.status === 'posted' ? 'badge-ok' : 'badge-med'}"><span class="badge-dot"></span>${o.status === 'posted' ? 'Posted' : 'Draft (Menunggu Approval)'}</span></td>
                                <td style="color:var(--ink-500);">${esc(o.catatan || '-')}</td>
                                <td class="text-right" style="white-space:nowrap;">
                                    <button class="btn btn-outline btn-sm" data-pi-detail="${o.id}">Detail</button>
                                    ${canApprove && o.status === 'draft' ? `<button class="btn btn-primary btn-sm" data-pi-approve="${o.id}" style="margin-left:6px;">Setujui &amp; Post</button>` : ''}
                                </td>
                            </tr>
                        `).join('') : '<tr><td colspan="7" class="empty-state">Belum ada riwayat Stock Opname.</td></tr>'}
                    </tbody>
                </table>
            </div>
        </div>
    `;
}

// ============================================================================
// VIEW 7: ANALISIS VARIANCE STOK (M10 - Sesuai Proto Variance)
// ============================================================================
function renderVariance() {
    const vc = STATE.dashboard.variance_counts;
    const rows = STATE.variance.filter((r) => UI.varianceFilter === 'ALL' || r.status === UI.varianceFilter);

    return `
        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title">Laporan Selisih Stok (Variance) &amp; Ketahanan Persediaan</div>
                    <div class="card-subtitle">Perbandingan stok hitungan sistem dengan stok fisik nyata (Opname) pada periode ${esc(UI.periode)}</div>
                </div>
                <div class="no-print" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                    <label style="font-size:12px; font-weight:700; color:var(--ink-500);">Periode (hari):</label>
                    <input type="number" id="varianceDaysInput" class="input mono" style="width:74px; padding:7px 10px;" min="1" max="365" value="${UI.hariPeriode}">
                    <button type="button" class="btn btn-soft btn-sm" id="applyVarianceDays">Terapkan</button>
                    <button type="button" class="btn btn-outline btn-sm" onclick="window.print()">Cetak Laporan</button>
                    <a class="btn btn-primary btn-sm" href="${INIT.exportUrl}?outlet_id=${UI.outletId}&periode=${encodeURIComponent(UI.periode)}&hari_periode=${UI.hariPeriode}&target_hari=${UI.targetHari}">Ekspor CSV</a>
                </div>
            </div>

            <div class="pill-bar no-print" style="margin-bottom:16px;">
                <button class="pill ${UI.varianceFilter === 'ALL' ? 'active' : ''}" data-var-filter="ALL">Semua <span class="pill-count">${STATE.variance.length}</span></button>
                <button class="pill ${UI.varianceFilter === 'No Var' ? 'active' : ''}" data-var-filter="No Var">No Var. <span class="pill-count">${vc.no_var}</span></button>
                <button class="pill ${UI.varianceFilter === 'Low Var' ? 'active' : ''}" data-var-filter="Low Var">Low Var. <span class="pill-count">${vc.low_var}</span></button>
                <button class="pill ${UI.varianceFilter === 'Medium Var' ? 'active' : ''}" data-var-filter="Medium Var">Medium Var. <span class="pill-count">${vc.medium_var}</span></button>
                <button class="pill ${UI.varianceFilter === 'High Var' ? 'active' : ''}" data-var-filter="High Var">High Var. <span class="pill-count">${vc.high_var}</span></button>
            </div>

            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Tipe</th>
                            <th>SKU</th>
                            <th>Nama Bahan</th>
                            <th><span class="th-tip" title="Unit of Measure: satuan pemakaian ecer (G, ML, PC)">UoM</span></th>
                            <th class="text-right"><span class="th-tip" title="Stok awal pada awal bulan periode">Begin</span></th>
                            <th class="text-right"><span class="th-tip" title="Total barang masuk dari supplier">Receive</span></th>
                            <th class="text-right"><span class="th-tip" title="Stok masuk dari transfer cabang/gudang lain">Trf. In</span></th>
                            <th class="text-right"><span class="th-tip" title="Stok keluar karena ditransfer ke cabang lain">Trf. Out</span></th>
                            <th class="text-right"><span class="th-tip" title="Total bahan terbuang / tumpah / rusak">Waste</span></th>
                            <th class="text-right"><span class="th-tip" title="Total bahan terpakai dari penjualan menu (sesuai resep)">Usage</span></th>
                            <th class="text-right"><span class="th-tip" title="Stok Akhir Standar hitungan sistem">Std. End</span></th>
                            <th class="text-right"><span class="th-tip" title="Physical Inventory Count: sisa fisik nyata hasil Stock Opname">PI Count</span></th>
                            <th class="text-right"><span class="th-tip" title="Selisih (PI Count - Std. End)">Var.</span></th>
                            <th class="text-right"><span class="th-tip" title="Persentase selisih terhadap Std. End">% Var.</span></th>
                            <th>Status</th>
                            <th class="text-right"><span class="th-tip" title="Days of Inventory: perkiraan berapa hari stok masih cukup">DOI (Hari)</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        ${rows.map((r) => `
                            <tr>
                                <td>${typeTag(r.tipe_material)}</td>
                                <td class="mono" style="font-weight:700;">${esc(r.sku)}</td>
                                <td style="font-weight:600; white-space:nowrap;">${esc(r.nama_item)}</td>
                                <td class="mono">${esc(r.satuan)}</td>
                                <td class="text-right mono">${fmtNum(r.begin_stock)}</td>
                                <td class="text-right mono">${fmtNum(r.receive)}</td>
                                <td class="text-right mono">${fmtNum(r.trf_in)}</td>
                                <td class="text-right mono">${fmtNum(r.trf_out)}</td>
                                <td class="text-right mono">${fmtNum(r.waste)}</td>
                                <td class="text-right mono">${fmtNum(r.usage)}</td>
                                <td class="text-right mono" style="font-weight:700;">${fmtNum(r.std_end_stock)}</td>
                                <td class="text-right mono" style="font-weight:700;">${fmtNum(r.pi_count)}</td>
                                <td class="text-right mono" style="font-weight:700; color:${r.variance < 0 ? 'var(--status-high-text)' : (r.variance > 0 ? 'var(--status-ok-text)' : 'var(--ink-500)')};">${r.variance > 0 ? '+' : ''}${fmtNum(r.variance)}</td>
                                <td class="text-right mono" style="font-weight:700;">${r.persen_variance > 0 ? '+' : ''}${r.persen_variance.toFixed(1)}%</td>
                                <td>${varianceBadge(r.status)}</td>
                                <td class="text-right mono" style="font-weight:700;">${r.doi_hari !== null ? r.doi_hari.toFixed(1) : '-'}</td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            </div>

            <p style="margin-top:14px; font-size:11.5px; color:var(--ink-500); line-height:1.55;">
                <strong>Keterangan Klasifikasi:</strong> No Var. = 0% | Low Var. = sampai 5% | Medium Var. = di atas 5% s.d. 20% | High Var. = di atas 20% (nilai absolut).
                DOI = PI Count / (Usage periode / ${UI.hariPeriode} hari).
            </p>
        </div>
    `;
}

// ============================================================================
// VIEW 8: STOK MINIMUM, DOI & REKOMENDASI ORDER (M11)
// ============================================================================
function computeOrderRows(targetHari) {
    return STATE.variance.map((r) => {
        const stokAktual = r.has_pi ? r.pi_count : r.std_end_stock;
        const targetEcer = Math.max(r.stok_minimum, r.rata_usage_harian * targetHari);
        const kurangEcer = Math.max(0, targetEcer - stokAktual);
        const reqUtuh = kurangEcer > 0 ? Math.ceil(kurangEcer / Math.max(1, r.pack_standard)) : 0;
        return { ...r, stokAktual, targetEcer, kurangEcer, reqUtuh };
    }).sort((a, b) => (a.doi_hari ?? 999) - (b.doi_hari ?? 999));
}

function renderOrderTableRows(computed) {
    return computed.map((r) => `
        <tr>
            <td class="mono" style="font-weight:700;">${esc(r.sku)}</td>
            <td style="font-weight:600;">${esc(r.nama_item)} <div class="mono" style="font-size:10.5px; color:var(--ink-400);">1 ${esc(r.satuan_utuh)} = ${fmtNum(r.pack_standard)} ${esc(r.satuan)}</div></td>
            <td class="text-right mono" style="font-weight:700;">${fmtNum(r.stokAktual)} ${esc(r.satuan)}</td>
            <td class="text-right mono">${fmtNum(r.stok_minimum)} ${esc(r.satuan)}</td>
            <td class="text-right mono">${fmtNum(r.rata_usage_harian, 1)}</td>
            <td class="text-right mono" style="font-weight:700; color:${r.doi_hari !== null && r.doi_hari <= 1.5 ? 'var(--status-high-text)' : 'var(--ink-900)'};">${r.doi_hari !== null ? r.doi_hari.toFixed(1) : '-'}</td>
            <td>${stockBadge(r.status_stok)}</td>
            <td class="text-right mono">${fmtNum(r.kurangEcer)} ${esc(r.satuan)}</td>
            <td class="text-right">
                ${r.reqUtuh > 0
                    ? `<span class="calc-pill" style="background:#EFE6DA; color:#291C0E; border-color:#BEB5A9;">${fmtNum(r.reqUtuh)} ${esc(r.satuan_utuh)}</span>`
                    : `<span class="badge badge-ok">Cukup</span>`
                }
            </td>
        </tr>
    `).join('');
}

function renderRekomendasiOrder() {
    const targetHari = UI.targetHari;
    const computed = computeOrderRows(targetHari);

    const kritis = computed.filter((r) => r.status_stok === 'Kritis').length;
    const menipis = computed.filter((r) => r.status_stok === 'Menipis').length;
    const perluOrder = computed.filter((r) => r.reqUtuh > 0).length;

    return `
        <div class="kpi-grid" style="grid-template-columns: repeat(3, 1fr);">
            <div class="kpi-card is-alert">
                <div class="kpi-top"><span class="kpi-label">Stok Kritis</span><span class="badge badge-high">Prioritas 1</span></div>
                <div class="kpi-value" data-count="${kritis}">${kritis}</div>
                <div class="kpi-sub">Stok di bawah batas minimum atau DOI &lt;= 1.5 hari</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">Stok Menipis</span><span class="badge badge-med">Pantau</span></div>
                <div class="kpi-value" data-count="${menipis}">${menipis}</div>
                <div class="kpi-sub">Ketahanan stok (DOI) kurang dari atau sama dengan 3 hari</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">SKU Perlu Dipesan</span><span class="badge badge-low" id="targetHariBadge">Target ${targetHari} Hari</span></div>
                <div class="kpi-value" id="orderSkuCount">${perluOrder}</div>
                <div class="kpi-sub">Dihitung dalam satuan kemasan utuh (Req. Utuh)</div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title">Daftar Rekomendasi Pemesanan Ulang (Order Plan)</div>
                    <div class="card-subtitle">Geser target ketahanan stok untuk mensimulasikan kebutuhan pembelian kemasan utuh secara instan</div>
                </div>
                <div class="no-print" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                    <div class="slider-box">
                        <span style="font-size:12px; font-weight:700; color:var(--ink-700);">Target Stok:</span>
                        <input type="range" id="targetHariSlider" min="3" max="14" step="1" value="${targetHari}">
                        <span class="mono" id="targetHariLabel" style="font-weight:700; color:var(--caramel-600); min-width:54px;">${targetHari} hari</span>
                    </div>
                    <button type="button" class="btn btn-outline btn-sm" onclick="window.print()">Cetak Daftar Order</button>
                </div>
            </div>

            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Nama Material</th>
                            <th class="text-right">Stok Aktual</th>
                            <th class="text-right">Stok Min.</th>
                            <th class="text-right">Avg Usage/Hari</th>
                            <th class="text-right"><span class="th-tip" title="Perkiraan berapa hari lagi stok bertahan">DOI (Hari)</span></th>
                            <th>Status Stok</th>
                            <th class="text-right">Kekurangan (Ecer)</th>
                            <th class="text-right">Rekomendasi Order (Utuh)</th>
                        </tr>
                    </thead>
                    <tbody id="orderTableBody">
                        ${renderOrderTableRows(computed)}
                    </tbody>
                </table>
            </div>
        </div>
    `;
}

// ============================================================================
// VIEW 9: MASTER BAHAN / MATERIAL SKU (M02)
// ============================================================================
function renderItems() {
    const canEdit = STATE.permissions.manage_master;
    const q = UI.itemQuery.trim().toLowerCase();
    const rows = STATE.items.filter((i) =>
        (UI.itemTypeFilter === 'ALL' || i.tipe_material === UI.itemTypeFilter) &&
        (!q || i.sku.toLowerCase().includes(q) || i.nama_item.toLowerCase().includes(q))
    );

    return `
        ${!canEdit ? `<div class="readonly-banner">Mode baca. Pengelolaan Master Bahan &amp; Pack Standard hanya dapat diubah oleh Supervisor.</div>` : ''}
        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title">Katalog Master Material &amp; Kemasan</div>
                    <div class="card-subtitle">Konversi satuan kemasan utuh (POC/PAC/BOX/CAR) ke satuan ecer (G/ML/PC) serta batas stok minimum</div>
                </div>
                ${canEdit ? `<button class="btn btn-primary" id="btnAddItem">+ Tambah Material</button>` : ''}
            </div>

            <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px;">
                <div class="pill-bar">
                    ${['ALL', 'DRY', 'FRS', 'FRZ', 'PKG'].map((t) => {
                        const cnt = t === 'ALL' ? STATE.items.length : STATE.items.filter((x) => x.tipe_material === t).length;
                        return `<button class="pill ${UI.itemTypeFilter === t ? 'active' : ''}" data-item-filter="${t}">${t === 'ALL' ? 'Semua' : t} <span class="pill-count">${cnt}</span></button>`;
                    }).join('')}
                </div>
                <input type="text" id="itemSearchInput" class="inline-search" value="${esc(UI.itemQuery)}" placeholder="Cari SKU atau nama bahan...">
            </div>

            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Nama Material</th>
                            <th>Tipe</th>
                            <th>Satuan Ecer</th>
                            <th>Satuan Utuh</th>
                            <th class="text-right">Isi / Kemasan</th>
                            <th class="text-right">Stok Min.</th>
                            <th class="text-right">Stok Aktual</th>
                            <th>Status</th>
                            ${canEdit ? '<th class="text-right">Aksi</th>' : ''}
                        </tr>
                    </thead>
                    <tbody id="itemTableBody">
                        ${rows.length ? rows.map((i) => `
                            <tr data-search-key="${esc(i.sku)}" style="${i.is_active ? '' : 'opacity:0.55;'}">
                                <td class="mono" style="font-weight:700;">${esc(i.sku)}</td>
                                <td style="font-weight:600;">${esc(i.nama_item)}</td>
                                <td>${typeTag(i.tipe_material)}</td>
                                <td class="mono">${esc(i.satuan_ecer)}</td>
                                <td class="mono">${esc(i.satuan_utuh)}</td>
                                <td class="text-right mono">${fmtNum(i.pack_standard)} ${esc(i.satuan_ecer)}</td>
                                <td class="text-right mono">${fmtNum(i.stok_minimum)} ${esc(i.satuan_ecer)}</td>
                                <td class="text-right mono" style="font-weight:700;">${fmtNum(i.stok_aktual)} ${esc(i.satuan_ecer)}</td>
                                <td>${i.is_active ? stockBadge(i.status_stok) : '<span class="badge badge-neutral">Nonaktif</span>'}</td>
                                ${canEdit ? `<td class="text-right"><button class="btn btn-outline btn-sm" data-edit-item="${i.id}">Ubah</button></td>` : ''}
                            </tr>
                        `).join('') : `<tr><td colspan="${canEdit ? 10 : 9}" class="empty-state">Tidak ada bahan yang cocok dengan pencarian.</td></tr>`}
                    </tbody>
                </table>
            </div>
        </div>
    `;
}

// ============================================================================
// VIEW 10: MASTER MENU & RESEP BOM (M03)
// ============================================================================
function renderMenusBom() {
    const canEdit = STATE.permissions.manage_master;
    const q = UI.menuQuery.trim().toLowerCase();
    const menus = STATE.bom.menus.filter((m) =>
        (UI.menuCatFilter === 'ALL' || m.kategori === UI.menuCatFilter) &&
        (!q || m.kode_menu.toLowerCase().includes(q) || m.nama_menu.toLowerCase().includes(q))
    );

    return `
        ${!canEdit ? `<div class="readonly-banner">Mode baca. Pengelolaan Menu dan Resep (BOM) dilakukan oleh Supervisor.</div>` : ''}
        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title">Daftar Menu &amp; Komposisi Resep (Bill of Materials)</div>
                    <div class="card-subtitle">Setiap penjualan menu akan otomatis mengurangi bahan sesuai takaran per porsi di bawah ini</div>
                </div>
                ${canEdit ? `<button class="btn btn-primary" id="btnAddMenu">+ Tambah Menu &amp; Resep</button>` : ''}
            </div>

            <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:16px;">
                <div class="pill-bar">
                    ${['ALL', 'Kopi', 'Non-Kopi', 'Makanan'].map((cat) => {
                        const cnt = cat === 'ALL' ? STATE.bom.menus.length : STATE.bom.menus.filter((m) => m.kategori === cat).length;
                        return `<button class="pill ${UI.menuCatFilter === cat ? 'active' : ''}" data-menu-filter="${cat}">${cat === 'ALL' ? 'Semua Kategori' : cat} <span class="pill-count">${cnt}</span></button>`;
                    }).join('')}
                </div>
                <input type="text" id="menuSearchInput" class="inline-search" value="${esc(UI.menuQuery)}" placeholder="Cari kode atau nama menu...">
            </div>

            <div class="menu-grid" id="menuGrid">
                ${menus.length ? menus.map((m) => `
                    <div class="menu-card" data-search-key="${esc(m.kode_menu)}">
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
                            <div>
                                <div class="mono" style="font-size:11px; color:var(--caramel-600); font-weight:700;">${esc(m.kode_menu)}</div>
                                <div style="font-size:15px; font-weight:800; color:var(--ink-900); margin-top:2px;">${esc(m.nama_menu)}</div>
                            </div>
                            <span class="badge badge-neutral">${esc(m.kategori)}</span>
                        </div>
                        <div style="display:flex; justify-content:space-between; font-size:12px; color:var(--ink-500);">
                            <span class="mono" style="font-weight:700; color:var(--espresso-800);">${fmtRp(m.harga)}</span>
                            <span>Terjual: <strong class="mono">${fmtNum(m.terjual)}</strong> porsi</span>
                        </div>
                        <div class="bom-chip-list">
                            ${m.resep.map((r) => `<span class="bom-chip"><span class="mono">${esc(r.sku)}</span> ${fmtNum(r.qty_per_porsi)} ${esc(r.satuan)}</span>`).join('')}
                        </div>
                        ${canEdit ? `
                            <div style="margin-top:auto; padding-top:6px;">
                                <button class="btn btn-outline btn-sm" style="width:100%;" data-edit-menu="${m.id}">Kelola Resep</button>
                            </div>
                        ` : ''}
                    </div>
                `).join('') : '<div class="empty-state" style="grid-column:1/-1;">Tidak ada menu yang cocok dengan pencarian.</div>'}
            </div>
        </div>
    `;
}

// ============================================================================
// VIEW 11: MASTER SUPPLIER & OUTLET (M04)
// ============================================================================
function renderSuppliersOutlets() {
    const canEdit = STATE.permissions.manage_master;
    const isSup = UI.supOutletTab === 'suppliers';

    return `
        ${!canEdit ? `<div class="readonly-banner">Mode baca. Pengelolaan Supplier dan Outlet dilakukan oleh Supervisor.</div>` : ''}
        <div class="pill-bar">
            <button class="pill ${isSup ? 'active' : ''}" data-so-tab="suppliers">Daftar Supplier <span class="pill-count">${STATE.suppliers.length}</span></button>
            <button class="pill ${!isSup ? 'active' : ''}" data-so-tab="outlets">Daftar Outlet / Gudang <span class="pill-count">${STATE.outlets.length}</span></button>
        </div>

        ${isSup ? `
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Master Supplier Bahan Baku</div>
                        <div class="card-subtitle">Data pemasok yang digunakan pada transaksi penerimaan barang (M06)</div>
                    </div>
                    ${canEdit ? `<button class="btn btn-primary" id="btnAddSupplier">+ Tambah Supplier</button>` : ''}
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Kode</th>
                                <th>Nama Supplier</th>
                                <th>Kontak Person</th>
                                <th>Telepon</th>
                                <th>Alamat</th>
                                <th>Status</th>
                                ${canEdit ? '<th class="text-right">Aksi</th>' : ''}
                            </tr>
                        </thead>
                        <tbody>
                            ${STATE.suppliers.map((s) => `
                                <tr data-search-key="${esc(s.kode_supplier)}">
                                    <td class="mono" style="font-weight:700;">${esc(s.kode_supplier)}</td>
                                    <td style="font-weight:600;">${esc(s.nama_supplier)}</td>
                                    <td>${esc(s.kontak_person || '-')}</td>
                                    <td class="mono">${esc(s.telepon || '-')}</td>
                                    <td style="color:var(--ink-500);">${esc(s.alamat || '-')}</td>
                                    <td><span class="badge ${s.is_active ? 'badge-ok' : 'badge-neutral'}">${s.is_active ? 'Aktif' : 'Nonaktif'}</span></td>
                                    ${canEdit ? `<td class="text-right"><button class="btn btn-outline btn-sm" data-edit-supplier="${s.id}">Ubah</button></td>` : ''}
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            </div>
        ` : `
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Master Outlet &amp; Gudang</div>
                        <div class="card-subtitle">Arsitektur siap multi-outlet untuk pencatatan stok per lokasi dan transfer (M07)</div>
                    </div>
                    ${canEdit ? `<button class="btn btn-primary" id="btnAddOutlet">+ Tambah Outlet</button>` : ''}
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Kode</th>
                                <th>Nama Outlet / Lokasi</th>
                                <th>Telepon</th>
                                <th>Alamat</th>
                                <th>Status</th>
                                ${canEdit ? '<th class="text-right">Aksi</th>' : ''}
                            </tr>
                        </thead>
                        <tbody>
                            ${STATE.outlets.map((o) => `
                                <tr data-search-key="${esc(o.kode_outlet)}">
                                    <td class="mono" style="font-weight:700;">${esc(o.kode_outlet)}</td>
                                    <td style="font-weight:600;">${esc(o.nama_outlet)}</td>
                                    <td class="mono">${esc(o.telepon || '-')}</td>
                                    <td style="color:var(--ink-500);">${esc(o.alamat || '-')}</td>
                                    <td><span class="badge ${o.is_active ? 'badge-ok' : 'badge-neutral'}">${o.is_active ? 'Aktif' : 'Nonaktif'}</span></td>
                                    ${canEdit ? `<td class="text-right"><button class="btn btn-outline btn-sm" data-edit-outlet="${o.id}">Ubah</button></td>` : ''}
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            </div>
        `}
    `;
}

// ============================================================================
// VIEW 12: PENGGUNA & LOG AKTIVITAS (M01)
// ============================================================================
function renderUsers() {
    const canManageUsers = STATE.permissions.manage_users;
    const isAccounts = UI.usersTab === 'accounts';

    return `
        ${!canManageUsers ? `<div class="readonly-banner">Mode baca. Manajemen akun pengguna hanya dapat dikelola oleh Supervisor.</div>` : ''}
        <div class="pill-bar">
            <button class="pill ${isAccounts ? 'active' : ''}" data-user-tab="accounts">Manajemen Akun <span class="pill-count">${STATE.users.length}</span></button>
            <button class="pill ${!isAccounts ? 'active' : ''}" data-user-tab="logs">Log Aktivitas Sistem <span class="pill-count">${STATE.logs.length}</span></button>
        </div>

        ${isAccounts ? `
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Daftar Akun Pengguna (RBAC)</div>
                        <div class="card-subtitle">Pembagian hak akses: Owner (Eksekutif &amp; Akun), Supervisor (Master &amp; Approval), Staf/Barista (Operasional)</div>
                    </div>
                    ${canManageUsers ? `<button class="btn btn-primary" id="btnAddUser">+ Tambah Pengguna</button>` : ''}
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Username</th>
                                <th>Nama Lengkap</th>
                                <th>Email</th>
                                <th>Peran</th>
                                <th>Outlet</th>
                                <th>Status</th>
                                ${canManageUsers ? '<th class="text-right">Aksi</th>' : ''}
                            </tr>
                        </thead>
                        <tbody>
                            ${STATE.users.map((u) => `
                                <tr style="${u.is_active ? '' : 'opacity:0.55;'}">
                                    <td class="mono" style="font-weight:700;">${esc(u.username)}</td>
                                    <td style="font-weight:600;">${esc(u.nama_lengkap)}</td>
                                    <td>${esc(u.email)}</td>
                                    <td><span class="badge ${u.role === 'owner' ? 'badge-high' : (u.role === 'supervisor' ? 'badge-low' : 'badge-ok')}" style="text-transform:uppercase;">${esc(u.role)}</span></td>
                                    <td>${esc(u.outlet_nama)}</td>
                                    <td><span class="badge ${u.is_active ? 'badge-ok' : 'badge-neutral'}">${u.is_active ? 'Aktif' : 'Nonaktif'}</span></td>
                                    ${canManageUsers ? `
                                        <td class="text-right" style="white-space:nowrap;">
                                            <button class="btn btn-outline btn-sm" data-edit-user="${u.id}">Ubah</button>
                                            ${u.id !== STATE.user.id ? `<button class="btn btn-soft btn-sm" data-toggle-user="${u.id}" style="margin-left:5px;">${u.is_active ? 'Nonaktifkan' : 'Aktifkan'}</button>` : ''}
                                        </td>
                                    ` : ''}
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            </div>
        ` : `
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">Log Aktivitas Pengguna (Audit Trail)</div>
                        <div class="card-subtitle">Mencatat login, logout, perubahan master data, transaksi, dan persetujuan stock opname</div>
                    </div>
                    <input type="text" id="logSearchInput" class="inline-search" value="${esc(UI.logQuery)}" placeholder="Filter user, modul, atau aksi...">
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Pengguna</th>
                                <th>Modul</th>
                                <th>Aksi</th>
                                <th>Keterangan</th>
                                <th>IP</th>
                            </tr>
                        </thead>
                        <tbody id="logTableBody">
                            ${(() => {
                                const lq = UI.logQuery.trim().toLowerCase();
                                const filteredLogs = STATE.logs.filter((l) =>
                                    !lq ||
                                    (l.user || '').toLowerCase().includes(lq) ||
                                    (l.modul || '').toLowerCase().includes(lq) ||
                                    (l.aksi || '').toLowerCase().includes(lq) ||
                                    (l.keterangan || '').toLowerCase().includes(lq)
                                );
                                return filteredLogs.length ? filteredLogs.map((l) => `
                                    <tr>
                                        <td class="mono" style="white-space:nowrap; font-size:11.5px;">${esc(l.created_at)}</td>
                                        <td style="font-weight:600;">${esc(l.user)}</td>
                                        <td>${esc(l.modul)}</td>
                                        <td><span class="badge badge-neutral mono">${esc(l.aksi)}</span></td>
                                        <td>${esc(l.keterangan)}</td>
                                        <td class="mono" style="font-size:11.5px; color:var(--ink-400);">${esc(l.ip_address || '-')}</td>
                                    </tr>
                                `).join('') : '<tr><td colspan="6" class="empty-state">Tidak ada log aktivitas yang cocok.</td></tr>';
                            })()}
                        </tbody>
                    </table>
                </div>
            </div>
        `}
    `;
}

// ============================================================================
// EVENT BINDERS & DRAWER FORMS
// ============================================================================
function bindSectionEvents(section) {
    // Universal quick-jump buttons
    document.querySelectorAll('[data-jump]').forEach((el) => {
        el.addEventListener('click', () => navigateTo(el.dataset.jump));
    });

    // Dashboard donut micro-interactions
    if (section === 'dashboard') {
        const cVal = document.getElementById('donutCenterVal');
        const cLbl = document.getElementById('donutCenterLbl');
        document.querySelectorAll('.donut-segment').forEach((seg) => {
            seg.addEventListener('mouseenter', () => {
                cVal.textContent = seg.dataset.varCount;
                cLbl.textContent = seg.dataset.varLabel;
            });
            seg.addEventListener('mouseleave', () => {
                cVal.textContent = STATE.dashboard.kpi.total_sku;
                cLbl.textContent = 'Total SKU';
            });
        });
        document.querySelectorAll('[data-var-jump]').forEach((el) => {
            el.addEventListener('click', () => {
                UI.varianceFilter = el.dataset.varJump;
                navigateTo('variance');
            });
        });
    }

    // M05 Penjualan events
    if (section === 'penjualan') {
        document.querySelectorAll('[data-sales-tab]').forEach((btn) => {
            btn.addEventListener('click', () => {
                UI.salesTab = btn.dataset.salesTab;
                renderSection('penjualan', false);
            });
        });

        if (UI.salesTab === 'input') {
            updateLiveBomPreview();

            document.querySelectorAll('.sale-qty-input').forEach((inp) => {
                inp.addEventListener('input', () => {
                    UI.salesDraftQty[inp.dataset.menuId] = Math.max(0, parseFloat(inp.value) || 0);
                    updateLiveBomPreview();
                });
            });

            document.querySelectorAll('[data-sale-step]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const id = btn.dataset.menuId;
                    const delta = Number(btn.dataset.saleStep);
                    const next = Math.max(0, (Number(UI.salesDraftQty[id]) || 0) + delta);
                    UI.salesDraftQty[id] = next;
                    const inp = document.querySelector(`.sale-qty-input[data-menu-id="${id}"]`);
                    if (inp) inp.value = next;
                    updateLiveBomPreview();
                });
            });

            document.getElementById('resetSalesBtn')?.addEventListener('click', () => {
                UI.salesDraftQty = {};
                renderSection('penjualan', false);
            });

            document.getElementById('submitSalesBtn')?.addEventListener('click', async (e) => {
                const items = Object.entries(UI.salesDraftQty)
                    .filter(([, qty]) => Number(qty) > 0)
                    .map(([menuId, qty]) => ({ menu_id: Number(menuId), qty: Number(qty) }));

                if (!items.length) {
                    showToast('Masukkan minimal 1 menu terjual terlebih dahulu.', true);
                    return;
                }

                const btn = e.currentTarget;
                btn.classList.add('is-loading');
                btn.textContent = 'Menyimpan...';

                try {
                    const tanggal = document.getElementById('salesTanggal').value;
                    const res = await apiRequest('/app-api/penjualan', 'POST', {
                        tanggal,
                        outlet_id: UI.outletId,
                        shift: document.getElementById('salesShift').value,
                        catatan: document.getElementById('salesCatatan').value,
                        items,
                    });
                    UI.salesDraftQty = {};
                    syncPeriodeFromDate(tanggal);
                    showToast(res.message);
                    await refreshState(true);
                } catch (err) {
                    showToast(err.message, true);
                    btn.classList.remove('is-loading');
                    btn.textContent = 'Simpan & Hitung Usage';
                }
            });
        }

        document.querySelectorAll('[data-sale-detail]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const doc = STATE.penjualan.find((p) => Number(p.id) === Number(btn.dataset.saleDetail));
                if (!doc) return;
                openDrawer({
                    title: `Detail Penjualan ${doc.no_dokumen}`,
                    subtitle: `${doc.tanggal_fmt} | Shift ${doc.shift} | Petugas: ${doc.user}`,
                    bodyHtml: `
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead><tr><th>Menu</th><th class="text-right">Qty</th><th class="text-right">Subtotal</th></tr></thead>
                                <tbody>
                                    ${doc.details.map((d) => `
                                        <tr>
                                            <td><span class="mono" style="color:var(--ink-500); margin-right:6px;">${esc(d.kode_menu)}</span><strong>${esc(d.nama_menu)}</strong></td>
                                            <td class="text-right mono">${fmtNum(d.qty)}</td>
                                            <td class="text-right mono">${fmtRp(d.qty * d.harga_satuan)}</td>
                                        </tr>
                                    `).join('')}
                                </tbody>
                            </table>
                        </div>
                    `,
                    footerHtml: `<button type="button" class="btn btn-outline" onclick="document.getElementById('drawerCloseBtn').click()">Tutup</button>`,
                });
            });
        });
    }

    // M06 Penerimaan events
    if (section === 'penerimaan') {
        document.getElementById('btnAddReceive')?.addEventListener('click', openReceiveDrawer);
        document.querySelectorAll('[data-rcv-detail]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const doc = STATE.penerimaan.find((p) => Number(p.id) === Number(btn.dataset.rcvDetail));
                if (!doc) return;
                openDrawer({
                    title: `Detail Penerimaan ${doc.no_dokumen}`,
                    subtitle: `${doc.tanggal_fmt} | Supplier: ${doc.supplier}`,
                    bodyHtml: `
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead><tr><th>Material</th><th class="text-right">Utuh</th><th class="text-right">Ecer</th><th class="text-right">Total Ecer</th></tr></thead>
                                <tbody>
                                    ${doc.details.map((d) => `
                                        <tr>
                                            <td><span class="mono">${esc(d.sku)}</span> ${esc(d.nama_item)}</td>
                                            <td class="text-right mono">${fmtNum(d.qty_utuh)} ${esc(d.satuan_utuh)}</td>
                                            <td class="text-right mono">${fmtNum(d.qty_ecer)}</td>
                                            <td class="text-right mono" style="font-weight:700;">${fmtNum(d.total_ecer)} ${esc(d.satuan_ecer)}</td>
                                        </tr>
                                    `).join('')}
                                </tbody>
                            </table>
                        </div>
                    `,
                    footerHtml: `<button type="button" class="btn btn-outline" onclick="document.getElementById('drawerCloseBtn').click()">Tutup</button>`,
                });
            });
        });
    }

    // M07 Transfer events
    if (section === 'transfer') {
        document.getElementById('btnAddTransfer')?.addEventListener('click', openTransferDrawer);
    }

    // M08 Waste events
    if (section === 'waste') {
        document.getElementById('btnAddWaste')?.addEventListener('click', openWasteDrawer);
    }

    // M09 Stock Opname events
    if (section === 'stock-opname') {
        const canApprove = STATE.permissions.approve_opname;
        document.querySelectorAll('[data-pi-filter]').forEach((btn) => {
            btn.addEventListener('click', () => {
                UI.piTypeFilter = btn.dataset.piFilter;
                renderSection('stock-opname', false);
            });
        });

        const recalcPiItem = (itemId) => {
            const row = document.querySelector(`tr[data-pi-row="${itemId}"]`);
            if (!row) return;
            const pack = parseFloat(row.dataset.pack) || 1;
            const uom = row.dataset.uom || '';
            const utuhInp = row.querySelector('input[data-field="utuh"]');
            const ecerInp = row.querySelector('input[data-field="ecer"]');
            const utuh = Math.max(0, parseFloat(utuhInp.value) || 0);
            const ecer = Math.max(0, parseFloat(ecerInp.value) || 0);

            UI.piDraftValues[itemId] = { utuh, ecer };
            const total = (utuh * pack) + ecer;
            const pill = document.getElementById(`piTotal-${itemId}`);
            if (pill) {
                pill.textContent = `${fmtNum(total)} ${uom}`;
                flashEl(pill);
            }
        };

        const piInputs = Array.from(document.querySelectorAll('.pi-num-input'));
        piInputs.forEach((inp, idx) => {
            inp.addEventListener('input', () => recalcPiItem(inp.dataset.item));
            inp.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    const next = piInputs[idx + 1];
                    if (next) {
                        next.focus();
                        next.select();
                    }
                }
            });
        });

        document.querySelectorAll('[data-pi-step]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const itemId = btn.dataset.item;
                const field = btn.dataset.field;
                const delta = Number(btn.dataset.piStep);
                const inp = document.querySelector(`.pi-num-input[data-item="${itemId}"][data-field="${field}"]`);
                if (!inp) return;
                inp.value = Math.max(0, (parseFloat(inp.value) || 0) + delta);
                recalcPiItem(itemId);
            });
        });

        const submitPi = async (status, btn) => {
            const items = STATE.variance.map((r) => {
                const v = UI.piDraftValues[r.item_id] || { utuh: 0, ecer: 0 };
                return { item_id: r.item_id, sisa_utuh: Number(v.utuh), sisa_ecer: Number(v.ecer) };
            });

            btn.classList.add('is-loading');
            try {
                const tanggal = document.getElementById('piTanggal').value;
                const res = await apiRequest('/app-api/stock-opnames', 'POST', {
                    tanggal,
                    outlet_id: UI.outletId,
                    status,
                    catatan: document.getElementById('piCatatan').value,
                    items,
                });
                syncPeriodeFromDate(tanggal);
                showToast(res.message);
                await refreshState(true);
            } catch (err) {
                showToast(err.message, true);
                btn.classList.remove('is-loading');
            }
        };

        document.getElementById('btnSavePiDraft')?.addEventListener('click', (e) => submitPi('draft', e.currentTarget));
        document.getElementById('btnSubmitPi')?.addEventListener('click', (e) => {
            const btn = e.currentTarget;
            if (canApprove) {
                openConfirmDrawer({
                    title: 'Konfirmasi Posting Stock Opname',
                    subtitle: 'Tindakan ini langsung memperbarui kartu stok & laporan Variance',
                    message: 'Yakin ingin langsung memposting hasil hitung fisik (PI) ini ke laporan Variance?',
                    confirmLabel: 'Ya, Submit & Post',
                    confirmClass: 'btn-caramel',
                    onConfirm: () => submitPi('posted', btn),
                });
            } else {
                submitPi('posted', btn);
            }
        });

        document.querySelectorAll('[data-pi-approve]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const doc = STATE.opnames.find((o) => Number(o.id) === Number(btn.dataset.piApprove));
                openConfirmDrawer({
                    title: `Setujui Stock Opname ${doc ? doc.no_dokumen : ''}`,
                    subtitle: doc ? `${doc.tanggal_fmt} | Petugas: ${doc.user}` : '',
                    message: 'Dokumen Stock Opname yang disetujui akan berstatus Posted dan langsung memperbarui saldo kartu stok serta laporan Variance.',
                    confirmLabel: 'Ya, Setujui & Post',
                    confirmClass: 'btn-primary',
                    onConfirm: async () => {
                        const res = await apiRequest(`/app-api/stock-opnames/${btn.dataset.piApprove}/approve`, 'PATCH');
                        showToast(res.message);
                        await refreshState(true);
                    },
                });
            });
        });

        document.querySelectorAll('[data-pi-detail]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const doc = STATE.opnames.find((o) => Number(o.id) === Number(btn.dataset.piDetail));
                if (!doc) return;
                openDrawer({
                    title: `Detail Stock Opname ${doc.no_dokumen}`,
                    subtitle: `${doc.tanggal_fmt} | Petugas: ${doc.user} | Status: ${doc.status.toUpperCase()}`,
                    bodyHtml: `
                        <div class="table-wrap">
                            <table class="data-table">
                                <thead><tr><th>Material</th><th class="text-right">Utuh</th><th class="text-right">Ecer</th><th class="text-right">Total Fisik</th></tr></thead>
                                <tbody>
                                    ${doc.details.map((d) => `
                                        <tr>
                                            <td><span class="mono">${esc(d.sku)}</span> ${esc(d.nama_item)}</td>
                                            <td class="text-right mono">${fmtNum(d.sisa_utuh)} ${esc(d.satuan_utuh)}</td>
                                            <td class="text-right mono">${fmtNum(d.sisa_ecer)}</td>
                                            <td class="text-right mono" style="font-weight:700;">${fmtNum(d.total_ecer)} ${esc(d.satuan_ecer)}</td>
                                        </tr>
                                    `).join('')}
                                </tbody>
                            </table>
                        </div>
                    `,
                    footerHtml: `<button type="button" class="btn btn-outline" onclick="document.getElementById('drawerCloseBtn').click()">Tutup</button>`,
                });
            });
        });
    }

    // M10 Variance events
    if (section === 'variance') {
        document.querySelectorAll('[data-var-filter]').forEach((btn) => {
            btn.addEventListener('click', () => {
                UI.varianceFilter = btn.dataset.varFilter;
                renderSection('variance', false);
            });
        });
        document.getElementById('applyVarianceDays')?.addEventListener('click', () => {
            const days = Math.max(1, Math.min(365, parseInt(document.getElementById('varianceDaysInput').value, 10) || 7));
            UI.hariPeriode = days;
            refreshState(true);
        });
    }

    // M11 DOI & Order Slider
    if (section === 'rekomendasi-order') {
        const slider = document.getElementById('targetHariSlider');
        slider?.addEventListener('input', () => {
            UI.targetHari = Number(slider.value);
            const computed = computeOrderRows(UI.targetHari);
            const needOrder = computed.filter((r) => r.reqUtuh > 0).length;
            const labelEl = document.getElementById('targetHariLabel');
            const badgeEl = document.getElementById('targetHariBadge');
            const countEl = document.getElementById('orderSkuCount');
            const tbody = document.getElementById('orderTableBody');
            if (labelEl) labelEl.textContent = `${UI.targetHari} hari`;
            if (badgeEl) badgeEl.textContent = `Target ${UI.targetHari} Hari`;
            if (countEl) countEl.textContent = String(needOrder);
            if (tbody) {
                tbody.innerHTML = renderOrderTableRows(computed);
                tbody.querySelectorAll('.calc-pill').forEach(flashEl);
            }
        });
        slider?.addEventListener('change', () => {
            refreshState(true);
        });
    }

    // M02 Master Items events
    if (section === 'items') {
        document.querySelectorAll('[data-item-filter]').forEach((btn) => {
            btn.addEventListener('click', () => {
                UI.itemTypeFilter = btn.dataset.itemFilter;
                renderSection('items', false);
            });
        });
        document.getElementById('itemSearchInput')?.addEventListener('input', (e) => {
            const pos = e.target.selectionStart;
            UI.itemQuery = e.target.value;
            renderSection('items', false);
            const nextInp = document.getElementById('itemSearchInput');
            if (nextInp) {
                nextInp.focus();
                if (typeof pos === 'number') nextInp.setSelectionRange(pos, pos);
            }
        });
        document.getElementById('btnAddItem')?.addEventListener('click', () => openItemDrawer(null));
        document.querySelectorAll('[data-edit-item]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const item = STATE.items.find((i) => Number(i.id) === Number(btn.dataset.editItem));
                if (item) openItemDrawer(item);
            });
        });
    }

    // M03 Menu & BOM events
    if (section === 'menus-bom') {
        document.querySelectorAll('[data-menu-filter]').forEach((btn) => {
            btn.addEventListener('click', () => {
                UI.menuCatFilter = btn.dataset.menuFilter;
                renderSection('menus-bom', false);
            });
        });
        document.getElementById('menuSearchInput')?.addEventListener('input', (e) => {
            const pos = e.target.selectionStart;
            UI.menuQuery = e.target.value;
            renderSection('menus-bom', false);
            const nextInp = document.getElementById('menuSearchInput');
            if (nextInp) {
                nextInp.focus();
                if (typeof pos === 'number') nextInp.setSelectionRange(pos, pos);
            }
        });
        document.getElementById('btnAddMenu')?.addEventListener('click', () => openMenuBomDrawer(null));
        document.querySelectorAll('[data-edit-menu]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const menu = STATE.bom.menus.find((m) => Number(m.id) === Number(btn.dataset.editMenu));
                if (menu) openMenuBomDrawer(menu);
            });
        });
    }

    // M04 Suppliers & Outlets events
    if (section === 'suppliers-outlets') {
        document.querySelectorAll('[data-so-tab]').forEach((btn) => {
            btn.addEventListener('click', () => {
                UI.supOutletTab = btn.dataset.soTab;
                renderSection('suppliers-outlets', false);
            });
        });
        document.getElementById('btnAddSupplier')?.addEventListener('click', () => openSupplierDrawer(null));
        document.querySelectorAll('[data-edit-supplier]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const s = STATE.suppliers.find((x) => Number(x.id) === Number(btn.dataset.editSupplier));
                if (s) openSupplierDrawer(s);
            });
        });
        document.getElementById('btnAddOutlet')?.addEventListener('click', () => openOutletDrawer(null));
        document.querySelectorAll('[data-edit-outlet]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const o = STATE.outlets.find((x) => Number(x.id) === Number(btn.dataset.editOutlet));
                if (o) openOutletDrawer(o);
            });
        });
    }

    // M01 Users & Logs events
    if (section === 'users') {
        document.querySelectorAll('[data-user-tab]').forEach((btn) => {
            btn.addEventListener('click', () => {
                UI.usersTab = btn.dataset.userTab;
                renderSection('users', false);
            });
        });
        document.getElementById('logSearchInput')?.addEventListener('input', (e) => {
            const pos = e.target.selectionStart;
            UI.logQuery = e.target.value;
            renderSection('users', false);
            const nextInp = document.getElementById('logSearchInput');
            if (nextInp) {
                nextInp.focus();
                if (typeof pos === 'number') nextInp.setSelectionRange(pos, pos);
            }
        });
        document.getElementById('btnAddUser')?.addEventListener('click', () => openUserDrawer(null));
        document.querySelectorAll('[data-edit-user]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const u = STATE.users.find((x) => Number(x.id) === Number(btn.dataset.editUser));
                if (u) openUserDrawer(u);
            });
        });
        document.querySelectorAll('[data-toggle-user]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const u = STATE.users.find((x) => Number(x.id) === Number(btn.dataset.toggleUser));
                const actionLabel = u?.is_active ? 'Nonaktifkan' : 'Aktifkan';
                openConfirmDrawer({
                    title: `${actionLabel} Akun ${u ? u.username : ''}`,
                    subtitle: u ? `${u.nama_lengkap} (${u.role})` : '',
                    message: u?.is_active
                        ? `Akun ${u.username} tidak akan bisa login sampai diaktifkan kembali.`
                        : `Aktifkan kembali akses login untuk akun ${u ? u.username : ''}?`,
                    confirmLabel: `Ya, ${actionLabel}`,
                    confirmClass: u?.is_active ? 'btn-danger' : 'btn-primary',
                    onConfirm: async () => {
                        const res = await apiRequest(`/app-api/users/${btn.dataset.toggleUser}/toggle`, 'PATCH');
                        showToast(res.message);
                        await refreshState(true);
                    },
                });
            });
        });
    }
}

// ============================================================================
// SLIDE-OVER DRAWER BUILDERS (CRUD)
// ============================================================================
function openItemDrawer(item) {
    const isEdit = !!item;
    openDrawer({
        title: isEdit ? `Ubah Material ${item.sku}` : 'Tambah Material Baru (SKU)',
        subtitle: 'Modul M02 — Master Bahan Baku & Kemasan',
        bodyHtml: `
            <div class="field-grid">
                <div class="field">
                    <label>Kode SKU</label>
                    <input type="text" id="fSku" class="input mono" value="${esc(item?.sku || '')}" placeholder="DRY005" required>
                </div>
                <div class="field">
                    <label>Tipe Material</label>
                    <select id="fTipe" class="select">
                        ${['DRY', 'FRS', 'FRZ', 'PKG'].map((t) => `<option value="${t}" ${item?.tipe_material === t ? 'selected' : ''}>${t}</option>`).join('')}
                    </select>
                </div>
                <div class="field full">
                    <label>Nama Material</label>
                    <input type="text" id="fNama" class="input" value="${esc(item?.nama_item || '')}" placeholder="Contoh: Sirup Hazelnut" required>
                </div>
                <div class="field">
                    <label>Satuan Ecer</label>
                    <select id="fEcer" class="select">
                        ${['G', 'ML', 'PC'].map((u) => `<option value="${u}" ${item?.satuan_ecer === u ? 'selected' : ''}>${u}</option>`).join('')}
                    </select>
                </div>
                <div class="field">
                    <label>Satuan Utuh</label>
                    <select id="fUtuh" class="select">
                        ${['POC', 'PAC', 'BOX', 'CAR'].map((u) => `<option value="${u}" ${item?.satuan_utuh === u ? 'selected' : ''}>${u}</option>`).join('')}
                    </select>
                </div>
                <div class="field">
                    <label>Pack Standard (Isi/Utuh)</label>
                    <input type="number" id="fPack" class="input mono" min="1" step="any" value="${item?.pack_standard ?? 1000}">
                </div>
                <div class="field">
                    <label>Stok Minimum (Ecer)</label>
                    <input type="number" id="fMin" class="input mono" min="0" step="any" value="${item?.stok_minimum ?? 500}">
                </div>
                ${!isEdit ? `
                    <div class="field full">
                        <label>Stok Awal / Begin Stock (Ecer, Opsional)</label>
                        <input type="number" id="fBegin" class="input mono" min="0" step="any" value="0">
                    </div>
                ` : `
                    <div class="field full">
                        <label>Status Material</label>
                        <select id="fActive" class="select">
                            <option value="1" ${item.is_active ? 'selected' : ''}>Aktif</option>
                            <option value="0" ${!item.is_active ? 'selected' : ''}>Nonaktif</option>
                        </select>
                    </div>
                `}
            </div>
        `,
        footerHtml: `
            <button type="button" class="btn btn-outline" id="drawerCancel">Batal</button>
            <button type="button" class="btn btn-primary" id="drawerSave">Simpan Material</button>
        `,
    });

    document.getElementById('drawerCancel').addEventListener('click', closeDrawer);
    document.getElementById('drawerSave').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        btn.classList.add('is-loading');
        try {
            const payload = {
                sku: document.getElementById('fSku').value,
                nama_item: document.getElementById('fNama').value,
                tipe_material: document.getElementById('fTipe').value,
                satuan_ecer: document.getElementById('fEcer').value,
                satuan_utuh: document.getElementById('fUtuh').value,
                pack_standard: Number(document.getElementById('fPack').value),
                stok_minimum: Number(document.getElementById('fMin').value),
                outlet_id: UI.outletId,
            };
            if (!isEdit) payload.begin_stock = Number(document.getElementById('fBegin').value || 0);
            else payload.is_active = document.getElementById('fActive').value === '1';

            const res = await apiRequest(isEdit ? `/app-api/items/${item.id}` : '/app-api/items', isEdit ? 'PUT' : 'POST', payload);
            closeDrawer();
            showToast(res.message);
            await refreshState(true);
        } catch (err) {
            showToast(err.message, true);
            btn.classList.remove('is-loading');
        }
    });
}

function openMenuBomDrawer(menu) {
    const isEdit = !!menu;
    const activeItems = STATE.items.filter((i) => i.is_active);
    const initialResep = isEdit && menu.resep.length
        ? menu.resep.map((r) => ({ item_id: r.item_id, qty_per_porsi: r.qty_per_porsi }))
        : [{ item_id: activeItems[0]?.id || '', qty_per_porsi: 18 }];

    const renderRow = (row = { item_id: activeItems[0]?.id, qty_per_porsi: 1 }) => `
        <div class="repeater-row two-col bom-repeater-row">
            <select class="select bom-item-select">
                ${activeItems.map((i) => `<option value="${i.id}" ${Number(i.id) === Number(row.item_id) ? 'selected' : ''}>${esc(i.sku)} - ${esc(i.nama_item)} (${esc(i.satuan_ecer)})</option>`).join('')}
            </select>
            <input type="number" class="input mono bom-qty-input" min="0.01" step="any" value="${row.qty_per_porsi}" placeholder="Qty/Porsi">
            <button type="button" class="stepper-btn remove-row-btn" title="Hapus baris">x</button>
        </div>
    `;

    openDrawer({
        title: isEdit ? `Kelola Resep BOM — ${menu.nama_menu}` : 'Tambah Menu & Resep BOM',
        subtitle: 'Modul M03 — Komposisi bahan baku per 1 porsi menu',
        bodyHtml: `
            <div class="field-grid">
                <div class="field">
                    <label>Kode Menu</label>
                    <input type="text" id="mKode" class="input mono" value="${esc(menu?.kode_menu || '')}" ${isEdit ? 'disabled' : ''} placeholder="MNU008">
                </div>
                <div class="field">
                    <label>Kategori</label>
                    <select id="mKategori" class="select">
                        ${['Kopi', 'Non-Kopi', 'Makanan'].map((k) => `<option value="${k}" ${menu?.kategori === k ? 'selected' : ''}>${k}</option>`).join('')}
                    </select>
                </div>
                <div class="field">
                    <label>Nama Menu</label>
                    <input type="text" id="mNama" class="input" value="${esc(menu?.nama_menu || '')}" placeholder="Matcha Latte">
                </div>
                <div class="field">
                    <label>Harga Jual (Rp)</label>
                    <input type="number" id="mHarga" class="input mono" min="0" step="500" value="${menu?.harga ?? 24000}">
                </div>
            </div>
            <div style="display:flex; justify-content:space-between; align-items:center; margin-top:6px;">
                <strong style="font-size:12.5px;">Komposisi Bahan (Qty per Porsi)</strong>
                <button type="button" class="btn btn-soft btn-sm" id="addBomRowBtn">+ Tambah Bahan</button>
            </div>
            <div id="bomRowsContainer" style="display:flex; flex-direction:column; gap:8px;">
                ${initialResep.map(renderRow).join('')}
            </div>
        `,
        footerHtml: `
            <button type="button" class="btn btn-outline" id="drawerCancel">Batal</button>
            <button type="button" class="btn btn-primary" id="drawerSave">Simpan Menu &amp; BOM</button>
        `,
    });

    const container = document.getElementById('bomRowsContainer');
    const bindRemove = () => {
        container.querySelectorAll('.remove-row-btn').forEach((b) => {
            b.onclick = () => {
                if (container.children.length > 1) b.closest('.bom-repeater-row').remove();
            };
        });
    };
    bindRemove();

    document.getElementById('addBomRowBtn').addEventListener('click', () => {
        container.insertAdjacentHTML('beforeend', renderRow());
        bindRemove();
    });
    document.getElementById('drawerCancel').addEventListener('click', closeDrawer);
    document.getElementById('drawerSave').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        const resep = Array.from(container.querySelectorAll('.bom-repeater-row')).map((r) => ({
            item_id: Number(r.querySelector('.bom-item-select').value),
            qty_per_porsi: Number(r.querySelector('.bom-qty-input').value),
        }));
        btn.classList.add('is-loading');
        try {
            const payload = {
                kode_menu: document.getElementById('mKode').value,
                nama_menu: document.getElementById('mNama').value,
                kategori: document.getElementById('mKategori').value,
                harga: Number(document.getElementById('mHarga').value),
                resep,
            };
            const url = isEdit ? `/app-api/menus/${menu.id}/bom` : '/app-api/menus';
            const res = await apiRequest(url, isEdit ? 'PUT' : 'POST', payload);
            closeDrawer();
            showToast(res.message);
            await refreshState(true);
        } catch (err) {
            showToast(err.message, true);
            btn.classList.remove('is-loading');
        }
    });
}

function openReceiveDrawer() {
    const activeItems = STATE.items.filter((i) => i.is_active);
    const activeSuppliers = STATE.suppliers.filter((s) => s.is_active);

    const makeRow = () => `
        <div class="repeater-row rcv-row">
            <select class="select rcv-item">
                ${activeItems.map((i) => `<option value="${i.id}" data-pack="${i.pack_standard}">${esc(i.sku)} - ${esc(i.nama_item)} (${esc(i.satuan_utuh)}/${esc(i.satuan_ecer)})</option>`).join('')}
            </select>
            <input type="number" class="input mono rcv-utuh" min="0" step="1" value="1" placeholder="Utuh" title="Qty Utuh">
            <input type="number" class="input mono rcv-ecer" min="0" step="any" value="0" placeholder="Ecer" title="Qty Ecer">
            <button type="button" class="stepper-btn rcv-del">x</button>
        </div>
    `;

    openDrawer({
        title: 'Catat Penerimaan Barang (M06)',
        subtitle: 'Masukkan jumlah kemasan utuh dan/atau ecer yang diterima dari supplier',
        bodyHtml: `
            <div class="field-grid">
                <div class="field">
                    <label>Tanggal Terima</label>
                    <input type="date" id="rTanggal" class="input" value="${todayISO()}">
                </div>
                <div class="field">
                    <label>No. Dokumen (Opsional)</label>
                    <input type="text" id="rNoDok" class="input mono" placeholder="Otomatis: RCV-...">
                </div>
                <div class="field full">
                    <label>Supplier</label>
                    <select id="rSupplier" class="select">
                        ${activeSuppliers.map((s) => `<option value="${s.id}">${esc(s.kode_supplier)} - ${esc(s.nama_supplier)}</option>`).join('')}
                    </select>
                </div>
                <div class="field full">
                    <label>Catatan</label>
                    <input type="text" id="rCatatan" class="input" placeholder="Pengiriman mingguan / nomor surat jalan">
                </div>
            </div>
            <div style="display:flex; justify-content:space-between; align-items:center;">
                <strong style="font-size:12.5px;">Daftar Bahan (Item | Utuh | Ecer)</strong>
                <button type="button" class="btn btn-soft btn-sm" id="addRcvRow">+ Tambah Baris</button>
            </div>
            <div id="rcvRows" style="display:flex; flex-direction:column; gap:8px;">${makeRow()}</div>
        `,
        footerHtml: `
            <button type="button" class="btn btn-outline" id="drawerCancel">Batal</button>
            <button type="button" class="btn btn-primary" id="drawerSave">Simpan Penerimaan</button>
        `,
    });

    const container = document.getElementById('rcvRows');
    const bindDel = () => container.querySelectorAll('.rcv-del').forEach((b) => {
        b.onclick = () => { if (container.children.length > 1) b.closest('.rcv-row').remove(); };
    });
    bindDel();
    document.getElementById('addRcvRow').addEventListener('click', () => {
        container.insertAdjacentHTML('beforeend', makeRow());
        bindDel();
    });
    document.getElementById('drawerCancel').addEventListener('click', closeDrawer);
    document.getElementById('drawerSave').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        const items = Array.from(container.querySelectorAll('.rcv-row')).map((r) => ({
            item_id: Number(r.querySelector('.rcv-item').value),
            qty_utuh: Number(r.querySelector('.rcv-utuh').value || 0),
            qty_ecer: Number(r.querySelector('.rcv-ecer').value || 0),
        }));
        btn.classList.add('is-loading');
        try {
            const tanggal = document.getElementById('rTanggal').value;
            const res = await apiRequest('/app-api/penerimaan', 'POST', {
                tanggal,
                no_dokumen: document.getElementById('rNoDok').value || null,
                outlet_id: UI.outletId,
                supplier_id: Number(document.getElementById('rSupplier').value),
                catatan: document.getElementById('rCatatan').value,
                items,
            });
            closeDrawer();
            syncPeriodeFromDate(tanggal);
            showToast(res.message);
            await refreshState(true);
        } catch (err) {
            showToast(err.message, true);
            btn.classList.remove('is-loading');
        }
    });
}

function openTransferDrawer() {
    const activeItems = STATE.items.filter((i) => i.is_active);
    const activeOutlets = STATE.outlets.filter((o) => o.is_active);

    const makeRow = () => `
        <div class="repeater-row two-col trf-row">
            <select class="select trf-item">
                ${activeItems.map((i) => `<option value="${i.id}">${esc(i.sku)} - ${esc(i.nama_item)} (${esc(i.satuan_ecer)})</option>`).join('')}
            </select>
            <input type="number" class="input mono trf-qty" min="1" step="any" value="50" placeholder="Qty Ecer">
            <button type="button" class="stepper-btn trf-del">x</button>
        </div>
    `;

    openDrawer({
        title: 'Catat Transfer Stok Antar Outlet (M07)',
        subtitle: 'Stok asal berkurang dan stok tujuan bertambah secara otomatis',
        bodyHtml: `
            <div class="field-grid">
                <div class="field full">
                    <label>Tanggal Transfer</label>
                    <input type="date" id="tTanggal" class="input" value="${todayISO()}">
                </div>
                <div class="field">
                    <label>Outlet Asal</label>
                    <select id="tAsal" class="select">
                        ${activeOutlets.map((o, idx) => `<option value="${o.id}" ${idx === 1 ? 'selected' : ''}>${esc(o.nama_outlet)}</option>`).join('')}
                    </select>
                </div>
                <div class="field">
                    <label>Outlet Tujuan</label>
                    <select id="tTujuan" class="select">
                        ${activeOutlets.map((o, idx) => `<option value="${o.id}" ${idx === 0 ? 'selected' : ''}>${esc(o.nama_outlet)}</option>`).join('')}
                    </select>
                </div>
                <div class="field full">
                    <label>Catatan</label>
                    <input type="text" id="tCatatan" class="input" placeholder="Contoh: Restock harian dari gudang ke bar utama">
                </div>
            </div>
            <div style="display:flex; justify-content:space-between; align-items:center;">
                <strong style="font-size:12.5px;">Bahan yang Ditransfer (Satuan Ecer)</strong>
                <button type="button" class="btn btn-soft btn-sm" id="addTrfRow">+ Tambah Baris</button>
            </div>
            <div id="trfRows" style="display:flex; flex-direction:column; gap:8px;">${makeRow()}</div>
        `,
        footerHtml: `
            <button type="button" class="btn btn-outline" id="drawerCancel">Batal</button>
            <button type="button" class="btn btn-primary" id="drawerSave">Posting Transfer</button>
        `,
    });

    const container = document.getElementById('trfRows');
    const bindDel = () => container.querySelectorAll('.trf-del').forEach((b) => {
        b.onclick = () => { if (container.children.length > 1) b.closest('.trf-row').remove(); };
    });
    bindDel();
    document.getElementById('addTrfRow').addEventListener('click', () => {
        container.insertAdjacentHTML('beforeend', makeRow());
        bindDel();
    });
    document.getElementById('drawerCancel').addEventListener('click', closeDrawer);
    document.getElementById('drawerSave').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        const items = Array.from(container.querySelectorAll('.trf-row')).map((r) => ({
            item_id: Number(r.querySelector('.trf-item').value),
            qty_ecer: Number(r.querySelector('.trf-qty').value),
        }));
        btn.classList.add('is-loading');
        try {
            const tanggal = document.getElementById('tTanggal').value;
            const res = await apiRequest('/app-api/transfer', 'POST', {
                tanggal,
                outlet_asal_id: Number(document.getElementById('tAsal').value),
                outlet_tujuan_id: Number(document.getElementById('tTujuan').value),
                catatan: document.getElementById('tCatatan').value,
                items,
            });
            closeDrawer();
            syncPeriodeFromDate(tanggal);
            showToast(res.message);
            await refreshState(true);
        } catch (err) {
            showToast(err.message, true);
            btn.classList.remove('is-loading');
        }
    });
}

function openWasteDrawer() {
    const activeItems = STATE.items.filter((i) => i.is_active);
    openDrawer({
        title: 'Catat Waste & Spoilage (M08)',
        subtitle: 'Laporkan bahan terbuang agar perhitungan Std. End Stock akurat',
        bodyHtml: `
            <div class="field-grid">
                <div class="field">
                    <label>Tanggal Kejadian</label>
                    <input type="date" id="wTanggal" class="input" value="${todayISO()}">
                </div>
                <div class="field">
                    <label>Alasan Waste</label>
                    <select id="wAlasan" class="select">
                        <option value="Kedaluwarsa">Kedaluwarsa</option>
                        <option value="Tumpah">Tumpah</option>
                        <option value="Salah buat">Salah buat</option>
                        <option value="Kalibrasi grinder / bar">Kalibrasi grinder / bar</option>
                        <option value="Kemasan rusak / bocor">Kemasan rusak / bocor</option>
                        <option value="Lainnya">Lainnya</option>
                    </select>
                </div>
                <div class="field full">
                    <label>Material / SKU</label>
                    <select id="wItem" class="select">
                        ${activeItems.map((i) => `<option value="${i.id}">${esc(i.sku)} - ${esc(i.nama_item)} (${esc(i.satuan_ecer)})</option>`).join('')}
                    </select>
                </div>
                <div class="field full">
                    <label>Jumlah Terbuang (Satuan Ecer)</label>
                    <input type="number" id="wQty" class="input mono" min="0.01" step="any" placeholder="Contoh: 50">
                </div>
                <div class="field full">
                    <label>Catatan Tambahan</label>
                    <textarea id="wCatatan" class="textarea" placeholder="Jelaskan kronologi singkat kejadian..."></textarea>
                </div>
            </div>
        `,
        footerHtml: `
            <button type="button" class="btn btn-outline" id="drawerCancel">Batal</button>
            <button type="button" class="btn btn-primary" id="drawerSave">Simpan Catatan Waste</button>
        `,
    });

    document.getElementById('drawerCancel').addEventListener('click', closeDrawer);
    document.getElementById('drawerSave').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        btn.classList.add('is-loading');
        try {
            const tanggal = document.getElementById('wTanggal').value;
            const res = await apiRequest('/app-api/waste', 'POST', {
                tanggal,
                outlet_id: UI.outletId,
                item_id: Number(document.getElementById('wItem').value),
                qty_ecer: Number(document.getElementById('wQty').value),
                alasan: document.getElementById('wAlasan').value,
                catatan: document.getElementById('wCatatan').value,
            });
            closeDrawer();
            syncPeriodeFromDate(tanggal);
            showToast(res.message);
            await refreshState(true);
        } catch (err) {
            showToast(err.message, true);
            btn.classList.remove('is-loading');
        }
    });
}

function openSupplierDrawer(sup) {
    const isEdit = !!sup;
    openDrawer({
        title: isEdit ? `Ubah Supplier ${sup.kode_supplier}` : 'Tambah Supplier Baru',
        subtitle: 'Modul M04 — Master Supplier',
        bodyHtml: `
            <div class="field-grid">
                <div class="field">
                    <label>Kode Supplier</label>
                    <input type="text" id="sKode" class="input mono" value="${esc(sup?.kode_supplier || '')}" ${isEdit ? 'disabled' : ''} placeholder="SUP004">
                </div>
                <div class="field">
                    <label>Telepon</label>
                    <input type="text" id="sTelp" class="input mono" value="${esc(sup?.telepon || '')}" placeholder="0812-...">
                </div>
                <div class="field full">
                    <label>Nama Supplier</label>
                    <input type="text" id="sNama" class="input" value="${esc(sup?.nama_supplier || '')}">
                </div>
                <div class="field full">
                    <label>Kontak Person</label>
                    <input type="text" id="sKontak" class="input" value="${esc(sup?.kontak_person || '')}">
                </div>
                <div class="field full">
                    <label>Alamat</label>
                    <textarea id="sAlamat" class="textarea">${esc(sup?.alamat || '')}</textarea>
                </div>
            </div>
        `,
        footerHtml: `
            <button type="button" class="btn btn-outline" id="drawerCancel">Batal</button>
            <button type="button" class="btn btn-primary" id="drawerSave">Simpan Supplier</button>
        `,
    });

    document.getElementById('drawerCancel').addEventListener('click', closeDrawer);
    document.getElementById('drawerSave').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        btn.classList.add('is-loading');
        try {
            const payload = {
                kode_supplier: document.getElementById('sKode').value,
                nama_supplier: document.getElementById('sNama').value,
                kontak_person: document.getElementById('sKontak').value,
                telepon: document.getElementById('sTelp').value,
                alamat: document.getElementById('sAlamat').value,
            };
            const res = await apiRequest(isEdit ? `/app-api/suppliers/${sup.id}` : '/app-api/suppliers', isEdit ? 'PUT' : 'POST', payload);
            closeDrawer();
            showToast(res.message);
            await refreshState(true);
        } catch (err) {
            showToast(err.message, true);
            btn.classList.remove('is-loading');
        }
    });
}

function openOutletDrawer(outlet) {
    const isEdit = !!outlet;
    openDrawer({
        title: isEdit ? `Ubah Outlet ${outlet.kode_outlet}` : 'Tambah Outlet / Gudang Baru',
        subtitle: 'Modul M04 — Master Lokasi Operasional',
        bodyHtml: `
            <div class="field-grid">
                <div class="field">
                    <label>Kode Outlet</label>
                    <input type="text" id="oKode" class="input mono" value="${esc(outlet?.kode_outlet || '')}" ${isEdit ? 'disabled' : ''} placeholder="OUT003">
                </div>
                <div class="field">
                    <label>Telepon</label>
                    <input type="text" id="oTelp" class="input mono" value="${esc(outlet?.telepon || '')}">
                </div>
                <div class="field full">
                    <label>Nama Outlet / Lokasi</label>
                    <input type="text" id="oNama" class="input" value="${esc(outlet?.nama_outlet || '')}">
                </div>
                <div class="field full">
                    <label>Alamat</label>
                    <textarea id="oAlamat" class="textarea">${esc(outlet?.alamat || '')}</textarea>
                </div>
            </div>
        `,
        footerHtml: `
            <button type="button" class="btn btn-outline" id="drawerCancel">Batal</button>
            <button type="button" class="btn btn-primary" id="drawerSave">Simpan Outlet</button>
        `,
    });

    document.getElementById('drawerCancel').addEventListener('click', closeDrawer);
    document.getElementById('drawerSave').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        btn.classList.add('is-loading');
        try {
            const payload = {
                kode_outlet: document.getElementById('oKode').value,
                nama_outlet: document.getElementById('oNama').value,
                telepon: document.getElementById('oTelp').value,
                alamat: document.getElementById('oAlamat').value,
            };
            const res = await apiRequest(isEdit ? `/app-api/outlets/${outlet.id}` : '/app-api/outlets', isEdit ? 'PUT' : 'POST', payload);
            closeDrawer();
            showToast(res.message);
            await refreshState(true);
        } catch (err) {
            showToast(err.message, true);
            btn.classList.remove('is-loading');
        }
    });
}

function openUserDrawer(user) {
    const isEdit = !!user;
    openDrawer({
        title: isEdit ? `Ubah Akun ${user.username}` : 'Tambah Pengguna Baru (M01)',
        subtitle: 'Pengaturan akun dan peran akses RBAC',
        bodyHtml: `
            <div class="field-grid">
                <div class="field">
                    <label>Username</label>
                    <input type="text" id="uUsername" class="input mono" value="${esc(user?.username || '')}" ${isEdit ? 'disabled' : ''} placeholder="barista_02">
                </div>
                <div class="field">
                    <label>Peran (Role)</label>
                    <select id="uRole" class="select">
                        <option value="owner" ${user?.role === 'owner' ? 'selected' : ''}>Owner</option>
                        <option value="supervisor" ${user?.role === 'supervisor' ? 'selected' : ''}>Supervisor</option>
                        <option value="staff" ${!user || user?.role === 'staff' ? 'selected' : ''}>Staf / Barista</option>
                    </select>
                </div>
                <div class="field full">
                    <label>Nama Lengkap</label>
                    <input type="text" id="uNama" class="input" value="${esc(user?.nama_lengkap || '')}">
                </div>
                <div class="field full">
                    <label>Email</label>
                    <input type="email" id="uEmail" class="input" value="${esc(user?.email || '')}">
                </div>
                <div class="field">
                    <label>Outlet Penempatan</label>
                    <select id="uOutlet" class="select">
                        <option value="">Semua Outlet (Owner)</option>
                        ${STATE.outlets.map((o) => `<option value="${o.id}" ${Number(user?.outlet_id) === Number(o.id) ? 'selected' : ''}>${esc(o.nama_outlet)}</option>`).join('')}
                    </select>
                </div>
                <div class="field">
                    <label>${isEdit ? 'Kata Sandi Baru (Opsional)' : 'Kata Sandi'}</label>
                    <input type="password" id="uPassword" class="input" placeholder="${isEdit ? 'Kosongkan jika tetap' : 'Min. 6 karakter'}">
                </div>
            </div>
        `,
        footerHtml: `
            <button type="button" class="btn btn-outline" id="drawerCancel">Batal</button>
            <button type="button" class="btn btn-primary" id="drawerSave">Simpan Pengguna</button>
        `,
    });

    document.getElementById('drawerCancel').addEventListener('click', closeDrawer);
    document.getElementById('drawerSave').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        btn.classList.add('is-loading');
        try {
            const payload = {
                username: document.getElementById('uUsername').value,
                nama_lengkap: document.getElementById('uNama').value,
                email: document.getElementById('uEmail').value,
                role: document.getElementById('uRole').value,
                outlet_id: document.getElementById('uOutlet').value ? Number(document.getElementById('uOutlet').value) : null,
                password: document.getElementById('uPassword').value || undefined,
            };
            const res = await apiRequest(isEdit ? `/app-api/users/${user.id}` : '/app-api/users', isEdit ? 'PUT' : 'POST', payload);
            closeDrawer();
            showToast(res.message);
            await refreshState(true);
        } catch (err) {
            showToast(err.message, true);
            btn.classList.remove('is-loading');
        }
    });
}

// ----------------------------
// Boot Application
// ----------------------------
syncShellBadges();
navigateTo(CURRENT_SECTION, false);

