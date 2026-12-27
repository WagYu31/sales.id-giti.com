<?php
/**
 * ajax_sales_live_tracking.php
 * JSON API untuk dashboard Live Tracking GPS Sales (sales.id-giti.com)
 * Actions:
 *   - list  : daftar seluruh sales + posisi live GPS + ringkasan visit hari ini
 *   - trail : jejak rute GPS harian + pin check-in/out kunjungan untuk 1 sales
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status' => false, 'message' => 'Sesi login berakhir. Silakan login ulang.']);
    exit();
}

include_once __DIR__ . '/conn.php';

// Pastikan tabel tracking selalu siap walau belum ada ping pertama dari HP sales
$conn->query("CREATE TABLE IF NOT EXISTS `sales_live_location` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `sales_id` INT NOT NULL UNIQUE,
    `latitude` VARCHAR(50) NOT NULL,
    `longitude` VARCHAR(50) NOT NULL,
    `accuracy` VARCHAR(50) DEFAULT NULL,
    `speed` VARCHAR(50) DEFAULT NULL,
    `heading` VARCHAR(50) DEFAULT NULL,
    `is_mock` TINYINT(1) DEFAULT 0,
    `gps_disabled` TINYINT(1) DEFAULT 0,
    `battery` VARCHAR(20) DEFAULT NULL,
    `pending_latitude` VARCHAR(50) DEFAULT NULL,
    `pending_longitude` VARCHAR(50) DEFAULT NULL,
    `pending_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX (`sales_id`),
    INDEX (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$conn->query("CREATE TABLE IF NOT EXISTS `sales_location_log` (
    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
    `sales_id` INT NOT NULL,
    `latitude` VARCHAR(50) NOT NULL,
    `longitude` VARCHAR(50) NOT NULL,
    `accuracy` VARCHAR(50) DEFAULT NULL,
    `speed` VARCHAR(50) DEFAULT NULL,
    `is_mock` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (`sales_id`),
    INDEX (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$action = trim($_GET['action'] ?? 'list');
$today  = date('Y-m-d');
$hourNow = (int)date('G');
$isWorkHours = ($hourNow >= 6 && $hourNow < 20);

function calcDistKm($lat1, $lon1, $lat2, $lon2) {
    $R = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) * sin($dLat / 2)
       + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
       * sin($dLon / 2) * sin($dLon / 2);
    return $R * 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));
}

function humanizeAge($sec) {
    if ($sec === null) return 'Belum ada sinyal';
    $sec = max(0, (int)$sec);
    if ($sec < 60) return $sec . ' dtk lalu';
    if ($sec < 3600) return floor($sec / 60) . ' mnt lalu';
    if ($sec < 86400) return floor($sec / 3600) . ' jam lalu';
    return floor($sec / 86400) . ' hr lalu';
}

if ($action === 'trail') {
    $salesId = (int)($_GET['sales_id'] ?? 0);
    $dateStr = trim($_GET['date'] ?? $today);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
        $dateStr = $today;
    }
    if ($salesId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'sales_id wajib diisi']);
        exit();
    }

    // 1. Ambil info sales
    $salesInfo = ['id' => $salesId, 'nama' => 'Sales #' . $salesId, 'nik' => '', 'wilayah' => '-'];
    $stS = $conn->prepare("SELECT s.id, s.nama, s.nik, COALESCE(w.nama, '-') AS wilayah
        FROM sales s LEFT JOIN wilayah w ON s.id_wilayah = w.id WHERE s.id = ? LIMIT 1");
    if ($stS) {
        $stS->bind_param('i', $salesId);
        $stS->execute();
        if ($rS = $stS->get_result()->fetch_assoc()) {
            $salesInfo = $rS;
        }
        $stS->close();
    }

    // 2. Ambil jejak GPS harian
    $points = [];
    $totalKm = 0.0;
    $prevLat = null;
    $prevLon = null;

    $stTrail = $conn->prepare("SELECT latitude, longitude, accuracy, speed, is_mock, created_at
        FROM sales_location_log
        WHERE sales_id = ? AND DATE(created_at) = ?
        ORDER BY created_at ASC, id ASC
        LIMIT 2000");
    if ($stTrail) {
        $stTrail->bind_param('is', $salesId, $dateStr);
        $stTrail->execute();
        $resT = $stTrail->get_result();
        while ($row = $resT->fetch_assoc()) {
            $lat = (float)$row['latitude'];
            $lon = (float)$row['longitude'];
            if (abs($lat) < 0.00001 && abs($lon) < 0.00001) continue;

            if ($prevLat !== null && $prevLon !== null) {
                $segKm = calcDistKm($prevLat, $prevLon, $lat, $lon);
                // Abaikan titik kembar < 8m & anomali > 30km antar 1 titik
                if ($segKm < 0.008) continue;
                if ($segKm <= 30.0) {
                    $totalKm += $segKm;
                }
            }
            $prevLat = $lat;
            $prevLon = $lon;

            $points[] = [
                'lat'      => $lat,
                'lon'      => $lon,
                'speed'    => $row['speed'] !== null ? round((float)$row['speed'], 1) : 0.0,
                'accuracy' => $row['accuracy'] !== null ? round((float)$row['accuracy'], 1) : null,
                'is_mock'  => (int)$row['is_mock'],
                'time'     => date('H:i:s', strtotime($row['created_at'])),
                'ts'       => $row['created_at'],
            ];
        }
        $stTrail->close();
    }

    // 3. Ambil pin kunjungan (Clock-In / Clock-Out) di tanggal tersebut
    $visits = [];
    $stVis = $conn->prepare("SELECT ks.id AS kegiatan_id, ks.jadwal,
            COALESCE(sc.nama, 'Customer') AS nama_toko,
            COALESCE(sc.kota, '') AS kota,
            ps.status AS pel_status, ps.ci_at, ps.co_at,
            ps.lat_ci, ps.lon_ci, ps.lat_co, ps.lon_co, ps.catatan_visit
        FROM pelaksanaan_sales ps
        INNER JOIN kegiatan_sales ks ON ks.id = ps.kegiatan_id AND ks.deleted_at IS NULL
        LEFT JOIN sales_customer sc ON sc.id = ks.id_customer
        WHERE (ps.sales_id = ? OR ps.id_sales = ?)
          AND ps.deleted_at IS NULL
          AND (DATE(ps.ci_at) = ? OR DATE(ps.co_at) = ? OR DATE(ks.jadwal) = ?)
        ORDER BY COALESCE(ps.ci_at, ks.jadwal) ASC");
    if ($stVis) {
        $stVis->bind_param('iisss', $salesId, $salesId, $dateStr, $dateStr, $dateStr);
        $stVis->execute();
        $resV = $stVis->get_result();
        while ($v = $resV->fetch_assoc()) {
            $vLat = is_numeric($v['lat_ci']) ? (float)$v['lat_ci'] : (is_numeric($v['lat_co']) ? (float)$v['lat_co'] : null);
            $vLon = is_numeric($v['lon_ci']) ? (float)$v['lon_ci'] : (is_numeric($v['lon_co']) ? (float)$v['lon_co'] : null);
            if ($vLat === null || $vLon === null || (abs($vLat) < 0.00001 && abs($vLon) < 0.00001)) continue;
            $visits[] = [
                'kegiatan_id' => (int)$v['kegiatan_id'],
                'nama_toko'   => $v['nama_toko'],
                'kota'        => $v['kota'],
                'status'      => strtolower((string)($v['pel_status'] ?? 'selesai')),
                'ci_time'     => $v['ci_at'] ? date('H:i', strtotime($v['ci_at'])) : null,
                'co_time'     => $v['co_at'] ? date('H:i', strtotime($v['co_at'])) : null,
                'lat'         => $vLat,
                'lon'         => $vLon,
                'catatan'     => mb_substr(trim((string)($v['catatan_visit'] ?? '')), 0, 140),
            ];
        }
        $stVis->close();
    }

    echo json_encode([
        'status'     => true,
        'sales'      => $salesInfo,
        'date'       => $dateStr,
        'total_km'   => round($totalKm, 2),
        'point_cnt'  => count($points),
        'visit_cnt'  => count($visits),
        'points'     => $points,
        'visits'     => $visits,
    ]);
    exit();
}

// DEFAULT ACTION: list seluruh sales + status live GPS + ringkasan visit hari ini
$visitAggMap = [];
$qVis = $conn->query("SELECT
        COALESCE(ps.sales_id, ps.id_sales, tks.id_sales) AS sid,
        COUNT(DISTINCT ks.id) AS total_today,
        COUNT(DISTINCT CASE WHEN ps.status = 'selesai' OR ks.status = 'selesai' THEN ks.id END) AS done_today,
        MAX(CASE WHEN ps.status IN ('berjalan', 'proses') THEN sc.nama ELSE NULL END) AS active_store
    FROM kegiatan_sales ks
    LEFT JOIN team_kegiatan_sales tks ON tks.id_kegiatan_sales = ks.id AND tks.deleted_at IS NULL
    LEFT JOIN pelaksanaan_sales ps ON ps.kegiatan_id = ks.id AND ps.deleted_at IS NULL
        AND (ps.sales_id = tks.id_sales OR ps.id_sales = tks.id_sales OR tks.id_sales IS NULL)
    LEFT JOIN sales_customer sc ON sc.id = ks.id_customer
    WHERE ks.deleted_at IS NULL
      AND (DATE(ks.jadwal) = '{$today}' OR DATE(ps.ci_at) = '{$today}')
      AND (ks.status IS NULL OR ks.status NOT IN ('dibatalkan', 'cancelled', 'waiting'))
    GROUP BY sid");
if ($qVis) {
    while ($rv = $qVis->fetch_assoc()) {
        $sid = (int)($rv['sid'] ?? 0);
        if ($sid > 0) {
            $visitAggMap[$sid] = [
                'total_today'  => (int)$rv['total_today'],
                'done_today'   => (int)$rv['done_today'],
                'active_store' => $rv['active_store'] ?: '',
            ];
        }
    }
}

$sqlList = "SELECT
        s.id, s.nik, s.nama, s.telp,
        COALESCE(w.nama, 'Umum') AS wilayah,
        loc.latitude, loc.longitude, loc.accuracy, loc.speed, loc.heading,
        loc.is_mock, loc.gps_disabled, loc.battery, loc.updated_at,
        TIMESTAMPDIFF(SECOND, loc.updated_at, NOW()) AS age_sec
    FROM sales s
    LEFT JOIN wilayah w ON s.id_wilayah = w.id
    LEFT JOIN sales_live_location loc ON loc.sales_id = s.id
    WHERE s.deleted_at IS NULL
    ORDER BY
        CASE WHEN loc.updated_at IS NOT NULL THEN 0 ELSE 1 END ASC,
        loc.updated_at DESC,
        s.nama ASC";

$resList = $conn->query($sqlList);
$items = [];
$counts = [
    'total'   => 0,
    'online'  => 0,
    'moving'  => 0,
    'idle'    => 0,
    'gps_off' => 0,
    'mock'    => 0,
    'offline' => 0,
];

if ($resList) {
    while ($row = $resList->fetch_assoc()) {
        $sid = (int)$row['id'];
        $hasCoord = ($row['latitude'] !== null && $row['longitude'] !== null && $row['latitude'] !== '' && $row['longitude'] !== '');
        $lat = $hasCoord ? (float)$row['latitude'] : null;
        $lon = $hasCoord ? (float)$row['longitude'] : null;
        $ageSec = $row['age_sec'] !== null ? max(0, (int)$row['age_sec']) : null;
        $speed = $row['speed'] !== null ? round((float)$row['speed'], 1) : 0.0;
        $acc   = $row['accuracy'] !== null ? round((float)$row['accuracy'], 1) : null;
        $isMock = (int)($row['is_mock'] ?? 0);
        $gpsDisabled = (int)($row['gps_disabled'] ?? 0);
        $battery = ($row['battery'] !== null && $row['battery'] !== '') ? (int)$row['battery'] : null;

        if ($isMock === 1 && $ageSec !== null && $ageSec <= 900) {
            $state = 'mock';
            $stateLabel = 'Fake GPS';
        } elseif ($gpsDisabled === 1 && $isWorkHours) {
            $state = 'gps_off';
            $stateLabel = 'GPS Mati';
        } elseif ($hasCoord && $ageSec !== null && $ageSec <= 180) {
            if ($speed >= 3.0) {
                $state = 'moving';
                $stateLabel = 'Bergerak';
            } else {
                $state = 'online';
                $stateLabel = 'Online';
            }
        } elseif ($hasCoord && $ageSec !== null && $ageSec <= 900) {
            $state = 'idle';
            $stateLabel = 'Standby';
        } else {
            $state = 'offline';
            $stateLabel = $hasCoord ? 'Offline' : 'Belum Aktif';
        }

        $counts['total']++;
        if ($state === 'online' || $state === 'moving') {
            $counts['online']++;
            if ($state === 'moving') $counts['moving']++;
        } elseif ($state === 'idle') {
            $counts['idle']++;
        } elseif ($state === 'gps_off') {
            $counts['gps_off']++;
        } elseif ($state === 'mock') {
            $counts['mock']++;
        } else {
            $counts['offline']++;
        }

        $vis = $visitAggMap[$sid] ?? ['total_today' => 0, 'done_today' => 0, 'active_store' => ''];

        $items[] = [
            'id'           => $sid,
            'nik'          => $row['nik'] ?? '',
            'nama'         => $row['nama'] ?? ('Sales #' . $sid),
            'telp'         => $row['telp'] ?? '',
            'wilayah'      => $row['wilayah'] ?? 'Umum',
            'has_coord'    => $hasCoord,
            'lat'          => $lat,
            'lon'          => $lon,
            'accuracy'     => $acc,
            'speed'        => $speed,
            'heading'      => $row['heading'] !== null ? round((float)$row['heading'], 1) : 0.0,
            'is_mock'      => $isMock,
            'gps_disabled' => $gpsDisabled,
            'battery'      => $battery,
            'updated_at'   => $row['updated_at'],
            'age_sec'      => $ageSec,
            'age_text'     => humanizeAge($ageSec),
            'state'        => $state,
            'state_label'  => $stateLabel,
            'visits_today' => $vis['total_today'],
            'visits_done'  => $vis['done_today'],
            'active_store' => $vis['active_store'],
        ];
    }
}

echo json_encode([
    'status'       => true,
    'server_time'  => date('H:i:s') . ' WIB',
    'today'        => $today,
    'is_work_hour' => $isWorkHours,
    'counts'       => $counts,
    'data'         => $items,
]);
?>
