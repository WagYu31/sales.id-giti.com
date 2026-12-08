<?php
/**
 * includes/ui_version_helper.php
 * Global UI Version Controller:
 * - Sales V1 : Tampilan Versi Lama (Modern Glass / Apple Executive)
 * - Sales V2 : Tampilan Versi Accurate Online (Dense ERP Accounting Grid)
 *
 * Hanya user "WaGYUA5" yang dapat mengubah versi.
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
            return $best;
        }
        return [
            'version'    => 'v2',
            'updated_by' => 'WaGYUA5',
            'updated_at' => date('Y-m-d H:i:s'),
            'updated_ts' => 0,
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

if (!function_exists('loewix_set_ui_version')) {
    function loewix_set_ui_version(string $version, string $actor = 'WaGYUA5'): array
    {
        $v = (strtolower(trim($version)) === 'v1') ? 'v1' : 'v2';
        $payload = [
            'version'    => $v,
            'updated_by' => $actor,
            'updated_at' => date('Y-m-d H:i:s'),
            'updated_ts' => time(),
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

if (!function_exists('loewix_render_version_switcher')) {
    /**
     * Merender tombol switcher Sales V1 | Sales V2 untuk WaGYUA5,
     * atau badge status read-only untuk user lainnya.
     *
     * @param string $endpointUrl Contoh: 'ajax_ui_version.php' atau '../ajax_ui_version.php'
     */
    function loewix_render_version_switcher(string $endpointUrl = 'ajax_ui_version.php'): string
    {
        $ver = loewix_get_ui_version();
        $canSwitch = loewix_is_version_controller();
        $isV1 = ($ver === 'v1');
        $isV2 = ($ver === 'v2');

        ob_start();
        if ($canSwitch): ?>
            <div class="lx-ver-switcher" data-endpoint="<?= htmlspecialchars($endpointUrl); ?>" title="Kontrol Global WaGYUA5: Ubah tampilan seluruh user antara Sales V1 (Lama) dan Sales V2 (Accurate)">
                <span class="lx-ver-crown" title="Khusus WaGYUA5 (Global untuk semua user)">
                    <i class="bi bi-shield-lock-fill"></i>
                </span>
                <button type="button" class="lx-ver-btn <?= $isV1 ? 'active' : ''; ?>" data-target-ver="v1" onclick="loewixSwitchUiVersion('v1', this)">
                    Sales V1
                </button>
                <button type="button" class="lx-ver-btn <?= $isV2 ? 'active active-v2' : ''; ?>" data-target-ver="v2" onclick="loewixSwitchUiVersion('v2', this)">
                    Sales V2 <span class="lx-ver-sub">Accurate</span>
                </button>
            </div>
        <?php else: ?>
            <div class="lx-ver-readonly <?= $isV2 ? 'is-v2' : 'is-v1'; ?>" title="Mode tampilan aktif diatur secara global oleh WaGYUA5">
                <span class="lx-ver-dot"></span>
                <span><?= $isV2 ? 'Sales V2 • Accurate' : 'Sales V1'; ?></span>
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
    padding: 3px 4px;
    background: #F1F5F9;
    border: 1px solid #CBD5E1;
    border-radius: 8px;
    flex-shrink: 0;
}
.lx-ver-crown {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 24px;
    height: 24px;
    border-radius: 5px;
    background: #FEF3C7;
    color: #B45309;
    font-size: 11px;
    flex-shrink: 0;
}
.lx-ver-btn {
    border: none;
    background: transparent;
    color: #475569;
    font-size: 11.5px;
    font-weight: 700;
    padding: 4px 10px;
    border-radius: 6px;
    cursor: pointer;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    transition: all 0.15s ease;
    line-height: 1.25;
}
.lx-ver-btn:hover {
    color: #0F172A;
    background: rgba(255, 255, 255, 0.8);
}
.lx-ver-btn.active {
    background: #2563EB;
    color: #FFFFFF;
    box-shadow: 0 2px 6px rgba(37, 99, 235, 0.3);
}
.lx-ver-btn.active.active-v2 {
    background: #C62828;
    color: #FFFFFF;
    box-shadow: 0 2px 6px rgba(198, 40, 40, 0.32);
}
.lx-ver-sub {
    font-size: 9.5px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    padding: 1px 5px;
    border-radius: 3px;
    background: rgba(15, 23, 42, 0.08);
}
.lx-ver-btn.active .lx-ver-sub {
    background: rgba(255, 255, 255, 0.22);
    color: #FFFFFF;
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
@media (max-width: 575.98px) {
    .lx-ver-sub, .lx-ver-crown { display: none; }
    .lx-ver-btn { padding: 4px 7px; font-size: 11px; }
}
</style>
<script>
window.loewixSwitchUiVersion = function(targetVer, btnEl) {
    const wrap = btnEl ? btnEl.closest('.lx-ver-switcher') : document.querySelector('.lx-ver-switcher');
    const endpoint = (wrap && wrap.getAttribute('data-endpoint')) || 'ajax_ui_version.php';
    const currentVer = document.documentElement.getAttribute('data-sales-version') || 'v2';
    if (targetVer === currentVer) return;

    const buttons = wrap ? wrap.querySelectorAll('.lx-ver-btn') : [];
    buttons.forEach(b => { b.disabled = true; b.style.opacity = '0.6'; });

    fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'version=' + encodeURIComponent(targetVer)
    })
    .then(r => r.json())
    .then(data => {
        if (data && data.success) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'success',
                    title: targetVer === 'v2' ? 'Sales V2 (Accurate) Aktif!' : 'Sales V1 (Versi Lama) Aktif!',
                    text: 'Seluruh user otomatis mengikuti tampilan ini.',
                    timer: 1100,
                    showConfirmButton: false
                }).then(() => window.location.reload());
            } else {
                window.location.reload();
            }
        } else {
            alert((data && data.message) || 'Gagal mengubah versi tampilan.');
            buttons.forEach(b => { b.disabled = false; b.style.opacity = ''; });
        }
    })
    .catch(() => {
        alert('Terjadi kesalahan jaringan saat mengubah versi tampilan.');
        buttons.forEach(b => { b.disabled = false; b.style.opacity = ''; });
    });
};
</script>
HTML;
    }
}
?>
