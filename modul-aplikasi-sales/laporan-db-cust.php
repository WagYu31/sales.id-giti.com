<?php
/**
 * laporan-db-cust.php - Laporan Kunjungan & Visit Sales (Taste-Skill Modern Design)
 */

// Filter variables
$filterSearch    = isset($_GET['q']) ? trim($_GET['q']) : (isset($_GET['search']) ? trim($_GET['search']) : '');
$filterSales     = isset($_GET['id_sales']) ? intval($_GET['id_sales']) : 0;
$filterTanggal   = isset($_GET['tanggal']) ? trim($_GET['tanggal']) : '';
$filterStatus    = isset($_GET['status']) ? trim(strtolower($_GET['status'])) : '';
$filterVisitFreq = isset($_GET['visit_freq']) ? trim(strtolower($_GET['visit_freq'])) : '';
$filterCustomer  = isset($_GET['id_customer']) ? intval($_GET['id_customer']) : 0;

// Rentang Bulan (Dari Bulan s/d Sampai Bulan) — kompatibel penuh dengan parameter ?bulan= lama
$hasRangeParam  = isset($_GET['bulan_dari']) || isset($_GET['bulan_sampai']);
$hasLegacyBulan = isset($_GET['bulan']);
if ($hasRangeParam) {
    $filterBulanDari   = isset($_GET['bulan_dari']) ? trim($_GET['bulan_dari']) : '';
    $filterBulanSampai = isset($_GET['bulan_sampai']) ? trim($_GET['bulan_sampai']) : '';
} elseif ($hasLegacyBulan) {
    $legacyB = trim($_GET['bulan']);
    $filterBulanDari   = $legacyB;
    $filterBulanSampai = $legacyB;
} else {
    $filterBulanDari   = date("Y-m");
    $filterBulanSampai = date("Y-m");
}

// Validasi format YYYY-MM
if ($filterBulanDari !== '' && !preg_match('/^\d{4}-\d{2}$/', $filterBulanDari)) {
    $filterBulanDari = '';
}
if ($filterBulanSampai !== '' && !preg_match('/^\d{4}-\d{2}$/', $filterBulanSampai)) {
    $filterBulanSampai = '';
}
// Tukar otomatis jika bulan awal lebih besar dari bulan akhir
if ($filterBulanDari !== '' && $filterBulanSampai !== '' && $filterBulanDari > $filterBulanSampai) {
    $tmpBulan = $filterBulanDari;
    $filterBulanDari = $filterBulanSampai;
    $filterBulanSampai = $tmpBulan;
}
$filterBulan = $filterBulanDari;

// Label periode aktif & klausa SQL rentang tanggal/bulan (index-friendly)
$periodWhereSql = '';
if (!empty($filterTanggal)) {
    $current_date = $filterTanggal;
    $dateLabel = date('d M Y', strtotime($filterTanggal));
    $periodWhereSql = "DATE(ks.jadwal) = '" . mysqli_real_escape_string($conn, $filterTanggal) . "'";
} else {
    $periodParts = [];
    if ($filterBulanDari !== '') {
        $startDt = $filterBulanDari . '-01 00:00:00';
        $periodParts[] = "ks.jadwal >= '$startDt'";
    }
    if ($filterBulanSampai !== '') {
        $endDt = date('Y-m-t', strtotime($filterBulanSampai . '-01')) . ' 23:59:59';
        $periodParts[] = "ks.jadwal <= '$endDt'";
    }
    if (!empty($periodParts)) {
        $periodWhereSql = implode(' AND ', $periodParts);
    }

    if ($filterBulanDari !== '' && $filterBulanSampai !== '') {
        $current_date = $filterBulanDari . '-01';
        if ($filterBulanDari === $filterBulanSampai) {
            $dateLabel = date('F Y', strtotime($filterBulanDari . '-01'));
        } else {
            $dateLabel = date('M Y', strtotime($filterBulanDari . '-01')) . ' – ' . date('M Y', strtotime($filterBulanSampai . '-01'));
        }
    } elseif ($filterBulanDari !== '') {
        $current_date = $filterBulanDari . '-01';
        $dateLabel = 'Mulai ' . date('M Y', strtotime($filterBulanDari . '-01'));
    } elseif ($filterBulanSampai !== '') {
        $current_date = $filterBulanSampai . '-01';
        $dateLabel = 's/d ' . date('M Y', strtotime($filterBulanSampai . '-01'));
    } else {
        $current_date = date('Y-m-d');
        $dateLabel = 'Semua Periode';
    }
}

// Preset bulan cepat untuk tombol shortcut
$presetNowYm = date('Y-m');
$preset3mYm  = date('Y-m', strtotime('first day of -2 months'));
$preset6mYm  = date('Y-m', strtotime('first day of -5 months'));
$isPresetThisMonth = (empty($filterTanggal) && $filterBulanDari === $presetNowYm && $filterBulanSampai === $presetNowYm);
$isPreset3Months   = (empty($filterTanggal) && $filterBulanDari === $preset3mYm && $filterBulanSampai === $presetNowYm);
$isPreset6Months   = (empty($filterTanggal) && $filterBulanDari === $preset6mYm && $filterBulanSampai === $presetNowYm);
$isPresetAll       = (empty($filterTanggal) && $filterBulanDari === '' && $filterBulanSampai === '');

// Fetch sales list for dropdown
$resSalesList = mysqli_query($conn, "SELECT id, nama FROM sales WHERE deleted_at IS NULL ORDER BY nama ASC");
$salesOptions = [];
if ($resSalesList) {
    while ($rS = mysqli_fetch_assoc($resSalesList)) {
        $salesOptions[] = $rS;
    }
}

// Cek tabel customer yang digunakan
$chkSC = $conn->query("SHOW TABLES LIKE 'sales_customer'");
$hasSalesCustomer = ($chkSC && $chkSC->num_rows > 0);

if ($hasSalesCustomer) {
    $custJoin = "INNER JOIN sales_customer sc ON ks.id_customer = sc.id";
    $custFields = "sc.nama AS nama_cust, sc.id AS id_cust, sc.alamat AS alamat_cust, sc.kota AS kota_cust, sc.kode_customer";
} else {
    $custJoin = "INNER JOIN customers sc ON ks.id_customer = sc.id LEFT JOIN customer_addresses ca ON ca.customer_id = sc.id";
    $custFields = "sc.name AS nama_cust, sc.id AS id_cust, ca.address AS alamat_cust, ca.city AS kota_cust, sc.code AS kode_customer";
}

// Bangun klausa pencarian server-side (nama toko, kode customer, alamat, kota, atau nama sales)
$searchClause = '';
if ($filterSearch !== '') {
    $qEsc = mysqli_real_escape_string($conn, $filterSearch);
    if ($hasSalesCustomer) {
        $searchClause = "(sc.nama LIKE '%$qEsc%' OR sc.kode_customer LIKE '%$qEsc%' OR sc.alamat LIKE '%$qEsc%' OR sc.kota LIKE '%$qEsc%' OR ks.keterangan LIKE '%$qEsc%' OR ks.id IN (SELECT tks2.id_kegiatan_sales FROM team_kegiatan_sales tks2 LEFT JOIN sales s2 ON tks2.id_sales = s2.id WHERE tks2.deleted_at IS NULL AND (s2.nama LIKE '%$qEsc%' OR tks2.nama_sales LIKE '%$qEsc%')))";
    } else {
        $searchClause = "(sc.name LIKE '%$qEsc%' OR sc.code LIKE '%$qEsc%' OR ca.address LIKE '%$qEsc%' OR ca.city LIKE '%$qEsc%' OR ks.keterangan LIKE '%$qEsc%')";
    }
}

// Subquery agregasi jumlah visit per 1 toko (total keseluruhan & yang selesai)
$custVisitAggJoin = "LEFT JOIN (
    SELECT ks_v.id_customer,
           COUNT(DISTINCT ks_v.id) AS total_visit_all,
           COUNT(DISTINCT CASE WHEN ps_v.status = 'selesai' OR ks_v.status = 'selesai' THEN ks_v.id END) AS total_visit_selesai
    FROM kegiatan_sales ks_v
    LEFT JOIN pelaksanaan_sales ps_v ON ps_v.kegiatan_id = ks_v.id
    WHERE ks_v.deleted_at IS NULL
      AND (ks_v.status IS NULL OR ks_v.status NOT IN ('dibatalkan', 'cancelled'))
    GROUP BY ks_v.id_customer
) cva ON cva.id_customer = ks.id_customer";

// Klausa filter frekuensi jumlah visit per 1 toko
$visitFreqClause = '';
$visitFreqLabel  = '';
if ($filterVisitFreq === '1') {
    $visitFreqClause = "COALESCE(cva.total_visit_all, 0) = 1";
    $visitFreqLabel  = "1× Visit (Baru)";
} elseif ($filterVisitFreq === '2') {
    $visitFreqClause = "COALESCE(cva.total_visit_all, 0) = 2";
    $visitFreqLabel  = "2× Visit";
} elseif ($filterVisitFreq === '3') {
    $visitFreqClause = "COALESCE(cva.total_visit_all, 0) = 3";
    $visitFreqLabel  = "3× Visit";
} elseif ($filterVisitFreq === '2plus') {
    $visitFreqClause = "COALESCE(cva.total_visit_all, 0) >= 2";
    $visitFreqLabel  = "≥ 2× Visit (Repeat)";
} elseif ($filterVisitFreq === '3plus') {
    $visitFreqClause = "COALESCE(cva.total_visit_all, 0) >= 3";
    $visitFreqLabel  = "≥ 3× Visit (Sering)";
} elseif ($filterVisitFreq === '5plus') {
    $visitFreqClause = "COALESCE(cva.total_visit_all, 0) >= 5";
    $visitFreqLabel  = "≥ 5× Visit (Prioritas)";
}

$selectedCustomerName = '';
if ($filterCustomer > 0) {
    $qCustName = $hasSalesCustomer
        ? mysqli_query($conn, "SELECT nama AS cname FROM sales_customer WHERE id = $filterCustomer LIMIT 1")
        : mysqli_query($conn, "SELECT name AS cname FROM customers WHERE id = $filterCustomer LIMIT 1");
    if ($qCustName && $rCN = mysqli_fetch_assoc($qCustName)) {
        $selectedCustomerName = $rCN['cname'];
    }
}

// ── 1. Hitung Statistik KPI untuk Periode & Pencarian Terpilih ─────────────
$statsWhere = ["ks.deleted_at IS NULL"];
if ($filterSales > 0) {
    $statsWhere[] = "ks.id IN (SELECT id_kegiatan_sales FROM team_kegiatan_sales WHERE id_sales = $filterSales AND deleted_at IS NULL)";
}
if ($filterCustomer > 0) {
    $statsWhere[] = "ks.id_customer = $filterCustomer";
}
if ($periodWhereSql !== '') {
    $statsWhere[] = $periodWhereSql;
}
if ($searchClause !== '') {
    $statsWhere[] = $searchClause;
}
if ($visitFreqClause !== '') {
    $statsWhere[] = $visitFreqClause;
}
$statsWhereSql = implode(" AND ", $statsWhere);
$statsAggJoin  = ($visitFreqClause !== '') ? $custVisitAggJoin : '';

// Total
$qTotal = mysqli_query($conn, "SELECT COUNT(DISTINCT ks.id) as total FROM kegiatan_sales ks $custJoin $statsAggJoin WHERE $statsWhereSql");
$kpiTotal = ($qTotal && $rT = mysqli_fetch_assoc($qTotal)) ? (int)$rT['total'] : 0;

// Selesai
$qSelesai = mysqli_query($conn, "
    SELECT COUNT(DISTINCT ks.id) as total 
    FROM kegiatan_sales ks 
    $custJoin
    $statsAggJoin
    LEFT JOIN pelaksanaan_sales ps ON ps.kegiatan_id = ks.id 
    WHERE $statsWhereSql AND (ps.status = 'selesai' OR ks.status = 'selesai')
");
$kpiSelesai = ($qSelesai && $rS = mysqli_fetch_assoc($qSelesai)) ? (int)$rS['total'] : 0;

// Berjalan / Proses
$qBerjalan = mysqli_query($conn, "
    SELECT COUNT(DISTINCT ks.id) as total 
    FROM kegiatan_sales ks 
    $custJoin
    $statsAggJoin
    LEFT JOIN pelaksanaan_sales ps ON ps.kegiatan_id = ks.id 
    WHERE $statsWhereSql AND (ps.status IN ('berjalan', 'proses') OR ks.status = 'berjalan')
");
$kpiBerjalan = ($qBerjalan && $rB = mysqli_fetch_assoc($qBerjalan)) ? (int)$rB['total'] : 0;

// Dijadwalkan
$kpiDijadwalkan = max(0, $kpiTotal - $kpiSelesai - $kpiBerjalan);

// ── 2. Build Query Utama Kunjungan ─────────────────────────────────────────
$whereClauses = ["ks.deleted_at IS NULL"];
if ($filterSales > 0) {
    $whereClauses[] = "ks.id IN (SELECT id_kegiatan_sales FROM team_kegiatan_sales WHERE id_sales = $filterSales AND deleted_at IS NULL)";
}
if ($filterCustomer > 0) {
    $whereClauses[] = "ks.id_customer = $filterCustomer";
}
if ($periodWhereSql !== '') {
    $whereClauses[] = $periodWhereSql;
}
if ($searchClause !== '') {
    $whereClauses[] = $searchClause;
}
if ($visitFreqClause !== '') {
    $whereClauses[] = $visitFreqClause;
}
if (!empty($filterStatus)) {
    if ($filterStatus === 'dijadwalkan') {
        $whereClauses[] = "ks.id NOT IN (SELECT kegiatan_id FROM pelaksanaan_sales WHERE status IN ('selesai', 'berjalan', 'proses')) AND ks.status != 'selesai'";
    } else if ($filterStatus === 'berjalan') {
        $whereClauses[] = "(ks.id IN (SELECT kegiatan_id FROM pelaksanaan_sales WHERE status IN ('berjalan', 'proses')) OR ks.status = 'berjalan')";
    } else if ($filterStatus === 'selesai') {
        $whereClauses[] = "(ks.id IN (SELECT kegiatan_id FROM pelaksanaan_sales WHERE status = 'selesai') OR ks.status = 'selesai')";
    }
}

$whereSql = implode(" AND ", $whereClauses);

// Urutan terbaru → terlama (khusus Selesai prioritaskan waktu selesai / clock-out terbaru)
if ($filterStatus === 'selesai') {
    $orderClause = "COALESCE(ps_ord.latest_co_at, ps_ord.latest_ci_at, ks.jadwal) DESC, ks.jadwal DESC, ks.id DESC";
} elseif ($filterStatus === 'berjalan') {
    $orderClause = "COALESCE(ps_ord.latest_ci_at, ks.jadwal) DESC, ks.id DESC";
} else {
    $orderClause = "ks.jadwal DESC, COALESCE(ps_ord.latest_co_at, ps_ord.latest_ci_at, ks.jadwal) DESC, ks.id DESC";
}

$sql = "SELECT ks.id, ks.id AS kode_transaksi, ks.jadwal AS tgl_visits, ks.status AS status_kegiatan,
               COALESCE(cva.total_visit_all, 1) AS total_visit_toko,
               COALESCE(cva.total_visit_selesai, 0) AS total_selesai_toko,
               $custFields
        FROM kegiatan_sales ks
        $custJoin
        $custVisitAggJoin
        LEFT JOIN (
            SELECT kegiatan_id,
                   MAX(CASE WHEN co_at IS NOT NULL AND YEAR(co_at) > 2000 THEN co_at ELSE NULL END) AS latest_co_at,
                   MAX(CASE WHEN ci_at IS NOT NULL AND YEAR(ci_at) > 2000 THEN ci_at ELSE NULL END) AS latest_ci_at
            FROM pelaksanaan_sales
            GROUP BY kegiatan_id
        ) ps_ord ON ps_ord.kegiatan_id = ks.id
        WHERE $whereSql
        ORDER BY $orderClause";

$result = mysqli_query($conn, $sql);
$qsPeriodParams = '&bulan_dari=' . urlencode($filterBulanDari) . '&bulan_sampai=' . urlencode($filterBulanSampai) . '&tanggal=' . urlencode($filterTanggal);
$qsExtraParams = '';
if ($filterSearch !== '') $qsExtraParams .= '&q=' . urlencode($filterSearch);
if ($filterVisitFreq !== '') $qsExtraParams .= '&visit_freq=' . urlencode($filterVisitFreq);
if ($filterCustomer > 0) $qsExtraParams .= '&id_customer=' . $filterCustomer;
?>

<style>
/* =========================================================================
   LAPORAN VISIT (GPS) — APPLE DEVELOPER × VIVID EXECUTIVE DESIGN SYSTEM
   ========================================================================= */
.lp-apple-scope {
  font-family: -apple-system, BlinkMacSystemFont, 'SF Pro Display', 'SF Pro Text', 'Plus Jakarta Sans', 'Inter', system-ui, sans-serif;
  -webkit-font-smoothing: antialiased;
  color: #0F172A;
  container-type: inline-size;
  container-name: lp-feed;
}

/* ── 1. Executive KPI Strip ── */
.lp-kpi-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 14px;
  margin-bottom: 18px;
}
@media (max-width: 991.98px) {
  .lp-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
}
@container lp-feed (max-width: 820px) {
  .lp-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
}
.lp-kpi-card {
  position: relative;
  background: #FFFFFF;
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 18px;
  padding: 18px 20px 16px;
  cursor: pointer;
  overflow: hidden;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 10px;
  box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04), 0 10px 24px -10px rgba(15, 23, 42, 0.08);
  transition: transform 0.2s cubic-bezier(0.25, 1, 0.5, 1), box-shadow 0.2s ease, border-color 0.2s ease;
}
.lp-kpi-card::before {
  content: '';
  position: absolute;
  top: 0; left: 0; right: 0;
  height: 3.5px;
}
.lp-kpi-card:hover {
  transform: translateY(-2px);
  box-shadow: 0 8px 24px -6px rgba(15, 23, 42, 0.13);
}
.lp-kpi-total::before       { background: linear-gradient(90deg, #2563EB, #3B82F6); }
.lp-kpi-dijadwalkan::before { background: linear-gradient(90deg, #0284C7, #0EA5E9); }
.lp-kpi-diproses::before    { background: linear-gradient(90deg, #D97706, #F59E0B); }
.lp-kpi-selesai::before     { background: linear-gradient(90deg, #059669, #10B981); }

.lp-kpi-total.active-filter       { border-color: #2563EB; background: linear-gradient(180deg, #F8FBFF 0%, #FFFFFF 100%); box-shadow: 0 0 0 2.5px rgba(37, 99, 235, 0.2), 0 10px 24px -8px rgba(37, 99, 235, 0.2); }
.lp-kpi-dijadwalkan.active-filter { border-color: #0284C7; background: linear-gradient(180deg, #F4FAFF 0%, #FFFFFF 100%); box-shadow: 0 0 0 2.5px rgba(14, 165, 233, 0.22), 0 10px 24px -8px rgba(14, 165, 233, 0.2); }
.lp-kpi-diproses.active-filter    { border-color: #D97706; background: linear-gradient(180deg, #FFFDF5 0%, #FFFFFF 100%); box-shadow: 0 0 0 2.5px rgba(245, 158, 11, 0.24), 0 10px 24px -8px rgba(245, 158, 11, 0.2); }
.lp-kpi-selesai.active-filter     { border-color: #059669; background: linear-gradient(180deg, #F3FDF8 0%, #FFFFFF 100%); box-shadow: 0 0 0 2.5px rgba(16, 185, 129, 0.22), 0 10px 24px -8px rgba(16, 185, 129, 0.2); }

.lp-kpi-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
}
.lp-kpi-label {
  font-size: 11px;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: #64748B;
  margin-bottom: 4px;
}
.lp-apple-scope .lp-kpi-value {
  font-family: -apple-system, BlinkMacSystemFont, 'SF Pro Display', 'Outfit', sans-serif;
  font-size: 34px;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  line-height: 1.05;
  letter-spacing: -0.03em;
  margin: 0;
}
.lp-kpi-total .lp-kpi-value       { color: #0F172A; }
.lp-kpi-dijadwalkan .lp-kpi-value { color: #0369A1; }
.lp-kpi-diproses .lp-kpi-value    { color: #B45309; }
.lp-kpi-selesai .lp-kpi-value     { color: #047857; }

.lp-kpi-icon-box {
  width: 42px;
  height: 42px;
  border-radius: 13px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #FFFFFF;
  flex-shrink: 0;
}
.lp-kpi-total .lp-kpi-icon-box       { background: linear-gradient(145deg, #3B82F6, #1D4ED8); box-shadow: 0 6px 14px -3px rgba(37, 99, 235, 0.45); }
.lp-kpi-dijadwalkan .lp-kpi-icon-box { background: linear-gradient(145deg, #38BDF8, #0284C7); box-shadow: 0 6px 14px -3px rgba(2, 132, 199, 0.45); }
.lp-kpi-diproses .lp-kpi-icon-box    { background: linear-gradient(145deg, #FBBF24, #D97706); box-shadow: 0 6px 14px -3px rgba(217, 119, 6, 0.45); }
.lp-kpi-selesai .lp-kpi-icon-box     { background: linear-gradient(145deg, #34D399, #059669); box-shadow: 0 6px 14px -3px rgba(5, 150, 105, 0.45); }
.lp-kpi-icon-box span.material-symbols-outlined {
  font-size: 22px;
  font-variation-settings: 'FILL' 1, 'wght' 600;
}
.lp-kpi-meta {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding-top: 8px;
  border-top: 1px solid #F1F5F9;
  font-size: 11.5px;
  font-weight: 600;
  color: #64748B;
}
.lp-kpi-pill {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 2px 9px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 700;
}
.lp-kpi-total .lp-kpi-pill       { background: #EFF6FF; color: #1D4ED8; }
.lp-kpi-dijadwalkan .lp-kpi-pill { background: #E0F2FE; color: #0369A1; }
.lp-kpi-diproses .lp-kpi-pill    { background: #FEF3C7; color: #B45309; }
.lp-kpi-selesai .lp-kpi-pill     { background: #DCFCE7; color: #047857; }

.lp-pulse-dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #F59E0B;
  display: inline-block;
  box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.7);
  animation: lpPulse 1.6s infinite cubic-bezier(0.66, 0, 0, 1);
}
@keyframes lpPulse {
  0%   { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.7); }
  70%  { box-shadow: 0 0 0 7px rgba(245, 158, 11, 0); }
  100% { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0); }
}

/* ── 2. Apple Developer Command & Filter Toolbar ── */
.lp-toolbar-card {
  background: #FFFFFF;
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 18px;
  padding: 14px 16px;
  box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04), 0 10px 24px -10px rgba(15, 23, 42, 0.07);
  margin-bottom: 18px;
}
.lp-filter-stack {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.lp-filter-flex {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
}
.lp-filter-row-period {
  padding-top: 10px;
  border-top: 1px solid #F1F5F9;
}
.lp-filter-search {
  flex: 2.2 1 220px;
  min-width: 210px;
  position: relative;
}
.lp-filter-sales {
  flex: 1 1 160px;
  min-width: 150px;
}
.lp-filter-status {
  flex: 0.9 1 140px;
  min-width: 135px;
}
.lp-filter-freq {
  flex: 1 1 155px;
  min-width: 148px;
}
.lp-month-range-group {
  display: inline-flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
  background: #F8FAFC;
  border: 1.5px solid #CBD5E1;
  border-radius: 12px;
  padding: 3px 8px 3px 11px;
  transition: border-color 0.18s ease, box-shadow 0.18s ease;
}
.lp-month-range-group:focus-within {
  border-color: #2563EB;
  background: #FFFFFF;
  box-shadow: 0 0 0 3.5px rgba(37, 99, 235, 0.14);
}
.lp-range-tag {
  font-size: 11px;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #64748B;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  white-space: nowrap;
}
.lp-range-sep {
  font-size: 11.5px;
  font-weight: 700;
  color: #94A3B8;
  padding: 0 2px;
}
.lp-input-bare {
  height: 32px;
  border: none;
  background: transparent;
  font-size: 13px;
  font-weight: 700;
  color: #0F172A;
  padding: 0 4px;
  outline: none;
  width: 142px;
}
.lp-filter-date {
  flex: 0 1 154px;
  min-width: 148px;
}
.lp-preset-pills {
  display: inline-flex;
  align-items: center;
  background: #F1F5F9;
  padding: 3px;
  border-radius: 11px;
  gap: 3px;
}
.lp-preset-btn {
  border: none;
  background: transparent;
  color: #475569;
  font-size: 11.5px;
  font-weight: 700;
  padding: 6px 10px;
  border-radius: 8px;
  cursor: pointer;
  white-space: nowrap;
  transition: all 0.15s ease;
}
.lp-preset-btn:hover {
  color: #0F172A;
  background: rgba(255, 255, 255, 0.7);
}
.lp-preset-btn.active {
  background: #FFFFFF;
  color: #2563EB;
  box-shadow: 0 2px 6px rgba(15, 23, 42, 0.08);
}
.lp-filter-actions {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin-left: auto;
}
.lp-input {
  width: 100%;
  height: 40px;
  border: 1.5px solid #CBD5E1;
  border-radius: 11px;
  padding: 0 12px;
  font-size: 13px;
  font-weight: 600;
  color: #0F172A;
  background-color: #F8FAFC;
  transition: all 0.18s ease;
  outline: none;
}
select.lp-input {
  appearance: none;
  -webkit-appearance: none;
  padding-right: 32px;
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 16 16' fill='%23475569'%3E%3Cpath fill-rule='evenodd' d='M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708z'/%3E%3C/svg%3E");
  background-repeat: no-repeat;
  background-position: right 11px center;
  background-size: 12px;
  cursor: pointer;
}
.lp-input:hover {
  border-color: #94A3B8;
  background-color: #FFFFFF;
}
.lp-input:focus {
  border-color: #2563EB;
  background-color: #FFFFFF;
  box-shadow: 0 0 0 3.5px rgba(37, 99, 235, 0.14);
}
.lp-btn {
  height: 40px;
  padding: 0 16px;
  font-size: 13px;
  font-weight: 700;
  border-radius: 11px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  transition: all 0.18s cubic-bezier(0.25, 1, 0.5, 1);
  border: none;
  cursor: pointer;
  text-decoration: none;
  white-space: nowrap;
}
.lp-btn:active { transform: scale(0.97); }
.lp-btn-primary {
  background: linear-gradient(135deg, #2563EB 0%, #1D4ED8 100%);
  color: #FFFFFF !important;
  box-shadow: 0 6px 14px -4px rgba(37, 99, 235, 0.45);
}
.lp-btn-primary:hover {
  background: linear-gradient(135deg, #1D4ED8 0%, #1E40AF 100%);
  transform: translateY(-1px);
  box-shadow: 0 8px 18px -4px rgba(29, 78, 216, 0.55);
}
.lp-btn-secondary {
  width: 40px;
  padding: 0;
  background: #F1F5F9;
  color: #475569;
  border: 1px solid #CBD5E1;
}
.lp-btn-secondary:hover {
  background: #E2E8F0;
  color: #0F172A;
}
.lp-btn-success {
  padding: 0 13px;
  background: linear-gradient(135deg, #10B981 0%, #059669 100%);
  color: #FFFFFF !important;
  box-shadow: 0 6px 14px -4px rgba(5, 150, 105, 0.42);
}
.lp-btn-success:hover {
  background: linear-gradient(135deg, #059669 0%, #047857 100%);
  transform: translateY(-1px);
}
.lp-feed-meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 12px;
  padding: 0 4px;
}
.lp-feed-count {
  font-size: 12.5px;
  font-weight: 700;
  color: #475569;
}
.lp-feed-count strong {
  color: #0F172A;
}
.lp-legend-pills {
  display: inline-flex;
  align-items: center;
  gap: 12px;
  font-size: 11.5px;
  font-weight: 600;
  color: #64748B;
}
.lp-legend-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  display: inline-block;
  margin-right: 4px;
}

/* ── 3. Ultra-Readable Apple Developer Visit Cards (Zero Repeating Headers) ── */
.lp-cust-card {
  position: relative;
  background: #FFFFFF;
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 18px;
  box-shadow: 0 2px 6px rgba(15, 23, 42, 0.035), 0 8px 22px -10px rgba(15, 23, 42, 0.07);
  margin-bottom: 14px;
  overflow: hidden;
  transition: transform 0.18s ease, box-shadow 0.2s ease, border-color 0.2s ease;
}
.lp-cust-card::before {
  content: '';
  position: absolute;
  top: 0; bottom: 0; left: 0;
  width: 4.5px;
  background: #3B82F6;
}
.lp-cust-card.card-selesai::before     { background: linear-gradient(180deg, #10B981, #059669); }
.lp-cust-card.card-berjalan::before    { background: linear-gradient(180deg, #F59E0B, #D97706); }
.lp-cust-card.card-dijadwalkan::before { background: linear-gradient(180deg, #3B82F6, #2563EB); }

.lp-cust-card:hover {
  border-color: rgba(37, 99, 235, 0.28);
  box-shadow: 0 6px 18px -4px rgba(15, 23, 42, 0.1);
}

.lp-cust-header {
  padding: 14px 20px 13px 22px;
  background: linear-gradient(180deg, #FFFFFF 0%, #FAFBFD 100%);
  border-bottom: 1px solid #F1F5F9;
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 12px;
}
.lp-cust-info {
  display: flex;
  align-items: center;
  gap: 13px;
  min-width: 0;
  flex: 1;
}
.lp-cust-icon {
  width: 40px;
  height: 40px;
  border-radius: 12px;
  color: #FFFFFF;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  font-size: 18px;
}
.card-dijadwalkan .lp-cust-icon { background: linear-gradient(145deg, #3B82F6, #1D4ED8); box-shadow: 0 4px 10px -2px rgba(37, 99, 235, 0.35); }
.card-berjalan .lp-cust-icon    { background: linear-gradient(145deg, #FBBF24, #D97706); box-shadow: 0 4px 10px -2px rgba(217, 119, 6, 0.38); }
.card-selesai .lp-cust-icon     { background: linear-gradient(145deg, #34D399, #059669); box-shadow: 0 4px 10px -2px rgba(5, 150, 105, 0.35); }

.lp-cust-title-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
}
.lp-cust-name {
  font-size: 15.5px;
  font-weight: 800;
  color: #0F172A;
  letter-spacing: -0.02em;
  margin: 0;
  line-height: 1.25;
}
.lp-code-chip {
  font-family: 'SF Mono', 'JetBrains Mono', ui-monospace, monospace;
  font-size: 11px;
  font-weight: 700;
  background: #0F172A;
  color: #F8FAFC;
  padding: 2px 8px;
  border-radius: 6px;
  letter-spacing: 0.02em;
}
.lp-city-chip {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 11px;
  font-weight: 700;
  color: #1D4ED8;
  background: #EFF6FF;
  border: 1px solid #DBEAFE;
  padding: 2px 9px;
  border-radius: 999px;
}
.lp-cust-addr {
  font-size: 12.5px;
  font-weight: 500;
  color: #64748B;
  margin-top: 3px;
  line-height: 1.4;
  display: flex;
  align-items: center;
  gap: 5px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  max-width: 720px;
}
.lp-header-badges {
  display: inline-flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 7px;
}
.lp-visit-freq-chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 11.5px;
  font-weight: 800;
  padding: 4px 11px;
  border-radius: 999px;
  white-space: nowrap;
  text-decoration: none;
  transition: transform 0.16s ease, box-shadow 0.16s ease;
}
.lp-visit-freq-chip:hover {
  transform: translateY(-1px);
  box-shadow: 0 4px 10px -2px rgba(15, 23, 42, 0.14);
}
.lp-freq-1 {
  background: #F1F5F9;
  color: #334155;
  border: 1px solid #CBD5E1;
}
.lp-freq-2 {
  background: #EEF2FF;
  color: #4338CA;
  border: 1px solid #C7D2FE;
}
.lp-freq-3plus {
  background: linear-gradient(135deg, #F3E8FF 0%, #EDE9FE 100%);
  color: #7E22CE;
  border: 1px solid #D8B4FE;
}
.lp-assign-chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 11.5px;
  font-weight: 700;
  color: #047857;
  background: #ECFDF5;
  border: 1px solid #A7F3D0;
  padding: 4px 11px;
  border-radius: 999px;
  white-space: nowrap;
}
.lp-active-filter-chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 11.5px;
  font-weight: 700;
  background: #EFF6FF;
  color: #1D4ED8;
  border: 1px solid #BFDBFE;
  text-decoration: none;
}
.lp-active-filter-chip:hover {
  background: #DBEAFE;
  color: #1E3A8A;
}
.lp-sort-pill {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 700;
  background: #ECFDF5;
  color: #047857;
  border: 1px solid #A7F3D0;
}

/* ── Clean 5-Column Visit Row (No Repeating Headers!) ── */
.lp-item-row {
  padding: 15px 20px 15px 22px;
  border-bottom: 1px solid #F1F5F9;
  display: grid;
  grid-template-columns: 126px minmax(140px, 0.95fr) minmax(170px, 1.05fr) minmax(220px, 2fr) 114px;
  align-items: start;
  gap: 14px;
  transition: background 0.15s ease;
}
.lp-item-row:last-child { border-bottom: none; }
.lp-item-row:hover { background: #F8FAFC; }

.lp-col-kicker {
  font-size: 10px;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: #94A3B8;
  margin-bottom: 5px;
  display: block;
}

/* Status Pill */
.lp-status-badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 11px;
  border-radius: 999px;
  font-size: 11.5px;
  font-weight: 800;
  letter-spacing: -0.01em;
}
.lp-status-selesai     { background: #DCFCE7; color: #166534; }
.lp-status-berjalan    { background: #FEF3C7; color: #92400E; }
.lp-status-dijadwalkan { background: #EFF6FF; color: #1E40AF; }
.lp-visit-id {
  font-family: 'SF Mono', 'JetBrains Mono', ui-monospace, monospace;
  font-size: 11px;
  font-weight: 700;
  color: #64748B;
  margin-top: 5px;
  display: inline-block;
}

/* Sales Agent */
.lp-sales-pill {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}
.lp-sales-avatar {
  width: 34px;
  height: 34px;
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 800;
  font-size: 12px;
  color: #FFFFFF;
  flex-shrink: 0;
  box-shadow: 0 3px 8px rgba(15, 23, 42, 0.14);
}
.lp-sales-name {
  font-size: 13px;
  font-weight: 700;
  color: #0F172A;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  line-height: 1.25;
}
.lp-sales-sub {
  font-size: 11px;
  font-weight: 500;
  color: #64748B;
}
.lp-unassigned-pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  font-weight: 600;
  color: #64748B;
  background: #F1F5F9;
  padding: 5px 10px;
  border-radius: 9px;
}

/* Jadwal + GPS Unified Column */
.lp-time-primary {
  font-size: 13px;
  font-weight: 700;
  color: #0F172A;
  display: flex;
  align-items: center;
  gap: 6px;
  line-height: 1.3;
}
.lp-time-clock {
  color: #2563EB;
  font-weight: 700;
  font-size: 12px;
}
.lp-gps-chips {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 5px;
  margin-top: 5px;
}
.lp-gps-chip {
  font-family: 'SF Mono', 'JetBrains Mono', ui-monospace, monospace;
  font-size: 10.5px;
  font-weight: 700;
  padding: 2px 7px;
  border-radius: 6px;
  display: inline-flex;
  align-items: center;
  gap: 3px;
}
.lp-gps-in   { background: #DCFCE7; color: #15803D; }
.lp-gps-out  { background: #DBEAFE; color: #1D4ED8; }
.lp-gps-live { background: #FEF3C7; color: #B45309; }
.lp-gps-none { font-size: 11.5px; color: #94A3B8; font-weight: 500; display: inline-flex; align-items: center; gap: 4px; }

/* Readable Full & Expandable Multi-Line Notes (Zero Half-Cut Clipping) */
.lp-note-box {
  padding: 9px 12px;
  background: #F8FAFC;
  border-left: 3px solid #3B82F6;
  border-radius: 0 10px 10px 0;
  color: #1E293B;
}
.lp-note-box.note-selesai  { background: #F0FDF4; border-left-color: #10B981; color: #14532D; }
.lp-note-box.note-berjalan { background: #FFFBEB; border-left-color: #F59E0B; color: #78350F; }
.lp-note-text {
  font-size: 12.5px;
  font-weight: 500;
  line-height: 1.55;
  white-space: pre-line;
  word-break: break-word;
  margin: 0;
}
.lp-note-text.is-clamped {
  display: -webkit-box;
  -webkit-line-clamp: 4;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.lp-note-toggle {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  margin-top: 6px;
  padding: 2px 9px;
  border: 1px solid rgba(37, 99, 235, 0.22);
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.85);
  color: #2563EB;
  font-size: 11px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.15s ease;
}
.lp-note-toggle:hover {
  background: #2563EB;
  color: #FFFFFF;
  border-color: #2563EB;
}
.note-selesai .lp-note-toggle {
  color: #047857;
  border-color: rgba(5, 150, 105, 0.28);
}
.note-selesai .lp-note-toggle:hover {
  background: #059669;
  color: #FFFFFF;
  border-color: #059669;
}
.lp-note-muted {
  font-size: 12px;
  color: #94A3B8;
  font-style: italic;
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

/* Action Buttons */
.lp-actions-wrap {
  display: inline-flex;
  align-items: center;
  justify-content: flex-end;
  gap: 6px;
}
.lp-actions-wrap.lp-actions-inline {
  display: none;
}
.lp-action-btn {
  width: 34px;
  height: 34px;
  border-radius: 10px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border: 1px solid transparent;
  transition: all 0.16s cubic-bezier(0.25, 1, 0.5, 1);
  font-size: 14px;
  cursor: pointer;
  text-decoration: none;
}
.lp-action-btn:hover { transform: translateY(-1px); }
.lp-action-view   { background: #EFF6FF; color: #2563EB; border-color: #DBEAFE; }
.lp-action-view:hover   { background: #2563EB; color: #FFFFFF; box-shadow: 0 4px 10px -2px rgba(37, 99, 235, 0.45); }
.lp-action-edit   { background: #ECFDF5; color: #059669; border-color: #D1FAE5; }
.lp-action-edit:hover   { background: #059669; color: #FFFFFF; box-shadow: 0 4px 10px -2px rgba(5, 150, 105, 0.45); }
.lp-action-delete { background: #FEF2F2; color: #DC2626; border-color: #FEE2E2; }
.lp-action-delete:hover { background: #DC2626; color: #FFFFFF; box-shadow: 0 4px 10px -2px rgba(220, 38, 38, 0.45); }

/* ── Responsive Breakpoints (Container-Aware for Sidebar Open/Collapsed) ── */
@container lp-feed (max-width: 879px) {
  .lp-item-row {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 12px;
    padding: 14px 16px 14px 18px;
  }
  .lp-col-status-mobile { grid-column: 1 / -1; display: flex; justify-content: space-between; align-items: center; }
  .lp-col-notes-mobile  { grid-column: 1 / -1; }
  .lp-col-actions-desktop { display: none !important; }
  .lp-actions-wrap.lp-actions-inline { display: inline-flex !important; }
  .lp-cust-addr { max-width: 100%; white-space: normal; }
}
@media (max-width: 991.98px) {
  .lp-item-row {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 12px;
    padding: 14px 16px 14px 18px;
  }
  .lp-col-status-mobile { grid-column: 1 / -1; display: flex; justify-content: space-between; align-items: center; }
  .lp-col-notes-mobile  { grid-column: 1 / -1; }
  .lp-col-actions-desktop { display: none !important; }
  .lp-actions-wrap.lp-actions-inline { display: inline-flex !important; }
  .lp-cust-addr { max-width: 100%; white-space: normal; }
}
@container lp-feed (max-width: 540px) {
  .lp-item-row { grid-template-columns: 1fr; }
}
@media (max-width: 575.98px) {
  .lp-kpi-card { padding: 14px; border-radius: 14px; }
  .lp-apple-scope .lp-kpi-value { font-size: 26px; }
  .lp-kpi-icon-box { width: 36px; height: 36px; border-radius: 10px; }
  .lp-item-row { grid-template-columns: 1fr; }
  .lp-filter-actions { width: 100%; }
  .lp-filter-actions .lp-btn-primary { flex: 1; }
}
</style>

<?php
$pctDijadwalkan = $kpiTotal > 0 ? round(($kpiDijadwalkan / $kpiTotal) * 100) : 0;
$pctSelesai     = $kpiTotal > 0 ? round(($kpiSelesai / $kpiTotal) * 100) : 0;
$totalMatchedRows = ($result) ? mysqli_num_rows($result) : 0;
?>

<div class="col-12 lp-apple-scope">
    <!-- ═══════════════════════════════════════════════════════════════════════ -->
    <!-- 1. EXECUTIVE KPI METRIC STRIP                                           -->
    <!-- ═══════════════════════════════════════════════════════════════════════ -->
    <div class="lp-kpi-grid">
        <!-- Total Visit -->
        <div class="lp-kpi-card lp-kpi-total <?= (empty($filterStatus)) ? 'active-filter' : ''; ?>" onclick="window.location.href='laporan-kegiatan.php?status=&id_sales=<?= $filterSales; ?><?= $qsPeriodParams; ?><?= $qsExtraParams; ?>'" title="Tampilkan semua visit">
            <div class="lp-kpi-top">
                <div>
                    <div class="lp-kpi-label">Total Visit</div>
                    <h3 class="lp-kpi-value"><?= number_format($kpiTotal); ?></h3>
                </div>
                <div class="lp-kpi-icon-box">
                    <span class="material-symbols-outlined">event_available</span>
                </div>
            </div>
            <div class="lp-kpi-meta">
                <span>Periode aktif</span>
                <span class="lp-kpi-pill"><i class="bi bi-calendar3"></i> <?= htmlspecialchars($dateLabel); ?></span>
            </div>
        </div>

        <!-- Dijadwalkan -->
        <div class="lp-kpi-card lp-kpi-dijadwalkan <?= ($filterStatus === 'dijadwalkan') ? 'active-filter' : ''; ?>" onclick="window.location.href='laporan-kegiatan.php?status=dijadwalkan&id_sales=<?= $filterSales; ?><?= $qsPeriodParams; ?><?= $qsExtraParams; ?>'" title="Filter jadwal mendatang">
            <div class="lp-kpi-top">
                <div>
                    <div class="lp-kpi-label">Dijadwalkan</div>
                    <h3 class="lp-kpi-value"><?= number_format($kpiDijadwalkan); ?></h3>
                </div>
                <div class="lp-kpi-icon-box">
                    <span class="material-symbols-outlined">calendar_month</span>
                </div>
            </div>
            <div class="lp-kpi-meta">
                <span><?= $pctDijadwalkan; ?>% dari total</span>
                <span class="lp-kpi-pill"><i class="bi bi-hourglass-split"></i> Mendatang</span>
            </div>
        </div>

        <!-- Diproses (GPS) -->
        <div class="lp-kpi-card lp-kpi-diproses <?= ($filterStatus === 'berjalan') ? 'active-filter' : ''; ?>" onclick="window.location.href='laporan-kegiatan.php?status=berjalan&id_sales=<?= $filterSales; ?><?= $qsPeriodParams; ?><?= $qsExtraParams; ?>'" title="Filter sales sedang di lokasi">
            <div class="lp-kpi-top">
                <div>
                    <div class="lp-kpi-label">Diproses (GPS)</div>
                    <h3 class="lp-kpi-value"><?= number_format($kpiBerjalan); ?></h3>
                </div>
                <div class="lp-kpi-icon-box">
                    <span class="material-symbols-outlined">explore</span>
                </div>
            </div>
            <div class="lp-kpi-meta">
                <span>Live check-in</span>
                <span class="lp-kpi-pill"><span class="lp-pulse-dot"></span> Di Lokasi</span>
            </div>
        </div>

        <!-- Selesai -->
        <div class="lp-kpi-card lp-kpi-selesai <?= ($filterStatus === 'selesai') ? 'active-filter' : ''; ?>" onclick="window.location.href='laporan-kegiatan.php?status=selesai&id_sales=<?= $filterSales; ?><?= $qsPeriodParams; ?><?= $qsExtraParams; ?>'" title="Filter kunjungan selesai (Terbaru ke Terlama)">
            <div class="lp-kpi-top">
                <div>
                    <div class="lp-kpi-label">Selesai</div>
                    <h3 class="lp-kpi-value"><?= number_format($kpiSelesai); ?></h3>
                </div>
                <div class="lp-kpi-icon-box">
                    <span class="material-symbols-outlined">task_alt</span>
                </div>
            </div>
            <div class="lp-kpi-meta">
                <span><?= $pctSelesai; ?>% rampung</span>
                <span class="lp-kpi-pill"><i class="bi bi-check-circle-fill"></i> Selesai</span>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════════════════════ -->
    <!-- 2. COMMAND & FILTER TOOLBAR (2-ROW APPLE LAYOUT + RENTANG BULAN)        -->
    <!-- ═══════════════════════════════════════════════════════════════════════ -->
    <div class="lp-toolbar-card">
        <form method="GET" action="laporan-kegiatan.php" id="lpFilterForm">
            <div class="lp-filter-stack">
                <!-- Baris 1: Pencarian, Sales, Status & Jumlah Visit -->
                <div class="lp-filter-flex">
                    <!-- Search -->
                    <div class="lp-filter-search">
                        <i class="bi bi-search position-absolute text-primary" style="left: 13px; top: 50%; transform: translateY(-50%); font-size: 13px; pointer-events: none;"></i>
                        <input type="text" name="q" id="liveSearchCustomerInput" value="<?= htmlspecialchars($filterSearch); ?>" class="lp-input" style="padding-left: 35px; padding-right: 34px;" placeholder="Cari nama toko, kode, kota, atau sales..." autocomplete="off">
                        <span id="clearLiveSearch" class="position-absolute text-muted <?= ($filterSearch === '') ? 'd-none' : ''; ?>" style="right: 11px; top: 50%; transform: translateY(-50%); font-size: 14px; cursor: pointer;" title="Hapus pencarian">
                            <i class="bi bi-x-circle-fill"></i>
                        </span>
                    </div>

                    <!-- Sales Agent -->
                    <div class="lp-filter-sales">
                        <select name="id_sales" class="lp-input">
                            <option value="0">Semua Sales Agent</option>
                            <?php foreach ($salesOptions as $opt) : ?>
                                <option value="<?= $opt['id']; ?>" <?= ($filterSales == $opt['id']) ? 'selected' : ''; ?>>
                                    <?= htmlspecialchars($opt['nama']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Status -->
                    <div class="lp-filter-status">
                        <select name="status" class="lp-input">
                            <option value="">Semua Status</option>
                            <option value="dijadwalkan" <?= ($filterStatus === 'dijadwalkan') ? 'selected' : ''; ?>>Dijadwalkan</option>
                            <option value="berjalan" <?= ($filterStatus === 'berjalan') ? 'selected' : ''; ?>>Diproses (GPS)</option>
                            <option value="selesai" <?= ($filterStatus === 'selesai') ? 'selected' : ''; ?>>Selesai</option>
                        </select>
                    </div>

                    <!-- Jumlah Visit per 1 Toko -->
                    <div class="lp-filter-freq">
                        <select name="visit_freq" id="liveVisitFreqSelect" class="lp-input" title="Filter berdasarkan berapa kali jumlah visit pada 1 toko">
                            <option value="">Semua Jml Visit</option>
                            <option value="1" <?= ($filterVisitFreq === '1') ? 'selected' : ''; ?>>1× Visit (Baru)</option>
                            <option value="2" <?= ($filterVisitFreq === '2') ? 'selected' : ''; ?>>2× Visit / Toko</option>
                            <option value="3" <?= ($filterVisitFreq === '3') ? 'selected' : ''; ?>>3× Visit / Toko</option>
                            <option value="2plus" <?= ($filterVisitFreq === '2plus') ? 'selected' : ''; ?>>≥ 2× Visit (Repeat)</option>
                            <option value="3plus" <?= ($filterVisitFreq === '3plus') ? 'selected' : ''; ?>>≥ 3× Visit (Sering)</option>
                            <option value="5plus" <?= ($filterVisitFreq === '5plus') ? 'selected' : ''; ?>>≥ 5× Visit (Prioritas)</option>
                        </select>
                    </div>
                </div>

                <!-- Baris 2: Rentang Bulan (Dari s/d Sampai), Tanggal Spesifik, Preset Cepat & Aksi -->
                <div class="lp-filter-flex lp-filter-row-period">
                    <!-- Rentang Bulan -->
                    <div class="lp-month-range-group" title="Pilih rentang dari bulan berapa sampai bulan berapa">
                        <span class="lp-range-tag"><i class="bi bi-calendar-range text-primary"></i> Bulan</span>
                        <input type="month" name="bulan_dari" id="filterBulanDari" value="<?= htmlspecialchars($filterBulanDari); ?>" class="lp-input-bare" title="Dari Bulan">
                        <span class="lp-range-sep">s/d</span>
                        <input type="month" name="bulan_sampai" id="filterBulanSampai" value="<?= htmlspecialchars($filterBulanSampai); ?>" class="lp-input-bare" title="Sampai Bulan">
                    </div>

                    <!-- Tanggal Spesifik -->
                    <div class="lp-filter-date">
                        <input type="date" name="tanggal" id="filterTanggalInput" value="<?= htmlspecialchars($filterTanggal); ?>" class="lp-input" title="Atau pilih 1 tanggal spesifik (menggantikan rentang bulan)">
                    </div>

                    <!-- Preset Cepat -->
                    <div class="lp-preset-pills" role="group" aria-label="Preset periode cepat">
                        <button type="button" class="lp-preset-btn <?= $isPresetThisMonth ? 'active' : ''; ?>" data-preset-from="<?= $presetNowYm; ?>" data-preset-to="<?= $presetNowYm; ?>" title="Bulan berjalan saat ini">Bulan Ini</button>
                        <button type="button" class="lp-preset-btn <?= $isPreset3Months ? 'active' : ''; ?>" data-preset-from="<?= $preset3mYm; ?>" data-preset-to="<?= $presetNowYm; ?>" title="3 bulan terakhir">3 Bln</button>
                        <button type="button" class="lp-preset-btn <?= $isPreset6Months ? 'active' : ''; ?>" data-preset-from="<?= $preset6mYm; ?>" data-preset-to="<?= $presetNowYm; ?>" title="6 bulan terakhir">6 Bln</button>
                        <button type="button" class="lp-preset-btn <?= $isPresetAll ? 'active' : ''; ?>" data-preset-from="" data-preset-to="" title="Tampilkan semua bulan">Semua</button>
                    </div>

                    <!-- Actions -->
                    <div class="lp-filter-actions">
                        <button type="submit" class="lp-btn lp-btn-primary" title="Terapkan Filter">
                            <i class="bi bi-funnel-fill"></i>
                            <span>Filter</span>
                        </button>
                        <a href="laporan-kegiatan.php" class="lp-btn lp-btn-secondary" title="Reset Semua Filter">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                        <button type="button" class="lp-btn lp-btn-success" data-bs-toggle="modal" data-bs-target="#syncSheetsModal" title="Sync ke Google Sheets">
                            <i class="bi bi-file-earmark-spreadsheet-fill"></i>
                            <span class="d-none d-sm-inline">Sheets</span>
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <!-- Feed Summary & Color Legend -->
    <div class="lp-feed-meta">
        <div class="lp-feed-count d-flex flex-wrap align-items-center gap-2">
            <span>Menampilkan <strong id="liveVisibleCount"><?= number_format($totalMatchedRows); ?></strong> jadwal kunjungan</span>
            <span class="lp-sort-pill" title="Diurutkan dari waktu kunjungan terbaru hingga terlama">
                <i class="bi bi-sort-down"></i> Terbaru → Terlama
            </span>
            <?php if ($filterSearch !== ''): ?>
                <span class="lp-active-filter-chip">"<?= htmlspecialchars($filterSearch); ?>"</span>
            <?php endif; ?>
            <?php if ($visitFreqLabel !== ''): ?>
                <span class="lp-active-filter-chip" style="background:#F3E8FF;color:#7E22CE;border-color:#D8B4FE;">
                    <i class="bi bi-arrow-repeat"></i> <?= htmlspecialchars($visitFreqLabel); ?>
                </span>
            <?php endif; ?>
            <?php if ($filterCustomer > 0 && $selectedCustomerName !== ''): ?>
                <a href="laporan-kegiatan.php?status=<?= urlencode($filterStatus); ?>&id_sales=<?= $filterSales; ?>&bulan_dari=<?= urlencode(date('Y-m')); ?>&bulan_sampai=<?= urlencode(date('Y-m')); ?>" class="lp-active-filter-chip" title="Klik untuk kembali menampilkan semua toko">
                    <i class="bi bi-shop"></i> Riwayat: <?= htmlspecialchars($selectedCustomerName); ?> <i class="bi bi-x-circle-fill"></i>
                </a>
            <?php endif; ?>
        </div>
        <div class="lp-legend-pills d-none d-md-inline-flex">
            <span><span class="lp-legend-dot" style="background:#2563EB;"></span>Dijadwalkan</span>
            <span><span class="lp-legend-dot" style="background:#F59E0B;"></span>Diproses GPS</span>
            <span><span class="lp-legend-dot" style="background:#10B981;"></span>Selesai</span>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════════════════════ -->
    <!-- 3. DAFTAR KUNJUNGAN PER CUSTOMER (CLEAN APPLE FEED)                     -->
    <!-- ═══════════════════════════════════════════════════════════════════════ -->
    <div id="customerListContainer">
        <?php
        $avatarGradients = [
            'linear-gradient(135deg, #3B82F6, #1D4ED8)',
            'linear-gradient(135deg, #8B5CF6, #6D28D9)',
            'linear-gradient(135deg, #10B981, #047857)',
            'linear-gradient(135deg, #F59E0B, #B45309)',
            'linear-gradient(135deg, #EC4899, #BE185D)',
            'linear-gradient(135deg, #06B6D4, #0E7490)',
            'linear-gradient(135deg, #6366F1, #4338CA)',
            'linear-gradient(135deg, #F43F5E, #BE123C)'
        ];

        if ($result && mysqli_num_rows($result) > 0) {
            while ($row = mysqli_fetch_assoc($result)) {
                $kegiatanId       = $row['id'];
                $idCust           = intval($row['id_cust'] ?? 0);
                $namaC            = $row['nama_cust'];
                $kodeC            = $row['kode_customer'] ?? 'CUST';
                $alamatC          = $row['alamat_cust'] ?? '';
                $kotaC            = $row['kota_cust'] ?? '';
                $totalVisitToko   = max(1, intval($row['total_visit_toko'] ?? 1));
                $totalSelesaiToko = intval($row['total_selesai_toko'] ?? 0);
                $freqChipClass    = ($totalVisitToko >= 3) ? 'lp-freq-3plus' : (($totalVisitToko === 2) ? 'lp-freq-2' : 'lp-freq-1');
                $freqTooltip      = "Total {$totalVisitToko}× visit pada toko ini ({$totalSelesaiToko} selesai) • Klik untuk lihat semua riwayat toko ini";

                // Ambil tim & pelaksanaan kegiatan ini
                $sqlLapTek = "SELECT tks.*, 
                                     COALESCE(s.nama, tks.nama_sales, 'Sales') AS nama_sales, 
                                     tks.id_sales,
                                     COALESCE(NULLIF(ps.status, ''), NULLIF(ks.status, ''), 'dijadwalkan') AS status,
                                     ps.ci_at AS tgl_mulai, 
                                     ps.co_at AS tgl_selesai,
                                     ks.id AS kode_transaksi, 
                                     ks.jadwal AS tgl_visits,
                                     COALESCE(NULLIF(ps.catatan_visit, ''), NULLIF(ps.keterangan, ''), NULLIF(ks.keterangan, '')) AS hasil_visits,
                                     ps.foto_visit_url
                              FROM team_kegiatan_sales tks
                              LEFT JOIN sales s ON tks.id_sales = s.id
                              JOIN kegiatan_sales ks ON tks.id_kegiatan_sales = ks.id
                              LEFT JOIN pelaksanaan_sales ps ON ps.kegiatan_id = tks.id_kegiatan_sales AND (ps.sales_id = tks.id_sales OR ps.sales_id IS NULL)
                              WHERE tks.id_kegiatan_sales = '$kegiatanId' AND tks.deleted_at IS NULL";

                if ($filterSales > 0) {
                    $sqlLapTek .= " AND tks.id_sales = $filterSales";
                }
                if (!empty($filterStatus)) {
                    if ($filterStatus === 'dijadwalkan') {
                        $sqlLapTek .= " AND (ps.status IS NULL OR ps.status = 'dijadwalkan' OR ps.status = '') AND ks.status != 'selesai'";
                    } else if ($filterStatus === 'berjalan') {
                        $sqlLapTek .= " AND (ps.status IN ('berjalan', 'proses') OR ks.status = 'berjalan')";
                    } else if ($filterStatus === 'selesai') {
                        $sqlLapTek .= " AND (ps.status = 'selesai' OR ks.status = 'selesai')";
                    }
                }
                $resLapTek = mysqli_query($conn, $sqlLapTek);

                // Kumpulkan item baris (seragamkan tim & fallback single row)
                $visitItems = [];
                if ($resLapTek && mysqli_num_rows($resLapTek) > 0) {
                    while ($rLT = mysqli_fetch_assoc($resLapTek)) {
                        $visitItems[] = [
                            'kode_transaksi' => $rLT['kode_transaksi'],
                            'id_sales'       => intval($rLT['id_sales']),
                            'nama_sales'     => trim($rLT['nama_sales'] ?? ''),
                            'raw_status'     => strtolower($rLT['status'] ?? 'dijadwalkan'),
                            'tgl_visits'     => $rLT['tgl_visits'],
                            'tgl_mulai'      => $rLT['tgl_mulai'],
                            'tgl_selesai'    => $rLT['tgl_selesai'],
                            'hasil_visits'   => trim($rLT['hasil_visits'] ?? ''),
                        ];
                    }
                } else {
                    $qSingle = mysqli_query($conn, "
                        SELECT ks.id AS kode_transaksi, ks.jadwal AS tgl_visits,
                               COALESCE(NULLIF(ps.status, ''), NULLIF(ks.status, ''), 'dijadwalkan') AS status,
                               ps.ci_at AS tgl_mulai, ps.co_at AS tgl_selesai,
                               COALESCE(NULLIF(ps.catatan_visit, ''), NULLIF(ps.keterangan, ''), NULLIF(ks.keterangan, '')) AS hasil_visits,
                               s.nama AS nama_sales,
                               COALESCE(ps.sales_id, 0) AS id_sales
                        FROM kegiatan_sales ks
                        LEFT JOIN pelaksanaan_sales ps ON ps.kegiatan_id = ks.id
                        LEFT JOIN sales s ON ps.sales_id = s.id
                        WHERE ks.id = '$kegiatanId'
                        LIMIT 1
                    ");
                    $rowSingle = ($qSingle) ? mysqli_fetch_assoc($qSingle) : null;
                    $visitItems[] = [
                        'kode_transaksi' => $row['kode_transaksi'],
                        'id_sales'       => intval($rowSingle['id_sales'] ?? 0),
                        'nama_sales'     => trim($rowSingle['nama_sales'] ?? ''),
                        'raw_status'     => strtolower($rowSingle['status'] ?? ($row['status_kegiatan'] ?? 'dijadwalkan')),
                        'tgl_visits'     => $rowSingle['tgl_visits'] ?? $row['tgl_visits'],
                        'tgl_mulai'      => $rowSingle['tgl_mulai'] ?? null,
                        'tgl_selesai'    => $rowSingle['tgl_selesai'] ?? null,
                        'hasil_visits'   => trim($rowSingle['hasil_visits'] ?? ''),
                    ];
                }

                // Tentukan warna aksen kartu berdasarkan status dominan
                $cardStatusClass = 'card-dijadwalkan';
                foreach ($visitItems as $vi) {
                    if ($vi['raw_status'] === 'proses' || $vi['raw_status'] === 'berjalan') {
                        $cardStatusClass = 'card-berjalan';
                        break;
                    } elseif ($vi['raw_status'] === 'selesai') {
                        $cardStatusClass = 'card-selesai';
                    }
                }
                $activityCount = count($visitItems);
        ?>
            <!-- Customer Visit Card -->
            <div class="lp-cust-card <?= $cardStatusClass; ?>" data-customer-name="<?= strtolower(htmlspecialchars($namaC . ' ' . $kodeC)); ?>" data-customer-address="<?= strtolower(htmlspecialchars($alamatC . ' ' . $kotaC)); ?>" data-visit-count="<?= $totalVisitToko; ?>">
                <!-- Card Header -->
                <div class="lp-cust-header">
                    <div class="lp-cust-info">
                        <div class="lp-cust-icon">
                            <i class="bi bi-shop-window"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="lp-cust-title-row">
                                <h6 class="lp-cust-name"><?= htmlspecialchars($namaC); ?></h6>
                                <span class="lp-code-chip"><?= htmlspecialchars($kodeC); ?></span>
                                <?php if (!empty($kotaC)): ?>
                                    <span class="lp-city-chip"><i class="bi bi-geo-alt-fill"></i><?= htmlspecialchars($kotaC); ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($alamatC)): ?>
                                <div class="lp-cust-addr" title="<?= htmlspecialchars($alamatC); ?>">
                                    <i class="bi bi-pin-map-fill text-danger flex-shrink-0" style="font-size: 11px;"></i>
                                    <span class="text-truncate"><?= htmlspecialchars($alamatC); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="lp-header-badges">
                        <a href="laporan-kegiatan.php?id_customer=<?= $idCust; ?>&bulan_dari=&bulan_sampai=&tanggal=" class="lp-visit-freq-chip <?= $freqChipClass; ?>" title="<?= htmlspecialchars($freqTooltip); ?>">
                            <i class="bi <?= ($totalVisitToko >= 2) ? 'bi-arrow-repeat' : 'bi-pin-angle-fill'; ?>"></i>
                            <span><?= $totalVisitToko; ?>× Visit</span>
                        </a>
                        <span class="lp-assign-chip">
                            <i class="bi bi-people-fill"></i> <?= $activityCount; ?> Penugasan
                        </span>
                    </div>
                </div>

                <!-- Clean Visit Rows -->
                <div>
                    <?php foreach ($visitItems as $item):
                        $idT = $item['id_sales'];
                        $namaSalesItem = $item['nama_sales'];
                        $hasSales = !empty($namaSalesItem) && $idT > 0 && $namaSalesItem !== 'Sales';
                        $initials = $hasSales ? strtoupper(substr($namaSalesItem, 0, 2)) : '??';
                        $colorIdx = $hasSales ? (abs(crc32($namaSalesItem)) % count($avatarGradients)) : 0;
                        $avatarBg = $hasSales ? $avatarGradients[$colorIdx] : 'linear-gradient(135deg, #64748B, #475569)';

                        $rawStatus = $item['raw_status'];
                        if ($rawStatus === 'proses' || $rawStatus === 'berjalan') {
                            $status = 'berjalan';
                        } elseif ($rawStatus === 'selesai') {
                            $status = 'selesai';
                        } else {
                            $status = 'dijadwalkan';
                        }

                        $dt = $item['tgl_visits'];
                        $formattedDate = ($dt && $dt != '0000-00-00 00:00:00') ? date("d M Y", strtotime($dt)) : '-';
                        $formattedTime = ($dt && $dt != '0000-00-00 00:00:00') ? date("H:i", strtotime($dt)) : '-';

                        $tMulai = $item['tgl_mulai'];
                        $formattedTimeMli = ($tMulai && $tMulai != '0000-00-00 00:00:00') ? date("H:i", strtotime($tMulai)) : null;

                        $tSelesai = $item['tgl_selesai'];
                        $formattedTimeSls = ($tSelesai && $tSelesai != '0000-00-00 00:00:00') ? date("H:i", strtotime($tSelesai)) : null;

                        $hslVisits = $item['hasil_visits'];
                    ?>
                        <div class="lp-item-row">
                            <!-- 1. Status & Visit ID -->
                            <div class="lp-col-status-mobile">
                                <div>
                                    <span class="lp-col-kicker">Status</span>
                                    <div>
                                        <?php if ($status === 'selesai'): ?>
                                            <span class="lp-status-badge lp-status-selesai">
                                                <i class="bi bi-check-circle-fill"></i> Selesai
                                            </span>
                                        <?php elseif ($status === 'berjalan'): ?>
                                            <span class="lp-status-badge lp-status-berjalan">
                                                <span class="lp-pulse-dot"></span> Diproses
                                            </span>
                                        <?php else: ?>
                                            <span class="lp-status-badge lp-status-dijadwalkan">
                                                <i class="bi bi-clock-fill"></i> Dijadwalkan
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="lp-visit-id">#<?= $item['kode_transaksi']; ?></span>
                                </div>

                                <!-- Compact/Mobile Action Buttons -->
                                <div class="lp-actions-wrap lp-actions-inline">
                                    <button type="button" class="lp-action-btn lp-action-view detailBtn" data-bs-toggle="modal" data-bs-target="#detailModal" data-id="<?= $idT; ?>" data-kode="<?= $item['kode_transaksi']; ?>" title="Lihat Rincian & Lokasi GPS">
                                        <i class="bi bi-eye-fill"></i>
                                    </button>
                                    <button type="button" class="lp-action-btn lp-action-edit editVisitBtn" data-id="<?= $item['kode_transaksi']; ?>" data-sales="<?= $idT; ?>" title="Edit Laporan Kunjungan">
                                        <i class="bi bi-pencil-square"></i>
                                    </button>
                                    <button type="button" class="lp-action-btn lp-action-delete deleteVisitBtn" data-id="<?= $item['kode_transaksi']; ?>" data-sales="<?= $idT; ?>" data-status="<?= $status; ?>" data-cust="<?= htmlspecialchars($namaC); ?>" title="Hapus / Reset Kunjungan">
                                        <i class="bi bi-trash-fill"></i>
                                    </button>
                                </div>
                            </div>

                            <!-- 2. Sales Agent -->
                            <div class="min-w-0">
                                <span class="lp-col-kicker">Sales Agent</span>
                                <?php if ($hasSales): ?>
                                    <div class="lp-sales-pill">
                                        <div class="lp-sales-avatar" style="background: <?= $avatarBg; ?>;">
                                            <?= $initials; ?>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="lp-sales-name"><?= htmlspecialchars($namaSalesItem); ?></div>
                                            <div class="lp-sales-sub">Sales Canvas</div>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <span class="lp-unassigned-pill">
                                        <i class="bi bi-person-dash"></i> Belum Ditugaskan
                                    </span>
                                <?php endif; ?>
                            </div>

                            <!-- 3. Jadwal & Waktu GPS (Terpadu) -->
                            <div>
                                <span class="lp-col-kicker">Jadwal &amp; GPS</span>
                                <div class="lp-time-primary">
                                    <i class="bi bi-calendar3 text-primary" style="font-size: 12px;"></i>
                                    <span><?= $formattedDate; ?></span>
                                    <span class="lp-time-clock">&bull; <?= $formattedTime; ?></span>
                                </div>
                                <div class="lp-gps-chips">
                                    <?php if ($formattedTimeMli): ?>
                                        <span class="lp-gps-chip lp-gps-in"><i class="bi bi-box-arrow-in-right"></i>IN <?= $formattedTimeMli; ?></span>
                                        <?php if ($formattedTimeSls): ?>
                                            <span class="lp-gps-chip lp-gps-out"><i class="bi bi-box-arrow-right"></i>OUT <?= $formattedTimeSls; ?></span>
                                        <?php else: ?>
                                            <span class="lp-gps-chip lp-gps-live"><span class="lp-pulse-dot" style="width:6px;height:6px;"></span>Aktif</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="lp-gps-none"><i class="bi bi-geo-alt"></i> Belum check-in GPS</span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- 4. Catatan / Hasil Visit (Utuh & Bisa Expand untuk Catatan Panjang) -->
                            <div class="lp-col-notes-mobile min-w-0">
                                <span class="lp-col-kicker">Catatan / Hasil Visit</span>
                                <?php if (!empty($hslVisits)):
                                    $cleanNote   = preg_replace("/\r\n|\r/", "\n", trim($hslVisits));
                                    $cleanNote   = preg_replace("/\n{3,}/", "\n\n", $cleanNote);
                                    $noteLen     = function_exists('mb_strlen') ? mb_strlen($cleanNote) : strlen($cleanNote);
                                    $noteLines   = substr_count($cleanNote, "\n") + 1;
                                    $isLongNote  = ($noteLen > 280 || $noteLines > 4);
                                    $noteToneCls = ($status === 'selesai') ? 'note-selesai' : (($status === 'berjalan') ? 'note-berjalan' : '');
                                ?>
                                    <div class="lp-note-box <?= $noteToneCls; ?>">
                                        <div class="lp-note-text <?= $isLongNote ? 'is-clamped' : ''; ?>"><?= htmlspecialchars($cleanNote); ?></div>
                                        <?php if ($isLongNote): ?>
                                            <button type="button" class="lp-note-toggle" data-expanded="false">
                                                <span>Lihat selengkapnya</span>
                                                <i class="bi bi-chevron-down"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ($status === 'selesai'): ?>
                                    <span class="lp-status-badge lp-status-selesai" style="font-size:11px;">
                                        <i class="bi bi-check-lg"></i> Kunjungan Selesai
                                    </span>
                                <?php elseif ($status === 'berjalan'): ?>
                                    <span class="lp-status-badge lp-status-berjalan" style="font-size:11px;">
                                        <i class="bi bi-geo-alt-fill"></i> Sedang di Lokasi Toko
                                    </span>
                                <?php else: ?>
                                    <span class="lp-note-muted">
                                        <i class="bi bi-hourglass-split"></i> Menunggu kunjungan sales
                                    </span>
                                <?php endif; ?>
                            </div>

                            <!-- 5. Desktop Aksi -->
                            <div class="text-end lp-col-actions-desktop">
                                <span class="lp-col-kicker text-end">Aksi</span>
                                <div class="lp-actions-wrap">
                                    <button type="button" class="lp-action-btn lp-action-view detailBtn" data-bs-toggle="modal" data-bs-target="#detailModal" data-id="<?= $idT; ?>" data-kode="<?= $item['kode_transaksi']; ?>" title="Lihat Rincian & Lokasi GPS">
                                        <i class="bi bi-eye-fill"></i>
                                    </button>
                                    <button type="button" class="lp-action-btn lp-action-edit editVisitBtn" data-id="<?= $item['kode_transaksi']; ?>" data-sales="<?= $idT; ?>" title="Edit Laporan Kunjungan">
                                        <i class="bi bi-pencil-square"></i>
                                    </button>
                                    <button type="button" class="lp-action-btn lp-action-delete deleteVisitBtn" data-id="<?= $item['kode_transaksi']; ?>" data-sales="<?= $idT; ?>" data-status="<?= $status; ?>" data-cust="<?= htmlspecialchars($namaC); ?>" title="Hapus / Reset Kunjungan">
                                        <i class="bi bi-trash-fill"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php
            }
        } else {
        ?>
            <!-- Empty State -->
            <div class="card border-0 shadow-sm rounded-4 text-center py-5" style="background: #FFFFFF; border: 1.5px dashed #CBD5E1 !important;">
                <div class="card-body">
                    <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width: 60px; height: 60px; background: #EFF6FF; color: #2563EB;">
                        <i class="bi bi-calendar-x fs-2"></i>
                    </div>
                    <h5 class="fw-bold text-dark mb-1">Data Kunjungan Tidak Ditemukan</h5>
                    <p class="text-muted small mb-3">Tidak ada riwayat kunjungan yang sesuai dengan filter yang dipilih.</p>
                    <a href="laporan-kegiatan.php" class="lp-btn lp-btn-primary d-inline-flex">
                        <i class="bi bi-arrow-counterclockwise"></i> Reset Filter
                    </a>
                </div>
            </div>
        <?php } ?>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════ -->
<!-- MODAL: SYNC GOOGLE SHEETS                                                  -->
<!-- ═══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="syncSheetsModal" tabindex="-1" aria-labelledby="syncSheetsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 16px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
            <div class="modal-header border-bottom py-3 px-4">
                <div class="d-flex align-items-center gap-2">
                    <span class="d-flex align-items-center justify-content-center rounded-circle" style="width: 34px; height: 34px; background: #ecfdf5; color: #059669;">
                        <i class="bi bi-file-earmark-spreadsheet-fill fs-6"></i>
                    </span>
                    <h5 class="modal-title font-weight-bold text-dark fs-6 mb-0" id="syncSheetsModalLabel">
                        Sync ke Google Sheets
                    </h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="syncSheetsForm">
                <div class="modal-body py-3 px-4">
                    <div class="alert alert-info text-white text-xs border-0 mb-3" style="background: linear-gradient(135deg, #1d4ed8, #2563eb); border-radius: 12px; line-height: 1.5;">
                        <i class="bi bi-info-circle-fill me-1 text-sm"></i>
                        Pastikan Anda telah membagikan Spreadsheet target sebagai <strong>Editor</strong> ke email service account berikut:<br>
                        <code class="text-white bg-dark px-2 py-1 mt-2 d-inline-block rounded select-all" style="font-family: monospace; font-size: 11px;">sheets-sync@loewix-sales.iam.gserviceaccount.com</code>
                    </div>

                    <div class="form-group mb-3">
                        <label class="form-label text-xs font-weight-bold text-secondary text-uppercase mb-1">ID Spreadsheet atau URL</label>
                        <input type="text" name="spreadsheet_id" id="sheetIdInput" class="form-control border p-2 text-sm" 
                               placeholder="Masukkan ID / Link Google Sheets" 
                               value="19OV073XNHmo7zACGOpYPyEcmodIZmEv4wzFq7Fg_uoU" style="border-radius: 8px;" required>
                    </div>

                    <div class="form-group mb-3">
                        <label class="form-label text-xs font-weight-bold text-secondary text-uppercase mb-1">Nama Sheet (Tab)</label>
                        <input type="text" name="sheet_name" id="sheetNameInput" class="form-control border p-2 text-sm" 
                               placeholder="Contoh: Sheet1" value="Sheet1" style="border-radius: 8px;" required>
                    </div>

                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label text-xs font-weight-bold text-secondary text-uppercase mb-1">Periode Bulan</label>
                            <input type="text" id="displayBulanInput" class="form-control border p-2 text-xs bg-light" value="<?= htmlspecialchars($dateLabel); ?>" style="border-radius: 8px;" readonly disabled>
                            <input type="hidden" id="hiddenBulanInput" name="bulan" value="<?= htmlspecialchars($filterBulanDari); ?>">
                            <input type="hidden" id="hiddenBulanDariInput" name="bulan_dari" value="<?= htmlspecialchars($filterBulanDari); ?>">
                            <input type="hidden" id="hiddenBulanSampaiInput" name="bulan_sampai" value="<?= htmlspecialchars($filterBulanSampai); ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label text-xs font-weight-bold text-secondary text-uppercase mb-1">Tanggal</label>
                            <input type="text" id="displayTanggalInput" class="form-control border p-2 text-xs bg-light" value="<?= !empty($filterTanggal) ? date('d M Y', strtotime($filterTanggal)) : '-'; ?>" style="border-radius: 8px;" readonly disabled>
                            <input type="hidden" id="hiddenTanggalInput" name="tanggal" value="<?= $filterTanggal; ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label text-xs font-weight-bold text-secondary text-uppercase mb-1">Status Kegiatan</label>
                            <?php
                            $selectedStatusName = "Semua Status";
                            if ($filterStatus === 'selesai') $selectedStatusName = "Selesai";
                            elseif ($filterStatus === 'berjalan') $selectedStatusName = "Diproses";
                            elseif ($filterStatus === 'dijadwalkan') $selectedStatusName = "Dijadwalkan";
                            ?>
                            <input type="text" id="displayStatusInput" class="form-control border p-2 text-xs bg-light" value="<?= $selectedStatusName; ?>" style="border-radius: 8px;" readonly disabled>
                            <input type="hidden" id="hiddenStatusInput" name="status" value="<?= $filterStatus; ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label text-xs font-weight-bold text-secondary text-uppercase mb-1">Sales Agent</label>
                            <?php
                            $selectedSalesName = "Semua Sales";
                            if ($filterSales > 0) {
                                foreach ($salesOptions as $opt) {
                                    if ($opt['id'] == $filterSales) {
                                        $selectedSalesName = $opt['nama'];
                                        break;
                                    }
                                }
                            }
                            ?>
                            <input type="text" id="displaySalesInput" class="form-control border p-2 text-xs bg-light" value="<?= htmlspecialchars($selectedSalesName); ?>" style="border-radius: 8px;" readonly disabled>
                            <input type="hidden" id="hiddenSalesInput" name="id_sales" value="<?= $filterSales; ?>">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top py-3 px-4 bg-light">
                    <button type="button" class="btn btn-sm btn-link text-secondary mb-0" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-success mb-0 fw-bold px-3 py-2 rounded-2" id="btnDoSync" style="background: #059669;">
                        <span id="syncSpinner" class="spinner-border spinner-border-sm me-2 d-none" role="status" aria-hidden="true"></span>
                        Mulai Sync
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════════ -->
<!-- MODAL: EDIT LAPORAN KUNJUNGAN                                              -->
<!-- ═══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="editVisitModal" tabindex="-1" aria-labelledby="editVisitModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="border-radius: 16px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
            <div class="modal-header border-bottom py-3 px-4">
                <div class="d-flex align-items-center gap-2">
                    <span class="d-flex align-items-center justify-content-center rounded-circle" style="width: 34px; height: 34px; background: #eff6ff; color: #2563eb;">
                        <i class="bi bi-pencil-square fs-6"></i>
                    </span>
                    <h5 class="modal-title font-weight-bold text-dark fs-6 mb-0" id="editVisitModalLabel">
                        Edit Laporan Kunjungan
                    </h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="editVisitForm">
                <input type="hidden" name="kegiatan_id" id="edit_kegiatan_id">
                <input type="hidden" name="sales_id" id="edit_sales_id">
                <input type="hidden" name="status_kegiatan" id="edit_status_kegiatan">
                
                <div class="modal-body py-3 px-4">
                    <div class="row">
                        <!-- Customer & Sales (Readonly) -->
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-xs font-weight-bold text-secondary text-uppercase mb-1">Customer</label>
                            <input type="text" id="edit_customer_name" class="form-control border p-2 text-sm bg-light" readonly disabled style="border-radius: 8px;">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-xs font-weight-bold text-secondary text-uppercase mb-1">Sales Agent</label>
                            <input type="text" id="edit_sales_name" class="form-control border p-2 text-sm bg-light" readonly disabled style="border-radius: 8px;">
                        </div>
                    </div>
                    
                    <div class="row">
                        <!-- Jadwal Kunjungan (Editable) -->
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-xs font-weight-bold text-secondary text-uppercase mb-1">Jadwal Kunjungan</label>
                            <input type="datetime-local" name="jadwal" id="edit_jadwal" class="form-control border p-2 text-sm" style="border-radius: 8px;" required>
                        </div>
                        <!-- Tipe Prospek -->
                        <div class="col-md-6 mb-3 execution-field">
                            <label class="form-label text-xs font-weight-bold text-secondary text-uppercase mb-1">Tipe Prospek</label>
                            <select name="tipe_prospek" id="edit_tipe_prospek" class="form-select border p-2 text-sm" style="border-radius: 8px;">
                                <option value="Biasa">Biasa</option>
                                <option value="Peluang">Peluang</option>
                                <option value="Rumit">Rumit</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="row execution-field">
                        <!-- Clock In (Editable) -->
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-xs font-weight-bold text-secondary text-uppercase mb-1">Waktu Mulai (Clock In)</label>
                            <input type="datetime-local" name="ci_at" id="edit_ci_at" class="form-control border p-2 text-sm" style="border-radius: 8px;">
                        </div>
                        <!-- Clock Out (Editable) -->
                        <div class="col-md-6 mb-3">
                            <label class="form-label text-xs font-weight-bold text-secondary text-uppercase mb-1">Waktu Selesai (Clock Out)</label>
                            <input type="datetime-local" name="co_at" id="edit_co_at" class="form-control border p-2 text-sm" style="border-radius: 8px;">
                        </div>
                    </div>

                    <div class="row execution-field">
                        <!-- No Invoice (Editable) -->
                        <div class="col-md-12 mb-3">
                            <label class="form-label text-xs font-weight-bold text-secondary text-uppercase mb-1">Nomor Invoice</label>
                            <input type="text" name="no_invoice" id="edit_no_invoice" class="form-control border p-2 text-sm" style="border-radius: 8px;" placeholder="Contoh: INV.12345">
                        </div>
                    </div>
                    
                    <!-- Hasil Kunjungan (Editable) -->
                    <div class="mb-3 execution-field">
                        <label class="form-label text-xs font-weight-bold text-secondary text-uppercase mb-1">Hasil Kunjungan / Keterangan</label>
                        <textarea name="keterangan" id="edit_keterangan" rows="2" class="form-control border p-2 text-sm" style="border-radius: 8px;" placeholder="Hasil kunjungan..."></textarea>
                    </div>
                    
                    <!-- Catatan Tambahan (Editable) -->
                    <div class="mb-3 execution-field">
                        <label class="form-label text-xs font-weight-bold text-secondary text-uppercase mb-1">Catatan Tambahan</label>
                        <textarea name="catatan_visit" id="edit_catatan_visit" rows="2" class="form-control border p-2 text-sm" style="border-radius: 8px;" placeholder="Catatan tambahan..."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top py-3 px-4 bg-light">
                    <button type="button" class="btn btn-sm btn-link text-secondary mb-0" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-primary mb-0 fw-bold px-3 py-2 rounded-2" style="background: #2563eb;">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // ── Live Instant Search Customer + Jumlah Visit Filter (Pure Vanilla JS) ──
    const searchInput = document.getElementById('liveSearchCustomerInput');
    const visitFreqSelect = document.getElementById('liveVisitFreqSelect');
    const clearBtn = document.getElementById('clearLiveSearch');
    const cards = document.querySelectorAll('.lp-cust-card');
    const listContainer = document.getElementById('customerListContainer');
    const hadServerQuery = <?= json_encode($filterSearch !== ''); ?>;

    // Buat pesan kosong dinamis untuk live search
    let liveEmptyEl = document.getElementById('liveSearchEmptyState');
    if (!liveEmptyEl && listContainer) {
        liveEmptyEl = document.createElement('div');
        liveEmptyEl.id = 'liveSearchEmptyState';
        liveEmptyEl.className = 'card border-0 shadow-sm rounded-4 text-center py-4 d-none';
        liveEmptyEl.style.cssText = 'background:#ffffff; border:2px dashed #cbd5e1 !important;';
        liveEmptyEl.innerHTML = '<div class="card-body"><i class="bi bi-search text-primary fs-2 d-block mb-2"></i><h6 class="fw-bold text-dark mb-1">Toko Tidak Ditemukan di Periode Ini</h6><p class="text-muted small mb-0">Coba kata kunci atau jumlah visit lain, atau ubah filter bulan/tanggal di atas.</p></div>';
        listContainer.appendChild(liveEmptyEl);
    }

    function matchesVisitFreq(count, rule) {
        if (!rule) return true;
        if (rule === '1') return count === 1;
        if (rule === '2') return count === 2;
        if (rule === '3') return count === 3;
        if (rule === '2plus') return count >= 2;
        if (rule === '3plus') return count >= 3;
        if (rule === '5plus') return count >= 5;
        return true;
    }

    function applyLiveFilter() {
        const query = searchInput ? searchInput.value.toLowerCase().trim() : '';
        const freqRule = visitFreqSelect ? visitFreqSelect.value : '';
        if (clearBtn) {
            clearBtn.classList.toggle('d-none', query.length === 0);
        }
        let visibleCount = 0;
        cards.forEach(card => {
            const name = card.getAttribute('data-customer-name') || '';
            const addr = card.getAttribute('data-customer-address') || '';
            const visitCount = parseInt(card.getAttribute('data-visit-count') || '1', 10);
            const fullText = (card.textContent || '').toLowerCase();
            const textMatch = (query === '' || name.includes(query) || addr.includes(query) || fullText.includes(query));
            const freqMatch = matchesVisitFreq(visitCount, freqRule);
            if (textMatch && freqMatch) {
                card.style.display = '';
                visibleCount++;
            } else {
                card.style.display = 'none';
            }
        });
        const liveCountEl = document.getElementById('liveVisibleCount');
        if (liveCountEl) {
            liveCountEl.textContent = visibleCount.toLocaleString('id-ID');
        }
        if (liveEmptyEl && cards.length > 0) {
            liveEmptyEl.classList.toggle('d-none', visibleCount > 0);
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', applyLiveFilter);

        if (clearBtn) {
            clearBtn.addEventListener('click', function() {
                searchInput.value = '';
                if (hadServerQuery) {
                    const url = new URL(window.location.href);
                    url.searchParams.delete('q');
                    url.searchParams.delete('search');
                    window.location.href = url.toString();
                    return;
                }
                applyLiveFilter();
                searchInput.focus();
            });
        }
    }
    if (visitFreqSelect) {
        visitFreqSelect.addEventListener('change', applyLiveFilter);
    }

    // ── Preset Rentang Bulan Cepat (Bulan Ini / 3 Bln / 6 Bln / Semua) ──
    const filterForm = document.getElementById('lpFilterForm');
    const bulanDariInput = document.getElementById('filterBulanDari');
    const bulanSampaiInput = document.getElementById('filterBulanSampai');
    const tanggalInput = document.getElementById('filterTanggalInput');
    document.querySelectorAll('.lp-preset-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            if (bulanDariInput) bulanDariInput.value = this.getAttribute('data-preset-from') || '';
            if (bulanSampaiInput) bulanSampaiInput.value = this.getAttribute('data-preset-to') || '';
            if (tanggalInput) tanggalInput.value = '';
            if (filterForm) filterForm.submit();
        });
    });

    // Jika user mengubah salah satu input bulan, bersihkan tanggal spesifik agar rentang bulan langsung berlaku
    if (bulanDariInput) {
        bulanDariInput.addEventListener('change', function() {
            if (tanggalInput && tanggalInput.value) tanggalInput.value = '';
        });
    }
    if (bulanSampaiInput) {
        bulanSampaiInput.addEventListener('change', function() {
            if (tanggalInput && tanggalInput.value) tanggalInput.value = '';
        });
    }

    // ── Expand / Collapse Catatan Visit Panjang ──
    document.addEventListener('click', function(e) {
        const toggleBtn = e.target.closest('.lp-note-toggle');
        if (!toggleBtn) return;
        const box = toggleBtn.closest('.lp-note-box');
        const noteText = box ? box.querySelector('.lp-note-text') : null;
        if (!noteText) return;
        const isExpanded = toggleBtn.getAttribute('data-expanded') === 'true';
        if (isExpanded) {
            noteText.classList.add('is-clamped');
            toggleBtn.setAttribute('data-expanded', 'false');
            toggleBtn.innerHTML = '<span>Lihat selengkapnya</span> <i class="bi bi-chevron-down"></i>';
        } else {
            noteText.classList.remove('is-clamped');
            toggleBtn.setAttribute('data-expanded', 'true');
            toggleBtn.innerHTML = '<span>Sembunyikan</span> <i class="bi bi-chevron-up"></i>';
        }
    });

    // Inisialisasi fitur berbasis jQuery setelah seluruh script (termasuk js-include.php) selesai dimuat
    const $ = window.jQuery;
    if (!$) return;

    // ── Draggable Modals ──
    function makeModalDraggable(modalId) {
        const modal = document.getElementById(modalId);
        if (!modal) return;
        const dialog = modal.querySelector('.modal-dialog');
        const header = modal.querySelector('.modal-header');
        if (!dialog || !header) return;
        
        header.style.cursor = 'move';
        let isDragging = false;
        let startX, startY;
        let modalLeft = 0, modalTop = 0;
        
        modal.addEventListener('show.bs.modal', () => {
            dialog.style.left = '0px';
            dialog.style.top = '0px';
            modalLeft = 0;
            modalTop = 0;
        });
        
        header.addEventListener('mousedown', (e) => {
            if (e.target.closest('.btn-close') || e.target.closest('button')) return;
            isDragging = true;
            startX = e.clientX - modalLeft;
            startY = e.clientY - modalTop;
            document.addEventListener('mousemove', onMouseMove);
            document.addEventListener('mouseup', onMouseUp);
            document.body.style.userSelect = 'none';
            dialog.style.transition = 'none';
        });
        
        function onMouseMove(e) {
            if (!isDragging) return;
            modalLeft = e.clientX - startX;
            modalTop = e.clientY - startY;
            dialog.style.left = modalLeft + 'px';
            dialog.style.top = modalTop + 'px';
        }
        
        function onMouseUp() {
            isDragging = false;
            document.removeEventListener('mousemove', onMouseMove);
            document.removeEventListener('mouseup', onMouseUp);
            document.body.style.userSelect = '';
            dialog.style.transition = '';
        }
    }

    makeModalDraggable('syncSheetsModal');
    makeModalDraggable('editVisitModal');
    makeModalDraggable('detailModal');

    // ── Sync Google Sheets Modal Setup ──
    $("#syncSheetsModal").on('show.bs.modal', function() {
        const topSalesSelect = $('select[name="id_sales"]');
        const topStatusSelect = $('select[name="status"]');
        const topBulanDariInput = $('input[name="bulan_dari"]');
        const topBulanSampaiInput = $('input[name="bulan_sampai"]');
        const topTanggalInput = $('input[name="tanggal"]');
        
        const selectedSalesId = topSalesSelect.val() || '0';
        const selectedSalesName = topSalesSelect.find('option:selected').text().trim() || 'Semua Sales';
        const selectedStatus = topStatusSelect.val() || '';
        const selectedStatusName = topStatusSelect.find('option:selected').text().trim() || 'Semua Status';
        const selectedBulanDari = topBulanDariInput.val() || '';
        const selectedBulanSampai = topBulanSampaiInput.val() || '';
        const selectedTanggal = topTanggalInput.val() || '';
        
        let periodeText = 'Semua Periode';
        if (selectedBulanDari && selectedBulanSampai) {
            periodeText = (selectedBulanDari === selectedBulanSampai) ? selectedBulanDari : (selectedBulanDari + ' s/d ' + selectedBulanSampai);
        } else if (selectedBulanDari) {
            periodeText = 'Mulai ' + selectedBulanDari;
        } else if (selectedBulanSampai) {
            periodeText = 's/d ' + selectedBulanSampai;
        }
        
        $("#displaySalesInput").val(selectedSalesName);
        $("#hiddenSalesInput").val(selectedSalesId);
        $("#displayStatusInput").val(selectedStatusName);
        $("#hiddenStatusInput").val(selectedStatus);
        $("#displayBulanInput").val(periodeText);
        $("#hiddenBulanInput").val(selectedBulanDari);
        $("#hiddenBulanDariInput").val(selectedBulanDari);
        $("#hiddenBulanSampaiInput").val(selectedBulanSampai);
        $("#hiddenTanggalInput").val(selectedTanggal);
    });

    $("#syncSheetsForm").on('submit', function(e) {
        e.preventDefault();
        const btn = $("#btnDoSync");
        const spinner = $("#syncSpinner");
        btn.prop('disabled', true);
        spinner.removeClass('d-none');
        
        $.ajax({
            url: "proses-sync-sheets.php",
            type: "POST",
            data: $(this).serialize(),
            dataType: "json",
            success: function(response) {
                btn.prop('disabled', false);
                spinner.addClass('d-none');
                if (response.status === 'success') {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire('Berhasil', response.message, 'success');
                    } else {
                        alert(response.message);
                    }
                    $("#syncSheetsModal").modal('hide');
                } else {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire('Gagal', response.message, 'error');
                    } else {
                        alert("Gagal: " + response.message);
                    }
                }
            },
            error: function(xhr, status, error) {
                btn.prop('disabled', false);
                spinner.addClass('d-none');
                let errMsg = error;
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    errMsg = xhr.responseJSON.message;
                }
                if (typeof Swal !== 'undefined') {
                    Swal.fire('Error', 'Terjadi kesalahan: ' + errMsg, 'error');
                } else {
                    alert("Terjadi kesalahan: " + errMsg);
                }
            }
        });
    });

    // ── Edit Visit Action ──
    $(".editVisitBtn").click(function() {
        const kegiatanId = $(this).data("id");
        const salesId = $(this).data("sales");
        
        $.ajax({
            url: "get_visit_details.php",
            type: "GET",
            data: { kegiatan_id: kegiatanId, sales_id: salesId },
            dataType: "json",
            success: function(res) {
                if (res.status === 'success') {
                    const d = res.data;
                    $("#edit_kegiatan_id").val(d.kegiatan_id);
                    $("#edit_sales_id").val(d.sales_id);
                    $("#edit_status_kegiatan").val(d.status_kegiatan);
                    $("#edit_customer_name").val(d.nama_cust);
                    $("#edit_sales_name").val(d.nama_sales);
                    $("#edit_jadwal").val(d.jadwal);
                    
                    if (d.status_kegiatan === 'selesai' || d.status_kegiatan === 'berjalan' || d.status_kegiatan === 'proses') {
                        $(".execution-field").show();
                        $("#edit_ci_at").val(d.ci_at);
                        $("#edit_co_at").val(d.co_at);
                        $("#edit_tipe_prospek").val(d.tipe_prospek);
                        $("#edit_no_invoice").val(d.no_invoice);
                        $("#edit_keterangan").val(d.keterangan);
                        $("#edit_catatan_visit").val(d.catatan_visit);
                    } else {
                        $(".execution-field").hide();
                    }
                    
                    const editModal = new bootstrap.Modal(document.getElementById('editVisitModal'));
                    editModal.show();
                } else {
                    alert("Gagal mengambil data rincian: " + res.message);
                }
            },
            error: function() {
                alert("Terjadi kesalahan saat memuat rincian kunjungan.");
            }
        });
    });

    $("#editVisitForm").submit(function(e) {
        e.preventDefault();
        $.ajax({
            url: "proses-edit-kunjungan.php",
            type: "POST",
            data: $(this).serialize(),
            dataType: "json",
            success: function(res) {
                if (res.status === 'success') {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire('Berhasil', res.message, 'success').then(() => location.reload());
                    } else {
                        alert(res.message);
                        location.reload();
                    }
                } else {
                    alert("Gagal: " + res.message);
                }
            },
            error: function() {
                alert("Terjadi kesalahan saat menyimpan perubahan.");
            }
        });
    });

    // ── Delete / Reset Visit Action ──
    $(".deleteVisitBtn").click(function() {
        const kegiatanId = $(this).data("id");
        const salesId = $(this).data("sales");
        const status = $(this).data("status");
        const custName = $(this).data("cust");
        
        let confirmText = (status === 'selesai' || status === 'berjalan')
            ? `Hapus laporan kunjungan "${custName}"? Tindakan ini akan mengembalikan status menjadi "Dijadwalkan".`
            : `Hapus jadwal kunjungan ke "${custName}" secara permanen?`;
        
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                title: 'Konfirmasi Hapus',
                text: confirmText,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#EF4444',
                cancelButtonColor: '#64748B',
                confirmButtonText: 'Ya, Lanjutkan',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) {
                    executeDeleteVisit(kegiatanId, salesId, status);
                }
            });
        } else {
            if (confirm(confirmText)) {
                executeDeleteVisit(kegiatanId, salesId, status);
            }
        }
    });

    function executeDeleteVisit(kegiatanId, salesId, status) {
        $.ajax({
            url: "proses-hapus-kunjungan.php",
            type: "POST",
            data: { kegiatan_id: kegiatanId, sales_id: salesId, status_kegiatan: status },
            dataType: "json",
            success: function(res) {
                if (res.status === 'success') {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire('Berhasil', res.message, 'success').then(() => location.reload());
                    } else {
                        alert(res.message);
                        location.reload();
                    }
                } else {
                    alert("Gagal: " + res.message);
                }
            },
            error: function() {
                alert("Terjadi kesalahan saat memproses penghapusan.");
            }
        });
    }
});
</script>