<?php
include_once __DIR__ . "/conn.php";
include_once __DIR__ . "/session.php";
include_once __DIR__ . "/get-user-data.php";

$pageNow = "Live Tracking GPS Sales";
$todayStr = date("Y-m-d");
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <?php include "head.php"; ?>
  <style>
    .lt-shell {
        display: flex;
        height: calc(100vh - 96px);
        min-height: 540px;
        background: #FFFFFF;
        border: 1px solid #CBD5E1;
        border-radius: 6px;
        overflow: hidden;
        position: relative;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.05);
    }
    /* Left Drawer */
    .lt-drawer {
        width: 370px;
        min-width: 320px;
        max-width: 400px;
        background: #FFFFFF;
        border-right: 1px solid #CBD5E1;
        display: flex;
        flex-direction: column;
        height: 100%;
        z-index: 5;
    }
    .lt-drawer-head {
        padding: 13px 15px 11px;
        background: #FFFFFF;
        border-bottom: 1px solid #CBD5E1;
        border-left: 4px solid #C62828;
    }
    .lt-head-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 10px;
    }
    .lt-head-title {
        font-size: 14.5px;
        font-weight: 800;
        color: #0F172A;
        display: flex;
        align-items: center;
        gap: 7px;
        margin: 0;
    }
    .lt-live-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 10.5px;
        font-weight: 700;
        color: #047857;
        background: #ECFDF5;
        border: 1px solid #A7F3D0;
        padding: 2px 8px;
        border-radius: 4px;
        white-space: nowrap;
    }
    .lt-live-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #10B981;
        animation: ltPulse 1.6s infinite;
    }
    @keyframes ltPulse {
        0%, 100% { opacity: 0.45; transform: scale(0.9); }
        50% { opacity: 1; transform: scale(1.15); }
    }
    .lt-kpi-strip {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 6px;
        margin-bottom: 10px;
    }
    .lt-kpi-btn {
        border: 1px solid #CBD5E1;
        background: #F8FAFC;
        border-radius: 4px;
        padding: 5px 6px;
        text-align: center;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .lt-kpi-btn:hover { background: #EBF5FF; border-color: #93C5FD; }
    .lt-kpi-btn.active { background: #1B2738; border-color: #1B2738; color: #FFFFFF; }
    .lt-kpi-btn.active .lt-kpi-lbl { color: #CBD5E1; }
    .lt-kpi-btn.active .lt-kpi-val { color: #FFFFFF; }
    .lt-kpi-val { font-size: 15px; font-weight: 800; color: #0F172A; line-height: 1.1; font-family: ui-monospace, SFMono-Regular, monospace; }
    .lt-kpi-lbl { font-size: 9.5px; font-weight: 700; color: #64748B; text-transform: uppercase; letter-spacing: 0.03em; margin-top: 2px; }

    .lt-search-box {
        position: relative;
    }
    .lt-search-box input {
        width: 100%;
        height: 34px;
        padding: 0 10px 0 32px;
        border: 1px solid #CBD5E1;
        border-radius: 4px;
        font-size: 12.5px;
        color: #0F172A;
        background: #F8FAFC;
    }
    .lt-search-box input:focus {
        outline: none;
        background: #FFFFFF;
        border-color: #2563EB;
    }
    .lt-search-box i {
        position: absolute;
        left: 10px;
        top: 50%;
        transform: translateY(-50%);
        color: #64748B;
        font-size: 13px;
    }

    .lt-list {
        flex: 1;
        overflow-y: auto;
        padding: 8px;
        background: #F8FAFC;
    }
    .lt-card {
        background: #FFFFFF;
        border: 1px solid #CBD5E1;
        border-radius: 5px;
        padding: 10px 11px;
        margin-bottom: 7px;
        cursor: pointer;
        transition: border-color 0.15s ease, background-color 0.15s ease;
    }
    .lt-card:hover { background: #F0F7FF; border-color: #60A5FA; }
    .lt-card.selected { background: #EFF6FF; border-color: #2563EB; border-left: 3.5px solid #2563EB; }
    .lt-card-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }
    .lt-sales-name {
        font-size: 13px;
        font-weight: 700;
        color: #0F172A;
        display: flex;
        align-items: center;
        gap: 7px;
        min-width: 0;
    }
    .lt-avatar {
        width: 28px;
        height: 28px;
        border-radius: 4px;
        background: #1B2738;
        color: #FFFFFF;
        font-size: 11px;
        font-weight: 800;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .lt-badge {
        font-size: 10px;
        font-weight: 800;
        padding: 2px 7px;
        border-radius: 3px;
        white-space: nowrap;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }
    .lt-badge.online, .lt-badge.moving { background: #ECFDF5; color: #047857; border: 1px solid #A7F3D0; }
    .lt-badge.idle { background: #FFFBEB; color: #B45309; border: 1px solid #FDE68A; }
    .lt-badge.gps_off, .lt-badge.mock { background: #FEF2F2; color: #B91C1C; border: 1px solid #FECACA; }
    .lt-badge.offline { background: #F1F5F9; color: #475569; border: 1px solid #CBD5E1; }

    .lt-meta-row {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 6px;
        font-size: 11px;
        color: #475569;
    }
    .lt-meta-chip {
        display: inline-flex;
        align-items: center;
        gap: 3px;
        font-weight: 600;
    }
    .lt-card-actions {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 6px;
        margin-top: 8px;
        padding-top: 7px;
        border-top: 1px solid #E2E8F0;
    }
    .lt-visit-pill {
        font-size: 10.5px;
        font-weight: 700;
        color: #1D4ED8;
        background: #EFF6FF;
        border: 1px solid #BFDBFE;
        padding: 2px 7px;
        border-radius: 3px;
    }
    .lt-btn-trail {
        font-size: 11px;
        font-weight: 700;
        padding: 3px 9px;
        border-radius: 4px;
        border: 1px solid #CBD5E1;
        background: #F8FAFC;
        color: #1E293B;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }
    .lt-btn-trail:hover { background: #1B2738; color: #FFFFFF; border-color: #1B2738; }

    /* Right Map Canvas */
    .lt-map-wrap {
        flex: 1;
        position: relative;
        height: 100%;
        min-width: 0;
    }
    #salesTrackingMap {
        width: 100%;
        height: 100%;
        z-index: 1;
    }
    .lt-map-toolbar {
        position: absolute;
        top: 12px;
        right: 12px;
        z-index: 500;
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
    }
    .lt-map-btn {
        background: #FFFFFF;
        border: 1px solid #CBD5E1;
        color: #0F172A;
        font-size: 11.5px;
        font-weight: 700;
        padding: 6px 11px;
        border-radius: 4px;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.12);
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .lt-map-btn:hover { background: #F1F5F9; }
    .lt-map-btn.active { background: #1B2738; color: #FFFFFF; border-color: #1B2738; }

    /* Floating Trail Panel */
    .lt-trail-bar {
        position: absolute;
        bottom: 14px;
        left: 14px;
        right: 14px;
        z-index: 500;
        background: rgba(255, 255, 255, 0.97);
        border: 1px solid #CBD5E1;
        border-left: 4px solid #2563EB;
        border-radius: 6px;
        padding: 10px 14px;
        box-shadow: 0 6px 20px rgba(15, 23, 42, 0.16);
        display: none;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
    }
    .lt-trail-bar.show { display: flex; }

    /* Custom Marker */
    .lt-pin-wrap {
        position: relative;
        width: 36px;
        height: 36px;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .lt-pin-core {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        border: 2.5px solid #FFFFFF;
        color: #FFFFFF;
        font-size: 11px;
        font-weight: 800;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 3px 10px rgba(15, 23, 42, 0.35);
    }
    .lt-pin-label {
        position: absolute;
        top: 34px;
        left: 50%;
        transform: translateX(-50%);
        background: #0F172A;
        color: #FFFFFF;
        font-size: 10px;
        font-weight: 700;
        padding: 1px 6px;
        border-radius: 3px;
        white-space: nowrap;
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.25);
    }
    @media (max-width: 991.98px) {
        .lt-shell { flex-direction: column-reverse; height: auto; }
        .lt-drawer { width: 100%; max-width: 100%; height: 380px; border-right: none; border-top: 1px solid #CBD5E1; }
        .lt-map-wrap { height: 420px; }
    }
  </style>
</head>
<body class="g-sidenav-show bg-gray-100">
  <?php include "cek-menu.php"; ?>
  <main class="main-content position-relative border-radius-lg">
    <?php include "nav-top.php"; ?>

    <div class="container-fluid py-2">
      <div class="lt-shell">
        <!-- LEFT DRAWER -->
        <aside class="lt-drawer">
          <div class="lt-drawer-head">
            <div class="lt-head-top">
              <h5 class="lt-head-title">
                <i class="bi bi-broadcast-pin text-danger"></i>
                <span>Live Tracking GPS Sales</span>
              </h5>
              <span class="lt-live-pill" id="ltServerClock">
                <span class="lt-live-dot"></span>
                <span id="ltClockText">Live</span>
              </span>
            </div>

            <div class="lt-kpi-strip">
              <button type="button" class="lt-kpi-btn active" data-filter="all" onclick="setStatusFilter('all', this)">
                <div class="lt-kpi-val" id="cntAll">0</div>
                <div class="lt-kpi-lbl">Semua</div>
              </button>
              <button type="button" class="lt-kpi-btn" data-filter="online" onclick="setStatusFilter('online', this)">
                <div class="lt-kpi-val text-success" id="cntOnline">0</div>
                <div class="lt-kpi-lbl">Online</div>
              </button>
              <button type="button" class="lt-kpi-btn" data-filter="alert" onclick="setStatusFilter('alert', this)">
                <div class="lt-kpi-val text-danger" id="cntAlert">0</div>
                <div class="lt-kpi-lbl">GPS Mati</div>
              </button>
              <button type="button" class="lt-kpi-btn" data-filter="offline" onclick="setStatusFilter('offline', this)">
                <div class="lt-kpi-val text-secondary" id="cntOffline">0</div>
                <div class="lt-kpi-lbl">Offline</div>
              </button>
            </div>

            <div class="lt-search-box">
              <i class="bi bi-search"></i>
              <input type="text" id="ltSearchInput" placeholder="Cari nama sales atau wilayah..." oninput="renderSalesList()">
            </div>
          </div>

          <div class="lt-list" id="ltSalesList">
            <div class="text-center text-muted py-4 small">Memuat posisi GPS sales...</div>
          </div>
        </aside>

        <!-- RIGHT MAP -->
        <section class="lt-map-wrap">
          <div id="salesTrackingMap"></div>

          <div class="lt-map-toolbar">
            <button type="button" class="lt-map-btn active" id="btnLayerStreet" onclick="switchMapLayer('street')">
              <i class="bi bi-map"></i> Peta
            </button>
            <button type="button" class="lt-map-btn" id="btnLayerSat" onclick="switchMapLayer('sat')">
              <i class="bi bi-globe-asia-australia"></i> Satelit
            </button>
            <button type="button" class="lt-map-btn" onclick="fitAllMarkers()">
              <i class="bi bi-fullscreen"></i> Semua Pin
            </button>
            <button type="button" class="lt-map-btn" onclick="fetchLiveLocations(true)">
              <i class="bi bi-arrow-clockwise"></i> Refresh
            </button>
          </div>

          <!-- FLOATING DAILY TRAIL PANEL -->
          <div class="lt-trail-bar" id="ltTrailBar">
            <div>
              <div class="fw-bold text-dark" style="font-size: 13px;">
                <i class="bi bi-signpost-split-fill text-primary me-1"></i>
                Jejak Rute: <span id="ltTrailSalesName">-</span>
              </div>
              <div class="text-muted" style="font-size: 11.5px;" id="ltTrailStats">Memuat rute...</div>
            </div>
            <div class="d-flex align-items-center gap-2">
              <input type="date" id="ltTrailDate" class="form-control form-control-sm" value="<?php echo $todayStr; ?>" style="width: 145px;" onchange="reloadActiveTrail()">
              <button type="button" class="btn btn-sm btn-outline-danger fw-bold" onclick="closeTrail()">
                <i class="bi bi-x-lg"></i> Tutup Rute
              </button>
            </div>
          </div>
        </section>
      </div>
    </div>
  </main>

  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
  <script>
    const map = L.map('salesTrackingMap', { zoomControl: true }).setView([-6.2088, 106.8456], 11);

    const streetLayer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap'
    }).addTo(map);

    const satLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
        maxZoom: 19,
        attribution: '&copy; Esri World Imagery'
    });

    let allSales = [];
    let activeFilter = 'all';
    let selectedSalesId = null;
    let activeTrailSalesId = null;
    let markersMap = {};
    let trailLayerGroup = L.layerGroup().addTo(map);
    let initialFitDone = false;

    function switchMapLayer(mode) {
        if (mode === 'sat') {
            map.removeLayer(streetLayer);
            satLayer.addTo(map);
            document.getElementById('btnLayerSat').classList.add('active');
            document.getElementById('btnLayerStreet').classList.remove('active');
        } else {
            map.removeLayer(satLayer);
            streetLayer.addTo(map);
            document.getElementById('btnLayerStreet').classList.add('active');
            document.getElementById('btnLayerSat').classList.remove('active');
        }
    }

    function stateColor(state) {
        switch (state) {
            case 'moving':  return '#2563EB';
            case 'online':  return '#10B981';
            case 'idle':    return '#D97706';
            case 'gps_off': return '#DC2626';
            case 'mock':    return '#991B1B';
            default:        return '#64748B';
        }
    }

    function getInitials(name) {
        const parts = (name || 'S').trim().split(/\s+/);
        return ((parts[0]?.[0] || '') + (parts[1]?.[0] || parts[0]?.[1] || '')).toUpperCase();
    }

    function escapeHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    }

    function setStatusFilter(filterKey, btnEl) {
        activeFilter = filterKey;
        document.querySelectorAll('.lt-kpi-btn').forEach(b => b.classList.remove('active'));
        if (btnEl) btnEl.classList.add('active');
        renderSalesList();
    }

    function renderSalesList() {
        const q = (document.getElementById('ltSearchInput').value || '').trim().toLowerCase();
        const container = document.getElementById('ltSalesList');

        const filtered = allSales.filter(s => {
            if (q && !(s.nama.toLowerCase().includes(q) || s.wilayah.toLowerCase().includes(q))) {
                return false;
            }
            if (activeFilter === 'online') return (s.state === 'online' || s.state === 'moving' || s.state === 'idle');
            if (activeFilter === 'alert')  return (s.state === 'gps_off' || s.state === 'mock');
            if (activeFilter === 'offline') return (s.state === 'offline');
            return true;
        });

        if (filtered.length === 0) {
            container.innerHTML = '<div class="text-center text-muted py-4 small">Tidak ada sales pada filter ini.</div>';
            return;
        }

        container.innerHTML = filtered.map(s => {
            const isSel = selectedSalesId === s.id;
            const batHtml = s.battery !== null
                ? `<span class="lt-meta-chip"><i class="bi bi-battery-half ${s.battery <= 20 ? 'text-danger' : 'text-success'}"></i> ${s.battery}%</span>`
                : '';
            const speedHtml = s.has_coord
                ? `<span class="lt-meta-chip"><i class="bi bi-speedometer2 text-primary"></i> ${s.speed} km/j</span>`
                : '';
            const activeStoreHtml = s.active_store
                ? `<div class="mt-1 small fw-semibold text-primary"><i class="bi bi-shop me-1"></i>Sedang di: ${escapeHtml(s.active_store)}</div>`
                : '';

            return `
                <div class="lt-card ${isSel ? 'selected' : ''}" onclick="focusSales(${s.id})">
                    <div class="lt-card-top">
                        <div class="lt-sales-name">
                            <span class="lt-avatar" style="background:${stateColor(s.state)};">${escapeHtml(getInitials(s.nama))}</span>
                            <div style="min-width:0;">
                                <div class="text-truncate">${escapeHtml(s.nama)}</div>
                                <div class="text-muted" style="font-size:10.5px; font-weight:600;">${escapeHtml(s.wilayah)}</div>
                            </div>
                        </div>
                        <span class="lt-badge ${s.state}">${escapeHtml(s.state_label)}</span>
                    </div>
                    ${activeStoreHtml}
                    <div class="lt-meta-row">
                        <span class="lt-meta-chip"><i class="bi bi-clock"></i> ${escapeHtml(s.age_text)}</span>
                        ${speedHtml}
                        ${batHtml}
                    </div>
                    <div class="lt-card-actions">
                        <span class="lt-visit-pill"><i class="bi bi-check2-circle me-1"></i>Visit Hari Ini: ${s.visits_done}/${s.visits_today}</span>
                        <button type="button" class="lt-btn-trail" onclick="event.stopPropagation(); openTrail(${s.id}, '${escapeHtml(s.nama).replace(/'/g, "\\'")}')">
                            <i class="bi bi-signpost-2"></i> Jejak Rute
                        </button>
                    </div>
                </div>
            `;
        }).join('');
    }

    function syncMarkers() {
        const activeIds = new Set();
        allSales.forEach(s => {
            if (!s.has_coord) return;
            activeIds.add(s.id);
            const color = stateColor(s.state);
            const icon = L.divIcon({
                className: '',
                html: `<div class="lt-pin-wrap">
                    <div class="lt-pin-core" style="background:${color};">${escapeHtml(getInitials(s.nama))}</div>
                    <div class="lt-pin-label">${escapeHtml(s.nama.split(' ')[0])}</div>
                </div>`,
                iconSize: [36, 50],
                iconAnchor: [18, 18]
            });

            const popupHtml = `
                <div style="min-width:210px; font-family:Inter,sans-serif;">
                    <div style="font-weight:800; font-size:13.5px; color:#0F172A;">${escapeHtml(s.nama)}</div>
                    <div style="font-size:11px; color:#64748B; margin-bottom:6px;">${escapeHtml(s.wilayah)} &bull; ${escapeHtml(s.state_label)}</div>
                    <div style="font-size:11.5px; line-height:1.6;">
                        <div><b>Update:</b> ${escapeHtml(s.age_text)}</div>
                        <div><b>Kecepatan:</b> ${s.speed} km/jam ${s.accuracy ? '(±' + s.accuracy + 'm)' : ''}</div>
                        ${s.battery !== null ? `<div><b>Baterai:</b> ${s.battery}%</div>` : ''}
                        <div><b>Visit Hari Ini:</b> ${s.visits_done}/${s.visits_today} toko</div>
                        ${s.active_store ? `<div><b>Sedang di:</b> ${escapeHtml(s.active_store)}</div>` : ''}
                    </div>
                    <div style="margin-top:8px; display:flex; gap:6px;">
                        <a href="https://www.google.com/maps?q=${s.lat},${s.lon}" target="_blank" style="font-size:11px; font-weight:700; color:#2563EB; text-decoration:none;">Buka Google Maps ↗</a>
                        <a href="javascript:void(0)" onclick="openTrail(${s.id}, '${escapeHtml(s.nama).replace(/'/g, "\\'")}')" style="font-size:11px; font-weight:700; color:#C62828; text-decoration:none; margin-left:auto;">Jejak Rute</a>
                    </div>
                </div>
            `;

            if (markersMap[s.id]) {
                markersMap[s.id].setLatLng([s.lat, s.lon]).setIcon(icon).setPopupContent(popupHtml);
            } else {
                markersMap[s.id] = L.marker([s.lat, s.lon], { icon }).addTo(map).bindPopup(popupHtml);
            }
        });

        Object.keys(markersMap).forEach(idKey => {
            if (!activeIds.has(Number(idKey))) {
                map.removeLayer(markersMap[idKey]);
                delete markersMap[idKey];
            }
        });

        if (!initialFitDone && Object.keys(markersMap).length > 0) {
            fitAllMarkers();
            initialFitDone = true;
        }
    }

    function focusSales(id) {
        selectedSalesId = id;
        renderSalesList();
        const s = allSales.find(x => x.id === id);
        if (s && s.has_coord && markersMap[id]) {
            map.flyTo([s.lat, s.lon], 15, { duration: 0.6 });
            markersMap[id].openPopup();
        }
    }

    function fitAllMarkers() {
        const latlngs = Object.values(markersMap).map(m => m.getLatLng());
        if (latlngs.length === 1) {
            map.setView(latlngs[0], 14);
        } else if (latlngs.length > 1) {
            map.fitBounds(L.latLngBounds(latlngs).pad(0.2));
        }
    }

    async function fetchLiveLocations(forceRefresh = false) {
        try {
            const res = await fetch('ajax_sales_live_tracking.php?action=list&_t=' + Date.now());
            const json = await res.json();
            if (!json.status) return;

            allSales = json.data || [];
            document.getElementById('ltClockText').textContent = json.server_time || 'Live';
            document.getElementById('cntAll').textContent = json.counts?.total ?? 0;
            document.getElementById('cntOnline').textContent = (json.counts?.online ?? 0) + (json.counts?.idle ?? 0);
            document.getElementById('cntAlert').textContent = (json.counts?.gps_off ?? 0) + (json.counts?.mock ?? 0);
            document.getElementById('cntOffline').textContent = json.counts?.offline ?? 0;

            renderSalesList();
            syncMarkers();
        } catch (err) {
            console.error('Live tracking fetch error:', err);
        }
    }

    async function openTrail(salesId, salesName) {
        activeTrailSalesId = salesId;
        selectedSalesId = salesId;
        renderSalesList();
        document.getElementById('ltTrailSalesName').textContent = salesName;
        document.getElementById('ltTrailBar').classList.add('show');
        await reloadActiveTrail();
    }

    async function reloadActiveTrail() {
        if (!activeTrailSalesId) return;
        const dateVal = document.getElementById('ltTrailDate').value || '<?php echo $todayStr; ?>';
        document.getElementById('ltTrailStats').textContent = 'Memuat rute & kunjungan...';
        trailLayerGroup.clearLayers();

        try {
            const res = await fetch(`ajax_sales_live_tracking.php?action=trail&sales_id=${activeTrailSalesId}&date=${encodeURIComponent(dateVal)}&_t=${Date.now()}`);
            const json = await res.json();
            if (!json.status) {
                document.getElementById('ltTrailStats').textContent = json.message || 'Gagal memuat rute.';
                return;
            }

            const pts = json.points || [];
            const visits = json.visits || [];
            document.getElementById('ltTrailStats').innerHTML =
                `<b>${json.total_km} km</b> tempuh &bull; <b>${pts.length}</b> titik GPS &bull; <b>${visits.length}</b> kunjungan toko (${escapeHtml(dateVal)})`;

            const boundsPts = [];
            if (pts.length >= 2) {
                const latlngs = pts.map(p => [p.lat, p.lon]);
                L.polyline(latlngs, { color: '#2563EB', weight: 4, opacity: 0.85 }).addTo(trailLayerGroup);
                latlngs.forEach(ll => boundsPts.push(ll));

                // Start & End dots
                L.circleMarker(latlngs[0], { radius: 6, fillColor: '#10B981', color: '#fff', weight: 2, fillOpacity: 1 })
                    .bindPopup(`<b>Mulai:</b> ${pts[0].time}`).addTo(trailLayerGroup);
                L.circleMarker(latlngs[latlngs.length - 1], { radius: 6, fillColor: '#DC2626', color: '#fff', weight: 2, fillOpacity: 1 })
                    .bindPopup(`<b>Terakhir:</b> ${pts[pts.length - 1].time}`).addTo(trailLayerGroup);
            } else if (pts.length === 1) {
                boundsPts.push([pts[0].lat, pts[0].lon]);
                L.circleMarker([pts[0].lat, pts[0].lon], { radius: 7, fillColor: '#2563EB', color: '#fff', weight: 2, fillOpacity: 1 })
                    .bindPopup(`<b>Titik GPS:</b> ${pts[0].time}`).addTo(trailLayerGroup);
            }

            visits.forEach((v, idx) => {
                boundsPts.push([v.lat, v.lon]);
                const pinColor = v.status === 'selesai' ? '#059669' : '#D97706';
                const vIcon = L.divIcon({
                    className: '',
                    html: `<div style="width:24px;height:24px;border-radius:4px;background:${pinColor};color:#fff;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;border:2px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,0.3);">${idx + 1}</div>`,
                    iconSize: [24, 24],
                    iconAnchor: [12, 12]
                });
                L.marker([v.lat, v.lon], { icon: vIcon })
                    .bindPopup(`<b>#${idx + 1} ${escapeHtml(v.nama_toko)}</b><br>IN: ${v.ci_time || '-'} | OUT: ${v.co_time || '-'}${v.catatan ? '<br><small>' + escapeHtml(v.catatan) + '</small>' : ''}`)
                    .addTo(trailLayerGroup);
            });

            if (boundsPts.length > 0) {
                map.fitBounds(L.latLngBounds(boundsPts).pad(0.2));
            }
        } catch (err) {
            document.getElementById('ltTrailStats').textContent = 'Gagal mengambil data rute.';
        }
    }

    function closeTrail() {
        activeTrailSalesId = null;
        trailLayerGroup.clearLayers();
        document.getElementById('ltTrailBar').classList.remove('show');
    }

    fetchLiveLocations(true);
    setInterval(() => fetchLiveLocations(false), 15000);
  </script>
</body>
</html>
