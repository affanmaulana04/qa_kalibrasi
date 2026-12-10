<?php
require __DIR__ . '/../../../inc/qa_serah_terima.php';

try {
    $doc = stDocument((int)($_GET['id'] ?? 0));

    $items = stQuery(
        'SELECT * FROM qa_st_item WHERE dokumen_id=? ORDER BY id',
        [$doc['id']]
    );

    $registration = ($doc['jenis'] ?? 'kalibrasi') === 'registrasi';
    $returnedItems = array_values(array_filter($items, function ($item) {
        return !empty($item['dikembalikan_at']);
    }));

    $stages = [
        'initial' => [
            'title' => 'SERAH TERIMA ALAT UKUR (PENYERAHAN)',
            'pages' => array_chunk($items, 12) ?: [[]],
            'receiver_name' => 'diterima_qa',
            'receiver_date' => 'diterima_at',
            'giver_label' => 'Pemberi (Seksi)',
            'receiver_label' => 'Penerima (QA)'
        ],
        'return' => [
            'title' => 'SERAH TERIMA ALAT UKUR (PENGEMBALIAN)',
            'pages' => array_chunk($returnedItems, 12) ?: [[]],
            'receiver_name' => 'diterima_seksi',
            'receiver_date' => 'selesai_at',
            'giver_label' => 'Pemberi (QA)',
            'receiver_label' => 'Penerima (Seksi)'
        ]
    ];
    if ($registration) {
        $stages['initial']['title'] = 'SERAH TERIMA ALAT UKUR (REGISTRASI)';
        $stages['initial']['receiver_name'] = 'diterima_seksi';
        $stages['initial']['receiver_date'] = 'selesai_at';
        $stages['initial']['giver_label'] = 'Pemberi (QA)';
        $stages['initial']['receiver_label'] = 'Penerima (Seksi)';
        unset($stages['return']);
    }
} catch (Throwable $e) {
    http_response_code(403);
    exit(stH($e->getMessage()));
}

function stPrintSigners($items, $nameField, $dateField) {
    $signers = [];

    foreach ($items as $item) {
        if (!empty($item[$nameField]) && !empty($item[$dateField])) {
            $key = $item[$nameField] . '|' . stDate($item[$dateField]);

            $signers[$key] = [
                'user' => $item[$nameField],
                'tanggal' => $item[$dateField]
            ];
        }
    }

    return array_values($signers);
}

function stPrintDates($signers) {
    $dates = [];

    foreach ($signers as $signer) {
        $dates[] = stDate($signer['tanggal']);
    }

    return $dates ? implode(', ', array_unique($dates)) : '-';
}

function stPrintNote($item, $stage) {
    global $registration;
    $note = trim((string)$item['keterangan']);

    if ($item['status'] === 'DIBATALKAN') {
        if (!$registration) {
            return trim($note . ' · DIBATALKAN: ' . ($item['alasan_batal'] ?? ''));
        }
        return 'DIBATALKAN: ' . ($item['alasan_batal'] ?? '');
    }

    if ($registration && empty($item['selesai_at'])) return 'Belum diterima seksi';
    if (!$registration && $stage === 'initial' && empty($item['diterima_at'])) {
        return trim($note . ' · Belum diterima QA');
    }

    if ($stage === 'return' && empty($item['selesai_at'])) {
        return trim($note . ' · Belum diterima seksi');
    }

    return $registration ? '' : $note;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Serah Terima <?= stH($doc['nomor']) ?></title>
    <link rel="stylesheet" href="../../../css/bootstrap.min.css">
    <link rel="stylesheet" href="../../../css/qa_serah_terima_cetak.css">
</head>
<body onafterprint="document.body.removeAttribute('data-print-stage')">
    <div class="toolbar">
        <?php if (!$registration): ?>
        <button
            class="btn btn-primary"
            onclick="document.body.setAttribute('data-print-stage', 'all'); window.print()"
        >
            🖨 Cetak Keduanya
        </button>

        <button
            class="btn btn-default"
            onclick="document.body.setAttribute('data-print-stage', 'initial'); window.print()"
        >
            Cetak Seksi → QA
        </button>

        <button
            class="btn btn-default"
            onclick="document.body.setAttribute('data-print-stage', 'return'); window.print()"
        >
            Cetak QA → Seksi
        </button>

        <?php else: ?>
        <button class="btn btn-primary" onclick="document.body.setAttribute('data-print-stage','initial'); window.print()">Cetak Registrasi QA → Seksi</button>
        <?php endif; ?>
        <a class="btn btn-default" href="serah_terima.php">
            ← Kembali
        </a>
    </div>

    <?php foreach ($stages as $stageKey => $stage): ?>
        <?php foreach ($stage['pages'] as $pageIndex => $page): ?>
            <?php
            $givers = $stageKey === 'initial'
                ? [
                    [
                        'user' => $doc['pemberi'],
                        'tanggal' => $doc['dibuat_at']
                    ]
                ]
                : stPrintSigners(
                    $page,
                    'dikembalikan_qa',
                    'dikembalikan_at'
                );

            $receipts = stPrintSigners(
                $page,
                $stage['receiver_name'],
                $stage['receiver_date']
            );

            $lastStagePage = $pageIndex === count($stage['pages']) - 1;
            $footerNote = $registration
                ? trim((string)($items[0]['keterangan'] ?? ''))
                : '';
            ?>

            <section
                class="sheet"
                data-stage="<?= stH($stageKey) ?>"
                data-stage-last="<?= $lastStagePage ? '1' : '0' ?>"
            >
                <div class="company">
                    PT. SURYA TOTO INDONESIA Tbk.
                </div>

                <div class="top">
                    <div class="identity">
                        <h1><?= stH($stage['title']) ?></h1>

                        <p>
                            <span>No</span>
                            <?= stH($doc['nomor']) ?>
                        </p>

                        <p>
                            <span>Seksi</span>
                            <?= stH($doc['seksi']) ?>
                        </p>

                        <p>
                            <span>Tgl. Penerimaan</span>
                            <?= stH(stPrintDates($receipts)) ?>
                        </p>
                    </div>

                    <div class="sign">
                        <p class="sign-heading-date">
                            Tanggal <?= stH(stPrintDates($givers)) ?>
                        </p>

                        <table>
                            <tr>
                                <th class="sign-label">
                                    <?= stH($stage['giver_label']) ?>
                                </th>
                                <th class="sign-label">
                                    <?= stH($stage['receiver_label']) ?>
                                </th>
                            </tr>

                            <tr>
                                <td class="names">
                                    <?php foreach ($givers as $giver): ?>
                                        <div class="sign-entry">
                                            <div class="sign-date">
                                                <?= stDate($giver['tanggal']) ?>
                                            </div>
                                            <div class="sign-user">
                                                <?= stH($giver['user']) ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </td>

                                <td class="names">
                                    <?php foreach ($receipts as $receipt): ?>
                                        <div class="sign-entry">
                                            <div class="sign-date">
                                                <?= stDate($receipt['tanggal']) ?>
                                            </div>
                                            <div class="sign-user">
                                                <?= stH($receipt['user']) ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <table class="tools">
                    <colgroup>
                        <col style="width:4%">
                        <col style="width:23%">
                        <col style="width:24%">
                        <col style="width:19%">
                        <col style="width:13%">
                        <col style="width:17%">
                    </colgroup>

                    <thead>
                        <tr>
                            <th>NO</th>
                            <th>NAMA ALAT</th>
                            <th>SPESIFIKASI</th>
                            <th>NO. ALAT</th>
                            <th>MERK ALAT</th>
                            <th>KETERANGAN</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php for ($i = 0; $i < 12; $i++): ?>
                            <?php $item = $page[$i] ?? null; ?>

                            <tr>
                                <td class="number">
                                    <?= $item ? $pageIndex * 12 + $i + 1 : '' ?>
                                </td>

                                <?php
                                $fields = [
                                    'nama_alat',
                                    'spesifikasi',
                                    'no_alat',
                                    'merk'
                                ];
                                ?>

                                <?php foreach ($fields as $field): ?>
                                    <td>
                                        <?= $item ? stH($item[$field]) : '' ?>
                                    </td>
                                <?php endforeach; ?>

                                <td>
                                    <?= $item ? stH(stPrintNote($item, $stageKey)) : '' ?>
                                </td>
                            </tr>
                        <?php endfor; ?>
                    </tbody>
                </table>

                <div class="footer">
                    <div>
                        Keterangan<?= $footerNote !== '' ? ': ' . stH($footerNote) : '' ?><br>
                        *) Coret yang tidak perlu.<br>
                        Halaman <?= $pageIndex + 1 ?>/<?= count($stage['pages']) ?>
                    </div>

                    <div>
                        Putih · Pemberi<br> 
                        Hijau · Penerima
                    </div>

                    <div>
                        STIS-CMFG4-17 / R6
                    </div>
                </div>
            </section>
        <?php endforeach; ?>
    <?php endforeach; ?>
</body>
</html>
