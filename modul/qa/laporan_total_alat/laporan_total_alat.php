<?php
session_start();

if (empty($_SESSION['login'])) {
    header('Location: ../../../index.php');
    exit;
}

require_once __DIR__ . '/../../../inc/inc_koneksi.php';
require_once __DIR__ . '/../../../inc/qa_seksi_akses.php';
require_once __DIR__ . '/../../../inc/qa_total_alat.php';

qaRbacRequire($konek, 'laporan_total_alat');

function th($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function totalPair($counts) {
    return (int)($counts['K'] ?? 0) + (int)($counts['V'] ?? 0);
}

function totalForRows($rows, $sections) {
    $total = ['K' => 0, 'V' => 0, 'sections' => []];
    foreach ($sections as $section) {
        $total['sections'][$section] = ['K' => 0, 'V' => 0];
    }

    foreach ($rows as $row) {
        foreach (['K', 'V'] as $type) {
            $total[$type] += (int)($row[$type] ?? 0);
            foreach ($sections as $section) {
                $total['sections'][$section][$type] += (int)($row['sections'][$section][$type] ?? 0);
            }
        }
    }
    return $total;
}

function renderTotalCells($counts, $blank = false) {
    foreach (['K', 'V'] as $type) {
        $value = (int)($counts[$type] ?? 0);
        $text = $blank && !$value ? '' : $value;
        echo '<td class="number">' . $text . '</td>';
    }
}

function renderTotalRows($label, $total, $sections) {
    ?>
    <tr class="totals">
        <th rowspan="2" colspan="3"><?= th($label) ?></th>
        <td><?= totalPair($total) ?></td>
        <?php renderTotalCells($total); ?>
        <?php foreach ($sections as $section): ?>
            <?php renderTotalCells($total['sections'][$section] ?? []); ?>
        <?php endforeach; ?>
    </tr>
    <tr class="totals combined">
        <td colspan="3"><?= totalPair($total) ?></td>
        <?php foreach ($sections as $section): ?>
            <td colspan="2"><?= totalPair($total['sections'][$section] ?? []) ?></td>
        <?php endforeach; ?>
    </tr>
    <?php
}

$yearRaw = $_GET['tahun'] ?? date('Y');
$maxYear = (int)date('Y') + 10;
$validYear = is_scalar($yearRaw)
    && preg_match('/^\d{4}$/D', (string)$yearRaw)
    && (int)$yearRaw >= 2000
    && (int)$yearRaw <= $maxYear;

if (!$validYear) {
    http_response_code(400);
    exit('Tahun laporan tidak valid.');
}

$year = (int)$yearRaw;
// Read active and archived tools; eligibility for the selected year is decided by the annual helper.
$masters = [];
$masterTables = [
    'qa_part',
    'qa_alat_ng',
    'qa_alat_rusak',
    'qa_alat_discontinue',
    'qa_alat_ditarik',
];

foreach ($masterTables as $table) {
    $sectionAccess = qaSeksiSql($konek, 'p.seksi_pemilik');
    $result = $konek->query('SELECT p.* FROM ' . $table . ' p WHERE ' . $sectionAccess);

    if (!$result) {
        http_response_code(500);
        exit('Data laporan total alat gagal dimuat.');
    }

    while ($row = $result->fetch_assoc()) {
        $row['_table'] = $table;
        $masters[] = $row;
    }
}

$history = $konek->query(
    "SELECT id, alat_registry_id, no_part, tanggal_pengecekan,
            status_kalibrasi, status_validasi, jenis_transaksi, hasil_json
     FROM qa_pengecekan
     WHERE status_validasi = 'final_disetujui'
        OR jenis_transaksi = 'registrasi_alat'"
);
$registry = $konek->query('SELECT * FROM qa_alat_registry');

if (!$history || !$registry) {
    http_response_code(500);
    exit('Riwayat inventaris gagal dimuat.');
}

$receipts = $konek->query(
    "SELECT i.no_alat, MIN(i.selesai_at) AS accepted_at
     FROM qa_st_item i
     JOIN qa_st_dokumen d ON d.id = i.dokumen_id
     WHERE d.jenis = 'registrasi'
       AND i.status = 'SELESAI'
     GROUP BY i.no_alat"
);

if (!$receipts) {
    http_response_code(500);
    exit('Riwayat penerimaan alat gagal dimuat.');
}

$acceptedByNo = [];
foreach ($receipts as $receipt) {
    $acceptedByNo[qaTotalAlatNo($receipt['no_alat'])] = $receipt['accepted_at'];
}

foreach ($masters as &$master) {
    $master['_accepted_at'] = $acceptedByNo[qaTotalAlatNo($master['no_part'])] ?? '';
}
unset($master);

$annual = qaTotalAlatAnnual(
    $masters,
    $history->fetch_all(MYSQLI_ASSOC),
    $registry->fetch_all(MYSQLI_ASSOC),
    $year
);
$report = qaTotalAlatBuild($annual['masters'], $annual['approved']);

// Labels are presentation-only; all counts and permissions retain the full section key.
$sectionNames = $konek->query('SELECT nama_seksi, singkatan FROM qa_seksi_master');
if (!$sectionNames) {
    http_response_code(500);
    exit('Data singkatan seksi gagal dimuat.');
}
$report['section_labels'] = [];
foreach ($sectionNames as $sectionName) {
    $shortName = trim((string)($sectionName['singkatan'] ?? ''));
    if ($shortName !== '') {
        $report['section_labels'][qaSectionKey($sectionName['nama_seksi'])] = $shortName;
    }
}


// One continuous table on screen; independently numbered executor pages for printing.
// Fixed template: 38 tool rows per printed page, including clean blank rows.
$rowsPerPage = 38;
$screenBlocks = [];
$printSheets = [];

foreach (['INTERNAL', 'EXTERNAL'] as $executor) {
    $groups = array_values($report['groups'][$executor]);
    $screenBlocks[] = [
        'executor' => $executor,
        'rows' => $groups,
        'offset' => 0,
        'last' => true,
    ];

    $pages = $groups ? array_chunk($groups, $rowsPerPage) : [[]];
    $pageCount = count($pages);
    foreach ($pages as $pageIndex => $pageRows) {
        $printSheets[] = [
            'print' => true,
            'page' => $pageIndex + 1,
            'pageCount' => $pageCount,
            'blocks' => [[
                'executor' => $executor,
                'rows' => $pageRows,
                'offset' => $pageIndex * $rowsPerPage,
                'last' => $pageIndex + 1 === $pageCount,
            ]],
        ];
    }
}

$months = [
    1 => 'JANUARI', 'FEBRUARI', 'MARET', 'APRIL', 'MEI', 'JUNI',
    'JULI', 'AGUSTUS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DESEMBER',
];
$dateLabel = date('d') . ' ' . $months[(int)date('n')] . ' ' . date('Y');
function renderTotalSheet($sheet, $report, $year, $dateLabel) {
    $title = 'DETAIL ALAT UKUR DIVISI FITTING';
    $sections = $report['sections'];
    $sectionLabels = $report['section_labels'] ?? [];
    $columnCount = 6 + 2 * count($sections);
    $columnWeights = [3, 20, 8, 6, 5, 5];
    $totalWeight = array_sum($columnWeights) + count($sections) * 8;
    global $konek;
    ?>
    <article
        class="report-sheet<?= $sheet['print'] ? ' report-page' : '' ?>"
        data-executor="<?= $sheet['print'] ? th($sheet['blocks'][0]['executor']) : 'ALL' ?>"
    >
        <header class="report-header">
            <div class="report-title">
                <h1>
                    <?= th($title) ?><br>
                    TAHUN <?= $year ?>
                </h1>
            </div>
            <div class="signature">
                <p>TANGERANG : <?= th($dateLabel) ?></p>
                <table>
                    <tr>
                        <th>DIBUAT</th>
                        <th>DIPERIKSA</th>
                        <th>DIKETAHUI</th>
                    </tr>
                    <tr class="signature-space">
                        <td></td>
                        <td></td>
                        <td></td>
                    </tr>
                    <tr>
                        <td>FOREMAN</td>
                        <td>SUPERVISOR</td>
                        <td>MANAGER</td>
                    </tr>
                </table>
            </div>
        </header>
    
        <?php if ($sheet['print']): ?>
            <p class="page-number">Hal. <?= $sheet['page'] ?>/<?= $sheet['pageCount'] ?></p>
        <?php endif; ?>
    
        <div class="report-scroll">
            <table class="total-matrix">
                <colgroup>
                    <?php foreach ($columnWeights as $weight): ?>
                        <col style="width: <?= 100 * $weight / $totalWeight ?>%">
                    <?php endforeach; ?>
                    <?php foreach ($sections as $section): ?>
                        <col style="width: <?= 400 / $totalWeight ?>%">
                        <col style="width: <?= 400 / $totalWeight ?>%">
                    <?php endforeach; ?>
                </colgroup>
                <thead>
                    <tr>
                        <th rowspan="3">NO</th>
                        <th rowspan="3">NAMA ALAT</th>
                        <th rowspan="3">PERIODE<br>KALIBRASI</th>
                        <th colspan="3" rowspan="2">GRAND TOTAL</th>
                        <?php if ($sections): ?>
                            <th colspan="<?= 2 * count($sections) ?>">SEKSI</th>
                        <?php endif; ?>
                    </tr>
                    <tr>
                        <?php foreach ($sections as $section): ?>
                            <th colspan="2" title="<?= th($section) ?>">
                                <?= th($sectionLabels[$section] ?? $section) ?>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                    <tr>
                        <th>TOT</th>
                        <th>K</th>
                        <th>V</th>
                        <?php foreach ($sections as $section): ?>
                            <th>K</th>
                            <th>V</th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sheet['blocks'] as $block): ?>
                        <?php
                        $executor = $block['executor'];
                        $executorLetter = $executor === 'INTERNAL' ? 'A' : 'B';
                        $executorLabel = $executorLetter . '. KALIBRASI ' . $executor;
                        $pageRows = $block['rows'];
                        $selectedTotal = $sheet['print']
                            ? totalForRows($pageRows, $sections)
                            : $report['totals'][$executor];
                        $totalLabel = 'TOTAL ' . $executor;
                        if ($sheet['print']) {
                            $totalLabel .= ' HAL. ' . $sheet['page'];
                        }
                        ?>
                        <tr class="executor">
                            <th colspan="<?= $columnCount ?>"><?= th($executorLabel) ?></th>
                        </tr>
                        <?php foreach ($pageRows as $rowIndex => $group): ?>
                            <tr class="tool-count-row">
                                <td><?= $block['offset'] + $rowIndex + 1 ?></td>
                                <td class="tool-name"><?= th($group['name']) ?></td>
                                <td><?= th(qaTotalAlatPeriod($group['days'])) ?></td>
                                <td class="grand-count"><?= totalPair($group) ?></td>
                                <?php renderTotalCells($group); ?>
                                <?php foreach ($sections as $section): ?>
                                    <?php renderTotalCells($group['sections'][$section] ?? [], true); ?>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($sheet['print']): ?>
                            <?php for ($blank = count($pageRows); $blank < 38; $blank++): ?>
                                <tr class="blank-tool-row">
                                    <?php for ($column = 0; $column < $columnCount; $column++): ?>
                                        <td>&nbsp;</td>
                                    <?php endfor; ?>
                                </tr>
                            <?php endfor; ?>
                        <?php endif; ?>
                        <?php if (!$pageRows && !$sheet['print']): ?>
                            <tr>
                                <td colspan="<?= $columnCount ?>" class="empty">
                                    Tidak ada alat <?= th(strtolower($executor)) ?> pada tahun ini.
                                </td>
                            </tr>
                        <?php endif; ?>
                        <?php renderTotalRows($totalLabel, $selectedTotal, $sections); ?>
                        <?php if ($executor === 'EXTERNAL' && $block['last']): ?>
                            <?php renderTotalRows('GRAND TOTAL A+B', $report['total'], $sections); ?>
                        <?php endif; ?>
                    <?php endforeach; ?>

                </tbody>
            </table>
        </div>
    </article>
    <?php
}

$autoPrint = ($_GET['cetak'] ?? '') === '1';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laporan Total Alat</title>
    <link rel="stylesheet" href="../../../css/bootstrap.min.css">
    <link rel="stylesheet" href="../../../font-awesome-4.3.0/css/font-awesome.min.css">
    <link rel="stylesheet" href="../../../css/qa_total_alat.css?v=20261204-row-contrast">
</head>
<body>
    <nav class="navbar navbar-default navbar-fixed-top no-print">
        <div class="container-fluid">
            <div class="navbar-header">
                <a class="navbar-brand" href="../../../media.php">
                    <img src="../../../images/toto.png" alt="TOTO">
                </a>
            </div>
            <ul class="nav navbar-nav navbar-left">
                <li>
                    <a href="../../../media.php">
                        <i class="fa fa-arrow-left"></i> Menu QA
                    </a>
                </li>
            </ul>
            <ul class="nav navbar-nav navbar-right">
                <li>
                    <a href="#">
                        <i class="fa fa-user"></i>
                        <?= th($_SESSION['nama_lengkap'] ?? $_SESSION['userid'] ?? '') ?>
                    </a>
                </li>
            </ul>
        </div>
    </nav>

    <main>
        <section class="total-controls no-print">
            <h3>Laporan Total Alat</h3>
            <form method="get" class="total-filters">
                <div class="form-group">
                    <label for="report-year">Tahun</label>
                    <input
                        id="report-year"
                        name="tahun"
                        class="form-control"
                        type="number"
                        min="2000"
                        max="<?= $maxYear ?>"
                        step="1"
                        value="<?= $year ?>"
                        required
                    >
                </div>
                <button class="btn btn-primary" type="submit">
                    <i class="fa fa-eye"></i> Tampilkan
                </button>
                <button class="btn btn-success" type="submit" name="cetak" value="1">
                    <i class="fa fa-print"></i> Print
                </button>
            </form>
        </section>

        <section class="summary no-print" aria-label="Ringkasan jumlah alat">
            <div>
                <span>
                    Total keseluruhan alat<?= qaRbacIsAdmin($konek) ? '' : ' pada cakupan pilihan' ?>
                </span>
                <strong id="total-company"><?= totalPair($report['total']) ?></strong>
            </div>
            <div>
                <span>Internal</span>
                <strong id="total-internal"><?= totalPair($report['totals']['INTERNAL']) ?></strong>
            </div>
            <div>
                <span>External</span>
                <strong id="total-external"><?= totalPair($report['totals']['EXTERNAL']) ?></strong>
            </div>
            <div>
                <span>Kalibrasi / Verifikasi</span>
                <strong><?= $report['total']['K'] ?> / <?= $report['total']['V'] ?></strong>
            </div>
        </section>

        <div class="screen-report no-print">
            <?php
            renderTotalSheet(
                ['print' => false, 'blocks' => $screenBlocks],
                $report,
                $year,
                $dateLabel
            );
            ?>
        </div>

        <div class="print-report print-only">
            <?php foreach ($printSheets as $sheet): ?>
                <?php renderTotalSheet($sheet, $report, $year, $dateLabel); ?>
            <?php endforeach; ?>
        </div>
    </main>

    <?php if ($autoPrint): ?>
        <script>
            window.addEventListener('load', function () {
                window.print();
            });
        </script>
    <?php endif; ?>
</body>
</html>
