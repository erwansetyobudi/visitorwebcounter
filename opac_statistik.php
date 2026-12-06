<?php
/**
 * Halaman Statistik Pengunjung Publik di OPAC (?p=visitorwebcounter)
 * 100% Native SVG Charts - Tanpa CDN Eksternal
 */

defined('INDEX_AUTH') OR die('Direct access not allowed!');

use SLiMS\DB;

$db = DB::getInstance();

// Set judul halaman OPAC
$page_title = __('Statistik Pengunjung Web & Geografis');

// Cek kolom geo
$hasGeo = (bool)$db->query("SHOW COLUMNS FROM `vistor_log` LIKE 'country_code'")->fetch();

// Ringkasan Waktu
$today     = date('Y-m-d');
$thisMonth = date('Y-m');
$thisYear  = date('Y');

$statToday = (int)($db->query("SELECT COUNT(*) FROM `vistor_log` WHERE DATE(`inputdate`) = '$today'")->fetchColumn() ?: 0);
$statMonth = (int)($db->query("SELECT COUNT(*) FROM `vistor_log` WHERE DATE_FORMAT(`inputdate`, '%Y-%m') = '$thisMonth'")->fetchColumn() ?: 0);
$statYear  = (int)($db->query("SELECT COUNT(*) FROM `vistor_log` WHERE YEAR(`inputdate`) = '$thisYear'")->fetchColumn() ?: 0);
$statTotal = (int)($db->query("SELECT COUNT(*) FROM `vistor_log`")->fetchColumn() ?: 0);
$statUnik  = (int)($db->query("SELECT COUNT(DISTINCT `uniqueuserid`) FROM `vistor_log`")->fetchColumn() ?: 0);

// Tren 14 Hari Terakhir
$start14 = date('Y-m-d 00:00:00', strtotime('-13 days'));
$dailyRows = $db->query("
    SELECT DATE(`inputdate`) AS tgl, COUNT(*) AS hits, COUNT(DISTINCT `uniqueuserid`) AS unik
    FROM `vistor_log`
    WHERE `inputdate` >= '$start14'
    GROUP BY DATE(`inputdate`)
    ORDER BY tgl ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Top 10 Negara
$countryRows = [];
if ($hasGeo) {
    $countryRows = $db->query("
        SELECT 
            COALESCE(NULLIF(`country_code`, ''), 'UN') AS code,
            COALESCE(NULLIF(`country_name`, ''), 'Tidak Diketahui') AS name,
            COUNT(*) AS hits,
            COUNT(DISTINCT `uniqueuserid`) AS unik
        FROM `vistor_log`
        GROUP BY code, name
        ORDER BY hits DESC
        LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);
}

// Top 8 Judul Koleksi Dilihat (dari activity = page & input LIKE 'show_detail%')
$popularBooks = [];
$detailLogs = $db->query("
    SELECT `querystring`, COUNT(*) AS views
    FROM `vistor_log`
    WHERE `input` LIKE 'show_detail%' AND `querystring` IS NOT NULL
    GROUP BY `querystring`
    ORDER BY views DESC
    LIMIT 20
")->fetchAll(PDO::FETCH_ASSOC);

if (!empty($detailLogs)) {
    $bookViews = [];
    foreach ($detailLogs as $dl) {
        $qs = json_decode($dl['querystring'], true);
        if (!empty($qs['id']) && is_numeric($qs['id'])) {
            $bid = (int)$qs['id'];
            $bookViews[$bid] = ($bookViews[$bid] ?? 0) + (int)$dl['views'];
        }
    }
    arsort($bookViews);
    $topIds = array_slice(array_keys($bookViews), 0, 8);
    if (!empty($topIds)) {
        $inClause = implode(',', $topIds);
        $bStmt = $db->query("SELECT `biblio_id`, `title`, `publish_year` FROM `biblio` WHERE `biblio_id` IN ($inClause)");
        $bMap = [];
        foreach ($bStmt->fetchAll(PDO::FETCH_ASSOC) as $b) {
            $bMap[(int)$b['biblio_id']] = $b;
        }
        foreach ($topIds as $tid) {
            if (isset($bMap[$tid])) {
                $popularBooks[] = [
                    'biblio_id' => $tid,
                    'title'     => $bMap[$tid]['title'],
                    'year'      => $bMap[$tid]['publish_year'],
                    'views'     => $bookViews[$tid]
                ];
            }
        }
    }
}

$palette = ['#2563eb', '#10b981', '#f59e0b', '#8b5cf6', '#ef4444', '#06b6d4', '#ec4899', '#14b8a6', '#f97316', '#64748b'];
?>

<style>
    .vwc-opac-wrap { max-width: 1140px; margin: 25px auto; padding: 0 15px; }
    .vwc-opac-header { margin-bottom: 22px; border-bottom: 2px solid #e2e8f0; padding-bottom: 12px; }
    .vwc-opac-header h2 { font-size: 24px; font-weight: 700; color: #1e293b; margin: 0 0 6px 0; }
    .vwc-opac-header p { color: #64748b; margin: 0; font-size: 14px; }
    .vwc-opac-kpi { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; margin-bottom: 22px; }
    .vwc-opac-stat { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; text-align: center; box-shadow: 0 2px 6px rgba(0,0,0,0.03); }
    .vwc-opac-stat .num { font-size: 26px; font-weight: 800; color: #2563eb; line-height: 1.2; }
    .vwc-opac-stat .lbl { font-size: 12px; color: #64748b; margin-top: 4px; font-weight: 600; text-transform: uppercase; }
    .vwc-opac-box { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 20px; margin-bottom: 20px; box-shadow: 0 2px 6px rgba(0,0,0,0.03); }
    .vwc-opac-box h3 { font-size: 16px; font-weight: 700; color: #1e293b; margin: 0 0 15px 0; padding-bottom: 10px; border-bottom: 1px solid #f1f5f9; }
    .vwc-opac-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 20px; }
    .vwc-hbar-item { margin-bottom: 12px; }
    .vwc-hbar-top { display: flex; justify-content: space-between; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 4px; }
    .vwc-hbar-bg { background: #f1f5f9; height: 12px; border-radius: 6px; overflow: hidden; }
    .vwc-hbar-fill { height: 100%; border-radius: 6px; }
    .vwc-code { background: #e0f2fe; color: #0369a1; font-size: 11px; font-weight: 700; padding: 2px 6px; border-radius: 4px; margin-right: 6px; }
    .vwc-book-list { list-style: none; padding: 0; margin: 0; }
    .vwc-book-list li { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; padding: 9px 0; border-bottom: 1px solid #f1f5f9; font-size: 13px; }
    .vwc-book-list li:last-child { border-bottom: none; }
    .vwc-book-list a { color: #1e293b; font-weight: 600; text-decoration: none; }
    .vwc-book-list a:hover { color: #2563eb; }
    .vwc-views-pill { background: #f1f5f9; color: #475569; font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 12px; white-space: nowrap; }
</style>

<div class="vwc-opac-wrap">
    <div class="vwc-opac-header">
        <h2>Statistik Kunjungan & Jangkauan OPAC</h2>
        <p>Data trafik kunjungan daring dan sebaran geografis pemustaka secara real-time.</p>
    </div>

    <!-- Kartu Statistik -->
    <div class="vwc-opac-kpi">
        <div class="vwc-opac-stat">
            <div class="num"><?= number_format($statToday) ?></div>
            <div class="lbl">Hari Ini</div>
        </div>
        <div class="vwc-opac-stat">
            <div class="num" style="color:#10b981;"><?= number_format($statMonth) ?></div>
            <div class="lbl">Bulan Ini</div>
        </div>
        <div class="vwc-opac-stat">
            <div class="num" style="color:#f59e0b;"><?= number_format($statYear) ?></div>
            <div class="lbl">Tahun <?= $thisYear ?></div>
        </div>
        <div class="vwc-opac-stat">
            <div class="num" style="color:#8b5cf6;"><?= number_format($statUnik) ?></div>
            <div class="lbl">Pengunjung Unik</div>
        </div>
        <div class="vwc-opac-stat">
            <div class="num" style="color:#0f172a;"><?= number_format($statTotal) ?></div>
            <div class="lbl">Total Kunjungan</div>
        </div>
    </div>

    <!-- Grafik Tren 14 Hari Terakhir -->
    <div class="vwc-opac-box">
        <h3>Tren Kunjungan 14 Hari Terakhir</h3>
        <?php if (empty($dailyRows)): ?>
            <p class="text-muted text-center">Belum ada data kunjungan.</p>
        <?php else: ?>
            <?php
            $svgW = 900; $svgH = 230;
            $padL = 44; $padR = 20; $padT = 18; $padB = 34;
            $plotW = $svgW - $padL - $padR;
            $plotH = $svgH - $padT - $padB;
            $maxVal = max(5, (int)(ceil(max(array_column($dailyRows, 'hits')) / 5) * 5));
            $cnt = count($dailyRows);
            $ptsH = []; $ptsU = [];
            foreach ($dailyRows as $i => $r) {
                $x = $cnt === 1 ? ($padL + $plotW / 2) : ($padL + ($i / ($cnt - 1)) * $plotW);
                $ptsH[] = ['x' => round($x, 1), 'y' => round($padT + $plotH - (((int)$r['hits'] / $maxVal) * $plotH), 1), 'v' => (int)$r['hits'], 'l' => date('d M', strtotime($r['tgl']))];
                $ptsU[] = ['x' => round($x, 1), 'y' => round($padT + $plotH - (((int)$r['unik'] / $maxVal) * $plotH), 1), 'v' => (int)$r['unik'], 'l' => date('d M', strtotime($r['tgl']))];
            }
            $polyH = implode(' ', array_map(fn($p) => "{$p['x']},{$p['y']}", $ptsH));
            $polyU = implode(' ', array_map(fn($p) => "{$p['x']},{$p['y']}", $ptsU));
            ?>
            <svg viewBox="0 0 <?= $svgW ?> <?= $svgH ?>" style="width:100%; height:230px; display:block;">
                <?php for ($g = 0; $g <= 4; $g++):
                    $gy = $padT + ($plotH * $g / 4);
                    $gv = (int)round($maxVal * (4 - $g) / 4);
                ?>
                    <line x1="<?= $padL ?>" y1="<?= $gy ?>" x2="<?= $svgW - $padR ?>" y2="<?= $gy ?>" stroke="#e2e8f0" stroke-dasharray="4 4"/>
                    <text x="<?= $padL - 8 ?>" y="<?= $gy + 4 ?>" text-anchor="end" font-size="11" fill="#64748b"><?= $gv ?></text>
                <?php endfor; ?>
                <?php if ($cnt > 1): ?>
                    <polyline fill="none" stroke="#2563eb" stroke-width="2.5" points="<?= $polyH ?>"/>
                    <polyline fill="none" stroke="#10b981" stroke-width="2.5" points="<?= $polyU ?>"/>
                <?php endif; ?>
                <?php foreach ($ptsH as $idx => $p): $u = $ptsU[$idx]; ?>
                    <circle cx="<?= $p['x'] ?>" cy="<?= $p['y'] ?>" r="4" fill="#2563eb"><title><?= $p['l'] ?>: <?= $p['v'] ?> Hits</title></circle>
                    <circle cx="<?= $u['x'] ?>" cy="<?= $u['y'] ?>" r="4" fill="#10b981"><title><?= $u['l'] ?>: <?= $u['v'] ?> Unik</title></circle>
                    <text x="<?= $p['x'] ?>" y="<?= $svgH - 10 ?>" text-anchor="middle" font-size="11" fill="#64748b"><?= $p['l'] ?></text>
                <?php endforeach; ?>
            </svg>
        <?php endif; ?>
    </div>

    <!-- Grid Negara & Koleksi Populer -->
    <div class="vwc-opac-grid">
        <div class="vwc-opac-box" style="margin-bottom:0;">
            <h3>Top 10 Negara Pengunjung</h3>
            <?php if (empty($countryRows)): ?>
                <p class="text-muted">Data negara belum tersedia.</p>
            <?php else: ?>
                <?php $maxC = max(1, (int)$countryRows[0]['hits']); ?>
                <?php foreach ($countryRows as $i => $c):
                    $pct = round(((int)$c['hits'] / $maxC) * 100, 1);
                    $col = $palette[$i % count($palette)];
                ?>
                <div class="vwc-hbar-item">
                    <div class="vwc-hbar-top">
                        <span><span class="vwc-code"><?= htmlspecialchars($c['code']) ?></span><?= htmlspecialchars($c['name']) ?></span>
                        <span><?= number_format((int)$c['hits']) ?> hits</span>
                    </div>
                    <div class="vwc-hbar-bg">
                        <div class="vwc-hbar-fill" style="width: <?= $pct ?>%; background: <?= $col ?>;"></div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="vwc-opac-box" style="margin-bottom:0;">
            <h3>Koleksi Paling Banyak Diakses</h3>
            <?php if (empty($popularBooks)): ?>
                <p class="text-muted">Belum ada riwayat akses detail koleksi.</p>
            <?php else: ?>
                <ul class="vwc-book-list">
                    <?php foreach ($popularBooks as $b): ?>
                    <li>
                        <a href="<?= SWB ?>index.php?p=show_detail&id=<?= (int)$b['biblio_id'] ?>">
                            <?= htmlspecialchars($b['title']) ?> <?= $b['year'] ? '(' . htmlspecialchars($b['year']) . ')' : '' ?>
                        </a>
                        <span class="vwc-views-pill"><?= number_format($b['views']) ?>x dilihat</span>
                    </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>