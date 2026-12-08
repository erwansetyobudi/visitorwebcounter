<?php
/**
 * Visitor Web Counter Statistik
 * @author Erwan Setyo Budi
 */

defined('INDEX_AUTH') OR die('Direct access not allowed!');

require LIB . 'ip_based_access.inc.php';
do_checkIP('smc');
do_checkIP('smc-reporting');

require SB . 'admin/default/session.inc.php';
require SB . 'admin/default/session_check.inc.php';
require_once __DIR__ . '/helper.php';

use SLiMS\DB;

if (!utility::havePrivilege('reporting', 'r')) {
    die('<div class="errorBox">' . __('You don\'t have enough privileges to view this section') . '</div>');
}

$db        = DB::getInstance();
$pluginId  = htmlspecialchars($_GET['id'] ?? '', ENT_QUOTES, 'UTF-8');
$pluginMod = htmlspecialchars($_GET['mod'] ?? 'reporting', ENT_QUOTES, 'UTF-8');
$baseUrl   = $_SERVER['PHP_SELF'] . '?mod=' . $pluginMod . '&id=' . $pluginId;

// Filter tanggal & bot
$startDate  = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['start_date'] ?? '') ? $_GET['start_date'] : date('Y-m-d', strtotime('-29 days'));
$endDate    = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['end_date'] ?? '') ? $_GET['end_date'] : date('Y-m-d');
$excludeBot = isset($_GET['exclude_bot']) && $_GET['exclude_bot'] === '1';

$startDateTime = $startDate . ' 00:00:00';
$endDateTime   = $endDate . ' 23:59:59';

// Cek kolom baru
$hasGeoColumns = (bool)$db->query("SHOW COLUMNS FROM `vistor_log` LIKE 'country_code'")->fetch();

// Klausa filter bot
$botCondition = ($hasGeoColumns && $excludeBot) ? " AND (`device_type` IS NULL OR `device_type` != 'Bot') " : "";

// ============================================================================
// HANDLER EKSPOR CSV / EXCEL (Dijalankan sebelum output HTML apa pun)
// ============================================================================
if (isset($_GET['export']) && in_array($_GET['export'], ['summary', 'raw'], true)) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $exportType = $_GET['export'];
    $filename   = 'statistik_opac_' . $exportType . '_' . $startDate . '_sd_' . $endDate . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    // UTF-8 BOM agar Excel membaca karakter & pemisah dengan benar
    fwrite($out, "\xEF\xBB\xBF");
    $delimiter = ';';

    if ($exportType === 'summary') {
        fputcsv($out, ['LAPORAN STATISTIK PENGUNJUNG WEB OPAC'], $delimiter);
        fputcsv($out, ['Periode', $startDate . ' s/d ' . $endDate], $delimiter);
        fputcsv($out, ['Filter Bot', $excludeBot ? 'Tanpa Bot (Hanya Manusia)' : 'Semua Trafik (Termasuk Bot)'], $delimiter);
        fputcsv($out, [], $delimiter);

        // Bagian 1: Ringkasan Harian
        fputcsv($out, ['A. RINGKASAN KUNJUNGAN HARIAN'], $delimiter);
        fputcsv($out, ['Tanggal', 'Total Hits', 'Sesi Pengunjung Unik'], $delimiter);
        $stmtExpDaily = $db->prepare("
            SELECT DATE(`inputdate`) AS tgl, COUNT(*) AS hits, COUNT(DISTINCT `uniqueuserid`) AS unik
            FROM `vistor_log`
            WHERE `inputdate` BETWEEN ? AND ? $botCondition
            GROUP BY DATE(`inputdate`)
            ORDER BY tgl ASC
        ");
        $stmtExpDaily->execute([$startDateTime, $endDateTime]);
        foreach ($stmtExpDaily->fetchAll(PDO::FETCH_ASSOC) as $r) {
            fputcsv($out, [$r['tgl'], $r['hits'], $r['unik']], $delimiter);
        }

        // Bagian 2: Ringkasan Negara
        if ($hasGeoColumns) {
            fputcsv($out, [], $delimiter);
            fputcsv($out, ['B. DISTRIBUSI NEGARA PENGUNJUNG'], $delimiter);
            fputcsv($out, ['Kode Negara', 'Nama Negara', 'Sesi Unik', 'Total Hits'], $delimiter);
            $stmtExpGeo = $db->prepare("
                SELECT 
                    COALESCE(NULLIF(`country_code`, ''), 'UN') AS code,
                    COALESCE(NULLIF(`country_name`, ''), 'Tidak Diketahui') AS name,
                    COUNT(DISTINCT `uniqueuserid`) AS unik,
                    COUNT(*) AS hits
                FROM `vistor_log`
                WHERE `inputdate` BETWEEN ? AND ? $botCondition
                GROUP BY code, name
                ORDER BY hits DESC
            ");
            $stmtExpGeo->execute([$startDateTime, $endDateTime]);
            foreach ($stmtExpGeo->fetchAll(PDO::FETCH_ASSOC) as $g) {
                fputcsv($out, [$g['code'], $g['name'], $g['unik'], $g['hits']], $delimiter);
            }
        }
    } else {
        // Ekspor Log Mentah Detail
        if ($hasGeoColumns) {
            fputcsv($out, ['ID', 'Waktu Akses', 'ID Sesi', 'Alamat IP', 'Kode Negara', 'Negara', 'Browser', 'OS', 'Perangkat', 'Aktivitas', 'Input / Kata Kunci'], $delimiter);
            $stmtRaw = $db->prepare("
                SELECT `id`, `inputdate`, `uniqueuserid`, `ip_address`, `country_code`, `country_name`, `browser`, `os`, `device_type`, `activity`, `input`
                FROM `vistor_log`
                WHERE `inputdate` BETWEEN ? AND ? $botCondition
                ORDER BY `id` DESC
            ");
            $stmtRaw->execute([$startDateTime, $endDateTime]);
            while ($row = $stmtRaw->fetch(PDO::FETCH_NUM)) {
                fputcsv($out, $row, $delimiter);
            }
        } else {
            fputcsv($out, ['ID', 'Waktu Akses', 'ID Sesi', 'Aktivitas', 'Input / Kata Kunci'], $delimiter);
            $stmtRaw = $db->prepare("
                SELECT `id`, `inputdate`, `uniqueuserid`, `activity`, `input`
                FROM `vistor_log`
                WHERE `inputdate` BETWEEN ? AND ?
                ORDER BY `id` DESC
            ");
            $stmtRaw->execute([$startDateTime, $endDateTime]);
            while ($row = $stmtRaw->fetch(PDO::FETCH_NUM)) {
                fputcsv($out, $row, $delimiter);
            }
        }
    }

    fclose($out);
    exit();
}

// ============================================================================
// BACKFILL OTOMATIS DATA NEGARA LAMA YANG MASIH 'UN'
// ============================================================================
if ($hasGeoColumns) {
    $stmtUn = $db->query("SELECT DISTINCT `ip_address` FROM `vistor_log` WHERE (`country_code` = 'UN' OR `country_code` IS NULL OR `country_code` = '') AND `ip_address` IS NOT NULL AND `ip_address` != '' LIMIT 25");
    $unIps = $stmtUn->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($unIps)) {
        $updStmt = $db->prepare("UPDATE `vistor_log` SET `country_code` = ?, `country_name` = ? WHERE `ip_address` = ?");
        foreach ($unIps as $uIp) {
            $resolved = vwc_resolve_country($uIp);
            if ($resolved['code'] !== 'UN') {
                $updStmt->execute([$resolved['code'], $resolved['name'], $uIp]);
            }
        }
    }
}

// 1. Ringkasan KPI
$stmtKpi = $db->prepare("
    SELECT 
        COUNT(*) AS total_hits,
        COUNT(DISTINCT uniqueuserid) AS unique_visitors,
        SUM(CASE WHEN activity IN ('search', 'advance') THEN 1 ELSE 0 END) AS total_search
    FROM `vistor_log`
    WHERE `inputdate` BETWEEN ? AND ? $botCondition
");
$stmtKpi->execute([$startDateTime, $endDateTime]);
$kpi = $stmtKpi->fetch(PDO::FETCH_ASSOC) ?: ['total_hits' => 0, 'unique_visitors' => 0, 'total_search' => 0];

// 2. Tren Harian
$stmtDaily = $db->prepare("
    SELECT 
        DATE(`inputdate`) AS tgl,
        COUNT(*) AS hits,
        COUNT(DISTINCT uniqueuserid) AS unik
    FROM `vistor_log`
    WHERE `inputdate` BETWEEN ? AND ? $botCondition
    GROUP BY DATE(`inputdate`)
    ORDER BY tgl ASC
");
$stmtDaily->execute([$startDateTime, $endDateTime]);
$dailyRows = $stmtDaily->fetchAll(PDO::FETCH_ASSOC);

// 3. Statistik Negara
$countryRows = [];
if ($hasGeoColumns) {
    $stmtCountry = $db->prepare("
        SELECT 
            COALESCE(NULLIF(`country_code`, ''), 'UN') AS code,
            COALESCE(NULLIF(`country_name`, ''), 'Tidak Diketahui') AS name,
            COUNT(*) AS hits,
            COUNT(DISTINCT `uniqueuserid`) AS unik
        FROM `vistor_log`
        WHERE `inputdate` BETWEEN ? AND ? $botCondition
        GROUP BY code, name
        ORDER BY hits DESC
        LIMIT 15
    ");
    $stmtCountry->execute([$startDateTime, $endDateTime]);
    $countryRows = $stmtCountry->fetchAll(PDO::FETCH_ASSOC);
}

// 4. Statistik Aktivitas OPAC
$stmtAct = $db->prepare("
    SELECT COALESCE(NULLIF(`activity`, ''), 'opac') AS act, COUNT(*) AS total
    FROM `vistor_log`
    WHERE `inputdate` BETWEEN ? AND ? $botCondition
    GROUP BY act
    ORDER BY total DESC
");
$stmtAct->execute([$startDateTime, $endDateTime]);
$actRows = $stmtAct->fetchAll(PDO::FETCH_ASSOC);

$actLabelsMap = [
    'opac'    => 'Beranda OPAC',
    'search'  => 'Pencarian Sederhana',
    'advance' => 'Pencarian Spesifik',
    'page'    => 'Halaman Informasi'
];

// 5. Statistik Browser
$browserRows = [];
if ($hasGeoColumns) {
    $stmtBrowser = $db->prepare("
        SELECT COALESCE(NULLIF(`browser`, ''), 'Tidak Terdeteksi') AS bname, COUNT(*) AS total
        FROM `vistor_log`
        WHERE `inputdate` BETWEEN ? AND ? $botCondition
        GROUP BY bname
        ORDER BY total DESC
        LIMIT 8
    ");
    $stmtBrowser->execute([$startDateTime, $endDateTime]);
    $browserRows = $stmtBrowser->fetchAll(PDO::FETCH_ASSOC);
}

// 6. Top Kata Kunci Pencarian
$stmtKeywords = $db->prepare("
    SELECT `input` AS keyword, COUNT(*) AS total
    FROM `vistor_log`
    WHERE `activity` = 'search' AND `input` IS NOT NULL AND `input` != '' AND `inputdate` BETWEEN ? AND ? $botCondition
    GROUP BY `input`
    ORDER BY total DESC
    LIMIT 10
");
$stmtKeywords->execute([$startDateTime, $endDateTime]);
$keywordRows = $stmtKeywords->fetchAll(PDO::FETCH_ASSOC);

// URL Ekspor sesuai filter aktif
$exportQueryPrefix = $baseUrl . '&start_date=' . urlencode($startDate) . '&end_date=' . urlencode($endDate) . ($excludeBot ? '&exclude_bot=1' : '');
$palette = ['#2563eb', '#10b981', '#f59e0b', '#8b5cf6', '#ef4444', '#06b6d4', '#ec4899', '#14b8a6', '#f97316', '#64748b'];
?>

<style>
    .vwc-container { padding: 15px; }
    .vwc-filter-bar { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 15px; margin-bottom: 20px; display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end; justify-content: space-between; }
    .vwc-filter-left { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; }
    .vwc-export-group { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .vwc-filter-item label { display: block; font-size: 12px; font-weight: 600; color: #475569; margin-bottom: 4px; }
    .vwc-check-label { display: flex !important; align-items: center; gap: 6px; padding: 8px 12px; background: #fff; border: 1px solid #cbd5e1; border-radius: 6px; cursor: pointer; margin-bottom: 0 !important; font-size: 13px !important; }
    .vwc-kpi-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; margin-bottom: 20px; }
    .vwc-kpi-card { background: #ffffff; border: 1px solid #e2e8f0; border-left: 4px solid #2563eb; border-radius: 8px; padding: 16px 18px; box-shadow: 0 1px 2px rgba(0,0,0,0.04); }
    .vwc-kpi-card.green { border-left-color: #10b981; }
    .vwc-kpi-card.amber { border-left-color: #f59e0b; }
    .vwc-kpi-card.purple { border-left-color: #8b5cf6; }
    .vwc-kpi-label { font-size: 12px; color: #64748b; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px; }
    .vwc-kpi-value { font-size: 26px; font-weight: 700; color: #0f172a; }
    .vwc-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap: 20px; margin-bottom: 20px; }
    .vwc-panel { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 18px; box-shadow: 0 1px 2px rgba(0,0,0,0.04); margin-bottom: 20px; }
    .vwc-panel-title { font-size: 15px; font-weight: 700; color: #1e293b; margin: 0 0 14px 0; padding-bottom: 10px; border-bottom: 1px solid #f1f5f9; }
    .vwc-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .vwc-table th { background: #f1f5f9; color: #334155; font-weight: 600; padding: 10px 12px; text-align: left; border-bottom: 2px solid #e2e8f0; }
    .vwc-table td { padding: 9px 12px; border-bottom: 1px solid #f1f5f9; color: #1e293b; }
    .vwc-table tr:hover td { background: #f8fafc; }
    .vwc-code-badge { display: inline-block; background: #e0f2fe; color: #0369a1; font-weight: 700; font-size: 11px; padding: 2px 7px; border-radius: 4px; }
    .vwc-bar-bg { background: #e2e8f0; border-radius: 99px; height: 8px; width: 100%; overflow: hidden; }
    .vwc-bar-fill { background: #2563eb; height: 100%; border-radius: 99px; transition: width 0.4s ease; }
    .vwc-hbar-list { display: flex; flex-direction: column; gap: 12px; }
    .vwc-hbar-item { display: flex; flex-direction: column; gap: 4px; }
    .vwc-hbar-head { display: flex; justify-content: space-between; font-size: 13px; font-weight: 600; color: #334155; }
    .vwc-hbar-track { background: #f1f5f9; border-radius: 6px; height: 14px; overflow: hidden; }
    .vwc-hbar-bar { height: 100%; border-radius: 6px; }
    .vwc-donut-wrap { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 24px; padding: 10px 0; }
    .vwc-legend { display: flex; flex-direction: column; gap: 10px; min-width: 180px; }
    .vwc-legend-item { display: flex; align-items: center; justify-content: space-between; gap: 12px; font-size: 13px; }
    .vwc-legend-dot { width: 12px; height: 12px; border-radius: 3px; display: inline-block; margin-right: 6px; }
    .vwc-svg-box { width: 100%; overflow-x: auto; }
    .vwc-svg-legend { display: flex; gap: 18px; justify-content: center; margin-bottom: 8px; font-size: 12px; font-weight: 600; color: #475569; }
</style>

<div class="per_title">
    <h2>Statistik Pengunjung Web & Geografis</h2>
</div>

<div class="vwc-container">
    <!-- Filter Tanggal, Filter Bot & Tombol Ekspor -->
    <div class="vwc-filter-bar">
        <form id="vwcFilterForm" method="get" action="<?= $_SERVER['PHP_SELF'] ?>" class="vwc-filter-left">
            <input type="hidden" name="id" value="<?= $pluginId ?>">
            <input type="hidden" name="mod" value="<?= $pluginMod ?>">
            <div class="vwc-filter-item">
                <label for="start_date">Tanggal Mulai</label>
                <input type="date" id="start_date" name="start_date" class="form-control" value="<?= $startDate ?>">
            </div>
            <div class="vwc-filter-item">
                <label for="end_date">Tanggal Akhir</label>
                <input type="date" id="end_date" name="end_date" class="form-control" value="<?= $endDate ?>">
            </div>
            <?php if ($hasGeoColumns): ?>
            <div class="vwc-filter-item">
                <label> </label>
                <label class="vwc-check-label">
                    <input type="checkbox" name="exclude_bot" value="1" <?= $excludeBot ? 'checked' : '' ?>>
                    Sembunyikan Bot
                </label>
            </div>
            <?php endif; ?>
            <div class="vwc-filter-item">
                <button type="submit" class="btn btn-primary">Tampilkan</button>
                <button type="button" id="vwcResetBtn" class="btn btn-default">Reset</button>
            </div>
        </form>

        <!-- Tombol Ekspor CSV/Excel (notAJAX + target _blank agar bypass simbioAJAX) -->
        <div class="vwc-export-group">
            <a href="<?= $exportQueryPrefix ?>&export=summary" target="_blank" class="btn btn-success notAJAX">
                <i class="fa fa-file-excel-o"></i> Ekspor Ringkasan (CSV)
            </a>
            <a href="<?= $exportQueryPrefix ?>&export=raw" target="_blank" class="btn btn-info notAJAX">
                <i class="fa fa-download"></i> Ekspor Log Detail (CSV)
            </a>
        </div>
    </div>

    <!-- Ringkasan KPI -->
    <div class="vwc-kpi-row">
        <div class="vwc-kpi-card">
            <div class="vwc-kpi-label">Total Kunjungan (Hits)</div>
            <div class="vwc-kpi-value"><?= number_format((int)$kpi['total_hits']) ?></div>
        </div>
        <div class="vwc-kpi-card green">
            <div class="vwc-kpi-label">Sesi Pengunjung Unik</div>
            <div class="vwc-kpi-value"><?= number_format((int)$kpi['unique_visitors']) ?></div>
        </div>
        <div class="vwc-kpi-card amber">
            <div class="vwc-kpi-label">Total Aktivitas Pencarian</div>
            <div class="vwc-kpi-value"><?= number_format((int)$kpi['total_search']) ?></div>
        </div>
        <div class="vwc-kpi-card purple">
            <div class="vwc-kpi-label">Negara Pengunjung Terbanyak</div>
            <div class="vwc-kpi-value" style="font-size: 19px; padding-top: 5px;">
                <?= htmlspecialchars($countryRows[0]['name'] ?? 'Belum Tersedia') ?>
            </div>
        </div>
    </div>

    <!-- Grafik 1: Tren Kunjungan Harian -->
    <div class="vwc-panel">
        <h3 class="vwc-panel-title">Grafik Tren Kunjungan Harian (<?= date('d/m/Y', strtotime($startDate)) ?> – <?= date('d/m/Y', strtotime($endDate)) ?>)</h3>
        <?php if (empty($dailyRows)): ?>
            <p style="text-align:center; color:#64748b; padding:30px 0;">Belum ada data kunjungan pada periode ini.</p>
        <?php else: ?>
            <?php
            $svgW = 920; $svgH = 260;
            $padL = 48; $padR = 24; $padT = 20; $padB = 38;
            $plotW = $svgW - $padL - $padR;
            $plotH = $svgH - $padT - $padB;

            $maxVal = 1;
            foreach ($dailyRows as $dr) {
                if ((int)$dr['hits'] > $maxVal) $maxVal = (int)$dr['hits'];
            }
            $yMax = (int)(ceil($maxVal / 5) * 5);
            if ($yMax < 5) $yMax = 5;

            $countPts = count($dailyRows);
            $hitsPts = []; $unikPts = [];
            foreach ($dailyRows as $i => $dr) {
                $x = $countPts === 1 ? ($padL + $plotW / 2) : ($padL + ($i / ($countPts - 1)) * $plotW);
                $yH = $padT + $plotH - (((int)$dr['hits'] / $yMax) * $plotH);
                $yU = $padT + $plotH - (((int)$dr['unik'] / $yMax) * $plotH);
                $hitsPts[] = ['x' => round($x, 1), 'y' => round($yH, 1), 'val' => (int)$dr['hits'], 'lbl' => date('d M', strtotime($dr['tgl']))];
                $unikPts[] = ['x' => round($x, 1), 'y' => round($yU, 1), 'val' => (int)$dr['unik'], 'lbl' => date('d M', strtotime($dr['tgl']))];
            }

            $polyHits = implode(' ', array_map(fn($p) => "{$p['x']},{$p['y']}", $hitsPts));
            $polyUnik = implode(' ', array_map(fn($p) => "{$p['x']},{$p['y']}", $unikPts));
            $firstX   = $hitsPts[0]['x'];
            $lastX    = $hitsPts[$countPts - 1]['x'];
            $baseY    = $padT + $plotH;
            $areaHits = "{$firstX},{$baseY} {$polyHits} {$lastX},{$baseY}";
            ?>
            <div class="vwc-svg-legend">
                <span><i class="vwc-legend-dot" style="background:#2563eb;"></i> Total Hits</span>
                <span><i class="vwc-legend-dot" style="background:#10b981;"></i> Sesi Unik</span>
            </div>
            <div class="vwc-svg-box">
                <svg viewBox="0 0 <?= $svgW ?> <?= $svgH ?>" style="width:100%; height:260px; display:block;">
                    <?php for ($g = 0; $g <= 4; $g++): 
                        $gy = $padT + ($plotH * $g / 4);
                        $gVal = (int)round($yMax * (4 - $g) / 4);
                    ?>
                        <line x1="<?= $padL ?>" y1="<?= $gy ?>" x2="<?= $svgW - $padR ?>" y2="<?= $gy ?>" stroke="#e2e8f0" stroke-dasharray="4 4"/>
                        <text x="<?= $padL - 8 ?>" y="<?= $gy + 4 ?>" text-anchor="end" font-size="11" fill="#64748b"><?= $gVal ?></text>
                    <?php endfor; ?>

                    <?php if ($countPts > 1): ?>
                        <polygon points="<?= $areaHits ?>" fill="rgba(37,99,235,0.10)"/>
                        <polyline fill="none" stroke="#2563eb" stroke-width="2.5" points="<?= $polyHits ?>"/>
                        <polyline fill="none" stroke="#10b981" stroke-width="2.5" points="<?= $polyUnik ?>"/>
                    <?php endif; ?>

                    <?php 
                    $step = max(1, (int)ceil($countPts / 12));
                    foreach ($hitsPts as $idx => $pt): 
                        $uPt = $unikPts[$idx];
                    ?>
                        <circle cx="<?= $pt['x'] ?>" cy="<?= $pt['y'] ?>" r="4" fill="#2563eb">
                            <title><?= $pt['lbl'] ?>: <?= $pt['val'] ?> Hits</title>
                        </circle>
                        <circle cx="<?= $uPt['x'] ?>" cy="<?= $uPt['y'] ?>" r="4" fill="#10b981">
                            <title><?= $uPt['lbl'] ?>: <?= $uPt['val'] ?> Sesi Unik</title>
                        </circle>
                        <?php if ($idx % $step === 0 || $idx === $countPts - 1): ?>
                            <text x="<?= $pt['x'] ?>" y="<?= $svgH - 12 ?>" text-anchor="middle" font-size="11" fill="#64748b"><?= $pt['lbl'] ?></text>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </svg>
            </div>
        <?php endif; ?>
    </div>

    <!-- Grafik 2 & 3: Top 10 Negara & Proporsi Aktivitas -->
    <div class="vwc-grid-2">
        <div class="vwc-panel" style="margin-bottom:0;">
            <h3 class="vwc-panel-title">Grafik Top 10 Negara Pengunjung</h3>
            <?php if (empty($countryRows)): ?>
                <p style="text-align:center; color:#64748b; padding:30px 0;">Belum ada data negara.</p>
            <?php else: ?>
                <?php
                $topCountries = array_slice($countryRows, 0, 10);
                $maxCountryHits = max(1, (int)$topCountries[0]['hits']);
                ?>
                <div class="vwc-hbar-list">
                    <?php foreach ($topCountries as $i => $c): 
                        $wPct = round(((int)$c['hits'] / $maxCountryHits) * 100, 1);
                        $barColor = $palette[$i % count($palette)];
                    ?>
                    <div class="vwc-hbar-item">
                        <div class="vwc-hbar-head">
                            <span><span class="vwc-code-badge"><?= htmlspecialchars($c['code']) ?></span> <?= htmlspecialchars($c['name']) ?></span>
                            <span><?= number_format((int)$c['hits']) ?> hits (<?= number_format((int)$c['unik']) ?> unik)</span>
                        </div>
                        <div class="vwc-hbar-track">
                            <div class="vwc-hbar-bar" style="width: <?= $wPct ?>%; background: <?= $barColor ?>;"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="vwc-panel" style="margin-bottom:0;">
            <h3 class="vwc-panel-title">Grafik Proporsi Aktivitas OPAC</h3>
            <?php if (empty($actRows)): ?>
                <p style="text-align:center; color:#64748b; padding:30px 0;">Belum ada data aktivitas.</p>
            <?php else: ?>
                <?php
                $sumAct = max(1, array_sum(array_column($actRows, 'total')));
                $radius = 70;
                $circumference = 2 * M_PI * $radius;
                $offset = 0;
                ?>
                <div class="vwc-donut-wrap">
                    <svg width="190" height="190" viewBox="0 0 190 190">
                        <?php foreach ($actRows as $i => $a):
                            $val = (int)$a['total'];
                            $segLen = ($val / $sumAct) * $circumference;
                            $segColor = $palette[$i % count($palette)];
                        ?>
                            <circle r="<?= $radius ?>" cx="95" cy="95" fill="transparent"
                                stroke="<?= $segColor ?>" stroke-width="26"
                                stroke-dasharray="<?= round($segLen, 2) ?> <?= round($circumference, 2) ?>"
                                stroke-dashoffset="<?= round(-$offset, 2) ?>"
                                transform="rotate(-90 95 95)">
                                <title><?= htmlspecialchars($actLabelsMap[$a['act']] ?? ucfirst($a['act'])) ?>: <?= number_format($val) ?></title>
                            </circle>
                        <?php 
                            $offset += $segLen;
                        endforeach; 
                        ?>
                        <text x="95" y="92" text-anchor="middle" font-size="18" font-weight="700" fill="#0f172a"><?= number_format($sumAct) ?></text>
                        <text x="95" y="110" text-anchor="middle" font-size="11" fill="#64748b">Total Hits</text>
                    </svg>
                    <div class="vwc-legend">
                        <?php foreach ($actRows as $i => $a):
                            $label = $actLabelsMap[$a['act']] ?? ucfirst($a['act']);
                            $pct = round(((int)$a['total'] / $sumAct) * 100, 1);
                            $segColor = $palette[$i % count($palette)];
                        ?>
                        <div class="vwc-legend-item">
                            <span><i class="vwc-legend-dot" style="background: <?= $segColor ?>;"></i><?= htmlspecialchars($label) ?></span>
                            <strong><?= number_format((int)$a['total']) ?> (<?= $pct ?>%)</strong>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Grafik 4 & Kata Kunci Populer -->
    <div class="vwc-grid-2" style="margin-top: 20px;">
        <div class="vwc-panel" style="margin-bottom:0;">
            <h3 class="vwc-panel-title">Grafik Peramban (Browser) Pengunjung</h3>
            <?php if (empty($browserRows)): ?>
                <p style="text-align:center; color:#64748b; padding:30px 0;">Belum ada data peramban.</p>
            <?php else: ?>
                <?php $maxBrowser = max(1, (int)$browserRows[0]['total']); ?>
                <div class="vwc-hbar-list">
                    <?php foreach ($browserRows as $i => $br):
                        $bPct = round(((int)$br['total'] / $maxBrowser) * 100, 1);
                    ?>
                    <div class="vwc-hbar-item">
                        <div class="vwc-hbar-head">
                            <span><?= htmlspecialchars($br['bname']) ?></span>
                            <span><?= number_format((int)$br['total']) ?></span>
                        </div>
                        <div class="vwc-hbar-track">
                            <div class="vwc-hbar-bar" style="width: <?= $bPct ?>%; background: #06b6d4;"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="vwc-panel" style="margin-bottom:0;">
            <h3 class="vwc-panel-title">10 Kata Kunci Pencarian Terpopuler</h3>
            <table class="vwc-table">
                <thead>
                    <tr>
                        <th style="width:45px;">No</th>
                        <th>Kata Kunci</th>
                        <th style="width:90px;">Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($keywordRows)): ?>
                        <tr><td colspan="3" style="text-align:center;">Belum ada riwayat pencarian pada periode ini.</td></tr>
                    <?php else: ?>
                        <?php foreach ($keywordRows as $i => $kw): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= htmlspecialchars($kw['keyword']) ?></td>
                            <td><strong><?= number_format((int)$kw['total']) ?></strong></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Tabel Rincian Statistik Negara -->
    <div class="vwc-panel" style="margin-top: 20px;">
        <h3 class="vwc-panel-title">Laporan Rincian Kunjungan Berdasarkan Negara</h3>
        <table class="vwc-table">
            <thead>
                <tr>
                    <th style="width: 50px;">No</th>
                    <th style="width: 80px;">Kode</th>
                    <th>Nama Negara</th>
                    <th>Sesi Unik</th>
                    <th>Total Hits</th>
                    <th style="width: 200px;">Proporsi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($countryRows)): ?>
                    <tr><td colspan="6" style="text-align:center;">Belum ada data negara yang tercatat pada periode ini.</td></tr>
                <?php else: ?>
                    <?php
                    $totalAllHits = max(1, (int)$kpi['total_hits']);
                    foreach ($countryRows as $idx => $cRow):
                        $percent = round(($cRow['hits'] / $totalAllHits) * 100, 1);
                    ?>
                    <tr>
                        <td><?= $idx + 1 ?></td>
                        <td><span class="vwc-code-badge"><?= htmlspecialchars($cRow['code']) ?></span></td>
                        <td><strong><?= htmlspecialchars($cRow['name']) ?></strong></td>
                        <td><?= number_format((int)$cRow['unik']) ?></td>
                        <td><?= number_format((int)$cRow['hits']) ?></td>
                        <td>
                            <div style="display:flex; align-items:center; gap:8px;">
                                <div class="vwc-bar-bg"><div class="vwc-bar-fill" style="width: <?= min(100, $percent) ?>%;"></div></div>
                                <span style="min-width:42px; font-weight:600;"><?= $percent ?>%</span>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script type="text/javascript">
(function($) {
    $(document).ready(function() {
        // Intercept submit form filter agar dimuat di dalam #mainContent via simbioAJAX
        $('#vwcFilterForm').on('submit', function(e) {
            e.preventDefault();
            var targetUrl = $(this).attr('action') + '?' + $(this).serialize();
            if ($('#mainContent').length && typeof $('#mainContent').simbioAJAX === 'function') {
                $('#mainContent').simbioAJAX(targetUrl);
            } else {
                window.location.href = targetUrl;
            }
        });

        // Tombol Reset via simbioAJAX
        $('#vwcResetBtn').on('click', function(e) {
            e.preventDefault();
            var resetUrl = '<?= $baseUrl ?>';
            if ($('#mainContent').length && typeof $('#mainContent').simbioAJAX === 'function') {
                $('#mainContent').simbioAJAX(resetUrl);
            } else {
                window.location.href = resetUrl;
            }
        });
    });
})(jQuery);
</script>
