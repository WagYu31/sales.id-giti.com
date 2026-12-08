<?php
$page_title = 'Daftar Customer & Forum Q&A Sales';
require_once 'includes/db.php';
require_once 'includes/lead_source_helper.php';
loewix_ensure_sumber_leads_column($conn);
require_once 'includes/header.php';

// --- 1. FETCH Q&A DATA FOR FORUM SECTION ---
$sql_qa = "
    SELECT 
        q.id as question_id, q.title, q.body as question_body, q.created_at as question_created_at,
        qs.nama_lengkap as question_author, qs.id as question_author_id,
        a.id as answer_id, a.body as answer_body, a.created_at as answer_created_at,
        ans.nama_lengkap as answer_author, ans.id as answer_author_id
    FROM qa_questions q
    JOIN sales qs ON q.sales_id = qs.id
    LEFT JOIN qa_answers a ON q.id = a.question_id AND a.deleted_at IS NULL
    LEFT JOIN sales ans ON a.sales_id = ans.id
    WHERE q.deleted_at IS NULL
    ORDER BY q.created_at DESC, a.created_at ASC
";
$result_qa = $conn->query($sql_qa);
$questions = [];
if ($result_qa) {
    while ($row = $result_qa->fetch_assoc()) {
        $qid = $row['question_id'];
        if (!isset($questions[$qid])) {
            $questions[$qid] = [
                'id' => $row['question_id'],
                'title' => $row['title'],
                'body' => $row['question_body'],
                'author' => $row['question_author'],
                'author_id' => $row['question_author_id'],
                'created_at' => $row['question_created_at'],
                'answers' => []
            ];
        }
        if ($row['answer_id']) {
            $questions[$qid]['answers'][] = [
                'id' => $row['answer_id'],
                'body' => $row['answer_body'],
                'author' => $row['answer_author'],
                'author_id' => $row['answer_author_id'],
                'created_at' => $row['answer_created_at']
            ];
        }
    }
}

// --- 2. FETCH CUSTOMER DATA FOR DAFTAR CUSTOMER SECTION ---
$filter_kota = trim($_GET['filter_kota'] ?? '');
$filter_kategori = trim($_GET['filter_kategori'] ?? '');
$filter_sumber = trim($_GET['filter_sumber'] ?? '');
$filter_aktif = trim($_GET['filter_aktif'] ?? '');
$filter_sales = intval($_GET['filter_sales'] ?? 0);
$filter_fu = trim($_GET['filter_fu'] ?? '');
$search_keyword = trim($_GET['search'] ?? '');

$limit = isset($_GET['limit']) && is_numeric($_GET['limit']) ? (int)$_GET['limit'] : 25;
if ($limit <= 0) $limit = 25;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page <= 0) $page = 1;

$sql_where_conditions = ["c.deleted_at IS NULL"];
$params = [];
$types = '';

$active_sales_id = 0;
if (isset($_SESSION['role']) && $_SESSION['role'] == 'sales') {
    $active_sales_id = (int)$_SESSION['user_id'];
    $sql_where_conditions[] = "c.sales_id = ?";
    $params[] = $active_sales_id;
    $types .= 'i';
} elseif ($filter_sales > 0) {
    $active_sales_id = $filter_sales;
    $sql_where_conditions[] = "c.sales_id = ?";
    $params[] = $active_sales_id;
    $types .= 'i';
}

if (!empty($filter_kota)) {
    $sql_where_conditions[] = "c.id IN (SELECT customer_id FROM customer_addresses WHERE deleted_at IS NULL AND kota LIKE ?)";
    $params[] = "%" . $filter_kota . "%";
    $types .= 's';
}

if (!empty($filter_kategori)) {
    $sql_where_conditions[] = "c.kategori = ?";
    $params[] = $filter_kategori;
    $types .= 's';
}

if ($filter_sumber === '__EMPTY__') {
    $sql_where_conditions[] = "(c.sumber_leads IS NULL OR TRIM(c.sumber_leads) = '')";
} elseif (!empty($filter_sumber)) {
    $sql_where_conditions[] = "c.sumber_leads = ?";
    $params[] = $filter_sumber;
    $types .= 's';
}

if ($filter_aktif === 'aktif') {
    $sql_where_conditions[] = "(c.tidak_aktif IS NULL OR c.tidak_aktif != 'Y')";
} elseif ($filter_aktif === 'nonaktif') {
    $sql_where_conditions[] = "c.tidak_aktif = 'Y'";
}

if ($filter_fu === 'sudah') {
    if ($active_sales_id > 0) {
        $sql_where_conditions[] = "c.id IN (SELECT DISTINCT customer_id FROM follow_ups WHERE sales_id = ? AND deleted_at IS NULL)";
        $params[] = $active_sales_id;
        $types .= 'i';
    } else {
        $sql_where_conditions[] = "c.id IN (SELECT DISTINCT customer_id FROM follow_ups WHERE deleted_at IS NULL)";
    }
} elseif ($filter_fu === 'belum') {
    if ($active_sales_id > 0) {
        $sql_where_conditions[] = "c.id NOT IN (SELECT DISTINCT customer_id FROM follow_ups WHERE sales_id = ? AND deleted_at IS NULL)";
        $params[] = $active_sales_id;
        $types .= 'i';
    } else {
        $sql_where_conditions[] = "c.id NOT IN (SELECT DISTINCT customer_id FROM follow_ups WHERE deleted_at IS NULL)";
    }
}

if (!empty($search_keyword)) {
    // Normalisasi keyword: hilangkan tanda hubung & tanda baca berlebih untuk pencarian multi-kata yang fleksibel
    $clean_kw = trim(preg_replace('/[\-_,]+/u', ' ', $search_keyword));
    $words = array_values(array_filter(explode(' ', $clean_kw), function($w) { 
        return mb_strlen(trim($w)) >= 2; 
    }));
    
    if (count($words) > 1) {
        $word_conditions = [];
        foreach ($words as $word) {
            $word_like = '%' . $word . '%';
            $word_conditions[] = "(
                c.nama_toko LIKE ? 
                OR c.sumber_leads LIKE ?
                OR c.id IN (SELECT customer_id FROM customer_pics WHERE deleted_at IS NULL AND (nama_pic LIKE ? OR tlp_pic LIKE ?))
                OR c.id IN (SELECT customer_id FROM customer_addresses WHERE deleted_at IS NULL AND (alamat LIKE ? OR kota LIKE ?))
            )";
            array_push($params, $word_like, $word_like, $word_like, $word_like, $word_like, $word_like);
            $types .= 'ssssss';
        }
        $sql_where_conditions[] = "(" . implode(' AND ', $word_conditions) . ")";
    } else {
        $like_kw = '%' . $search_keyword . '%';
        $sql_where_conditions[] = "(
            c.nama_toko LIKE ? 
            OR c.sumber_leads LIKE ?
            OR c.id IN (SELECT customer_id FROM customer_pics WHERE deleted_at IS NULL AND (nama_pic LIKE ? OR tlp_pic LIKE ?))
            OR c.id IN (SELECT customer_id FROM customer_addresses WHERE deleted_at IS NULL AND (alamat LIKE ? OR kota LIKE ?))
        )";
        array_push($params, $like_kw, $like_kw, $like_kw, $like_kw, $like_kw, $like_kw);
        $types .= 'ssssss';
    }
}

$where_clause = "WHERE " . implode(' AND ', $sql_where_conditions);

// Get total record count
$count_sql = "SELECT COUNT(*) as total FROM customers c {$where_clause}";
$count_stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_records = $count_stmt->get_result()->fetch_assoc()['total'] ?? 0;
$count_stmt->close();

$total_pages = ceil($total_records / $limit);
$page = max(1, min($page, max(1, $total_pages)));
$offset = ($page - 1) * $limit;

// Fetch paginated customer records
$sql = "
    SELECT 
        c.id, c.tgl_input, c.nama_toko, c.deal, c.tidak_aktif, c.kandidat, c.sales_id, c.kategori, c.sumber_leads,
        COALESCE(s.nama_lengkap, (SELECT s2.nama_lengkap FROM follow_ups fu2 JOIN sales s2 ON fu2.sales_id = s2.id WHERE fu2.customer_id = c.id AND fu2.deleted_at IS NULL ORDER BY fu2.id DESC LIMIT 1)) AS nama_sales,
        (SELECT GROUP_CONCAT(DISTINCT cp.nama_pic ORDER BY cp.id SEPARATOR '||') FROM customer_pics cp WHERE cp.customer_id = c.id AND cp.deleted_at IS NULL) AS all_pics,
        (SELECT GROUP_CONCAT(DISTINCT cp.tlp_pic ORDER BY cp.id SEPARATOR '||') FROM customer_pics cp WHERE cp.customer_id = c.id AND cp.deleted_at IS NULL) AS all_phones,
        (SELECT GROUP_CONCAT(DISTINCT ca.kota ORDER BY ca.id SEPARATOR ', ') FROM customer_addresses ca WHERE ca.customer_id = c.id AND ca.deleted_at IS NULL) AS all_cities,
        (SELECT ca.link_google_map FROM customer_addresses ca WHERE ca.customer_id = c.id AND ca.deleted_at IS NULL AND ca.link_google_map IS NOT NULL AND ca.link_google_map != '' LIMIT 1) AS primary_map_link,
        (SELECT COUNT(*) FROM follow_ups fu WHERE fu.customer_id = c.id AND fu.sales_id = c.sales_id AND fu.deleted_at IS NULL) AS fu_count,
        (SELECT COUNT(*) FROM follow_ups fu WHERE fu.customer_id = c.id AND fu.deleted_at IS NULL) AS total_fu_all_time
    FROM 
        customers c
    LEFT JOIN 
        sales s ON c.sales_id = s.id
    {$where_clause}
    ORDER BY 
        c.id DESC
    LIMIT ?, ?
";

$main_params = $params;
$main_types = $types;
$main_params[] = $offset;
$main_params[] = $limit;
$main_types .= 'ii';

$stmt = $conn->prepare($sql);
if (!empty($main_params)) {
    $stmt->bind_param($main_types, ...$main_params);
}
$stmt->execute();
$result = $stmt->get_result();

$customers = [];
if ($result && $result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $customers[] = $row;
    }
}

// Fetch list of distinct cities
$cities = [];
if (!isset($_SESSION['cities_cache']) || isset($_GET['refresh_filter'])) {
    $r_city = $conn->query("SELECT DISTINCT TRIM(kota) AS nama_kota FROM customer_addresses WHERE deleted_at IS NULL AND kota IS NOT NULL AND TRIM(kota) != '' ORDER BY TRIM(kota) ASC");
    if ($r_city) {
        while($row = $r_city->fetch_assoc()) {
            $cities[] = $row['nama_kota'];
        }
    }
    $_SESSION['cities_cache'] = $cities;
} else {
    $cities = $_SESSION['cities_cache'];
}

// Fetch list of distinct categories
$categories = [];
if (!isset($_SESSION['categories_cache']) || isset($_GET['refresh_filter'])) {
    $r_cat = $conn->query("SELECT DISTINCT TRIM(kategori) AS nama_kategori FROM customers WHERE deleted_at IS NULL AND kategori IS NOT NULL AND TRIM(kategori) != '' ORDER BY TRIM(kategori) ASC");
    if ($r_cat) {
        while($row = $r_cat->fetch_assoc()) {
            $categories[] = $row['nama_kategori'];
        }
    }
    $_SESSION['categories_cache'] = $categories;
} else {
    $categories = $_SESSION['categories_cache'];
}

// Fetch distinct custom sumber_leads from database (merged with presets for filter dropdown)
$lead_source_groups = loewix_lead_source_groups();
$lead_source_presets = loewix_lead_source_flat();
$custom_sumber_list = [];
$r_src = @$conn->query("SELECT DISTINCT TRIM(sumber_leads) AS src FROM customers WHERE deleted_at IS NULL AND sumber_leads IS NOT NULL AND TRIM(sumber_leads) != '' ORDER BY TRIM(sumber_leads) ASC");
if ($r_src) {
    while ($row = $r_src->fetch_assoc()) {
        $val = $row['src'];
        if (!in_array($val, $lead_source_presets, true)) {
            $custom_sumber_list[] = $val;
        }
    }
}

// Fetch list of sales for filter
$all_sales = [];
if ($_SESSION['role'] !== 'sales') {
    $r_sales = $conn->query("SELECT id, nama_lengkap FROM sales WHERE role = 'sales' AND deleted_at IS NULL ORDER BY nama_lengkap ASC");
    if ($r_sales) {
        while($row = $r_sales->fetch_assoc()) {
            $all_sales[] = $row;
        }
    }
}

// --- 3. FETCH METRICS FOR KPI STATS CARDS ---
$stats_where = ["c.deleted_at IS NULL"];
$stats_params = [];
$stats_types = '';

if (isset($_SESSION['role']) && $_SESSION['role'] == 'sales') {
    $stats_where[] = "c.sales_id = ?";
    $stats_params[] = (int)$_SESSION['user_id'];
    $stats_types .= 'i';
} elseif ($filter_sales > 0) {
    $stats_where[] = "c.sales_id = ?";
    $stats_params[] = $filter_sales;
    $stats_types .= 'i';
}

$stats_where_sql = implode(' AND ', $stats_where);

if ($active_sales_id > 0) {
    $stats_query = "
        SELECT 
            COUNT(*) as total_customers,
            SUM(CASE WHEN c.id IN (SELECT DISTINCT fu_sub.customer_id FROM follow_ups fu_sub WHERE fu_sub.sales_id = ? AND fu_sub.deleted_at IS NULL) THEN 1 ELSE 0 END) as count_sudah_fu,
            SUM(CASE WHEN c.id NOT IN (SELECT DISTINCT fu_sub.customer_id FROM follow_ups fu_sub WHERE fu_sub.sales_id = ? AND fu_sub.deleted_at IS NULL) THEN 1 ELSE 0 END) as count_belum_fu,
            SUM(CASE WHEN c.kandidat = 'Y' THEN 1 ELSE 0 END) as count_kandidat,
            SUM(CASE WHEN c.deal = 'Y' THEN 1 ELSE 0 END) as count_deal,
            SUM(CASE WHEN c.tidak_aktif = 'Y' THEN 1 ELSE 0 END) as count_nonaktif
        FROM customers c
        WHERE {$stats_where_sql}
    ";
    $stats_fu_params = array_merge([$active_sales_id, $active_sales_id], $stats_params);
    $stats_fu_types  = 'ii' . $stats_types;
} else {
    $stats_query = "
        SELECT 
            COUNT(*) as total_customers,
            SUM(CASE WHEN c.id IN (SELECT DISTINCT fu_sub.customer_id FROM follow_ups fu_sub WHERE fu_sub.deleted_at IS NULL) THEN 1 ELSE 0 END) as count_sudah_fu,
            SUM(CASE WHEN c.id NOT IN (SELECT DISTINCT fu_sub.customer_id FROM follow_ups fu_sub WHERE fu_sub.deleted_at IS NULL) THEN 1 ELSE 0 END) as count_belum_fu,
            SUM(CASE WHEN c.kandidat = 'Y' THEN 1 ELSE 0 END) as count_kandidat,
            SUM(CASE WHEN c.deal = 'Y' THEN 1 ELSE 0 END) as count_deal,
            SUM(CASE WHEN c.tidak_aktif = 'Y' THEN 1 ELSE 0 END) as count_nonaktif
        FROM customers c
        WHERE {$stats_where_sql}
    ";
    $stats_fu_params = $stats_params;
    $stats_fu_types  = $stats_types;
}

$stmt_stats = $conn->prepare($stats_query);
if (!empty($stats_fu_params)) {
    $stmt_stats->bind_param($stats_fu_types, ...$stats_fu_params);
}
$stmt_stats->execute();
$stats_row = $stmt_stats->get_result()->fetch_assoc();
$stmt_stats->close();

$stat_total    = (int)($stats_row['total_customers'] ?? 0);
$stat_sudah_fu = (int)($stats_row['count_sudah_fu'] ?? 0);
$stat_belum_fu = (int)($stats_row['count_belum_fu'] ?? 0);
$stat_kandidat = (int)($stats_row['count_kandidat'] ?? 0);
$stat_deal     = (int)($stats_row['count_deal'] ?? 0);
$stat_nonaktif = (int)($stats_row['count_nonaktif'] ?? 0);

// Hitung Total Kali Aktivitas FU (Berapa kali interaksi chat/telepon dilakukan)
$stat_total_aktivitas = 0;
if ($active_sales_id > 0) {
    $stmt_act = $conn->prepare("
        SELECT COUNT(fu.id) AS total_fu
        FROM follow_ups fu
        WHERE fu.sales_id = ? AND fu.deleted_at IS NULL
    ");
    $stmt_act->bind_param("i", $active_sales_id);
    $stmt_act->execute();
    $stat_total_aktivitas = (int)($stmt_act->get_result()->fetch_assoc()['total_fu'] ?? 0);
    $stmt_act->close();
} else {
    $res_all_act = $conn->query("SELECT COUNT(*) AS total_fu FROM follow_ups WHERE deleted_at IS NULL");
    $stat_total_aktivitas = (int)($res_all_act->fetch_assoc()['total_fu'] ?? 0);
}
?>

<style>
/* =========================================================
   TASTE-SKILL DESIGN SYSTEM — SALES WORKSPACE & CRM
   (Linear / Raycast / Stripe Grade Interface)
   ========================================================= */

:root {
    --taste-bg: #F8FAFC;
    --taste-card: #FFFFFF;
    --taste-border: #E2E8F0;
    --taste-border-focus: #3B82F6;
    --taste-text-main: #0F172A;
    --taste-text-muted: #64748B;
    --taste-text-sub: #94A3B8;
    --taste-primary: #0F172A;
    --taste-primary-hover: #1E293B;
    --taste-accent: #2563EB;
    --taste-emerald: #10B981;
    --taste-amber: #F59E0B;
    --taste-purple: #8B5CF6;
}

/* Page Container Header */
.taste-header {
    background: #FFFFFF;
    border: 1px solid var(--taste-border);
    border-radius: 16px;
    padding: 24px 28px;
    margin-bottom: 20px;
    box-shadow: 0 1px 3px 0 rgba(15, 23, 42, 0.04), 0 1px 2px -1px rgba(15, 23, 42, 0.04);
}
.taste-breadcrumb {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    font-weight: 700;
    color: var(--taste-text-muted);
    text-transform: uppercase;
    letter-spacing: 0.06em;
    margin-bottom: 8px;
}
.taste-breadcrumb .pulse-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: #EFF6FF;
    color: #2563EB;
    border: 1px solid #DBEAFE;
    padding: 2px 8px;
    border-radius: 50px;
    font-size: 11px;
    font-weight: 800;
}
.taste-breadcrumb .pulse-badge .dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #2563EB;
    box-shadow: 0 0 6px rgba(37, 99, 235, 0.6);
    animation: taste-pulse 2s infinite ease-in-out;
}
@keyframes taste-pulse {
    0%, 100% { transform: scale(1); opacity: 1; }
    50% { transform: scale(1.4); opacity: 0.5; }
}
.taste-title {
    font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
    font-size: 24px;
    font-weight: 800;
    color: var(--taste-text-main);
    letter-spacing: -0.025em;
    margin-bottom: 4px;
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.taste-total-pill {
    background: #F1F5F9;
    color: #334155;
    font-size: 12px;
    font-weight: 800;
    padding: 3px 10px;
    border-radius: 50px;
    border: 1px solid #E2E8F0;
    letter-spacing: 0;
}
.taste-subtitle {
    font-size: 13.5px;
    color: var(--taste-text-muted);
    margin: 0;
    max-width: 680px;
    line-height: 1.5;
}

/* Action Buttons */
.taste-btn-primary {
    background: #0F172A;
    color: #FFFFFF !important;
    font-size: 13px;
    font-weight: 700;
    padding: 9px 18px;
    border-radius: 10px;
    border: 1px solid #0F172A;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none !important;
    transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    box-shadow: 0 2px 4px rgba(15, 23, 42, 0.08);
    cursor: pointer;
    white-space: nowrap;
}
.taste-btn-primary:hover {
    background: #1E293B;
    border-color: #1E293B;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.15);
}
.taste-btn-secondary {
    background: #FFFFFF;
    color: #334155 !important;
    font-size: 13px;
    font-weight: 700;
    padding: 9px 16px;
    border-radius: 10px;
    border: 1.5px solid var(--taste-border);
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none !important;
    transition: all 0.2s ease;
    cursor: pointer;
    white-space: nowrap;
}
.taste-btn-secondary:hover {
    background: #F8FAFC;
    border-color: #CBD5E1;
    color: #0F172A !important;
    transform: translateY(-1px);
}

/* Status Filter Metrics Bar (Linear Segmented Style) */
.taste-metrics-bar {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 10px;
    margin-bottom: 20px;
}
@media (max-width: 1380px) and (min-width: 992px) {
    .taste-metrics-bar {
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }
}
@media (max-width: 991px) {
    .taste-metrics-bar {
        display: flex;
        overflow-x: auto;
        gap: 10px;
        padding-bottom: 6px;
        -webkit-overflow-scrolling: touch;
    }
    .taste-metric-item {
        flex: 0 0 210px;
        min-width: 210px;
    }
}
.taste-metric-item {
    background: #FFFFFF;
    border: 1.5px solid var(--taste-border);
    border-radius: 14px;
    padding: 14px 16px;
    text-decoration: none !important;
    color: inherit !important;
    display: flex;
    align-items: center;
    justify-content: space-between;
    transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
    position: relative;
    overflow: hidden;
}
.taste-metric-item:hover {
    transform: translateY(-2px);
    border-color: #CBD5E1;
    box-shadow: 0 6px 16px -4px rgba(15, 23, 42, 0.08);
}
.taste-metric-item.active-metric {
    border-color: #2563EB !important;
    background: #F8FAFC !important;
    box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.12), 0 4px 12px -2px rgba(37, 99, 235, 0.1) !important;
}
.taste-metric-item.active-metric::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 3px;
    background: #2563EB;
}
.taste-metric-info {
    display: flex;
    flex-direction: column;
}
.taste-metric-label {
    font-size: 11px;
    font-weight: 700;
    color: var(--taste-text-muted);
    text-transform: uppercase;
    letter-spacing: 0.05em;
    display: flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 3px;
}
.taste-metric-label .indicator-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    display: inline-block;
}
.dot-all { background: #64748B; }
.dot-pending { background: #F59E0B; box-shadow: 0 0 6px rgba(245, 158, 11, 0.6); }
.dot-fu { background: #2563EB; box-shadow: 0 0 6px rgba(37, 99, 235, 0.6); }
.dot-activity { background: #0284C7; box-shadow: 0 0 6px rgba(2, 132, 199, 0.6); }
.dot-kandidat { background: #8B5CF6; box-shadow: 0 0 6px rgba(139, 92, 246, 0.6); }
.dot-deal { background: #10B981; box-shadow: 0 0 6px rgba(16, 185, 129, 0.6); }
.dot-nonaktif { background: #DC2626; box-shadow: 0 0 6px rgba(220, 38, 38, 0.55); }

.taste-metric-val {
    font-family: 'Outfit', 'Plus Jakarta Sans', sans-serif;
    font-size: 22px;
    font-weight: 800;
    color: var(--taste-text-main);
    letter-spacing: -0.02em;
    line-height: 1.1;
}
.taste-metric-icon {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    flex-shrink: 0;
}

/* Command & Filter Bar */
.taste-filter-card {
    background: #FFFFFF;
    border: 1px solid var(--taste-border);
    border-radius: 16px;
    padding: 18px 22px;
    margin-bottom: 20px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
}
.taste-input-group {
    position: relative;
    width: 100%;
}
.taste-input-icon {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #94A3B8;
    font-size: 15px;
    pointer-events: none;
}
.taste-input {
    width: 100%;
    height: 42px;
    padding: 0 14px 0 40px;
    border-radius: 10px;
    border: 1.5px solid var(--taste-border);
    font-size: 13.5px;
    font-weight: 600;
    color: var(--taste-text-main);
    background: #FFFFFF;
    transition: all 0.2s ease;
}
.taste-input:focus {
    border-color: #2563EB;
    outline: none;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
}
.taste-select {
    height: 42px;
    border-radius: 10px;
    border: 1.5px solid var(--taste-border);
    font-size: 13px;
    font-weight: 600;
    color: var(--taste-text-main);
    padding: 0 12px;
    background-color: #FFFFFF;
    transition: all 0.2s ease;
}
.taste-select:focus {
    border-color: #2563EB;
    outline: none;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
}
.taste-filter-label {
    font-size: 11px;
    font-weight: 800;
    color: var(--taste-text-muted);
    letter-spacing: 0.05em;
    text-transform: uppercase;
    margin-bottom: 5px;
    display: flex;
    align-items: center;
    gap: 5px;
}
.taste-btn-apply {
    height: 42px;
    padding: 0 20px;
    border-radius: 10px;
    background: #2563EB;
    color: #FFFFFF;
    border: none;
    font-size: 13px;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    transition: all 0.2s ease;
    cursor: pointer;
    box-shadow: 0 2px 6px rgba(37, 99, 235, 0.25);
    white-space: nowrap;
}
.taste-btn-apply:hover {
    background: #1D4ED8;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(37, 99, 235, 0.35);
}
.taste-btn-reset {
    height: 42px;
    padding: 0 16px;
    border-radius: 10px;
    background: #F8FAFC;
    color: var(--taste-text-muted);
    border: 1.5px solid var(--taste-border);
    font-size: 13px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    text-decoration: none !important;
    transition: all 0.2s ease;
    white-space: nowrap;
}
.taste-btn-reset:hover {
    background: #F1F5F9;
    color: var(--taste-text-main);
    border-color: #CBD5E1;
}

/* Forum Q&A Card */
.taste-forum-card {
    background: #FFFFFF;
    border: 1px solid var(--taste-border);
    border-radius: 16px;
    overflow: hidden;
    margin-bottom: 20px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
}
.taste-forum-header {
    padding: 16px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: #FFFFFF;
    cursor: pointer;
    user-select: none;
}
.forum-item-row {
    background: #FFFFFF;
    border: 1px solid var(--taste-border);
    border-radius: 12px;
    padding: 14px 18px;
    transition: all 0.2s ease;
    cursor: pointer;
}
.forum-item-row:hover {
    border-color: #93C5FD;
    box-shadow: 0 4px 14px rgba(37, 99, 235, 0.08);
    transform: translateY(-1px);
}
.author-pill {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: linear-gradient(135deg, #2563EB, #1D4ED8);
    color: #FFFFFF;
    font-weight: 800;
    font-size: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

/* Linear-Grade Customer Table (Sales V1 Default — Otomatis jadi Accurate ERP saat Sales V2 aktif) */
.taste-table-card {
    background: #FFFFFF;
    border: 1px solid var(--taste-border);
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 4px 16px -4px rgba(15, 23, 42, 0.04);
    margin-bottom: 24px;
}
.taste-table-responsive {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scroll-behavior: smooth;
    position: relative;
}
.taste-table-responsive::-webkit-scrollbar {
    height: 7px;
    width: 7px;
}
.taste-table-responsive::-webkit-scrollbar-track {
    background: #F1F5F9;
    border-radius: 4px;
}
.taste-table-responsive::-webkit-scrollbar-thumb {
    background: #94A3B8;
    border-radius: 10px;
}
.taste-table-responsive::-webkit-scrollbar-thumb:hover {
    background: #64748B;
}
.taste-table {
    width: 100%;
    min-width: 1060px;
    border-collapse: separate;
    border-spacing: 0;
    margin-bottom: 0;
}
.taste-table thead th {
    background: #0F172A !important;
    color: #F8FAFC !important;
    font-size: 11px !important;
    font-weight: 800 !important;
    letter-spacing: 0.06em !important;
    text-transform: uppercase !important;
    padding: 12px 10px !important;
    border: none !important;
    white-space: nowrap !important;
}
.taste-table tbody td {
    padding: 10px 10px !important;
    border-bottom: 1px solid #F1F5F9 !important;
    vertical-align: middle !important;
    background: #FFFFFF;
    font-size: 13px;
    color: #1E293B;
}
.taste-table tbody tr:hover td {
    background: #F8FAFC !important;
}

/* Compact Checkbox & Row Number Columns (NO. tampil di Sales V2 Accurate) */
.taste-table .th-col-check,
.taste-table .td-col-check {
    width: 38px;
    min-width: 38px;
    max-width: 42px;
    text-align: center;
    padding-left: 10px !important;
    padding-right: 6px !important;
}
.taste-table .th-col-no,
.taste-table .td-col-no {
    display: none;
    width: 44px;
    min-width: 44px;
    text-align: center;
    font-family: ui-monospace, 'SF Mono', 'JetBrains Mono', monospace;
    font-size: 11.5px;
    font-weight: 700;
    color: #64748B;
}

/* Shop Avatar & Badges (V1 Modern, otomatis dipipihkan di V2 Accurate) */
.taste-shop-icon {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    background: #EFF6FF;
    color: #2563EB;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    flex-shrink: 0;
}
.taste-shop-name {
    font-weight: 700;
    color: #0F172A;
    font-size: 13px;
    line-height: 1.35;
}
.taste-wa-pill {
    background: #ECFDF5;
    color: #047857 !important;
    border: 1px solid #A7F3D0;
    border-radius: 50px;
    padding: 3px 10px;
    font-weight: 700;
    font-size: 11px;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    text-decoration: none !important;
    transition: all 0.2s ease;
    white-space: nowrap;
}
.taste-wa-pill:hover {
    background: #D1FAE5;
    transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(16, 185, 129, 0.2);
}
.taste-category-pill {
    background: #F8FAFC;
    color: #334155;
    border: 1px solid #E2E8F0;
    border-radius: 50px;
    padding: 3px 9px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
    display: inline-block;
}
.taste-source-pill {
    border-radius: 50px;
    padding: 3px 9px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    border: 1px solid #CBD5E1;
}
.taste-source-select {
    font-size: 11px;
    font-weight: 700;
    padding: 3px 22px 3px 8px;
    border-radius: 6px;
    border: 1px solid #CBD5E1;
    cursor: pointer;
    max-width: 160px;
    min-width: 128px;
    width: 100%;
    line-height: 1.35;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
    text-overflow: ellipsis;
}
.taste-source-select:focus {
    outline: none;
    border-color: #2563EB !important;
    box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.15);
}
.switch-inactive:checked {
    background-color: #DC2626 !important;
    border-color: #B91C1C !important;
}
.switch-inactive:focus {
    box-shadow: 0 0 0 0.2rem rgba(220, 38, 38, 0.22) !important;
    border-color: #FCA5A5 !important;
}
.taste-inactive-tag {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    background: #FEF2F2;
    color: #B91C1C;
    border: 1px solid #FECACA;
    border-radius: 3px;
    padding: 1px 5px;
    font-size: 9.5px;
    font-weight: 800;
    letter-spacing: 0.03em;
    white-space: nowrap;
    flex-shrink: 0;
}
.taste-table tbody tr.row-customer-inactive td {
    background: #FFF7F7 !important;
}
.taste-table tbody tr.row-customer-inactive:hover td {
    background: #FEE2E2 !important;
}
.taste-table tbody tr.row-customer-inactive .taste-shop-name {
    color: #64748B;
    text-decoration: line-through;
    text-decoration-color: rgba(220, 38, 38, 0.45);
}
.taste-city-pill {
    background: #EFF6FF;
    color: #1E40AF;
    border: 1px solid #BFDBFE;
    border-radius: 50px;
    padding: 3px 9px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
    display: inline-block;
}
.taste-sales-badge {
    width: 26px;
    height: 26px;
    border-radius: 7px;
    background: linear-gradient(135deg, #2563EB, #1D4ED8);
    color: #FFFFFF;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 10.5px;
    font-weight: 800;
    font-family: 'Outfit', sans-serif;
    flex-shrink: 0;
}
.taste-fu-pill {
    background: #2563EB;
    color: #FFFFFF;
    border-radius: 50px;
    padding: 2px 8px;
    min-width: 26px;
    font-size: 11.5px;
    font-weight: 800;
    font-family: 'Outfit', sans-serif;
    display: inline-block;
    text-align: center;
    text-decoration: none;
    transition: all 0.2s ease;
}
.taste-fu-pill:hover {
    background: #1D4ED8;
    color: #FFFFFF;
}
.taste-fu-pill.empty {
    background: #F1F5F9;
    color: #64748B;
    border: 1px solid #CBD5E1;
}

/* Action Icons */
.btn-quick-fu {
    background: linear-gradient(135deg, #10B981 0%, #059669 100%);
    color: #FFFFFF !important;
    font-weight: 800;
    font-size: 11px;
    border: none;
    border-radius: 8px;
    padding: 4px 9px;
    display: inline-flex;
    align-items: center;
    gap: 3px;
    box-shadow: 0 2px 6px rgba(16, 185, 129, 0.25);
    text-decoration: none !important;
    transition: all 0.2s ease;
    white-space: nowrap;
}
.btn-quick-fu:hover {
    background: #047857;
}
.taste-icon-btn {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 11.5px;
    border: 1px solid transparent;
    transition: all 0.2s ease;
    text-decoration: none;
    flex-shrink: 0;
}
.taste-icon-btn.view { background: #EFF6FF; color: #1D4ED8; border-color: #BFDBFE; }
.taste-icon-btn.view:hover { background: #1D4ED8; color: #FFFFFF; border-color: #1D4ED8; }
.taste-icon-btn.edit { background: #F8FAFC; color: #334155; border-color: #CBD5E1; }
.taste-icon-btn.edit:hover { background: #334155; color: #FFFFFF; border-color: #334155; }
.taste-icon-btn.delete { background: #FEF2F2; color: #B91C1C; border-color: #FECACA; }
.taste-icon-btn.delete:hover { background: #B91C1C; color: #FFFFFF; border-color: #B91C1C; }
.taste-icon-btn.map { background: #ECFDF5; color: #047857; border-color: #A7F3D0; }
.taste-icon-btn.map:hover { background: #047857; color: #FFFFFF; border-color: #047857; }
.taste-icon-btn.map-disabled { background: #F8FAFC; color: #CBD5E1; border-color: #E2E8F0; cursor: not-allowed; }

.answer-card {
    border: 1px solid var(--taste-border);
    border-left: 3px solid #2563EB !important;
    border-radius: 10px !important;
    background: #F8FAFC;
}

/* WhatsApp Broadcast Styles */
.taste-btn-whatsapp {
    background: linear-gradient(135deg, #10B981, #059669);
    color: #FFFFFF !important;
    font-size: 13px;
    font-weight: 700;
    padding: 9px 18px;
    border-radius: 10px;
    border: 1px solid #059669;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none !important;
    transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    box-shadow: 0 2px 6px rgba(16, 185, 129, 0.25);
    cursor: pointer;
    white-space: nowrap;
}
.taste-btn-whatsapp:hover {
    background: linear-gradient(135deg, #059669, #047857);
    transform: translateY(-1px);
    box-shadow: 0 4px 14px rgba(16, 185, 129, 0.35);
}
.floating-broadcast-bar {
    position: fixed;
    bottom: 24px;
    left: 50%;
    transform: translateX(-50%);
    z-index: 1040;
    background: #0F172A;
    color: #FFFFFF;
    border-radius: 50px;
    padding: 8px 18px;
    box-shadow: 0 10px 30px rgba(15, 23, 42, 0.35), 0 0 0 1px rgba(255, 255, 255, 0.1);
    display: flex;
    align-items: center;
    gap: 16px;
    animation: slideUpFloating 0.3s cubic-bezier(0.16, 1, 0.3, 1);
}
@keyframes slideUpFloating {
    from { opacity: 0; transform: translate(-50%, 20px); }
    to { opacity: 1; transform: translate(-50%, 0); }
}
/* =========================================================================
   WHATSAPP BROADCAST MODAL — APPLE PRO × HUAWEI HARMONYOS VIVID EDITION
   ========================================================================= */
#modalWaBroadcast .modal-dialog {
    max-width: 1140px;
}
.wa-apple-shell {
    font-family: -apple-system, BlinkMacSystemFont, 'SF Pro Display', 'SF Pro Text', 'Plus Jakarta Sans', system-ui, sans-serif;
    -webkit-font-smoothing: antialiased;
    border-radius: 26px !important;
    border: 1px solid rgba(15, 23, 42, 0.14) !important;
    box-shadow: 0 36px 90px -16px rgba(9, 15, 30, 0.48), 0 0 0 1px rgba(255, 255, 255, 0.15) inset !important;
    overflow: hidden;
    background: #E8EEF5;
}
.wa-apple-header {
    background: linear-gradient(120deg, #090F1E 0%, #0F2544 48%, #065F46 100%);
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    padding: 18px 26px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    position: relative;
    overflow: hidden;
}
.wa-apple-header::after {
    content: '';
    position: absolute;
    right: -40px;
    top: -60px;
    width: 240px;
    height: 240px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(16, 185, 129, 0.32) 0%, transparent 68%);
    pointer-events: none;
}
.wa-apple-appicon {
    width: 44px;
    height: 44px;
    border-radius: 14px;
    background: linear-gradient(145deg, #25D366 0%, #10B981 55%, #059669 100%);
    color: #FFFFFF;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
    flex-shrink: 0;
    box-shadow: 0 0 24px rgba(37, 211, 102, 0.45), inset 0 1px 1px rgba(255, 255, 255, 0.5);
}
.wa-apple-title {
    font-size: 17px;
    font-weight: 800;
    color: #FFFFFF;
    letter-spacing: -0.025em;
    line-height: 1.25;
    margin: 0;
}
.wa-apple-subtitle {
    font-size: 12px;
    font-weight: 500;
    color: rgba(209, 250, 229, 0.85);
    letter-spacing: -0.005em;
    margin-top: 2px;
    display: block;
}
.wa-apple-close {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    border: 1px solid rgba(255, 255, 255, 0.18);
    background: rgba(255, 255, 255, 0.12);
    color: #FFFFFF;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    cursor: pointer;
    transition: all 0.18s cubic-bezier(0.25, 1, 0.5, 1);
    flex-shrink: 0;
    position: relative;
    z-index: 2;
}
.wa-apple-close:hover {
    background: rgba(255, 255, 255, 0.24);
    transform: scale(1.06);
}
.wa-apple-body {
    background: linear-gradient(180deg, #E8EEF5 0%, #EEF2F7 100%);
    padding: 20px 24px;
}
.wa-apple-stack {
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.wa-harmony-card {
    background: #FFFFFF;
    border-radius: 20px;
    border: 1px solid rgba(15, 23, 42, 0.08);
    box-shadow: 0 2px 4px rgba(15, 23, 42, 0.04), 0 10px 24px -8px rgba(15, 23, 42, 0.08);
    padding: 18px 20px;
}
.wa-sec-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 14px;
}
.wa-sec-title-wrap {
    display: inline-flex;
    align-items: center;
    gap: 10px;
}
.wa-sec-step {
    width: 26px;
    height: 26px;
    border-radius: 9px;
    font-size: 11px;
    font-weight: 800;
    color: #FFFFFF;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    letter-spacing: -0.02em;
}
.wa-sec-step.blue {
    background: linear-gradient(135deg, #2563EB 0%, #1D4ED8 100%);
    box-shadow: 0 4px 10px -2px rgba(37, 99, 235, 0.45);
}
.wa-sec-step.green {
    background: linear-gradient(135deg, #10B981 0%, #059669 100%);
    box-shadow: 0 4px 10px -2px rgba(16, 185, 129, 0.45);
}
.wa-sec-step.emerald {
    background: linear-gradient(135deg, #7C3AED 0%, #4F46E5 100%);
    box-shadow: 0 4px 10px -2px rgba(124, 58, 237, 0.45);
}
.wa-sec-title {
    font-size: 14px;
    font-weight: 800;
    color: #0F172A;
    letter-spacing: -0.02em;
}
.wa-pill-blue {
    background: linear-gradient(135deg, #2563EB 0%, #3B82F6 100%);
    color: #FFFFFF;
    border: none;
    border-radius: 999px;
    padding: 5px 13px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: -0.01em;
    box-shadow: 0 4px 12px -3px rgba(37, 99, 235, 0.45);
}

/* Segmented Selectable Option Tiles (Target & Send Method) */
.wa-tile-grid-2 {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}
.wa-tile-grid-3 {
    display: grid;
    grid-template-columns: 1.35fr 1fr 0.85fr;
    gap: 10px;
}
@media (max-width: 767px) {
    .wa-tile-grid-2, .wa-tile-grid-3 { grid-template-columns: 1fr; }
}
.target-option-card {
    position: relative;
    border: 1.5px solid #E2E8F0;
    border-radius: 15px;
    padding: 12px 14px;
    background: #F8FAFC;
    cursor: pointer;
    transition: all 0.2s cubic-bezier(0.25, 1, 0.5, 1);
    height: 100%;
    display: flex;
    align-items: center;
    gap: 11px;
}
.target-option-card:hover {
    border-color: #94A3B8;
    background: #FFFFFF;
    transform: translateY(-1px);
}
.target-option-card.active {
    border-color: #059669;
    background: linear-gradient(135deg, #ECFDF5 0%, #D1FAE5 100%);
    box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.16), 0 6px 16px -4px rgba(5, 150, 105, 0.22);
}
#cardMethodDirect.active {
    border-color: #2563EB;
    background: linear-gradient(135deg, #EFF6FF 0%, #DBEAFE 100%);
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15), 0 6px 16px -4px rgba(37, 99, 235, 0.22);
}
#cardMethodDirect.active .wa-radio-dot {
    border-color: #2563EB;
    background: #2563EB;
}
#cardMethodGateway.active {
    border-color: #4F46E5;
    background: linear-gradient(135deg, #EEF2FF 0%, #E0E7FF 100%);
    box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.15), 0 6px 16px -4px rgba(79, 70, 229, 0.22);
}
#cardMethodGateway.active .wa-radio-dot {
    border-color: #4F46E5;
    background: #4F46E5;
}
.wa-native-radio-hidden {
    position: absolute;
    opacity: 0;
    pointer-events: none;
    width: 1px;
    height: 1px;
}
.wa-radio-dot {
    width: 19px;
    height: 19px;
    border-radius: 50%;
    border: 2px solid #CBD5E1;
    background: #FFFFFF;
    flex-shrink: 0;
    position: relative;
    transition: all 0.18s ease;
}
.target-option-card.active .wa-radio-dot {
    border-color: #059669;
    background: #059669;
    box-shadow: 0 2px 8px rgba(5, 150, 105, 0.4);
}
.target-option-card.active .wa-radio-dot::after {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #FFFFFF;
    transform: translate(-50%, -50%);
}
.wa-tile-title {
    font-size: 12.5px;
    font-weight: 800;
    color: #0F172A;
    letter-spacing: -0.015em;
    line-height: 1.25;
}
.wa-tile-desc {
    font-size: 11px;
    color: #475569;
    line-height: 1.38;
    margin-top: 2px;
}
.wa-method-tile {
    align-items: flex-start;
    flex-direction: column;
    gap: 8px;
    padding: 13px 14px;
}
.wa-method-head {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.wa-method-icon {
    width: 32px;
    height: 32px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
    flex-shrink: 0;
    color: #FFFFFF;
}
.wa-method-icon.openwa {
    background: linear-gradient(135deg, #10B981, #059669);
    box-shadow: 0 4px 10px -2px rgba(16, 185, 129, 0.45);
}
.wa-method-icon.direct {
    background: linear-gradient(135deg, #3B82F6, #2563EB);
    box-shadow: 0 4px 10px -2px rgba(37, 99, 235, 0.4);
}
.wa-method-icon.fonnte {
    background: linear-gradient(135deg, #6366F1, #4F46E5);
    box-shadow: 0 4px 10px -2px rgba(79, 70, 229, 0.4);
}
.wa-pro-tag {
    font-size: 9.5px;
    font-weight: 800;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    padding: 2px 8px;
    border-radius: 999px;
    background: linear-gradient(135deg, #059669, #0D9488);
    color: #FFFFFF;
}

/* Apple/HarmonyOS Select & Textarea */
.wa-apple-select {
    width: 100%;
    height: 38px;
    padding: 0 32px 0 12px !important;
    font-size: 12px !important;
    font-weight: 700 !important;
    color: #0F172A !important;
    background-color: #F1F5F9 !important;
    border: 1.5px solid #CBD5E1 !important;
    border-radius: 11px !important;
    transition: all 0.18s ease !important;
    text-overflow: ellipsis;
    white-space: nowrap;
    overflow: hidden;
    background-position: right 10px center !important;
}
.wa-apple-select:hover {
    background-color: #FFFFFF !important;
    border-color: #94A3B8 !important;
}
.wa-apple-select:focus {
    background-color: #FFFFFF !important;
    border-color: #059669 !important;
    box-shadow: 0 0 0 3.5px rgba(16, 185, 129, 0.18) !important;
}
.wa-composer-shell {
    border: 1.5px solid #CBD5E1;
    border-radius: 15px;
    overflow: hidden;
    background: #FFFFFF;
    transition: all 0.2s ease;
    box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.04);
}
.wa-composer-shell:focus-within {
    border-color: #059669;
    box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.15);
}
.wa-locked-header {
    background: linear-gradient(135deg, #ECFDF5 0%, #EFF6FF 100%);
    border-bottom: 1px dashed #6EE7B7;
    padding: 10px 14px;
    user-select: none;
    -webkit-user-select: none;
}
.wa-lock-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: linear-gradient(135deg, #059669, #0D9488);
    color: #FFFFFF;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.02em;
    padding: 2px 9px;
    border-radius: 999px;
}
.wa-locked-lines {
    margin-top: 7px;
    font-size: 12px;
    line-height: 1.65;
    color: #1E293B;
    font-weight: 500;
}
.wa-locked-token {
    display: inline-block;
    background: #FFFFFF;
    border: 1px solid #A7F3D0;
    color: #047857;
    font-weight: 800;
    font-size: 11.5px;
    padding: 0 6px;
    border-radius: 6px;
    box-shadow: 0 1px 2px rgba(5, 150, 105, 0.08);
}
.wa-locked-spintax {
    color: #475569;
    font-style: italic;
    font-weight: 600;
}
.wa-apple-textarea {
    width: 100%;
    background: #FFFFFF !important;
    border: none !important;
    border-radius: 0 !important;
    padding: 12px 15px !important;
    font-size: 13px !important;
    line-height: 1.58 !important;
    color: #0F172A !important;
    min-height: 108px;
    height: 108px;
    resize: vertical;
    box-shadow: none !important;
}
.wa-apple-textarea:focus {
    background: #FFFFFF !important;
    border: none !important;
    box-shadow: none !important;
    outline: none !important;
}
.wa-field-label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 11.5px;
    font-weight: 800;
    color: #1E293B;
    margin-bottom: 6px;
    letter-spacing: -0.01em;
}

/* Vivid Semantic Variable & Spintax Pills */
.wa-tags-wrap {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
}
.tag-var-pill {
    border-radius: 999px;
    padding: 5px 11px;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.16s cubic-bezier(0.25, 1, 0.5, 1);
    user-select: none;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: #EFF6FF;
    border: 1px solid #BFDBFE;
    color: #1D4ED8;
}
.tag-var-pill:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 10px -2px rgba(15, 23, 42, 0.14);
}
.tag-var-pill:active {
    transform: scale(0.96);
}
.tag-var-pill.pill-pic { background: #ECFDF5; border-color: #A7F3D0; color: #047857; }
.tag-var-pill.pill-kota { background: #FFF1F2; border-color: #FECDD3; color: #BE123C; }
.tag-var-pill.pill-sales { background: #FFFBEB; border-color: #FDE68A; color: #B45309; }
.tag-var-pill.pill-waktu { background: #F0F9FF; border-color: #BAE6FD; color: #0369A1; }
.tag-var-pill.spintax {
    background: linear-gradient(135deg, #059669 0%, #0D9488 100%);
    border: none;
    color: #FFFFFF;
    font-weight: 700;
    box-shadow: 0 4px 12px -3px rgba(5, 150, 105, 0.45);
}
.tag-var-pill.spintax:hover {
    background: linear-gradient(135deg, #047857 0%, #0F766E 100%);
}

/* Crisp High-Contrast iOS / HarmonyOS Toggle Switches Grid */
.wa-switch-panel {
    background: #F1F5F9;
    border: 1px solid #E2E8F0;
    border-radius: 15px;
    padding: 10px 12px;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
}
@media (max-width: 575px) {
    .wa-switch-panel { grid-template-columns: 1fr; }
}
.wa-ios-switch-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin: 0;
    cursor: pointer;
    user-select: none;
    padding: 7px 10px;
    background: #FFFFFF;
    border: 1px solid rgba(15, 23, 42, 0.06);
    border-radius: 11px;
    transition: border-color 0.15s ease;
}
.wa-ios-switch-row:hover {
    border-color: #94A3B8;
}
.wa-ios-switch-label {
    font-size: 11.5px;
    font-weight: 700;
    color: #1E293B;
    line-height: 1.3;
    letter-spacing: -0.01em;
}
.wa-ios-switch-label code {
    font-size: 10.5px;
    color: #047857;
    background: #D1FAE5;
    padding: 1px 6px;
    border-radius: 5px;
    font-weight: 700;
}
.wa-ios-toggle {
    position: relative;
    width: 38px;
    height: 22px;
    flex-shrink: 0;
}
.wa-ios-toggle input {
    opacity: 0;
    width: 0;
    height: 0;
    position: absolute;
}
.wa-ios-slider {
    position: absolute;
    inset: 0;
    border-radius: 999px;
    background: #CBD5E1;
    transition: background 0.22s cubic-bezier(0.25, 1, 0.5, 1);
}
.wa-ios-slider::before {
    content: '';
    position: absolute;
    width: 18px;
    height: 18px;
    left: 2px;
    top: 2px;
    border-radius: 50%;
    background: #FFFFFF;
    box-shadow: 0 2px 5px rgba(15, 23, 42, 0.24);
    transition: transform 0.22s cubic-bezier(0.34, 1.56, 0.64, 1);
}
.wa-ios-toggle input:checked + .wa-ios-slider {
    background: linear-gradient(135deg, #10B981, #059669);
    box-shadow: 0 2px 8px rgba(16, 185, 129, 0.35);
}
.wa-ios-toggle input:checked + .wa-ios-slider::before {
    transform: translateX(16px);
}

/* Flagship Smartphone Preview (Zero Empty Void + Full Height Canvas) */
.wa-preview-card {
    display: flex;
    flex-direction: column;
    height: 100%;
    background: linear-gradient(180deg, #FFFFFF 0%, #F8FAFC 100%);
}
.wa-preview-topbar {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 12px;
}
.wa-shuffle-btn {
    border: none;
    background: linear-gradient(135deg, #059669 0%, #10B981 100%);
    color: #FFFFFF;
    border-radius: 999px;
    padding: 6px 13px;
    font-size: 11px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    cursor: pointer;
    white-space: nowrap;
    box-shadow: 0 4px 12px -3px rgba(16, 185, 129, 0.45);
    transition: all 0.18s ease;
}
.wa-shuffle-btn:hover {
    background: linear-gradient(135deg, #047857 0%, #059669 100%);
    transform: translateY(-1px);
    box-shadow: 0 6px 16px -3px rgba(5, 150, 105, 0.55);
}
.wa-preview-chips {
    display: flex;
    gap: 6px;
    overflow-x: auto;
    padding-bottom: 4px;
    margin-bottom: 10px;
    scrollbar-width: thin;
}
.wa-preview-chip {
    border: 1px solid #CBD5E1;
    background: #FFFFFF;
    color: #475569;
    border-radius: 999px;
    padding: 3px 10px;
    font-size: 10.5px;
    font-weight: 700;
    white-space: nowrap;
    cursor: pointer;
    transition: all 0.15s ease;
}
.wa-preview-chip:hover {
    border-color: #10B981;
    color: #047857;
}
.wa-preview-chip.active {
    background: #0F172A;
    border-color: #0F172A;
    color: #FFFFFF;
}
.wa-device-bezel {
    background: linear-gradient(155deg, #1E293B 0%, #0F172A 55%, #020617 100%);
    border-radius: 34px;
    padding: 10px;
    box-shadow: 0 24px 50px -12px rgba(15, 23, 42, 0.42), 0 0 0 1px rgba(255, 255, 255, 0.16) inset;
    display: flex;
    flex-direction: column;
    flex: 1;
    min-height: 460px;
}
.wa-mockup-phone {
    border-radius: 25px;
    overflow: hidden;
    background: #EFEAE2;
    display: flex;
    flex-direction: column;
    flex: 1;
    border: none;
    box-shadow: none;
}
.wa-device-statusbar {
    background: #064E3B;
    color: #FFFFFF;
    padding: 7px 18px 4px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: 10.5px;
    font-weight: 700;
    position: relative;
    flex-shrink: 0;
}
.wa-dynamic-island {
    width: 68px;
    height: 17px;
    background: #020617;
    border-radius: 999px;
    position: absolute;
    left: 50%;
    top: 6px;
    transform: translateX(-50%);
}
.wa-mockup-header {
    background: linear-gradient(180deg, #064E3B 0%, #047857 100%);
    color: #FFFFFF;
    padding: 8px 14px 11px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-shrink: 0;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
}
.wa-mockup-avatar {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    background: linear-gradient(135deg, #ECFDF5, #FFFFFF);
    color: #047857;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
    flex-shrink: 0;
}
.wa-typing-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #4ADE80;
    display: inline-block;
    margin-right: 4px;
    box-shadow: 0 0 6px #4ADE80;
    animation: waPulseDot 1.6s infinite;
}
@keyframes waPulseDot {
    0%, 100% { opacity: 1; transform: scale(1); }
    50% { opacity: 0.45; transform: scale(0.8); }
}
.wa-mockup-body {
    background-color: #E7DFD3;
    background-image:
        radial-gradient(rgba(6, 78, 59, 0.08) 1px, transparent 1px),
        radial-gradient(rgba(120, 113, 108, 0.08) 1px, transparent 1px);
    background-size: 20px 20px;
    background-position: 0 0, 10px 10px;
    padding: 16px 14px 18px;
    flex: 1 1 auto;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    justify-content: flex-start;
    gap: 14px;
}
.wa-date-chip {
    align-self: center;
    background: rgba(255, 255, 255, 0.92);
    color: #334155;
    font-size: 10.5px;
    font-weight: 700;
    padding: 4px 12px;
    border-radius: 999px;
    box-shadow: 0 1px 4px rgba(15, 23, 42, 0.1);
}
.wa-bubble-sent {
    background: #D9FDD3;
    color: #0F172A;
    border: 1px solid rgba(16, 185, 129, 0.22);
    border-radius: 15px 4px 15px 15px;
    padding: 11px 14px 9px;
    max-width: 93%;
    margin-left: auto;
    box-shadow: 0 3px 10px rgba(15, 23, 42, 0.11);
    font-size: 12.5px;
    line-height: 1.5;
    position: relative;
    white-space: pre-wrap;
    word-break: break-word;
}
.wa-bubble-time {
    text-align: right;
    font-size: 10px;
    color: #475569;
    margin-top: 6px;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 3px;
    font-weight: 600;
}
.wa-mockup-footer {
    background: #F0F2F5;
    padding: 9px 11px 7px;
    display: flex;
    flex-direction: column;
    gap: 7px;
    border-top: 1px solid rgba(15, 23, 42, 0.08);
    flex-shrink: 0;
}
.wa-composer-row {
    display: flex;
    align-items: center;
    gap: 8px;
}
.wa-mockup-input-dummy {
    background: #FFFFFF;
    border-radius: 999px;
    padding: 7px 14px;
    font-size: 11.5px;
    color: #64748B;
    flex-grow: 1;
    border: 1px solid #E2E8F0;
}
.wa-home-indicator {
    width: 100px;
    height: 4px;
    border-radius: 999px;
    background: rgba(15, 23, 42, 0.28);
    margin: 0 auto 2px;
}
.wa-shield-note {
    margin-top: 12px;
    padding: 10px 13px;
    border-radius: 14px;
    background: linear-gradient(135deg, #ECFDF5 0%, #EFF6FF 100%);
    border: 1px solid #A7F3D0;
    color: #064E3B;
    font-size: 11px;
    line-height: 1.45;
    display: flex;
    align-items: flex-start;
    gap: 9px;
}

/* Modal Footer & Primary CTA */
.wa-apple-footer {
    background: #FFFFFF;
    border-top: 1px solid #E2E8F0;
    padding: 14px 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.wa-btn-secondary-apple {
    background: #F1F5F9;
    color: #334155;
    border: 1px solid #CBD5E1;
    border-radius: 999px;
    padding: 9px 22px;
    font-size: 13px;
    font-weight: 700;
    transition: all 0.18s ease;
}
.wa-btn-secondary-apple:hover {
    background: #E2E8F0;
    color: #0F172A;
}
.wa-btn-primary-apple {
    background: linear-gradient(135deg, #059669 0%, #10B981 55%, #0D9488 100%);
    color: #FFFFFF !important;
    border: none;
    border-radius: 999px;
    padding: 11px 26px;
    font-size: 13.5px;
    font-weight: 800;
    letter-spacing: -0.01em;
    box-shadow: 0 10px 24px -6px rgba(5, 150, 105, 0.58), inset 0 1px 0 rgba(255, 255, 255, 0.3);
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s cubic-bezier(0.25, 1, 0.5, 1);
}
.wa-btn-primary-apple:hover {
    background: linear-gradient(135deg, #047857 0%, #059669 60%, #0F766E 100%);
    transform: translateY(-1px);
    box-shadow: 0 14px 28px -6px rgba(4, 120, 87, 0.65);
}
.wa-btn-primary-apple:active {
    transform: scale(0.98);
}
.broadcast-log-console {
    background: #0F172A;
    color: #E2E8F0;
    font-family: 'SF Mono', 'JetBrains Mono', ui-monospace, monospace;
    font-size: 11.5px;
    line-height: 1.6;
    border-radius: 16px;
    padding: 14px 16px;
    max-height: 220px;
    overflow-y: auto;
    white-space: pre-wrap;
    border: 1px solid rgba(255, 255, 255, 0.1);
}

/* Brochure Media Attachment (Vivid Emerald-Teal Card) */
.wa-media-dropzone {
    border: 1.5px dashed #10B981;
    background: linear-gradient(135deg, #F0FDF4 0%, #ECFEFF 100%);
    border-radius: 14px;
    padding: 11px 14px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    cursor: pointer;
    transition: all 0.18s cubic-bezier(0.25, 1, 0.5, 1);
}
.wa-media-dropzone:hover,
.wa-media-dropzone.dragover {
    background: linear-gradient(135deg, #DCFCE7 0%, #CFFAFE 100%);
    border-color: #059669;
    transform: translateY(-1px);
}
.wa-media-icon-box {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    background: linear-gradient(135deg, #10B981, #0D9488);
    color: #FFFFFF;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    flex-shrink: 0;
    box-shadow: 0 4px 10px -2px rgba(16, 185, 129, 0.45);
}
.wa-media-pick-pill {
    background: linear-gradient(135deg, #059669, #10B981);
    color: #FFFFFF;
    border: none;
    border-radius: 999px;
    padding: 6px 14px;
    font-size: 11.5px;
    font-weight: 700;
    white-space: nowrap;
    flex-shrink: 0;
    box-shadow: 0 4px 10px -2px rgba(5, 150, 105, 0.4);
    transition: all 0.15s ease;
}
.wa-media-dropzone:hover .wa-media-pick-pill {
    background: linear-gradient(135deg, #047857, #059669);
}
.wa-media-attached {
    background: linear-gradient(135deg, #ECFDF5 0%, #FFFFFF 100%);
    border: 1.5px solid #10B981;
    border-radius: 14px;
    padding: 9px 12px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    box-shadow: 0 4px 12px -4px rgba(16, 185, 129, 0.22);
}
.wa-media-thumb {
    width: 50px;
    height: 50px;
    border-radius: 11px;
    object-fit: cover;
    border: 1.5px solid #A7F3D0;
    flex-shrink: 0;
    background: #F1F5F9;
}
.wa-media-action-btn {
    border: 1px solid #CBD5E1;
    background: #FFFFFF;
    color: #1E293B;
    border-radius: 999px;
    padding: 4px 11px;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}
.wa-media-action-btn:hover {
    background: #F1F5F9;
}
.wa-media-remove-btn {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    border: none;
    background: #FEE2E2;
    color: #DC2626;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    cursor: pointer;
    transition: all 0.15s ease;
}
.wa-media-remove-btn:hover {
    background: #DC2626;
    color: #FFFFFF;
}
.wa-bubble-media-wrap {
    margin: -5px -8px 8px;
    border-radius: 11px;
    overflow: hidden;
    background: rgba(15, 23, 42, 0.08);
    border: 1px solid rgba(15, 23, 42, 0.08);
}
.wa-bubble-media-wrap img {
    width: 100%;
    max-height: 210px;
    object-fit: cover;
    display: block;
}
</style>

<!-- TASTE-SKILL WORKSPACE HEADER -->
<div class="taste-header">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="taste-breadcrumb">
                <span class="pulse-badge"><span class="dot"></span> CRM & LEADS</span>
                <span>/</span>
                <span>Loewix Sales Workspace</span>
            </div>
            <h1 class="taste-title">
                Database Customer
                <span class="taste-total-pill"><?php echo number_format($stat_total); ?> Leads</span>
            </h1>
            <p class="taste-subtitle">Direktori pelanggan, riwayat PIC & kontak WhatsApp, koordinasi follow-up tim sales, dan status closing.</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" class="taste-btn-whatsapp" onclick="openBroadcastModal()" title="Kirim Pesan WhatsApp Massal ke Customer">
                <i class="bi bi-whatsapp"></i>
                <span>Broadcast WA</span>
                <span class="badge bg-white text-success rounded-pill fw-bold" id="badgeSelectedCount" style="display:none; font-size:11px;">0</span>
            </button>
            <a href="customer_add.php" class="taste-btn-primary">
                <i class="bi bi-plus-lg"></i>
                <span>Tambah Customer</span>
            </a>
            <a href="<?php echo (strtolower($_SESSION['role'] ?? '') === 'sales') ? 'customer_io_sales.php' : 'customer_io.php'; ?>" class="taste-btn-secondary" title="Import massal dari file Excel (.xlsx/.csv) atau Link Google Sheets">
                <i class="bi bi-file-earmark-spreadsheet-fill text-success"></i>
                <span>Import Excel / Sheets</span>
            </a>
            <button class="taste-btn-secondary" data-bs-toggle="collapse" data-bs-target="#forumCollapseContent">
                <i class="bi bi-chat-left-text-fill text-primary"></i>
                <span>Forum Q&A (<?php echo count($questions); ?>)</span>
            </button>
        </div>
    </div>
</div>

<!-- SECTION 1: COLLAPSIBLE FORUM Q&A ACCORDION -->
<div id="forum-section" class="taste-forum-card">
    <div class="taste-forum-header" data-bs-toggle="collapse" data-bs-target="#forumCollapseContent" aria-expanded="false">
        <div class="d-flex align-items-center gap-3">
            <div class="rounded-circle bg-primary d-flex align-items-center justify-content-center text-white fw-bold shadow-sm" style="width:36px; height:36px; font-size:14px;">
                <i class="bi bi-chat-left-dots-fill"></i>
            </div>
            <div>
                <div class="fw-bold text-dark" style="font-size:14.5px;">
                    Forum Diskusi & Q&A Sales
                    <span class="badge bg-primary rounded-pill ms-1" style="font-size:11px;"><?php echo count($questions); ?> Topik</span>
                </div>
                <small class="text-muted" style="font-size:12px;">Tempat bertanya & berbagi solusi seputar customer/produk (Klik untuk buka/tutup)</small>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2" onclick="event.stopPropagation();">
            <button class="btn btn-sm btn-primary rounded-pill px-3 py-1 fw-bold shadow-sm d-inline-flex align-items-center gap-1" style="font-size:12px;" data-bs-toggle="modal" data-bs-target="#addQuestionModal">
                <i class="bi bi-plus-circle-fill"></i> Buat Pertanyaan
            </button>
            <span class="btn btn-sm btn-light rounded-circle border p-0 d-inline-flex align-items-center justify-content-center" style="width:30px; height:30px;" data-bs-toggle="collapse" data-bs-target="#forumCollapseContent">
                <i class="bi bi-chevron-down text-muted" style="font-size:12px;"></i>
            </span>
        </div>
    </div>

    <div class="collapse" id="forumCollapseContent">
        <div class="p-3 bg-light border-top">
            <div class="mb-3">
                <div class="input-group" style="border-radius:10px; overflow:hidden;">
                    <span class="input-group-text bg-white border-end-0 text-muted ps-3"><i class="bi bi-search"></i></span>
                    <input type="text" id="liveSearchInput" class="form-control border-start-0 ps-1 fw-semibold" placeholder="Cari pertanyaan, kata kunci, atau nama sales..." style="height:40px; font-size:13px;">
                </div>
            </div>

            <div class="d-flex flex-column gap-2" id="forumFeedContainer">
                <?php if (empty($questions)): ?>
                    <div class="text-center p-4 bg-white rounded-3 border">
                        <i class="bi bi-chat-square-dots text-primary fs-3 mb-1 d-block"></i>
                        <h6 class="fw-bold text-dark mb-1" style="font-size:14px;">Belum ada diskusi sales.</h6>
                        <small class="text-muted">Klik "Buat Pertanyaan" di atas untuk memulai diskusi!</small>
                    </div>
                <?php else: ?>
                    <?php foreach ($questions as $q): 
                        $hasAnswers = count($q['answers']) > 0;
                        $ansPillStyle = $hasAnswers ? 'background:#EFF6FF; color:#1E40AF; border:1px solid #BFDBFE;' : 'background:#FEF3C7; color:#92400E; border:1px solid #FDE68A;';
                    ?>
                    <div class="forum-item-row" id="question-row-<?php echo $q['id']; ?>"
                        data-question-id="<?php echo $q['id']; ?>"
                        data-title="<?php echo htmlspecialchars($q['title']); ?>"
                        data-body="<?php echo htmlspecialchars($q['body']); ?>"
                        data-author="<?php echo htmlspecialchars($q['author']); ?>"
                        data-date="<?php echo date('d M Y', strtotime($q['created_at'])); ?>"
                        data-answers='<?php echo json_encode($q['answers']); ?>'
                        data-bs-toggle="modal" data-bs-target="#viewQuestionModal" onclick="populateAndShowModal(this)">
                        
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                            <div class="d-flex align-items-center gap-3" style="min-width:260px; flex: 1 1 350px;">
                                <div class="author-pill">
                                    <?php echo strtoupper(substr($q['author'], 0, 1)); ?>
                                </div>
                                <div>
                                    <div class="fw-bold text-dark" style="font-size:13.5px; line-height:1.3;">
                                        <?php echo htmlspecialchars($q['title']); ?>
                                    </div>
                                    <div class="text-muted small" style="font-size:12px;">
                                        <?php echo htmlspecialchars(substr($q['body'], 0, 90)) . (strlen($q['body']) > 90 ? '...' : ''); ?>
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex align-items-center gap-3 ms-auto" onclick="event.stopPropagation();">
                                <div class="text-end d-none d-sm-block">
                                    <div class="fw-semibold text-dark" style="font-size:11.5px;"><?php echo htmlspecialchars($q['author']); ?></div>
                                    <small class="text-muted" style="font-size:10.5px;"><?php echo date('d M Y', strtotime($q['created_at'])); ?></small>
                                </div>
                                <span class="badge rounded-pill fw-bold" style="<?php echo $ansPillStyle; ?> font-size:11px; padding:5px 12px;" data-bs-toggle="modal" data-bs-target="#viewQuestionModal" onclick="populateAndShowModal(this.closest('.forum-item-row'))">
                                    <i class="bi bi-chat-right-text-fill me-1"></i> <?php echo count($q['answers']); ?> Jawaban
                                </span>
                                <?php if ($_SESSION['user_id'] == $q['author_id'] || $_SESSION['role'] === 'superadmin'): ?>
                                    <button class="btn btn-sm btn-light border text-danger rounded-circle p-0 d-inline-flex align-items-center justify-content-center delete-btn" data-id="<?php echo $q['id']; ?>" data-type="question" title="Hapus Pertanyaan" style="width:28px; height:28px;">
                                        <i class="bi bi-trash-fill" style="font-size:11px;"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- SECTION 2: DAFTAR CUSTOMER -->
<div id="customer-section">

    <!-- KPI Status Segment Bar (Linear Style) -->
    <div class="taste-metrics-bar">
        <!-- 1. Total Customer -->
        <a href="index.php#customer-section" class="taste-metric-item <?php if (empty($filter_fu) && empty($filter_aktif)) echo 'active-metric'; ?>" title="Klik untuk menampilkan semua customer">
            <div class="taste-metric-info">
                <div class="taste-metric-label"><span class="indicator-dot dot-all"></span> Semua</div>
                <div class="taste-metric-val"><?php echo number_format($stat_total); ?></div>
            </div>
            <div class="taste-metric-icon" style="background:#F1F5F9; color:#334155;">
                <i class="bi bi-people-fill"></i>
            </div>
        </a>

        <!-- 2. Belum Follow Up -->
        <a href="index.php?filter_fu=belum<?php echo $filter_sales ? '&filter_sales=' . $filter_sales : ''; ?>#customer-section" class="taste-metric-item <?php if ($filter_fu === 'belum') echo 'active-metric'; ?>" title="Klik untuk memfilter customer belum follow up">
            <div class="taste-metric-info">
                <div class="taste-metric-label" style="color:#D97706;"><span class="indicator-dot dot-pending"></span> Belum FU</div>
                <div class="taste-metric-val" style="color:#B45309;"><?php echo number_format($stat_belum_fu); ?></div>
            </div>
            <div class="taste-metric-icon" style="background:#FEF3C7; color:#D97706;">
                <i class="bi bi-hourglass-split"></i>
            </div>
        </a>

        <!-- 3. Toko Sudah Follow Up -->
        <a href="index.php?filter_fu=sudah<?php echo $filter_sales ? '&filter_sales=' . $filter_sales : ''; ?>#customer-section" class="taste-metric-item <?php if ($filter_fu === 'sudah') echo 'active-metric'; ?>" title="Klik untuk memfilter customer yang sudah di-follow up">
            <div class="taste-metric-info">
                <div class="taste-metric-label" style="color:#2563EB;"><span class="indicator-dot dot-fu"></span> Toko Sudah FU</div>
                <div class="taste-metric-val" style="color:#1D4ED8;"><?php echo number_format($stat_sudah_fu); ?></div>
            </div>
            <div class="taste-metric-icon" style="background:#EFF6FF; color:#2563EB;">
                <i class="bi bi-shop-window"></i>
            </div>
        </a>

        <!-- 4. Total Kali Follow Up -->
        <a href="followup_report.php<?php echo $filter_sales ? '?filter_sales=' . $filter_sales : ''; ?>" class="taste-metric-item" title="Lihat Riwayat Lengkap Semua Aktivitas Chat/Telepon Follow Up">
            <div class="taste-metric-info">
                <div class="taste-metric-label" style="color:#0284C7;"><span class="indicator-dot dot-activity"></span> Total Kali FU</div>
                <div class="taste-metric-val" style="color:#0369A1;"><?php echo number_format($stat_total_aktivitas); ?></div>
            </div>
            <div class="taste-metric-icon" style="background:#F0F9FF; color:#0284C7;">
                <i class="bi bi-chat-left-dots-fill"></i>
            </div>
        </a>

        <!-- 4. Kandidat -->
        <a href="kandidat_customer.php?filter=kandidat" class="taste-metric-item" title="Buka Halaman Kandidat Customer">
            <div class="taste-metric-info">
                <div class="taste-metric-label" style="color:#7C3AED;"><span class="indicator-dot dot-kandidat"></span> Kandidat</div>
                <div class="taste-metric-val" style="color:#6D28D9;"><?php echo number_format($stat_kandidat); ?></div>
            </div>
            <div class="taste-metric-icon" style="background:#FAF5FF; color:#7C3AED;">
                <i class="bi bi-star-fill"></i>
            </div>
        </a>

        <!-- 6. Deal -->
        <a href="kandidat_customer.php?filter=acc_boss" class="taste-metric-item" title="Buka Halaman Customer Deal">
            <div class="taste-metric-info">
                <div class="taste-metric-label" style="color:#059669;"><span class="indicator-dot dot-deal"></span> Deal Closing</div>
                <div class="taste-metric-val" style="color:#047857;"><?php echo number_format($stat_deal); ?></div>
            </div>
            <div class="taste-metric-icon" style="background:#ECFDF5; color:#059669;">
                <i class="bi bi-patch-check-fill"></i>
            </div>
        </a>

        <!-- 7. Non-Aktif -->
        <a href="index.php?filter_aktif=nonaktif<?php echo $filter_sales ? '&filter_sales=' . $filter_sales : ''; ?>#customer-section" class="taste-metric-item <?php if ($filter_aktif === 'nonaktif') echo 'active-metric'; ?>" title="Klik untuk menampilkan customer yang ditandai Tidak Aktif">
            <div class="taste-metric-info">
                <div class="taste-metric-label" style="color:#DC2626;"><span class="indicator-dot dot-nonaktif"></span> Non-Aktif</div>
                <div class="taste-metric-val" id="kpi-nonaktif-val" style="color:#B91C1C;"><?php echo number_format($stat_nonaktif); ?></div>
            </div>
            <div class="taste-metric-icon" style="background:#FEF2F2; color:#DC2626;">
                <i class="bi bi-slash-circle-fill"></i>
            </div>
        </a>
    </div>

    <!-- Filter Control Card -->
    <div class="taste-filter-card">
        <form method="GET" action="index.php#customer-section" id="index-filter-form">
            <div class="row g-2.5 align-items-end mb-2.5">
                <!-- Search Input -->
                <div class="col-lg-4 col-md-12 col-12">
                    <label for="search" class="taste-filter-label">
                        <i class="bi bi-search text-primary"></i> Cari Toko / PIC / No HP / Sumber
                    </label>
                    <div class="taste-input-group">
                        <i class="bi bi-search taste-input-icon"></i>
                        <input type="text" name="search" id="search" class="taste-input" placeholder="Ketik nama toko, PIC, no telp, atau sumber..." value="<?php echo htmlspecialchars($search_keyword); ?>">
                    </div>
                </div>

                <!-- Filter Kota -->
                <div class="col-lg-3 col-md-4 col-12">
                    <label for="filter_kota" class="taste-filter-label">
                        <i class="bi bi-geo-alt-fill text-danger"></i> Kota / Daerah
                    </label>
                    <select name="filter_kota" id="filter_kota" class="form-select taste-select">
                        <option value="">Semua Daerah / Kota</option>
                        <optgroup label="📍 REGION & PROVINSI">
                            <option value="Jawa Barat" <?php if ($filter_kota === 'Jawa Barat') echo 'selected'; ?>>🏞️ Jawa Barat</option>
                            <option value="Jawa Tengah" <?php if ($filter_kota === 'Jawa Tengah') echo 'selected'; ?>>🏯 Jawa Tengah</option>
                            <option value="Jawa Timur" <?php if ($filter_kota === 'Jawa Timur') echo 'selected'; ?>>🌊 Jawa Timur</option>
                            <option value="Jakarta Timur" <?php if ($filter_kota === 'Jakarta Timur') echo 'selected'; ?>>📍 Jakarta Timur</option>
                            <option value="Jakarta Barat" <?php if ($filter_kota === 'Jakarta Barat') echo 'selected'; ?>>📍 Jakarta Barat</option>
                            <option value="Jakarta Selatan" <?php if ($filter_kota === 'Jakarta Selatan') echo 'selected'; ?>>📍 Jakarta Selatan</option>
                            <option value="Jakarta Utara" <?php if ($filter_kota === 'Jakarta Utara') echo 'selected'; ?>>📍 Jakarta Utara</option>
                            <option value="Jakarta Pusat" <?php if ($filter_kota === 'Jakarta Pusat') echo 'selected'; ?>>📍 Jakarta Pusat</option>
                            <option value="Jakarta" <?php if ($filter_kota === 'Jakarta') echo 'selected'; ?>>🏢 DKI Jakarta (Semua)</option>
                            <option value="Banten" <?php if ($filter_kota === 'Banten') echo 'selected'; ?>>🏙️ Banten</option>
                            <option value="Yogyakarta" <?php if ($filter_kota === 'Yogyakarta') echo 'selected'; ?>>🏰 DI Yogyakarta</option>
                            <option value="Sumatera Utara" <?php if ($filter_kota === 'Sumatera Utara') echo 'selected'; ?>>🌲 Sumatera Utara</option>
                            <option value="Sumatera Selatan" <?php if ($filter_kota === 'Sumatera Selatan') echo 'selected'; ?>>🌴 Sumatera Selatan</option>
                            <option value="Riau" <?php if ($filter_kota === 'Riau') echo 'selected'; ?>>🌴 Riau & Kep. Riau</option>
                            <option value="Lampung" <?php if ($filter_kota === 'Lampung') echo 'selected'; ?>>🐘 Lampung</option>
                            <option value="Bali" <?php if ($filter_kota === 'Bali') echo 'selected'; ?>>🏝️ Bali & Nusa Tenggara</option>
                            <option value="Kalimantan" <?php if ($filter_kota === 'Kalimantan') echo 'selected'; ?>>🌲 Kalimantan</option>
                            <option value="Sulawesi" <?php if ($filter_kota === 'Sulawesi') echo 'selected'; ?>>🏝️ Sulawesi</option>
                        </optgroup>
                        <optgroup label="🏙️ DAFTAR KOTA">
                            <?php foreach ($cities as $city): ?>
                                <option value="<?php echo htmlspecialchars($city); ?>" <?php if ($filter_kota === $city) echo 'selected'; ?>>
                                    🏙️ <?php echo htmlspecialchars($city); ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    </select>
                </div>

                <!-- Filter Kategori -->
                <div class="col-lg-2 col-md-4 col-12">
                    <label for="filter_kategori" class="taste-filter-label">
                        <i class="bi bi-tags-fill text-primary"></i> Kategori
                    </label>
                    <select name="filter_kategori" id="filter_kategori" class="form-select taste-select">
                        <option value="">Semua Kategori</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat); ?>" <?php if ($filter_kategori === $cat) echo 'selected'; ?>>
                                🏷️ <?php echo htmlspecialchars($cat); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Filter Sumber Leads (Sosial Media / Web Event) -->
                <div class="col-lg-3 col-md-4 col-12">
                    <label for="filter_sumber" class="taste-filter-label">
                        <i class="bi bi-broadcast-pin text-purple" style="color:#7C3AED;"></i> Sumber Leads
                    </label>
                    <select name="filter_sumber" id="filter_sumber" class="form-select taste-select">
                        <option value="">Semua Sumber Leads</option>
                        <option value="__EMPTY__" <?php if ($filter_sumber === '__EMPTY__') echo 'selected'; ?>>— Belum Diisi —</option>
                        <?php foreach ($lead_source_groups as $grpName => $grpItems): ?>
                            <optgroup label="<?php echo htmlspecialchars($grpName); ?>">
                                <?php foreach ($grpItems as $srcItem): ?>
                                    <option value="<?php echo htmlspecialchars($srcItem); ?>" <?php if ($filter_sumber === $srcItem) echo 'selected'; ?>>
                                        <?php echo htmlspecialchars($srcItem); ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                        <?php if (!empty($custom_sumber_list)): ?>
                            <optgroup label="Sumber Khusus / Event Lain">
                                <?php foreach ($custom_sumber_list as $cSrc): ?>
                                    <option value="<?php echo htmlspecialchars($cSrc); ?>" <?php if ($filter_sumber === $cSrc) echo 'selected'; ?>>
                                        <?php echo htmlspecialchars($cSrc); ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                </div>
            </div>

            <div class="row g-2.5 align-items-end">
                <!-- Filter Sales -->
                <?php if ($_SESSION['role'] !== 'sales'): ?>
                <div class="col-lg-2 col-md-4 col-12">
                    <label for="filter_sales" class="taste-filter-label">
                        <i class="bi bi-person-badge-fill text-info"></i> Sales PIC
                    </label>
                    <select name="filter_sales" id="filter_sales" class="form-select taste-select">
                        <option value="">Semua Sales</option>
                        <?php foreach ($all_sales as $s): ?>
                            <option value="<?php echo $s['id']; ?>" <?php if ($filter_sales === intval($s['id'])) echo 'selected'; ?>>
                                👤 <?php echo htmlspecialchars($s['nama_lengkap']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <!-- Filter Status Follow Up -->
                <div class="<?php echo ($_SESSION['role'] !== 'sales') ? 'col-lg-2 col-md-4' : 'col-lg-3 col-md-4'; ?> col-12">
                    <label for="filter_fu" class="taste-filter-label">
                        <i class="bi bi-telephone-outbound-fill text-success"></i> Status Follow Up
                    </label>
                    <select name="filter_fu" id="filter_fu" class="form-select taste-select">
                        <option value="">Semua Status FU</option>
                        <option value="sudah" <?php if ($filter_fu === 'sudah') echo 'selected'; ?>>✅ Sudah Di-FU</option>
                        <option value="belum" <?php if ($filter_fu === 'belum') echo 'selected'; ?>>⏳ Belum Di-FU</option>
                    </select>
                </div>

                <!-- Filter Status Aktif / Non-Aktif -->
                <div class="<?php echo ($_SESSION['role'] !== 'sales') ? 'col-lg-3 col-md-4' : 'col-lg-3 col-md-4'; ?> col-12">
                    <label for="filter_aktif" class="taste-filter-label">
                        <i class="bi bi-activity text-danger"></i> Status Customer
                    </label>
                    <select name="filter_aktif" id="filter_aktif" class="form-select taste-select">
                        <option value="">Semua (Aktif &amp; Non-Aktif)</option>
                        <option value="aktif" <?php if ($filter_aktif === 'aktif') echo 'selected'; ?>>✅ Customer Aktif</option>
                        <option value="nonaktif" <?php if ($filter_aktif === 'nonaktif') echo 'selected'; ?>>🚫 Tidak Aktif / Tutup</option>
                    </select>
                </div>

                <!-- Entri Per Halaman -->
                <div class="<?php echo ($_SESSION['role'] !== 'sales') ? 'col-lg-2 col-md-6' : 'col-lg-2 col-md-4'; ?> col-12">
                    <label for="limit" class="taste-filter-label">
                        <i class="bi bi-layers-fill text-primary"></i> Entri Per Halaman
                    </label>
                    <select name="limit" id="limit" class="form-select taste-select">
                        <option value="20" <?php if ($limit == 20) echo 'selected'; ?>>20 data</option>
                        <option value="25" <?php if ($limit == 25) echo 'selected'; ?>>25 data</option>
                        <option value="50" <?php if ($limit == 50) echo 'selected'; ?>>50 data</option>
                        <option value="100" <?php if ($limit == 100) echo 'selected'; ?>>100 data</option>
                    </select>
                </div>

                <!-- Action Buttons -->
                <div class="<?php echo ($_SESSION['role'] !== 'sales') ? 'col-lg-3 col-md-6' : 'col-lg-4 col-md-12'; ?> col-12 d-flex gap-2">
                    <button type="submit" class="taste-btn-apply flex-grow-1">
                        <i class="bi bi-funnel-fill"></i> Terapkan Filter
                    </button>
                    <?php if (!empty($search_keyword) || !empty($filter_kota) || !empty($filter_kategori) || !empty($filter_sumber) || !empty($filter_aktif) || $filter_sales > 0 || !empty($filter_fu) || $limit != 25): ?>
                        <a href="index.php#customer-section" class="taste-btn-reset" title="Reset Filter">
                            <i class="bi bi-arrow-counterclockwise"></i> Reset
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <div id="notification" class="alert" style="display:none;"></div>

    <!-- Data Table Card Container -->
    <div class="taste-table-card">
        <div class="taste-table-responsive" id="customer-table-container">
            <table class="table align-middle taste-table mb-0">
                <thead>
                    <tr>
                        <th class="th-col-check">
                            <input type="checkbox" class="form-check-input" id="checkAllBroadcast" title="Pilih Semua di Halaman Ini" style="cursor: pointer; width: 15px; height: 15px;">
                        </th>
                        <th class="th-col-no">NO.</th>
                        <th style="min-width: 195px;">NAMA TOKO</th>
                        <th style="min-width: 185px;">PIC &amp; KONTAK</th>
                        <th style="min-width: 92px;">KATEGORI</th>
                        <th style="min-width: 145px;">SUMBER LEADS</th>
                        <th style="min-width: 95px;">KOTA</th>
                        <th style="min-width: 120px;">SALES</th>
                        <th class="text-center" style="width: 52px;">FU</th>
                        <th class="text-center" style="width: 72px;">KANDIDAT</th>
                        <th class="text-center" style="width: 60px;">DEAL</th>
                        <th class="text-center" style="width: 78px;" title="Tandai jika customer sudah tidak aktif / tutup">NON-AKTIF</th>
                        <th class="text-center" style="width: 52px;">MAPS</th>
                        <th class="text-center" style="width: 146px;">AKSI</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($customers)): ?>
                        <?php $rowIdx = 0; foreach ($customers as $customer): $rowIdx++; ?>
                        <?php
                        $pics = !empty($customer['all_pics']) ? explode('||', $customer['all_pics']) : [];
                        $phones = !empty($customer['all_phones']) ? explode('||', $customer['all_phones']) : [];
                        $primary_phone = '';
                        $primary_pic = '';
                        if (!empty($phones)) {
                            foreach ($phones as $k => $ph) {
                                $cleanPh = preg_replace('/[^0-9]/', '', $ph);
                                if (strlen($cleanPh) >= 9) {
                                    $primary_phone = $cleanPh;
                                    $primary_pic = $pics[$k] ?? '';
                                    break;
                                }
                            }
                        }
                        if (empty($primary_pic) && !empty($pics)) $primary_pic = $pics[0];
                        if (empty($primary_phone) && !empty($phones)) $primary_phone = preg_replace('/[^0-9]/', '', $phones[0]);
                        $city_val = trim($customer['all_cities'] ?? '-');
                        $is_inactive = (($customer['tidak_aktif'] ?? 'N') === 'Y');
                        ?>
                        <tr id="customer-row-<?php echo $customer['id']; ?>" class="<?php echo $is_inactive ? 'row-customer-inactive' : ''; ?>">
                            <td class="td-col-check text-center">
                                <input type="checkbox" class="form-check-input row-broadcast-check"
                                       value="<?php echo $customer['id']; ?>"
                                       data-id="<?php echo $customer['id']; ?>"
                                       data-toko="<?php echo htmlspecialchars($customer['nama_toko']); ?>"
                                       data-pic="<?php echo htmlspecialchars($primary_pic); ?>"
                                       data-phone="<?php echo htmlspecialchars($primary_phone); ?>"
                                       data-city="<?php echo htmlspecialchars($city_val); ?>"
                                       data-sales="<?php echo htmlspecialchars($customer['nama_sales'] ?? 'Sales Loewix'); ?>"
                                       style="cursor: pointer; width: 15px; height: 15px;"
                                       <?php echo empty($primary_phone) ? 'disabled title="Customer ini tidak memiliki nomor WhatsApp"' : 'title="Pilih untuk WhatsApp Broadcast"'; ?>>
                            </td>
                            <td class="td-col-no"><?php echo number_format($offset + $rowIdx); ?></td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="taste-shop-icon"><i class="bi bi-shop"></i></div>
                                    <div class="d-flex align-items-center flex-wrap gap-1">
                                        <div class="taste-shop-name"><?php echo htmlspecialchars($customer['nama_toko']); ?></div>
                                        <span class="taste-inactive-tag <?php echo $is_inactive ? '' : 'd-none'; ?>">NON-AKTIF</span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php
                                $pics = !empty($customer['all_pics']) ? explode('||', $customer['all_pics']) : [];
                                $phones = !empty($customer['all_phones']) ? explode('||', $customer['all_phones']) : [];
                                if (!empty($pics)) {
                                    foreach ($pics as $key => $pic_name) {
                                        $phone_number = $phones[$key] ?? '';
                                        $display_pic = trim($pic_name);
                                        $show_name = ($display_pic !== '' && strtolower($display_pic) !== 'unknown' && strtolower($display_pic) !== strtolower(trim($customer['nama_toko'])));
                                        
                                        echo '<div class="d-flex align-items-center flex-wrap gap-1" style="margin: 1px 0;">';
                                        if ($show_name) {
                                            echo '<span class="fw-semibold text-dark" style="font-size:11.5px;">' . htmlspecialchars($display_pic) . '</span>';
                                        }
                                        if (!empty($phone_number)) {
                                            $cleaned_tel = preg_replace('/[^0-9]/', '', $phone_number);
                                            $wa_number = (substr($cleaned_tel, 0, 1) === '0') ? '62' . substr($cleaned_tel, 1) : $cleaned_tel;
                                            echo '<a href="https://wa.me/' . $wa_number . '" target="_blank" class="taste-wa-pill"><i class="bi bi-whatsapp"></i> ' . htmlspecialchars($phone_number) . '</a>';
                                        }
                                        echo '</div>';
                                    }
                                } else { echo '<span class="text-muted">-</span>'; }
                                ?>
                            </td>
                            <td>
                                <span class="taste-category-pill"><?php echo htmlspecialchars($customer['kategori'] ?? '-'); ?></span>
                            </td>
                            <td>
                                <?php
                                $srcVal = trim((string)($customer['sumber_leads'] ?? ''));
                                $srcMeta = loewix_lead_source_style($srcVal);
                                $can_edit_source = ($_SESSION['role'] == 'superadmin') || ($_SESSION['role'] == 'sales' && $_SESSION['user_id'] == $customer['sales_id']);
                                if ($can_edit_source):
                                    $isCustomSrc = ($srcVal !== '' && !in_array($srcVal, $lead_source_presets, true));
                                ?>
                                    <select class="form-select form-select-sm taste-source-select"
                                            data-customer-id="<?php echo $customer['id']; ?>"
                                            data-prev="<?php echo htmlspecialchars($srcVal); ?>"
                                            title="<?php echo $srcVal !== '' ? 'Sumber: ' . htmlspecialchars($srcVal) . ' (klik untuk ubah)' : 'Pilih asal leads (Sosial Media / Web Event)'; ?>"
                                            style="background-color: <?php echo $srcMeta['bg']; ?>; color: <?php echo $srcMeta['color']; ?>; border-color: <?php echo $srcMeta['border']; ?>;">
                                        <option value="">-- Pilih Sumber --</option>
                                        <?php if ($isCustomSrc): ?>
                                            <option value="<?php echo htmlspecialchars($srcVal); ?>" selected><?php echo htmlspecialchars($srcVal); ?></option>
                                        <?php endif; ?>
                                        <?php foreach ($lead_source_groups as $grpLabel => $grpOpts): ?>
                                            <optgroup label="<?php echo htmlspecialchars($grpLabel); ?>">
                                                <?php foreach ($grpOpts as $opt): ?>
                                                    <option value="<?php echo htmlspecialchars($opt); ?>" <?php if ($srcVal === $opt) echo 'selected'; ?>>
                                                        <?php echo htmlspecialchars($opt); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </optgroup>
                                        <?php endforeach; ?>
                                        <option value="__CUSTOM__">✏️ Tulis Manual (Event/Sosmed)...</option>
                                    </select>
                                <?php else: ?>
                                    <?php if ($srcVal !== ''): ?>
                                        <span class="taste-source-pill" style="background: <?php echo $srcMeta['bg']; ?>; color: <?php echo $srcMeta['color']; ?>; border-color: <?php echo $srcMeta['border']; ?>;">
                                            <i class="bi <?php echo $srcMeta['icon']; ?>"></i>
                                            <span><?php echo htmlspecialchars($srcVal); ?></span>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php 
                                $city_val = trim($customer['all_cities'] ?? '');
                                if (!empty($city_val) && $city_val !== '-'): 
                                ?>
                                    <span class="taste-city-pill"><?php echo htmlspecialchars($city_val); ?></span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td style="white-space:nowrap;">
                                <?php if ($customer['nama_sales']): ?>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="taste-sales-badge"><?php echo strtoupper(substr($customer['nama_sales'], 0, 1)); ?></div>
                                        <span class="fw-semibold text-dark" style="font-size:12px;"><?php echo htmlspecialchars($customer['nama_sales']); ?></span>
                                    </div>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark fw-bold" style="font-size:10.5px; border-radius:3px;">Belum Di-assign</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <a href="followup_view.php?customer_id=<?php echo $customer['id']; ?>" title="<?php echo ($customer['total_fu_all_time'] > $customer['fu_count']) ? 'Di-FU sales saat ini: ' . $customer['fu_count'] . 'x (Total riwayat lama: ' . $customer['total_fu_all_time'] . 'x)' : 'Lihat Riwayat Follow Up (' . $customer['fu_count'] . ')'; ?>" class="text-decoration-none">
                                    <span class="taste-fu-pill <?php echo $customer['fu_count'] > 0 ? '' : 'empty'; ?>"><?php echo $customer['fu_count']; ?></span>
                                </a>
                            </td>
                            <td class="text-center">
                                <div class="form-check form-switch d-flex justify-content-center mb-0"><input class="form-check-input status-checkbox" type="checkbox" role="switch" data-type="kandidat" data-customer-id="<?php echo $customer['id']; ?>" <?php if ($customer['kandidat'] == 'Y') echo 'checked'; ?>></div>
                            </td>
                            <td class="text-center">
                               <div class="form-check form-switch d-flex justify-content-center mb-0"><input class="form-check-input status-checkbox" type="checkbox" role="switch" data-type="deal" data-customer-id="<?php echo $customer['id']; ?>" <?php if ($customer['deal'] == 'Y') echo 'checked'; ?>></div>
                            </td>
                            <td class="text-center">
                                <div class="form-check form-switch d-flex justify-content-center mb-0">
                                    <input class="form-check-input status-checkbox switch-inactive" type="checkbox" role="switch" data-type="tidak_aktif" data-customer-id="<?php echo $customer['id']; ?>" title="Tandai jika customer sudah tidak aktif / tutup" <?php if ($is_inactive) echo 'checked'; ?>>
                                </div>
                            </td>
                            <td class="text-center">
                                <?php if (!empty($customer['primary_map_link'])): ?>
                                    <a href="<?php echo htmlspecialchars($customer['primary_map_link']); ?>" target="_blank" class="taste-icon-btn map" title="Buka di Google Maps"><i class="bi bi-geo-alt-fill"></i></a>
                                <?php else: ?>
                                    <button class="taste-icon-btn map-disabled" disabled title="Tidak ada koordinat maps"><i class="bi bi-geo-alt"></i></button>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <div class="d-flex justify-content-center align-items-center gap-1" style="white-space:nowrap;">
                                    <a href="followup_add.php?customer_id=<?php echo $customer['id']; ?>" class="btn-quick-fu" title="Tambah Follow Up Baru">+ FU</a>
                                    <a href="followup_view.php?customer_id=<?php echo $customer['id']; ?>" class="taste-icon-btn view" title="Lihat Riwayat Follow Up"><i class="bi bi-eye-fill"></i></a>
                                    <?php 
                                    $can_edit_delete = ($_SESSION['role'] == 'superadmin') || ($_SESSION['role'] == 'sales' && $_SESSION['user_id'] == $customer['sales_id']);
                                    if ($can_edit_delete): 
                                    ?>
                                        <a href="customer_edit.php?id=<?php echo $customer['id']; ?>" class="taste-icon-btn edit" title="Edit Customer"><i class="bi bi-pencil-fill"></i></a>
                                        <a href="customer_delete.php?id=<?php echo $customer['id']; ?>" class="taste-icon-btn delete" title="Hapus Customer" onclick="return confirm('Yakin hapus customer ini?')"><i class="bi bi-trash-fill"></i></a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="14" class="text-center p-4 text-muted">Belum ada data customer yang sesuai dengan filter ini.</td></tr>
                        <?php endif; ?>
                </tbody>
            </table>
        </div>
        <!-- Pagination Footer (Accurate Status Bar Style) -->
        <div class="card-footer py-2 px-3 border-top d-flex flex-wrap align-items-center justify-content-between gap-2" style="background: #F1F5F9; border-top-color: #CBD5E1 !important;">
            <div class="small text-muted fw-semibold">
                Menampilkan <span class="text-dark fw-bold"><?php echo number_format($offset + 1); ?> - <?php echo number_format(min($offset + $limit, $total_records)); ?></span> dari <span class="text-primary fw-bold"><?php echo number_format($total_records); ?></span> customer
            </div>
            <?php if ($total_pages > 1): ?>
            <nav>
                <ul class="pagination pagination-sm mb-0 gap-1">
                    <?php
                    $link_base_params = [
                        'filter_kota' => $filter_kota,
                        'filter_kategori' => $filter_kategori,
                        'filter_sumber' => $filter_sumber,
                        'filter_aktif' => $filter_aktif,
                        'filter_sales' => $filter_sales,
                        'filter_fu' => $filter_fu,
                        'search' => $search_keyword,
                        'limit' => $limit
                    ];
                    
                    if ($page > 1):
                        $prev_params = array_merge($link_base_params, ['page' => $page - 1]);
                    ?>
                        <li class="page-item"><a class="page-link px-3 py-1.5 rounded-3 fw-bold border bg-light text-dark" href="index.php?<?php echo http_build_query($prev_params); ?>#customer-section"><i class="bi bi-chevron-left me-1"></i> Sebelumnya</a></li>
                    <?php endif; ?>

                    <?php
                    $start_p = max(1, $page - 2);
                    $end_p = min($total_pages, $page + 2);
                    for ($p = $start_p; $p <= $end_p; $p++):
                        $p_params = array_merge($link_base_params, ['page' => $p]);
                        $is_act = ($p == $page);
                    ?>
                        <li class="page-item">
                            <a class="page-link px-3 py-1.5 rounded-3 fw-bold border <?php echo $is_act ? 'bg-primary text-white border-primary shadow-sm' : 'bg-white text-dark'; ?>" href="index.php?<?php echo http_build_query($p_params); ?>#customer-section">
                                <?php echo $p; ?>
                            </a>
                        </li>
                    <?php endfor; ?>

                    <?php
                    if ($page < $total_pages):
                        $next_params = array_merge($link_base_params, ['page' => $page + 1]);
                    ?>
                        <li class="page-item"><a class="page-link px-3 py-1.5 rounded-3 fw-bold border bg-light text-dark" href="index.php?<?php echo http_build_query($next_params); ?>#customer-section">Selanjutnya <i class="bi bi-chevron-right ms-1"></i></a></li>
                    <?php endif; ?>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal View Question & Answers -->
<div class="modal fade" id="viewQuestionModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content" style="border-radius:16px; border:none; overflow:hidden; box-shadow:0 20px 40px rgba(0,0,0,0.15);">
      <div class="modal-header" style="background:#0F172A; color:#FFF;">
        <h5 class="modal-title fw-bold" id="q-modal-title" style="font-size:15px;"></h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-4">
        <div class="bg-light rounded-3 p-3 mb-3 border">
            <p class="mb-2 fw-semibold text-dark" id="q-modal-body" style="font-size:14px; line-height:1.6;"></p>
            <div class="question-meta"><i class="bi bi-person-fill text-primary"></i> Ditanyakan oleh <span id="q-modal-author" class="fw-bold text-dark"></span> pada <span id="q-modal-date"></span></div>
        </div>
        <hr class="my-3">
        <h6 class="fw-bold mb-3 text-dark" style="font-size:14px;"><i class="bi bi-chat-square-text-fill text-primary me-2"></i>Jawaban Tim Sales</h6>
        <div id="q-modal-answers-list"></div>
        <form class="add-answer-form mt-4 bg-white p-3 border rounded-3">
            <input type="hidden" id="q-modal-question-id" name="question_id">
            <div class="mb-3">
                <label class="form-label fw-bold text-dark" style="font-size:13px;">Tulis Jawaban Anda</label>
                <textarea name="body" class="form-control" rows="3" placeholder="Bantu rekan sales Anda dengan jawaban yang jelas..." required></textarea>
            </div>
            <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3 fw-bold"><i class="bi bi-send-fill me-1"></i> Kirim Jawaban</button>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- Modal Add Question -->
<div class="modal fade" id="addQuestionModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:16px; border:none; overflow:hidden; box-shadow:0 20px 40px rgba(0,0,0,0.15);">
      <div class="modal-header" style="background:#0F172A; color:#FFF;">
        <h5 class="modal-title fw-bold" style="font-size:15px;"><i class="bi bi-plus-circle-fill text-primary me-2"></i>Buat Pertanyaan Baru</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-4">
        <form id="addQuestionForm">
          <input type="hidden" name="action" value="add_question">
          <div class="mb-3">
            <label for="q_title" class="form-label fw-bold text-dark" style="font-size:13px;">Judul Pertanyaan</label>
            <input type="text" class="form-control fw-semibold" id="q_title" name="title" placeholder="mis. Password standar IP CAM Loewix?" required style="border-radius:10px;">
          </div>
          <div class="mb-3">
            <label for="q_body" class="form-label fw-bold text-dark" style="font-size:13px;">Detail Pertanyaan</label>
            <textarea class="form-control fw-medium" id="q_body" name="body" rows="4" placeholder="Jelaskan detail pertanyaan Anda..." style="border-radius:10px;"></textarea>
          </div>
        </form>
      </div>
      <div class="modal-footer border-top-0 pt-0">
        <button type="button" class="btn btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
        <button type="submit" form="addQuestionForm" class="btn btn-primary rounded-pill px-4 fw-bold"><i class="bi bi-send-fill me-1"></i> Kirim Pertanyaan</button>
      </div>
    </div>
  </div>
</div>

<!-- Floating Action Bar for Selected Broadcast -->
<div id="floatingBroadcastBar" class="floating-broadcast-bar" style="display:none;">
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-success rounded-pill px-3 py-1.5 fw-bold" id="floatingSelectedBadge" style="font-size: 12px;">0 Toko Terpilih</span>
        <span class="text-white-50 small d-none d-md-inline" style="font-size: 12px;">Siap untuk WhatsApp broadcast</span>
    </div>
    <div class="d-flex align-items-center gap-2">
        <button type="button" class="btn btn-sm btn-outline-light rounded-pill px-3 fw-semibold" style="font-size: 12px;" onclick="clearSelectedBroadcast()">
            Batal
        </button>
        <button type="button" class="btn btn-sm btn-success rounded-pill px-3.5 py-1.5 fw-bold shadow-sm d-inline-flex align-items-center gap-1.5" style="font-size: 12.5px;" onclick="openBroadcastModal('selected')">
            <i class="bi bi-whatsapp"></i> Broadcast WA Terpilih
        </button>
    </div>
</div>

<!-- Modal WhatsApp Broadcast & Mass Follow-Up (Apple HIG × HarmonyOS Next UI) -->
<div class="modal fade" id="modalWaBroadcast" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content wa-apple-shell">

      <!-- Modal Header -->
      <div class="wa-apple-header">
        <div class="d-flex align-items-center" style="gap: 14px;">
          <div class="wa-apple-appicon">
            <i class="bi bi-whatsapp"></i>
          </div>
          <div>
            <h5 class="wa-apple-title">WhatsApp Broadcast &amp; Smart Anti-Ban Engine</h5>
            <span class="wa-apple-subtitle">OpenWA Self-Hosted (8 Lapis Anti-Ban &amp; Rotasi Multi-Sales) &bull; Asisten 1-Klik</span>
          </div>
        </div>
        <button type="button" class="wa-apple-close" data-bs-dismiss="modal" id="btnCloseBroadcastModal" aria-label="Tutup">
          <i class="bi bi-x-lg"></i>
        </button>
      </div>

      <!-- Modal Body -->
      <div class="modal-body wa-apple-body">

        <!-- Screen 1: Konfigurasi & Draft Pesan -->
        <div id="broadcastSetupScreen">
          <div class="row g-4">

            <!-- Kolom Kiri: Form Target, Pesan & Metode -->
            <div class="col-lg-7 col-12">
              <div class="wa-apple-stack">

                <!-- 1. Pilihan Sasaran Target -->
                <div class="wa-harmony-card">
                  <div class="wa-sec-head">
                    <div class="wa-sec-title-wrap">
                      <span class="wa-sec-step blue">01</span>
                      <span class="wa-sec-title">Sasaran Target Penerima</span>
                    </div>
                    <span class="wa-pill-blue" id="badgeTargetSummary">0 Target Siap</span>
                  </div>

                  <div class="wa-tile-grid-2">
                    <div class="target-option-card active" id="cardTargetSelected" onclick="setBroadcastTargetMode('selected')">
                      <input class="wa-native-radio-hidden" type="radio" name="target_mode" id="targetModeSelected" value="selected" checked onchange="handleTargetModeChange()">
                      <span class="wa-radio-dot"></span>
                      <div class="overflow-hidden">
                        <div class="wa-tile-title text-truncate">Toko Terpilih</div>
                        <div class="wa-tile-desc"><span id="txtCountSelected" class="fw-bold" style="color:#0071E3;">0</span> toko dicentang di tabel</div>
                      </div>
                    </div>
                    <div class="target-option-card" id="cardTargetFilter" onclick="setBroadcastTargetMode('filter')">
                      <input class="wa-native-radio-hidden" type="radio" name="target_mode" id="targetModeFilter" value="filter" onchange="handleTargetModeChange()">
                      <span class="wa-radio-dot"></span>
                      <div class="overflow-hidden">
                        <div class="wa-tile-title text-truncate">Sesuai Filter Halaman</div>
                        <div class="wa-tile-desc">Maks. 100 toko per antrean</div>
                      </div>
                    </div>
                  </div>

                  <div id="targetWarningNoPhone" class="d-none mt-2 px-3 py-2 rounded-3" style="background:#FFFBEB; border:1px solid #FDE68A; color:#92400E; font-size:11.5px;">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>Beberapa toko yang belum memiliki nomor WA akan dilewati otomatis.
                  </div>
                </div>

                <!-- 2. Template Cepat, Tag Variabel & Spintax Anti-Ban -->
                <div class="wa-harmony-card">
                  <div class="wa-sec-head">
                    <div class="wa-sec-title-wrap">
                      <span class="wa-sec-step green">02</span>
                      <span class="wa-sec-title">Template &amp; Spintax Anti-Duplikat</span>
                    </div>
                    <div style="min-width: 210px; max-width: 255px;">
                      <select class="form-select wa-apple-select" id="selectQuickTemplate" onchange="applyQuickTemplate()">
                        <option value="">Pilih Template Cepat…</option>
                        <option value="1">Template 1: Sapaan &amp; Katalog</option>
                        <option value="2">Template 2: Follow Up Promo</option>
                        <option value="3">Template 3: Mitra Installer</option>
                      </select>
                    </div>
                  </div>

                  <div class="mb-3">
                    <div class="mb-2" style="font-size: 11.5px; color: #6E6E73; font-weight: 500;">
                      Sisipkan variabel &amp; variasi acak Spintax <code style="color:#059669; background:rgba(16,185,129,0.1); padding:1px 6px; border-radius:5px;">{A|B|C}</code> agar tiap pesan unik:
                    </div>
                    <div class="wa-tags-wrap">
                      <button type="button" class="tag-var-pill" onclick="insertVariableTag('{nama_toko}')">
                        <i class="bi bi-shop"></i> {nama_toko}
                      </button>
                      <button type="button" class="tag-var-pill pill-pic" onclick="insertVariableTag('{nama_pic}')">
                        <i class="bi bi-person-fill"></i> {nama_pic}
                      </button>
                      <button type="button" class="tag-var-pill pill-kota" onclick="insertVariableTag('{kota}')">
                        <i class="bi bi-geo-alt-fill"></i> {kota}
                      </button>
                      <button type="button" class="tag-var-pill pill-sales" onclick="insertVariableTag('{nama_sales}')">
                        <i class="bi bi-briefcase-fill"></i> {nama_sales}
                      </button>
                      <button type="button" class="tag-var-pill pill-waktu" onclick="insertVariableTag('{salam_waktu}')">
                        <i class="bi bi-clock-fill"></i> {salam_waktu}
                      </button>
                      <button type="button" class="tag-var-pill spintax" onclick="insertVariableTag('{Halo|Selamat {salam_waktu}|Permisi|Salam kenal}')" title="Sisipkan variasi sapaan acak otomatis">
                        <i class="bi bi-shuffle"></i> + Spintax Sapaan
                      </button>
                    </div>
                  </div>

                  <div>
                    <div class="wa-composer-shell">
                      <!-- Bagian Pembuka Terkunci (Otomatis & Tidak Bisa Dihapus Sales) -->
                      <div class="wa-locked-header" title="Bagian pembuka ini terkunci otomatis agar setiap toko mendapat nama toko & nama sales yang tepat">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                          <span class="wa-lock-pill">
                            <i class="bi bi-lock-fill"></i> Pembuka Otomatis (Terkunci)
                          </span>
                          <span style="font-size: 10.5px; color: #475569; font-weight: 600;">
                            Tidak dapat dihapus &bull; Otomatis mengikuti tiap toko
                          </span>
                        </div>
                        <div class="wa-locked-lines">
                          <div>
                            <span class="wa-locked-spintax">{Halo | Selamat {salam_waktu} | Permisi}</span>
                            <span class="wa-locked-token">{nama_pic}</span>
                            dari
                            <span class="wa-locked-token">*{nama_toko}*</span> 👋
                          </div>
                          <div>
                            <span class="wa-locked-spintax">{Perkenalkan, saya | Saya}</span>
                            <span class="wa-locked-token">*{nama_sales}*</span>
                            dari
                            <span class="wa-locked-token">*Loewix CCTV Official*</span>.
                          </div>
                        </div>
                      </div>
                      <!-- Bagian Isi Pesan (Bebas Diedit Sales) -->
                      <textarea id="broadcastMessageText" class="form-control wa-apple-textarea" rows="4" placeholder="Tulis isi pesan / promo Anda di sini… (Sapaan nama toko &amp; nama sales di atas sudah terpasang otomatis)"></textarea>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mt-2 px-1">
                      <span style="font-size: 11px; color: #64748B;">
                        Format: <code style="color:#475569;">*tebal*</code> &bull; <code style="color:#475569;">_miring_</code> &bull; Spintax: <code style="color:#059669;">{opsi1|opsi2}</code>
                      </span>
                      <span id="txtCharCount" style="font-size: 11px; font-weight: 700; color: #475569; background:#F1F5F9; padding:2px 9px; border-radius:999px;">0 karakter</span>
                    </div>
                  </div>

                  <!-- Lampiran Gambar Brosur / Katalog (Opsional) -->
                  <div class="mt-3 pt-3" style="border-top: 1px solid rgba(15, 23, 42, 0.06);">
                    <input type="file" id="broadcastMediaInput" class="d-none" accept="image/jpeg,image/png,image/webp" onchange="onBroadcastMediaInputChange(this)">

                    <div id="waMediaDropzone" class="wa-media-dropzone" onclick="document.getElementById('broadcastMediaInput').click()">
                      <div class="d-flex align-items-center overflow-hidden" style="gap: 11px;">
                        <div class="wa-media-icon-box">
                          <i class="bi bi-image-fill"></i>
                        </div>
                        <div class="overflow-hidden">
                          <div class="wa-tile-title text-truncate">Lampirkan Gambar Brosur / Katalog <span style="color:#86868B; font-weight:500;">(Opsional)</span></div>
                          <div class="wa-tile-desc text-truncate">Format JPG, PNG, WEBP &bull; Maks. 5 MB &bull; Teks di atas otomatis jadi caption</div>
                        </div>
                      </div>
                      <span class="wa-media-pick-pill"><i class="bi bi-upload me-1"></i>Pilih Brosur</span>
                    </div>

                    <div id="waMediaPreviewCard" class="wa-media-attached d-none">
                      <div class="d-flex align-items-center overflow-hidden" style="gap: 11px;">
                        <img id="waMediaThumbImg" class="wa-media-thumb" src="" alt="Brosur">
                        <div class="overflow-hidden">
                          <div class="wa-tile-title text-truncate" id="waMediaFileName">brosur.jpg</div>
                          <div class="d-flex align-items-center flex-wrap mt-1" style="gap: 6px;">
                            <span id="waMediaFileSize" style="font-size: 10.5px; color: #6E6E73; font-weight: 600;">0 KB</span>
                            <span id="waMediaStatusBadge" class="badge rounded-pill" style="background:rgba(16,185,129,0.14); color:#047857; font-size:10px; font-weight:700; padding:3px 8px;">Siap dikirim</span>
                          </div>
                        </div>
                      </div>
                      <div class="d-flex align-items-center flex-shrink-0" style="gap: 6px;">
                        <button type="button" class="wa-media-action-btn" onclick="document.getElementById('broadcastMediaInput').click()">Ganti</button>
                        <button type="button" class="wa-media-remove-btn" onclick="clearBroadcastMedia()" title="Hapus gambar brosur">
                          <i class="bi bi-x-lg"></i>
                        </button>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- 3. Metode Pengiriman: OpenWA Anti-Ban Pro vs Asisten 1-Klik vs Fonnte -->
                <div class="wa-harmony-card">
                  <div class="wa-sec-head">
                    <div class="wa-sec-title-wrap">
                      <span class="wa-sec-step emerald">03</span>
                      <span class="wa-sec-title">Mesin Pengirim &amp; Proteksi Anti-Ban</span>
                    </div>
                    <span class="badge rounded-pill bg-light text-secondary border px-3 py-1" id="openwaModalHealthPill" style="font-size: 11px; font-weight: 600;">
                      <span class="spinner-border spinner-border-sm me-1" style="width:9px;height:9px;"></span> Cek OpenWA…
                    </span>
                  </div>

                  <div class="wa-tile-grid-3 mb-3">
                    <div class="target-option-card wa-method-tile active" id="cardMethodOpenwa" onclick="setBroadcastSendMethod('openwa')">
                      <input class="wa-native-radio-hidden" type="radio" name="send_method" id="sendMethodOpenwa" value="openwa" checked onchange="handleSendMethodChange()">
                      <div class="wa-method-head">
                        <div class="d-flex align-items-center" style="gap:8px;">
                          <span class="wa-method-icon openwa"><i class="bi bi-shield-lock-fill"></i></span>
                          <span class="wa-pro-tag">Pro</span>
                        </div>
                        <span class="wa-radio-dot"></span>
                      </div>
                      <div>
                        <div class="wa-tile-title" style="color:#047857;">OpenWA Anti-Ban</div>
                        <div class="wa-tile-desc">Rotasi nomor sales, pre-check WA, typing &amp; jeda acak.</div>
                      </div>
                    </div>

                    <div class="target-option-card wa-method-tile" id="cardMethodDirect" onclick="setBroadcastSendMethod('direct')">
                      <input class="wa-native-radio-hidden" type="radio" name="send_method" id="sendMethodDirect" value="direct" onchange="handleSendMethodChange()">
                      <div class="wa-method-head">
                        <span class="wa-method-icon direct"><i class="bi bi-whatsapp"></i></span>
                        <span class="wa-radio-dot"></span>
                      </div>
                      <div>
                        <div class="wa-tile-title" style="color:#0071E3;">Asisten 1-Klik</div>
                        <div class="wa-tile-desc">Manual via WA resmi. 0% risiko ban.</div>
                      </div>
                    </div>

                    <div class="target-option-card wa-method-tile" id="cardMethodGateway" onclick="setBroadcastSendMethod('gateway')">
                      <input class="wa-native-radio-hidden" type="radio" name="send_method" id="sendMethodGateway" value="gateway" onchange="handleSendMethodChange()">
                      <div class="wa-method-head">
                        <span class="wa-method-icon fonnte"><i class="bi bi-robot"></i></span>
                        <span class="wa-radio-dot"></span>
                      </div>
                      <div>
                        <div class="wa-tile-title">Fonnte</div>
                        <div class="wa-tile-desc">Gateway lama.</div>
                      </div>
                    </div>
                  </div>

                  <!-- Panel 8 Lapis Anti-Ban OpenWA -->
                  <div id="boxOpenwaSettings" class="pt-3" style="border-top: 1px solid rgba(15, 23, 42, 0.06);">
                    <div id="openwaSetupAlertModal" class="d-none mb-3 px-3 py-2 rounded-3" style="background:#FFFBEB; border:1px solid #FDE68A; color:#92400E; font-size:11.5px;">
                      <i class="bi bi-exclamation-triangle-fill me-2"></i>
                      <span id="openwaSetupAlertText">OpenWA belum siap.</span>
                      <?php if (strtolower(trim($_SESSION['role'] ?? '')) === 'superadmin'): ?>
                        <a href="wa_support_settings.php" class="fw-bold text-dark ms-1">Buka Pengaturan OpenWA &rarr;</a>
                      <?php endif; ?>
                    </div>

                    <div class="row g-3 mb-3">
                      <div class="col-sm-6 col-12">
                        <label class="wa-field-label" for="openwaSessionSelect">
                          <i class="bi bi-arrow-repeat" style="color:#059669;"></i>
                          <span>Nomor Pengirim (Multi-Session)</span>
                        </label>
                        <select id="openwaSessionSelect" class="form-select wa-apple-select">
                          <option value="auto_rotate" selected>Rotasi Otomatis Semua Nomor Ready (Paling Aman)</option>
                          <option value="my_sales">Khusus Nomor Sales Saya Saja</option>
                        </select>
                      </div>
                      <div class="col-sm-6 col-12">
                        <label class="wa-field-label" for="openwaPacingProfile">
                          <i class="bi bi-stopwatch-fill" style="color:#0071E3;"></i>
                          <span>Profil Jeda Acak &amp; Istirahat</span>
                        </label>
                        <select id="openwaPacingProfile" class="form-select wa-apple-select">
                          <option value="ultra" selected>Ultra Aman (25–50 dtk • Istirahat 3 mnt / 10 pesan)</option>
                          <option value="normal">Normal Aman (15–30 dtk • Istirahat 2 mnt / 15 pesan)</option>
                          <option value="fast">Cepat (8–18 dtk • Istirahat 1 mnt / 20 pesan)</option>
                        </select>
                      </div>
                    </div>

                    <!-- 6 Lapis Switch Ala iOS / HarmonyOS -->
                    <div class="wa-switch-panel">
                      <label class="wa-ios-switch-row" for="chkOpenwaPrecheck">
                        <span class="wa-ios-switch-label">Pre-Check Nomor WA (Skip mati)</span>
                        <span class="wa-ios-toggle">
                          <input type="checkbox" id="chkOpenwaPrecheck" checked>
                          <span class="wa-ios-slider"></span>
                        </span>
                      </label>

                      <label class="wa-ios-switch-row" for="chkOpenwaDedup">
                        <span class="wa-ios-switch-label">Anti-Spam Ganda (<span id="txtDedupDaysLabel">7</span> hari)</span>
                        <span class="wa-ios-toggle">
                          <input type="checkbox" id="chkOpenwaDedup" checked>
                          <span class="wa-ios-slider"></span>
                        </span>
                      </label>

                      <label class="wa-ios-switch-row" for="chkOpenwaTyping">
                        <span class="wa-ios-switch-label">Simulasi Mengetik (<code>typing…</code>)</span>
                        <span class="wa-ios-toggle">
                          <input type="checkbox" id="chkOpenwaTyping" checked>
                          <span class="wa-ios-slider"></span>
                        </span>
                      </label>

                      <label class="wa-ios-switch-row" for="chkOpenwaSpintax">
                        <span class="wa-ios-switch-label">Spintax + Hash Unik Tiap Pesan</span>
                        <span class="wa-ios-toggle">
                          <input type="checkbox" id="chkOpenwaSpintax" checked>
                          <span class="wa-ios-slider"></span>
                        </span>
                      </label>

                      <label class="wa-ios-switch-row" for="chkOpenwaLogFu">
                        <span class="wa-ios-switch-label">Catat Otomatis ke Follow-Up CRM</span>
                        <span class="wa-ios-toggle">
                          <input type="checkbox" id="chkOpenwaLogFu" checked>
                          <span class="wa-ios-slider"></span>
                        </span>
                      </label>

                      <label class="wa-ios-switch-row" for="chkOpenwaWorkHours">
                        <span class="wa-ios-switch-label">Kunci Jam Kerja (08:00–20:00)</span>
                        <span class="wa-ios-toggle">
                          <input type="checkbox" id="chkOpenwaWorkHours">
                          <span class="wa-ios-slider"></span>
                        </span>
                      </label>
                    </div>
                  </div>

                  <!-- Opsi Tambahan untuk Bot Gateway Fonnte (Legacy) -->
                  <div id="boxGatewaySettings" class="d-none pt-3 mt-1" style="border-top: 1px solid rgba(15, 23, 42, 0.06);">
                    <div class="row g-3 align-items-center">
                      <div class="col-sm-6 col-12">
                        <label class="wa-field-label" for="broadcastDelaySelect">
                          <i class="bi bi-hourglass-split text-secondary"></i>
                          <span>Jeda Aman Antar Pesan (Fonnte)</span>
                        </label>
                        <select id="broadcastDelaySelect" class="form-select wa-apple-select">
                          <option value="10">10 Detik</option>
                          <option value="20" selected>20 Detik (Disarankan)</option>
                          <option value="35">35 Detik (Extra Aman)</option>
                        </select>
                      </div>
                      <div class="col-sm-6 col-12 pt-sm-3">
                        <div class="wa-switch-panel" style="grid-template-columns: 1fr;">
                          <label class="wa-ios-switch-row" for="checkAutoLogFu">
                            <span class="wa-ios-switch-label">Catat ke Follow-Up CRM</span>
                            <span class="wa-ios-toggle">
                              <input type="checkbox" id="checkAutoLogFu" checked>
                              <span class="wa-ios-slider"></span>
                            </span>
                          </label>
                        </div>
                      </div>
                    </div>
                  </div>

                </div>
              </div>
            </div>

            <!-- Kolom Kanan: Flagship Live Preview Smartphone WhatsApp -->
            <div class="col-lg-5 col-12">
              <div class="wa-harmony-card wa-preview-card">

                <!-- Header Preview -->
                <div class="wa-preview-topbar">
                  <div class="overflow-hidden">
                    <div class="wa-sec-title d-flex align-items-center" style="gap: 7px;">
                      <i class="bi bi-phone-fill" style="color:#059669;"></i>
                      <span>Pratinjau Balon Chat</span>
                    </div>
                    <div id="lblPreviewCustomerName" class="text-truncate mt-1" style="font-size: 11px; color: #475569; font-weight: 600;" title="Contoh Toko">
                      Contoh: Toko CCTV
                    </div>
                  </div>
                  <button type="button" class="wa-shuffle-btn" onclick="updateLivePreview()" title="Acak ulang contoh hasil Spintax">
                    <i class="bi bi-shuffle"></i>
                    <span>Acak Spintax</span>
                  </button>
                </div>

                <!-- Switcher Pratinjau Antar Target (muncul otomatis jika >1 target dipilih) -->
                <div id="waPreviewTargetChips" class="wa-preview-chips d-none"></div>

                <!-- Realistic Flagship Titanium Bezel Smartphone Mockup -->
                <div class="wa-device-bezel">
                  <div class="wa-mockup-phone">

                    <!-- Status Bar + Dynamic Island -->
                    <div class="wa-device-statusbar">
                      <span id="waStatusBarClock">09:41</span>
                      <div class="wa-dynamic-island"></div>
                      <div class="d-flex align-items-center" style="gap: 5px; font-size: 10px;">
                        <i class="bi bi-reception-4"></i>
                        <i class="bi bi-wifi"></i>
                        <i class="bi bi-battery-full" style="font-size: 12px;"></i>
                      </div>
                    </div>

                    <!-- WhatsApp Top Header -->
                    <div class="wa-mockup-header">
                      <div class="d-flex align-items-center overflow-hidden" style="gap: 9px;">
                        <i class="bi bi-chevron-left text-white" style="font-size: 14px;"></i>
                        <div class="wa-mockup-avatar shadow-sm">
                          <i class="bi bi-shop"></i>
                        </div>
                        <div class="overflow-hidden">
                          <div class="fw-bold text-white text-truncate" style="font-size: 12.5px; line-height: 1.2; letter-spacing: -0.01em;" id="waPhoneHeaderName">
                            Pamungkas CCTV
                          </div>
                          <div style="font-size: 10px; line-height: 1.2; color: rgba(255,255,255,0.82); margin-top: 1px;">
                            <span class="wa-typing-dot"></span>mengetik… (simulasi anti-ban)
                          </div>
                        </div>
                      </div>
                      <div class="d-flex align-items-center flex-shrink-0" style="gap: 11px; font-size: 13px; color: rgba(255,255,255,0.85);">
                        <i class="bi bi-telephone-fill"></i>
                        <i class="bi bi-three-dots-vertical"></i>
                      </div>
                    </div>

                    <!-- WhatsApp Chat Scroll Body -->
                    <div class="wa-mockup-body flex-grow-1">
                      <div class="wa-date-chip">Hari ini</div>
                      <div class="wa-bubble-sent">
                        <div id="waBubbleMediaWrap" class="wa-bubble-media-wrap d-none">
                          <img id="waBubbleMediaImg" src="" alt="Pratinjau Brosur">
                        </div>
                        <div id="waBubbleContent">
                          Halo! Ini adalah contoh pesan broadcast.
                        </div>
                        <div class="wa-bubble-time">
                          <span id="waBubbleClock">12:00</span>
                          <i class="bi bi-check2-all" style="font-size: 13.5px; color: #53BDEB;"></i>
                        </div>
                      </div>
                    </div>

                    <!-- WhatsApp Input Bottom Bar + Home Indicator -->
                    <div class="wa-mockup-footer">
                      <div class="wa-composer-row">
                        <i class="bi bi-emoji-smile text-muted" style="font-size: 16px;"></i>
                        <div class="wa-mockup-input-dummy">Ketik pesan…</div>
                        <i class="bi bi-paperclip text-muted" style="font-size: 15px;"></i>
                        <div class="rounded-circle d-flex align-items-center justify-content-center text-white flex-shrink-0" style="width: 28px; height: 28px; background: #00A884; font-size: 12px; box-shadow: 0 2px 6px rgba(0, 168, 132, 0.35);">
                          <i class="bi bi-mic-fill"></i>
                        </div>
                      </div>
                      <div class="wa-home-indicator"></div>
                    </div>

                  </div>
                </div>

                <!-- Anti-Ban Fingerprint Note -->
                <div class="wa-shield-note">
                  <i class="bi bi-shield-fill-check flex-shrink-0" style="color:#10B981; font-size: 15px; margin-top: 1px;"></i>
                  <span>Setiap penerima otomatis mendapat <strong>variasi Spintax &amp; fingerprint pesan berbeda</strong> agar aman dari deteksi spam WhatsApp.</span>
                </div>

              </div>
            </div>

          </div>
        </div>

        <!-- Screen 2A: Mode Asisten 1-Klik WhatsApp Dispatcher -->
        <div id="broadcastDirectAssistantScreen" class="d-none">
          <div class="wa-harmony-card text-center p-4 mb-3">

            <div class="d-flex justify-content-between align-items-center mb-3 pb-3" style="border-bottom: 1px solid rgba(15,23,42,0.07);">
              <span class="badge rounded-pill px-3 py-2 fw-bold" style="background:rgba(16,185,129,0.12); color:#047857; font-size:12px;">
                <i class="bi bi-shield-check-fill me-1"></i> Asisten 1-Klik Aktif
              </span>
              <div style="font-size: 13px; color: #6E6E73; font-weight: 600;">
                Target <span id="directCurrentIndexText" class="fw-bold" style="color:#1D1D1F; font-size:15px;">1</span> dari <span id="directTotalCountText" class="fw-bold" style="color:#1D1D1F; font-size:15px;">0</span> Toko
              </div>
            </div>

            <div class="progress mb-4" style="height: 8px; border-radius: 999px; background: #E5E5EA;">
              <div class="progress-bar" id="directProgressBar" role="progressbar" style="width: 0%; background: linear-gradient(90deg, #34C759, #10B981); border-radius: 999px;"></div>
            </div>

            <div class="p-4 mb-4 text-start" style="border-radius: 18px; background: #F5F5F7; border: 1px solid rgba(15,23,42,0.07);">
              <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <div>
                  <span class="badge rounded-pill px-3 py-1 mb-2 fw-bold" style="background:#10B981; color:#FFFFFF; font-size:10.5px; letter-spacing:0.03em;">
                    TOKO YANG SEDANG DIPROSES
                  </span>
                  <h5 class="fw-bold mb-0" style="color:#1D1D1F; letter-spacing:-0.02em;" id="directTargetStoreName">Nama Toko Customer</h5>
                </div>
                <span class="taste-wa-pill px-3 py-2" style="font-size: 13px;">
                  <i class="bi bi-whatsapp"></i> <span id="directTargetPhone">0812xxxx</span>
                </span>
              </div>

              <div class="d-flex flex-wrap gap-3 mb-3" style="font-size: 12.5px; color: #6E6E73;">
                <span><i class="bi bi-person-fill me-1" style="color:#0071E3;"></i> PIC: <strong style="color:#1D1D1F;" id="directTargetPic">Bpk/Ibu</strong></span>
                <span><i class="bi bi-geo-alt-fill me-1" style="color:#E11D48;"></i> Kota: <strong style="color:#1D1D1F;" id="directTargetCity">-</strong></span>
              </div>

              <div id="directMediaBox" class="d-none mb-3 p-2 bg-white d-flex align-items-center justify-content-between gap-2" style="border-radius: 12px; border: 1px solid rgba(16,185,129,0.25);">
                <div class="d-flex align-items-center overflow-hidden" style="gap: 10px;">
                  <img id="directMediaThumb" class="wa-media-thumb" style="width:42px; height:42px;" src="" alt="Brosur">
                  <div class="overflow-hidden">
                    <div class="fw-bold text-truncate" style="font-size:12px; color:#1D1D1F;" id="directMediaName">brosur.jpg</div>
                    <div style="font-size:10.5px; color:#6E6E73;">Klik salin lalu tempel (Ctrl+V / Cmd+V) di chat WhatsApp</div>
                  </div>
                </div>
                <button type="button" class="wa-shuffle-btn flex-shrink-0" onclick="copyBroadcastMediaToClipboard()">
                  <i class="bi bi-clipboard-check"></i> Salin Gambar
                </button>
              </div>

              <div class="p-3 bg-white" style="border-radius: 14px; border: 1px solid rgba(15,23,42,0.07); font-size: 12.5px; color:#1D1D1F; max-height: 140px; overflow-y: auto; white-space: pre-wrap; line-height:1.55;" id="directTargetMessagePreview">
                Pratinjau pesan yang siap dikirim…
              </div>
            </div>

            <div class="mb-4">
              <button type="button" class="wa-btn-primary-apple px-5 py-3" id="btnDirectSendCurrent" onclick="dispatchDirectCurrentTarget()" style="font-size: 15px;">
                <i class="bi bi-whatsapp fs-5"></i>
                <span>Buka WhatsApp &amp; Kirim ke Toko Ini</span>
              </button>
              <div class="mt-2" style="font-size: 12px; color: #6E6E73;">
                <i class="bi bi-info-circle me-1"></i> WhatsApp terbuka otomatis dengan teks siap kirim — cukup tekan <strong>Kirim</strong> di WA Anda.
              </div>
            </div>

            <div class="d-flex justify-content-center gap-2 pt-3" style="border-top: 1px solid rgba(15,23,42,0.07);">
              <button type="button" class="wa-btn-secondary-apple" onclick="skipDirectCurrentTarget()">
                <i class="bi bi-skip-forward-fill me-1"></i> Lewati Toko Ini
              </button>
              <button type="button" class="btn btn-outline-secondary rounded-pill px-4 fw-semibold" style="font-size:13px;" onclick="finishBroadcastReload()">
                <i class="bi bi-stop-circle me-1"></i> Selesai / Tutup
              </button>
            </div>

          </div>
        </div>

        <!-- Screen 2B: Real-Time Anti-Ban Sending Progress (OpenWA & Fonnte) -->
        <div id="broadcastProgressScreen" class="d-none">
          <div class="wa-harmony-card p-4 text-center mb-2">
            <div class="mb-3">
              <div class="spinner-border text-success" role="status" id="spinnerBroadcasting" style="width: 2.8rem; height: 2.8rem;">
                <span class="visually-hidden">Loading...</span>
              </div>
              <div class="rounded-circle text-white d-none align-items-center justify-content-center mx-auto" id="iconBroadcastDone" style="width: 56px; height: 56px; font-size: 26px; background: linear-gradient(135deg, #34C759, #10B981); box-shadow: 0 10px 24px -6px rgba(16,185,129,0.5);">
                <i class="bi bi-check-lg"></i>
              </div>
            </div>

            <h5 class="fw-bold mb-1" style="color:#1D1D1F; letter-spacing:-0.02em;" id="txtProgressHeading">Menjalankan OpenWA Anti-Ban Engine…</h5>
            <p class="mb-3" style="color:#6E6E73; font-size:13px;" id="txtProgressSub">Mohon jangan menutup tab ini sampai seluruh antrean selesai dikirim dengan aman.</p>

            <!-- Active Sender & Anti-Ban Live Pill -->
            <div class="mb-3">
              <span class="badge rounded-pill px-3 py-2 fw-bold" id="txtActiveSenderBadge" style="background:rgba(16,185,129,0.12); color:#047857; font-size: 11.5px;">
                <i class="bi bi-shield-check me-1"></i> Menyiapkan sesi pengirim…
              </span>
            </div>

            <!-- Progress Bar -->
            <div class="progress mb-2" style="height: 14px; border-radius: 999px; background: #E5E5EA;">
              <div class="progress-bar progress-bar-striped progress-bar-animated" id="progressBarBroadcast" role="progressbar" style="width: 0%; background: linear-gradient(90deg, #34C759, #10B981); border-radius: 999px; font-size:10px; font-weight:700;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">0%</div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center px-1 mb-3 gap-2" style="font-size: 12.5px; color: #6E6E73; font-weight: 600;">
              <span>Progress: <strong style="color:#1D1D1F;" id="txtProgressCount">0 / 0</strong></span>
              <span>
                Terkirim: <strong class="text-success" id="txtSuccessCount">0</strong>
                &bull; Di-skip Aman: <strong style="color:#0071E3;" id="txtSkipCount">0</strong>
                &bull; Gagal: <strong class="text-danger" id="txtFailCount">0</strong>
              </span>
            </div>

            <!-- Terminal / Console Log -->
            <div class="text-start mb-4">
              <div class="d-flex justify-content-between align-items-center mb-2">
                <span style="font-size: 12px; font-weight: 700; color: #1D1D1F;">Log Aktivitas Anti-Ban Real-Time</span>
                <span style="font-size: 11.5px; font-weight: 700; color: #0071E3;" id="txtLiveStatus">Menyiapkan antrean…</span>
              </div>
              <div class="broadcast-log-console" id="broadcastConsoleLog">
                [Sistem] Menyiapkan OpenWA 8-Layer Anti-Ban Engine…
              </div>
            </div>

            <!-- Action Buttons during sending -->
            <div class="d-flex justify-content-center flex-wrap gap-2">
              <button type="button" class="btn btn-outline-warning rounded-pill px-4 fw-bold btn-sm" id="btnPauseBroadcast" onclick="togglePauseBroadcastQueue()">
                <i class="bi bi-pause-circle-fill me-1"></i> Jeda Sementara
              </button>
              <button type="button" class="btn btn-outline-danger rounded-pill px-4 fw-bold btn-sm" id="btnCancelBroadcast" onclick="cancelBroadcastQueue()">
                <i class="bi bi-stop-circle-fill me-1"></i> Hentikan Broadcast
              </button>
              <button type="button" class="wa-btn-primary-apple d-none" id="btnFinishBroadcast" data-bs-dismiss="modal" onclick="finishBroadcastReload()">
                <i class="bi bi-check2-circle"></i> Selesai &amp; Muat Ulang
              </button>
            </div>
          </div>
        </div>

      </div>

      <!-- Modal Footer -->
      <div class="wa-apple-footer" id="broadcastModalFooter">
        <button type="button" class="wa-btn-secondary-apple" data-bs-dismiss="modal">
          Tutup
        </button>
        <button type="button" class="wa-btn-primary-apple" id="btnStartBroadcast" onclick="startBroadcastQueue()">
          <i class="bi bi-shield-fill-check"></i> Mulai OpenWA Anti-Ban (<span id="txtBtnTargetCount">0</span>)
        </button>
      </div>

    </div>
  </div>
</div>

<?php require_once 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const currentUserId = <?php echo $_SESSION['user_id']; ?>;
    const isSuperAdmin = '<?php echo $_SESSION['role']; ?>' === 'superadmin';
    const questionsTable = document.getElementById('questionsTable');
    const tableBody = document.querySelector('.taste-table tbody') || document.querySelector('.brandkit-table tbody') || document.querySelector('table tbody');
    const notification = document.getElementById('notification');

    // Pastikan posisi scroll tabel customer selalu berada di paling kiri (Nama Toko terlihat) pada load/reload
    const resetTableScroll = function() {
        const tableContainer = document.getElementById('customer-table-container');
        if (tableContainer) {
            tableContainer.scrollLeft = 0;
        }
    };
    resetTableScroll();
    window.addEventListener('pageshow', resetTableScroll);

    // Q&A Live Search
    const liveSearchInput = document.getElementById('liveSearchInput');
    if (liveSearchInput) {
        liveSearchInput.addEventListener('keyup', function() {
            const filter = this.value.toLowerCase();
            document.querySelectorAll('.forum-item-row, .forum-card-item').forEach(card => {
                card.style.display = card.textContent.toLowerCase().includes(filter) ? '' : 'none';
            });
        });
    }

    // Forum Container Click Listener
    const forumFeedContainer = document.getElementById('forumFeedContainer');
    if (forumFeedContainer) {
        forumFeedContainer.addEventListener('click', function(e) {
            const deleteButton = e.target.closest('.delete-btn[data-type="question"]');
            if (deleteButton) {
                e.stopPropagation();
                handleDelete(deleteButton.dataset.id, 'question');
            }
        });
    }

    // Populate dan Tampilkan Modal Lihat Pertanyaan
    const viewQuestionModal = document.getElementById('viewQuestionModal');
    window.populateAndShowModal = function(cardEl) {
        if (!cardEl) return;
        const answers = JSON.parse(cardEl.dataset.answers || '[]');
        document.getElementById('q-modal-title').textContent = cardEl.dataset.title || '';
        document.getElementById('q-modal-body').textContent = cardEl.dataset.body || '';
        document.getElementById('q-modal-author').textContent = cardEl.dataset.author || '';
        document.getElementById('q-modal-date').textContent = cardEl.dataset.date || '';
        document.getElementById('q-modal-question-id').value = cardEl.dataset.questionId || '';
        
        const answersList = document.getElementById('q-modal-answers-list');
        answersList.innerHTML = '';
        if (answers.length > 0) {
            answers.forEach(a => {
                const canDelete = isSuperAdmin || currentUserId == a.author_id;
                const deleteButtonHtml = canDelete ? `<button class="btn btn-sm btn-outline-danger delete-btn" data-id="${a.id}" data-type="answer"><i class="bi bi-trash-fill"></i></button>` : '';
                const answerDate = new Date(a.created_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
                answersList.innerHTML += `
                    <div class="card answer-card mb-3" id="answer-${a.id}">
                        <div class="card-body">
                            <p class="card-text text-dark mb-2" style="font-size:14px; line-height:1.5;">${a.body.replace(/\n/g, '<br>')}</p>
                            <div class="d-flex justify-content-between align-items-center">
                                <small class="answer-meta"><i class="bi bi-person-circle text-primary me-1"></i> Dijawab oleh ${a.author} pada ${answerDate}</small>
                                <div>${deleteButtonHtml}</div>
                            </div>
                        </div>
                    </div>`;
            });
        } else {
            answersList.innerHTML = '<p class="text-muted fst-italic p-3 text-center">Belum ada jawaban. Jadilah yang pertama memberikan solusi!</p>';
        }
    };

    // Submit Pertanyaan Baru
    document.getElementById('addQuestionForm')?.addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        fetch('ajax_qa_handler.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({ icon: 'success', title: 'Berhasil!', text: 'Pertanyaan Anda telah diposting.' })
                    .then(() => window.location.reload());
                } else { Swal.fire({ icon: 'error', title: 'Gagal', text: data.message }); }
            });
    });

    // Submit Jawaban Baru
    if (viewQuestionModal) {
        viewQuestionModal.addEventListener('submit', function(e) {
            if (e.target.classList.contains('add-answer-form')) {
                e.preventDefault();
                const form = e.target;
                const formData = new FormData(form);
                formData.append('action', 'add_answer');
                fetch('ajax_qa_handler.php', { method: 'POST', body: formData })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                       Swal.fire({ icon: 'success', title: 'Berhasil!', text: 'Jawaban Anda telah dikirim.' }).then(() => window.location.reload());
                    } else { Swal.fire({ icon: 'error', title: 'Gagal', text: data.message }); }
                });
            }
        });
        
        viewQuestionModal.addEventListener('click', function(e) {
            const target = e.target.closest('.delete-btn[data-type="answer"]');
            if (target) {
                handleDelete(target.dataset.id, 'answer');
            }
        });
    }

    // Fungsi terpusat untuk menghapus Q&A
    function handleDelete(id, type) {
        Swal.fire({
            title: 'Anda yakin?', text: "Data yang dihapus tidak bisa dikembalikan!", icon: 'warning',
            showCancelButton: true, confirmButtonColor: '#d33', cancelButtonText: 'Batal', confirmButtonText: 'Ya, hapus!'
        }).then((result) => {
            if (result.isConfirmed) {
                const formData = new FormData();
                formData.append('action', 'delete_' + type);
                formData.append('id', id);

                fetch('ajax_qa_handler.php', { method: 'POST', body: formData })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        const elementId = (type === 'question') ? 'question-row-' + id : type + '-' + id;
                        document.getElementById(elementId)?.remove();
                    } else { Swal.fire({ icon: 'error', title: 'Gagal', text: data.message }); }
                });
            }
        });
    }

    // Customer Status Change Handlers
    function showNotification(message, isSuccess) {
        if (!notification) return;
        notification.textContent = message;
        notification.className = 'alert ' + (isSuccess ? 'alert-success' : 'alert-danger');
        notification.style.display = 'block';
        setTimeout(() => {
            notification.style.display = 'none';
        }, 3000);
    }
    
    if (tableBody) {
        tableBody.addEventListener('change', function(event) {
            if (event.target.classList.contains('status-checkbox')) {
                const checkbox = event.target;
                const customerId = checkbox.dataset.customerId;
                const statusType = checkbox.dataset.type;
                const newStatus = checkbox.checked ? 'Y' : 'N';
                
                fetch('update_status.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({
                        'customer_id': customerId,
                        'status_type': statusType,
                        'status_value': newStatus
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showNotification(data.message, true);
                        if (statusType === 'tidak_aktif') {
                            const rowEl = document.getElementById('customer-row-' + customerId);
                            if (rowEl) {
                                rowEl.classList.toggle('row-customer-inactive', checkbox.checked);
                                const tagEl = rowEl.querySelector('.taste-inactive-tag');
                                if (tagEl) tagEl.classList.toggle('d-none', !checkbox.checked);
                            }
                            const kpiEl = document.getElementById('kpi-nonaktif-val');
                            if (kpiEl) {
                                const cur = parseInt((kpiEl.textContent || '0').replace(/[^0-9]/g, ''), 10) || 0;
                                const next = Math.max(0, cur + (checkbox.checked ? 1 : -1));
                                kpiEl.textContent = next.toLocaleString('en-US');
                            }
                        }
                    } else {
                        showNotification(data.message, false);
                        checkbox.checked = !checkbox.checked;
                    }
                })
                .catch(error => {
                    showNotification('Terjadi kesalahan jaringan.', false);
                    checkbox.checked = !checkbox.checked;
                });
            }

            if (event.target.classList.contains('taste-source-select')) {
                const selectEl = event.target;
                const customerId = selectEl.dataset.customerId;
                const prevVal = selectEl.dataset.prev || '';

                const saveSource = (valToSave) => {
                    selectEl.disabled = true;
                    fetch('update_status.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: new URLSearchParams({
                            'customer_id': customerId,
                            'status_type': 'sumber_leads',
                            'status_value': valToSave
                        })
                    })
                    .then(r => r.json())
                    .then(data => {
                        selectEl.disabled = false;
                        if (data.success) {
                            const savedVal = data.value || '';
                            if (savedVal && !Array.from(selectEl.options).some(o => o.value === savedVal)) {
                                const opt = document.createElement('option');
                                opt.value = savedVal;
                                opt.textContent = savedVal;
                                selectEl.insertBefore(opt, selectEl.options[1] || null);
                            }
                            selectEl.value = savedVal;
                            selectEl.dataset.prev = savedVal;
                            if (data.style) {
                                selectEl.style.backgroundColor = data.style.bg;
                                selectEl.style.color = data.style.color;
                                selectEl.style.borderColor = data.style.border;
                            }
                            selectEl.title = savedVal ? ('Sumber: ' + savedVal + ' (klik untuk ubah)') : 'Pilih asal leads (Sosial Media / Web Event)';
                            showNotification(data.message, true);
                        } else {
                            selectEl.value = prevVal;
                            showNotification(data.message || 'Gagal memperbarui sumber leads.', false);
                        }
                    })
                    .catch(() => {
                        selectEl.disabled = false;
                        selectEl.value = prevVal;
                        showNotification('Terjadi kesalahan jaringan.', false);
                    });
                };

                if (selectEl.value === '__CUSTOM__') {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            title: 'Tulis Sumber / Asal Leads',
                            input: 'text',
                            inputValue: prevVal,
                            inputPlaceholder: 'Contoh: Web Event IndoSecurity 2026 / IG Ads',
                            showCancelButton: true,
                            confirmButtonText: 'Simpan',
                            cancelButtonText: 'Batal',
                            inputValidator: (v) => (!v || !v.trim()) ? 'Masukkan nama sumber atau event.' : null
                        }).then(res => {
                            if (res.isConfirmed && res.value) {
                                saveSource(res.value.trim());
                            } else {
                                selectEl.value = prevVal;
                            }
                        });
                    } else {
                        const manualVal = window.prompt('Masukkan Sumber / Nama Event (contoh: Web Event IndoSecurity 2026 / IG Ads):', prevVal);
                        if (manualVal !== null && manualVal.trim() !== '') {
                            saveSource(manualVal.trim());
                        } else {
                            selectEl.value = prevVal;
                        }
                    }
                } else {
                    saveSource(selectEl.value);
                }
            }
        });
    }

    if ($.fn.select2) {
        $('#filter_kota, #filter_kategori, #filter_sumber, #filter_aktif, #filter_sales, #filter_fu, #limit').select2({
            theme: 'bootstrap-5',
            width: '100%',
            dropdownAutoWidth: true
        });
    }

    // =========================================================================
    // WHATSAPP BROADCAST SYSTEM FOR CRM & LEADS
    // =========================================================================
    const msgTextarea = document.getElementById('broadcastMessageText');
    if (msgTextarea) {
        msgTextarea.addEventListener('input', updateLivePreview);
    }
});

// Broadcast Global State
let selectedBroadcastMap = new Map();
let currentBroadcastTargets = [];
let isBroadcastRunning = false;
let isBroadcastPaused = false;
let shouldStopBroadcast = false;
let openwaHealthCache = null;

// Bagian Pembuka Terkunci (Tidak Bisa Dihapus Sales — selalu otomatis terpasang)
const LOCKED_BROADCAST_PREFIX = "{Halo|Selamat {salam_waktu}|Permisi} {nama_pic} dari *{nama_toko}* 👋\n\n{Perkenalkan, saya|Saya} *{nama_sales}* dari *Loewix CCTV Official*.";

function getFullBroadcastTemplate() {
    const body = (document.getElementById('broadcastMessageText')?.value || '').trim();
    return body ? (LOCKED_BROADCAST_PREFIX + "\n\n" + body) : LOCKED_BROADCAST_PREFIX;
}

// Quick Templates (Hanya isi pesan — pembuka nama toko & sales sudah terkunci otomatis di atas!)
const QUICK_TEMPLATES = {
    '1': "Kami {ingin berbagi|mau info} katalog & pricelist grosir terbaru untuk rekan toko/installer CCTV di area {kota} (garansi resmi & stok ready).\n\n{Boleh kami kirimkan|Apakah berkenan jika saya kirimkan} katalog terbarunya ke nomor ini? {Terima kasih|Makasih banyak} 🙏",
    '2': "Semoga usaha di {kota} makin ramai dan lancar ya 🙏\n\n{Mau mengabarkan|Sekadar info}, bulan ini ada harga spesial mitra untuk paket CCTV & IP Cam 2MP Full Color.\n\n{Apakah saat ini sedang ada kebutuhan|Lagi ada proyek atau kebutuhan} unit CCTV yang bisa kami bantu support?",
    '3': "Kami sedang buka program kemitraan khusus toko & installer area {kota}:\n✅ Harga khusus reseller/grosir\n✅ Garansi resmi & klaim unit cepat\n✅ Free desain materi promo toko\n\nJika {berminat|ingin cek pricelist}, silakan balas pesan ini ya 🙏"
};

// Render Spintax + Variabel di browser (untuk Pratinjau & Asisten 1-Klik)
function renderSpintaxClient(template, sample, enableSpintax = true) {
    const h = new Date().getHours();
    const salamWaktu = (h >= 4 && h < 11) ? 'pagi' : ((h >= 11 && h < 15) ? 'siang' : ((h >= 15 && h < 18) ? 'sore' : 'malam'));
    const tokoClean = String(sample.nama_toko || 'Toko').trim() || 'Toko';
    let picClean = String(sample.pic || '').trim();
    if (!picClean || picClean.toLowerCase() === 'unknown' || picClean.toLowerCase() === tokoClean.toLowerCase()) {
        picClean = 'Bpk/Ibu';
    }
    let txt = String(template || '')
        .replace(/\{nama_toko\}/g, tokoClean)
        .replace(/\{nama_pic\}/g, picClean)
        .replace(/\{kota\}/g, sample.city || 'Kota Anda')
        .replace(/\{nama_sales\}/g, sample.sales || 'Sales Loewix')
        .replace(/\{salam_waktu\}/g, salamWaktu);

    if (enableSpintax) {
        for (let d = 0; d < 5; d++) {
            const next = txt.replace(/\{([^{}|]+\|[^{}]+)\}/g, (_, group) => {
                const opts = group.split('|');
                return opts[Math.floor(Math.random() * opts.length)];
            });
            if (next === txt) break;
            txt = next;
        }
    }
    return txt;
}

// Update Checkbox State
function updateBroadcastSelectionUI() {
    const checkboxes = document.querySelectorAll('.row-broadcast-check:checked');
    selectedBroadcastMap.clear();
    checkboxes.forEach(cb => {
        selectedBroadcastMap.set(cb.dataset.id, {
            id: cb.dataset.id,
            nama_toko: cb.dataset.toko || 'Toko',
            pic: cb.dataset.pic || 'Bpk/Ibu',
            phone: cb.dataset.phone || '',
            city: cb.dataset.city || '-',
            sales: cb.dataset.sales || 'Sales Loewix'
        });
    });

    const count = selectedBroadcastMap.size;
    const badgeSelected = document.getElementById('badgeSelectedCount');
    const floatingBar = document.getElementById('floatingBroadcastBar');
    const floatingBadge = document.getElementById('floatingSelectedBadge');

    if (badgeSelected) {
        if (count > 0) {
            badgeSelected.textContent = count;
            badgeSelected.style.display = 'inline-block';
        } else {
            badgeSelected.style.display = 'none';
        }
    }

    if (floatingBar) {
        if (count > 0) {
            floatingBar.style.display = 'flex';
            if (floatingBadge) floatingBadge.textContent = count + ' Toko Terpilih';
        } else {
            floatingBar.style.display = 'none';
        }
    }

    const txtCountSelected = document.getElementById('txtCountSelected');
    if (txtCountSelected) txtCountSelected.textContent = count;
}

// Check All Checkbox Listener
document.addEventListener('change', function(e) {
    if (e.target && e.target.id === 'checkAllBroadcast') {
        const checked = e.target.checked;
        document.querySelectorAll('.row-broadcast-check:not(:disabled)').forEach(cb => {
            cb.checked = checked;
        });
        updateBroadcastSelectionUI();
    } else if (e.target && e.target.classList.contains('row-broadcast-check')) {
        updateBroadcastSelectionUI();
        const total = document.querySelectorAll('.row-broadcast-check:not(:disabled)').length;
        const checkedTotal = document.querySelectorAll('.row-broadcast-check:checked').length;
        const checkAll = document.getElementById('checkAllBroadcast');
        if (checkAll) {
            checkAll.checked = (total > 0 && total === checkedTotal);
        }
    }
});

function clearSelectedBroadcast() {
    document.querySelectorAll('.row-broadcast-check').forEach(cb => cb.checked = false);
    const checkAll = document.getElementById('checkAllBroadcast');
    if (checkAll) checkAll.checked = false;
    updateBroadcastSelectionUI();
}

// Memuat Status Live OpenWA & Daftar Nomor Sales ke Modal Broadcast
async function loadOpenwaHealthForModal() {
    const pill = document.getElementById('openwaModalHealthPill');
    const alertBox = document.getElementById('openwaSetupAlertModal');
    const alertTxt = document.getElementById('openwaSetupAlertText');
    const sessSelect = document.getElementById('openwaSessionSelect');

    if (pill) {
        pill.className = 'badge rounded-pill bg-light text-secondary border px-3 py-1';
        pill.innerHTML = '<span class="spinner-border spinner-border-sm me-1" style="width:9px;height:9px;"></span> Cek OpenWA…';
    }

    try {
        const data = await fetch('ajax_wa_broadcast.php?action=openwa_health').then(r => r.json());
        openwaHealthCache = data;

        const dedupLbl = document.getElementById('txtDedupDaysLabel');
        if (dedupLbl && data.dedup_days != null) dedupLbl.textContent = data.dedup_days;

        // Smart default: centang Kunci Jam Kerja jika sedang di jam kerja (08-20 WIB); di luar jam kerja biarkan unchecked agar mudah dites
        const chkWork = document.getElementById('chkOpenwaWorkHours');
        if (chkWork) chkWork.checked = !!data.is_work_hours;

        if (sessSelect) {
            const prevVal = sessSelect.value || 'auto_rotate';
            let opts = `
                <option value="auto_rotate">Rotasi Otomatis (${data.healthy_senders || 0} nomor • sisa ${data.total_remaining || 0} kuota)</option>
                <option value="my_sales">Khusus Nomor Sales Saya Saja</option>
            `;
            (data.sessions || []).forEach(s => {
                const icon = s.can_send ? '🟢' : (s.status === 'ready' ? '🟠' : '⚪');
                const note = s.can_send ? `sisa ${s.remaining_today}/${s.daily_limit}` : (s.is_paused ? 'Circuit Breaker' : s.status.toUpperCase());
                opts += `<option value="${escapeBroadcastHtml(s.session_id)}">${icon} ${escapeBroadcastHtml(s.label)} (${note})</option>`;
            });
            sessSelect.innerHTML = opts;
            if (Array.from(sessSelect.options).some(o => o.value === prevVal)) {
                sessSelect.value = prevVal;
            }
        }

        if (data.online && data.healthy_senders > 0) {
            if (pill) {
                pill.className = 'badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3 py-1 fw-bold';
                pill.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i> OpenWA Ready (${data.healthy_senders} nomor • sisa ${data.total_remaining} kuota)`;
            }
            alertBox?.classList.add('d-none');
        } else if (data.online) {
            if (pill) {
                pill.className = 'badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-1 fw-bold';
                pill.innerHTML = `<i class="bi bi-qr-code me-1"></i> OpenWA Online — ${data.ready_sessions}/${data.total_sessions} Ready`;
            }
            if (alertBox && alertTxt) {
                alertBox.classList.remove('d-none');
                alertTxt.textContent = data.ready_sessions > 0
                    ? 'Semua nomor yang terhubung sudah mencapai kuota aman hari ini atau sedang cooldown.'
                    : 'OpenWA sudah online, tapi belum ada nomor WA sales yang Scan QR (status READY).';
            }
        } else {
            if (pill) {
                pill.className = 'badge rounded-pill bg-danger-subtle text-danger border border-danger-subtle px-3 py-1 fw-bold';
                pill.innerHTML = `<i class="bi bi-wifi-off me-1"></i> OpenWA Belum Aktif`;
            }
            if (alertBox && alertTxt) {
                alertBox.classList.remove('d-none');
                alertTxt.textContent = 'Server OpenWA Docker belum menyala di VPS (port 2785). Jalankan install_openwa.sh atau gunakan Asisten 1-Klik.';
            }
        }
    } catch (err) {
        if (pill) {
            pill.className = 'badge rounded-pill bg-danger-subtle text-danger border border-danger-subtle px-3 py-1';
            pill.textContent = 'Gagal cek OpenWA';
        }
    }
}

// Buka Modal Broadcast
function openBroadcastModal(mode) {
    const modalEl = document.getElementById('modalWaBroadcast');
    if (!modalEl) return;
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);

    document.getElementById('broadcastSetupScreen').classList.remove('d-none');
    document.getElementById('broadcastDirectAssistantScreen')?.classList.add('d-none');
    document.getElementById('broadcastProgressScreen').classList.add('d-none');
    document.getElementById('broadcastModalFooter').classList.remove('d-none');

    const msgInput = document.getElementById('broadcastMessageText');
    if (!msgInput.value.trim()) {
        msgInput.value = QUICK_TEMPLATES['1'];
    }

    const countSelected = selectedBroadcastMap.size;
    if (mode === 'selected' || countSelected > 0) {
        setBroadcastTargetMode('selected');
    } else {
        setBroadcastTargetMode('filter');
    }

    // Default ke OpenWA Anti-Ban Pro
    setBroadcastSendMethod('openwa');
    loadOpenwaHealthForModal();
    updateLivePreview();
    modal.show();
}

function setBroadcastTargetMode(mode) {
    const rSel = document.getElementById('targetModeSelected');
    const rFil = document.getElementById('targetModeFilter');
    const cSel = document.getElementById('cardTargetSelected');
    const cFil = document.getElementById('cardTargetFilter');
    if (mode === 'selected') {
        if (rSel) rSel.checked = true;
        cSel?.classList.add('active');
        cFil?.classList.remove('active');
    } else {
        if (rFil) rFil.checked = true;
        cFil?.classList.add('active');
        cSel?.classList.remove('active');
    }
    handleTargetModeChange();
}

function setBroadcastSendMethod(method) {
    const rOpenwa  = document.getElementById('sendMethodOpenwa');
    const rDirect  = document.getElementById('sendMethodDirect');
    const rGateway = document.getElementById('sendMethodGateway');
    if (method === 'openwa' && rOpenwa) rOpenwa.checked = true;
    else if (method === 'direct' && rDirect) rDirect.checked = true;
    else if (method === 'gateway' && rGateway) rGateway.checked = true;
    handleSendMethodChange();
}

function handleSendMethodChange() {
    const method = document.querySelector('input[name="send_method"]:checked')?.value || 'openwa';
    const cardOpenwa  = document.getElementById('cardMethodOpenwa');
    const cardDirect  = document.getElementById('cardMethodDirect');
    const cardGateway = document.getElementById('cardMethodGateway');
    const boxOpenwa   = document.getElementById('boxOpenwaSettings');
    const boxGateway  = document.getElementById('boxGatewaySettings');
    const btnStart    = document.getElementById('btnStartBroadcast');
    const count       = currentBroadcastTargets ? currentBroadcastTargets.length : 0;

    cardOpenwa?.classList.toggle('active', method === 'openwa');
    cardDirect?.classList.toggle('active', method === 'direct');
    cardGateway?.classList.toggle('active', method === 'gateway');
    boxOpenwa?.classList.toggle('d-none', method !== 'openwa');
    boxGateway?.classList.toggle('d-none', method !== 'gateway');

    if (btnStart) {
        if (method === 'openwa') {
            btnStart.innerHTML = `<i class="bi bi-shield-fill-check"></i> Mulai OpenWA Anti-Ban (<span id="txtBtnTargetCount">${count}</span>)`;
        } else if (method === 'direct') {
            btnStart.innerHTML = `<i class="bi bi-whatsapp"></i> Mulai Asisten 1-Klik (<span id="txtBtnTargetCount">${count}</span>)`;
        } else {
            btnStart.innerHTML = `<i class="bi bi-robot"></i> Mulai Bot Fonnte (<span id="txtBtnTargetCount">${count}</span>)`;
        }
    }
}

// =========================================================================
// ASISTEN 1-KLIK WHATSAPP DIRECT DISPATCHER (100% WA RESMI)
// =========================================================================
let directTargetIndex = 0;

function renderDirectCurrentTarget() {
    const total = currentBroadcastTargets.length;
    if (directTargetIndex >= total) {
        Swal.fire({
            icon: 'success',
            title: 'Selesai!',
            html: `Semua <b>${total} toko</b> telah selesai diproses dan tercatat ke Follow-Up CRM.`,
            confirmButtonText: 'Selesai & Refresh',
            confirmButtonColor: '#10B981'
        }).then(() => window.location.reload());
        return;
    }

    const currentNum = directTargetIndex + 1;
    const target = currentBroadcastTargets[directTargetIndex];
    const templateText = getFullBroadcastTemplate();

    const pct = Math.round((currentNum / total) * 100);
    const pBar = document.getElementById('directProgressBar');
    if (pBar) pBar.style.width = pct + '%';

    document.getElementById('directCurrentIndexText').textContent = currentNum;
    document.getElementById('directTotalCountText').textContent = total;
    document.getElementById('directTargetStoreName').textContent = target.nama_toko;
    document.getElementById('directTargetPhone').textContent = target.phone;
    document.getElementById('directTargetPic').textContent = target.pic || 'Bpk/Ibu';
    document.getElementById('directTargetCity').textContent = target.city || '-';

    const personalizedMsg = renderSpintaxClient(templateText, target, true);
    document.getElementById('directTargetMessagePreview').textContent = personalizedMsg;

    const directMediaBox = document.getElementById('directMediaBox');
    if (directMediaBox) {
        if (broadcastMediaDataUrl) {
            directMediaBox.classList.remove('d-none');
            const dt = document.getElementById('directMediaThumb');
            const dn = document.getElementById('directMediaName');
            if (dt) dt.src = broadcastMediaDataUrl;
            if (dn) dn.textContent = broadcastMediaOrigName || 'brosur.jpg';
        } else {
            directMediaBox.classList.add('d-none');
        }
    }
}

async function dispatchDirectCurrentTarget() {
    const target = currentBroadcastTargets[directTargetIndex];
    if (!target) return;

    const personalizedMsg = document.getElementById('directTargetMessagePreview').textContent.trim();
    let cleanPhone = (target.phone || '').replace(/[^0-9]/g, '');
    if (cleanPhone.startsWith('0')) cleanPhone = '62' + cleanPhone.substring(1);
    else if (!cleanPhone.startsWith('62')) cleanPhone = '62' + cleanPhone;

    window.open(`https://api.whatsapp.com/send?phone=${cleanPhone}&text=${encodeURIComponent(personalizedMsg)}`, '_blank');

    try {
        const formData = new URLSearchParams({
            action: 'log_click_followup',
            customer_id: target.id,
            phone: cleanPhone,
            message: personalizedMsg,
            customer_name: target.nama_toko
        });
        fetch('ajax_wa_broadcast.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: formData.toString()
        });
    } catch (e) {}

    directTargetIndex++;
    renderDirectCurrentTarget();
}

function skipDirectCurrentTarget() {
    directTargetIndex++;
    renderDirectCurrentTarget();
}

// =========================================================================
// HELPER COUNTDOWN JEDA ACAK & ISTIRAHAT BATCH (SUPPORT PAUSE & STOP)
// =========================================================================
async function waitSmartCountdown(seconds, labelPrefix) {
    for (let rem = seconds; rem > 0; rem--) {
        if (shouldStopBroadcast) return;
        while (isBroadcastPaused && !shouldStopBroadcast) {
            document.getElementById('txtLiveStatus').textContent = '⏸️ Dijeda sementara — klik Lanjutkan untuk meneruskan...';
            await new Promise(r => setTimeout(r, 400));
        }
        if (shouldStopBroadcast) return;
        const mm = Math.floor(rem / 60);
        const ss = String(rem % 60).padStart(2, '0');
        const fmt = mm > 0 ? `${mm}m ${ss}d` : `${rem} detik`;
        document.getElementById('txtLiveStatus').textContent = `${labelPrefix} ${fmt}...`;
        await new Promise(r => setTimeout(r, 1000));
    }
}

function togglePauseBroadcastQueue() {
    isBroadcastPaused = !isBroadcastPaused;
    const btn = document.getElementById('btnPauseBroadcast');
    if (btn) {
        if (isBroadcastPaused) {
            btn.className = 'btn btn-success rounded-pill px-4 fw-bold btn-sm';
            btn.innerHTML = '<i class="bi bi-play-circle-fill me-1"></i> Lanjutkan Antrean';
        } else {
            btn.className = 'btn btn-outline-warning rounded-pill px-4 fw-bold btn-sm';
            btn.innerHTML = '<i class="bi bi-pause-circle-fill me-1"></i> Jeda Sementara';
        }
    }
}

function appendBroadcastLog(line) {
    const consoleLog = document.getElementById('broadcastConsoleLog');
    if (!consoleLog) return;
    consoleLog.textContent += `[${new Date().toLocaleTimeString('id-ID')}] ${line}\n`;
    consoleLog.scrollTop = consoleLog.scrollHeight;
}

// =========================================================================
// MASTER QUEUE RUNNER: OPENWA 8-LAYER ANTI-BAN / ASISTEN 1-KLIK / FONNTE
// =========================================================================
async function startBroadcastQueue() {
    if (currentBroadcastTargets.length === 0) {
        Swal.fire({
            icon: 'warning',
            title: 'Tidak Ada Target',
            text: 'Silakan pilih toko yang ingin dikirimi broadcast atau gunakan mode filter.',
            confirmButtonColor: '#059669'
        });
        return;
    }

    const bodyText = document.getElementById('broadcastMessageText').value.trim();
    if (!bodyText && !broadcastMediaFile) {
        Swal.fire({
            icon: 'warning',
            title: 'Isi Pesan & Brosur Kosong',
            text: 'Tuliskan isi pesan penawaran atau lampirkan gambar brosur terlebih dahulu.',
            confirmButtonColor: '#059669'
        });
        return;
    }
    const templateText = getFullBroadcastTemplate();

    const sendMethod = document.querySelector('input[name="send_method"]:checked')?.value || 'openwa';

    // 1. MODE ASISTEN 1-KLIK
    if (sendMethod === 'direct') {
        document.getElementById('broadcastSetupScreen').classList.add('d-none');
        document.getElementById('broadcastDirectAssistantScreen').classList.remove('d-none');
        document.getElementById('broadcastProgressScreen').classList.add('d-none');
        document.getElementById('broadcastModalFooter').classList.add('d-none');
        directTargetIndex = 0;
        renderDirectCurrentTarget();
        return;
    }

    // Jika ada brosur dipilih, pastikan sudah terunggah ke server sebelum mulai antrean
    if (broadcastMediaFile && !broadcastMediaToken) {
        const uploadedOk = await ensureBroadcastMediaUploaded();
        if (!uploadedOk) return;
    }

    // 2. MODE OPENWA 8-LAPIS ANTI-BAN PRO
    if (sendMethod === 'openwa') {
        const profileKey = document.getElementById('openwaPacingProfile')?.value || 'ultra';
        const PACING = {
            ultra:  { label: 'Ultra Aman (25–50 dtk + istirahat 3 mnt / 10 pesan)', minSec: 25, maxSec: 50, batchSize: 10, cooldownSec: 180 },
            normal: { label: 'Normal Aman (15–30 dtk + istirahat 2 mnt / 15 pesan)', minSec: 15, maxSec: 30, batchSize: 15, cooldownSec: 120 },
            fast:   { label: 'Cepat (8–18 dtk + istirahat 1 mnt / 20 pesan)',       minSec: 8,  maxSec: 18, batchSize: 20, cooldownSec: 60  }
        };
        const pace = PACING[profileKey] || PACING.ultra;

        const sessionMode      = document.getElementById('openwaSessionSelect')?.value || 'auto_rotate';
        const precheckWa       = document.getElementById('chkOpenwaPrecheck')?.checked ? 1 : 0;
        const skipRecent       = document.getElementById('chkOpenwaDedup')?.checked ? 1 : 0;
        const simulateTyping   = document.getElementById('chkOpenwaTyping')?.checked ? 1 : 0;
        const enableSpintax    = document.getElementById('chkOpenwaSpintax')?.checked ? 1 : 0;
        const logFu            = document.getElementById('chkOpenwaLogFu')?.checked ? 1 : 0;
        const enforceWorkHours = document.getElementById('chkOpenwaWorkHours')?.checked ? 1 : 0;

        const mediaSummaryHtml = broadcastMediaToken
            ? `<br>Lampiran Brosur: <b>🖼️ ${escapeBroadcastHtml(broadcastMediaOrigName)}</b>`
            : '';

        const confirmRes = await Swal.fire({
            title: 'Jalankan OpenWA Anti-Ban Pro?',
            html: `Target: <b>${currentBroadcastTargets.length} toko</b><br>Profil: <b>${pace.label}</b>${mediaSummaryHtml}<br><small class="text-muted">Nomor mati &amp; toko duplikat akan dilewati otomatis demi keamanan akun WA sales.</small>`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: '🚀 Ya, Mulai Aman',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#10B981'
        });
        if (!confirmRes.isConfirmed) return;

        prepareProgressScreen('Menjalankan OpenWA 8-Layer Anti-Ban Engine...');
        appendBroadcastLog(`🛡️ OpenWA Anti-Ban dimulai (${currentBroadcastTargets.length} target | Profil: ${profileKey.toUpperCase()}${broadcastMediaToken ? ' | + Brosur: ' + broadcastMediaOrigName : ''})`);

        let successCount = 0;
        let skipCount    = 0;
        let failCount    = 0;
        let sentInBatch  = 0;
        const total      = currentBroadcastTargets.length;

        for (let i = 0; i < total; i++) {
            while (isBroadcastPaused && !shouldStopBroadcast) {
                document.getElementById('txtLiveStatus').textContent = '⏸️ Dijeda sementara...';
                await new Promise(r => setTimeout(r, 400));
            }
            if (shouldStopBroadcast) {
                appendBroadcastLog('⚠️ Pengiriman dihentikan oleh pengguna.');
                break;
            }

            const target = currentBroadcastTargets[i];
            const currentNum = i + 1;
            updateProgressBarUI(currentNum, total, `Memproses (${currentNum}/${total}): ${target.nama_toko}...`);

            let wasActuallySent = false;

            try {
                const fd = new URLSearchParams({
                    action: 'send_single_openwa',
                    phone: target.phone,
                    message: templateText,
                    media_token: broadcastMediaToken || '',
                    media_name: broadcastMediaOrigName || '',
                    customer_id: target.id,
                    customer_name: target.nama_toko,
                    customer_pic: target.pic || 'Bpk/Ibu',
                    customer_city: target.city || '-',
                    customer_sales: target.sales || 'Sales Loewix',
                    session_mode: sessionMode,
                    precheck_wa: precheckWa,
                    skip_recent: skipRecent,
                    simulate_typing: simulateTyping,
                    enable_spintax: enableSpintax,
                    log_fu: logFu,
                    enforce_work_hours: enforceWorkHours
                });

                const res = await fetch('ajax_wa_broadcast.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: fd.toString()
                }).then(r => r.json());

                if (res.success && res.skipped) {
                    skipCount++;
                    const icon = res.skip_reason === 'not_wa' ? '📵' : '⏭️';
                    appendBroadcastLog(`${icon} (${currentNum}/${total}) SKIP ${target.nama_toko} — ${res.message}`);
                } else if (res.success) {
                    successCount++;
                    sentInBatch++;
                    wasActuallySent = true;
                    const senderBadge = document.getElementById('txtActiveSenderBadge');
                    if (senderBadge) {
                        senderBadge.innerHTML = `<i class="bi bi-whatsapp me-1"></i> Aktif: ${escapeBroadcastHtml(res.session_label)} • Terpakai ${res.sent_today}/${res.daily_limit} hari ini`;
                    }
                    const mediaTag = res.has_media ? ' 🖼️+Brosur' : '';
                    appendBroadcastLog(`✅ (${currentNum}/${total}) TERKIRIM${mediaTag} ke ${target.nama_toko} (${res.phone}) via [${res.session_label}] (typing ${res.typing_sec}d • kuota ${res.sent_today}/${res.daily_limit})`);
                } else {
                    failCount++;
                    appendBroadcastLog(`❌ (${currentNum}/${total}) GAGAL ${target.nama_toko}: ${res.message}`);
                    if (res.stop_queue) {
                        appendBroadcastLog(`🛑 ANTREAN DIHENTIKAN OTOMATIS DEMI KEAMANAN: ${res.message}`);
                        break;
                    }
                }
            } catch (err) {
                failCount++;
                appendBroadcastLog(`❌ (${currentNum}/${total}) Error jaringan saat menghubungi server CRM.`);
            }

            document.getElementById('txtSuccessCount').textContent = successCount;
            document.getElementById('txtSkipCount').textContent    = skipCount;
            document.getElementById('txtFailCount').textContent    = failCount;

            if (i < total - 1 && !shouldStopBroadcast) {
                if (!wasActuallySent) {
                    // Nomor di-skip (bukan WA / duplikat) -> lanjut cepat 1 detik
                    await waitSmartCountdown(1, '⏭️ Melanjutkan target berikutnya dalam');
                } else if (sentInBatch >= pace.batchSize) {
                    // Layer 4B: Batch Cooldown / Coffee Break Anti-Ban
                    sentInBatch = 0;
                    appendBroadcastLog(`☕ Istirahat Batch Anti-Ban (${pace.batchSize} pesan terkirim) — jeda aman ${pace.cooldownSec} detik agar akun tetap sehat...`);
                    await waitSmartCountdown(pace.cooldownSec, '☕ Istirahat Batch Anti-Ban:');
                } else {
                    // Layer 4A: Randomized Human Jitter Delay
                    const jitterSec = Math.floor(Math.random() * (pace.maxSec - pace.minSec + 1)) + pace.minSec;
                    await waitSmartCountdown(jitterSec, '⏳ Jeda acak manusiawi:');
                }
            }
        }

        finishProgressScreen(successCount, skipCount, failCount);
        return;
    }

    // 3. MODE FONNTE LEGACY
    const delaySec = parseInt(document.getElementById('broadcastDelaySelect').value) || 20;
    const logFu = document.getElementById('checkAutoLogFu').checked ? 1 : 0;

    const fonnteMediaHtml = broadcastMediaToken
        ? `<br>Lampiran Brosur: <b>🖼️ ${escapeBroadcastHtml(broadcastMediaOrigName)}</b>`
        : '';

    const confirmRes = await Swal.fire({
        title: 'Mulai Bot Gateway Fonnte?',
        html: `Akan mengirim otomatis ke <b>${currentBroadcastTargets.length} toko</b> dengan jeda acak <b>${delaySec}–${delaySec + 10} detik</b>.${fonnteMediaHtml}`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Ya, Jalankan Fonnte',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#10B981'
    });
    if (!confirmRes.isConfirmed) return;

    prepareProgressScreen('Sedang Mengirim via Gateway Fonnte...');
    appendBroadcastLog(`🚀 Memulai antrean Fonnte (${currentBroadcastTargets.length} target${broadcastMediaToken ? ' | + Brosur: ' + broadcastMediaOrigName : ''})...`);

    let successCount = 0;
    let failCount    = 0;
    const total      = currentBroadcastTargets.length;

    for (let i = 0; i < total; i++) {
        if (shouldStopBroadcast) {
            appendBroadcastLog('⚠️ Pengiriman dihentikan oleh pengguna.');
            break;
        }
        const target = currentBroadcastTargets[i];
        const currentNum = i + 1;
        updateProgressBarUI(currentNum, total, `Mengirim ke: ${target.nama_toko}...`);

        const personalizedMsg = renderSpintaxClient(templateText, target, true);
        try {
            const fd = new URLSearchParams({
                action: 'send_single',
                phone: target.phone,
                message: personalizedMsg,
                media_token: broadcastMediaToken || '',
                media_name: broadcastMediaOrigName || '',
                customer_id: target.id,
                customer_name: target.nama_toko,
                log_fu: logFu
            });
            const sendResult = await fetch('ajax_wa_broadcast.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: fd.toString()
            }).then(r => r.json());

            if (sendResult.success) {
                successCount++;
                appendBroadcastLog(`✅ (${currentNum}/${total}) Sukses ke ${target.nama_toko} (${target.phone})`);
            } else {
                failCount++;
                appendBroadcastLog(`❌ (${currentNum}/${total}) Gagal ke ${target.nama_toko}: ${sendResult.message}`);
            }
        } catch (err) {
            failCount++;
            appendBroadcastLog(`❌ (${currentNum}/${total}) Error jaringan ke ${target.nama_toko}`);
        }

        document.getElementById('txtSuccessCount').textContent = successCount;
        document.getElementById('txtFailCount').textContent    = failCount;

        if (i < total - 1 && !shouldStopBroadcast) {
            const randWait = delaySec + Math.floor(Math.random() * 11);
            await waitSmartCountdown(randWait, '⏳ Jeda aman Fonnte:');
        }
    }

    finishProgressScreen(successCount, 0, failCount);
}

function prepareProgressScreen(headingText) {
    document.getElementById('broadcastSetupScreen').classList.add('d-none');
    document.getElementById('broadcastDirectAssistantScreen')?.classList.add('d-none');
    document.getElementById('broadcastProgressScreen').classList.remove('d-none');
    document.getElementById('broadcastModalFooter').classList.add('d-none');
    document.getElementById('spinnerBroadcasting').classList.remove('d-none');
    document.getElementById('iconBroadcastDone').classList.add('d-none');
    document.getElementById('iconBroadcastDone').classList.remove('d-flex');
    document.getElementById('btnFinishBroadcast').classList.add('d-none');
    document.getElementById('btnCancelBroadcast').classList.remove('d-none');
    document.getElementById('btnPauseBroadcast').classList.remove('d-none');
    document.getElementById('txtProgressHeading').textContent = headingText;
    document.getElementById('txtSuccessCount').textContent = '0';
    document.getElementById('txtSkipCount').textContent = '0';
    document.getElementById('txtFailCount').textContent = '0';
    document.getElementById('broadcastConsoleLog').textContent = '';

    isBroadcastRunning = true;
    isBroadcastPaused  = false;
    shouldStopBroadcast = false;
}

function updateProgressBarUI(currentNum, total, liveText) {
    const pct = Math.round((currentNum / Math.max(1, total)) * 100);
    const pBar = document.getElementById('progressBarBroadcast');
    if (pBar) {
        pBar.style.width = pct + '%';
        pBar.textContent = pct + '%';
        pBar.setAttribute('aria-valuenow', pct);
    }
    document.getElementById('txtProgressCount').textContent = `${currentNum} / ${total}`;
    document.getElementById('txtLiveStatus').textContent = liveText;
}

function finishProgressScreen(successCount, skipCount, failCount) {
    isBroadcastRunning = false;
    isBroadcastPaused  = false;
    document.getElementById('spinnerBroadcasting').classList.add('d-none');
    document.getElementById('iconBroadcastDone').classList.remove('d-none');
    document.getElementById('iconBroadcastDone').classList.add('d-flex');
    document.getElementById('txtProgressHeading').textContent = 'Pengiriman Broadcast Selesai!';
    document.getElementById('txtProgressSub').textContent = `Terkirim: ${successCount} | Di-skip Aman: ${skipCount} | Gagal: ${failCount}`;
    document.getElementById('txtLiveStatus').textContent = 'Selesai';
    document.getElementById('btnCancelBroadcast').classList.add('d-none');
    document.getElementById('btnPauseBroadcast').classList.add('d-none');
    document.getElementById('btnFinishBroadcast').classList.remove('d-none');
}

// Pergantian Mode Target (Terpilih vs Filter)
async function handleTargetModeChange() {
    const mode = document.querySelector('input[name="target_mode"]:checked')?.value || 'selected';
    const badgeSummary = document.getElementById('badgeTargetSummary');
    const btnCount = document.getElementById('txtBtnTargetCount');
    const warningNoPhone = document.getElementById('targetWarningNoPhone');

    if (mode === 'selected') {
        currentBroadcastTargets = Array.from(selectedBroadcastMap.values()).filter(t => t.phone && t.phone.length >= 9);
        const totalSelected = selectedBroadcastMap.size;
        const validCount = currentBroadcastTargets.length;
        
        if (badgeSummary) badgeSummary.textContent = `${validCount} Target Siap`;
        if (btnCount) btnCount.textContent = validCount;

        if (warningNoPhone) {
            warningNoPhone.classList.toggle('d-none', totalSelected <= validCount);
        }
    } else {
        if (badgeSummary) badgeSummary.textContent = 'Memuat target filter...';
        if (btnCount) btnCount.textContent = '...';

        const urlParams = new URLSearchParams(window.location.search);
        const postData = new URLSearchParams({
            action: 'get_filter_targets',
            filter_kota: urlParams.get('filter_kota') || '',
            filter_kategori: urlParams.get('filter_kategori') || '',
            filter_sumber: urlParams.get('filter_sumber') || '',
            filter_aktif: urlParams.get('filter_aktif') || '',
            filter_sales: urlParams.get('filter_sales') || '',
            filter_fu: urlParams.get('filter_fu') || '',
            search: urlParams.get('search') || '',
            max_limit: '100'
        });

        try {
            const data = await fetch('ajax_wa_broadcast.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: postData.toString()
            }).then(r => r.json());

            if (data.success) {
                currentBroadcastTargets = data.targets;
                if (badgeSummary) badgeSummary.textContent = `${data.total} Target (Sesuai Filter)`;
                if (btnCount) btnCount.textContent = data.total;
                warningNoPhone?.classList.add('d-none');
            } else {
                if (badgeSummary) badgeSummary.textContent = '0 Target';
                if (btnCount) btnCount.textContent = '0';
            }
        } catch (err) {
            if (badgeSummary) badgeSummary.textContent = 'Gagal memuat target';
            if (btnCount) btnCount.textContent = '0';
        }
    }
    updateLivePreview();
}

let previewTargetIndex = 0;

function selectPreviewTarget(idx) {
    previewTargetIndex = idx;
    updateLivePreview();
}

// Live WhatsApp Preview (Support Spintax + Variabel + Multi-Target Switcher)
function updateLivePreview() {
    const text = getFullBroadcastTemplate();
    const charCountEl = document.getElementById('txtCharCount');
    if (charCountEl) charCountEl.textContent = text.length + ' karakter';

    if (previewTargetIndex >= currentBroadcastTargets.length) {
        previewTargetIndex = 0;
    }

    const chipsWrap = document.getElementById('waPreviewTargetChips');
    if (chipsWrap) {
        if (currentBroadcastTargets.length > 1) {
            const shown = currentBroadcastTargets.slice(0, 6);
            chipsWrap.innerHTML = shown.map((t, idx) =>
                `<button type="button" class="wa-preview-chip ${idx === previewTargetIndex ? 'active' : ''}" onclick="selectPreviewTarget(${idx})">${idx + 1}. ${escapeBroadcastHtml((t.nama_toko || 'Toko').slice(0, 18))}</button>`
            ).join('') + (currentBroadcastTargets.length > 6 ? `<span class="wa-preview-chip" style="cursor:default; opacity:0.75;">+${currentBroadcastTargets.length - 6} lagi</span>` : '');
            chipsWrap.classList.remove('d-none');
        } else {
            chipsWrap.classList.add('d-none');
            chipsWrap.innerHTML = '';
        }
    }

    const sample = currentBroadcastTargets.length > 0 ? currentBroadcastTargets[previewTargetIndex] : {
        nama_toko: 'Toko CCTV Jaya',
        pic: 'Bpk. Hendra',
        city: 'Depok',
        sales: 'Edi Suprianto'
    };

    const previewCustomerLabel = document.getElementById('lblPreviewCustomerName');
    if (previewCustomerLabel) previewCustomerLabel.textContent = `Pratinjau #${previewTargetIndex + 1}: ${sample.nama_toko}`;

    const phoneHeaderName = document.getElementById('waPhoneHeaderName');
    if (phoneHeaderName) phoneHeaderName.textContent = sample.nama_toko || 'Toko CCTV';

    const useSpintax = document.getElementById('chkOpenwaSpintax')?.checked !== false;
    const parsed = renderSpintaxClient(text, sample, useSpintax);

    const htmlParsed = escapeBroadcastHtml(parsed)
        .replace(/\*([^\*]+)\*/g, '<strong>$1</strong>')
        .replace(/_([^_]+)_/g, '<em>$1</em>')
        .replace(/\n/g, '<br>');

    const bubble = document.getElementById('waBubbleContent');
    if (bubble) {
        if (text.trim() === '' && broadcastMediaDataUrl) {
            bubble.innerHTML = '';
            bubble.style.display = 'none';
        } else {
            bubble.style.display = 'block';
            bubble.innerHTML = htmlParsed;
        }
    }

    const mediaWrap = document.getElementById('waBubbleMediaWrap');
    const mediaImg  = document.getElementById('waBubbleMediaImg');
    if (mediaWrap && mediaImg) {
        if (broadcastMediaDataUrl) {
            mediaImg.src = broadcastMediaDataUrl;
            mediaWrap.classList.remove('d-none');
        } else {
            mediaImg.src = '';
            mediaWrap.classList.add('d-none');
        }
    }

    const now = new Date();
    const timeStr = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
    const clock = document.getElementById('waBubbleClock');
    if (clock) clock.textContent = timeStr;
    const statusClock = document.getElementById('waStatusBarClock');
    if (statusClock) statusClock.textContent = timeStr;
}

// =========================================================================
// LAMPIRAN GAMBAR BROSUR / KATALOG BROADCAST (UPLOAD + LIVE PREVIEW + COPY)
// =========================================================================
let broadcastMediaFile = null;
let broadcastMediaDataUrl = '';
let broadcastMediaToken = '';
let broadcastMediaOrigName = '';
let broadcastMediaUploadPromise = null;

function onBroadcastMediaInputChange(input) {
    if (input && input.files && input.files[0]) {
        handleBroadcastMediaFile(input.files[0]);
    }
}

function handleBroadcastMediaFile(file) {
    const allowed = ['image/jpeg', 'image/png', 'image/webp'];
    if (!allowed.includes(file.type)) {
        Swal.fire({
            icon: 'warning',
            title: 'Format Tidak Didukung',
            text: 'Gunakan gambar format JPG, PNG, atau WEBP (maksimal 5 MB).',
            confirmButtonColor: '#059669'
        });
        return;
    }
    if (file.size > 5 * 1024 * 1024) {
        Swal.fire({
            icon: 'warning',
            title: 'File Terlalu Besar',
            text: 'Ukuran gambar brosur maksimal 5 MB agar pengiriman WhatsApp cepat & aman.',
            confirmButtonColor: '#059669'
        });
        return;
    }

    // Hapus token lama di server jika ganti gambar
    if (broadcastMediaToken) {
        const oldTok = broadcastMediaToken;
        fetch('ajax_wa_broadcast.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ action: 'delete_broadcast_media', media_token: oldTok }).toString()
        }).catch(() => {});
    }

    broadcastMediaFile = file;
    broadcastMediaOrigName = file.name;
    broadcastMediaToken = '';

    const dropzone = document.getElementById('waMediaDropzone');
    const card     = document.getElementById('waMediaPreviewCard');
    const nameEl   = document.getElementById('waMediaFileName');
    const sizeEl   = document.getElementById('waMediaFileSize');
    const statusEl = document.getElementById('waMediaStatusBadge');
    const thumbEl  = document.getElementById('waMediaThumbImg');

    if (dropzone) dropzone.classList.add('d-none');
    if (card) card.classList.remove('d-none');
    if (nameEl) nameEl.textContent = file.name;
    if (sizeEl) sizeEl.textContent = (file.size / 1024).toFixed(1) + ' KB';
    if (statusEl) {
        statusEl.style.background = 'rgba(0, 113, 227, 0.12)';
        statusEl.style.color = '#0071E3';
        statusEl.textContent = 'Mengunggah ke server…';
    }

    // Pratinjau instan di thumbnail & balon chat smartphone
    const reader = new FileReader();
    reader.onload = function(ev) {
        broadcastMediaDataUrl = ev.target.result || '';
        if (thumbEl) thumbEl.src = broadcastMediaDataUrl;
        updateLivePreview();
    };
    reader.readAsDataURL(file);

    // Upload langsung sekali ke server (dipakai ulang ke seluruh target antrean)
    broadcastMediaUploadPromise = uploadBroadcastMediaNow(file);
}

async function uploadBroadcastMediaNow(file) {
    const statusEl = document.getElementById('waMediaStatusBadge');
    try {
        const fd = new FormData();
        fd.append('action', 'upload_broadcast_media');
        fd.append('media_file', file);

        const res = await fetch('ajax_wa_broadcast.php', {
            method: 'POST',
            body: fd
        }).then(r => r.json());

        if (res && res.success && res.media_token) {
            broadcastMediaToken = res.media_token;
            if (statusEl) {
                statusEl.style.background = 'rgba(16, 185, 129, 0.14)';
                statusEl.style.color = '#047857';
                statusEl.textContent = '✓ Siap kirim (Gambar + Caption)';
            }
            return true;
        } else {
            if (statusEl) {
                statusEl.style.background = 'rgba(239, 68, 68, 0.12)';
                statusEl.style.color = '#DC2626';
                statusEl.textContent = 'Gagal unggah';
            }
            Swal.fire({
                icon: 'error',
                title: 'Gagal Mengunggah Brosur',
                text: (res && res.message) ? res.message : 'Terjadi kesalahan saat menyimpan gambar di server.',
                confirmButtonColor: '#059669'
            });
            return false;
        }
    } catch (err) {
        if (statusEl) {
            statusEl.style.background = 'rgba(239, 68, 68, 0.12)';
            statusEl.style.color = '#DC2626';
            statusEl.textContent = 'Error jaringan';
        }
        return false;
    }
}

async function ensureBroadcastMediaUploaded() {
    if (!broadcastMediaFile) return true;
    if (broadcastMediaToken) return true;
    if (broadcastMediaUploadPromise) {
        const ok = await broadcastMediaUploadPromise;
        if (ok && broadcastMediaToken) return true;
    }
    return await uploadBroadcastMediaNow(broadcastMediaFile);
}

function clearBroadcastMedia() {
    if (broadcastMediaToken) {
        const oldTok = broadcastMediaToken;
        fetch('ajax_wa_broadcast.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ action: 'delete_broadcast_media', media_token: oldTok }).toString()
        }).catch(() => {});
    }
    broadcastMediaFile = null;
    broadcastMediaDataUrl = '';
    broadcastMediaToken = '';
    broadcastMediaOrigName = '';
    broadcastMediaUploadPromise = null;

    const inp = document.getElementById('broadcastMediaInput');
    if (inp) inp.value = '';
    document.getElementById('waMediaDropzone')?.classList.remove('d-none');
    document.getElementById('waMediaPreviewCard')?.classList.add('d-none');
    updateLivePreview();
}

async function copyBroadcastMediaToClipboard() {
    if (!broadcastMediaDataUrl) return;
    try {
        const img = new Image();
        img.src = broadcastMediaDataUrl;
        await new Promise((resolve, reject) => {
            img.onload = resolve;
            img.onerror = reject;
        });
        const canvas = document.createElement('canvas');
        canvas.width = img.naturalWidth;
        canvas.height = img.naturalHeight;
        canvas.getContext('2d').drawImage(img, 0, 0);
        const pngBlob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
        await navigator.clipboard.write([new ClipboardItem({ 'image/png': pngBlob })]);
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: 'Gambar brosur tersalin! Tempel (Ctrl+V / Cmd+V) di WhatsApp.',
            showConfirmButton: false,
            timer: 2500
        });
    } catch (e) {
        Swal.fire({
            icon: 'info',
            title: 'Salin Manual',
            text: 'Browser tidak mengizinkan salin gambar otomatis. Anda tetap bisa melampirkan file brosur langsung dari komputer saat WhatsApp terbuka.',
            confirmButtonColor: '#059669'
        });
    }
}

// Drag & Drop support untuk dropzone brosur
(function initBroadcastMediaDragDrop() {
    const dz = document.getElementById('waMediaDropzone');
    if (!dz) return;
    ['dragenter', 'dragover'].forEach(evt => {
        dz.addEventListener(evt, e => {
            e.preventDefault();
            e.stopPropagation();
            dz.classList.add('dragover');
        });
    });
    ['dragleave', 'drop'].forEach(evt => {
        dz.addEventListener(evt, e => {
            e.preventDefault();
            e.stopPropagation();
            dz.classList.remove('dragover');
        });
    });
    dz.addEventListener('drop', e => {
        if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
            handleBroadcastMediaFile(e.dataTransfer.files[0]);
        }
    });
})();

function escapeBroadcastHtml(text) {
    const div = document.createElement('div');
    div.textContent = text == null ? '' : String(text);
    return div.innerHTML;
}

function insertVariableTag(tag) {
    const textarea = document.getElementById('broadcastMessageText');
    if (!textarea) return;
    const start = textarea.selectionStart;
    const end = textarea.selectionEnd;
    const before = textarea.value.substring(0, start);
    const after = textarea.value.substring(end, textarea.value.length);
    textarea.value = before + tag + after;
    textarea.selectionStart = textarea.selectionEnd = start + tag.length;
    textarea.focus();
    updateLivePreview();
}

function applyQuickTemplate() {
    const sel = document.getElementById('selectQuickTemplate');
    const val = sel.value;
    if (QUICK_TEMPLATES[val]) {
        document.getElementById('broadcastMessageText').value = QUICK_TEMPLATES[val];
        updateLivePreview();
    }
}

function cancelBroadcastQueue() {
    shouldStopBroadcast = true;
    isBroadcastPaused = false;
    document.getElementById('txtLiveStatus').textContent = 'Menghentikan pengiriman...';
}

function finishBroadcastReload() {
    window.location.reload();
}
</script>