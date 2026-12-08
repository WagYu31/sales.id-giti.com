<?php
/**
 * includes/ui_version_helper.php
 * Global UI Version Controller:
 * - version        (Sales V1 / V2) : Tampilan konten halaman (V1 Modern vs V2 Accurate ERP)
 * - navbar_version (Nav V1 / V2)   : Tampilan sidebar/navbar (V1 Putih Modern vs V2 Navy Accurate)
 *
 * Hanya user "WaGYUA5" yang dapat mengubah pengaturan ini.
 * Perubahan berlaku GLOBAL untuk seluruh user secara realtime.
 */

if (!function_exists('loewix_ui_state_paths')) {
    function loewix_ui_state_paths(): array
    {
        $projectRoot = dirname(__DIR__);
        return [
            $projectRoot . '/includes/ui_version_state.json',
            rtrim(sys_get_temp_dir(), '/\\') . '/loewix_sales_ui_version.json',
        ];
    }
}

if (!function_exists('loewix_is_version_controller')) {
    function loewix_is_version_controller(): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $candidates = [
            $_SESSION['nama_lengkap'] ?? '',
            $_SESSION['nama'] ?? '',
            $_SESSION['username'] ?? '',
        ];
        foreach ($candidates as $c) {
            if (strtolower(trim((string)$c)) === 'wagyua5') {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('loewix_get_ui_version_meta')) {
    function loewix_get_ui_version_meta(): array
    {
        $best = null;
        foreach (loewix_ui_state_paths() as $path) {
            if (is_file($path) && is_readable($path)) {
                $raw = @file_get_contents($path);
                if ($raw !== false) {
                    $decoded = @json_decode($raw, true);
                    if (is_array($decoded) && in_array($decoded['version'] ?? '', ['v1', 'v2'], true)) {
                        $ts = (int)($decoded['updated_ts'] ?? @filemtime($path));
                        if ($best === null || $ts >= (int)($best['updated_ts'] ?? 0)) {
                            $decoded['updated_ts'] = $ts;
                            $best = $decoded;
                        }
                    }
                }
            }
        }
        if ($best !== null) {
            $ver = ($best['version'] === 'v1') ? 'v1' : 'v2';
            $nav = in_array($best['navbar_version'] ?? '', ['v1', 'v2'], true)
                ? $best['navbar_version']
                : $ver;
            $best['version']        = $ver;
            $best['navbar_version'] = $nav;
            return $best;
        }
        return [
            'version'        => 'v2',
            'navbar_version' => 'v2',
            'updated_by'     => 'WaGYUA5',
            'updated_at'     => date('Y-m-d H:i:s'),
            'updated_ts'     => 0,
        ];
    }
}

if (!function_exists('loewix_get_ui_version')) {
    function loewix_get_ui_version(): string
    {
        $meta = loewix_get_ui_version_meta();
        return ($meta['version'] === 'v1') ? 'v1' : 'v2';
    }
}

if (!function_exists('loewix_get_navbar_version')) {
    function loewix_get_navbar_version(): string
    {
        $meta = loewix_get_ui_version_meta();
        return (($meta['navbar_version'] ?? $meta['version']) === 'v1') ? 'v1' : 'v2';
    }
}

if (!function_exists('loewix_set_ui_settings')) {
    function loewix_set_ui_settings(?string $version = null, ?string $navbarVersion = null, string $actor = 'WaGYUA5'): array
    {
        $current = loewix_get_ui_version_meta();
        $v = ($version !== null && in_array(strtolower(trim($version)), ['v1', 'v2'], true))
            ? strtolower(trim($version))
            : $current['version'];
        $n = ($navbarVersion !== null && in_array(strtolower(trim($navbarVersion)), ['v1', 'v2'], true))
            ? strtolower(trim($navbarVersion))
            : $current['navbar_version'];

        $payload = [
            'version'        => $v,
            'navbar_version' => $n,
            'updated_by'     => $actor,
            'updated_at'     => date('Y-m-d H:i:s'),
            'updated_ts'     => time(),
        ];
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $writtenAny = false;
        foreach (loewix_ui_state_paths() as $path) {
            $dir = dirname($path);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            if (@file_put_contents($path, $json, LOCK_EX) !== false) {
                @chmod($path, 0666);
                $writtenAny = true;
            }
        }
        return [
            'saved' => $writtenAny,
            'meta'  => $payload,
        ];
    }
}

if (!function_exists('loewix_set_ui_version')) {
    function loewix_set_ui_version(string $version, string $actor = 'WaGYUA5'): array
    {
        return loewix_set_ui_settings($version, null, $actor);
    }
}

if (!function_exists('loewix_render_version_switcher')) {
    /**
     * Merender saklar Sales V1/V2 & Nav V1/V2 khusus WaGYUA5,
     * atau badge status read-only untuk user lainnya.
     */
    function loewix_render_version_switcher(string $endpointUrl = 'ajax_ui_version.php'): string
    {
        $ver    = loewix_get_ui_version();
        $navVer = loewix_get_navbar_version();
        $canSwitch = loewix_is_version_controller();

        ob_start();
        if ($canSwitch): ?>
            <div class="lx-ver-switcher" data-endpoint="<?= htmlspecialchars($endpointUrl); ?>" title="Kontrol Global WaGYUA5 — Berlaku untuk seluruh user">
                <span class="lx-ver-crown" title="Khusus WaGYUA5 (Global untuk semua user)">
                    <i class="bi bi-shield-lock-fill"></i>
                </span>

                <!-- Switcher Konten Halaman (Sales V1 / V2) -->
                <span class="lx-ver-group-lbl">Sales</span>
                <button type="button" class="lx-ver-btn <?= ($ver === 'v1') ? 'active' : ''; ?>" onclick="loewixSwitchUiSetting('version', 'v1', this)" title="Tampilan Konten: Sales V1 (Versi Lama)">
                    V1
                </button>
                <button type="button" class="lx-ver-btn <?= ($ver === 'v2') ? 'active active-v2' : ''; ?>" onclick="loewixSwitchUiSetting('version', 'v2', this)" title="Tampilan Konten: Sales V2 (Accurate ERP)">
                    V2
                </button>

                <span class="lx-ver-divider"></span>

                <!-- Switcher Sidebar / Navbar (Nav V1 / V2) -->
                <span class="lx-ver-group-lbl">Navbar</span>
                <button type="button" class="lx-ver-btn <?= ($navVer === 'v1') ? 'active' : ''; ?>" onclick="loewixSwitchUiSetting('navbar_version', 'v1', this)" title="Navbar / Sidebar: V1 (Putih Modern)">
                    V1
                </button>
                <button type="button" class="lx-ver-btn <?= ($navVer === 'v2') ? 'active active-v2' : ''; ?>" onclick="loewixSwitchUiSetting('navbar_version', 'v2', this)" title="Navbar / Sidebar: V2 (Accurate Navy)">
                    V2
                </button>
            </div>
        <?php else: ?>
            <div class="lx-ver-readonly <?= ($ver === 'v2') ? 'is-v2' : 'is-v1'; ?>" title="Mode tampilan aktif diatur secara global oleh WaGYUA5">
                <span class="lx-ver-dot"></span>
                <span><?= ($ver === 'v2') ? 'Sales V2 • Accurate' : 'Sales V1'; ?></span>
            </div>
        <?php endif;
        return ob_get_clean();
    }
}

if (!function_exists('loewix_render_version_switcher_assets')) {
    function loewix_render_version_switcher_assets(): string
    {
        return <<<'HTML'
<style>
.lx-ver-switcher {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    padding: 3px 5px;
    background: #F1F5F9;
    border: 1px solid #CBD5E1;
    border-radius: 8px;
    flex-shrink: 0;
}
.lx-ver-crown {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    border-radius: 5px;
    background: #FEF3C7;
    color: #B45309;
    font-size: 10.5px;
    flex-shrink: 0;
}
.lx-ver-group-lbl {
    font-size: 10.5px;
    font-weight: 800;
    color: #475569;
    padding: 0 3px 0 4px;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    white-space: nowrap;
}
.lx-ver-divider {
    width: 1px;
    height: 16px;
    background: #CBD5E1;
    margin: 0 3px;
}
.lx-ver-btn {
    border: none;
    background: transparent;
    color: #475569;
    font-size: 11px;
    font-weight: 800;
    padding: 4px 8px;
    border-radius: 5px;
    cursor: pointer;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    transition: all 0.15s ease;
    line-height: 1.2;
}
.lx-ver-btn:hover {
    color: #0F172A;
    background: rgba(255, 255, 255, 0.85);
}
.lx-ver-btn.active {
    background: #2563EB;
    color: #FFFFFF;
    box-shadow: 0 2px 5px rgba(37, 99, 235, 0.3);
}
.lx-ver-btn.active.active-v2 {
    background: #C62828;
    color: #FFFFFF;
    box-shadow: 0 2px 5px rgba(198, 40, 40, 0.32);
}
.lx-ver-readonly {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 11.5px;
    font-weight: 700;
    white-space: nowrap;
    flex-shrink: 0;
}
.lx-ver-readonly.is-v1 {
    background: #EFF6FF;
    color: #1D4ED8;
    border: 1px solid #BFDBFE;
}
.lx-ver-readonly.is-v2 {
    background: #FEF2F2;
    color: #B91C1C;
    border: 1px solid #FECACA;
}
.lx-ver-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: currentColor;
}
.lx-acc-brand-bar {
    display: none;
}
@media (max-width: 767.98px) {
    .lx-ver-crown { display: none; }
    .lx-ver-group-lbl { font-size: 9.5px; padding: 0 2px; }
    .lx-ver-btn { padding: 3px 6px; font-size: 10.5px; }
}
</style>
<script>
window.loewixSwitchUiSetting = function(fieldName, targetVal, btnEl) {
    const wrap = btnEl ? btnEl.closest('.lx-ver-switcher') : document.querySelector('.lx-ver-switcher');
    const endpoint = (wrap && wrap.getAttribute('data-endpoint')) || 'ajax_ui_version.php';
    const attrName = (fieldName === 'navbar_version') ? 'data-navbar-version' : 'data-sales-version';
    const currentVal = document.documentElement.getAttribute(attrName) || 'v2';
    if (targetVal === currentVal) return;

    const buttons = wrap ? wrap.querySelectorAll('.lx-ver-btn') : [];
    buttons.forEach(b => { b.disabled = true; b.style.opacity = '0.6'; });

    fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: encodeURIComponent(fieldName) + '=' + encodeURIComponent(targetVal)
    })
    .then(r => r.json())
    .then(data => {
        if (data && data.success) {
            const titleText = (fieldName === 'navbar_version')
                ? (targetVal === 'v2' ? 'Navbar V2 (Accurate) Aktif!' : 'Navbar V1 (Versi Lama) Aktif!')
                : (targetVal === 'v2' ? 'Sales V2 (Accurate) Aktif!' : 'Sales V1 (Versi Lama) Aktif!');
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'success',
                    title: titleText,
                    text: 'Seluruh user otomatis mengikuti pengaturan WaGYUA5.',
                    timer: 1000,
                    showConfirmButton: false
                }).then(() => window.location.reload());
            } else {
                window.location.reload();
            }
        } else {
            alert((data && data.message) || 'Gagal mengubah pengaturan tampilan.');
            buttons.forEach(b => { b.disabled = false; b.style.opacity = ''; });
        }
    })
    .catch(() => {
        alert('Terjadi kesalahan jaringan saat mengubah pengaturan tampilan.');
        buttons.forEach(b => { b.disabled = false; b.style.opacity = ''; });
    });
};
window.loewixSwitchUiVersion = function(targetVer, btnEl) {
    window.loewixSwitchUiSetting('version', targetVer, btnEl);
};
</script>
HTML;
    }
}
?>
