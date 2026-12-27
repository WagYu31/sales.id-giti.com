<?php
include_once __DIR__ . "/conn.php";
include_once __DIR__ . "/session.php";
include_once __DIR__ . "/get-user-data.php";

$pageNow = "Live Tracking GPS Sales";
$todayStr = date("Y-m-d");
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <?php include "head.php"; ?>
  <style>
    .lt-shell {
        display: flex;
        height: calc(100vh - 96px);
        min-height: 560px;
        background: #FFFFFF;
        border: 1px solid #CBD5E1;
        border-radius: 8px;
        overflow: hidden;
        position: relative;
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.06);
    }
    /* Left Drawer */
    .lt-drawer {
        width: 405px;
        min-width: 340px;
        max-width: 430px;
        background: #FFFFFF;
        border-right: 1px solid #CBD5E1;
        display: flex;
        flex-direction: column;
        height: 100%;
        z-index: 5;
    }
    .lt-drawer-head {
        padding: 12px 14px 10px;
        background: #FFFFFF;
        border-bottom: 1px solid #CBD5E1;
        border-left: 4px solid #C62828;
    }
    .lt-head-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 8px;
    }
    .lt-head-title {
        font-size: 14.5px;
        font-weight: 800;
        color: #0F172A;
        display: flex;
        align-items: center;
        gap: 7px;
        margin: 0;
    }
    .lt-live-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 10.5px;
        font-weight: 700;
        color: #047857;
        background: #ECFDF5;
        border: 1px solid #A7F3D0;
        padding: 2px 8px;
        border-radius: 4px;
        white-space: nowrap;
    }
    .lt-live-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #10B981;
        animation: ltPulse 1.6s infinite;
    }
    @keyframes ltPulse {
        0%, 100% { opacity: 0.45; transform: scale(0.9); }
        50% { opacity: 1; transform: scale(1.15); }
    }
    @keyframes ltHalo {
        0% { transform: scale(0.95); opacity: 0.7; }
        70% { transform: scale(1.55); opacity: 0; }
        100% { transform: scale(1.55); opacity: 0; }
    }
    .lt-date-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 9px;
        padding: 5px 9px;
        background: #F8FAFC;
        border: 1px solid #E2E8F0;
        border-radius: 5px;
    }
    .lt-date-label {
        font-size: 11px;
        font-weight: 700;
        color: #475569;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .lt-date-input {
        border: 1px solid #CBD5E1;
        border-radius: 4px;
        padding: 2px 7px;
        font-size: 11.5px;
        font-weight: 700;
        color: #0F172A;
        background: #FFFFFF;
        cursor: pointer;
    }

    /* Mode Tabs */
    .lt-tabs {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 5px;
        background: #F1F5F9;
        padding: 3px;
        border-radius: 6px;
        border: 1px solid #E2E8F0;
    }
    .lt-tab-btn {
        border: none;
        background: transparent;
        color: #475569;
        font-size: 11.5px;
        font-weight: 700;
        padding: 6px 8px;
        border-radius: 4px;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        transition: all 0.15s ease;
    }
    .lt-tab-btn:hover { color: #0F172A; }
    .lt-tab-btn[aria-selected="true"] {
        background: #1B2738;
        color: #FFFFFF;
        box-shadow: 0 1px 4px rgba(15, 23, 42, 0.2);
    }
    .lt-tab-cnt {
        font-size: 10px;
        font-weight: 800;
        padding: 1px 6px;
        border-radius: 999px;
        background: rgba(15, 23, 42, 0.1);
        color: inherit;
    }
    .lt-tab-btn[aria-selected="true"] .lt-tab-cnt {
        background: rgba(255, 255, 255, 0.22);
        color: #FFFFFF;
    }

    /* Filter sub-pane */
    .lt-filter-pane {
        padding: 9px 12px;
        background: #F8FAFC;
        border-bottom: 1px solid #E2E8F0;
        display: flex;
        flex-direction: column;
        gap: 7px;
    }
    .lt-cat-row {
        display: flex;
        flex-wrap: wrap;
        gap: 5px;
    }
    .lt-cat-pill {
        border: 1px solid #CBD5E1;
        background: #FFFFFF;
        color: #334155;
        font-size: 10.5px;
        font-weight: 700;
        padding: 3px 8px;
        border-radius: 999px;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 4px;
        transition: all 0.15s;
    }
    .lt-cat-pill .dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        flex-shrink: 0;
    }
    .lt-cat-pill[aria-pressed="true"].cat-today    { background: #FEF2F2; border-color: #FCA5A5; color: #B91C1C; }
    .lt-cat-pill[aria-pressed="true"].cat-upcoming { background: #EFF6FF; border-color: #93C5FD; color: #1D4ED8; }
    .lt-cat-pill[aria-pressed="true"].cat-waiting  { background: #F5F3FF; border-color: #C4B5FD; color: #6D28D9; }
    .lt-cat-pill[aria-pressed="true"].cat-overdue  { background: #FFF7ED; border-color: #FDBA74; color: #C2410C; }
    .lt-cat-pill[aria-pressed="false"] {
        background: #F1F5F9;
        color: #94A3B8;
        border-style: dashed;
        text-decoration: line-through;
    }

    .lt-filter-inputs {
        display: grid;
        grid-template-columns: 1fr 130px;
        gap: 6px;
    }
    .lt-search-box {
        position: relative;
    }
    .lt-search-box input {
        width: 100%;
        height: 32px;
        padding: 0 10px 0 28px;
        border: 1px solid #CBD5E1;
        border-radius: 4px;
        font-size: 12px;
        color: #0F172A;
        background: #FFFFFF;
    }
    .lt-search-box input:focus, .lt-select:focus {
        outline: none;
        border-color: #2563EB;
    }
    .lt-search-box i {
        position: absolute;
        left: 9px;
        top: 50%;
        transform: translateY(-50%);
        color: #64748B;
        font-size: 12px;
    }
    .lt-select {
        height: 32px;
        border: 1px solid #CBD5E1;
        border-radius: 4px;
        font-size: 11.5px;
        font-weight: 600;
        color: #0F172A;
        background: #FFFFFF;
        padding: 0 6px;
        width: 100%;
    }

    .lt-kpi-strip {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 5px;
    }
    .lt-kpi-btn {
        border: 1px solid #CBD5E1;
        background: #FFFFFF;
        border-radius: 4px;
        padding: 4px 5px;
        text-align: center;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .lt-kpi-btn:hover { background: #EBF5FF; border-color: #93C5FD; }
    .lt-kpi-btn.active { background: #1B2738; border-color: #1B2738; color: #FFFFFF; }
    .lt-kpi-btn.active .lt-kpi-lbl { color: #CBD5E1; }
    .lt-kpi-btn.active .lt-kpi-val { color: #FFFFFF; }
    .lt-kpi-val { font-size: 14px; font-weight: 800; color: #0F172A; line-height: 1.1; font-family: ui-monospace, SFMono-Regular, monospace; }
    .lt-kpi-lbl { font-size: 9px; font-weight: 700; color: #64748B; text-transform: uppercase; letter-spacing: 0.03em; margin-top: 2px; }

    /* Cards List */
    .lt-list {
        flex: 1;
        overflow-y: auto;
        padding: 8px;
        background: #F1F5F9;
    }
    .lt-card {
        background: #FFFFFF;
        border: 1px solid #CBD5E1;
        border-radius: 6px;
        padding: 10px 11px;
        margin-bottom: 8px;
        cursor: pointer;
        transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
    }
    .lt-card:hover { background: #F8FAFC; border-color: #60A5FA; }
    .lt-card.selected {
        background: #EFF6FF;
        border-color: #2563EB;
        border-left: 4px solid #2563EB;
        box-shadow: 0 3px 10px rgba(37, 99, 235, 0.12);
    }
    .lt-card-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 6px;
    }
    .lt-sales-name {
        font-size: 13px;
        font-weight: 700;
        color: #0F172A;
        display: flex;
        align-items: center;
        gap: 7px;
        min-width: 0;
    }
    .lt-avatar {
        width: 28px;
        height: 28px;
        border-radius: 5px;
        background: #1B2738;
        color: #FFFFFF;
        font-size: 11px;
        font-weight: 800;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .lt-badge {
        font-size: 9.5px;
        font-weight: 800;
        padding: 2px 6px;
        border-radius: 3px;
        white-space: nowrap;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }
    .lt-badge.online, .lt-badge.moving, .lt-badge.selesai { background: #ECFDF5; color: #047857; border: 1px solid #A7F3D0; }
    .lt-badge.idle, .lt-badge.berjalan { background: #FFFBEB; color: #B45309; border: 1px solid #FDE68A; }
    .lt-badge.gps_off, .lt-badge.mock, .lt-badge.today { background: #FEF2F2; color: #B91C1C; border: 1px solid #FECACA; }
    .lt-badge.upcoming { background: #EFF6FF; color: #1D4ED8; border: 1px solid #BFDBFE; }
    .lt-badge.waiting { background: #F5F3FF; color: #6D28D9; border: 1px solid #DDD6FE; }
    .lt-badge.overdue { background: #FFF7ED; color: #C2410C; border: 1px solid #FDBA74; }
    .lt-badge.offline { background: #F1F5F9; color: #475569; border: 1px solid #CBD5E1; }

    /* Customer Card Specific */
    .lt-cust-title {
        font-size: 13.5px;
        font-weight: 800;
        color: #0F172A;
        margin: 5px 0 3px;
        line-height: 1.25;
    }
    .lt-cust-addr {
        font-size: 11px;
        color: #475569;
        display: flex;
        align-items: flex-start;
        gap: 5px;
        line-height: 1.35;
        margin-bottom: 6px;
    }
    .lt-zone-tag {
        display: inline-flex;
        align-items: center;
        gap: 3px;
        font-size: 9.5px;
        font-weight: 700;
        padding: 1.5px 6px;
        border-radius: 999px;
    }
    .lt-keg-note {
        font-size: 11px;
        color: #334155;
        background: #F8FAFC;
        border-left: 2.5px solid #94A3B8;
        padding: 4px 7px;
        border-radius: 0 4px 4px 0;
        margin-bottom: 6px;
        font-style: italic;
    }
    .lt-sales-mini-box {
        background: #F8FAFC;
        border: 1px solid #E2E8F0;
        border-radius: 5px;
        padding: 6px 8px;
        margin-top: 5px;
        display: flex;
        flex-direction: column;
        gap: 5px;
    }
    .lt-sales-mini-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 6px;
        font-size: 11px;
    }
    .lt-sales-mini-btn {
        border: none;
        background: transparent;
        padding: 0;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-weight: 700;
        color: #0F172A;
        cursor: pointer;
        text-align: left;
    }
    .lt-sales-mini-btn:hover { color: #2563EB; text-decoration: underline; }
    .lt-status-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        flex-shrink: 0;
    }
    .lt-dist-pill {
        font-size: 10px;
        font-weight: 800;
        padding: 1.5px 6px;
        border-radius: 999px;
        background: #DBEAFE;
        color: #1E40AF;
        white-space: nowrap;
    }
    .lt-dist-pill.near {
        background: #D1FAE5;
        color: #065F46;
    }

    .lt-meta-row {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 6px;
        font-size: 11px;
        color: #475569;
    }
    .lt-meta-chip {
        display: inline-flex;
        align-items: center;
        gap: 3px;
        font-weight: 600;
    }
    .lt-card-actions {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 5px;
        margin-top: 8px;
        padding-top: 7px;
        border-top: 1px solid #E2E8F0;
    }
    .lt-visit-pill {
        font-size: 10.5px;
        font-weight: 700;
        color: #1D4ED8;
        background: #EFF6FF;
        border: 1px solid #BFDBFE;
        padding: 2px 7px;
        border-radius: 3px;
    }
    .lt-btn-sm {
        font-size: 11px;
        font-weight: 700;
        padding: 4px 8px;
        border-radius: 4px;
        border: 1px solid #CBD5E1;
        background: #FFFFFF;
        color: #1E293B;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 4px;
        text-decoration: none;
    }
    .lt-btn-sm:hover { background: #1B2738; color: #FFFFFF; border-color: #1B2738; }
    .lt-btn-sm.primary { background: #1D4ED8; border-color: #1D4ED8; color: #FFFFFF; }
    .lt-btn-sm.primary:hover { background: #1E40AF; }
    .lt-btn-sm.wa { background: #ECFDF5; border-color: #A7F3D0; color: #047857; }
    .lt-btn-sm.wa:hover { background: #059669; color: #FFFFFF; border-color: #059669; }

    .lt-store-chip {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        font-size: 10.5px;
        font-weight: 600;
        background: #F8FAFC;
        border: 1px solid #CBD5E1;
        color: #1E293B;
        padding: 2px 7px;
        border-radius: 4px;
        cursor: pointer;
    }
    .lt-store-chip:hover { background: #EFF6FF; border-color: #2563EB; color: #1D4ED8; }

    /* Right Map Canvas */
    .lt-map-wrap {
        flex: 1;
        position: relative;
        height: 100%;
        min-width: 0;
    }
    #salesTrackingMap {
        width: 100%;
        height: 100%;
        z-index: 1;
    }
    #salesTrackingMap.hide-map-labels .lt-pin-label,
    #salesTrackingMap.hide-map-labels .lt-moto-tag,
    #salesTrackingMap.hide-map-labels .lt-cust-pin-label {
        display: none !important;
    }

    .lt-map-top-bar {
        position: absolute;
        top: 12px;
        left: 52px;
        right: 12px;
        z-index: 500;
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 8px;
        pointer-events: none;
        flex-wrap: wrap;
    }
    .lt-stats-pill {
        pointer-events: auto;
        display: inline-flex;
        align-items: center;
        gap: 2px;
        background: rgba(15, 23, 42, 0.92);
        color: #FFFFFF;
        padding: 4px 6px;
        border-radius: 6px;
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.25);
        font-size: 11px;
        font-weight: 700;
    }
    .lt-stat-chip {
        border: none;
        background: transparent;
        color: #FFFFFF;
        font-size: 11px;
        font-weight: 700;
        padding: 3px 8px;
        border-radius: 4px;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        white-space: nowrap;
    }
    .lt-stat-chip:hover { background: rgba(255, 255, 255, 0.14); }
    .lt-stat-div { width: 1px; height: 14px; background: rgba(255, 255, 255, 0.2); }

    .lt-map-toolbar {
        pointer-events: auto;
        display: flex;
        align-items: center;
        gap: 5px;
        flex-wrap: wrap;
    }
    .lt-map-btn {
        background: #FFFFFF;
        border: 1px solid #CBD5E1;
        color: #0F172A;
        font-size: 11px;
        font-weight: 700;
        padding: 6px 10px;
        border-radius: 5px;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.14);
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .lt-map-btn:hover { background: #F1F5F9; }
    .lt-map-btn.active { background: #1B2738; color: #FFFFFF; border-color: #1B2738; }

    /* Focus Route Banner */
    .lt-focus-banner {
        position: absolute;
        top: 58px;
        left: 50%;
        transform: translateX(-50%);
        z-index: 500;
        background: rgba(255, 255, 255, 0.97);
        border: 1.5px solid #2563EB;
        border-radius: 8px;
        padding: 7px 12px;
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.18);
        display: none;
        align-items: center;
        gap: 10px;
        max-width: calc(100% - 36px);
        font-size: 12px;
        color: #0F172A;
    }
    .lt-focus-banner.show { display: inline-flex; }
    .lt-eta-pill {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        background: #EFF6FF;
        color: #1D4ED8;
        border: 1px solid #BFDBFE;
        padding: 2px 8px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 800;
        white-space: nowrap;
    }

    /* Legend */
    .lt-legend {
        position: absolute;
        bottom: 14px;
        left: 14px;
        z-index: 450;
        background: rgba(255, 255, 255, 0.95);
        border: 1px solid #CBD5E1;
        border-radius: 6px;
        padding: 6px 10px;
        box-shadow: 0 3px 10px rgba(15, 23, 42, 0.12);
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        font-size: 10.5px;
        font-weight: 700;
        color: #334155;
        max-width: calc(100% - 70px);
    }
    .lt-legend.hidden { display: none; }
    .lt-legend-item {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        white-space: nowrap;
    }
    .lt-legend-dot {
        width: 9px;
        height: 9px;
        border-radius: 50%;
        display: inline-block;
    }
    .lt-legend-sq {
        width: 9px;
        height: 9px;
        border-radius: 2px;
        display: inline-block;
    }

    /* Floating Trail Panel */
    .lt-trail-bar {
        position: absolute;
        bottom: 14px;
        left: 14px;
        right: 14px;
        z-index: 500;
        background: rgba(255, 255, 255, 0.97);
        border: 1px solid #CBD5E1;
        border-left: 4px solid #2563EB;
        border-radius: 6px;
        padding: 10px 14px;
        box-shadow: 0 6px 20px rgba(15, 23, 42, 0.16);
        display: none;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
    }
    .lt-trail-bar.show { display: flex; }

    /* Next-Gen 3D Sales Motorcycle Marker (Better than Gojek) */
    @keyframes ltSonarRing {
        0%   { transform: translate(-50%, -50%) scale(0.52); opacity: 0.78; }
        75%  { transform: translate(-50%, -50%) scale(1.42); opacity: 0; }
        100% { transform: translate(-50%, -50%) scale(1.42); opacity: 0; }
    }
    @keyframes ltMotoRide {
        0%, 100% { transform: translateY(0px) scale(1); }
        50%      { transform: translateY(-1px) scale(1.015); }
    }
    .lt-moto-wrap {
        position: relative;
        width: 68px;
        height: 68px;
        display: flex;
        align-items: center;
        justify-content: center;
        pointer-events: auto;
    }
    .lt-moto-sonar {
        position: absolute;
        top: 50%;
        left: 50%;
        width: 54px;
        height: 54px;
        border-radius: 50%;
        border: 2.5px solid var(--moto-accent, #10B981);
        background: radial-gradient(circle, var(--moto-glow, rgba(16, 185, 129, 0.24)) 0%, transparent 70%);
        pointer-events: none;
        animation: ltSonarRing 2.1s cubic-bezier(0.2, 0.7, 0.3, 1) infinite;
    }
    .lt-moto-sonar.sonar-2 {
        animation-delay: 0.95s;
    }
    .lt-moto-wrap.state-offline .lt-moto-sonar,
    .lt-moto-wrap.state-idle .lt-moto-sonar.sonar-2 {
        display: none;
    }
    .lt-moto-wrap.state-alert .lt-moto-sonar {
        animation-duration: 1.15s;
    }
    .lt-moto-base-glow {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        width: 34px;
        height: 34px;
        border-radius: 50%;
        background: radial-gradient(circle, var(--moto-glow, rgba(16, 185, 129, 0.32)) 0%, transparent 72%);
        pointer-events: none;
    }
    .lt-moto-rotator {
        position: relative;
        width: 60px;
        height: 60px;
        display: flex;
        align-items: center;
        justify-content: center;
        will-change: transform;
        transition: transform 0.72s cubic-bezier(0.22, 1, 0.36, 1);
    }
    /* Realistic LED Headlight Cone projecting forward (North = top) */
    .lt-moto-beam {
        position: absolute;
        top: -20px;
        left: 50%;
        transform: translateX(-50%);
        width: 44px;
        height: 34px;
        pointer-events: none;
        background: conic-gradient(
            from 154deg at 50% 100%,
            rgba(255, 251, 235, 0) 0deg,
            rgba(254, 249, 195, 0.42) 14deg,
            rgba(255, 255, 255, 0.62) 26deg,
            rgba(186, 230, 253, 0.42) 38deg,
            rgba(255, 251, 235, 0) 52deg
        );
        filter: blur(2.5px);
        opacity: 0.92;
        transition: opacity 0.25s ease;
    }
    .lt-moto-wrap.state-offline .lt-moto-beam,
    .lt-moto-wrap.state-alert .lt-moto-beam {
        opacity: 0;
    }
    .lt-moto-sprite {
        width: 58px;
        height: 58px;
        object-fit: contain;
        user-select: none;
        -webkit-user-drag: none;
        filter:
            drop-shadow(0 7px 6px rgba(15, 23, 42, 0.44))
            drop-shadow(0 2px 2px rgba(15, 23, 42, 0.28));
        transition: filter 0.25s ease, opacity 0.25s ease, transform 0.2s ease;
    }
    .lt-moto-wrap:hover .lt-moto-sprite {
        transform: scale(1.08);
    }
    .lt-moto-wrap.state-moving .lt-moto-sprite {
        animation: ltMotoRide 0.65s ease-in-out infinite;
    }
    .lt-moto-wrap.state-offline .lt-moto-sprite {
        filter: grayscale(0.78) brightness(0.94) drop-shadow(0 4px 4px rgba(15, 23, 42, 0.30));
        opacity: 0.80;
    }
    .lt-moto-alert-ico {
        position: absolute;
        top: 6px;
        right: 6px;
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background: #DC2626;
        color: #FFFFFF;
        border: 2px solid #FFFFFF;
        font-size: 10px;
        font-weight: 900;
        display: none;
        align-items: center;
        justify-content: center;
        box-shadow: 0 2px 6px rgba(220, 38, 38, 0.55);
        z-index: 4;
    }
    .lt-moto-wrap.state-alert .lt-moto-alert-ico {
        display: flex;
    }
    /* Horizontal Frosted Glass Telemetry Tag (never rotates) */
    .lt-moto-tag {
        position: absolute;
        top: 61px;
        left: 50%;
        transform: translateX(-50%);
        background: rgba(15, 23, 42, 0.90);
        backdrop-filter: blur(6px);
        -webkit-backdrop-filter: blur(6px);
        color: #FFFFFF;
        border: 1px solid rgba(255, 255, 255, 0.20);
        font-size: 10.5px;
        font-weight: 700;
        padding: 2.5px 8px;
        border-radius: 999px;
        white-space: nowrap;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.34);
        pointer-events: auto;
    }
    .lt-moto-tag-dot {
        width: 6.5px;
        height: 6.5px;
        border-radius: 50%;
        flex-shrink: 0;
        box-shadow: 0 0 0 2px rgba(255, 255, 255, 0.2);
    }
    .lt-moto-tag-meta {
        font-size: 9.5px;
        font-weight: 800;
        padding: 0.5px 5px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.14);
        color: #E2E8F0;
    }
    .lt-moto-tag-meta.speed {
        background: rgba(37, 99, 235, 0.85);
        color: #FFFFFF;
    }
    .lt-moto-tag-meta.alert {
        background: rgba(220, 38, 38, 0.90);
        color: #FFFFFF;
    }
    .lt-moto-tag-meta.lowbat {
        background: rgba(239, 68, 68, 0.85);
        color: #FFFFFF;
    }

    /* Custom 3D Glossy Customer Store Pin */
    .lt-cust-pin-wrap {
        position: relative;
        width: 36px;
        height: 40px;
        display: flex;
        align-items: flex-start;
        justify-content: center;
    }
    .lt-pin-halo {
        position: absolute;
        top: -3px;
        left: 0;
        width: 36px;
        height: 36px;
        border-radius: 11px;
        border: 3px solid currentColor;
        animation: ltHalo 1.9s infinite;
        pointer-events: none;
    }
    .lt-cust-pin-core {
        position: relative;
        width: 30px;
        height: 30px;
        border-radius: 9px;
        border: 2px solid #FFFFFF;
        color: #FFFFFF;
        font-size: 13px;
        display: flex;
        align-items: center;
        justify-content: center;
        background-image: linear-gradient(180deg, rgba(255,255,255,0.28) 0%, rgba(255,255,255,0) 52%, rgba(0,0,0,0.16) 100%);
        box-shadow: 0 5px 11px rgba(15, 23, 42, 0.36), inset 0 1px 0 rgba(255,255,255,0.45);
        transition: transform 0.18s ease, box-shadow 0.18s ease;
    }
    .lt-cust-pin-core::after {
        content: '';
        position: absolute;
        bottom: -7px;
        left: 50%;
        transform: translateX(-50%);
        width: 0;
        height: 0;
        border-left: 6px solid transparent;
        border-right: 6px solid transparent;
        border-top: 7px solid #FFFFFF;
        filter: drop-shadow(0 2px 2px rgba(15, 23, 42, 0.28));
    }
    .lt-cust-pin-core.selected-ring {
        box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.38), 0 6px 14px rgba(15, 23, 42, 0.42);
        transform: scale(1.14) translateY(-2px);
    }
    .lt-cust-pin-label {
        position: absolute;
        top: 38px;
        left: 50%;
        transform: translateX(-50%);
        background: rgba(255, 255, 255, 0.96);
        color: #0F172A;
        border: 1px solid #CBD5E1;
        font-size: 10px;
        font-weight: 700;
        padding: 1.5px 7px;
        border-radius: 4px;
        white-space: nowrap;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.18);
    }
    @media (prefers-reduced-motion: reduce) {
        .lt-moto-sonar, .lt-moto-wrap.state-moving .lt-moto-sprite { animation: none !important; }
        .lt-moto-rotator { transition: none !important; }
    }

    @media (max-width: 991.98px) {
        .lt-shell { flex-direction: column-reverse; height: auto; }
        .lt-drawer { width: 100%; max-width: 100%; height: 430px; border-right: none; border-top: 1px solid #CBD5E1; }
        .lt-map-wrap { height: 440px; }
        .lt-map-top-bar { left: 10px; right: 10px; }
        .lt-stats-pill { display: none; }
    }
  </style>
</head>
<body class="g-sidenav-show bg-gray-100">
  <?php include "cek-menu.php"; ?>
  <main class="main-content position-relative border-radius-lg">
    <?php include "nav-top.php"; ?>

    <div class="container-fluid py-2">
      <div class="lt-shell">
        <!-- LEFT DRAWER -->
        <aside class="lt-drawer">
          <div class="lt-drawer-head">
            <div class="lt-head-top">
              <h5 class="lt-head-title">
                <i class="bi bi-broadcast-pin text-danger"></i>
                <span>Live Tracking GPS Sales</span>
              </h5>
              <span class="lt-live-pill" id="ltServerClock">
                <span class="lt-live-dot"></span>
                <span id="ltClockText">Live</span>
              </span>
            </div>

            <div class="lt-date-row">
              <label for="ltDatePicker" class="lt-date-label">
                <i class="bi bi-calendar3 text-primary"></i>
                <span>Tanggal Jadwal</span>
              </label>
              <input type="date" id="ltDatePicker" class="lt-date-input" value="<?php echo htmlspecialchars($todayStr); ?>" onchange="onDateChanged()">
            </div>

            <div class="lt-tabs" role="tablist" aria-label="Mode daftar live tracking">
              <button type="button" class="lt-tab-btn" id="tabBtnCustomer" role="tab" aria-selected="true" onclick="switchDrawerTab('customer')">
                <i class="bi bi-shop-window"></i>
                <span>Jadwal Customer</span>
                <span class="lt-tab-cnt" id="tabCntCustomer">0</span>
              </button>
              <button type="button" class="lt-tab-btn" id="tabBtnSales" role="tab" aria-selected="false" onclick="switchDrawerTab('sales')">
                <i class="bi bi-person-badge"></i>
                <span>Tim Sales</span>
                <span class="lt-tab-cnt" id="tabCntSales">0</span>
              </button>
            </div>
          </div>

          <!-- FILTER PANE: CUSTOMER TAB -->
          <div class="lt-filter-pane" id="paneCustomerFilter">
            <div class="lt-cat-row" role="group" aria-label="Filter kategori jadwal di peta">
              <button type="button" class="lt-cat-pill cat-today" id="pillCatToday" aria-pressed="true" onclick="toggleCat('today')">
                <span class="dot" style="background:#DC2626;"></span> Hari Ini (<span id="kCntToday">0</span>)
              </button>
              <button type="button" class="lt-cat-pill cat-upcoming" id="pillCatUpcoming" aria-pressed="true" onclick="toggleCat('upcoming')">
                <span class="dot" style="background:#2563EB;"></span> Akan Datang (<span id="kCntUpcoming">0</span>)
              </button>
              <button type="button" class="lt-cat-pill cat-waiting" id="pillCatWaiting" aria-pressed="true" onclick="toggleCat('waiting')">
                <span class="dot" style="background:#7C3AED;"></span> Waiting (<span id="kCntWaiting">0</span>)
              </button>
              <button type="button" class="lt-cat-pill cat-overdue" id="pillCatOverdue" aria-pressed="true" hidden onclick="toggleCat('overdue')">
                <span class="dot" style="background:#EA580C;"></span> Terlewat (<span id="kCntOverdue">0</span>)
              </button>
            </div>
            <div class="lt-filter-inputs">
              <div class="lt-search-box">
                <i class="bi bi-search"></i>
                <input type="text" id="ltCustSearch" placeholder="Cari toko, alamat, kode..." oninput="renderAllViews()">
              </div>
              <select id="ltSalesFilter" class="lt-select" onchange="renderAllViews()" aria-label="Filter berdasarkan sales">
                <option value="all">Semua Sales</option>
              </select>
            </div>
          </div>

          <!-- FILTER PANE: SALES TAB -->
          <div class="lt-filter-pane" id="paneSalesFilter" hidden>
            <div class="lt-kpi-strip">
              <button type="button" class="lt-kpi-btn active" data-filter="all" onclick="setStatusFilter('all', this)">
                <div class="lt-kpi-val" id="cntAll">0</div>
                <div class="lt-kpi-lbl">Semua</div>
              </button>
              <button type="button" class="lt-kpi-btn" data-filter="online" onclick="setStatusFilter('online', this)">
                <div class="lt-kpi-val text-success" id="cntOnline">0</div>
                <div class="lt-kpi-lbl">Online</div>
              </button>
              <button type="button" class="lt-kpi-btn" data-filter="alert" onclick="setStatusFilter('alert', this)">
                <div class="lt-kpi-val text-danger" id="cntAlert">0</div>
                <div class="lt-kpi-lbl">GPS Mati</div>
              </button>
              <button type="button" class="lt-kpi-btn" data-filter="offline" onclick="setStatusFilter('offline', this)">
                <div class="lt-kpi-val text-secondary" id="cntOffline">0</div>
                <div class="lt-kpi-lbl">Offline</div>
              </button>
            </div>
            <div class="lt-search-box">
              <i class="bi bi-search"></i>
              <input type="text" id="ltSearchInput" placeholder="Cari nama sales atau wilayah..." oninput="renderSalesList()">
            </div>
          </div>

          <!-- SCROLLABLE LIST -->
          <div class="lt-list" id="ltDrawerList">
            <div class="text-center text-muted py-4 small">Memuat posisi GPS sales &amp; jadwal customer...</div>
          </div>
        </aside>

        <!-- RIGHT MAP -->
        <section class="lt-map-wrap">
          <div id="salesTrackingMap"></div>

          <!-- TOP FLOATING BAR -->
          <div class="lt-map-top-bar">
            <div class="lt-stats-pill">
              <button type="button" class="lt-stat-chip" onclick="quickFocusCategory('today')" title="Tampilkan Jadwal Hari Ini">
                <i class="bi bi-shop text-danger"></i>
                <span id="topStatToday">0 Hari Ini</span>
              </button>
              <span class="lt-stat-div"></span>
              <button type="button" class="lt-stat-chip" onclick="quickFocusCategory('upcoming')" title="Tampilkan Jadwal Akan Datang">
                <i class="bi bi-calendar-event text-info"></i>
                <span id="topStatUpcoming">0 Akan Datang</span>
              </button>
              <span class="lt-stat-div"></span>
              <button type="button" class="lt-stat-chip" onclick="switchDrawerTab('sales')" title="Lihat Tim Sales Online">
                <i class="bi bi-broadcast-pin text-success"></i>
                <span id="topStatOnline">0 Sales Online</span>
              </button>
            </div>

            <div class="lt-map-toolbar">
              <button type="button" class="lt-map-btn active" id="btnToggleLabels" onclick="toggleMapLabels()" title="Tampilkan/Sembunyikan label nama di peta">
                <i class="bi bi-tag-fill"></i> Label
              </button>
              <button type="button" class="lt-map-btn" id="btnCycleMap" onclick="cycleMapLayer()">
                <i class="bi bi-layers-fill"></i> <span id="mapLayerLabel">Google Maps</span>
              </button>
              <button type="button" class="lt-map-btn" onclick="fitAllMarkers()">
                <i class="bi bi-fullscreen"></i> Semua Pin
              </button>
              <button type="button" class="lt-map-btn" onclick="fetchLiveLocations(true)">
                <i class="bi bi-arrow-clockwise"></i> Refresh
              </button>
            </div>
          </div>

          <!-- FOCUS ROUTE BANNER -->
          <div class="lt-focus-banner" id="ltFocusBanner">
            <div id="ltFocusText"></div>
            <button type="button" class="btn btn-sm btn-outline-secondary fw-bold py-0 px-2" style="font-size:11px;" onclick="clearKegiatanFocus()">
              <i class="bi bi-x-lg"></i> Semua
            </button>
          </div>

          <!-- LEGEND -->
          <div class="lt-legend" id="ltLegendCard">
            <span class="lt-legend-item">
              <img src="sales-motor-3d.png?v=2" alt="Motor Sales" style="width:16px; height:16px; object-fit:contain;">
              Motor Sales 3D
            </span>
            <span class="lt-legend-item"><span class="lt-legend-dot" style="background:#10B981;"></span> Online</span>
            <span class="lt-legend-item"><span class="lt-legend-dot" style="background:#2563EB;"></span> Bergerak</span>
            <span class="lt-legend-item"><span class="lt-legend-sq" style="background:#DC2626;"></span> Toko Hari Ini</span>
            <span class="lt-legend-item"><span class="lt-legend-sq" style="background:#D97706;"></span> Sedang Visit</span>
            <span class="lt-legend-item"><span class="lt-legend-sq" style="background:#059669;"></span> Selesai</span>
            <span class="lt-legend-item"><span class="lt-legend-sq" style="background:#2563EB;"></span> Akan Datang</span>
            <span class="lt-legend-item"><span class="lt-legend-sq" style="background:#7C3AED;"></span> Waiting</span>
          </div>

          <!-- FLOATING DAILY TRAIL PANEL -->
          <div class="lt-trail-bar" id="ltTrailBar">
            <div>
              <div class="fw-bold text-dark" style="font-size: 13px;">
                <i class="bi bi-signpost-split-fill text-primary me-1"></i>
                Jejak Rute: <span id="ltTrailSalesName">-</span>
              </div>
              <div class="text-muted" style="font-size: 11.5px;" id="ltTrailStats">Memuat rute...</div>
            </div>
            <div class="d-flex align-items-center gap-2">
              <input type="date" id="ltTrailDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($todayStr); ?>" style="width: 145px;" onchange="reloadActiveTrail()">
              <button type="button" class="btn btn-sm btn-outline-danger fw-bold" onclick="closeTrail()">
                <i class="bi bi-x-lg"></i> Tutup Rute
              </button>
            </div>
          </div>
        </section>
      </div>
    </div>
  </main>

  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
  <script>
    const map = L.map('salesTrackingMap', { zoomControl: true }).setView([-6.2088, 106.8456], 11);

    const tilePresets = [
        {
            name: 'Google Maps',
            url: 'https://{s}.google.com/vt/lyrs=m&hl=id&x={x}&y={y}&z={z}',
            subdomains: ['mt0', 'mt1', 'mt2', 'mt3'],
            attr: 'Map data &copy; Google'
        },
        {
            name: 'Jalan OSM',
            url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
            subdomains: ['a', 'b', 'c'],
            attr: '&copy; OpenStreetMap'
        },
        {
            name: 'Satelit',
            url: 'https://{s}.google.com/vt/lyrs=y&hl=id&x={x}&y={y}&z={z}',
            subdomains: ['mt0', 'mt1', 'mt2', 'mt3'],
            attr: 'Imagery &copy; Google'
        }
    ];
    let currentTileIdx = 0;
    let activeTileLayer = L.tileLayer(tilePresets[0].url, {
        subdomains: tilePresets[0].subdomains,
        maxZoom: 20,
        attribution: tilePresets[0].attr
    }).addTo(map);

    function cycleMapLayer() {
        currentTileIdx = (currentTileIdx + 1) % tilePresets.length;
        map.removeLayer(activeTileLayer);
        activeTileLayer = L.tileLayer(tilePresets[currentTileIdx].url, {
            subdomains: tilePresets[currentTileIdx].subdomains,
            maxZoom: 20,
            attribution: tilePresets[currentTileIdx].attr
        }).addTo(map);
        document.getElementById('mapLayerLabel').textContent = tilePresets[currentTileIdx].name;
    }

    let allSales = [];
    let allKegiatan = [];
    let activeTab = 'customer'; // 'customer' | 'sales'
    let activeSalesStatusFilter = 'all';
    const visibleCats = { today: true, upcoming: true, waiting: true, overdue: true };
    let selectedSalesId = null;
    let selectedTrackKey = null;
    let activeTrailSalesId = null;
    let showLabels = true;
    let initialFitDone = false;

    let salesMarkers = {};
    let customerMarkers = {};
    let routeLines = {};
    let geofenceCircle = null;
    const osrmCache = {};
    const osrmAbortMap = {};
    const salesHeadingState = {}; // { [salesId]: { cumDeg, lastLat, lastLon, routeDeg } }
    const prefersReducedMotion = Boolean(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    const MOTO_SPRITE_URL = 'sales-motor-3d.png?v=2';
    let trailLayerGroup = L.layerGroup().addTo(map);

    function calcBearingDeg(lat1, lon1, lat2, lon2) {
        const toRad = d => d * Math.PI / 180;
        const toDeg = r => r * 180 / Math.PI;
        const y = Math.sin(toRad(lon2 - lon1)) * Math.cos(toRad(lat2));
        const x = Math.cos(toRad(lat1)) * Math.sin(toRad(lat2))
                - Math.sin(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.cos(toRad(lon2 - lon1));
        return (toDeg(Math.atan2(y, x)) + 360) % 360;
    }

    function applyShortestRotation(salesId, targetDeg) {
        const st = salesHeadingState[salesId] || { cumDeg: targetDeg, lastLat: null, lastLon: null, routeDeg: null };
        const normTarget = ((targetDeg % 360) + 360) % 360;
        const curNorm = ((st.cumDeg % 360) + 360) % 360;
        const delta = ((normTarget - curNorm + 540) % 360) - 180;
        st.cumDeg = st.cumDeg + delta;
        salesHeadingState[salesId] = st;
        return st.cumDeg;
    }

    function resolveSalesHeading(s) {
        const st = salesHeadingState[s.id] || { cumDeg: 28, lastLat: null, lastLon: null, routeDeg: null };
        let targetDeg = null;

        // 1. Jika sales benar-benar berpindah >= 6 meter dari koordinat sebelumnya, hitung arah gerak asli
        if (st.lastLat !== null && st.lastLon !== null && s.lat !== null && s.lon !== null) {
            const movedM = map.distance([st.lastLat, st.lastLon], [s.lat, s.lon]);
            if (movedM >= 6 && movedM <= 5000) {
                targetDeg = calcBearingDeg(st.lastLat, st.lastLon, s.lat, s.lon);
            }
        }
        // 2. Jika ada heading GPS real saat melaju
        if (targetDeg === null && s.heading && Number(s.heading) > 0 && Number(s.speed || 0) >= 2) {
            targetDeg = Number(s.heading);
        }
        // 3. Jika sedang fokus/punya arah segmen jalan OSRM aktif
        if (targetDeg === null && st.routeDeg !== null && st.routeDeg !== undefined) {
            targetDeg = st.routeDeg;
        }
        // 4. Jika punya jadwal toko hari ini belum selesai, arahkan hidung motor menghadap ke toko tujuan
        if (targetDeg === null && (s.scheduled_stores || []).length > 0) {
            const nextStore = s.scheduled_stores.find(x => x.status !== 'selesai') || s.scheduled_stores[0];
            if (nextStore) {
                const kegObj = allKegiatan.find(k => k.track_key === nextStore.track_key && k.has_coord);
                if (kegObj && map.distance([s.lat, s.lon], [kegObj.lat, kegObj.lon]) >= 15) {
                    targetDeg = calcBearingDeg(s.lat, s.lon, kegObj.lat, kegObj.lon);
                }
            }
        }

        if (s.lat !== null && s.lon !== null) {
            st.lastLat = s.lat;
            st.lastLon = s.lon;
            salesHeadingState[s.id] = st;
        }

        if (targetDeg !== null) {
            return applyShortestRotation(s.id, targetDeg);
        }
        salesHeadingState[s.id] = st;
        return st.cumDeg;
    }

    function nudgeMotorHeadingFromRoute(salesId, fromLat, fromLon, coords) {
        if (!coords || coords.length === 0) return;
        // Ambil titik jalan pertama yang berjarak minimal 12m dari posisi motor agar arah jalan presisi
        let aimPt = coords[0];
        for (let i = 0; i < Math.min(coords.length, 15); i++) {
            if (map.distance([fromLat, fromLon], coords[i]) >= 12) {
                aimPt = coords[i];
                break;
            }
        }
        const bearing = calcBearingDeg(fromLat, fromLon, aimPt[0], aimPt[1]);
        const st = salesHeadingState[salesId] || { cumDeg: bearing, lastLat: fromLat, lastLon: fromLon, routeDeg: bearing };
        st.routeDeg = bearing;
        salesHeadingState[salesId] = st;
        const cumDeg = applyShortestRotation(salesId, bearing);

        const sm = salesMarkers[salesId];
        if (sm) {
            const el = sm.getElement();
            const rot = el ? el.querySelector('.lt-moto-rotator') : null;
            if (rot) rot.style.transform = `rotate(${cumDeg.toFixed(1)}deg)`;
        }
    }

    function animateSalesMarkerTo(marker, toLat, toLon, durationMs = 1050) {
        if (!marker) return;
        const target = [toLat, toLon];
        const cur = marker.getLatLng();
        const distM = map.distance([cur.lat, cur.lng], target);
        if (distM < 3) return;

        if (marker._glideRaf) {
            cancelAnimationFrame(marker._glideRaf);
            marker._glideRaf = null;
        }
        if (prefersReducedMotion || distM > 2500) {
            marker.setLatLng(target);
            return;
        }
        const startLat = cur.lat;
        const startLon = cur.lng;
        const t0 = performance.now();
        const step = (now) => {
            const p = Math.min(1, (now - t0) / durationMs);
            const eased = 1 - Math.pow(1 - p, 3);
            marker.setLatLng([
                startLat + (toLat - startLat) * eased,
                startLon + (toLon - startLon) * eased
            ]);
            if (p < 1) {
                marker._glideRaf = requestAnimationFrame(step);
            } else {
                marker._glideRaf = null;
            }
        };
        marker._glideRaf = requestAnimationFrame(step);
    }

    function motorStateTheme(state) {
        switch (state) {
            case 'moving':  return { cls: 'state-moving',  accent: '#2563EB', glow: 'rgba(37, 99, 235, 0.34)' };
            case 'online':  return { cls: 'state-online',  accent: '#10B981', glow: 'rgba(16, 185, 129, 0.32)' };
            case 'idle':    return { cls: 'state-idle',    accent: '#D97706', glow: 'rgba(217, 119, 6, 0.28)' };
            case 'gps_off':
            case 'mock':    return { cls: 'state-alert',   accent: '#DC2626', glow: 'rgba(220, 38, 38, 0.36)' };
            default:        return { cls: 'state-offline', accent: '#64748B', glow: 'rgba(100, 116, 139, 0.20)' };
        }
    }

    function buildMotorTagInnerHtml(s, accent) {
        const firstName = escapeHtml(shortLabel(s.nama.split(' ')[0], 13));
        let metaHtml = '';
        if (s.state === 'gps_off' || s.state === 'mock') {
            metaHtml = `<span class="lt-moto-tag-meta alert">${s.state === 'mock' ? 'FAKE GPS' : 'GPS MATI'}</span>`;
        } else if (s.state === 'moving' && Number(s.speed || 0) >= 3) {
            metaHtml = `<span class="lt-moto-tag-meta speed">${s.speed} km/j</span>`;
        } else if (s.battery !== null) {
            metaHtml = `<span class="lt-moto-tag-meta ${s.battery <= 20 ? 'lowbat' : ''}">${s.battery}%</span>`;
        }
        return `<span class="lt-moto-tag-dot" style="background:${accent};"></span><span>${firstName}</span>${metaHtml}`;
    }

    function escapeHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    }

    function shortLabel(name, maxLen = 17) {
        const str = String(name || '').trim();
        return str.length > maxLen ? str.slice(0, maxLen - 1) + '…' : str;
    }

    function getInitials(name) {
        const parts = (name || 'S').trim().split(/\s+/);
        return ((parts[0]?.[0] || '') + (parts[1]?.[0] || parts[0]?.[1] || '')).toUpperCase();
    }

    function formatPhoneWa(raw) {
        let digits = String(raw || '').replace(/\D+/g, '');
        if (!digits) return '';
        if (digits.startsWith('0')) digits = '62' + digits.slice(1);
        else if (digits.startsWith('8')) digits = '62' + digits;
        return digits;
    }

    function stateColor(state) {
        switch (state) {
            case 'moving':  return '#2563EB';
            case 'online':  return '#10B981';
            case 'idle':    return '#D97706';
            case 'gps_off': return '#DC2626';
            case 'mock':    return '#991B1B';
            default:        return '#64748B';
        }
    }

    function customerPinMeta(keg) {
        if (keg.status === 'selesai') {
            return { bg: '#059669', icon: 'bi-check-lg', badgeCls: 'selesai', badgeTxt: 'SELESAI', pulse: false };
        }
        if (keg.status === 'berjalan') {
            return { bg: '#D97706', icon: 'bi-shop', badgeCls: 'berjalan', badgeTxt: 'SEDANG VISIT', pulse: true };
        }
        if (keg.category === 'waiting') {
            return { bg: '#7C3AED', icon: 'bi-hourglass-split', badgeCls: 'waiting', badgeTxt: 'WAITING', pulse: false };
        }
        if (keg.category === 'upcoming') {
            return { bg: '#2563EB', icon: 'bi-calendar-event', badgeCls: 'upcoming', badgeTxt: 'AKAN DATANG', pulse: false };
        }
        if (keg.category === 'overdue') {
            return { bg: '#EA580C', icon: 'bi-exclamation-lg', badgeCls: 'overdue', badgeTxt: 'TERLEWAT', pulse: false };
        }
        return { bg: '#DC2626', icon: 'bi-shop', badgeCls: 'today', badgeTxt: 'HARI INI', pulse: false };
    }

    function toggleMapLabels() {
        showLabels = !showLabels;
        document.getElementById('salesTrackingMap').classList.toggle('hide-map-labels', !showLabels);
        document.getElementById('btnToggleLabels').classList.toggle('active', showLabels);
    }

    function switchDrawerTab(tab) {
        activeTab = tab;
        const isCust = (tab === 'customer');
        document.getElementById('tabBtnCustomer').setAttribute('aria-selected', isCust ? 'true' : 'false');
        document.getElementById('tabBtnSales').setAttribute('aria-selected', isCust ? 'false' : 'true');
        document.getElementById('paneCustomerFilter').hidden = !isCust;
        document.getElementById('paneSalesFilter').hidden = isCust;
        renderDrawerList();
    }

    function toggleCat(catKey) {
        visibleCats[catKey] = !visibleCats[catKey];
        const btnMap = {
            today: 'pillCatToday',
            upcoming: 'pillCatUpcoming',
            waiting: 'pillCatWaiting',
            overdue: 'pillCatOverdue'
        };
        const btn = document.getElementById(btnMap[catKey]);
        if (btn) btn.setAttribute('aria-pressed', visibleCats[catKey] ? 'true' : 'false');
        renderAllViews();
    }

    function quickFocusCategory(catKey) {
        switchDrawerTab('customer');
        Object.keys(visibleCats).forEach(k => {
            visibleCats[k] = (k === catKey);
        });
        document.getElementById('pillCatToday').setAttribute('aria-pressed', visibleCats.today ? 'true' : 'false');
        document.getElementById('pillCatUpcoming').setAttribute('aria-pressed', visibleCats.upcoming ? 'true' : 'false');
        document.getElementById('pillCatWaiting').setAttribute('aria-pressed', visibleCats.waiting ? 'true' : 'false');
        document.getElementById('pillCatOverdue').setAttribute('aria-pressed', visibleCats.overdue ? 'true' : 'false');
        clearKegiatanFocus(false);
        renderAllViews();
        fitAllMarkers();
    }

    function setStatusFilter(filterKey, btnEl) {
        activeSalesStatusFilter = filterKey;
        document.querySelectorAll('.lt-kpi-btn').forEach(b => b.classList.remove('active'));
        if (btnEl) btnEl.classList.add('active');
        renderSalesList();
    }

    function populateSalesDropdown() {
        const sel = document.getElementById('ltSalesFilter');
        const curVal = sel.value || 'all';
        const opts = ['<option value="all">Semua Sales</option>'];
        allSales.forEach(s => {
            opts.push(`<option value="${s.id}">${escapeHtml(s.nama)}</option>`);
        });
        sel.innerHTML = opts.join('');
        sel.value = Array.from(sel.options).some(o => o.value === curVal) ? curVal : 'all';
    }

    function getFilteredKegiatan() {
        const q = (document.getElementById('ltCustSearch').value || '').trim().toLowerCase();
        const sFilter = document.getElementById('ltSalesFilter').value || 'all';

        return allKegiatan.filter(k => {
            if (!visibleCats[k.category] && selectedTrackKey !== k.track_key) return false;
            if (sFilter !== 'all') {
                const matchSales = (k.sales_list || []).some(sl => String(sl.sales_id) === String(sFilter));
                if (!matchSales) return false;
            }
            if (q) {
                const hay = [
                    k.nama_customer, k.kode, k.alamat, k.kota, k.wilayah, k.zone_label, k.keterangan,
                    ...(k.sales_list || []).map(sl => sl.nama)
                ].join(' ').toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });
    }

    function renderDrawerList() {
        if (activeTab === 'customer') {
            renderCustomerList();
        } else {
            renderSalesList();
        }
    }

    function renderCustomerList() {
        const container = document.getElementById('ltDrawerList');
        const filtered = getFilteredKegiatan();

        if (filtered.length === 0) {
            container.innerHTML = `
                <div class="text-center text-muted py-5 px-3 small">
                    <i class="bi bi-calendar-x d-block mb-2" style="font-size:26px; opacity:0.5;"></i>
                    Belum ada jadwal kunjungan customer pada filter/tanggal ini.<br>
                    <a href="kegiatan-baru.php" class="btn btn-sm btn-primary mt-2 fw-bold">
                        <i class="bi bi-plus-lg"></i> Tambah Jadwal Kunjungan
                    </a>
                </div>`;
            return;
        }

        container.innerHTML = filtered.map(k => {
            const isSel = selectedTrackKey === k.track_key;
            const meta = customerPinMeta(k);
            const waNum = formatPhoneWa(k.telp_customer);
            const salesRows = (k.sales_list || []).length > 0
                ? k.sales_list.map(sl => {
                    const dotColor = stateColor(sl.state);
                    let distBadge = '';
                    if (sl.jarak_ke_toko_km !== null && sl.jarak_ke_toko_km !== undefined) {
                        const isNear = sl.jarak_ke_toko_km <= 0.15;
                        distBadge = `<span class="lt-dist-pill ${isNear ? 'near' : ''}">${isNear ? '✓ Di Lokasi' : sl.jarak_ke_toko_km + ' km'}</span>`;
                    } else if (!sl.has_coord) {
                        distBadge = `<span style="font-size:10px; color:#94A3B8; font-weight:600;">GPS belum aktif</span>`;
                    }
                    const timeInfo = sl.ci_time
                        ? ` <span class="text-muted" style="font-size:10px;">(IN ${sl.ci_time}${sl.co_time ? '–' + sl.co_time : ''})</span>`
                        : '';
                    return `
                        <div class="lt-sales-mini-row">
                            <button type="button" class="lt-sales-mini-btn" onclick="event.stopPropagation(); focusSales(${sl.sales_id})" title="Fokus ke posisi GPS ${escapeHtml(sl.nama)}">
                                <span class="lt-status-dot" style="background:${dotColor};"></span>
                                <span>${escapeHtml(sl.nama)}</span>${timeInfo}
                            </button>
                            ${distBadge}
                        </div>`;
                }).join('')
                : `<div class="small text-muted fst-italic"><i class="bi bi-hourglass-split me-1"></i>Belum ada sales ditugaskan</div>`;

            return `
                <div class="lt-card ${isSel ? 'selected' : ''}" onclick="focusKegiatan('${escapeHtml(k.track_key)}')">
                    <div class="lt-card-top">
                        <div class="d-flex align-items-center gap-1 flex-wrap">
                            <span class="lt-badge ${meta.badgeCls}">${meta.badgeTxt}</span>
                            <span class="lt-zone-tag" style="background:${escapeHtml(k.zone_bg)}; color:${escapeHtml(k.zone_color)};">
                                <i class="bi bi-geo-alt-fill"></i> ${escapeHtml(k.zone_label)}
                            </span>
                        </div>
                        <span class="text-muted fw-bold" style="font-size:10.5px; white-space:nowrap;">
                            <i class="bi bi-clock"></i> ${escapeHtml(k.jadwal)}
                        </span>
                    </div>

                    <div class="lt-cust-title">${escapeHtml(k.nama_customer)}</div>

                    <div class="lt-cust-addr">
                        <i class="bi bi-pin-map-fill text-danger mt-1" style="font-size:11px; flex-shrink:0;"></i>
                        <span>
                            ${escapeHtml(k.alamat)}
                            ${k.coord_estimated ? '<span class="text-warning fw-bold"> (~Estimasi Wilayah)</span>' : ''}
                            ${!k.has_coord ? '<span class="text-danger fw-bold"> (Belum ada koordinat)</span>' : ''}
                        </span>
                    </div>

                    ${k.keterangan ? `<div class="lt-keg-note">"${escapeHtml(k.keterangan)}"</div>` : ''}

                    <div class="lt-sales-mini-box">
                        ${salesRows}
                    </div>

                    <div class="lt-card-actions">
                        <button type="button" class="lt-btn-sm ${isSel ? 'primary' : ''}" onclick="event.stopPropagation(); focusKegiatan('${escapeHtml(k.track_key)}')">
                            <i class="bi ${isSel ? 'bi-signpost-split-fill' : 'bi-crosshairs'}"></i>
                            ${isSel ? 'Dipantau' : 'Rute & Posisi'}
                        </button>
                        <div class="d-flex align-items-center gap-1">
                            ${waNum ? `<a href="https://wa.me/${waNum}" target="_blank" rel="noopener" class="lt-btn-sm wa" onclick="event.stopPropagation()"><i class="bi bi-whatsapp"></i> WA</a>` : ''}
                            <a href="detail_kegiatan.php?id=${k.id}" target="_blank" class="lt-btn-sm" onclick="event.stopPropagation()"><i class="bi bi-box-arrow-up-right"></i> Detail</a>
                        </div>
                    </div>
                </div>`;
        }).join('');
    }

    function renderSalesList() {
        const q = (document.getElementById('ltSearchInput').value || '').trim().toLowerCase();
        const container = document.getElementById('ltDrawerList');

        const filtered = allSales.filter(s => {
            if (q && !(s.nama.toLowerCase().includes(q) || s.wilayah.toLowerCase().includes(q))) {
                return false;
            }
            if (activeSalesStatusFilter === 'online') return (s.state === 'online' || s.state === 'moving' || s.state === 'idle');
            if (activeSalesStatusFilter === 'alert')  return (s.state === 'gps_off' || s.state === 'mock');
            if (activeSalesStatusFilter === 'offline') return (s.state === 'offline');
            return true;
        });

        if (filtered.length === 0) {
            container.innerHTML = '<div class="text-center text-muted py-4 small">Tidak ada sales pada filter ini.</div>';
            return;
        }

        container.innerHTML = filtered.map(s => {
            const isSel = selectedSalesId === s.id;
            const batHtml = s.battery !== null
                ? `<span class="lt-meta-chip"><i class="bi bi-battery-half ${s.battery <= 20 ? 'text-danger' : 'text-success'}"></i> ${s.battery}%</span>`
                : '';
            const speedHtml = s.has_coord
                ? `<span class="lt-meta-chip"><i class="bi bi-speedometer2 text-primary"></i> ${s.speed} km/j</span>`
                : '';
            const activeStoreHtml = s.active_store
                ? `<div class="mt-1 small fw-bold text-warning"><i class="bi bi-shop me-1"></i>Sedang visit: ${escapeHtml(s.active_store)}</div>`
                : '';

            const storeChips = (s.scheduled_stores || []).length > 0
                ? `<div class="d-flex flex-wrap gap-1 mt-2">
                    ${s.scheduled_stores.map(st => `
                        <button type="button" class="lt-store-chip" onclick="event.stopPropagation(); focusKegiatan('${escapeHtml(st.track_key)}')" title="Lihat lokasi & rute ke ${escapeHtml(st.nama_customer)}">
                            <i class="bi ${st.status === 'selesai' ? 'bi-check-circle-fill text-success' : 'bi-shop text-danger'}"></i>
                            <span>${escapeHtml(shortLabel(st.nama_customer, 18))}</span>
                            ${st.jarak_km !== null ? `<span class="text-primary fw-bold">(${st.jarak_km}km)</span>` : ''}
                        </button>`).join('')}
                   </div>`
                : '';

            return `
                <div class="lt-card ${isSel ? 'selected' : ''}" onclick="focusSales(${s.id})">
                    <div class="lt-card-top">
                        <div class="lt-sales-name">
                            <span class="lt-avatar" style="background:${stateColor(s.state)};">${escapeHtml(getInitials(s.nama))}</span>
                            <div style="min-width:0;">
                                <div class="text-truncate">${escapeHtml(s.nama)}</div>
                                <div class="text-muted" style="font-size:10.5px; font-weight:600;">${escapeHtml(s.wilayah)}</div>
                            </div>
                        </div>
                        <span class="lt-badge ${s.state}">${escapeHtml(s.state_label)}</span>
                    </div>
                    ${activeStoreHtml}
                    <div class="lt-meta-row">
                        <span class="lt-meta-chip"><i class="bi bi-clock"></i> ${escapeHtml(s.age_text)}</span>
                        ${speedHtml}
                        ${batHtml}
                    </div>
                    ${storeChips}
                    <div class="lt-card-actions">
                        <span class="lt-visit-pill">
                            <i class="bi bi-check2-circle me-1"></i>Visit: ${s.visits_done}/${s.visits_today}${s.visits_upcoming > 0 ? ' (+' + s.visits_upcoming + ' bsk)' : ''}
                        </span>
                        <button type="button" class="lt-btn-sm" onclick="event.stopPropagation(); openTrail(${s.id}, '${escapeHtml(s.nama).replace(/'/g, "\\'")}')">
                            <i class="bi bi-signpost-2"></i> Jejak Rute
                        </button>
                    </div>
                </div>`;
        }).join('');
    }

    function abortOsrm(rKey) {
        if (osrmAbortMap[rKey]) {
            try { osrmAbortMap[rKey].abort(); } catch (_) {}
            delete osrmAbortMap[rKey];
        }
    }

    function updateFocusBanner(keg, extraHtml = '') {
        const banner = document.getElementById('ltFocusBanner');
        const txt = document.getElementById('ltFocusText');
        if (!keg) {
            banner.classList.remove('show');
            return;
        }
        banner.classList.add('show');
        txt.innerHTML = `<i class="bi bi-shop text-danger me-1"></i><b>${escapeHtml(keg.nama_customer)}</b> <span class="text-muted">(${escapeHtml(keg.kode)})</span> ${extraHtml}`;
    }

    function syncMapLayers() {
        const activeSalesIds = new Set();
        const activeCustKeys = new Set();
        const activeRouteKeys = new Set();

        // 1. Render Customer Pins (sesuai filter)
        const visibleKeg = getFilteredKegiatan();
        const visibleKeySet = new Set(visibleKeg.map(k => k.track_key));

        allKegiatan.forEach(keg => {
            const uKey = keg.track_key;
            const isSelected = (selectedTrackKey === uKey);
            const shouldShow = (visibleKeySet.has(uKey) || isSelected) && keg.has_coord;

            if (!shouldShow) return;
            activeCustKeys.add(uKey);

            const meta = customerPinMeta(keg);
            const cIcon = L.divIcon({
                className: '',
                html: `<div class="lt-cust-pin-wrap">
                    ${meta.pulse ? `<span class="lt-pin-halo" style="color:${meta.bg}; border-radius:9px;"></span>` : ''}
                    <div class="lt-cust-pin-core ${isSelected ? 'selected-ring' : ''}" style="background:${meta.bg};">
                        <i class="bi ${meta.icon}"></i>
                    </div>
                    <div class="lt-cust-pin-label">${escapeHtml(shortLabel(keg.nama_customer, 18))}</div>
                </div>`,
                iconSize: [36, 56],
                iconAnchor: [18, 37],
                popupAnchor: [0, -34]
            });

            const salesPopupLines = (keg.sales_list || []).length > 0
                ? keg.sales_list.map(sl => {
                    const distTxt = sl.jarak_ke_toko_km !== null ? ` &bull; <b>${sl.jarak_ke_toko_km} km</b>` : '';
                    return `<div>&bull; <b>${escapeHtml(sl.nama)}</b> (${escapeHtml(sl.status_label)}${distTxt})</div>`;
                }).join('')
                : '<div style="color:#6D28D9; font-weight:700;">Belum ada sales ditugaskan</div>';

            const waNum = formatPhoneWa(keg.telp_customer);
            const popupHtml = `
                <div style="min-width:230px; font-family:Inter,sans-serif; font-size:11.5px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:6px; margin-bottom:4px;">
                        <span class="lt-badge ${meta.badgeCls}">${meta.badgeTxt}</span>
                        <span style="font-size:10.5px; color:#64748B; font-weight:700;">${escapeHtml(keg.jadwal)}</span>
                    </div>
                    <div style="font-size:13.5px; font-weight:800; color:#0F172A; margin-bottom:2px;">${escapeHtml(keg.nama_customer)}</div>
                    <div style="margin-bottom:5px;">
                        <span class="lt-zone-tag" style="background:${escapeHtml(keg.zone_bg)}; color:${escapeHtml(keg.zone_color)};">
                            <i class="bi bi-geo-alt-fill"></i> ${escapeHtml(keg.zone_label)}${keg.coord_estimated ? ' (~Estimasi)' : ''}
                        </span>
                    </div>
                    <div style="color:#475569; line-height:1.4; margin-bottom:6px;">${escapeHtml(keg.alamat)}</div>
                    <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:5px; padding:5px 7px; margin-bottom:7px; line-height:1.5;">
                        <div style="font-size:10px; font-weight:800; color:#64748B; text-transform:uppercase;">Sales Ditugaskan</div>
                        ${salesPopupLines}
                    </div>
                    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                        <a href="https://www.google.com/maps?q=${keg.lat},${keg.lon}" target="_blank" style="font-weight:700; color:#2563EB; text-decoration:none;">Google Maps ↗</a>
                        <a href="detail_kegiatan.php?id=${keg.id}" target="_blank" style="font-weight:700; color:#0F172A; text-decoration:none;">Detail ↗</a>
                        ${waNum ? `<a href="https://wa.me/${waNum}" target="_blank" style="font-weight:700; color:#059669; text-decoration:none; margin-left:auto;">WhatsApp</a>` : ''}
                    </div>
                </div>`;

            const cIconSig = `${keg.nama_customer}|${meta.bg}|${meta.icon}|${meta.pulse}|${isSelected}`;
            if (customerMarkers[uKey]) {
                const cm = customerMarkers[uKey];
                const curLL = cm.getLatLng();
                if (map.distance([curLL.lat, curLL.lng], [keg.lat, keg.lon]) >= 2) {
                    cm.setLatLng([keg.lat, keg.lon]);
                }
                if (cm._iconSig !== cIconSig) {
                    cm.setIcon(cIcon);
                    cm._iconSig = cIconSig;
                    cm.setZIndexOffset(isSelected ? 600 : 200);
                }
                if (cm._lastPopup !== popupHtml) {
                    cm.setPopupContent(popupHtml);
                    cm._lastPopup = popupHtml;
                }
            } else {
                const mk = L.marker([keg.lat, keg.lon], { icon: cIcon, zIndexOffset: isSelected ? 600 : 200 })
                    .addTo(map)
                    .bindPopup(popupHtml);
                mk._iconSig = cIconSig;
                mk._lastPopup = popupHtml;
                mk.on('click', () => focusKegiatan(uKey, false));
                customerMarkers[uKey] = mk;
            }

            // 2. Garis rute Sales <-> Customer
            (keg.sales_list || []).forEach(sl => {
                if (!sl.has_coord || sl.live_lat === null || sl.live_lon === null) return;
                // Tampilkan garis idle hanya untuk jadwal hari ini / terlewat yang belum selesai, atau jika sedang difokus
                const drawIdle = (keg.category === 'today' || keg.category === 'overdue') && keg.status !== 'selesai';
                if (!isSelected && !drawIdle) return;

                const rKey = `${uKey}__${sl.sales_id}`;
                activeRouteKeys.add(rKey);

                const sLat = sl.live_lat;
                const sLon = sl.live_lon;
                const cLat = keg.lat;
                const cLon = keg.lon;

                if (isSelected) {
                    const cached = osrmCache[rKey];
                    const cacheValid = Boolean(
                        cached &&
                        (Date.now() - cached.ts) < 600000 &&
                        map.distance([cached.fromLat, cached.fromLon], [sLat, sLon]) < 35 &&
                        map.distance([cached.toLat, cached.toLon], [cLat, cLon]) < 15
                    );

                    if (cacheValid) {
                        const roadPts = [[sLat, sLon], ...cached.coords, [cLat, cLon]];
                        if (routeLines[rKey]) {
                            routeLines[rKey].setLatLngs(roadPts).setStyle({ color: '#2563EB', weight: 4.5, dashArray: null, opacity: 0.92 });
                            routeLines[rKey].bringToFront();
                        } else {
                            routeLines[rKey] = L.polyline(roadPts, { color: '#2563EB', weight: 4.5, opacity: 0.92 }).addTo(map);
                        }
                        updateFocusBanner(keg, `<span class="lt-eta-pill"><i class="bi bi-signpost-split-fill"></i> ${escapeHtml(sl.nama.split(' ')[0])}: ${cached.km} km (~${cached.etaMin} mnt)</span>`);
                        nudgeMotorHeadingFromRoute(sl.sales_id, sLat, sLon, cached.coords);
                    } else {
                        if (!routeLines[rKey]) {
                            routeLines[rKey] = L.polyline([[sLat, sLon], [cLat, cLon]], {
                                color: '#2563EB', weight: 3.5, dashArray: '6, 6', opacity: 0.9
                            }).addTo(map);
                        } else {
                            routeLines[rKey].setLatLngs([[sLat, sLon], [cLat, cLon]]).setStyle({ color: '#2563EB', weight: 3.5, dashArray: '6, 6', opacity: 0.9 });
                        }
                        const distFallback = sl.jarak_ke_toko_km !== null ? `${sl.jarak_ke_toko_km} km` : 'menghitung...';
                        updateFocusBanner(keg, `<span class="lt-eta-pill"><i class="bi bi-arrow-right-circle"></i> ${escapeHtml(sl.nama.split(' ')[0])}: ${distFallback}</span>`);

                        const fetchKey = `${sLat.toFixed(4)},${sLon.toFixed(4)}->${cLat.toFixed(4)},${cLon.toFixed(4)}`;
                        if (routeLines[rKey]._fetchKey !== fetchKey) {
                            abortOsrm(rKey);
                            const ctrl = new AbortController();
                            osrmAbortMap[rKey] = ctrl;
                            routeLines[rKey]._fetchKey = fetchKey;

                            fetch(`https://router.project-osrm.org/route/v1/driving/${sLon},${sLat};${cLon},${cLat}?overview=full&geometries=geojson&snapping=any`, { signal: ctrl.signal })
                                .then(r => r.json())
                                .then(res => {
                                    if (osrmAbortMap[rKey] === ctrl) delete osrmAbortMap[rKey];
                                    if (res.code === 'Ok' && res.routes && res.routes.length > 0) {
                                        const rt = res.routes[0];
                                        const coords = rt.geometry.coordinates.map(c => [c[1], c[0]]);
                                        const km = (rt.distance / 1000).toFixed(1);
                                        const etaMin = Math.max(1, Math.round(rt.duration / 60));
                                        osrmCache[rKey] = { fromLat: sLat, fromLon: sLon, toLat: cLat, toLon: cLon, coords, km, etaMin, ts: Date.now() };
                                        if (routeLines[rKey] && selectedTrackKey === uKey) {
                                            routeLines[rKey].setLatLngs([[sLat, sLon], ...coords, [cLat, cLon]])
                                                .setStyle({ color: '#2563EB', weight: 4.5, dashArray: null, opacity: 0.92 });
                                            routeLines[rKey].bringToFront();
                                            updateFocusBanner(keg, `<span class="lt-eta-pill"><i class="bi bi-signpost-split-fill"></i> ${escapeHtml(sl.nama.split(' ')[0])}: ${km} km (~${etaMin} mnt)</span>`);
                                            nudgeMotorHeadingFromRoute(sl.sales_id, sLat, sLon, coords);
                                        }
                                    }
                                })
                                .catch(() => {
                                    if (osrmAbortMap[rKey] === ctrl) delete osrmAbortMap[rKey];
                                });
                        }
                    }
                } else {
                    abortOsrm(rKey);
                    if (routeLines[rKey]) {
                        routeLines[rKey].setLatLngs([[sLat, sLon], [cLat, cLon]])
                            .setStyle({ color: '#475569', weight: 1.8, dashArray: '5, 7', opacity: 0.45 });
                        routeLines[rKey]._fetchKey = null;
                    } else {
                        routeLines[rKey] = L.polyline([[sLat, sLon], [cLat, cLon]], {
                            color: '#475569', weight: 1.8, dashArray: '5, 7', opacity: 0.45
                        }).addTo(map);
                    }
                }
            });
        });

        // 3. Render Geofence Circle untuk customer yang sedang difokus
        if (geofenceCircle) {
            map.removeLayer(geofenceCircle);
            geofenceCircle = null;
        }
        if (selectedTrackKey) {
            const focusedKeg = allKegiatan.find(k => k.track_key === selectedTrackKey);
            if (focusedKeg && focusedKeg.has_coord && !focusedKeg.coord_estimated) {
                geofenceCircle = L.circle([focusedKeg.lat, focusedKeg.lon], {
                    radius: focusedKeg.rad || 100,
                    color: '#2563EB',
                    weight: 1.5,
                    dashArray: '4, 4',
                    fillColor: '#3B82F6',
                    fillOpacity: 0.1
                }).addTo(map);
            }
        }

        // 4. Render 3D Rotating Sales Motorcycle Markers (Smooth Gliding + Dynamic Heading)
        const sFilter = document.getElementById('ltSalesFilter').value || 'all';
        allSales.forEach(s => {
            if (!s.has_coord) return;
            if (activeTab === 'customer' && sFilter !== 'all' && String(s.id) !== String(sFilter)) return;

            activeSalesIds.add(s.id);
            const theme = motorStateTheme(s.state);
            const headingDeg = resolveSalesHeading(s);
            const tagInnerHtml = buildMotorTagInnerHtml(s, theme.accent);

            const storesHtml = (s.scheduled_stores || []).length > 0
                ? `<div style="margin-top:5px; padding-top:5px; border-top:1px solid #E2E8F0;">
                    <div style="font-size:10px; font-weight:800; color:#64748B;">JADWAL HARI INI:</div>
                    ${s.scheduled_stores.map(st => `<div>&bull; ${escapeHtml(st.nama_customer)} ${st.jarak_km !== null ? '(' + st.jarak_km + ' km)' : ''}</div>`).join('')}
                   </div>`
                : '';

            const popupHtml = `
                <div style="min-width:220px; font-family:Inter,sans-serif;">
                    <div style="display:flex; align-items:center; gap:8px; margin-bottom:6px;">
                        <img src="${MOTO_SPRITE_URL}" alt="" style="width:28px; height:28px; object-fit:contain;">
                        <div>
                            <div style="font-weight:800; font-size:13.5px; color:#0F172A; line-height:1.2;">${escapeHtml(s.nama)}</div>
                            <div style="font-size:11px; color:#64748B;">${escapeHtml(s.wilayah)} &bull; <b style="color:${theme.accent};">${escapeHtml(s.state_label)}</b></div>
                        </div>
                    </div>
                    <div style="font-size:11.5px; line-height:1.6;">
                        <div><b>Update:</b> ${escapeHtml(s.age_text)}</div>
                        <div><b>Kecepatan:</b> ${s.speed} km/jam ${s.accuracy ? '(±' + s.accuracy + 'm)' : ''}</div>
                        ${s.battery !== null ? `<div><b>Baterai:</b> ${s.battery}%</div>` : ''}
                        <div><b>Visit Hari Ini:</b> ${s.visits_done}/${s.visits_today} toko</div>
                        ${s.active_store ? `<div><b>Sedang di:</b> ${escapeHtml(s.active_store)}</div>` : ''}
                        ${storesHtml}
                    </div>
                    <div style="margin-top:8px; display:flex; gap:8px;">
                        <a href="https://www.google.com/maps?q=${s.lat},${s.lon}" target="_blank" style="font-size:11px; font-weight:700; color:#2563EB; text-decoration:none;">Google Maps ↗</a>
                        <a href="javascript:void(0)" onclick="openTrail(${s.id}, '${escapeHtml(s.nama).replace(/'/g, "\\'")}')" style="font-size:11px; font-weight:700; color:#C62828; text-decoration:none; margin-left:auto;">Jejak Rute</a>
                    </div>
                </div>`;

            if (salesMarkers[s.id]) {
                const sm = salesMarkers[s.id];
                animateSalesMarkerTo(sm, s.lat, s.lon);
                const el = sm.getElement();
                if (el) {
                    const wrap = el.querySelector('.lt-moto-wrap');
                    const rot = el.querySelector('.lt-moto-rotator');
                    const tag = el.querySelector('.lt-moto-tag');
                    if (wrap) {
                        wrap.className = `lt-moto-wrap ${theme.cls}`;
                        wrap.style.setProperty('--moto-accent', theme.accent);
                        wrap.style.setProperty('--moto-glow', theme.glow);
                    }
                    if (rot) {
                        rot.style.transform = `rotate(${headingDeg.toFixed(1)}deg)`;
                    }
                    if (tag && tag._lastHtml !== tagInnerHtml) {
                        tag.innerHTML = tagInnerHtml;
                        tag._lastHtml = tagInnerHtml;
                    }
                }
                if (sm._lastPopup !== popupHtml) {
                    sm.setPopupContent(popupHtml);
                    sm._lastPopup = popupHtml;
                }
            } else {
                const icon = L.divIcon({
                    className: '',
                    html: `<div class="lt-moto-wrap ${theme.cls}" style="--moto-accent:${theme.accent}; --moto-glow:${theme.glow};">
                        <span class="lt-moto-sonar"></span>
                        <span class="lt-moto-sonar sonar-2"></span>
                        <span class="lt-moto-base-glow"></span>
                        <span class="lt-moto-alert-ico">!</span>
                        <div class="lt-moto-rotator" style="transform:rotate(${headingDeg.toFixed(1)}deg);">
                            <div class="lt-moto-beam"></div>
                            <img class="lt-moto-sprite" src="${MOTO_SPRITE_URL}" alt="${escapeHtml(s.nama)}" draggable="false">
                        </div>
                        <div class="lt-moto-tag">${tagInnerHtml}</div>
                    </div>`,
                    iconSize: [68, 86],
                    iconAnchor: [34, 34],
                    popupAnchor: [0, -30]
                });
                const sm = L.marker([s.lat, s.lon], { icon, zIndexOffset: 700 }).addTo(map).bindPopup(popupHtml);
                sm._lastPopup = popupHtml;
                salesMarkers[s.id] = sm;
            }
        });

        // Cleanup stale markers & lines
        Object.keys(customerMarkers).forEach(k => {
            if (!activeCustKeys.has(k)) {
                map.removeLayer(customerMarkers[k]);
                delete customerMarkers[k];
            }
        });
        Object.keys(salesMarkers).forEach(idKey => {
            if (!activeSalesIds.has(Number(idKey))) {
                if (salesMarkers[idKey]._glideRaf) {
                    cancelAnimationFrame(salesMarkers[idKey]._glideRaf);
                }
                map.removeLayer(salesMarkers[idKey]);
                delete salesMarkers[idKey];
            }
        });
        Object.keys(routeLines).forEach(rKey => {
            if (!activeRouteKeys.has(rKey)) {
                abortOsrm(rKey);
                map.removeLayer(routeLines[rKey]);
                delete routeLines[rKey];
            }
        });

        if (!initialFitDone && (Object.keys(salesMarkers).length > 0 || Object.keys(customerMarkers).length > 0)) {
            fitAllMarkers();
            initialFitDone = true;
        }
    }

    function renderAllViews() {
        renderDrawerList();
        syncMapLayers();
    }

    function focusKegiatan(trackKey, fly = true) {
        selectedTrackKey = trackKey;
        selectedSalesId = null;
        const keg = allKegiatan.find(k => k.track_key === trackKey);
        if (!keg) return;

        renderAllViews();

        if (fly && keg.has_coord) {
            const pts = [[keg.lat, keg.lon]];
            (keg.sales_list || []).forEach(sl => {
                if (sl.has_coord && sl.live_lat !== null && sl.live_lon !== null) {
                    pts.push([sl.live_lat, sl.live_lon]);
                }
            });
            if (pts.length > 1) {
                map.fitBounds(L.latLngBounds(pts).pad(0.25), { maxZoom: 16 });
            } else {
                map.flyTo([keg.lat, keg.lon], 15, { duration: 0.6 });
            }
            if (customerMarkers[trackKey]) {
                customerMarkers[trackKey].openPopup();
            }
        }
        if ((keg.sales_list || []).every(sl => !sl.has_coord)) {
            updateFocusBanner(keg, `<span class="text-muted small">(${escapeHtml(keg.zone_label)})</span>`);
        }
    }

    function clearKegiatanFocus(fit = true) {
        selectedTrackKey = null;
        updateFocusBanner(null);
        renderAllViews();
        if (fit) fitAllMarkers();
    }

    function focusSales(id) {
        selectedSalesId = id;
        selectedTrackKey = null;
        updateFocusBanner(null);
        renderAllViews();
        const s = allSales.find(x => x.id === id);
        if (s && s.has_coord && salesMarkers[id]) {
            map.flyTo([s.lat, s.lon], 15, { duration: 0.6 });
            salesMarkers[id].openPopup();
        }
    }

    function fitAllMarkers() {
        const latlngs = [
            ...Object.values(salesMarkers).map(m => m.getLatLng()),
            ...Object.values(customerMarkers).map(m => m.getLatLng())
        ];
        if (latlngs.length === 1) {
            map.setView(latlngs[0], 14);
        } else if (latlngs.length > 1) {
            map.fitBounds(L.latLngBounds(latlngs).pad(0.18), { maxZoom: 16 });
        }
    }

    function onDateChanged() {
        selectedTrackKey = null;
        updateFocusBanner(null);
        initialFitDone = false;
        fetchLiveLocations(true);
    }

    async function fetchLiveLocations(forceRefresh = false) {
        try {
            const dateVal = document.getElementById('ltDatePicker').value || '<?php echo $todayStr; ?>';
            const res = await fetch(`ajax_sales_live_tracking.php?action=list&date=${encodeURIComponent(dateVal)}&_t=${Date.now()}`);
            const json = await res.json();
            if (!json.status) return;

            allSales = json.data || [];
            allKegiatan = json.kegiatan || [];

            const sc = json.counts || {};
            const kc = json.kegiatan_counts || {};
            const onlineTotal = (sc.online ?? 0) + (sc.idle ?? 0);

            document.getElementById('ltClockText').textContent = json.server_time || 'Live';
            document.getElementById('cntAll').textContent = sc.total ?? 0;
            document.getElementById('cntOnline').textContent = onlineTotal;
            document.getElementById('cntAlert').textContent = (sc.gps_off ?? 0) + (sc.mock ?? 0);
            document.getElementById('cntOffline').textContent = sc.offline ?? 0;

            document.getElementById('tabCntCustomer').textContent = kc.all ?? 0;
            document.getElementById('tabCntSales').textContent = `${onlineTotal}/${sc.total ?? 0}`;

            document.getElementById('kCntToday').textContent = kc.today ?? 0;
            document.getElementById('kCntUpcoming').textContent = kc.upcoming ?? 0;
            document.getElementById('kCntWaiting').textContent = kc.waiting ?? 0;
            document.getElementById('kCntOverdue').textContent = kc.overdue ?? 0;
            document.getElementById('pillCatOverdue').hidden = !(kc.overdue > 0);

            document.getElementById('topStatToday').textContent = `${kc.today ?? 0} Hari Ini`;
            document.getElementById('topStatUpcoming').textContent = `${kc.upcoming ?? 0} Akan Datang`;
            document.getElementById('topStatOnline').textContent = `${onlineTotal} Sales Online`;

            populateSalesDropdown();
            renderAllViews();
        } catch (err) {
            console.error('Live tracking fetch error:', err);
        }
    }

    async function openTrail(salesId, salesName) {
        activeTrailSalesId = salesId;
        selectedSalesId = salesId;
        document.getElementById('ltTrailSalesName').textContent = salesName;
        document.getElementById('ltTrailDate').value = document.getElementById('ltDatePicker').value || '<?php echo $todayStr; ?>';
        document.getElementById('ltTrailBar').classList.add('show');
        document.getElementById('ltLegendCard').classList.add('hidden');
        await reloadActiveTrail();
    }

    async function reloadActiveTrail() {
        if (!activeTrailSalesId) return;
        const dateVal = document.getElementById('ltTrailDate').value || '<?php echo $todayStr; ?>';
        document.getElementById('ltTrailStats').textContent = 'Memuat rute & kunjungan...';
        trailLayerGroup.clearLayers();

        try {
            const res = await fetch(`ajax_sales_live_tracking.php?action=trail&sales_id=${activeTrailSalesId}&date=${encodeURIComponent(dateVal)}&_t=${Date.now()}`);
            const json = await res.json();
            if (!json.status) {
                document.getElementById('ltTrailStats').textContent = json.message || 'Gagal memuat rute.';
                return;
            }

            const pts = json.points || [];
            const visits = json.visits || [];
            document.getElementById('ltTrailStats').innerHTML =
                `<b>${json.total_km} km</b> tempuh &bull; <b>${pts.length}</b> titik GPS &bull; <b>${visits.length}</b> jadwal/kunjungan toko (${escapeHtml(dateVal)})`;

            const boundsPts = [];
            if (pts.length >= 2) {
                const latlngs = pts.map(p => [p.lat, p.lon]);
                L.polyline(latlngs, { color: '#2563EB', weight: 4, opacity: 0.85 }).addTo(trailLayerGroup);
                latlngs.forEach(ll => boundsPts.push(ll));

                L.circleMarker(latlngs[0], { radius: 6, fillColor: '#10B981', color: '#fff', weight: 2, fillOpacity: 1 })
                    .bindPopup(`<b>Mulai:</b> ${pts[0].time}`).addTo(trailLayerGroup);
                L.circleMarker(latlngs[latlngs.length - 1], { radius: 6, fillColor: '#DC2626', color: '#fff', weight: 2, fillOpacity: 1 })
                    .bindPopup(`<b>Terakhir:</b> ${pts[pts.length - 1].time}`).addTo(trailLayerGroup);
            } else if (pts.length === 1) {
                boundsPts.push([pts[0].lat, pts[0].lon]);
                L.circleMarker([pts[0].lat, pts[0].lon], { radius: 7, fillColor: '#2563EB', color: '#fff', weight: 2, fillOpacity: 1 })
                    .bindPopup(`<b>Titik GPS:</b> ${pts[0].time}`).addTo(trailLayerGroup);
            }

            visits.forEach((v, idx) => {
                boundsPts.push([v.lat, v.lon]);
                const pinColor = v.status === 'selesai' ? '#059669' : (v.status === 'berjalan' ? '#D97706' : '#DC2626');
                const vIcon = L.divIcon({
                    className: '',
                    html: `<div style="width:24px;height:24px;border-radius:4px;background:${pinColor};color:#fff;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;border:2px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,0.3);">${idx + 1}</div>`,
                    iconSize: [24, 24],
                    iconAnchor: [12, 12]
                });
                L.marker([v.lat, v.lon], { icon: vIcon })
                    .bindPopup(`<b>#${idx + 1} ${escapeHtml(v.nama_toko)}</b><br>Jadwal: ${escapeHtml(v.jadwal)}<br>IN: ${v.ci_time || '-'} | OUT: ${v.co_time || '-'}${v.catatan ? '<br><small>' + escapeHtml(v.catatan) + '</small>' : ''}`)
                    .addTo(trailLayerGroup);
            });

            if (boundsPts.length > 0) {
                map.fitBounds(L.latLngBounds(boundsPts).pad(0.2));
            }
        } catch (err) {
            document.getElementById('ltTrailStats').textContent = 'Gagal mengambil data rute.';
        }
    }

    function closeTrail() {
        activeTrailSalesId = null;
        trailLayerGroup.clearLayers();
        document.getElementById('ltTrailBar').classList.remove('show');
        document.getElementById('ltLegendCard').classList.remove('hidden');
    }

    fetchLiveLocations(true);
    setInterval(() => fetchLiveLocations(false), 12000);
  </script>
</body>
</html>
