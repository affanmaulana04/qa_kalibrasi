<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Jalankan migrasi melalui PHP CLI.'); }
require __DIR__ . '/../inc/inc_koneksi.php';
if (!$konek->query("SHOW COLUMNS FROM qa_st_dokumen LIKE 'jenis'")->num_rows) {
    if (!$konek->query("ALTER TABLE qa_st_dokumen ADD jenis VARCHAR(20) NOT NULL DEFAULT 'kalibrasi'")) throw new RuntimeException($konek->error);
}
echo "Jenis dokumen siap; dokumen lama tetap kalibrasi.\n";
