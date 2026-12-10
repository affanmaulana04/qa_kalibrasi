<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Jalankan melalui PHP CLI.');
}

require __DIR__ . '/../inc/inc_koneksi.php';

$column = $konek->query("SHOW COLUMNS FROM qa_seksi_master LIKE 'singkatan'");
if (!$column) {
    throw new RuntimeException($konek->error);
}
if (!$column->num_rows) {
    $sql = "ALTER TABLE qa_seksi_master ADD singkatan VARCHAR(50) NULL DEFAULT NULL AFTER nama_seksi";
    if (!$konek->query($sql)) {
        throw new RuntimeException($konek->error);
    }
}

echo "Kolom singkatan siap; tidak ada singkatan yang diisi otomatis.\n";
