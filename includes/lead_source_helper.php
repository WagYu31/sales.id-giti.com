<?php
/**
 * includes/lead_source_helper.php
 * Helper terpusat untuk kolom "Sumber / Asal Leads" (sumber_leads) pada tabel customers.
 * - Auto-migrasi kolom `sumber_leads` secara aman tanpa perlu jalankan SQL manual.
 * - Menyediakan daftar preset Sosial Media, Web Event / Pameran, dan Offline/Sales
 *   serta dukungan input manual (custom) jika berasal dari event spesifik.
 */

if (!function_exists('loewix_ensure_sumber_leads_column')) {
    function loewix_ensure_sumber_leads_column($conn): bool
    {
        static $checked = false;
        if ($checked) {
            return true;
        }
        if (!$conn instanceof mysqli) {
            return false;
        }

        // 1. Pastikan kolom `sumber_leads` ada
        $hasSumber = false;
        $res = @$conn->query("SHOW COLUMNS FROM `customers` LIKE 'sumber_leads'");
        if ($res && $res->num_rows > 0) {
            $hasSumber = true;
        } else {
            if (@$conn->query("ALTER TABLE `customers` ADD COLUMN `sumber_leads` VARCHAR(100) DEFAULT NULL AFTER `kategori`")) {
                @$conn->query("ALTER TABLE `customers` ADD INDEX `idx_customers_sumber_leads` (`sumber_leads`)");
                $hasSumber = true;
            } else {
                $recheck = @$conn->query("SHOW COLUMNS FROM `customers` LIKE 'sumber_leads'");
                $hasSumber = ($recheck && $recheck->num_rows > 0);
            }
        }

        // 2. Pastikan kolom `tidak_aktif` ada (untuk menandai customer sudah tidak aktif / tutup)
        $hasInactive = false;
        $res2 = @$conn->query("SHOW COLUMNS FROM `customers` LIKE 'tidak_aktif'");
        if ($res2 && $res2->num_rows > 0) {
            $hasInactive = true;
        } else {
            if (@$conn->query("ALTER TABLE `customers` ADD COLUMN `tidak_aktif` CHAR(1) NOT NULL DEFAULT 'N' AFTER `deal`")) {
                @$conn->query("ALTER TABLE `customers` ADD INDEX `idx_customers_tidak_aktif` (`tidak_aktif`)");
                $hasInactive = true;
            } else {
                $recheck2 = @$conn->query("SHOW COLUMNS FROM `customers` LIKE 'tidak_aktif'");
                $hasInactive = ($recheck2 && $recheck2->num_rows > 0);
            }
        }

        if ($hasSumber && $hasInactive) {
            $checked = true;
            return true;
        }
        return false;
    }
}

if (!function_exists('loewix_ensure_customer_extra_columns')) {
    function loewix_ensure_customer_extra_columns($conn): bool
    {
        return loewix_ensure_sumber_leads_column($conn);
    }
}

if (!function_exists('loewix_lead_source_groups')) {
    function loewix_lead_source_groups(): array
    {
        return [
            'Sosial Media' => [
                'Instagram',
                'Facebook',
                'TikTok',
                'YouTube',
                'WhatsApp',
                'LinkedIn',
            ],
            'Web & Event' => [
                'Web Event / Pameran',
                'Website / Google',
                'Google Maps',
                'Marketplace',
            ],
            'Tim Sales & Offline' => [
                'Sales Canvasing',
                'Referral / Rekomendasi',
                'Walk-in / Telepon',
                'Lainnya',
            ],
        ];
    }
}

if (!function_exists('loewix_lead_source_flat')) {
    function loewix_lead_source_flat(): array
    {
        $flat = [];
        foreach (loewix_lead_source_groups() as $items) {
            foreach ($items as $item) {
                $flat[] = $item;
            }
        }
        return $flat;
    }
}

if (!function_exists('loewix_normalize_sumber_leads')) {
    function loewix_normalize_sumber_leads(?string $selectVal, ?string $customVal = ''): ?string
    {
        $sel = trim((string)$selectVal);
        $cus = trim((string)$customVal);

        if ($sel === '__CUSTOM__') {
            $final = $cus;
        } elseif ($sel !== '') {
            $final = $sel;
        } else {
            $final = $cus;
        }

        $final = preg_replace('/\s+/u', ' ', trim((string)$final));
        if ($final === '') {
            return null;
        }
        if (function_exists('mb_substr')) {
            return mb_substr($final, 0, 100);
        }
        return substr($final, 0, 100);
    }
}

if (!function_exists('loewix_lead_source_style')) {
    function loewix_lead_source_style(?string $val): array
    {
        $raw = trim((string)$val);
        if ($raw === '') {
            return [
                'label'  => '-',
                'icon'   => 'bi-dash',
                'bg'     => '#F8FAFC',
                'color'  => '#94A3B8',
                'border' => '#CBD5E1',
            ];
        }

        $low = strtolower($raw);
        if (strpos($low, 'instagram') !== false || strpos($low, 'ig') === 0) {
            return ['label' => $raw, 'icon' => 'bi-instagram', 'bg' => '#FDF2F8', 'color' => '#BE185D', 'border' => '#FBCFE8'];
        }
        if (strpos($low, 'facebook') !== false || strpos($low, 'fb') === 0) {
            return ['label' => $raw, 'icon' => 'bi-facebook', 'bg' => '#EFF6FF', 'color' => '#1D4ED8', 'border' => '#BFDBFE'];
        }
        if (strpos($low, 'tiktok') !== false) {
            return ['label' => $raw, 'icon' => 'bi-tiktok', 'bg' => '#F1F5F9', 'color' => '#0F172A', 'border' => '#CBD5E1'];
        }
        if (strpos($low, 'youtube') !== false || strpos($low, 'yt') === 0) {
            return ['label' => $raw, 'icon' => 'bi-youtube', 'bg' => '#FEF2F2', 'color' => '#DC2626', 'border' => '#FECACA'];
        }
        if (strpos($low, 'whatsapp') !== false || strpos($low, 'wa') === 0) {
            return ['label' => $raw, 'icon' => 'bi-whatsapp', 'bg' => '#ECFDF5', 'color' => '#047857', 'border' => '#A7F3D0'];
        }
        if (strpos($low, 'linkedin') !== false) {
            return ['label' => $raw, 'icon' => 'bi-linkedin', 'bg' => '#F0F9FF', 'color' => '#0369A1', 'border' => '#BAE6FD'];
        }
        if (strpos($low, 'event') !== false || strpos($low, 'pameran') !== false || strpos($low, 'expo') !== false || strpos($low, 'exhibitor') !== false) {
            return ['label' => $raw, 'icon' => 'bi-calendar-event-fill', 'bg' => '#F5F3FF', 'color' => '#6D28D9', 'border' => '#DDD6FE'];
        }
        if (strpos($low, 'maps') !== false || strpos($low, 'gmaps') !== false) {
            return ['label' => $raw, 'icon' => 'bi-geo-alt-fill', 'bg' => '#F0FDFA', 'color' => '#0F766E', 'border' => '#99F6E4'];
        }
        if (strpos($low, 'web') !== false || strpos($low, 'google') !== false || strpos($low, 'ads') !== false) {
            return ['label' => $raw, 'icon' => 'bi-globe2', 'bg' => '#ECFEFF', 'color' => '#0E7490', 'border' => '#A5F3FC'];
        }
        if (strpos($low, 'market') !== false || strpos($low, 'tokopedia') !== false || strpos($low, 'shopee') !== false) {
            return ['label' => $raw, 'icon' => 'bi-bag-fill', 'bg' => '#FFFBEB', 'color' => '#B45309', 'border' => '#FDE68A'];
        }
        if (strpos($low, 'canvas') !== false || strpos($low, 'sales') !== false) {
            return ['label' => $raw, 'icon' => 'bi-briefcase-fill', 'bg' => '#EEF2FF', 'color' => '#4338CA', 'border' => '#C7D2FE'];
        }
        if (strpos($low, 'referral') !== false || strpos($low, 'rekomendasi') !== false) {
            return ['label' => $raw, 'icon' => 'bi-people-fill', 'bg' => '#ECFDF5', 'color' => '#059669', 'border' => '#A7F3D0'];
        }

        return [
            'label'  => $raw,
            'icon'   => 'bi-tag-fill',
            'bg'     => '#F1F5F9',
            'color'  => '#334155',
            'border' => '#CBD5E1',
        ];
    }
}
?>
