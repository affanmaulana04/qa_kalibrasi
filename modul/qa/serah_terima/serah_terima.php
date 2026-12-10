<?php
require __DIR__ . '/../../../inc/qa_serah_terima.php';
$sections = [];
$error = '';
try {
    $sections = stSections();
    stQuery('SELECT id FROM qa_st_dokumen LIMIT 1');
} catch (Throwable $e) {
    $error = $e->getMessage();
}
$admin = qaRbacIsAdmin($konek);
$config = [
    'csrf' => $_SESSION['qa_st_csrf'],
    'give' => qaRbacCan($konek, 'serah_terima'),
    'qa' => qaRbacCan($konek, 'serah_terima_qa')
];
$canChooseSection = stCanChooseSection();
$ownerSection = '';
$ownerError = '';
if ($config['give'] && !$canChooseSection && $error === '') {
    try {
        $ownerSection = stOwnerSection();
    } catch (RuntimeException $e) {
        $ownerError = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Serah Terima Alat Ukur</title>
    <link rel="stylesheet" href="../../../css/bootstrap.min.css">
    <link rel="stylesheet" href="../../../css/bootstrap-dialog.css">
    <link rel="stylesheet" href="../../../font-awesome-4.3.0/css/font-awesome.min.css">
    <link rel="stylesheet" href="../../../css/qa_serah_terima.css?v=20261204-no-wait-column">
</head>
<body>
<nav class="navbar navbar-default navbar-fixed-top">
    <div class="container-fluid">
        <div class="navbar-header">
            <a class="navbar-brand" href="../../../media.php"><img src="../../../images/toto.png" alt="TOTO"></a>
        </div>
        <ul class="nav navbar-nav navbar-left">
            <li><a href="../../../media.php"><i class="fa fa-arrow-left"></i> Menu QA</a></li>
        </ul>
        <ul class="nav navbar-nav navbar-right">
            <li><a><i class="fa fa-user"></i> <?= stH($_SESSION['username'] ?? stActor()) ?></a></li>
        </ul>
    </div>
</nav>
<main class="container-fluid">
    <div class="st-card">
        <h3 class="form-title">Serah Terima Alat Ukur</h3>
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= stH($error) ?></div>
        <?php else: ?>
            <div class="st-mode-cards" role="group" aria-label="Jenis serah terima">
                <button type="button" class="st-mode-card" data-kind="kalibrasi"><i class="fa fa-exchange"></i><span><strong>Serah Terima Kalibrasi</strong></span></button>
                <button type="button" class="st-mode-card" data-kind="registrasi"><i class="fa fa-inbox"></i><span><strong><?= $config['qa'] ? 'Penyerahan Alat Registrasi' : 'Penerimaan Alat dari QA' ?></strong></span></button>
            </div>
            <input type="hidden" id="handover-kind" value="kalibrasi">
            <h3 id="mode-title" class="form-title"></h3>
            <p id="handover-flow" class="st-flow"></p>
            <div id="registration-notice" class="alert alert-info" hidden>Alat baru <b>Belum Diserahkan</b>. Nomor alat sudah terdaftar; alat masuk Masterdata aktif dan jadwal kalibrasi setelah diterima Seksi.</div>
            <div id="handover-tabs" class="st-tabs" role="group" aria-label="Daftar serah terima">
                <button type="button" data-tab="process" class="btn btn-default">Proses</button>
                <button type="button" data-tab="history" class="btn btn-default">Riwayat</button>
            </div>
            <?php if ($config['give'] || $config['qa']): ?>
            <div id="handover-create">
                <div id="registration-queue-heading" class="st-heading" hidden>
                    <h4>Belum Diserahkan <span id="registration-queue-count"></span></h4>
                </div>
                <div class="form-group">
                    <label for="section" id="section-label">Seksi Pemilik</label>
                    <?php if ($canChooseSection): ?>
                        <select id="section" class="form-control">
                            <option value="">-- Pilih Seksi --</option>
                            <?php foreach ($sections as $section): ?>
                                <option><?= stH($section) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input type="text" class="form-control" value="<?= stH($ownerSection) ?>" readonly aria-label="Seksi Pemilik">
                        <input type="hidden" id="section" value="<?= stH($ownerSection) ?>">
                        <?php if ($ownerError): ?>
                            <p class="text-danger"><?= stH($ownerError) ?></p>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="search-tools">Pilih Alat</label>
                    <input id="search-tools" class="form-control" placeholder="Cari nomor atau nama alat" autocomplete="off">
                    <div class="st-selection-toolbar">
                        <label class="st-all"><input type="checkbox" id="all-tools"> Pilih semua alat pada daftar</label>
                        <div aria-live="polite">
                            <span id="count" class="text-muted">0 alat dipilih</span>
                            <div id="selected-summary" class="text-muted"></div>
                        </div>
                    </div>
                    <div id="available" class="st-list" aria-label="Daftar alat seksi">
                        <p class="st-empty text-muted">Pilih seksi terlebih dahulu.</p>
                    </div>
                </div>
                <div class="form-group">
                    <label for="note">Keterangan</label>
                    <textarea id="note" class="form-control" rows="2" maxlength="2000"></textarea>
                </div>
                <button id="submit" class="btn btn-primary" disabled>Serahkan ke QA (0 alat)</button>
                <hr>
            </div>
            <?php endif; ?>
            <details id="registration-pending" hidden>
                <summary>Menunggu Diterima Seksi <span id="registration-pending-count"></span></summary>
                <div id="registration-pending-host"></div>
            </details>
            <div id="document-home">
            <div id="document-area">
            <input id="search-doc" class="form-control" placeholder="Cari nomor dokumen, alat, atau seksi">
            <div id="documents" aria-live="polite"></div>
            <div id="document-pagination" class="st-selection-toolbar" aria-label="Halaman dokumen"></div>
            </div>
            </div>
        <?php endif; ?>
    </div>
</main>
<script>window.stConfig = <?= json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="../../../js/jquery.js"></script>
<script src="../../../js/bootstrap.min.js"></script>
<script src="../../../js/bootstrap-dialog.js"></script>
<script src="../../../js/qa_serah_terima.js?v=20261207-print-button-footer"></script>
</body>
</html>
