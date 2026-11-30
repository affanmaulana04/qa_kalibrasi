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
    <link rel="stylesheet" href="../../../css/qa_serah_terima.css">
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
            <?php if ($config['give']): ?>
                <div class="form-group">
                    <label for="section">Seksi Pemilik</label>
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
                        <label class="st-all"><input type="checkbox" id="all-tools"> Pilih semua hasil pencarian</label>
                        <span id="count" class="text-muted" aria-live="polite">0 alat dipilih</span>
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
            <?php endif; ?>
            <div class="st-heading"><h4>Riwayat Serah Terima</h4><button id="reload" class="btn btn-default">Muat Ulang</button></div>
            <input id="search-doc" class="form-control" placeholder="Cari nomor dokumen, alat, atau seksi">
            <div id="documents" aria-live="polite"></div>
            <?php if ($admin): ?>
                <p style="margin-top:20px"><a href="../../akses/roles.php">Kelola Custom Role &amp; Akses Seksi QA</a></p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</main>
<script>window.stConfig = <?= json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="../../../js/jquery.js"></script>
<script src="../../../js/bootstrap.min.js"></script>
<script src="../../../js/bootstrap-dialog.js"></script>
<script src="../../../js/qa_serah_terima.js"></script>
</body>
</html>
