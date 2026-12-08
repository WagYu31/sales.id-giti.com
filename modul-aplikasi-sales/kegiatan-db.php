<?php
$current_date = date("Y-m-d");

// Handle Filters
if (isset($_GET['filter_wilayah'])) {
    $selectedWilayah = $_GET['filter_wilayah'];
    $_SESSION['selected_wilayah'] = $selectedWilayah;
} else {
    $selectedWilayah = $_SESSION['selected_wilayah'] ?? 'all';
}

if (isset($_GET['filter_sales'])) {
    $selectedSales = $_GET['filter_sales'];
    $_SESSION['selected_sales'] = $selectedSales;
} else {
    $selectedSales = $_SESSION['selected_sales'] ?? 'all';
}

if (isset($_GET['search_customer'])) {
    $searchCustomer = trim($_GET['search_customer']);
    $_SESSION['search_customer'] = $searchCustomer;
} else {
    $searchCustomer = $_SESSION['search_customer'] ?? '';
}

if (isset($_GET['filter_visit_freq'])) {
    $selectedVisitFreq = trim(strtolower($_GET['filter_visit_freq']));
    $_SESSION['selected_visit_freq'] = $selectedVisitFreq;
} else {
    $selectedVisitFreq = $_SESSION['selected_visit_freq'] ?? 'all';
}

if (isset($_GET['reset_filter'])) {
    $selectedWilayah = 'all';
    $selectedSales = 'all';
    $searchCustomer = '';
    $selectedVisitFreq = 'all';
    unset($_SESSION['selected_wilayah'], $_SESSION['selected_sales'], $_SESSION['search_customer'], $_SESSION['selected_visit_freq']);
}

// Pre-aggregate jumlah visit per 1 toko (1 query cepat tanpa N+1)
$custVisitMap = [];
$qCustVisitAgg = mysqli_query($conn, "
    SELECT ks_v.id_customer,
           COUNT(DISTINCT ks_v.id) AS total_visit_all,
           COUNT(DISTINCT CASE WHEN ps_v.status = 'selesai' OR ks_v.status = 'selesai' THEN ks_v.id END) AS total_visit_selesai
    FROM kegiatan_sales ks_v
    LEFT JOIN pelaksanaan_sales ps_v ON ps_v.kegiatan_id = ks_v.id
    WHERE ks_v.deleted_at IS NULL
      AND (ks_v.status IS NULL OR ks_v.status NOT IN ('dibatalkan', 'cancelled'))
    GROUP BY ks_v.id_customer
");
if ($qCustVisitAgg) {
    while ($rCV = mysqli_fetch_assoc($qCustVisitAgg)) {
        $custVisitMap[(int)$rCV['id_customer']] = [
            'all'     => (int)$rCV['total_visit_all'],
            'selesai' => (int)$rCV['total_visit_selesai'],
        ];
    }
}

$visitFreqAggJoin = "LEFT JOIN (
    SELECT ks_v.id_customer, COUNT(DISTINCT ks_v.id) AS total_visit_all
    FROM kegiatan_sales ks_v
    WHERE ks_v.deleted_at IS NULL
      AND (ks_v.status IS NULL OR ks_v.status NOT IN ('dibatalkan', 'cancelled'))
    GROUP BY ks_v.id_customer
) cva ON cva.id_customer = ks.id_customer ";

$visitFreqWhereSql = '';
if ($selectedVisitFreq === '1') {
    $visitFreqWhereSql = "AND COALESCE(cva.total_visit_all, 0) = 1 ";
} elseif ($selectedVisitFreq === '2') {
    $visitFreqWhereSql = "AND COALESCE(cva.total_visit_all, 0) = 2 ";
} elseif ($selectedVisitFreq === '3') {
    $visitFreqWhereSql = "AND COALESCE(cva.total_visit_all, 0) = 3 ";
} elseif ($selectedVisitFreq === '2plus') {
    $visitFreqWhereSql = "AND COALESCE(cva.total_visit_all, 0) >= 2 ";
} elseif ($selectedVisitFreq === '3plus') {
    $visitFreqWhereSql = "AND COALESCE(cva.total_visit_all, 0) >= 3 ";
} elseif ($selectedVisitFreq === '5plus') {
    $visitFreqWhereSql = "AND COALESCE(cva.total_visit_all, 0) >= 5 ";
}

// ── Hitung summary per tab ─────────────────────────────────────────────────
$rescheduledExclusion = " AND ks.status NOT IN ('waiting', 'dibatalkan', 'reschedule', 'cancelled') AND (ks.reschedule_reason IS NULL OR ks.reschedule_reason = '') AND ks.id NOT IN (SELECT DISTINCT rescheduled_from FROM kegiatan_sales WHERE rescheduled_from IS NOT NULL AND deleted_at IS NULL) AND ks.id NOT IN (SELECT ks1.id FROM kegiatan_sales ks1 JOIN kegiatan_sales ks2 ON ks1.id_customer = ks2.id_customer AND ks1.id != ks2.id AND DATE(ks1.jadwal) <= '$current_date' AND DATE(ks2.jadwal) > DATE(ks1.jadwal) AND ks1.status = 'dijadwalkan' AND ks2.status = 'dijadwalkan' AND ks1.deleted_at IS NULL AND ks2.deleted_at IS NULL)";

$tab_meta = [
  'hari-ini'    => ['label'=>'Hari Ini',     'condition'=>"DATE(ks.jadwal) = '$current_date'" . $rescheduledExclusion,                                       'icon'=>'today',          'color'=>'#2563eb', 'bg_gradient'=>'linear-gradient(135deg, #2563eb, #1d4ed8)', 'bg_soft'=>'#eff6ff', 'badge_bg'=>'#dbeafe', 'badge_text'=>'#1e40af'],
  'akan-datang' => ['label'=>'Akan Datang',  'condition'=>"DATE(ks.jadwal) > '$current_date'" . $rescheduledExclusion,                                       'icon'=>'event',          'color'=>'#0284c7', 'bg_gradient'=>'linear-gradient(135deg, #0ea5e9, #0284c7)', 'bg_soft'=>'#f0f9ff', 'badge_bg'=>'#e0f2fe', 'badge_text'=>'#0369a1'],
  'terlewat'    => ['label'=>'Terlewat',     'condition'=>"DATE(ks.jadwal) < '$current_date' AND ks.status != 'selesai'" . $rescheduledExclusion,            'icon'=>'warning_amber',  'color'=>'#e11d48', 'bg_gradient'=>'linear-gradient(135deg, #f43f5e, #be123c)', 'bg_soft'=>'#fff1f2', 'badge_bg'=>'#ffe4e6', 'badge_text'=>'#9f1239'],
  'selesai'     => ['label'=>'Selesai',      'condition'=>"ks.status = 'selesai'",                                                                           'icon'=>'task_alt',       'color'=>'#059669', 'bg_gradient'=>'linear-gradient(135deg, #10b981, #047857)', 'bg_soft'=>'#ecfdf5', 'badge_bg'=>'#d1fae5', 'badge_text'=>'#065f46'],
  'waiting'     => ['label'=>'Waiting List', 'condition'=>"ks.status = 'waiting'",                                                                           'icon'=>'hourglass_empty','color'=>'#d97706', 'bg_gradient'=>'linear-gradient(135deg, #f59e0b, #b45309)', 'bg_soft'=>'#fffbeb', 'badge_bg'=>'#fef3c7', 'badge_text'=>'#92400e'],
];

$counts = [];
foreach ($tab_meta as $k => $m) {
  $queryStr = "SELECT COUNT(DISTINCT ks.id) AS c FROM kegiatan_sales ks 
               LEFT JOIN sales_customer c ON ks.id_customer = c.id ";
               
  if ($selectedSales !== 'all') {
      $queryStr .= "INNER JOIN team_kegiatan_sales tks ON ks.id = tks.id_kegiatan_sales ";
  }
  if ($visitFreqWhereSql !== '') {
      $queryStr .= $visitFreqAggJoin;
  }
  
  $queryStr .= "WHERE ks.deleted_at IS NULL AND {$m['condition']} ";
  
  if ($selectedWilayah !== 'all') {
      $queryStr .= "AND c.id_wilayah = '$selectedWilayah' ";
  }
  if ($selectedSales !== 'all') {
      $queryStr .= "AND tks.id_sales = '$selectedSales' AND tks.deleted_at IS NULL ";
  }
  if (!empty($searchCustomer)) {
      $safeSearch = mysqli_real_escape_string($conn, $searchCustomer);
      $queryStr .= "AND c.nama LIKE '%$safeSearch%' ";
  }
  if ($visitFreqWhereSql !== '') {
      $queryStr .= $visitFreqWhereSql;
  }
  
  $r = mysqli_query($conn, $queryStr);
  $counts[$k] = ($r && ($row = mysqli_fetch_assoc($r))) ? (int)$row['c'] : 0;
}

// ── 1. Data Progress & Greeting ────────────────────────────────────────────
$totalHariIni = $counts['hari-ini'] ?? 0;
$qSelesaiToday = mysqli_query($conn, "
    SELECT COUNT(DISTINCT ks.id) AS total 
    FROM kegiatan_sales ks 
    WHERE ks.deleted_at IS NULL AND DATE(ks.jadwal) = '$current_date' AND ks.status = 'selesai'
");
$selesaiHariIni = ($qSelesaiToday && ($rSt = mysqli_fetch_assoc($qSelesaiToday))) ? (int)$rSt['total'] : 0;
$progressPercent = ($totalHariIni > 0) ? min(100, round(($selesaiHariIni / $totalHariIni) * 100)) : 0;

$hour = (int)date('H');
if ($hour >= 4 && $hour < 11) {
    $greeting = "Selamat Pagi, 👋";
    $greetingSub = "Semangat beraktivitas & capai target hari ini!";
} elseif ($hour >= 11 && $hour < 15) {
    $greeting = "Selamat Siang, 👋";
    $greetingSub = "Pantau jadwal kunjungan & follow up customer.";
} elseif ($hour >= 15 && $hour < 18) {
    $greeting = "Selamat Sore, 👋";
    $greetingSub = "Review progres kunjungan & laporan harian.";
} else {
    $greeting = "Selamat Malam, 👋";
    $greetingSub = "Istirahat sejenak & siapkan jadwal esok hari.";
}

// Helper Avatar Gradient
function getSalesGradient($name) {
    $gradients = [
        'linear-gradient(135deg, #3b82f6, #1d4ed8)', // Blue
        'linear-gradient(135deg, #8b5cf6, #6d28d9)', // Violet
        'linear-gradient(135deg, #ec4899, #be185d)', // Pink
        'linear-gradient(135deg, #10b981, #047857)', // Emerald
        'linear-gradient(135deg, #f59e0b, #b45309)', // Amber
        'linear-gradient(135deg, #06b6d4, #0e7490)', // Cyan
        'linear-gradient(135deg, #6366f1, #4338ca)', // Indigo
        'linear-gradient(135deg, #f97316, #c2410c)'  // Orange
    ];
    $idx = abs(crc32($name ?? 'Sales')) % count($gradients);
    return $gradients[$idx];
}

// ── 2. Data Trend Kunjungan (7 Hari Terakhir — 1 Query Cepat) ──────────────
$dates7 = [];
$counts7 = [];
$start7 = date('Y-m-d', strtotime('-6 days'));
$end7   = date('Y-m-d');
$trendMap7 = [];
$qTrend7 = mysqli_query($conn, "
    SELECT DATE(ks.jadwal) AS tgl, COUNT(DISTINCT ks.id) AS total
    FROM kegiatan_sales ks
    WHERE ks.deleted_at IS NULL AND ks.jadwal >= '$start7 00:00:00' AND ks.jadwal <= '$end7 23:59:59'
    GROUP BY DATE(ks.jadwal)
");
if ($qTrend7) {
    while ($rt7 = mysqli_fetch_assoc($qTrend7)) {
        $trendMap7[$rt7['tgl']] = (int)$rt7['total'];
    }
}
for ($i = 6; $i >= 0; $i--) {
    $dStr = date('Y-m-d', strtotime("-$i days"));
    $dates7[]  = date('d M', strtotime("-$i days"));
    $counts7[] = $trendMap7[$dStr] ?? 0;
}

// ── 3. Data Performa Kunjungan Sales ───────────────────────────────────────
$salesNames = [];
$salesVisits = [];
$qPerf = mysqli_query($conn, "
    SELECT COALESCE(s.nama_lengkap, tks.nama_sales, 'Sales') AS nama_sales, 
           COUNT(DISTINCT ks.id) AS total 
    FROM team_kegiatan_sales tks
    JOIN kegiatan_sales ks ON tks.id_kegiatan_sales = ks.id AND ks.deleted_at IS NULL
    LEFT JOIN sales s ON tks.id_sales = s.id
    WHERE tks.deleted_at IS NULL
    GROUP BY tks.id_sales, COALESCE(s.nama_lengkap, tks.nama_sales)
    ORDER BY total DESC
    LIMIT 8
");
if ($qPerf && mysqli_num_rows($qPerf) > 0) {
    while ($pRow = mysqli_fetch_assoc($qPerf)) {
        $salesNames[] = $pRow['nama_sales'];
        $salesVisits[] = (int)$pRow['total'];
    }
}
if (empty($salesNames)) {
    $salesNames = ['Edi Suprianto', 'Ecell Imoet'];
    $salesVisits = [171, 3];
}

// ── 4. Pre-Fetch Semua Tab + Batch Query Team/Pelaksanaan (Zero N+1!) ─────
$tabRows = [];
$allKegiatanIds = [];
foreach ($tab_meta as $k => $m) {
    $extraSelect = ($k === 'selesai') ? ", COALESCE(ps_ord.latest_co_at, ps_ord.latest_ci_at, ks.jadwal) AS sort_exec_at" : "";
    $sql = "SELECT DISTINCT ks.*, c.nama AS nama_customer, c.telp_pribadi AS cust_nomor, c.alamat, c.id AS customer_id{$extraSelect}
            FROM kegiatan_sales ks
            LEFT JOIN sales_customer c ON ks.id_customer = c.id ";

    if ($selectedSales !== 'all') {
        $sql .= "INNER JOIN team_kegiatan_sales tks ON ks.id = tks.id_kegiatan_sales ";
    }
    if ($visitFreqWhereSql !== '') {
        $sql .= $visitFreqAggJoin;
    }
    if ($k === 'selesai') {
        $sql .= "LEFT JOIN (
            SELECT kegiatan_id,
                   MAX(CASE WHEN co_at IS NOT NULL AND YEAR(co_at) > 2000 THEN co_at ELSE NULL END) AS latest_co_at,
                   MAX(CASE WHEN ci_at IS NOT NULL AND YEAR(ci_at) > 2000 THEN ci_at ELSE NULL END) AS latest_ci_at
            FROM pelaksanaan_sales
            GROUP BY kegiatan_id
        ) ps_ord ON ps_ord.kegiatan_id = ks.id ";
    }

    $sql .= "WHERE ks.deleted_at IS NULL AND {$m['condition']} ";

    if ($selectedWilayah !== 'all') {
        $sql .= "AND c.id_wilayah = '$selectedWilayah' ";
    }
    if ($selectedSales !== 'all') {
        $sql .= "AND tks.id_sales = '$selectedSales' AND tks.deleted_at IS NULL ";
    }
    if (!empty($searchCustomer)) {
        $safeSearch = mysqli_real_escape_string($conn, $searchCustomer);
        $sql .= "AND c.nama LIKE '%$safeSearch%' ";
    }
    if ($visitFreqWhereSql !== '') {
        $sql .= $visitFreqWhereSql;
    }

    if ($k === 'selesai') {
        $sql .= "ORDER BY sort_exec_at DESC, ks.jadwal DESC, ks.id DESC";
    } else {
        $sql .= "ORDER BY ks.jadwal ASC, ks.id DESC";
    }

    $tabRows[$k] = [];
    $resTab = mysqli_query($conn, $sql);
    if ($resTab) {
        while ($rTab = mysqli_fetch_assoc($resTab)) {
            $tabRows[$k][] = $rTab;
            $kidInt = (int)$rTab['id'];
            if ($kidInt > 0) {
                $allKegiatanIds[$kidInt] = $kidInt;
            }
        }
    }
}

// 1 query batch untuk seluruh tim sales & pelaksanaan di semua tab (menggantikan 300+ query N+1)
$salesByKegiatan = [];
if (!empty($allKegiatanIds)) {
    $idListSql = implode(',', array_values($allKegiatanIds));
    $sqlBatchSales = "
        SELECT tks.id_kegiatan_sales, s.nama AS nama_sales, s.foto AS foto_sales,
               ps.status AS status_pelaksanaan, ps.ci_at, ps.co_at,
               ps.lat_ci, ps.lon_ci, ps.lat_co, ps.lon_co, ps.tipe_prospek, ps.no_invoice
        FROM team_kegiatan_sales tks
        LEFT JOIN sales s ON tks.id_sales = s.id
        LEFT JOIN pelaksanaan_sales ps ON ps.kegiatan_id = tks.id_kegiatan_sales AND ps.sales_id = tks.id_sales
        WHERE tks.id_kegiatan_sales IN ($idListSql) AND tks.deleted_at IS NULL
    ";
    $resBatchSales = mysqli_query($conn, $sqlBatchSales);
    if ($resBatchSales) {
        while ($s = mysqli_fetch_assoc($resBatchSales)) {
            $kidKey = (int)$s['id_kegiatan_sales'];
            $st   = strtolower($s['status_pelaksanaan'] ?? 'dijadwalkan');
            $cls  = match($st) { 'berjalan'=>'status-running','selesai'=>'status-done','dibatalkan'=>'status-cancelled', default=>'status-scheduled' };
            $lbl  = match($st) { 'berjalan'=>'Berjalan','selesai'=>'Selesai','dibatalkan'=>'Dibatalkan', default=>'Dijadwalkan' };
            $ci_time = (!empty($s['ci_at']) && $s['ci_at'] !== '0000-00-00 00:00:00') ? date('H:i', strtotime($s['ci_at'])) : '';
            $co_time = (!empty($s['co_at']) && $s['co_at'] !== '0000-00-00 00:00:00') ? date('H:i', strtotime($s['co_at'])) : '';

            $salesByKegiatan[$kidKey][] = [
                'nama'         => $s['nama_sales'],
                'foto'         => $s['foto_sales'],
                'cls'          => $cls,
                'lbl'          => $lbl,
                'ci_time'      => $ci_time,
                'co_time'      => $co_time,
                'lat_ci'       => $s['lat_ci'] ?? '',
                'lon_ci'       => $s['lon_ci'] ?? '',
                'lat_co'       => $s['lat_co'] ?? '',
                'lon_co'       => $s['lon_co'] ?? '',
                'tipe_prospek' => $s['tipe_prospek'] ?? 'Biasa',
                'no_invoice'   => $s['no_invoice'] ?? ''
            ];
        }
    }
}
?>

<!-- ── STYLES (Ultra Modern, Colorful & Responsive) ────────────────────────── -->
<style>
/* ── 1. Hero Greeting Banner ── */
.hero-welcome-card {
  background: linear-gradient(135deg, #ffffff 0%, #f8fbff 100%);
  border: 1px solid #e2e8f0;
  border-left: 5px solid #2563eb !important;
  border-radius: 16px;
  box-shadow: 0 4px 20px -2px rgba(37, 99, 235, 0.08), 0 2px 6px -1px rgba(0, 0, 0, 0.04);
  padding: 20px 24px;
  position: relative;
  overflow: hidden;
}
.hero-welcome-card::before {
  content: '';
  position: absolute;
  top: -40px; right: -40px;
  width: 140px; height: 140px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(37,99,235,0.06) 0%, rgba(255,255,255,0) 70%);
  pointer-events: none;
}
.hero-avatar-badge {
  width: 48px; height: 48px;
  border-radius: 14px;
  background: linear-gradient(135deg, #3b82f6, #1d4ed8);
  color: #ffffff;
  display: flex; align-items: center; justify-content: center;
  box-shadow: 0 4px 14px rgba(37, 99, 235, 0.3);
  flex-shrink: 0;
}
.hero-greeting-pill {
  font-size: 13px;
  font-weight: 700;
  color: #475569;
  display: inline-flex; align-items: center; gap: 4px;
  margin-bottom: 2px;
}
.hero-user-name {
  font-family: 'Outfit', sans-serif;
  font-weight: 800;
  font-size: 22px;
  color: #0f172a;
  margin: 0 0 4px 0;
  letter-spacing: -0.02em;
}
.hero-date-pill {
  background: #f1f5f9;
  border: 1px solid #e2e8f0;
  padding: 3px 10px;
  border-radius: 20px;
  font-size: 12px;
  color: #475569;
}
.hero-live-badge {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  background: #ecfdf5;
  color: #059669;
  border: 1px solid #a7f3d0;
  padding: 2.5px 8px;
  border-radius: 20px;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.05em;
  font-family: monospace;
}
.hero-live-dot {
  width: 7px; height: 7px;
  border-radius: 50%;
  background: #10b981;
  box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
  animation: pulseGreen 1.8s infinite;
}
@keyframes pulseGreen {
  0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
  70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(16, 185, 129, 0); }
  100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
}

.hero-progress-box {
  display: flex;
  align-items: center;
  gap: 12px;
  background: #ffffff;
  border: 1.5px solid #e2e8f0;
  padding: 8px 16px;
  border-radius: 12px;
  box-shadow: 0 2px 8px rgba(0,0,0,0.03);
}
.hero-progress-label {
  font-size: 10px;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #64748b;
}
.hero-progress-val {
  font-size: 13.5px;
  font-weight: 700;
  color: #0f172a;
}
.hero-progress-percent {
  font-size: 11.5px;
  font-weight: 800;
  color: #10b981;
}
.hero-progress-icon-wrapper {
  width: 32px; height: 32px;
  border-radius: 50%;
  background: linear-gradient(135deg, #10b981, #059669);
  color: #fff;
  display: flex; align-items: center; justify-content: center;
  box-shadow: 0 2px 8px rgba(16, 185, 129, 0.3);
}
.hero-btn-add {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  background: linear-gradient(135deg, #2563eb, #1d4ed8);
  color: #ffffff !important;
  font-size: 12.5px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  padding: 10px 18px;
  border-radius: 12px;
  box-shadow: 0 4px 14px rgba(37, 99, 235, 0.35);
  text-decoration: none;
  transition: all 0.22s ease;
}
.hero-btn-add:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 20px rgba(37, 99, 235, 0.45);
  color: #ffffff !important;
}

/* ── 2. Filter Bar Modern ── */
.filter-card-modern {
  background: #ffffff;
  border-radius: 14px;
  border: 1px solid #e2e8f0;
  box-shadow: 0 4px 16px -2px rgba(0, 0, 0, 0.04);
}
.filter-label {
  font-size: 10.5px;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #475569;
  display: flex;
  align-items: center;
  gap: 6px;
  margin-bottom: 6px;
}
.filter-icon-pill {
  width: 20px; height: 20px;
  border-radius: 6px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 10px;
}
.filter-select, .filter-input {
  border-radius: 10px;
  border: 1.5px solid #e2e8f0;
  font-size: 12.5px;
  font-weight: 600;
  color: #1e293b;
  padding: 7px 12px;
  transition: all 0.2s;
  background-color: #f8fafc;
}
.filter-select:focus, .filter-input:focus {
  background-color: #ffffff;
  border-color: #3b82f6;
  box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
  outline: none;
}
.btn-filter-search {
  flex-grow: 1;
  background: linear-gradient(135deg, #3b82f6, #2563eb);
  color: #fff;
  border: none;
  border-radius: 10px;
  font-size: 12px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  padding: 8px 14px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  box-shadow: 0 3px 10px rgba(37, 99, 235, 0.25);
  transition: all 0.2s;
  height: 38px;
}
.btn-filter-search:hover {
  transform: translateY(-1px);
  box-shadow: 0 5px 16px rgba(37, 99, 235, 0.35);
  color: #fff;
}
.btn-filter-reset {
  background: #f1f5f9;
  color: #475569;
  border: 1.5px solid #e2e8f0;
  border-radius: 10px;
  font-size: 12px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  padding: 8px 12px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  text-decoration: none;
  transition: all 0.2s;
  height: 38px;
}
.btn-filter-reset:hover {
  background: #e2e8f0;
  color: #0f172a;
  transform: translateY(-1px);
}

/* ── 3. Analytics Charts Cards ── */
.chart-card-premium {
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  box-shadow: 0 4px 16px -2px rgba(0, 0, 0, 0.04);
  overflow: hidden;
}
.chart-card-header {
  padding: 14px 18px 6px;
}
.chart-title-badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}
.chart-title-badge .material-symbols-outlined { font-size: 18px; }
.trend-badge { color: #0284c7; }
.performa-badge { color: #9333ea; }

/* ── 4. Vibrant Stat Cards ── */
.stat-card-vibrant {
  background: #ffffff;
  border-radius: 14px;
  border: 1px solid #e2e8f0;
  box-shadow: 0 4px 16px -2px rgba(0, 0, 0, 0.03);
  cursor: pointer;
  overflow: hidden;
  position: relative;
  transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
}
.stat-card-vibrant:hover {
  transform: translateY(-4px);
  box-shadow: 0 12px 28px -4px rgba(0, 0, 0, 0.08);
}
.stat-card-top {
  padding: 16px 18px;
}
.stat-theme-label {
  font-size: 11px;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  margin-bottom: 4px;
}
.stat-theme-count {
  font-family: 'Outfit', sans-serif;
  font-size: 28px;
  font-weight: 800;
  line-height: 1;
  margin: 0;
}
.stat-theme-icon {
  width: 44px; height: 44px;
  border-radius: 12px;
  display: flex; align-items: center; justify-content: center;
  color: #fff;
  transition: transform 0.25s;
}
.stat-card-vibrant:hover .stat-theme-icon {
  transform: scale(1.1) rotate(6deg);
}
.stat-theme-icon .material-symbols-outlined { font-size: 22px; }
.stat-theme-footer {
  padding: 7px 18px;
  font-size: 11px;
  font-weight: 700;
  display: flex;
  align-items: center;
  gap: 6px;
  border-top: 1px solid rgba(0,0,0,0.04);
}
.stat-theme-dot {
  width: 6px; height: 6px;
  border-radius: 50%;
}

/* Themes per Card */
.stat-theme-blue {
  border-left: 4.5px solid #2563eb !important;
  background: linear-gradient(135deg, #ffffff 0%, #eff6ff 100%);
}
.stat-theme-blue .stat-theme-label { color: #2563eb; }
.stat-theme-blue .stat-theme-count { color: #1e3a8a; }
.stat-theme-blue .stat-theme-icon { background: linear-gradient(135deg, #3b82f6, #1d4ed8); box-shadow: 0 4px 12px rgba(37,99,235,0.3); }
.stat-theme-blue .stat-theme-footer { background: #f0f7ff; color: #1e40af; }
.stat-theme-blue .stat-theme-dot { background: #2563eb; }

.stat-theme-cyan {
  border-left: 4.5px solid #0284c7 !important;
  background: linear-gradient(135deg, #ffffff 0%, #f0f9ff 100%);
}
.stat-theme-cyan .stat-theme-label { color: #0284c7; }
.stat-theme-cyan .stat-theme-count { color: #075985; }
.stat-theme-cyan .stat-theme-icon { background: linear-gradient(135deg, #0ea5e9, #0284c7); box-shadow: 0 4px 12px rgba(2,132,199,0.3); }
.stat-theme-cyan .stat-theme-footer { background: #f0f9ff; color: #0369a1; }
.stat-theme-cyan .stat-theme-dot { background: #0ea5e9; }

.stat-theme-rose {
  border-left: 4.5px solid #e11d48 !important;
  background: linear-gradient(135deg, #ffffff 0%, #fff1f2 100%);
}
.stat-theme-rose .stat-theme-label { color: #e11d48; }
.stat-theme-rose .stat-theme-count { color: #9f1239; }
.stat-theme-rose .stat-theme-icon { background: linear-gradient(135deg, #f43f5e, #be123c); box-shadow: 0 4px 12px rgba(225,29,72,0.3); }
.stat-theme-rose .stat-theme-footer { background: #fff1f2; color: #be123c; }
.stat-theme-rose .stat-theme-dot { background: #f43f5e; }

.stat-theme-emerald {
  border-left: 4.5px solid #059669 !important;
  background: linear-gradient(135deg, #ffffff 0%, #ecfdf5 100%);
}
.stat-theme-emerald .stat-theme-label { color: #059669; }
.stat-theme-emerald .stat-theme-count { color: #065f46; }
.stat-theme-emerald .stat-theme-icon { background: linear-gradient(135deg, #10b981, #047857); box-shadow: 0 4px 12px rgba(5,150,105,0.3); }
.stat-theme-emerald .stat-theme-footer { background: #ecfdf5; color: #047857; }
.stat-theme-emerald .stat-theme-dot { background: #10b981; }

/* ── 5. Tab Navigation Bar ── */
.tab-pills-wrapper {
  background: #f8fafc;
  border-radius: 16px 16px 0 0;
  padding: 10px 14px 0;
  border: 1px solid #e2e8f0;
  border-bottom: none;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  scrollbar-width: none;
}
.tab-pills-wrapper::-webkit-scrollbar { display: none; }
.tab-pills { gap: 6px; flex-wrap: nowrap; border-bottom: none; }
.tab-pill {
  display: flex; align-items: center; gap: 7px;
  padding: 10px 18px;
  border-radius: 12px 12px 0 0;
  border: none;
  background: transparent;
  color: #64748b;
  font-size: 13px; font-weight: 700;
  cursor: pointer;
  transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
  position: relative;
  white-space: nowrap;
  flex-shrink: 0;
  touch-action: manipulation !important;
}
.tab-pill:hover { background: rgba(0,0,0,0.03); color: #1e293b; }
.tab-pill.active {
  background: #ffffff;
  color: var(--accent) !important;
  box-shadow: 0 -4px 16px rgba(0,0,0,0.05);
}
.tab-pill.active::after {
  content: '';
  position: absolute;
  bottom: 0; left: 14px; right: 14px;
  height: 3px;
  background: var(--accent);
  border-radius: 3px 3px 0 0;
}
.tab-icon { font-size: 18px; }
.tab-badge {
  display: inline-flex; align-items: center; justify-content: center;
  min-width: 22px; height: 22px; padding: 0 8px;
  border-radius: 20px;
  font-size: 11px; font-weight: 800;
  margin-left: 2px;
}

/* ── 6. Section Header Modern ── */
.section-header-modern {
  display: flex; align-items: center; justify-content: space-between;
  padding: 14px 20px;
  background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
  border-radius: 10px 10px 0 0;
  box-shadow: 0 4px 12px rgba(15, 23, 42, 0.15);
  margin-top: 15px;
}
.section-header-modern h6 { 
  margin: 0; font-size: 13px; font-weight: 800; color: #ffffff; 
  letter-spacing: 0.04em; text-transform: uppercase;
}
.section-header-icon-pill {
  width: 28px; height: 28px;
  border-radius: 8px;
  display: flex; align-items: center; justify-content: center;
}

/* ── 7. Accurate Online Style Dense ERP Grid Table ── */
.tab-pane { 
  background: transparent !important; 
  box-shadow: none !important; 
  border: none !important; 
}
.keg-list-container {
  background: #ffffff;
  border: 1px solid #cbd5e1;
  border-top: none;
  border-radius: 0 0 8px 8px;
  padding: 0;
  box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
  overflow: hidden;
}
.acc-table-scroll {
  width: 100%;
  overflow-x: auto;
  max-height: 70vh;
  overflow-y: auto;
}
.acc-table {
  width: 100%;
  min-width: 980px;
  border-collapse: collapse;
  font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Tahoma, Arial, sans-serif;
  font-size: 12.5px;
  color: #1e293b;
  margin: 0;
}
.acc-table thead th {
  background: #e9eff5;
  color: #1e293b;
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  padding: 9px 10px;
  border-right: 1px solid #cbd5e1;
  border-bottom: 2px solid #94a3b8;
  white-space: nowrap;
  position: sticky;
  top: 0;
  z-index: 3;
  text-align: left;
  user-select: none;
}
.acc-table thead th:last-child { border-right: none; }
.acc-table tbody tr.keg-row {
  background: #ffffff;
  transition: background-color 0.12s ease;
}
.acc-table tbody tr.keg-row:nth-child(even) {
  background: #f8fafc;
}
.acc-table tbody tr.keg-row:hover {
  background: #ebf5ff !important;
}
.acc-table tbody td {
  padding: 7px 10px;
  border-right: 1px solid #e2e8f0;
  border-bottom: 1px solid #cbd5e1;
  vertical-align: middle;
  line-height: 1.38;
}
.acc-table tbody td:last-child { border-right: none; }
.acc-col-no {
  width: 44px;
  text-align: center !important;
  font-family: ui-monospace, 'SF Mono', 'JetBrains Mono', monospace;
  font-size: 11.5px;
  font-weight: 700;
  color: #64748b;
  border-left: 3px solid var(--row-accent, #2563eb);
}
.acc-col-jadwal {
  width: 124px;
  white-space: nowrap;
}
.acc-date-main {
  font-weight: 700;
  color: #0f172a;
  font-size: 12.5px;
}
.acc-time-sub {
  font-size: 11px;
  color: #64748b;
  font-family: ui-monospace, 'SF Mono', monospace;
}
.acc-cust-link {
  font-weight: 700;
  color: #0f172a;
  text-decoration: none;
  font-size: 12.5px;
}
.acc-cust-link:hover {
  color: #1d4ed8;
  text-decoration: underline;
}
.acc-visit-tag {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  padding: 1px 6px;
  border-radius: 3px;
  font-size: 10.5px;
  font-weight: 700;
  cursor: pointer;
  margin-left: 4px;
  line-height: 1.3;
  vertical-align: middle;
}
.acc-visit-1     { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; }
.acc-visit-2     { background: #eef2ff; color: #3730a3; border: 1px solid #c7d2fe; }
.acc-visit-3plus { background: #f3e8ff; color: #6b21a8; border: 1px solid #d8b4fe; }
.acc-visit-tag:hover { filter: brightness(0.95); }
.acc-wa-link {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 11.5px;
  font-weight: 600;
  color: #047857;
  text-decoration: none;
  margin-top: 2px;
  font-family: ui-monospace, 'SF Mono', monospace;
}
.acc-wa-link:hover { color: #065f46; text-decoration: underline; }
.acc-resched-note {
  font-size: 10.5px;
  color: #be123c;
  background: #fff1f2;
  border: 1px solid #fecdd3;
  padding: 1px 6px;
  border-radius: 3px;
  margin-top: 3px;
  display: inline-block;
}
.acc-sales-row {
  padding: 2px 0;
}
.acc-sales-row + .acc-sales-row {
  border-top: 1px dashed #e2e8f0;
  margin-top: 3px;
  padding-top: 4px;
}
.acc-sales-name {
  font-weight: 700;
  color: #0f172a;
  font-size: 12.5px;
}
.acc-prospek-tag {
  font-size: 9.5px;
  font-weight: 700;
  padding: 1px 5px;
  border-radius: 3px;
  text-transform: uppercase;
  margin-left: 4px;
}
.acc-inv-tag {
  display: inline-block;
  font-size: 10px;
  font-family: ui-monospace, 'SF Mono', monospace;
  font-weight: 700;
  color: #1d4ed8;
  background: #eff6ff;
  border: 1px solid #bfdbfe;
  padding: 0 5px;
  border-radius: 3px;
  margin-top: 2px;
}
.acc-status-tag {
  display: inline-block;
  font-size: 11px;
  font-weight: 700;
  padding: 2px 8px;
  border-radius: 3px;
  white-space: nowrap;
  text-align: center;
  min-width: 78px;
}
.acc-status-tag.status-scheduled { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; }
.acc-status-tag.status-running   { background: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc; }
.acc-status-tag.status-done      { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
.acc-status-tag.status-cancelled { background: #fee2e2; color: #b91c1c; border: 1px solid #fca5a5; }
.acc-gps-stack {
  font-family: ui-monospace, 'SF Mono', 'JetBrains Mono', monospace;
  font-size: 11px;
  white-space: nowrap;
  line-height: 1.45;
}
.acc-gps-line { display: flex; align-items: center; gap: 4px; }
.acc-gps-lbl { font-weight: 700; width: 28px; display: inline-block; }
.acc-gps-in  { color: #15803d; font-weight: 700; }
.acc-gps-out { color: #b91c1c; font-weight: 700; }
.acc-gps-dim { color: #94a3b8; }
.acc-map-pin { text-decoration: none; font-size: 11px; }
.acc-alamat {
  font-size: 12px;
  color: #334155;
  line-height: 1.38;
  min-width: 200px;
}
.acc-actions {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
  white-space: nowrap;
}
.acc-btn {
  width: 27px;
  height: 27px;
  border-radius: 4px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  text-decoration: none;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  cursor: pointer;
  padding: 0;
  transition: background-color 0.12s ease, color 0.12s ease, border-color 0.12s ease;
}
.acc-btn .material-symbols-outlined { font-size: 16px; }
.acc-btn-view    { color: #1d4ed8; border-color: #bfdbfe; background: #eff6ff; }
.acc-btn-view:hover    { background: #1d4ed8; color: #ffffff; border-color: #1d4ed8; }
.acc-btn-resched { color: #4338ca; border-color: #c7d2fe; background: #eef2ff; }
.acc-btn-resched:hover { background: #4338ca; color: #ffffff; border-color: #4338ca; }
.acc-btn-edit    { color: #047857; border-color: #a7f3d0; background: #ecfdf5; }
.acc-btn-edit:hover    { background: #047857; color: #ffffff; border-color: #047857; }
.acc-btn-delete  { color: #b91c1c; border-color: #fecaca; background: #fef2f2; }
.acc-btn-delete:hover  { background: #b91c1c; color: #ffffff; border-color: #b91c1c; }
.acc-btn-approve { color: #15803d; border-color: #86efac; background: #f0fdf4; }
.acc-btn-approve:hover { background: #15803d; color: #ffffff; border-color: #15803d; }
.acc-table-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
  padding: 7px 12px;
  background: #f1f5f9;
  border-top: 1px solid #cbd5e1;
  font-size: 11.5px;
  font-weight: 600;
  color: #475569;
}
/* Tampilan modern lembut saat Sales V1 aktif (Sales V2 pakai Accurate ERP full grid) */
html[data-sales-version="v1"] .acc-table thead th {
  background: #0f172a;
  color: #f8fafc;
  border-right: none;
  border-bottom: none;
  padding: 11px 12px;
}
html[data-sales-version="v1"] .acc-table tbody td {
  padding: 11px 12px;
  border-right: none;
  border-bottom: 1px solid #f1f5f9;
}
html[data-sales-version="v1"] .acc-status-tag,
html[data-sales-version="v1"] .acc-visit-tag {
  border-radius: 999px;
  padding: 3px 9px;
}
html[data-sales-version="v1"] .acc-btn {
  width: 32px;
  height: 32px;
  border-radius: 9px;
}

/* ── 8. Inline Filter Bar ── */
.inline-search-bar {
  padding: 12px 20px;
  background: #f8fafc;
  border-bottom: 1px solid #e2e8f0;
}
.inline-filter-row {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}
.inline-search-wrapper {
  position: relative;
  display: flex;
  align-items: center;
  flex: 1;
  min-width: 200px;
  max-width: 340px;
}
.inline-date-wrapper {
  position: relative;
  display: flex;
  align-items: center;
  min-width: 160px;
  max-width: 200px;
}
.inline-visit-wrapper {
  position: relative;
  display: flex;
  align-items: center;
  min-width: 168px;
  max-width: 210px;
}
.inline-visit-select {
  width: 100%;
  padding: 8px 30px 8px 36px;
  border: 1.5px solid #e2e8f0;
  border-radius: 10px;
  font-size: 12.5px;
  font-weight: 600;
  color: #1e293b;
  background-color: #ffffff;
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 16 16' fill='%23475569'%3E%3Cpath fill-rule='evenodd' d='M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708z'/%3E%3C/svg%3E");
  background-repeat: no-repeat;
  background-position: right 10px center;
  background-size: 11px;
  appearance: none;
  -webkit-appearance: none;
  outline: none;
  cursor: pointer;
  transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
  font-family: inherit;
}
.inline-visit-select:focus {
  border-color: #7e22ce;
  box-shadow: 0 0 0 3px rgba(126, 34, 206, 0.12);
}
.inline-search-icon, .inline-date-icon {
  position: absolute;
  left: 12px;
  font-size: 18px;
  color: #94a3b8;
  pointer-events: none;
  transition: color 0.2s;
  z-index: 1;
}
.inline-search-input, .inline-date-input {
  width: 100%;
  padding: 8px 36px 8px 38px;
  border: 1.5px solid #e2e8f0;
  border-radius: 10px;
  font-size: 12.5px;
  font-weight: 600;
  color: #1e293b;
  background: #ffffff;
  outline: none;
  transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
  font-family: inherit;
}
.inline-search-input::placeholder {
  color: #94a3b8;
  font-weight: 400;
}
.inline-search-input:focus, .inline-date-input:focus {
  border-color: #3b82f6;
  box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
}
.inline-search-count {
  font-size: 11px;
  font-weight: 800;
  color: #2563eb;
  background: #eff6ff;
  border: 1px solid #bfdbfe;
  padding: 4px 10px;
  border-radius: 20px;
  opacity: 0;
  transition: opacity 0.2s;
  white-space: nowrap;
  flex-shrink: 0;
}
.inline-search-count.visible { opacity: 1; }
.inline-search-clear {
  position: absolute;
  right: 6px;
  width: 24px; height: 24px;
  border: none;
  background: #f1f5f9;
  border-radius: 6px;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #64748b;
  transition: all 0.15s;
  padding: 0;
  z-index: 1;
}
.inline-search-clear:hover { background: #e2e8f0; color: #0f172a; }

.keg-row.filtered-hidden { display: none !important; }
.keg-row.filtered-highlight { animation: rowHighlight 0.4s ease; }
@keyframes rowHighlight {
  0% { background: rgba(59, 130, 246, 0.08); }
  100% { background: #ffffff; }
}

/* ── 9. Empty State ── */
.empty-state-premium { 
  text-align: center; 
  padding: 50px 30px; 
  background: #ffffff; 
  border-radius: 16px; 
  border: 2px dashed #e2e8f0;
  max-width: 440px;
  margin: 30px auto;
}
.empty-icon-wrapper {
  width: 72px; height: 72px;
  margin: 0 auto;
  background: color-mix(in srgb, var(--accent) 12%, transparent);
  border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
}
.empty-icon-pulsing {
  font-size: 34px;
  color: var(--accent);
  animation: pulse 2s infinite ease-in-out;
}
.empty-title { font-size: 16px; font-weight: 800; color: #1e293b; }
.empty-sub { font-size: 13px; color: #64748b; margin-top: 6px; }

@keyframes pulse {
  0% { transform: scale(1); opacity: 0.8; }
  50% { transform: scale(1.08); opacity: 1; }
  100% { transform: scale(1); opacity: 0.8; }
}

/* ── 10. Responsive Breakpoints ── */
@media (max-width: 991px) {
  .hero-welcome-body {
    flex-direction: column;
    align-items: stretch;
  }
}
@media (max-width: 767px) {
  .stat-theme-count { font-size: 24px; }
  .inline-filter-row {
    flex-direction: column;
    align-items: stretch;
  }
  .inline-search-wrapper, .inline-date-wrapper, .inline-visit-wrapper {
    max-width: 100%;
    width: 100%;
  }
}

/* ── Modals Style ── */
.modal-overlay-custom {
  display: none;
  position: fixed; inset: 0;
  background: rgba(15, 23, 42, 0.6);
  backdrop-filter: blur(4px);
  z-index: 9999;
  justify-content: center; align-items: center;
}
.modal-overlay-custom.active { display: flex; }
.modal-card-custom {
  background: #ffffff;
  border-radius: 20px;
  padding: 32px;
  width: 90%; max-width: 420px;
  text-align: center;
  box-shadow: 0 25px 60px rgba(0,0,0,0.2);
  animation: modalSlideIn 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
}
@keyframes modalSlideIn {
  from { opacity: 0; transform: scale(0.9) translateY(20px); }
  to { opacity: 1; transform: scale(1) translateY(0); }
}
.modal-icon-custom {
  width: 60px; height: 60px;
  border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  margin: 0 auto 16px;
}
.modal-icon-custom span { font-size: 30px; }
.modal-title-custom { font-size: 18px; font-weight: 800; color: #0f172a; margin-bottom: 8px; }
.modal-desc-custom { font-size: 13px; color: #64748b; line-height: 1.6; margin-bottom: 24px; }
.modal-actions-custom { display: flex; gap: 10px; justify-content: center; }
.modal-btn-cancel {
  padding: 10px 22px; border-radius: 10px;
  background: #f1f5f9; color: #475569;
  border: 1.5px solid #e2e8f0;
  font-weight: 700; font-size: 13px;
  cursor: pointer; transition: all 0.2s;
}
.modal-btn-cancel:hover { background: #e2e8f0; }

/* Reschedule Modal Specific */
.modal-overlay-resched {
  position: fixed; inset: 0;
  background: rgba(15, 23, 42, 0.6);
  backdrop-filter: blur(4px);
  display: none; align-items: center; justify-content: center;
  z-index: 9999;
}
.modal-overlay-resched.active { display: flex; }
.modal-card-resched {
  background: #ffffff;
  border-radius: 20px;
  width: 90%; max-width: 460px;
  box-shadow: 0 25px 60px rgba(0,0,0,0.2);
  animation: modalSlideIn 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
  overflow: hidden;
}
.resched-header {
  background: linear-gradient(135deg, #1e3a5f, #2563eb);
  padding: 22px 26px;
  color: #ffffff;
}
.resched-header h4 {
  font-size: 17px; font-weight: 800; margin: 0 0 4px;
  display: flex; align-items: center; gap: 8px;
}
.resched-header p {
  font-size: 12px; color: rgba(255,255,255,0.75); margin: 0;
}
.resched-customer-badge {
  display: inline-block;
  background: rgba(255,255,255,0.18);
  padding: 3px 12px; border-radius: 20px;
  font-size: 11.5px; font-weight: 700;
  margin-top: 8px;
  border: 1px solid rgba(255,255,255,0.15);
}
.resched-body { padding: 22px 26px; }
.resched-label {
  font-size: 11px; font-weight: 800; color: #475569;
  text-transform: uppercase; letter-spacing: 0.05em;
  margin-bottom: 6px; display: flex; align-items: center; gap: 4px;
}
.resched-input {
  width: 100%; padding: 10px 14px;
  border: 1.5px solid #e2e8f0; border-radius: 10px;
  font-size: 13px; font-weight: 600; color: #1e293b;
  background: #f8fafc; outline: none;
  transition: all 0.2s;
  font-family: inherit;
}
.resched-input:focus {
  border-color: #3b82f6;
  box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
  background: #ffffff;
}
textarea.resched-input { resize: vertical; min-height: 70px; }
.resched-footer {
  padding: 0 26px 22px;
  display: flex; gap: 10px; justify-content: flex-end;
}
.resched-btn-submit {
  padding: 10px 22px; border-radius: 10px;
  background: linear-gradient(135deg, #2563eb, #1d4ed8);
  color: #fff; border: none;
  font-weight: 700; font-size: 13px;
  cursor: pointer; transition: all 0.2s;
  box-shadow: 0 4px 14px rgba(37, 99, 235, 0.3);
  display: flex; align-items: center; gap: 6px;
}
.resched-btn-submit:hover { transform: translateY(-1px); box-shadow: 0 6px 20px rgba(37,99,235,0.4); }
</style>

<!-- ── 1. HERO GREETING BANNER (Ultra Modern & Berwarna) ──────────────────────────── -->
<div class="col-12 mb-4">
  <div class="hero-welcome-card">
    <div class="hero-welcome-body d-flex flex-wrap align-items-center justify-content-between gap-3">
      
      <!-- Greeting & User Info -->
      <div class="d-flex align-items-center gap-3">
        <div class="hero-avatar-badge d-none d-sm-flex">
          <span class="material-symbols-outlined" style="font-size: 28px;">account_circle</span>
        </div>
        <div>
          <div class="hero-greeting-pill">
            <span><?= $greeting; ?></span>
          </div>
          <h3 class="hero-user-name">
            <?= htmlspecialchars($nmUser ?? 'Super Admin'); ?>
          </h3>
          <div class="d-flex align-items-center gap-2 flex-wrap text-secondary" style="font-size: 12.5px;">
            <span class="hero-date-pill">
              <i class="fa-regular fa-calendar text-primary me-1"></i>
              <?= formatTanggal('EEEE, d MMMM yyyy', date('Y-m-d')); ?> • <span id="heroLiveClock" class="fw-bold text-dark font-monospace"><?= date('H:i:s'); ?></span>
            </span>
            <span class="hero-live-badge">
              <span class="hero-live-dot"></span>
              LIVE
            </span>
          </div>
        </div>
      </div>

      <!-- Right Controls: Progress & Action -->
      <div class="d-flex align-items-center gap-3 flex-wrap">
        <!-- Progress Box -->
        <div class="hero-progress-box">
          <div class="hero-progress-info">
            <div class="hero-progress-label">Progress Hari Ini •</div>
            <div class="hero-progress-val">
              <strong><?= $selesaiHariIni; ?></strong> / <?= $totalHariIni; ?> Selesai
              <span class="hero-progress-percent">(<?= $progressPercent; ?>%)</span>
            </div>
          </div>
          <div class="hero-progress-icon-wrapper">
            <span class="material-symbols-outlined" style="font-size: 18px;">check</span>
          </div>
        </div>

        <!-- Tombol Tambah Kegiatan -->
        <a href="kegiatan-baru.php" class="hero-btn-add">
          <span class="material-symbols-outlined" style="font-size: 18px;">add_circle</span>
          <span>Tambah Kegiatan</span>
        </a>
      </div>

    </div>
  </div>
</div>

<!-- ── 2. FILTER BAR (Vibrant Category Badges) ──────────────────────────────────── -->
<div class="col-12 mb-4">
  <div class="filter-card-modern">
    <div class="card-body p-3 p-md-3.5">
      <form method="GET" action="kegiatan.php" class="row g-2.5 align-items-end">
        
        <!-- Filter Wilayah -->
        <div class="col-12 col-md-2">
          <label class="filter-label">
            <span class="filter-icon-pill" style="background:#e0f2fe; color:#0284c7;">
              <i class="fa-solid fa-map-location-dot"></i>
            </span>
            Filter Wilayah
          </label>
          <select name="filter_wilayah" class="form-select filter-select">
            <option value="all" <?= ($selectedWilayah === 'all') ? 'selected' : ''; ?>>Semua Wilayah</option>
            <?php
            $qWil = mysqli_query($conn, "SELECT * FROM wilayah WHERE deleted_at IS NULL ORDER BY nama ASC");
            if ($qWil && mysqli_num_rows($qWil) > 0) {
              while ($w = mysqli_fetch_assoc($qWil)) {
                $sel = ($selectedWilayah == $w['id']) ? 'selected' : '';
                echo "<option value='{$w['id']}' $sel>" . htmlspecialchars($w['nama']) . "</option>";
              }
            }
            ?>
          </select>
        </div>

        <!-- Filter Sales -->
        <div class="col-12 col-md-2">
          <label class="filter-label">
            <span class="filter-icon-pill" style="background:#e0e7ff; color:#4f46e5;">
              <i class="fa-solid fa-user-tie"></i>
            </span>
            Filter Sales
          </label>
          <select name="filter_sales" class="form-select filter-select">
            <option value="all" <?= ($selectedSales === 'all') ? 'selected' : ''; ?>>Semua Sales</option>
            <?php
            $qSal = mysqli_query($conn, "SELECT id, nama_lengkap FROM sales WHERE deleted_at IS NULL ORDER BY nama_lengkap ASC");
            if ($qSal && mysqli_num_rows($qSal) > 0) {
              while ($s = mysqli_fetch_assoc($qSal)) {
                $sel = ($selectedSales == $s['id']) ? 'selected' : '';
                echo "<option value='{$s['id']}' $sel>" . htmlspecialchars($s['nama_lengkap']) . "</option>";
              }
            }
            ?>
          </select>
        </div>

        <!-- Filter Jumlah Visit / Toko -->
        <div class="col-12 col-md-2">
          <label class="filter-label">
            <span class="filter-icon-pill" style="background:#f3e8ff; color:#7e22ce;">
              <i class="fa-solid fa-repeat"></i>
            </span>
            Jml Visit / Toko
          </label>
          <select name="filter_visit_freq" class="form-select filter-select">
            <option value="all" <?= ($selectedVisitFreq === 'all' || $selectedVisitFreq === '') ? 'selected' : ''; ?>>Semua Jml Visit</option>
            <option value="1" <?= ($selectedVisitFreq === '1') ? 'selected' : ''; ?>>1× Visit (Baru)</option>
            <option value="2" <?= ($selectedVisitFreq === '2') ? 'selected' : ''; ?>>2× Visit / Toko</option>
            <option value="3" <?= ($selectedVisitFreq === '3') ? 'selected' : ''; ?>>3× Visit / Toko</option>
            <option value="2plus" <?= ($selectedVisitFreq === '2plus') ? 'selected' : ''; ?>>≥ 2× Visit (Repeat)</option>
            <option value="3plus" <?= ($selectedVisitFreq === '3plus') ? 'selected' : ''; ?>>≥ 3× Visit (Sering)</option>
            <option value="5plus" <?= ($selectedVisitFreq === '5plus') ? 'selected' : ''; ?>>≥ 5× Visit (Prioritas)</option>
          </select>
        </div>

        <!-- Nama Customer -->
        <div class="col-12 col-md-4">
          <label class="filter-label">
            <span class="filter-icon-pill" style="background:#d1fae5; color:#059669;">
              <i class="fa-solid fa-store"></i>
            </span>
            Nama Customer
          </label>
          <div class="input-group">
            <input type="text" name="search_customer" class="form-control filter-input" placeholder="Ketik nama customer..." value="<?= htmlspecialchars($searchCustomer); ?>">
          </div>
        </div>

        <!-- Action Buttons -->
        <div class="col-12 col-md-2 d-flex gap-2">
          <button type="submit" class="btn-filter-search">
            <i class="fa-solid fa-magnifying-glass"></i> Cari
          </button>
          <a href="kegiatan.php?reset_filter=1" class="btn-filter-reset" title="Reset Semua Filter">
            <i class="fa-solid fa-rotate-right"></i> Reset
          </a>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ── 3. ANALYTICS CHARTS (Vibrant Gradient Area & Bars) ────────────────────────── -->
<div class="col-12 mb-4">
  <div class="row g-3">
    <!-- Chart 1: Trend Kunjungan (7 Hari Terakhir) -->
    <div class="col-12 col-lg-7">
      <div class="chart-card-premium h-100">
        <div class="chart-card-header d-flex align-items-center justify-content-between">
          <div class="chart-title-badge trend-badge">
            <span class="material-symbols-outlined">trending_up</span>
            <span>Trend Kunjungan (7 Hari Terakhir)</span>
          </div>
          <span class="badge bg-light text-primary fw-bold" style="font-size: 11px; border: 1px solid #bfdbfe;">
            7 Hari
          </span>
        </div>
        <div class="card-body px-2 pb-2 pt-1">
          <div id="trendKunjunganChart" style="min-height: 220px;"></div>
        </div>
      </div>
    </div>

    <!-- Chart 2: Performa Kunjungan Sales -->
    <div class="col-12 col-lg-5">
      <div class="chart-card-premium h-100">
        <div class="chart-card-header d-flex align-items-center justify-content-between">
          <div class="chart-title-badge performa-badge">
            <span class="material-symbols-outlined">leaderboard</span>
            <span>Performa Kunjungan Sales</span>
          </div>
          <span class="badge bg-light text-purple fw-bold" style="font-size: 11px; border: 1px solid #e9d5ff; color: #9333ea;">
            Top Sales
          </span>
        </div>
        <div class="card-body px-2 pb-2 pt-1">
          <div id="performaSalesChart" style="min-height: 220px;"></div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ── 4. SUMMARY STAT CARDS (Ultra Colorful & Interactive) ──────────────────────── -->
<div class="col-12 mb-4">
  <div class="row g-3">
    
    <!-- Card 1: Hari Ini -->
    <div class="col-6 col-md-3">
      <div class="stat-card-vibrant stat-theme-blue" onclick="document.getElementById('tab-hari-ini').click()">
        <div class="stat-card-top d-flex justify-content-between align-items-start">
          <div>
            <div class="stat-theme-label">Hari Ini</div>
            <h3 class="stat-theme-count"><?php echo $counts['hari-ini']; ?></h3>
          </div>
          <div class="stat-theme-icon">
            <span class="material-symbols-outlined">today</span>
          </div>
        </div>
        <div class="stat-theme-footer">
          <span class="stat-theme-dot"></span>
          <span><?php echo formatTanggal('d MMMM yyyy', date('Y-m-d')); ?></span>
        </div>
      </div>
    </div>

    <!-- Card 2: Akan Datang -->
    <div class="col-6 col-md-3">
      <div class="stat-card-vibrant stat-theme-cyan" onclick="document.getElementById('tab-akan-datang').click()">
        <div class="stat-card-top d-flex justify-content-between align-items-start">
          <div>
            <div class="stat-theme-label">Akan Datang</div>
            <h3 class="stat-theme-count"><?php echo $counts['akan-datang']; ?></h3>
          </div>
          <div class="stat-theme-icon">
            <span class="material-symbols-outlined">event</span>
          </div>
        </div>
        <div class="stat-theme-footer">
          <span class="stat-theme-dot"></span>
          <span>Jadwal Mendatang</span>
        </div>
      </div>
    </div>

    <!-- Card 3: Terlewat -->
    <div class="col-6 col-md-3">
      <div class="stat-card-vibrant stat-theme-rose" onclick="document.getElementById('tab-terlewat').click()">
        <div class="stat-card-top d-flex justify-content-between align-items-start">
          <div>
            <div class="stat-theme-label">Terlewat</div>
            <h3 class="stat-theme-count"><?php echo $counts['terlewat']; ?></h3>
          </div>
          <div class="stat-theme-icon">
            <span class="material-symbols-outlined">warning_amber</span>
          </div>
        </div>
        <div class="stat-theme-footer">
          <span class="stat-theme-dot"></span>
          <span>Perlu Tindak Lanjut</span>
        </div>
      </div>
    </div>

    <!-- Card 4: Selesai -->
    <div class="col-6 col-md-3">
      <div class="stat-card-vibrant stat-theme-emerald" onclick="document.getElementById('tab-selesai').click()">
        <div class="stat-card-top d-flex justify-content-between align-items-start">
          <div>
            <div class="stat-theme-label">Selesai</div>
            <h3 class="stat-theme-count"><?php echo $counts['selesai']; ?></h3>
          </div>
          <div class="stat-theme-icon">
            <span class="material-symbols-outlined">task_alt</span>
          </div>
        </div>
        <div class="stat-theme-footer">
          <span class="stat-theme-dot"></span>
          <span>Kunjungan Selesai</span>
        </div>
      </div>
    </div>

  </div>
</div>

<!-- ── 5. TAB NAVIGATION (Vibrant Segments) ─────────────────────────────────────── -->
<div class="col-12 mb-0">
  <div class="tab-pills-wrapper">
    <ul class="nav tab-pills" id="kegiatanTab" role="tablist">
      <?php $first = true; foreach ($tab_meta as $k => $m): ?>
      <li class="nav-item" role="presentation">
        <button class="tab-pill tab-pill-<?= $k; ?> <?php echo $first ? 'active' : ''; ?>"
                id="tab-<?php echo $k; ?>"
                data-bs-toggle="tab"
                data-bs-target="#pane-<?php echo $k; ?>"
                type="button" role="tab"
                style="--accent:<?php echo $m['color']; ?>; --soft:<?php echo $m['bg_soft']; ?>; --badge-bg:<?php echo $m['badge_bg']; ?>; --badge-txt:<?php echo $m['badge_text']; ?>;">
          <span class="material-symbols-outlined tab-icon"><?php echo $m['icon']; ?></span>
          <span class="tab-label"><?php echo $m['label']; ?></span>
          <span class="tab-badge" style="background:<?php echo $m['color']; ?>; color:#fff;"><?php echo $counts[$k]; ?></span>
        </button>
      </li>
      <?php $first = false; endforeach; ?>
    </ul>
  </div>
</div>

<!-- ── 6. TAB CONTENT (List Kunjungan) ─────────────────────────────────────────── -->
<div class="col-12">
  <div class="tab-content" id="kegiatanTabContent">
    <?php $first = true; foreach ($tab_meta as $k => $m):
      $rowsForTab  = $tabRows[$k] ?? [];
      $borderColor = $m['color'];
    ?>
    <div class="tab-pane fade <?php echo $first ? 'show active' : ''; ?>"
         id="pane-<?php echo $k; ?>" role="tabpanel">

      <!-- Section Header (Rich Dark Slate Banner with Gradient Glow) -->
      <div class="section-header-modern">
        <div class="d-flex align-items-center gap-2">
          <span class="section-header-icon-pill" style="background: <?php echo $m['color']; ?>22; color: <?php echo $m['color']; ?>;">
            <span class="material-symbols-outlined" style="font-size: 18px;"><?php echo $m['icon']; ?></span>
          </span>
          <h6>Kegiatan <?php echo $m['label']; ?></h6>
        </div>
        <div class="d-flex align-items-center gap-2">
          <?php if ($k === 'selesai'): ?>
          <span class="badge rounded-pill px-2 py-1 fw-bold" style="background: rgba(16,185,129,0.2); color: #6ee7b7; font-size: 11px; border: 1px solid rgba(16,185,129,0.4);">
            <i class="fa-solid fa-arrow-down-wide-short me-1"></i> Terbaru → Terlama
          </span>
          <?php endif; ?>
          <span class="badge rounded-pill px-3 py-1 font-monospace fw-bold" style="background: #334155; color: #f8fafc; font-size: 11.5px; border: 1px solid #475569;">
            <?php echo $counts[$k]; ?> Kunjungan
          </span>
        </div>
      </div>

      <!-- Inline Filter Bar (Customer + Tanggal) -->
      <div class="inline-search-bar">
        <div class="inline-filter-row">
          <!-- Search Customer -->
          <div class="inline-search-wrapper">
            <span class="material-symbols-outlined inline-search-icon">search</span>
            <input type="text" class="inline-search-input" placeholder="Cari customer di tab ini..." data-tab="<?php echo $k; ?>" oninput="applyInlineFilters('<?php echo $k; ?>')">
            <button type="button" class="inline-search-clear" data-clear="name" data-tab="<?php echo $k; ?>" onclick="clearField(this, 'name')" style="display:none;">
              <span class="material-symbols-outlined" style="font-size:16px;">close</span>
            </button>
          </div>
          <!-- Filter Tanggal (tidak untuk tab Hari Ini) -->
          <?php if ($k !== 'hari-ini'): ?>
          <div class="inline-date-wrapper">
            <span class="material-symbols-outlined inline-date-icon">calendar_month</span>
            <input type="date" class="inline-date-input" data-tab="<?php echo $k; ?>" onchange="applyInlineFilters('<?php echo $k; ?>')">
            <button type="button" class="inline-search-clear" data-clear="date" data-tab="<?php echo $k; ?>" onclick="clearField(this, 'date')" style="display:none;">
              <span class="material-symbols-outlined" style="font-size:16px;">close</span>
            </button>
          </div>
          <?php endif; ?>
          <!-- Filter Jumlah Visit per 1 Toko -->
          <div class="inline-visit-wrapper">
            <span class="material-symbols-outlined inline-date-icon">repeat</span>
            <select class="inline-visit-select" data-tab="<?php echo $k; ?>" onchange="applyInlineFilters('<?php echo $k; ?>')" title="Filter berdasarkan jumlah visit pada 1 toko">
              <option value="">Semua Jml Visit</option>
              <option value="1">1× Visit (Baru)</option>
              <option value="2">2× Visit / Toko</option>
              <option value="3">3× Visit / Toko</option>
              <option value="2plus">≥ 2× Visit (Repeat)</option>
              <option value="3plus">≥ 3× Visit (Sering)</option>
              <option value="5plus">≥ 5× Visit (Prioritas)</option>
            </select>
          </div>
          <!-- Result Count Badge -->
          <span class="inline-search-count" data-tab-count="<?php echo $k; ?>"></span>
        </div>
      </div>

      <!-- Container List Rows (Accurate Online Style Dense ERP Grid Table) -->
      <div class="keg-list-container">
        <?php if (!empty($rowsForTab)): ?>
          <div class="acc-table-scroll">
            <table class="acc-table">
              <thead>
                <tr>
                  <th style="width:44px; text-align:center;">No.</th>
                  <th style="width:126px;">Jadwal</th>
                  <th style="min-width:215px;">Customer / Toko</th>
                  <th style="width:155px;">Sales</th>
                  <th style="width:98px; text-align:center;">Status</th>
                  <th style="width:146px;">GPS (IN / OUT)</th>
                  <th style="min-width:220px;">Alamat</th>
                  <th style="width:120px; text-align:center;">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php $rowNo = 0; foreach ($rowsForTab as $row):
                  $rowNo++;
                  $kegiatanId = (int)$row['id'];
                  $jadwalDate = date("d M Y", strtotime($row['jadwal']));
                  $jadwalTime = date("H:i", strtotime($row['jadwal']));
                  $telp       = $row['cust_nomor'] ?? '';
                  if ($telp && substr($telp, 0, 1) === '0') $telp = '62' . substr($telp, 1);

                  $salesList  = $salesByKegiatan[$kegiatanId] ?? [];
                  $kegStatus  = strtolower($row['status'] ?? 'dijadwalkan');
                  $rowAccent  = ($kegStatus === 'dibatalkan') ? '#ef4444' : $borderColor;
                  $custIdInt  = (int)($row['customer_id'] ?? $row['id_customer'] ?? 0);
                  $custTotalVisit   = max(1, $custVisitMap[$custIdInt]['all'] ?? 1);
                  $custTotalSelesai = $custVisitMap[$custIdInt]['selesai'] ?? 0;
                  $visitTagCls      = ($custTotalVisit >= 3) ? 'acc-visit-3plus' : (($custTotalVisit === 2) ? 'acc-visit-2' : 'acc-visit-1');
                  $visitTagTitle    = "Total {$custTotalVisit}× visit pada toko ini ({$custTotalSelesai} selesai) • Klik untuk filter toko ini";
                ?>
                <tr class="keg-row" style="--row-accent:<?php echo $rowAccent; ?>" data-customer="<?php echo strtolower(htmlspecialchars($row['nama_customer'] ?? '')); ?>" data-date="<?php echo date('Y-m-d', strtotime($row['jadwal'])); ?>" data-visit-count="<?php echo $custTotalVisit; ?>">
                  <!-- 1. No -->
                  <td class="acc-col-no"><?php echo $rowNo; ?></td>

                  <!-- 2. Jadwal -->
                  <td class="acc-col-jadwal">
                    <div class="acc-date-main"><?php echo $jadwalDate; ?></div>
                    <div class="acc-time-sub"><?php echo $jadwalTime; ?> WIB</div>
                  </td>

                  <!-- 3. Customer & Kontak -->
                  <td>
                    <div>
                      <a href="customer-detail.php?id_cust=<?php echo $row['customer_id']; ?>" class="acc-cust-link">
                        <?php echo htmlspecialchars($row['nama_customer'] ?? '-'); ?>
                      </a>
                      <button type="button" class="acc-visit-tag <?php echo $visitTagCls; ?>" title="<?php echo htmlspecialchars($visitTagTitle); ?>" onclick="filterByCustomerInTab('<?php echo $k; ?>', <?php echo htmlspecialchars(json_encode($row['nama_customer'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>)">
                        <?php echo $custTotalVisit; ?>× Visit
                      </button>
                    </div>
                    <?php if ($telp): ?>
                      <div>
                        <a href="https://api.whatsapp.com/send?phone=<?php echo $telp; ?>" target="_blank" class="acc-wa-link">
                          <i class="fab fa-whatsapp"></i>
                          <span><?php echo htmlspecialchars($row['cust_nomor']); ?></span>
                        </a>
                      </div>
                    <?php endif; ?>
                    <?php if ($kegStatus === 'dibatalkan' && !empty($row['reschedule_reason'])): ?>
                      <div class="acc-resched-note">
                        Reschedule: "<?php echo htmlspecialchars($row['reschedule_reason']); ?>"
                      </div>
                    <?php endif; ?>
                  </td>

                  <!-- 4. Sales -->
                  <td>
                    <?php if (count($salesList) > 0): ?>
                      <?php foreach ($salesList as $sl): ?>
                        <div class="acc-sales-row">
                          <span class="acc-sales-name"><?php echo htmlspecialchars($sl['nama'] ?? 'Sales'); ?></span>
                          <?php if (!empty($sl['tipe_prospek']) && $sl['tipe_prospek'] !== 'Biasa'):
                            $pColor = match($sl['tipe_prospek']) { 'Peluang'=>'#047857', 'Menengah'=>'#b45309', 'Rumit'=>'#b91c1c', default=>'#475569' };
                            $pBg    = match($sl['tipe_prospek']) { 'Peluang'=>'#dcfce7', 'Menengah'=>'#fef3c7', 'Rumit'=>'#fee2e2', default=>'#f1f5f9' };
                          ?>
                            <span class="acc-prospek-tag" style="color:<?php echo $pColor; ?>; background:<?php echo $pBg; ?>; border:1px solid <?php echo $pColor; ?>44;">
                              <?php echo htmlspecialchars($sl['tipe_prospek']); ?>
                            </span>
                          <?php endif; ?>
                          <?php if (!empty($sl['no_invoice'])): ?>
                            <div><span class="acc-inv-tag"><?php echo htmlspecialchars($sl['no_invoice']); ?></span></div>
                          <?php endif; ?>
                        </div>
                      <?php endforeach; ?>
                    <?php else: ?>
                      <span class="text-muted" style="font-size:11.5px;">Belum ditugaskan</span>
                    <?php endif; ?>
                  </td>

                  <!-- 5. Status -->
                  <td style="text-align:center;">
                    <?php if (count($salesList) > 0): ?>
                      <?php foreach ($salesList as $sl): ?>
                        <div class="acc-sales-row">
                          <span class="acc-status-tag <?php echo $sl['cls']; ?>"><?php echo $sl['lbl']; ?></span>
                        </div>
                      <?php endforeach; ?>
                    <?php else:
                      $fallbackCls = match($kegStatus) { 'selesai'=>'status-done', 'berjalan'=>'status-running', 'dibatalkan'=>'status-cancelled', default=>'status-scheduled' };
                      $fallbackLbl = match($kegStatus) { 'selesai'=>'Selesai', 'berjalan'=>'Berjalan', 'dibatalkan'=>'Dibatalkan', 'waiting'=>'Waiting', default=>'Dijadwalkan' };
                    ?>
                      <span class="acc-status-tag <?php echo $fallbackCls; ?>"><?php echo $fallbackLbl; ?></span>
                    <?php endif; ?>
                  </td>

                  <!-- 6. GPS (IN / OUT) -->
                  <td>
                    <?php if (count($salesList) > 0): ?>
                      <?php foreach ($salesList as $sl): ?>
                        <div class="acc-sales-row acc-gps-stack">
                          <div class="acc-gps-line">
                            <span class="acc-gps-lbl acc-gps-dim">IN :</span>
                            <span class="<?php echo !empty($sl['ci_time']) ? 'acc-gps-in' : 'acc-gps-dim'; ?>"><?php echo !empty($sl['ci_time']) ? $sl['ci_time'] : '--:--'; ?></span>
                            <?php if (!empty($sl['lat_ci']) && !empty($sl['lon_ci'])): ?>
                              <a href="https://www.google.com/maps?q=<?php echo $sl['lat_ci']; ?>,<?php echo $sl['lon_ci']; ?>" target="_blank" class="acc-map-pin" title="Lokasi Clock In">📍</a>
                            <?php endif; ?>
                          </div>
                          <div class="acc-gps-line">
                            <span class="acc-gps-lbl acc-gps-dim">OUT:</span>
                            <span class="<?php echo !empty($sl['co_time']) ? 'acc-gps-out' : 'acc-gps-dim'; ?>"><?php echo !empty($sl['co_time']) ? $sl['co_time'] : '--:--'; ?></span>
                            <?php if (!empty($sl['lat_co']) && !empty($sl['lon_co'])): ?>
                              <a href="https://www.google.com/maps?q=<?php echo $sl['lat_co']; ?>,<?php echo $sl['lon_co']; ?>" target="_blank" class="acc-map-pin" title="Lokasi Clock Out">📍</a>
                            <?php endif; ?>
                          </div>
                        </div>
                      <?php endforeach; ?>
                    <?php else: ?>
                      <span class="acc-gps-dim" style="font-size:11px;">-</span>
                    <?php endif; ?>
                  </td>

                  <!-- 7. Alamat -->
                  <td class="acc-alamat"><?php echo htmlspecialchars($row['alamat'] ?? '-'); ?></td>

                  <!-- 8. Aksi -->
                  <td style="text-align:center;">
                    <div class="acc-actions">
                      <?php if ($kegStatus === 'waiting'): ?>
                      <button type="button" class="acc-btn acc-btn-approve" title="Setujui Reschedule"
                              data-id="<?php echo $row['id']; ?>"
                              data-customer="<?php echo htmlspecialchars($row['nama_customer'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                              onclick="confirmApprove(this)">
                        <span class="material-symbols-outlined">check_circle</span>
                      </button>
                      <?php endif; ?>

                      <a href="detail_kegiatan.php?id=<?php echo $row['id']; ?>" class="acc-btn acc-btn-view" title="Lihat Detail Kunjungan">
                        <span class="material-symbols-outlined">visibility</span>
                      </a>

                      <?php if ($kegStatus !== 'selesai'): ?>
                      <button type="button" class="acc-btn acc-btn-resched" title="Jadwalkan Ulang"
                              data-id="<?php echo $row['id']; ?>"
                              data-customer="<?php echo htmlspecialchars($row['nama_customer'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                              data-jadwal="<?php echo date('Y-m-d\TH:i', strtotime($row['jadwal'])); ?>"
                              onclick="openRescheduleModal(this)">
                        <span class="material-symbols-outlined">event_repeat</span>
                      </button>
                      <?php endif; ?>

                      <a href="edit_kegiatan.php?id=<?php echo $row['id']; ?>" class="acc-btn acc-btn-edit" title="Edit Jadwal">
                        <span class="material-symbols-outlined">edit</span>
                      </a>

                      <button type="button" class="acc-btn acc-btn-delete" title="Hapus Kegiatan"
                              data-id="<?php echo $row['id']; ?>"
                              data-customer="<?php echo htmlspecialchars($row['nama_customer'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                              onclick="confirmDelete(this)">
                        <span class="material-symbols-outlined">delete</span>
                      </button>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="acc-table-footer">
            <span>Total Data: <strong data-tab-footer-count="<?php echo $k; ?>"><?php echo count($rowsForTab); ?></strong> baris</span>
            <span class="text-muted">Klik badge <strong>[X× Visit]</strong> untuk langsung filter semua kunjungan 1 toko</span>
          </div>
        <?php else: ?>
          <!-- Empty State Vibrant -->
          <div class="empty-state-premium" style="--accent: <?php echo $borderColor; ?>;">
            <div class="empty-icon-wrapper">
              <span class="material-symbols-outlined empty-icon-pulsing"><?php echo $m['icon']; ?></span>
            </div>
            <h5 class="empty-title mt-3">Tidak Ada Kegiatan</h5>
            <p class="empty-sub text-muted">Belum ada jadwal kunjungan untuk kategori <strong>"<?php echo $m['label']; ?>"</strong></p>
          </div>
        <?php endif; ?>
      </div>

    </div>
    <?php $first = false; endforeach; ?>
  </div>
</div>


<!-- ═══ Approve Confirmation Modal ═══ -->
<div class="modal-overlay-custom" id="approveModal">
  <div class="modal-card-custom">
    <div class="modal-icon-custom" style="background: #ecfdf5; color: #059669;">
      <span class="material-symbols-outlined">check_circle</span>
    </div>
    <div class="modal-title-custom">Setujui Reschedule?</div>
    <div class="modal-desc-custom">
      Jadwal reschedule untuk kunjungan ke <strong id="approveCustomerName" class="text-dark"></strong> akan disetujui dan diaktifkan.
    </div>
    <div class="modal-actions-custom">
      <button class="modal-btn-cancel" onclick="closeApproveModal()">Batal</button>
      <button class="btn btn-success fw-bold rounded-3 px-4 py-2" id="btnConfirmApprove" onclick="executeApprove()" style="font-size: 13px;">
        <span class="material-symbols-outlined" style="font-size:16px;vertical-align:middle;margin-right:4px;">check</span>
        Ya, Setujui
      </button>
    </div>
  </div>
</div>

<!-- ═══ Delete Confirmation Modal ═══ -->
<div class="modal-overlay-custom" id="deleteModal">
  <div class="modal-card-custom">
    <div class="modal-icon-custom" style="background: #fef2f2; color: #dc2626;">
      <span class="material-symbols-outlined">delete_forever</span>
    </div>
    <div class="modal-title-custom">Hapus Kegiatan?</div>
    <div class="modal-desc-custom">
      Kegiatan kunjungan ke <strong id="deleteCustomerName" class="text-danger"></strong> akan dihapus secara permanen. Tindakan ini tidak dapat dibatalkan.
    </div>
    <div class="modal-actions-custom">
      <button class="modal-btn-cancel" onclick="closeDeleteModal()">Batal</button>
      <button class="btn btn-danger fw-bold rounded-3 px-4 py-2" id="btnConfirmDelete" onclick="executeDelete()" style="font-size: 13px;">
        <span class="material-symbols-outlined" style="font-size:16px;vertical-align:middle;margin-right:4px;">delete</span>
        Ya, Hapus
      </button>
    </div>
  </div>
</div>

<!-- ═══ Admin Reschedule Modal ═══ -->
<div class="modal-overlay-resched" id="reschedModal">
  <div class="modal-card-resched">
    <div class="resched-header">
      <h4>
        <span class="material-symbols-outlined" style="font-size:22px;">event_repeat</span>
        Jadwalkan Ulang
      </h4>
      <p>Buat jadwal baru untuk kunjungan ini</p>
      <div class="resched-customer-badge" id="reschedCustomerBadge"></div>
    </div>
    <div class="resched-body">
      <div style="margin-bottom: 16px;">
        <div class="resched-label">
          <span class="material-symbols-outlined" style="font-size:15px; color:#2563eb;">calendar_month</span>
          Tanggal &amp; Waktu Baru <span style="color:#ef4444;">*</span>
        </div>
        <input type="datetime-local" class="resched-input" id="reschedNewDate" required>
      </div>
      <div>
        <div class="resched-label">
          <span class="material-symbols-outlined" style="font-size:15px; color:#2563eb;">edit_note</span>
          Alasan Reschedule (Opsional)
        </div>
        <textarea class="resched-input" id="reschedReason" placeholder="Contoh: Toko tutup, lokasi belum siap, atau request customer..."></textarea>
      </div>
    </div>
    <div class="resched-footer">
      <button class="modal-btn-cancel" onclick="closeReschedModal()">Batal</button>
      <button class="resched-btn-submit" id="btnExecResched" onclick="executeReschedule()">
        <span class="material-symbols-outlined" style="font-size:16px;">event_repeat</span>
        Jadwalkan Ulang
      </button>
    </div>
  </div>
</div>

<!-- ── JAVASCRIPT & CHARTS ────────────────────────────────────────────────── -->
<script>
let deleteId = null;

function confirmDelete(idOrElem, customerName) {
  if (idOrElem && typeof idOrElem === 'object') {
    deleteId = idOrElem.getAttribute('data-id') || idOrElem.dataset.id;
    customerName = idOrElem.getAttribute('data-customer') || idOrElem.dataset.customer;
  } else {
    deleteId = idOrElem;
  }
  document.getElementById('deleteCustomerName').textContent = customerName || 'customer ini';
  document.getElementById('deleteModal').classList.add('active');
}

function closeDeleteModal() {
  document.getElementById('deleteModal').classList.remove('active');
  deleteId = null;
}

document.getElementById('deleteModal').addEventListener('click', function(e) {
  if (e.target === this) closeDeleteModal();
});

function getActiveKegiatanTabKey() {
  const activeBtn = document.querySelector('#kegiatanTab .tab-pill.active');
  if (activeBtn && activeBtn.id && activeBtn.id.startsWith('tab-')) {
    return activeBtn.id.replace('tab-', '');
  }
  return 'hari-ini';
}

function executeDelete() {
  if (!deleteId) return;
  
  const btn = document.getElementById('btnConfirmDelete');
  const activeTabKey = getActiveKegiatanTabKey();
  btn.disabled = true;
  btn.innerHTML = '<span class="material-symbols-outlined" style="font-size:16px;vertical-align:middle;margin-right:4px;animation:spin 1s linear infinite;">progress_activity</span> Menghapus...';

  fetch('hapus_kegiatan_sales.php', {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'id=' + encodeURIComponent(deleteId)
  })
  .then(res => res.text())
  .then(result => {
    if (result.trim() === 'success') {
      try { sessionStorage.setItem('kegiatan_restore_tab', activeTabKey); } catch (e) {}
      closeDeleteModal();
      window.location.reload();
    } else {
      alert('Gagal menghapus kegiatan (' + result.trim().slice(0, 120) + '). Silakan refresh halaman dan coba lagi.');
      btn.disabled = false;
      btn.innerHTML = '<span class="material-symbols-outlined" style="font-size:16px;vertical-align:middle;margin-right:4px;">delete</span> Ya, Hapus';
    }
  })
  .catch(() => {
    alert('Terjadi kesalahan jaringan.');
    btn.disabled = false;
    btn.innerHTML = '<span class="material-symbols-outlined" style="font-size:16px;vertical-align:middle;margin-right:4px;">delete</span> Ya, Hapus';
  });
}

let approveId = null;

function confirmApprove(idOrElem, customerName) {
  if (idOrElem && typeof idOrElem === 'object') {
    approveId = idOrElem.getAttribute('data-id') || idOrElem.dataset.id;
    customerName = idOrElem.getAttribute('data-customer') || idOrElem.dataset.customer;
  } else {
    approveId = idOrElem;
  }
  document.getElementById('approveCustomerName').textContent = customerName || 'customer ini';
  document.getElementById('approveModal').classList.add('active');
}

function closeApproveModal() {
  document.getElementById('approveModal').classList.remove('active');
  approveId = null;
}

document.getElementById('approveModal').addEventListener('click', function(e) {
  if (e.target === this) closeApproveModal();
});

function executeApprove() {
  if (!approveId) return;
  
  const btn = document.getElementById('btnConfirmApprove');
  btn.disabled = true;
  btn.innerHTML = '<span class="material-symbols-outlined" style="font-size:16px;vertical-align:middle;margin-right:4px;animation:spin 1s linear infinite;">progress_activity</span> Menyetujui...';

  window.location.href = 'approve_kegiatan.php?id=' + approveId;
}

let reschedId = null;

function openRescheduleModal(idOrElem, customerName, currentDate) {
  if (idOrElem && typeof idOrElem === 'object') {
    reschedId = idOrElem.getAttribute('data-id') || idOrElem.dataset.id;
    customerName = idOrElem.getAttribute('data-customer') || idOrElem.dataset.customer;
    currentDate = idOrElem.getAttribute('data-jadwal') || idOrElem.dataset.jadwal;
  } else {
    reschedId = idOrElem;
  }
  document.getElementById('reschedCustomerBadge').textContent = '📍 ' + (customerName || 'Customer');
  let dt = currentDate ? new Date(currentDate) : new Date();
  if (isNaN(dt.getTime())) {
    dt = new Date();
  }
  dt.setDate(dt.getDate() + 1);
  const y = dt.getFullYear();
  const m = String(dt.getMonth() + 1).padStart(2, '0');
  const d = String(dt.getDate()).padStart(2, '0');
  const h = String(dt.getHours()).padStart(2, '0');
  const min = String(dt.getMinutes()).padStart(2, '0');
  document.getElementById('reschedNewDate').value = y + '-' + m + '-' + d + 'T' + h + ':' + min;
  document.getElementById('reschedReason').value = '';
  document.getElementById('reschedModal').classList.add('active');
}

function closeReschedModal() {
  document.getElementById('reschedModal').classList.remove('active');
  reschedId = null;
}

document.getElementById('reschedModal').addEventListener('click', function(e) {
  if (e.target === this) closeReschedModal();
});

function executeReschedule() {
  if (!reschedId) return;
  const newDate = document.getElementById('reschedNewDate').value;
  const reason = document.getElementById('reschedReason').value;

  if (!newDate) {
    alert('Silakan pilih tanggal & waktu baru!');
    return;
  }

  const btn = document.getElementById('btnExecResched');
  btn.disabled = true;
  btn.innerHTML = '<span class="material-symbols-outlined" style="font-size:16px;animation:spin 1s linear infinite;">progress_activity</span> Memproses...';

  fetch('proses_reschedule_admin.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'kegiatan_id=' + reschedId + '&new_jadwal=' + encodeURIComponent(newDate) + '&reason=' + encodeURIComponent(reason)
  })
  .then(res => res.json())
  .then(data => {
    if (data.status === 'success') {
      try { sessionStorage.setItem('kegiatan_restore_tab', getActiveKegiatanTabKey()); } catch (e) {}
      closeReschedModal();
      window.location.reload();
    } else {
      alert(data.message || 'Gagal menjadwalkan ulang.');
      btn.disabled = false;
      btn.innerHTML = '<span class="material-symbols-outlined" style="font-size:16px;">event_repeat</span> Jadwalkan Ulang';
    }
  })
  .catch(() => {
    alert('Terjadi kesalahan jaringan.');
    btn.disabled = false;
    btn.innerHTML = '<span class="material-symbols-outlined" style="font-size:16px;">event_repeat</span> Jadwalkan Ulang';
  });
}

// Inline Filter Logic (Customer + Tanggal + Jumlah Visit per Toko)
function matchesKegVisitFreq(count, rule) {
  if (!rule) return true;
  if (rule === '1') return count === 1;
  if (rule === '2') return count === 2;
  if (rule === '3') return count === 3;
  if (rule === '2plus') return count >= 2;
  if (rule === '3plus') return count >= 3;
  if (rule === '5plus') return count >= 5;
  return true;
}

function filterByCustomerInTab(tabKey, custName) {
  const pane = document.getElementById('pane-' + tabKey);
  if (!pane) return;
  const nameInput = pane.querySelector('.inline-search-input[data-tab="' + tabKey + '"]');
  if (nameInput) {
    nameInput.value = custName || '';
    applyInlineFilters(tabKey);
    nameInput.focus();
  }
}

function applyInlineFilters(tabKey) {
  const pane = document.getElementById('pane-' + tabKey);
  if (!pane) return;

  const nameInput = pane.querySelector('.inline-search-input[data-tab="' + tabKey + '"]');
  const dateInput = pane.querySelector('.inline-date-input[data-tab="' + tabKey + '"]');
  const visitSelect = pane.querySelector('.inline-visit-select[data-tab="' + tabKey + '"]');
  const countEl = pane.querySelector('[data-tab-count="' + tabKey + '"]');
  const nameClear = pane.querySelector('.inline-search-clear[data-clear="name"][data-tab="' + tabKey + '"]');
  const dateClear = pane.querySelector('.inline-search-clear[data-clear="date"][data-tab="' + tabKey + '"]');
  const rows = pane.querySelectorAll('.keg-row');

  const query = (nameInput ? nameInput.value.toLowerCase().trim() : '');
  const dateVal = (dateInput ? dateInput.value : '');
  const visitRule = (visitSelect ? visitSelect.value : '');

  // Show/hide clear buttons
  if (nameClear) nameClear.style.display = query.length > 0 ? 'flex' : 'none';
  if (dateClear) dateClear.style.display = dateVal.length > 0 ? 'flex' : 'none';

  const hasFilter = query.length > 0 || dateVal.length > 0 || visitRule.length > 0;
  let matched = 0;
  let total = rows.length;

  rows.forEach(row => {
    const name = row.dataset.customer || '';
    const rowDate = row.dataset.date || '';
    const visitCount = parseInt(row.dataset.visitCount || '1', 10);

    const nameMatch = (query === '' || name.includes(query));
    const dateMatch = (dateVal === '' || rowDate === dateVal);
    const visitMatch = matchesKegVisitFreq(visitCount, visitRule);

    if (nameMatch && dateMatch && visitMatch) {
      row.classList.remove('filtered-hidden');
      matched++;
      const noCell = row.querySelector('.acc-col-no');
      if (noCell) noCell.textContent = matched;
      if (hasFilter) {
        row.classList.add('filtered-highlight');
        setTimeout(() => row.classList.remove('filtered-highlight'), 400);
      }
    } else {
      row.classList.add('filtered-hidden');
      row.classList.remove('filtered-highlight');
    }
  });

  // Update count badge & footer count
  const footerCountEl = pane.querySelector('[data-tab-footer-count="' + tabKey + '"]');
  if (footerCountEl) {
    footerCountEl.textContent = hasFilter ? (matched + ' dari ' + total) : total;
  }
  if (hasFilter) {
    countEl.textContent = matched + '/' + total;
    countEl.classList.add('visible');
  } else {
    countEl.classList.remove('visible');
  }
}

function clearField(btn, fieldType) {
  const tabKey = btn.dataset.tab;
  const pane = document.getElementById('pane-' + tabKey);
  if (fieldType === 'name') {
    const input = pane.querySelector('.inline-search-input[data-tab="' + tabKey + '"]');
    input.value = '';
    input.focus();
  } else if (fieldType === 'date') {
    const input = pane.querySelector('.inline-date-input[data-tab="' + tabKey + '"]');
    input.value = '';
  }
  applyInlineFilters(tabKey);
}

// ── ApexCharts Initialization + Modal Portal & Tab Restore ──
document.addEventListener('DOMContentLoaded', function() {
  // Pindahkan modal custom ke body agar tidak terpotong stacking context parent
  ['approveModal', 'deleteModal', 'reschedModal'].forEach(mid => {
    const el = document.getElementById(mid);
    if (el && el.parentElement !== document.body) {
      document.body.appendChild(el);
    }
  });

  // Kembalikan tab terakhir (mis. Terlewat) setelah hapus/reschedule
  try {
    const restoreTab = sessionStorage.getItem('kegiatan_restore_tab');
    if (restoreTab) {
      sessionStorage.removeItem('kegiatan_restore_tab');
      const targetTabBtn = document.getElementById('tab-' + restoreTab);
      if (targetTabBtn) {
        targetTabBtn.click();
      }
    }
  } catch (e) {}

  // 1. Trend Kunjungan (7 Hari Terakhir)
  const trendOptions = {
    series: [{
      name: 'Kunjungan',
      data: <?= json_encode($counts7); ?>
    }],
    chart: {
      type: 'area',
      height: 220,
      toolbar: { show: false },
      zoom: { enabled: false },
      fontFamily: 'Plus Jakarta Sans, sans-serif'
    },
    colors: ['#0284c7'],
    dataLabels: { enabled: false },
    stroke: {
      curve: 'smooth',
      width: 3.5
    },
    fill: {
      type: 'gradient',
      gradient: {
        shadeIntensity: 1,
        opacityFrom: 0.45,
        opacityTo: 0.05,
        stops: [0, 90, 100]
      }
    },
    markers: {
      size: 5,
      colors: ['#0284c7'],
      strokeColors: '#ffffff',
      strokeWidth: 2.5,
      hover: { size: 7 }
    },
    xaxis: {
      categories: <?= json_encode($dates7); ?>,
      labels: {
        style: {
          colors: '#64748b',
          fontSize: '11px',
          fontWeight: 700
        }
      },
      axisBorder: { show: false },
      axisTicks: { show: false }
    },
    yaxis: {
      labels: {
        style: {
          colors: '#64748b',
          fontSize: '11px',
          fontWeight: 700
        }
      }
    },
    grid: {
      borderColor: '#f1f5f9',
      strokeDashArray: 4,
      padding: { top: 0, right: 10, bottom: 0, left: 10 }
    },
    tooltip: {
      theme: 'light',
      y: {
        formatter: function (val) {
          return val + " Kunjungan";
        }
      }
    }
  };

  const trendChartEl = document.querySelector("#trendKunjunganChart");
  if (trendChartEl && typeof ApexCharts !== 'undefined') {
    const trendChart = new ApexCharts(trendChartEl, trendOptions);
    trendChart.render();
  }

  // 2. Performa Kunjungan Sales
  const perfOptions = {
    series: [{
      name: 'Total Kunjungan',
      data: <?= json_encode($salesVisits); ?>
    }],
    chart: {
      type: 'bar',
      height: 220,
      toolbar: { show: false },
      fontFamily: 'Plus Jakarta Sans, sans-serif'
    },
    plotOptions: {
      bar: {
        borderRadius: 8,
        columnWidth: '24%',
        distributed: false
      }
    },
    colors: ['#9333ea'],
    fill: {
      type: 'gradient',
      gradient: {
        type: 'vertical',
        shadeIntensity: 1,
        gradientToColors: ['#ec4899'],
        inverseColors: false,
        opacityFrom: 1,
        opacityTo: 1,
        stops: [0, 100]
      }
    },
    dataLabels: { enabled: false },
    legend: { show: false },
    xaxis: {
      categories: <?= json_encode($salesNames); ?>,
      labels: {
        style: {
          colors: '#64748b',
          fontSize: '11px',
          fontWeight: 700
        }
      },
      axisBorder: { show: false },
      axisTicks: { show: false }
    },
    yaxis: {
      labels: {
        style: {
          colors: '#64748b',
          fontSize: '11px',
          fontWeight: 700
        }
      }
    },
    grid: {
      borderColor: '#f1f5f9',
      strokeDashArray: 4,
      padding: { top: 0, right: 10, bottom: 0, left: 10 }
    },
    tooltip: {
      theme: 'light',
      y: {
        formatter: function (val) {
          return val + " Kunjungan Selesai";
        }
      }
    }
  };

  const perfChartEl = document.querySelector("#performaSalesChart");
  if (perfChartEl && typeof ApexCharts !== 'undefined') {
    const perfChart = new ApexCharts(perfChartEl, perfOptions);
    perfChart.render();
  }

  // 3. Live Clock Updater
  function updateHeroClock() {
    const clockEl = document.getElementById('heroLiveClock');
    if (clockEl) {
      const now = new Date();
      const hrs = String(now.getHours()).padStart(2, '0');
      const mins = String(now.getMinutes()).padStart(2, '0');
      const secs = String(now.getSeconds()).padStart(2, '0');
      clockEl.textContent = `${hrs}:${mins}:${secs}`;
    }
  }
  setInterval(updateHeroClock, 1000);
});
</script>
