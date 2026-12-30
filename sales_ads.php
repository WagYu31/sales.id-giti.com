<?php
$page_title = 'Laporan Penjualan Online';
require_once 'includes/db.php';
require_once 'includes/header.php';

$search = $_GET['search'] ?? '';
$platform = $_GET['platform'] ?? '';
$start_date = $_GET['start_date'] ?? '';
$end_date = $_GET['end_date'] ?? '';
$sort = $_GET['sort'] ?? 'tanggal';
$order = $_GET['order'] ?? 'DESC';

$limit = 20;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

$active_rate = (float)($conn->query("SELECT rate_percentage FROM ads_settings ORDER BY id DESC LIMIT 1")->fetch_assoc()['rate_percentage'] ?? 15);
$total_sales_all = (float)($conn->query("SELECT SUM(total_amount) FROM sales_reports")->fetch_row()[0] ?? 0);

$last_t = $conn->query("SELECT tanggal_topup, remaining_balance FROM ads_topups ORDER BY tanggal_topup DESC, id DESC LIMIT 1")->fetch_assoc();
$l_rem = (float)($last_t['remaining_balance'] ?? 0);
$last_date = $last_t ? date('Y-m-d', strtotime($last_t['tanggal_topup'])) : '2000-01-01';
$new_sales_global = (float)($conn->query("SELECT SUM(total_amount) FROM sales_reports WHERE tanggal > '$last_date'")->fetch_row()[0] ?? 0);
$realtime_balance = ($new_sales_global * ($active_rate / 100)) + $l_rem;

$where = "WHERE (invoice_no LIKE '%$search%' OR no_po LIKE '%$search%')";
if ($platform) $where .= " AND platform = '$platform'";
if ($start_date && $end_date) $where .= " AND tanggal BETWEEN '$start_date' AND '$end_date'";

$sql = "SELECT * FROM sales_reports $where ORDER BY $sort $order LIMIT $limit OFFSET $offset";
$query = $conn->query($sql);
$total_data = $conn->query("SELECT COUNT(*) FROM sales_reports $where")->fetch_row()[0];
$total_pages = ceil($total_data / $limit);

$sum_sales = (float)($conn->query("SELECT SUM(total_amount) FROM sales_reports $where")->fetch_row()[0] ?? 0);
$where_ads = "WHERE 1=1";
if ($platform) $where_ads .= " AND platform = '$platform'";
if ($start_date && $end_date) $where_ads .= " AND DATE(tanggal_topup) BETWEEN '$start_date' AND '$end_date'";
$sum_ads = (float)($conn->query("SELECT SUM(topup_amount) FROM ads_topups $where_ads")->fetch_row()[0] ?? 0);

$upload_flash = null;
if (!empty($_SESSION['ads_upload_flash'])) {
    $upload_flash = $_SESSION['ads_upload_flash'];
    unset($_SESSION['ads_upload_flash']);
}
?>

<style>
.ads-hero {
    background: linear-gradient(135deg, #0F172A 0%, #1E3A5F 50%, #2563EB 100%);
    border-radius: 20px;
    padding: 32px 36px;
    margin-bottom: 28px;
    color: #FFFFFF;
    position: relative;
    overflow: hidden;
    box-shadow: 0 10px 30px -10px rgba(37, 99, 235, 0.4);
}

.ads-hero::before {
    content: '';
    position: absolute;
    top: -50px; right: -50px;
    width: 250px; height: 250px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
}

.ads-hero-title {
    font-size: 26px;
    font-weight: 800;
    margin-bottom: 6px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    letter-spacing: -0.5px;
}

.ads-hero-subtitle {
    font-size: 14px;
    color: rgba(226, 232, 240, 0.85);
    margin: 0;
    max-width: 600px;
}

/* ── Modern Draggable Upload Excel Modal ── */
#modalUpload.modal {
    pointer-events: auto;
}
#modalUpload .modal-dialog {
    max-width: 500px;
    transition: none;
}
#modalUpload .modal-content {
    border-radius: 14px !important;
    border: 1px solid #CBD5E1 !important;
    box-shadow: 0 24px 54px -12px rgba(15, 23, 42, 0.34), 0 8px 20px -6px rgba(15, 23, 42, 0.16) !important;
    overflow: hidden;
    background: #FFFFFF;
}
#modalUpload .upload-drag-header {
    background: linear-gradient(135deg, #0F172A 0%, #1B2738 100%);
    color: #FFFFFF;
    padding: 14px 18px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    cursor: grab;
    user-select: none;
    -webkit-user-select: none;
    touch-action: none;
    border-bottom: 2px solid #C62828 !important;
}
#modalUpload .upload-drag-header.is-dragging {
    cursor: grabbing;
}
.upload-drag-grip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 24px;
    height: 24px;
    border-radius: 6px;
    background: rgba(255, 255, 255, 0.10);
    color: #94A3B8;
    font-size: 14px;
    flex-shrink: 0;
}
.upload-drag-header:hover .upload-drag-grip {
    background: rgba(255, 255, 255, 0.18);
    color: #FFFFFF;
}
.upload-drag-hint {
    font-size: 10px;
    font-weight: 700;
    color: #94A3B8;
    background: rgba(255, 255, 255, 0.08);
    border: 1px solid rgba(255, 255, 255, 0.12);
    padding: 2px 8px;
    border-radius: 999px;
    letter-spacing: 0.02em;
    white-space: nowrap;
}

/* Dropzone */
.excel-dropzone {
    position: relative;
    border: 2px dashed #CBD5E1;
    border-radius: 12px;
    background: #F8FAFC;
    padding: 28px 20px;
    text-align: center;
    cursor: pointer;
    transition: border-color 0.18s ease, background-color 0.18s ease, box-shadow 0.18s ease, transform 0.18s ease;
}
.excel-dropzone:hover {
    border-color: #3B82F6;
    background: #EFF6FF;
}
.excel-dropzone.is-dragover {
    border-color: #059669;
    background: #ECFDF5;
    box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.16);
    transform: scale(1.01);
}
.excel-dropzone.is-invalid {
    border-color: #DC2626;
    background: #FEF2F2;
}
.excel-dz-icon {
    width: 56px;
    height: 56px;
    margin: 0 auto 12px;
    border-radius: 14px;
    background: linear-gradient(135deg, #ECFDF5 0%, #D1FAE5 100%);
    border: 1px solid #A7F3D0;
    color: #059669;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 26px;
    transition: transform 0.2s ease;
}
.excel-dropzone:hover .excel-dz-icon,
.excel-dropzone.is-dragover .excel-dz-icon {
    transform: translateY(-3px) scale(1.05);
}
.excel-dz-title {
    font-size: 14.5px;
    font-weight: 800;
    color: #0F172A;
    margin-bottom: 4px;
}
.excel-dz-sub {
    font-size: 12px;
    color: #64748B;
    margin-bottom: 12px;
}
.excel-dz-sub span {
    color: #2563EB;
    font-weight: 700;
    text-decoration: underline;
    text-underline-offset: 2px;
}
.excel-ext-row {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
    justify-content: center;
}
.excel-ext-chip {
    font-size: 10px;
    font-weight: 800;
    color: #475569;
    background: #FFFFFF;
    border: 1px solid #CBD5E1;
    padding: 2px 8px;
    border-radius: 4px;
    letter-spacing: 0.04em;
}

/* Selected File Card */
.excel-file-preview {
    display: none;
    align-items: center;
    gap: 12px;
    padding: 13px 14px;
    background: #ECFDF5;
    border: 1.5px solid #6EE7B7;
    border-radius: 10px;
    text-align: left;
}
.excel-file-preview.show {
    display: flex;
}
.excel-file-badge {
    width: 42px;
    height: 42px;
    border-radius: 10px;
    background: #059669;
    color: #FFFFFF;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    flex-shrink: 0;
}
.excel-file-meta {
    flex: 1;
    min-width: 0;
}
.excel-file-name {
    font-size: 13px;
    font-weight: 800;
    color: #0F172A;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.excel-file-size {
    font-size: 11px;
    font-weight: 600;
    color: #047857;
    margin-top: 1px;
}
.excel-file-remove {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    border: 1px solid #A7F3D0;
    background: #FFFFFF;
    color: #DC2626;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    transition: all 0.15s ease;
}
.excel-file-remove:hover {
    background: #DC2626;
    border-color: #DC2626;
    color: #FFFFFF;
}

/* Format Guide & Template Bar */
.excel-cols-hint {
    background: #F8FAFC;
    border: 1px solid #E2E8F0;
    border-radius: 8px;
    padding: 9px 12px;
    margin-top: 12px;
    text-align: left;
}
.excel-cols-title {
    font-size: 10.5px;
    font-weight: 800;
    color: #475569;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    margin-bottom: 5px;
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.excel-cols-list {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}
.excel-col-pill {
    font-size: 10.5px;
    font-weight: 600;
    color: #334155;
    background: #FFFFFF;
    border: 1px solid #CBD5E1;
    padding: 1.5px 7px;
    border-radius: 4px;
}
.excel-col-pill b {
    color: #1D4ED8;
}
.excel-err-msg {
    display: none;
    margin-top: 8px;
    padding: 7px 11px;
    border-radius: 6px;
    background: #FEF2F2;
    border: 1px solid #FECACA;
    color: #B91C1C;
    font-size: 12px;
    font-weight: 600;
    text-align: left;
}
.excel-err-msg.show {
    display: flex;
    align-items: center;
    gap: 6px;
}
.modal-backdrop.upload-soft-backdrop {
    opacity: 0.24 !important;
}
</style>

<!-- Hero Header -->
<div class="ads-hero">
    <div class="d-flex flex-wrap justify-content-between align-items-center position-relative" style="z-index:2;">
        <div>
            <div class="d-flex align-items-center gap-2 mb-2" style="font-size:12px; color:rgba(147,197,253,0.9); font-weight:600;">
                <a href="customer_management.php" style="color:inherit; text-decoration:none;">Dashboard</a>
                <span>›</span>
                <span>Laporan Ads</span>
            </div>
            <h1 class="ads-hero-title">Laporan Penjualan Ads 📊</h1>
            <p class="ads-hero-subtitle">Monitoring saldo iklan real-time, total omzet penjualan online, dan riwayat klaim top-up ads.</p>
        </div>
    </div>
</div>

<?php if ($upload_flash): ?>
<div class="alert alert-<?php echo htmlspecialchars($upload_flash['type'] ?? 'info'); ?> alert-dismissible fade show d-flex align-items-center gap-3 shadow-sm mb-4" role="alert" style="border-radius:10px;">
    <i class="bi <?php echo ($upload_flash['type'] ?? '') === 'success' ? 'bi-check-circle-fill' : (($upload_flash['type'] ?? '') === 'danger' ? 'bi-exclamation-octagon-fill' : 'bi-info-circle-fill'); ?> fs-4"></i>
    <div class="flex-grow-1">
        <?php if (!empty($upload_flash['message'])): ?>
            <div class="fw-bold"><?php echo htmlspecialchars($upload_flash['message']); ?></div>
        <?php else: ?>
            <div class="fw-bold">
                Impor selesai — Terdeteksi: <span class="badge bg-dark"><?php echo htmlspecialchars($upload_flash['format'] ?? 'Excel'); ?></span>
            </div>
            <div class="small mt-1">
                <b><?php echo (int)($upload_flash['inserted'] ?? 0); ?></b> transaksi baru masuk
                (<b>Rp <?php echo number_format((float)($upload_flash['total_rp'] ?? 0), 0, ',', '.'); ?></b>)
                <?php if (!empty($upload_flash['duplicate'])): ?>
                    &bull; <span class="text-muted"><b><?php echo (int)$upload_flash['duplicate']; ?></b> data duplikat dilewati otomatis</span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
</div>
<?php endif; ?>

<!-- Stat Cards -->
<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-body p-4">
                <div class="row align-items-center g-3">
                    <div class="col-md-5 border-end">
                        <small class="text-muted d-block text-uppercase fw-bold mb-1" style="font-size:11px; letter-spacing:0.5px;">Sisa Jatah Saldo (Real-time)</small>
                        <h3 class="fw-extrabold mb-0 <?php echo $realtime_balance < 0 ? 'text-danger' : 'text-primary'; ?>" style="font-family:'Plus Jakarta Sans', sans-serif;">
                            Rp <?php echo number_format($realtime_balance, 0, ',', '.'); ?>
                        </h3>
                    </div>
                    <div class="col-md-4 border-end">
                        <small class="text-muted d-block text-uppercase fw-bold mb-1" style="font-size:11px; letter-spacing:0.5px;">Total Omzet Keseluruhan</small>
                        <h4 class="fw-bold mb-0 text-dark" style="font-family:'Plus Jakarta Sans', sans-serif;">Rp <?php echo number_format($total_sales_all, 0, ',', '.'); ?></h4>
                    </div>
                    <div class="col-md-3 d-flex flex-column gap-2">
                        <button class="btn btn-success btn-sm w-100 py-2 fw-bold" data-bs-toggle="modal" data-bs-target="#modalTopup"><i class="bi bi-plus-circle-fill me-1"></i> Input Top-Up</button>
                        <button class="btn btn-dark btn-sm w-100 py-2 fw-bold" data-bs-toggle="modal" data-bs-target="#modalUpload"><i class="bi bi-file-earmark-excel-fill me-1"></i> Upload Excel</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100 p-3 bg-white">
            <h6 class="fw-bold text-uppercase text-dark mb-3" style="font-size:12px; letter-spacing:0.5px;"><i class="bi bi-funnel-fill text-primary me-2"></i>Summary Hasil Filter</h6>
            <div class="d-flex justify-content-between border-bottom pb-2 mb-2">
                <span class="text-muted">Total Penjualan:</span> 
                <span class="fw-bold text-dark">Rp <?php echo number_format($sum_sales, 0, ',', '.'); ?></span>
            </div>
            <div class="d-flex justify-content-between">
                <span class="text-muted">Top-up Ads:</span> 
                <span class="fw-bold text-success">Rp <?php echo number_format($sum_ads, 0, ',', '.'); ?></span>
            </div>
        </div>
    </div>
</div>

<!-- Main Table Card -->
<div class="card">
    <div class="card-header p-3">
        <form method="GET" class="row g-2">
            <div class="col-md-3">
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" name="search" class="form-control border-start-0 ps-0" placeholder="Cari Invoice / No. PO" value="<?php echo htmlspecialchars($search); ?>">
                </div>
            </div>
            <div class="col-md-2">
                <select name="platform" class="form-select">
                    <option value="">Semua Platform</option>
                    <option value="SHOPEE" <?php if($platform=='SHOPEE') echo 'selected'; ?>>SHOPEE</option>
                    <option value="TIKTOK SHOP" <?php if($platform=='TIKTOK SHOP') echo 'selected'; ?>>TIKTOK SHOP</option>
                    <option value="TIKTOK ADS" <?php if($platform=='TIKTOK ADS') echo 'selected'; ?>>TIKTOK ADS</option>
                    <option value="TOKOPEDIA" <?php if($platform=='TOKOPEDIA') echo 'selected'; ?>>TOKOPEDIA</option>
                </select>
            </div>
            <div class="col-md-2"><input type="date" name="start_date" class="form-control" value="<?php echo htmlspecialchars($start_date); ?>"></div>
            <div class="col-md-2"><input type="date" name="end_date" class="form-control" value="<?php echo htmlspecialchars($end_date); ?>"></div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-filter"></i> Filter</button>
                <a href="sales_ads.php" class="btn btn-light border w-100">Reset</a>
            </div>
        </form>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-dark-header">
                    <tr>
                        <th class="ps-3"><a href="?sort=invoice_no&order=<?php echo $order=='ASC'?'DESC':'ASC'; ?>&search=<?php echo urlencode($search); ?>&platform=<?php echo urlencode($platform); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>" class="text-white text-decoration-none">Invoice ↕</a></th>
                        <th><a href="?sort=tanggal&order=<?php echo $order=='ASC'?'DESC':'ASC'; ?>&search=<?php echo urlencode($search); ?>&platform=<?php echo urlencode($platform); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>" class="text-white text-decoration-none">Tanggal ↕</a></th>
                        <th>Platform</th>
                        <th class="text-end">Nominal</th>
                        <th>Penjual</th>
                        <th class="text-center pe-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($query->num_rows == 0): ?>
                        <tr><td colspan="6" class="text-center p-5 text-muted">Belum ada data laporan penjualan.</td></tr>
                    <?php endif; ?>
                    <?php while($r = $query->fetch_assoc()): ?>
                    <tr>
                        <td class="fw-bold text-primary ps-3" style="font-family:'Plus Jakarta Sans', sans-serif;"><?php echo htmlspecialchars($r['invoice_no']); ?></td>
                        <td class="small fw-semibold text-muted"><?php echo date('d M Y', strtotime($r['tanggal'])); ?></td>
                        <td><span class="badge bg-secondary"><?php echo htmlspecialchars($r['platform']); ?></span></td>
                        <td class="text-end fw-bold text-dark">Rp <?php echo number_format($r['total_amount'], 0, ',', '.'); ?></td>
                        <td class="fw-semibold text-dark" style="font-size:13px;"><?php echo htmlspecialchars($r['nama_penjual']); ?></td>
                        <td class="text-center pe-3"><a href="process_ads.php?action=delete&id=<?php echo $r['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Hapus penjualan ini? Perhitungan saldo akan menyesuaikan otomatis.')"><i class="bi bi-trash-fill"></i></a></td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card-footer bg-white py-3 border-top-0">
        <nav>
            <ul class="pagination pagination-sm justify-content-center mb-0">
                <?php if ($total_pages > 1): ?>
                    <?php $adjacents = 2; ?>
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=1&search=<?php echo urlencode($search); ?>&platform=<?php echo urlencode($platform); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>&sort=<?php echo urlencode($sort); ?>&order=<?php echo urlencode($order); ?>">&laquo;</a>
                        </li>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?php echo ($page - 1); ?>&search=<?php echo urlencode($search); ?>&platform=<?php echo urlencode($platform); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>&sort=<?php echo urlencode($sort); ?>&order=<?php echo urlencode($order); ?>">&lsaquo;</a>
                        </li>
                    <?php else: ?>
                        <li class="page-item disabled"><span class="page-link">&laquo;</span></li>
                        <li class="page-item disabled"><span class="page-link">&lsaquo;</span></li>
                    <?php endif; ?>

                    <?php
                    $pmin = ($page > $adjacents) ? ($page - $adjacents) : 1;
                    $pmax = ($page < ($total_pages - $adjacents)) ? ($page + $adjacents) : $total_pages;

                    if ($pmin > 1) {
                        echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                    }

                    for ($i = $pmin; $i <= $pmax; $i++): 
                    ?>
                        <li class="page-item <?php echo $page == $i ? 'active' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&platform=<?php echo urlencode($platform); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>&sort=<?php echo urlencode($sort); ?>&order=<?php echo urlencode($order); ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>

                    <?php if ($pmax < $total_pages):
                        echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                    endif; ?>

                    <?php if ($page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?php echo ($page + 1); ?>&search=<?php echo urlencode($search); ?>&platform=<?php echo urlencode($platform); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>&sort=<?php echo urlencode($sort); ?>&order=<?php echo urlencode($order); ?>">&rsaquo;</a>
                        </li>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?php echo $total_pages; ?>&search=<?php echo urlencode($search); ?>&platform=<?php echo urlencode($platform); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>&sort=<?php echo urlencode($sort); ?>&order=<?php echo urlencode($order); ?>">&raquo;</a>
                        </li>
                    <?php else: ?>
                        <li class="page-item disabled"><span class="page-link">&rsaquo;</span></li>
                        <li class="page-item disabled"><span class="page-link">&raquo;</span></li>
                    <?php endif; ?>
                <?php endif; ?>
            </ul>
        </nav>
    </div>
</div>

<div class="modal fade" id="modalTopup" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form action="process_ads.php?action=topup" method="POST" class="modal-content" style="border-radius:20px; border:none; overflow:hidden;">
            <div class="modal-header" style="background:#0F172A; color:#FFF;">
                <h5 class="fw-bold mb-0"><i class="bi bi-plus-circle-fill text-success me-2"></i>Input Saldo Ads Baru</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label">Platform (Tujuan Topup)</label>
                    <select name="platform" class="form-select" required>
                        <option value="SHOPEE">SHOPEE</option>
                        <option value="TIKTOK SHOP">TIKTOK SHOP</option>
                        <option value="TIKTOK ADS">TIKTOK ADS</option>
                        <option value="TOKOPEDIA">TOKOPEDIA</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Tanggal Top-Up</label>
                    <input type="date" name="tanggal_topup" id="topup_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                <div class="p-3 bg-light rounded-3 mb-3 border text-center">
                    <small class="text-muted d-block text-uppercase fw-bold" style="font-size: 0.75rem;">Estimasi Jatah Budget s/d Tanggal Dipilih:</small>
                    <h4 class="fw-bold mb-0 text-dark mt-1" id="display_budget">Rp 0</h4>
                </div>
                <div class="mb-3">
                    <label class="form-label">Nominal Top-Up (Rp)</label>
                    <input type="number" name="topup_amount" class="form-control form-control-lg fw-bold text-success" required placeholder="0">
                </div>
            </div>
            <div class="modal-footer border-top-0 pt-0">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success py-2 fw-bold"><i class="bi bi-save-fill"></i> Simpan Transaksi</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalUpload" tabindex="-1" aria-labelledby="modalUploadTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" id="modalUploadDialog">
        <form action="process_ads.php?action=upload" method="POST" enctype="multipart/form-data" class="modal-content" id="formUploadExcel">
            <div class="modal-header upload-drag-header" id="modalUploadDragHandle" title="Tahan & geser untuk memindahkan kotak • Klik 2x untuk reset posisi">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <span class="upload-drag-grip" aria-hidden="true"><i class="bi bi-grip-vertical"></i></span>
                    <div class="d-flex align-items-center gap-2">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-2" style="width:28px;height:28px;background:rgba(16,185,129,0.2);color:#34D399;">
                            <i class="bi bi-file-earmark-excel-fill"></i>
                        </span>
                        <div>
                            <h5 class="fw-bold mb-0 text-white" id="modalUploadTitle" style="font-size:15px; line-height:1.15;">Upload Laporan Excel</h5>
                            <div style="font-size:10.5px; color:#94A3B8; font-weight:500;">Impor data penjualan ads otomatis</div>
                        </div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="upload-drag-hint d-none d-sm-inline-flex align-items-center gap-1">
                        <i class="bi bi-arrows-move"></i> Bisa digeser
                    </span>
                    <button type="button" class="btn-close btn-close-white m-0" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
            </div>

            <div class="modal-body p-4">
                <!-- Real hidden file input synced via click or drag-and-drop -->
                <input type="file" name="file_excel" id="excelFileInput" class="d-none" accept=".xlsx,.xls,.csv">

                <!-- Drag & Drop Area -->
                <div class="excel-dropzone" id="excelDropZone" role="button" tabindex="0" aria-label="Tarik dan lepas file Excel atau klik untuk memilih file">
                    <div class="excel-dz-icon" id="excelDzIcon">
                        <i class="bi bi-cloud-arrow-up-fill"></i>
                    </div>
                    <div class="excel-dz-title" id="excelDzTitle">Tarik &amp; lepas file Excel di sini</div>
                    <div class="excel-dz-sub" id="excelDzSub">atau <span>pilih file dari komputer</span></div>
                    <div class="excel-ext-row">
                        <span class="excel-ext-chip" style="background:#ECFDF5;border-color:#6EE7B7;color:#047857;">✓ Auto-Detect Accurate</span>
                        <span class="excel-ext-chip">.XLSX</span>
                        <span class="excel-ext-chip">.XLS</span>
                        <span class="excel-ext-chip">.CSV</span>
                    </div>
                </div>

                <!-- File Selected Preview -->
                <div class="excel-file-preview" id="excelFilePreview">
                    <div class="excel-file-badge">
                        <i class="bi bi-file-earmark-spreadsheet-fill"></i>
                    </div>
                    <div class="excel-file-meta">
                        <div class="excel-file-name" id="excelFileName">-</div>
                        <div class="excel-file-size" id="excelFileSize">-</div>
                    </div>
                    <button type="button" class="excel-file-remove" id="btnRemoveExcel" title="Ganti / hapus file">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>

                <!-- Inline Validation Error -->
                <div class="excel-err-msg" id="excelErrMsg">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <span id="excelErrText">Format file harus .xlsx, .xls, atau .csv</span>
                </div>

                <!-- Column Format Hint + Template Download -->
                <div class="excel-cols-hint">
                    <div class="excel-cols-title">
                        <span><i class="bi bi-magic me-1 text-success"></i>Auto-Cocokkan Kolom Accurate &amp; Template</span>
                        <a href="process_ads.php?action=template" class="text-primary text-decoration-none fw-bold" style="font-size:11px; text-transform:none;">
                            <i class="bi bi-download me-1"></i>Template Web
                        </a>
                    </div>
                    <div style="font-size:11px; color:#475569; margin-bottom:6px; line-height:1.4;">
                        Langsung upload file mentah dari <b>Accurate Online</b> (header halaman, grup &amp; total dilewati otomatis) atau pakai Template Web:
                    </div>
                    <div class="excel-cols-list">
                        <span class="excel-col-pill"><b>Nomor #</b> / Invoice</span>
                        <span class="excel-col-pill"><b>Tanggal</b></span>
                        <span class="excel-col-pill"><b>Pelanggan</b> / Platform</span>
                        <span class="excel-col-pill"><b>Total</b> / Nominal</span>
                        <span class="excel-col-pill"><b>Penjual</b></span>
                        <span class="excel-col-pill"><b>No. PO</b></span>
                    </div>
                </div>
            </div>

            <div class="modal-footer bg-light px-4 py-3 border-top d-flex align-items-center justify-content-between gap-2">
                <a href="process_ads.php?action=template" class="btn btn-outline-secondary btn-sm fw-bold">
                    <i class="bi bi-file-earmark-arrow-down me-1"></i>Template Excel
                </a>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-light border fw-semibold" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary px-3 fw-bold" id="btnSubmitExcel" disabled>
                        <i class="bi bi-upload me-1"></i>Upload Data
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const dInp = document.getElementById('topup_date');
    const dBud = document.getElementById('display_budget');
    function fetchBudget() {
        fetch(`process_ads.php?action=get_budget&date=${dInp.value}`)
            .then(res => res.json())
            .then(data => {
                dBud.innerText = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(data.budget);
                if (data.budget < 0) {
                    dBud.classList.remove('text-dark');
                    dBud.classList.add('text-danger');
                } else {
                    dBud.classList.remove('text-danger');
                    dBud.classList.add('text-dark');
                }
            });
    }
    dInp.addEventListener('change', fetchBudget);
    fetchBudget();

    // ── 1. Drag & Drop Excel Upload UX ──────────────────────────
    const modalUpload = document.getElementById('modalUpload');
    const modalDialog = document.getElementById('modalUploadDialog');
    const dragHandle  = document.getElementById('modalUploadDragHandle');
    const formUpload  = document.getElementById('formUploadExcel');
    const fileInput   = document.getElementById('excelFileInput');
    const dropZone    = document.getElementById('excelDropZone');
    const dzTitle     = document.getElementById('excelDzTitle');
    const filePreview = document.getElementById('excelFilePreview');
    const fileNameEl  = document.getElementById('excelFileName');
    const fileSizeEl  = document.getElementById('excelFileSize');
    const btnRemove   = document.getElementById('btnRemoveExcel');
    const btnSubmit   = document.getElementById('btnSubmitExcel');
    const errBox      = document.getElementById('excelErrMsg');
    const errText     = document.getElementById('excelErrText');

    function formatFileSize(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
    }

    function showExcelError(msg) {
        errText.textContent = msg;
        errBox.classList.add('show');
        dropZone.classList.add('is-invalid');
    }

    function clearExcelError() {
        errBox.classList.remove('show');
        dropZone.classList.remove('is-invalid');
    }

    function resetExcelSelection() {
        fileInput.value = '';
        filePreview.classList.remove('show');
        dropZone.style.display = '';
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<i class="bi bi-upload me-1"></i>Upload Data';
        clearExcelError();
    }

    function applySelectedFile(file) {
        clearExcelError();
        if (!file) return;
        const nameLower = (file.name || '').toLowerCase();
        const validExt = nameLower.endsWith('.xlsx') || nameLower.endsWith('.xls') || nameLower.endsWith('.csv');
        if (!validExt) {
            resetExcelSelection();
            showExcelError('File "' + file.name + '" tidak didukung. Pilih file .xlsx, .xls, atau .csv.');
            return;
        }
        // Sync dropped file into the real <input type="file">
        try {
            const dt = new DataTransfer();
            dt.items.add(file);
            fileInput.files = dt.files;
        } catch (_) {}

        fileNameEl.textContent = file.name;
        fileSizeEl.textContent = formatFileSize(file.size) + ' • Siap diupload';
        dropZone.style.display = 'none';
        filePreview.classList.add('show');
        btnSubmit.disabled = false;
    }

    dropZone.addEventListener('click', () => fileInput.click());
    dropZone.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            fileInput.click();
        }
    });

    fileInput.addEventListener('change', () => {
        if (fileInput.files && fileInput.files.length > 0) {
            applySelectedFile(fileInput.files[0]);
        }
    });

    btnRemove.addEventListener('click', resetExcelSelection);

    // Prevent default browser file-open when dropping anywhere inside the modal
    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(evName => {
        modalUpload.addEventListener(evName, (e) => {
            e.preventDefault();
            e.stopPropagation();
        });
    });

    let dragCounter = 0;
    dropZone.addEventListener('dragenter', () => {
        dragCounter++;
        dropZone.classList.add('is-dragover');
        dzTitle.textContent = 'Lepaskan file Excel di sini!';
    });
    dropZone.addEventListener('dragover', () => {
        dropZone.classList.add('is-dragover');
    });
    dropZone.addEventListener('dragleave', () => {
        dragCounter = Math.max(0, dragCounter - 1);
        if (dragCounter === 0) {
            dropZone.classList.remove('is-dragover');
            dzTitle.textContent = 'Tarik & lepas file Excel di sini';
        }
    });
    dropZone.addEventListener('drop', (e) => {
        dragCounter = 0;
        dropZone.classList.remove('is-dragover');
        dzTitle.textContent = 'Tarik & lepas file Excel di sini';
        const files = e.dataTransfer && e.dataTransfer.files;
        if (files && files.length > 0) {
            applySelectedFile(files[0]);
        }
    });
    // Also allow dropping directly on modal body when replacing a selected file
    modalUpload.addEventListener('drop', (e) => {
        if (e.target !== dropZone && !dropZone.contains(e.target)) {
            const files = e.dataTransfer && e.dataTransfer.files;
            if (files && files.length > 0) {
                applySelectedFile(files[0]);
            }
        }
    });

    formUpload.addEventListener('submit', (e) => {
        if (!fileInput.files || fileInput.files.length === 0) {
            e.preventDefault();
            showExcelError('Silakan pilih atau tarik file Excel terlebih dahulu.');
            return;
        }
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Mengupload...';
    });

    // ── 2. Draggable Modal Box (Geser Bebas + Clamp Viewport) ───
    let isDraggingModal = false;
    let startPointerX = 0;
    let startPointerY = 0;
    let offsetX = 0;
    let offsetY = 0;
    let baseRect = null;

    function applyModalPosition(x, y) {
        offsetX = x;
        offsetY = y;
        modalDialog.style.transform = `translate3d(${offsetX}px, ${offsetY}px, 0)`;
    }

    function resetModalPosition() {
        offsetX = 0;
        offsetY = 0;
        modalDialog.style.transform = '';
    }

    dragHandle.addEventListener('pointerdown', (e) => {
        if (e.target.closest('button, a, .btn-close')) return;
        isDraggingModal = true;
        startPointerX = e.clientX - offsetX;
        startPointerY = e.clientY - offsetY;
        // Measure un-translated rect once per drag for viewport clamping
        const curRect = modalDialog.getBoundingClientRect();
        baseRect = {
            left: curRect.left - offsetX,
            top: curRect.top - offsetY,
            width: curRect.width,
            height: curRect.height
        };
        dragHandle.classList.add('is-dragging');
        if (dragHandle.setPointerCapture) {
            try { dragHandle.setPointerCapture(e.pointerId); } catch (_) {}
        }
    });

    dragHandle.addEventListener('pointermove', (e) => {
        if (!isDraggingModal || !baseRect) return;
        let nextX = e.clientX - startPointerX;
        let nextY = e.clientY - startPointerY;

        // Keep at least 80px of the modal horizontally & header vertically inside viewport
        const minX = -(baseRect.left + baseRect.width - 100);
        const maxX = window.innerWidth - baseRect.left - 100;
        const minY = -baseRect.top + 8;
        const maxY = window.innerHeight - baseRect.top - 64;

        nextX = Math.max(minX, Math.min(maxX, nextX));
        nextY = Math.max(minY, Math.min(maxY, nextY));
        applyModalPosition(nextX, nextY);
    });

    function endModalDrag(e) {
        if (!isDraggingModal) return;
        isDraggingModal = false;
        dragHandle.classList.remove('is-dragging');
        if (dragHandle.releasePointerCapture && e && e.pointerId !== undefined) {
            try { dragHandle.releasePointerCapture(e.pointerId); } catch (_) {}
        }
    }

    dragHandle.addEventListener('pointerup', endModalDrag);
    dragHandle.addEventListener('pointercancel', endModalDrag);

    // Double-click header to snap modal cleanly back to center
    dragHandle.addEventListener('dblclick', (e) => {
        if (e.target.closest('button, a, .btn-close')) return;
        resetModalPosition();
    });

    // Soften backdrop so table underneath stays readable while dragging modal
    modalUpload.addEventListener('shown.bs.modal', () => {
        const backdrops = document.querySelectorAll('.modal-backdrop');
        const lastBp = backdrops[backdrops.length - 1];
        if (lastBp) lastBp.classList.add('upload-soft-backdrop');
    });

    modalUpload.addEventListener('hidden.bs.modal', () => {
        resetModalPosition();
        resetExcelSelection();
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>