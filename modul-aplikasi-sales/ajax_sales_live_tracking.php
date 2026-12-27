<?php
/**
 * ajax_sales_live_tracking.php
 * JSON API untuk dashboard Live Tracking GPS Sales + Lokasi Customer Terjadwal (sales.id-giti.com)
 * Actions:
 *   - list  : daftar seluruh sales (GPS live) + daftar jadwal customer (Hari Ini, Akan Datang, Waiting, Terlewat)
 *             lengkap dengan koordinat customer (kegiatan -> customer -> check-in -> estimasi wilayah) & jarak live.
 *   - trail : jejak rute GPS harian + pin check-in/out kunjungan untuk 1 sales.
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
$selectedDate = trim($_GET['date'] ?? $_GET['tanggal'] ?? $today);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = $today;
}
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

function isValidIndoCoord($lat, $lon): bool {
    if ($lat === null || $lon === null || $lat === '' || $lon === '' || !is_numeric($lat) || !is_numeric($lon)) {
        return false;
    }
    $la = (float)$lat;
    $lo = (float)$lon;
    if (abs($la) < 0.00001 || abs($lo) < 0.00001) return false;
    return ($la >= -11.5 && $la <= 6.5 && $lo >= 94.5 && $lo <= 141.5);
}

function humanizeAge($sec) {
    if ($sec === null) return 'Belum ada sinyal';
    $sec = max(0, (int)$sec);
    if ($sec < 60) return $sec . ' dtk lalu';
    if ($sec < 3600) return floor($sec / 60) . ' mnt lalu';
    if ($sec < 86400) return floor($sec / 3600) . ' jam lalu';
    return floor($sec / 86400) . ' hr lalu';
}

function getSalesAreaCatalog(): array {
    return [
        // JAKARTA UTARA
        ['kw' => ['pik 2', 'pik2', 'aloha pasir putih', 'kosambi barat', 'salembaran', 'teluknaga'], 'zone' => 'TANGERANG', 'sub' => 'PIK 2', 'lat' => -6.0580, 'lon' => 106.7020],
        ['kw' => ['pantai indah kapuk', 'kamal muara', 'kapuk muara', 'golf island', 'pik'], 'zone' => 'JAKUT', 'sub' => 'PIK', 'lat' => -6.1095, 'lon' => 106.7405],
        ['kw' => ['muara karang', 'pluit', 'penjaringan', 'teluk gong', 'pejagalan'], 'zone' => 'JAKUT', 'sub' => 'Pluit', 'lat' => -6.1255, 'lon' => 106.7885],
        ['kw' => ['ancol', 'pademangan', 'mangga dua'], 'zone' => 'JAKUT', 'sub' => 'Pademangan', 'lat' => -6.1335, 'lon' => 106.8315],
        ['kw' => ['sunter', 'papanggo', 'danau sunter'], 'zone' => 'JAKUT', 'sub' => 'Sunter', 'lat' => -6.1430, 'lon' => 106.8665],
        ['kw' => ['kelapa gading', 'pegangsaan dua', 'moi', 'boulevard raya'], 'zone' => 'JAKUT', 'sub' => 'Klp. Gading', 'lat' => -6.1575, 'lon' => 106.9055],
        ['kw' => ['tanjung priok', 'warakas', 'koja', 'cilincing', 'marunda'], 'zone' => 'JAKUT', 'sub' => 'Tj. Priok', 'lat' => -6.1185, 'lon' => 106.8830],
        // JAKARTA BARAT
        ['kw' => ['puri indah', 'kembangan', 'meruya', 'joglo', 'srengseng'], 'zone' => 'JAKBAR', 'sub' => 'Puri/Kembangan', 'lat' => -6.1885, 'lon' => 106.7385],
        ['kw' => ['kebon jeruk', 'kedoya', 'duri kepa', 'kelapa dua'], 'zone' => 'JAKBAR', 'sub' => 'Kebon Jeruk', 'lat' => -6.1915, 'lon' => 106.7685],
        ['kw' => ['cengkareng', 'rawa buaya', 'duri kosambi', 'kapuk', 'taman palem', 'daan mogot'], 'zone' => 'JAKBAR', 'sub' => 'Cengkareng', 'lat' => -6.1485, 'lon' => 106.7315],
        ['kw' => ['kalideres', 'pegadungan', 'citra garden', 'tegal alur', 'semanan', 'kamal'], 'zone' => 'JAKBAR', 'sub' => 'Kalideres', 'lat' => -6.1445, 'lon' => 106.7035],
        ['kw' => ['grogol', 'petamburan', 'tanjung duren', 'tomang', 'jelambar'], 'zone' => 'JAKBAR', 'sub' => 'Grogol', 'lat' => -6.1670, 'lon' => 106.7885],
        ['kw' => ['palmerah', 'slipi', 'kemanggisan'], 'zone' => 'JAKBAR', 'sub' => 'Slipi/Palmerah', 'lat' => -6.1950, 'lon' => 106.7975],
        ['kw' => ['taman sari', 'glodok', 'mangga besar', 'hayam wuruk', 'gajah mada', 'harco'], 'zone' => 'JAKBAR', 'sub' => 'Glodok/Kota', 'lat' => -6.1475, 'lon' => 106.8170],
        ['kw' => ['tambora', 'jembatan lima', 'angke'], 'zone' => 'JAKBAR', 'sub' => 'Tambora', 'lat' => -6.1440, 'lon' => 106.8035],
        // JAKARTA PUSAT
        ['kw' => ['gambir', 'cideng', 'petojo'], 'zone' => 'JAKPUS', 'sub' => 'Gambir', 'lat' => -6.1705, 'lon' => 106.8185],
        ['kw' => ['tanah abang', 'bendungan hilir', 'benhil', 'thamrin'], 'zone' => 'JAKPUS', 'sub' => 'Tanah Abang', 'lat' => -6.1975, 'lon' => 106.8145],
        ['kw' => ['menteng', 'cikini', 'gondangdia', 'kebon sirih'], 'zone' => 'JAKPUS', 'sub' => 'Menteng', 'lat' => -6.1950, 'lon' => 106.8345],
        ['kw' => ['kemayoran', 'gunung sahari', 'serdang'], 'zone' => 'JAKPUS', 'sub' => 'Kemayoran', 'lat' => -6.1585, 'lon' => 106.8520],
        ['kw' => ['sawah besar', 'pasar baru', 'senen', 'kramat', 'salemba', 'cempaka putih'], 'zone' => 'JAKPUS', 'sub' => 'Senen/Sawah Besar', 'lat' => -6.1700, 'lon' => 106.8420],
        // JAKARTA SELATAN
        ['kw' => ['setiabudi', 'kuningan', 'semanggi', 'sudirman', 'gatot subroto'], 'zone' => 'JAKSEL', 'sub' => 'Kuningan', 'lat' => -6.2185, 'lon' => 106.8265],
        ['kw' => ['kebayoran baru', 'senopati', 'scbd', 'blok m', 'gandaria', 'cipete', 'radio dalam'], 'zone' => 'JAKSEL', 'sub' => 'Kebayoran Baru', 'lat' => -6.2435, 'lon' => 106.7995],
        ['kw' => ['kebayoran lama', 'pondok indah', 'permata hijau', 'pesanggrahan'], 'zone' => 'JAKSEL', 'sub' => 'Kebayoran Lama', 'lat' => -6.2520, 'lon' => 106.7775],
        ['kw' => ['mampang', 'kemang', 'tebet', 'casablanca', 'pancoran', 'kalibata'], 'zone' => 'JAKSEL', 'sub' => 'Tebet/Mampang', 'lat' => -6.2415, 'lon' => 106.8380],
        ['kw' => ['cilandak', 'fatmawati', 'lebak bulus', 'simatupang', 'pasar minggu', 'jagakarsa'], 'zone' => 'JAKSEL', 'sub' => 'Cilandak/Ps.Minggu', 'lat' => -6.2905, 'lon' => 106.8155],
        // JAKARTA TIMUR
        ['kw' => ['cakung', 'jakarta garden city', 'pulo gebang', 'ujung menteng'], 'zone' => 'JAKTIM', 'sub' => 'Cakung', 'lat' => -6.1865, 'lon' => 106.9445],
        ['kw' => ['pulo gadung', 'pulogadung', 'rawamangun', 'matraman', 'jatinegara'], 'zone' => 'JAKTIM', 'sub' => 'Rawamangun/Jatinegara', 'lat' => -6.2055, 'lon' => 106.8855],
        ['kw' => ['duren sawit', 'pondok bambu', 'klender', 'kalimalang'], 'zone' => 'JAKTIM', 'sub' => 'Duren Sawit', 'lat' => -6.2345, 'lon' => 106.9195],
        ['kw' => ['kramat jati', 'cawang', 'cililitan', 'halim', 'pasar rebo', 'ciracas', 'cibubur'], 'zone' => 'JAKTIM', 'sub' => 'Cawang/Cibubur', 'lat' => -6.2865, 'lon' => 106.8765],
        // TANGERANG & TANGSEL
        ['kw' => ['bsd', 'serpong', 'gading serpong', 'pagedangan', 'cisauk'], 'zone' => 'TANGSEL', 'sub' => 'BSD/Serpong', 'lat' => -6.2880, 'lon' => 106.6520],
        ['kw' => ['alam sutera', 'pakulonan'], 'zone' => 'TANGSEL', 'sub' => 'Alam Sutera', 'lat' => -6.2400, 'lon' => 106.6550],
        ['kw' => ['bintaro', 'pondok aren', 'graha raya'], 'zone' => 'TANGSEL', 'sub' => 'Bintaro', 'lat' => -6.2735, 'lon' => 106.7125],
        ['kw' => ['ciputat', 'pamulang', 'pondok cabe'], 'zone' => 'TANGSEL', 'sub' => 'Ciputat/Pamulang', 'lat' => -6.3220, 'lon' => 106.7420],
        ['kw' => ['ciledug', 'karang tengah', 'larangan', 'kreo'], 'zone' => 'TANGERANG', 'sub' => 'Ciledug', 'lat' => -6.2265, 'lon' => 106.7120],
        ['kw' => ['cipondoh', 'green lake', 'poris', 'pinang'], 'zone' => 'TANGERANG', 'sub' => 'Cipondoh', 'lat' => -6.1855, 'lon' => 106.6885],
        ['kw' => ['dadap', 'kosambi', 'benda', 'soekarno hatta'], 'zone' => 'TANGERANG', 'sub' => 'Dadap/Bandara', 'lat' => -6.1085, 'lon' => 106.6820],
        ['kw' => ['karawaci', 'lippo karawaci', 'curug', 'legok'], 'zone' => 'TANGERANG', 'sub' => 'Karawaci', 'lat' => -6.2225, 'lon' => 106.6050],
        ['kw' => ['jatiuwung', 'cikupa', 'pasar kemis', 'balaraja', 'bitung', 'tigaraksa', 'citra raya'], 'zone' => 'TANGERANG', 'sub' => 'Cikupa/Tangerang', 'lat' => -6.2080, 'lon' => 106.5420],
        // BEKASI & CIKARANG
        ['kw' => ['harapan indah', 'medan satria', 'tarumajaya'], 'zone' => 'BEKASI', 'sub' => 'Harapan Indah', 'lat' => -6.1815, 'lon' => 106.9765],
        ['kw' => ['summarecon bekasi', 'bekasi utara', 'bekasi barat', 'kranji', 'bintara'], 'zone' => 'BEKASI', 'sub' => 'Bekasi Barat', 'lat' => -6.2285, 'lon' => 106.9755],
        ['kw' => ['pondok gede', 'jatiwaringin', 'jatibening', 'jatiasih', 'galaxy', 'bekasi selatan'], 'zone' => 'BEKASI', 'sub' => 'Bekasi Selatan', 'lat' => -6.2785, 'lon' => 106.9525],
        ['kw' => ['bekasi timur', 'rawalumbu', 'tambun', 'cibitung', 'grand wisata'], 'zone' => 'BEKASI', 'sub' => 'Bekasi Timur/Tambun', 'lat' => -6.2680, 'lon' => 107.0350],
        ['kw' => ['cikarang', 'jababeka', 'lippo cikarang', 'karawang'], 'zone' => 'BEKASI', 'sub' => 'Cikarang', 'lat' => -6.3050, 'lon' => 107.1550],
        // DEPOK & BOGOR & KOTA BESAR LAIN
        ['kw' => ['cinere', 'limo', 'cimanggis', 'margonda', 'beji', 'sawangan', 'depok'], 'zone' => 'DEPOK', 'sub' => 'Depok', 'lat' => -6.3950, 'lon' => 106.8225],
        ['kw' => ['cibubur', 'cileungsi', 'gunung putri', 'cibinong', 'sentul', 'bogor'], 'zone' => 'BOGOR', 'sub' => 'Bogor', 'lat' => -6.5450, 'lon' => 106.8260],
        ['kw' => ['bandung', 'cimahi'], 'zone' => 'JABAR', 'sub' => 'Bandung', 'lat' => -6.9175, 'lon' => 107.6191],
        ['kw' => ['cirebon', 'indramayu', 'majalengka'], 'zone' => 'JABAR', 'sub' => 'Cirebon', 'lat' => -6.7320, 'lon' => 108.5523],
        ['kw' => ['semarang', 'ungaran', 'kendal'], 'zone' => 'JATENG', 'sub' => 'Semarang', 'lat' => -6.9667, 'lon' => 110.4167],
        ['kw' => ['yogyakarta', 'jogja', 'sleman', 'bantul', 'solo', 'surakarta'], 'zone' => 'JATENG', 'sub' => 'Yogya/Solo', 'lat' => -7.7956, 'lon' => 110.3695],
        ['kw' => ['surabaya', 'sidoarjo', 'gresik'], 'zone' => 'JATIM', 'sub' => 'Surabaya', 'lat' => -7.2575, 'lon' => 112.7521],
        ['kw' => ['medan', 'deli serdang'], 'zone' => 'SUMATERA', 'sub' => 'Medan', 'lat' => 3.5952, 'lon' => 98.6722],
        ['kw' => ['palembang', 'lampung', 'pekanbaru', 'padang', 'batam'], 'zone' => 'SUMATERA', 'sub' => 'Sumatera', 'lat' => -2.9761, 'lon' => 104.7754],
        // MACRO FALLBACKS
        ['kw' => ['jakarta utara', 'jakut'], 'zone' => 'JAKUT', 'sub' => '', 'lat' => -6.1380, 'lon' => 106.8640],
        ['kw' => ['jakarta barat', 'jakbar'], 'zone' => 'JAKBAR', 'sub' => '', 'lat' => -6.1680, 'lon' => 106.7600],
        ['kw' => ['jakarta pusat', 'jakpus'], 'zone' => 'JAKPUS', 'sub' => '', 'lat' => -6.1805, 'lon' => 106.8285],
        ['kw' => ['jakarta selatan', 'jaksel'], 'zone' => 'JAKSEL', 'sub' => '', 'lat' => -6.2615, 'lon' => 106.8105],
        ['kw' => ['jakarta timur', 'jaktim'], 'zone' => 'JAKTIM', 'sub' => '', 'lat' => -6.2250, 'lon' => 106.9005],
        ['kw' => ['tangerang selatan', 'tangsel'], 'zone' => 'TANGSEL', 'sub' => '', 'lat' => -6.2885, 'lon' => 106.7180],
        ['kw' => ['tangerang'], 'zone' => 'TANGERANG', 'sub' => '', 'lat' => -6.1785, 'lon' => 106.6320],
        ['kw' => ['bekasi'], 'zone' => 'BEKASI', 'sub' => '', 'lat' => -6.2385, 'lon' => 106.9925],
        ['kw' => ['jakarta', 'jabodetabek'], 'zone' => 'JABODETABEK', 'sub' => '', 'lat' => -6.2088, 'lon' => 106.8456],
    ];
}

function getZoneBadgeStyle(string $zone): array {
    $map = [
        'JAKUT'       => ['bg' => '#E0F2FE', 'color' => '#0369A1'],
        'JAKBAR'      => ['bg' => '#EEF2FF', 'color' => '#4338CA'],
        'JAKPUS'      => ['bg' => '#F3E8FF', 'color' => '#6D28D9'],
        'JAKSEL'      => ['bg' => '#ECFDF5', 'color' => '#047857'],
        'JAKTIM'      => ['bg' => '#FFF7ED', 'color' => '#C2410C'],
        'TANGERANG'   => ['bg' => '#F0FDFA', 'color' => '#0F766E'],
        'TANGSEL'     => ['bg' => '#F0FDFA', 'color' => '#0F766E'],
        'BEKASI'      => ['bg' => '#FFF1F2', 'color' => '#BE123C'],
        'DEPOK'       => ['bg' => '#F7FEE7', 'color' => '#3F6212'],
        'BOGOR'       => ['bg' => '#F7FEE7', 'color' => '#3F6212'],
        'JABODETABEK' => ['bg' => '#EFF6FF', 'color' => '#1D4ED8'],
    ];
    return $map[$zone] ?? ['bg' => '#F1F5F9', 'color' => '#475569'];
}

function resolveCustomerCoordsAndZone($kegLat, $kegLon, $custLat, $custLon, $ciLat, $ciLon, string $alamatLokasi, string $custAlamat, string $custKota, string $wilayah): array {
    $resLat = null;
    $resLon = null;
    $source = 'none';

    if (isValidIndoCoord($kegLat, $kegLon)) {
        $resLat = round((float)$kegLat, 6);
        $resLon = round((float)$kegLon, 6);
        $source = 'kegiatan';
    } elseif (isValidIndoCoord($custLat, $custLon)) {
        $resLat = round((float)$custLat, 6);
        $resLon = round((float)$custLon, 6);
        $source = 'customer';
    } elseif (isValidIndoCoord($ciLat, $ciLon)) {
        $resLat = round((float)$ciLat, 6);
        $resLon = round((float)$ciLon, 6);
        $source = 'checkin';
    }

    $hasExact = ($resLat !== null && $resLon !== null);
    $haystack = ' ' . strtolower(trim($alamatLokasi . ' ' . $custAlamat . ' ' . $custKota . ' ' . $wilayah)) . ' ';
    $catalog = getSalesAreaCatalog();
    $matched = null;

    foreach ($catalog as $entry) {
        foreach ($entry['kw'] as $kw) {
            if (strpos($haystack, $kw) !== false) {
                $matched = $entry;
                break 2;
            }
        }
    }

    if ($hasExact && ($matched === null || $matched['sub'] === '')) {
        $bestDist = 999.0;
        $bestEntry = null;
        foreach ($catalog as $entry) {
            if ($entry['sub'] === '') continue;
            $d = calcDistKm($resLat, $resLon, $entry['lat'], $entry['lon']);
            if ($d < $bestDist) {
                $bestDist = $d;
                $bestEntry = $entry;
            }
        }
        if ($bestEntry !== null && $bestDist <= 7.5) {
            $matched = $bestEntry;
        }
    }

    if (!$hasExact && $matched !== null) {
        $resLat = $matched['lat'];
        $resLon = $matched['lon'];
        $source = 'estimated';
    }

    $zone = $matched['zone'] ?? (trim($custKota) !== '' ? strtoupper(mb_substr(trim($custKota), 0, 14)) : (trim($wilayah) !== '' ? strtoupper(trim($wilayah)) : 'UMUM'));
    $sub  = $matched['sub'] ?? '';
    $label = ($sub !== '') ? ($zone . ' · ' . $sub) : $zone;
    $style = getZoneBadgeStyle($zone);

    return [
        'lat'        => $resLat,
        'lon'        => $resLon,
        'source'     => $source,
        'estimated'  => ($source === 'estimated'),
        'zone'       => $zone,
        'zone_label' => $label,
        'zone_bg'    => $style['bg'],
        'zone_color' => $style['color'],
    ];
}

// ============================================================================
// ACTION: TRAIL (Jejak Rute GPS Harian + Pin Kunjungan/Jadwal untuk 1 Sales)
// ============================================================================
if ($action === 'trail') {
    $salesId = (int)($_GET['sales_id'] ?? 0);
    $dateStr = $selectedDate;
    if ($salesId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'sales_id wajib diisi']);
        exit();
    }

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

    // Ambil kunjungan terjadwal & terlaksana pada tanggal tersebut untuk sales ini (tanpa ps.id_sales/ps.deleted_at)
    $visits = [];
    $stVis = $conn->prepare("SELECT ks.id AS kegiatan_id, ks.kode, ks.jadwal, ks.status AS keg_status,
            ks.lat AS keg_lat, ks.lon AS keg_lon, ks.alamat_lokasi AS keg_alamat,
            COALESCE(sc.nama, 'Customer') AS nama_toko,
            COALESCE(sc.kota, '') AS kota,
            COALESCE(sc.alamat, '') AS cust_alamat,
            sc.lat AS cust_lat, sc.lon AS cust_lon,
            COALESCE(w.nama, '') AS wilayah,
            ps.status AS pel_status, ps.ci_at, ps.co_at,
            ps.lat_ci, ps.lon_ci, ps.lat_co, ps.lon_co, ps.catatan_visit
        FROM team_kegiatan_sales tks
        INNER JOIN kegiatan_sales ks ON ks.id = tks.id_kegiatan_sales AND ks.deleted_at IS NULL
        LEFT JOIN sales_customer sc ON sc.id = ks.id_customer
        LEFT JOIN wilayah w ON w.id = sc.id_wilayah
        LEFT JOIN pelaksanaan_sales ps ON ps.kegiatan_id = ks.id AND ps.sales_id = tks.id_sales
        WHERE tks.id_sales = ?
          AND tks.deleted_at IS NULL
          AND (ks.status IS NULL OR LOWER(TRIM(ks.status)) NOT IN ('dibatalkan', 'cancelled', 'reschedule'))
          AND (DATE(ks.jadwal) = ? OR DATE(ps.ci_at) = ? OR DATE(ps.co_at) = ?)
        ORDER BY COALESCE(ps.ci_at, ks.jadwal) ASC");
    if ($stVis) {
        $stVis->bind_param('isss', $salesId, $dateStr, $dateStr, $dateStr);
        $stVis->execute();
        $resV = $stVis->get_result();
        while ($v = $resV->fetch_assoc()) {
            $ciLat = isValidIndoCoord($v['lat_ci'] ?? null, $v['lon_ci'] ?? null) ? $v['lat_ci'] : ($v['lat_co'] ?? null);
            $ciLon = isValidIndoCoord($v['lat_ci'] ?? null, $v['lon_ci'] ?? null) ? $v['lon_ci'] : ($v['lon_co'] ?? null);
            $geo = resolveCustomerCoordsAndZone(
                $v['keg_lat'], $v['keg_lon'],
                $v['cust_lat'], $v['cust_lon'],
                $ciLat, $ciLon,
                (string)($v['keg_alamat'] ?? ''), (string)($v['cust_alamat'] ?? ''),
                (string)($v['kota'] ?? ''), (string)($v['wilayah'] ?? '')
            );
            // Untuk trail, prioritaskan titik aktual CI jika ada; fallback ke titik toko
            $vLat = isValidIndoCoord($ciLat, $ciLon) ? round((float)$ciLat, 6) : $geo['lat'];
            $vLon = isValidIndoCoord($ciLat, $ciLon) ? round((float)$ciLon, 6) : $geo['lon'];
            if ($vLat === null || $vLon === null) continue;

            $pSt = strtolower(trim((string)($v['pel_status'] ?? '')));
            $kSt = strtolower(trim((string)($v['keg_status'] ?? '')));
            $visitStatus = 'dijadwalkan';
            if ($pSt === 'selesai' || $kSt === 'selesai' || (!empty($v['co_at']) && substr($v['co_at'], 0, 4) !== '0000')) {
                $visitStatus = 'selesai';
            } elseif ($pSt === 'berjalan' || $pSt === 'proses' || (!empty($v['ci_at']) && substr($v['ci_at'], 0, 4) !== '0000')) {
                $visitStatus = 'berjalan';
            }

            $visits[] = [
                'kegiatan_id' => (int)$v['kegiatan_id'],
                'kode'        => $v['kode'] ?? ('#' . $v['kegiatan_id']),
                'nama_toko'   => $v['nama_toko'],
                'kota'        => $v['kota'],
                'jadwal'      => $v['jadwal'] ? date('H:i', strtotime($v['jadwal'])) : '-',
                'status'      => $visitStatus,
                'ci_time'     => (!empty($v['ci_at']) && substr($v['ci_at'], 0, 4) !== '0000') ? date('H:i', strtotime($v['ci_at'])) : null,
                'co_time'     => (!empty($v['co_at']) && substr($v['co_at'], 0, 4) !== '0000') ? date('H:i', strtotime($v['co_at'])) : null,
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

// ============================================================================
// DEFAULT ACTION: LIST (Semua Sales Live GPS + Semua Jadwal Customer di Peta)
// ============================================================================

// 1. Cek apakah kolom reschedule_reason / rescheduled_from ada di kegiatan_sales
$hasReschedFrom = false;
$hasReschedReason = false;
$chkKsCols = $conn->query("SHOW COLUMNS FROM `kegiatan_sales`");
if ($chkKsCols) {
    while ($col = $chkKsCols->fetch_assoc()) {
        $f = strtolower($col['Field']);
        if ($f === 'rescheduled_from') $hasReschedFrom = true;
        if ($f === 'reschedule_reason') $hasReschedReason = true;
    }
}

$reschedExclSql = "";
if ($hasReschedReason) {
    $reschedExclSql .= " AND (ks.reschedule_reason IS NULL OR ks.reschedule_reason = '') ";
}
if ($hasReschedFrom) {
    $reschedExclSql .= " AND ks.id NOT IN (SELECT DISTINCT rescheduled_from FROM kegiatan_sales WHERE rescheduled_from IS NOT NULL AND deleted_at IS NULL) ";
}

// 2. Ambil seluruh Sales + Live GPS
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
$salesById = [];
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
        $hasCoord = isValidIndoCoord($row['latitude'], $row['longitude']);
        $lat = $hasCoord ? round((float)$row['latitude'], 6) : null;
        $lon = $hasCoord ? round((float)$row['longitude'], 6) : null;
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

        $salesById[$sid] = [
            'id'              => $sid,
            'nik'             => $row['nik'] ?? '',
            'nama'            => $row['nama'] ?? ('Sales #' . $sid),
            'telp'            => $row['telp'] ?? '',
            'wilayah'         => $row['wilayah'] ?? 'Umum',
            'has_coord'       => $hasCoord,
            'lat'             => $lat,
            'lon'             => $lon,
            'accuracy'        => $acc,
            'speed'           => $speed,
            'heading'         => $row['heading'] !== null ? round((float)$row['heading'], 1) : 0.0,
            'is_mock'         => $isMock,
            'gps_disabled'    => $gpsDisabled,
            'battery'         => $battery,
            'updated_at'      => $row['updated_at'],
            'age_sec'         => $ageSec,
            'age_text'        => humanizeAge($ageSec),
            'state'           => $state,
            'state_label'     => $stateLabel,
            'is_online'       => in_array($state, ['online', 'moving', 'idle'], true),
            'visits_today'    => 0,
            'visits_done'     => 0,
            'visits_upcoming' => 0,
            'active_store'    => '',
            'scheduled_stores'=> [],
        ];
    }
}

// 3. Ambil Jadwal Customer (Hari Ini + Akan Datang + Waiting List + Terlewat 14 hari terakhir yg belum selesai)
$safeDate = $conn->real_escape_string($selectedDate);
$overdueStart = date('Y-m-d', strtotime($selectedDate . ' -14 days'));
$upcomingEnd  = date('Y-m-d', strtotime($selectedDate . ' +60 days'));

$sqlKeg = "SELECT
        ks.id, ks.kode, ks.id_customer, ks.jadwal, ks.keterangan, ks.status,
        ks.lat AS keg_lat, ks.lon AS keg_lon, ks.rad AS keg_rad, ks.alamat_lokasi AS keg_alamat,
        COALESCE(sc.nama, 'Customer') AS nama_customer,
        COALESCE(sc.kategori, 'Toko') AS kategori_customer,
        COALESCE(sc.telp_pribadi, '') AS telp_customer,
        COALESCE(sc.alamat, '') AS cust_alamat,
        COALESCE(sc.kota, '') AS cust_kota,
        sc.lat AS cust_lat, sc.lon AS cust_lon, sc.rad AS cust_rad, sc.alamat_lokasi AS cust_alamat_lokasi,
        COALESCE(w.nama, '') AS wilayah
    FROM kegiatan_sales ks
    LEFT JOIN sales_customer sc ON sc.id = ks.id_customer
    LEFT JOIN wilayah w ON w.id = sc.id_wilayah
    WHERE ks.deleted_at IS NULL
      AND (ks.status IS NULL OR LOWER(TRIM(ks.status)) NOT IN ('dibatalkan', 'cancelled', 'reschedule'))
      {$reschedExclSql}
      AND (
          DATE(ks.jadwal) = '{$safeDate}'
          OR LOWER(TRIM(COALESCE(ks.status, ''))) = 'waiting'
          OR (DATE(ks.jadwal) > '{$safeDate}' AND DATE(ks.jadwal) <= '{$upcomingEnd}' AND LOWER(TRIM(COALESCE(ks.status, ''))) != 'selesai')
          OR (DATE(ks.jadwal) >= '{$overdueStart}' AND DATE(ks.jadwal) < '{$safeDate}' AND LOWER(TRIM(COALESCE(ks.status, ''))) != 'selesai')
      )
    ORDER BY
      CASE
          WHEN DATE(ks.jadwal) = '{$safeDate}' THEN 0
          WHEN DATE(ks.jadwal) > '{$safeDate}' THEN 1
          WHEN LOWER(TRIM(COALESCE(ks.status, ''))) = 'waiting' THEN 2
          ELSE 3
      END ASC,
      ks.jadwal ASC,
      ks.id DESC
    LIMIT 250";

$rawKegList = [];
$kegIds = [];
$resKeg = $conn->query($sqlKeg);
if ($resKeg) {
    while ($rk = $resKeg->fetch_assoc()) {
        $kid = (int)$rk['id'];
        $rawKegList[$kid] = $rk;
        $kegIds[] = $kid;
    }
}

// 4. Bulk fetch team_kegiatan_sales + pelaksanaan_sales untuk seluruh kegiatan (tanpa ps.id_sales / ps.deleted_at)
$teamByKeg = [];
$pelByKegSales = [];
$pelAnyByKeg = [];

if (!empty($kegIds)) {
    $idSql = implode(',', $kegIds);

    $resTeam = $conn->query("SELECT
            tks.id_kegiatan_sales, tks.id_sales,
            COALESCE(s.nama, tks.nama_sales, 'Sales') AS nama_sales,
            COALESCE(s.telp, '') AS telp_sales
        FROM team_kegiatan_sales tks
        LEFT JOIN sales s ON s.id = tks.id_sales
        WHERE tks.id_kegiatan_sales IN ({$idSql})
          AND tks.deleted_at IS NULL
        ORDER BY tks.id ASC");
    if ($resTeam) {
        while ($rt = $resTeam->fetch_assoc()) {
            $kid = (int)$rt['id_kegiatan_sales'];
            $sid = (int)$rt['id_sales'];
            if (!isset($teamByKeg[$kid])) $teamByKeg[$kid] = [];
            $teamByKeg[$kid][$sid] = $rt;
        }
    }

    $resPel = $conn->query("SELECT
            ps.id, ps.kegiatan_id, ps.sales_id, ps.status,
            ps.ci_at, ps.co_at, ps.lat_ci, ps.lon_ci, ps.lat_co, ps.lon_co,
            ps.catatan_visit, ps.tipe_prospek
        FROM pelaksanaan_sales ps
        WHERE ps.kegiatan_id IN ({$idSql})
        ORDER BY ps.id DESC");
    if ($resPel) {
        while ($rp = $resPel->fetch_assoc()) {
            $kid = (int)$rp['kegiatan_id'];
            $sid = (int)($rp['sales_id'] ?? 0);
            $pk  = $kid . '_' . $sid;
            if (!isset($pelByKegSales[$pk])) {
                $pelByKegSales[$pk] = $rp;
            }
            if (!isset($pelAnyByKeg[$kid])) {
                $pelAnyByKeg[$kid] = $rp;
            }
        }
    }
}

// 5. Susun array kegiatan lengkap dengan koordinat customer + jarak real-time dari masing-masing sales
$kegiatanOut = [];
$kegCounts = [
    'all'      => 0,
    'today'    => 0,
    'upcoming' => 0,
    'waiting'  => 0,
    'overdue'  => 0,
    'running'  => 0,
    'done'     => 0,
];
$coordBuckets = [];

foreach ($rawKegList as $kid => $rk) {
    $jadwalRaw  = (string)($rk['jadwal'] ?? '');
    $jadwalTs   = $jadwalRaw !== '' ? strtotime($jadwalRaw) : false;
    $jadwalDate = $jadwalTs ? date('Y-m-d', $jadwalTs) : '';
    $jadwalTime = $jadwalTs ? date('H:i', $jadwalTs) : '-';
    $jadwalFmt  = $jadwalTs ? date('d M Y, H:i', $jadwalTs) : '-';

    $rawTeam = $teamByKeg[$kid] ?? [];
    $rawSt   = strtolower(trim((string)($rk['status'] ?? 'dijadwalkan')));

    // Tentukan status agregat kegiatan
    $anyRunning = false;
    $anyDone    = ($rawSt === 'selesai');
    $anyCiLat   = null;
    $anyCiLon   = null;
    if (isset($pelAnyByKeg[$kid])) {
        $pa = $pelAnyByKeg[$kid];
        if (isValidIndoCoord($pa['lat_ci'] ?? null, $pa['lon_ci'] ?? null)) {
            $anyCiLat = $pa['lat_ci'];
            $anyCiLon = $pa['lon_ci'];
        }
    }

    // Resolve koordinat customer (kegiatan -> sales_customer -> check-in -> estimasi wilayah)
    $alamatDisplay = trim((string)($rk['keg_alamat'] ?? ''));
    if ($alamatDisplay === '') $alamatDisplay = trim((string)($rk['cust_alamat_lokasi'] ?? ''));
    if ($alamatDisplay === '') $alamatDisplay = trim((string)($rk['cust_alamat'] ?? ''));
    if ($alamatDisplay === '') $alamatDisplay = trim((string)($rk['cust_kota'] ?? ''));

    $geo = resolveCustomerCoordsAndZone(
        $rk['keg_lat'], $rk['keg_lon'],
        $rk['cust_lat'], $rk['cust_lon'],
        $anyCiLat, $anyCiLon,
        (string)($rk['keg_alamat'] ?? ''),
        (string)($rk['cust_alamat'] ?? ''),
        (string)($rk['cust_kota'] ?? ''),
        (string)($rk['wilayah'] ?? '')
    );

    $cLat = $geo['lat'];
    $cLon = $geo['lon'];

    // Cegah pin customer bertumpuk persis (offset melingkar halus ~22 meter)
    if ($cLat !== null && $cLon !== null) {
        $bKey = round($cLat, 4) . ',' . round($cLon, 4);
        $idxOverlap = $coordBuckets[$bKey] ?? 0;
        $coordBuckets[$bKey] = $idxOverlap + 1;
        if ($idxOverlap > 0) {
            $angle = ($idxOverlap * 67.5) * M_PI / 180.0;
            $ring  = ceil($idxOverlap / 6);
            $offsetDeg = 0.00022 * $ring;
            $cLat = round($cLat + sin($angle) * $offsetDeg, 6);
            $cLon = round($cLon + cos($angle) * $offsetDeg, 6);
        }
    }

    $radVal = is_numeric($rk['keg_rad']) && (int)$rk['keg_rad'] > 0
        ? (int)$rk['keg_rad']
        : (is_numeric($rk['cust_rad']) && (int)$rk['cust_rad'] > 0 ? (int)$rk['cust_rad'] : 100);

    // Susun daftar sales pada kegiatan ini
    $assignedSales = [];
    foreach ($rawTeam as $sid => $tm) {
        $pel = $pelByKegSales[$kid . '_' . $sid] ?? ($pelAnyByKeg[$kid] ?? null);
        $sLive = $salesById[$sid] ?? null;

        $pSt = strtolower(trim((string)($pel['status'] ?? '')));
        $ciValid = (!empty($pel['ci_at']) && substr((string)$pel['ci_at'], 0, 4) !== '0000');
        $coValid = (!empty($pel['co_at']) && substr((string)$pel['co_at'], 0, 4) !== '0000');

        $vStatus = 'dijadwalkan';
        $vLabel  = 'Dijadwalkan';
        if ($pSt === 'selesai' || $coValid || $rawSt === 'selesai') {
            $vStatus = 'selesai';
            $vLabel  = 'Selesai';
            $anyDone = true;
        } elseif ($pSt === 'berjalan' || $pSt === 'proses' || $ciValid) {
            $vStatus = 'berjalan';
            $vLabel  = 'Sedang Visit';
            $anyRunning = true;
        }

        $distKm = null;
        if ($cLat !== null && $cLon !== null && $sLive && $sLive['has_coord']) {
            $distKm = round(calcDistKm($sLive['lat'], $sLive['lon'], $cLat, $cLon), 2);
        }

        $assignedSales[] = [
            'sales_id'         => $sid,
            'nama'             => $sLive ? $sLive['nama'] : $tm['nama_sales'],
            'telp'             => $sLive ? $sLive['telp'] : $tm['telp_sales'],
            'status_visit'     => $vStatus,
            'status_label'     => $vLabel,
            'ci_time'          => $ciValid ? date('H:i', strtotime($pel['ci_at'])) : null,
            'co_time'          => $coValid ? date('H:i', strtotime($pel['co_at'])) : null,
            'catatan_visit'    => mb_substr(trim((string)($pel['catatan_visit'] ?? '')), 0, 140),
            'live_lat'         => $sLive ? $sLive['lat'] : null,
            'live_lon'         => $sLive ? $sLive['lon'] : null,
            'has_coord'        => $sLive ? $sLive['has_coord'] : false,
            'is_online'        => $sLive ? $sLive['is_online'] : false,
            'state'            => $sLive ? $sLive['state'] : 'offline',
            'state_label'      => $sLive ? $sLive['state_label'] : 'Belum Aktif',
            'speed'            => $sLive ? $sLive['speed'] : 0.0,
            'battery'          => $sLive ? $sLive['battery'] : null,
            'age_text'         => $sLive ? $sLive['age_text'] : 'Belum ada sinyal',
            'jarak_ke_toko_km' => $distKm,
        ];
    }

    // Kategori kegiatan: today | upcoming | waiting | overdue
    if ($rawSt === 'waiting' || (count($assignedSales) === 0 && !$anyDone)) {
        $category = 'waiting';
    } elseif ($jadwalDate === $selectedDate) {
        $category = 'today';
    } elseif ($jadwalDate > $selectedDate) {
        $category = 'upcoming';
    } else {
        $category = 'overdue';
    }

    $aggStatus = $anyRunning ? 'berjalan' : ($anyDone ? 'selesai' : ($category === 'waiting' ? 'waiting' : 'dijadwalkan'));

    // Skip overdue yg ternyata sudah selesai di pelaksanaan_sales
    if ($category === 'overdue' && $aggStatus === 'selesai') {
        continue;
    }

    // Update agregat visit di kartu Sales (Tim Sales GPS)
    foreach ($assignedSales as $as) {
        $sid = $as['sales_id'];
        if (!isset($salesById[$sid])) continue;

        if ($category === 'today') {
            $salesById[$sid]['visits_today']++;
            if ($as['status_visit'] === 'selesai') {
                $salesById[$sid]['visits_done']++;
            }
            if ($as['status_visit'] === 'berjalan') {
                $salesById[$sid]['active_store'] = $rk['nama_customer'];
            }
            $salesById[$sid]['scheduled_stores'][] = [
                'kegiatan_id'   => $kid,
                'track_key'     => $category . '_' . $kid,
                'nama_customer' => $rk['nama_customer'],
                'jadwal_time'   => $jadwalTime,
                'status'        => $as['status_visit'],
                'jarak_km'      => $as['jarak_ke_toko_km'],
            ];
        } elseif ($category === 'upcoming') {
            $salesById[$sid]['visits_upcoming']++;
        }
    }

    $kegCounts['all']++;
    if (isset($kegCounts[$category])) $kegCounts[$category]++;
    if ($aggStatus === 'berjalan') $kegCounts['running']++;
    if ($aggStatus === 'selesai') $kegCounts['done']++;

    $kegiatanOut[] = [
        'id'                => $kid,
        'track_key'         => $category . '_' . $kid,
        'kode'              => $rk['kode'] ?: ('KJG-' . $kid),
        'category'          => $category,
        'status'            => $aggStatus,
        'jadwal'            => $jadwalFmt,
        'jadwal_date'       => $jadwalDate,
        'jadwal_time'       => $jadwalTime,
        'keterangan'        => trim((string)($rk['keterangan'] ?? '')),
        'customer_id'       => (int)($rk['id_customer'] ?? 0),
        'nama_customer'     => $rk['nama_customer'],
        'kategori_customer' => $rk['kategori_customer'],
        'telp_customer'     => $rk['telp_customer'],
        'alamat'            => $alamatDisplay !== '' ? $alamatDisplay : 'Alamat belum diisi',
        'kota'              => $rk['cust_kota'],
        'wilayah'           => $rk['wilayah'],
        'lat'               => $cLat,
        'lon'               => $cLon,
        'rad'               => $radVal,
        'has_coord'         => ($cLat !== null && $cLon !== null),
        'coord_source'      => $geo['source'],
        'coord_estimated'   => $geo['estimated'],
        'zone_label'        => $geo['zone_label'],
        'zone_bg'           => $geo['zone_bg'],
        'zone_color'        => $geo['zone_color'],
        'sales_list'        => $assignedSales,
    ];
}

echo json_encode([
    'status'          => true,
    'server_time'     => date('H:i:s') . ' WIB',
    'today'           => $today,
    'selected_date'   => $selectedDate,
    'is_work_hour'    => $isWorkHours,
    'counts'          => $counts,
    'kegiatan_counts' => $kegCounts,
    'data'            => array_values($salesById),
    'kegiatan'        => $kegiatanOut,
]);
?>
