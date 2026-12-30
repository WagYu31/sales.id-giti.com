<?php
require_once 'includes/db.php';
require_once 'vendor/autoload.php';
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function recalculate_balances($conn) {
    $topups = $conn->query("SELECT * FROM ads_topups ORDER BY tanggal_topup ASC, id ASC");
    $last_date = '2000-01-01';
    $l_rem = 0;
    
    while ($t = $topups->fetch_assoc()) {
        $t_id = $t['id'];
        $t_date = date('Y-m-d', strtotime($t['tanggal_topup']));
        
        $sales = 0;
        if ($t_date > $last_date) {
            $q_sales = $conn->query("SELECT SUM(total_amount) FROM sales_reports WHERE tanggal > '$last_date' AND tanggal <= '$t_date'");
            $sales = (float)($q_sales->fetch_row()[0] ?? 0);
            $last_date = $t_date;
        }
        
        $rate = (float)$t['quota_rate'];
        $quota = ($sales * ($rate / 100)) + $l_rem;
        $final = $quota - (float)$t['topup_amount'];
        
        $conn->query("UPDATE ads_topups SET sales_period_total = '$sales', calculated_quota = '$quota', remaining_balance = '$final', last_sale_id = 0 WHERE id = $t_id");
        
        $l_rem = $final;
    }
}

$action = $_GET['action'] ?? '';

if ($action == 'get_budget') {
    $date = $_GET['date'];
    $rate = (float)($conn->query("SELECT rate_percentage FROM ads_settings ORDER BY id DESC LIMIT 1")->fetch_assoc()['rate_percentage'] ?? 15);
    
    $last_t = $conn->query("SELECT tanggal_topup, remaining_balance FROM ads_topups WHERE DATE(tanggal_topup) <= '$date' ORDER BY tanggal_topup DESC, id DESC LIMIT 1")->fetch_assoc();
    $l_rem = (float)($last_t['remaining_balance'] ?? 0);
    $last_date = $last_t ? date('Y-m-d', strtotime($last_t['tanggal_topup'])) : '2000-01-01';
    
    $sales = 0;
    if ($date > $last_date) {
        $sales = (float)($conn->query("SELECT SUM(total_amount) FROM sales_reports WHERE tanggal > '$last_date' AND tanggal <= '$date'")->fetch_row()[0] ?? 0);
    }
    
    $budget = ($sales * ($rate / 100)) + $l_rem;
    
    echo json_encode(['budget' => $budget]);
    exit;
}

if ($action == 'topup') {
    $plat = $conn->real_escape_string($_POST['platform']);
    $t_inp = $_POST['tanggal_topup'];
    $t_now = $t_inp . " " . date('H:i:s');
    $amt_t = (float)$_POST['topup_amount'];
    
    $rate = (float)($conn->query("SELECT rate_percentage FROM ads_settings ORDER BY id DESC LIMIT 1")->fetch_assoc()['rate_percentage'] ?? 15);
    
    $conn->query("INSERT INTO ads_topups (platform, tanggal_topup, quota_rate, topup_amount, last_sale_id, sales_period_total, calculated_quota, remaining_balance) VALUES ('$plat', '$t_now', '$rate', '$amt_t', 0, 0, 0, 0)");
    
    recalculate_balances($conn);
    header("Location: sales_ads.php");
    exit;
}

if ($action == 'delete_topup') {
    $id = (int)$_GET['id'];
    $conn->query("DELETE FROM ads_topups WHERE id = $id");
    recalculate_balances($conn);
    header("Location: ads_report.php");
    exit;
}

function ads_norm_header($val) {
    $s = strtolower(trim((string)$val));
    $s = preg_replace('/[^a-z0-9\s]/', ' ', $s);
    return trim(preg_replace('/\s+/', ' ', $s));
}

function ads_parse_excel_date($raw) {
    if ($raw === null || $raw === '') return null;
    if (is_int($raw) || is_float($raw) || (is_string($raw) && is_numeric(trim($raw)))) {
        $num = (float)$raw;
        if ($num > 20000 && $num < 90000) {
            try {
                return Date::excelToDateTimeObject($num)->format('Y-m-d');
            } catch (\Throwable $e) {
                return null;
            }
        }
    }

    $str = trim((string)$raw);
    if ($str === '') return null;

    // Normalisasi nama bulan Indonesia -> Inggris
    $indoMonths = [
        'januari' => 'Jan', 'februari' => 'Feb', 'pebruari' => 'Feb',
        'maret' => 'Mar', 'april' => 'Apr', 'mei' => 'May',
        'juni' => 'Jun', 'juli' => 'Jul', 'agustus' => 'Aug', 'agu' => 'Aug', 'agt' => 'Aug',
        'september' => 'Sep', 'oktober' => 'Oct', 'okt' => 'Oct',
        'november' => 'Nov', 'nopember' => 'Nov', 'desember' => 'Dec', 'des' => 'Dec',
    ];
    $strEn = preg_replace_callback('/\b([a-zA-Z]+)\b/', function ($m) use ($indoMonths) {
        $k = strtolower($m[1]);
        return $indoMonths[$k] ?? $m[1];
    }, $str);

    foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd M Y', 'd F Y', 'j M Y', 'j F Y', 'd/m/y', 'm/d/Y'] as $fmt) {
        $dt = DateTime::createFromFormat('!' . $fmt, $strEn);
        if ($dt && $dt->format($fmt) !== false) {
            $yr = (int)$dt->format('Y');
            if ($yr >= 2000 && $yr <= 2100) {
                return $dt->format('Y-m-d');
            }
        }
    }

    $ts = strtotime($strEn);
    if ($ts !== false) {
        $yr = (int)date('Y', $ts);
        if ($yr >= 2000 && $yr <= 2100) {
            return date('Y-m-d', $ts);
        }
    }
    return null;
}

function ads_parse_excel_amount($raw) {
    if ($raw === null || $raw === '') return 0.0;
    if (is_int($raw) || is_float($raw)) {
        return round((float)$raw, 2);
    }
    $s = trim((string)$raw);
    $s = preg_replace('/[^0-9,.\-]/', '', $s);
    if ($s === '' || $s === '-') return 0.0;

    $hasComma = strpos($s, ',') !== false;
    $hasDot   = strpos($s, '.') !== false;

    if ($hasComma && $hasDot) {
        if (strrpos($s, ',') > strrpos($s, '.')) {
            // Format ID: 1.234.567,89
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } else {
            // Format US: 1,234,567.89
            $s = str_replace(',', '', $s);
        }
    } elseif ($hasComma) {
        $parts = explode(',', $s);
        if (count($parts) === 2 && strlen($parts[1]) <= 2) {
            $s = $parts[0] . '.' . $parts[1];
        } else {
            $s = str_replace(',', '', $s);
        }
    } elseif ($hasDot) {
        $parts = explode('.', $s);
        if (count($parts) === 2 && strlen($parts[1]) <= 2) {
            // Desimal standar: 21140.50
        } else {
            // Pemisah ribuan ID: 21.140 atau 1.234.567
            $s = str_replace('.', '', $s);
        }
    }

    return round((float)$s, 2);
}

function ads_detect_excel_layout(array $rows) {
    $aliases = [
        'inv' => ['nomor', 'kode invoice', 'no invoice', 'invoice', 'invoice no', 'no faktur', 'nomor faktur', 'no pesanan', 'nomor pesanan', 'kode transaksi'],
        'tgl' => ['tanggal', 'tgl', 'date', 'tanggal transaksi', 'tgl transaksi', 'tanggal faktur', 'tanggal pesanan'],
        'plt' => ['platform', 'pelanggan', 'nama pelanggan', 'customer', 'channel', 'marketplace', 'toko'],
        'amt' => ['total', 'nominal', 'jumlah', 'grand total', 'nilai', 'total amount', 'nilai faktur', 'total pesanan', 'subtotal'],
        'slr' => ['nama penjual utama', 'nama penjual', 'penjual', 'sales', 'salesman', 'marketing'],
        'po'  => ['no po', 'nomor po', 'po', 'no referensi', 'nomor referensi', 'no pesanan mp'],
    ];

    $bestMap = null;
    $bestRow = 1;
    $bestScore = 0;
    $isAccurate = false;

    $scanLimit = min(40, count($rows));
    $checked = 0;
    foreach ($rows as $rowIdx => $row) {
        if ($checked++ >= $scanLimit) break;
        if (!is_array($row)) continue;

        $found = [];
        $rowHasAccurateHint = false;
        foreach ($row as $colLetter => $cellVal) {
            $norm = ads_norm_header($cellVal);
            if ($norm === '') continue;
            if ($norm === 'nomor' || $norm === 'pelanggan' || $norm === 'nama penjual utama') {
                $rowHasAccurateHint = true;
            }
            foreach ($aliases as $key => $list) {
                if (isset($found[$key])) continue;
                if (in_array($norm, $list, true)) {
                    $found[$key] = $colLetter;
                    break;
                }
            }
        }

        // Harus minimal ketemu Invoice + Tanggal + Nominal
        if (isset($found['inv'], $found['tgl'], $found['amt'])) {
            $score = count($found);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestMap = $found;
                $bestRow = (int)$rowIdx;
                $isAccurate = ($rowHasAccurateHint || $bestRow > 1);
            }
            if ($score >= 5) break;
        }
    }

    if ($bestMap === null) {
        return [
            'header_row' => 1,
            'format'     => 'Template Excel Web',
            'map'        => ['inv' => 'A', 'tgl' => 'B', 'plt' => 'C', 'amt' => 'D', 'slr' => 'E', 'po' => 'F'],
        ];
    }

    return [
        'header_row' => $bestRow,
        'format'     => $isAccurate ? 'Export Accurate Online' : 'Template Excel Web',
        'map'        => $bestMap,
    ];
}

function ads_extract_rows_from_sheet($sheet) {
    $rows = $sheet->toArray(null, true, false, true);
    $layout = ads_detect_excel_layout($rows);
    $map = $layout['map'];
    $headerRow = $layout['header_row'];

    $invHeaderTokens = ['nomor', 'kode invoice', 'no invoice', 'invoice', 'no faktur', 'no pesanan'];
    $noisePrefixes   = ['accurate accounting', 'tercetak pada', 'halaman ', 'cabang :', 'dari ', 'cv ', 'pt ', 'daftar pesanan'];

    $parsed = [];
    $currentGroupPlatform = '';

    foreach ($rows as $rowIdx => $row) {
        if ((int)$rowIdx <= $headerRow) continue;
        if (!is_array($row)) continue;

        $rawInv = isset($map['inv']) ? ($row[$map['inv']] ?? '') : '';
        $rawTgl = isset($map['tgl']) ? ($row[$map['tgl']] ?? '') : '';
        $rawPlt = isset($map['plt']) ? ($row[$map['plt']] ?? '') : '';
        $rawAmt = isset($map['amt']) ? ($row[$map['amt']] ?? '') : '';
        $rawSlr = isset($map['slr']) ? ($row[$map['slr']] ?? '') : '';
        $rawPo  = isset($map['po'])  ? ($row[$map['po']]  ?? '') : '';

        $invStr = trim((string)$rawInv);

        // Deteksi baris grup platform Accurate (mis. "SHOPEE" / "TIKTOK SHOP" di kolom B/C saat kolom invoice kosong)
        if ($invStr === '' && trim((string)$rawTgl) === '') {
            foreach (['B', 'C', 'A'] as $gCol) {
                $gv = strtoupper(trim((string)($row[$gCol] ?? '')));
                if (in_array($gv, ['SHOPEE', 'TIKTOK SHOP', 'TIKTOK ADS', 'TOKOPEDIA', 'LAZADA', 'BLIBLI'], true)) {
                    $currentGroupPlatform = $gv;
                    break;
                }
            }
            continue;
        }

        if ($invStr === '' || trim((string)$rawTgl) === '') continue;

        // Lewati header berulang per halaman (Halaman 2, 3, 4 di export Accurate)
        $invNorm = ads_norm_header($invStr);
        if (in_array($invNorm, $invHeaderTokens, true)) continue;

        // Lewati footer / judul Accurate
        $invLower = strtolower($invStr);
        $isNoise = false;
        foreach ($noisePrefixes as $np) {
            if (strpos($invLower, $np) === 0) {
                $isNoise = true;
                break;
            }
        }
        if ($isNoise) continue;

        $tgl = ads_parse_excel_date($rawTgl);
        if ($tgl === null) continue;

        $plt = strtoupper(trim((string)$rawPlt));
        if ($plt === '' && $currentGroupPlatform !== '') {
            $plt = $currentGroupPlatform;
        }
        $amt = ads_parse_excel_amount($rawAmt);
        $slr = trim((string)$rawSlr);
        if ($slr === '') $slr = 'ONLINE';

        // Ambil No. PO secara aman agar angka 18-digit TikTok tidak berubah jadi 5.88E+17
        $po = '';
        if (isset($map['po'])) {
            $poCell = $sheet->getCell($map['po'] . $rowIdx);
            $poVal  = $poCell ? $poCell->getValue() : $rawPo;
            if (is_float($poVal) || is_int($poVal)) {
                $po = number_format((float)$poVal, 0, '', '');
            } else {
                $po = trim((string)$poVal);
            }
        }

        $parsed[] = [
            'invoice_no'   => $invStr,
            'tanggal'      => $tgl,
            'platform'     => $plt,
            'total_amount' => $amt,
            'nama_penjual' => $slr,
            'no_po'        => $po,
        ];
    }

    return [
        'format' => $layout['format'],
        'map'    => $map,
        'rows'   => $parsed,
    ];
}

if ($action == 'upload') {
    if (empty($_FILES['file_excel']['tmp_name']) || !is_uploaded_file($_FILES['file_excel']['tmp_name'])) {
        $_SESSION['ads_upload_flash'] = [
            'type'    => 'danger',
            'message' => 'File Excel tidak ditemukan. Silakan pilih file terlebih dahulu.',
        ];
        header("Location: sales_ads.php");
        exit;
    }

    try {
        $file = $_FILES['file_excel']['tmp_name'];
        $spreadsheet = IOFactory::load($file);
        $extracted = ads_extract_rows_from_sheet($spreadsheet->getActiveSheet());

        $insertedCount  = 0;
        $duplicateCount = 0;
        $insertedTotal  = 0.0;

        $stmtChk = $conn->prepare("SELECT id FROM sales_reports WHERE invoice_no = ? AND tanggal = ? LIMIT 1");
        $stmtIns = $conn->prepare("INSERT INTO sales_reports (invoice_no, tanggal, platform, total_amount, nama_penjual, no_po) VALUES (?, ?, ?, ?, ?, ?)");

        foreach ($extracted['rows'] as $item) {
            $stmtChk->bind_param('ss', $item['invoice_no'], $item['tanggal']);
            $stmtChk->execute();
            $stmtChk->store_result();
            if ($stmtChk->num_rows > 0) {
                $duplicateCount++;
                continue;
            }
            $stmtIns->bind_param(
                'sssdss',
                $item['invoice_no'],
                $item['tanggal'],
                $item['platform'],
                $item['total_amount'],
                $item['nama_penjual'],
                $item['no_po']
            );
            if ($stmtIns->execute()) {
                $insertedCount++;
                $insertedTotal += $item['total_amount'];
            }
        }
        $stmtChk->close();
        $stmtIns->close();

        recalculate_balances($conn);

        $_SESSION['ads_upload_flash'] = [
            'type'      => ($insertedCount > 0 || $duplicateCount > 0) ? 'success' : 'warning',
            'format'    => $extracted['format'],
            'inserted'  => $insertedCount,
            'duplicate' => $duplicateCount,
            'total_rp'  => $insertedTotal,
            'parsed'    => count($extracted['rows']),
        ];
    } catch (\Throwable $e) {
        $_SESSION['ads_upload_flash'] = [
            'type'    => 'danger',
            'message' => 'Gagal membaca file Excel: ' . $e->getMessage(),
        ];
    }

    header("Location: sales_ads.php");
    exit;
}

if ($action == 'template') {
    $spreadsheet = new Spreadsheet(); 
    $sheet = $spreadsheet->getActiveSheet();
    $headers = ['Kode Invoice', 'Tanggal', 'Platform', 'Nominal', 'Nama Penjual', 'Nomor PO'];
    $col = 1; 
    foreach ($headers as $v) { 
        $sheet->setCellValue([$col, 1], $v); 
        $col++; 
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="Template.xlsx"');
    $writer = new Xlsx($spreadsheet); 
    $writer->save('php://output'); 
    exit;
}

if ($action == 'change_rate') {
    $r = (float)$_POST['new_rate']; 
    $conn->query("INSERT INTO ads_settings (rate_percentage) VALUES ('$r')");
    header("Location: ads_report.php");
    exit;
}

if ($action == 'delete') {
    $id = (int)$_GET['id']; 
    $conn->query("DELETE FROM sales_reports WHERE id = $id");
    recalculate_balances($conn);
    header("Location: sales_ads.php");
    exit;
}
?>