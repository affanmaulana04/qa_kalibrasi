<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Jalankan melalui PHP CLI.'); }
require __DIR__ . '/../inc/inc_koneksi.php';
if (!$konek->query("SHOW COLUMNS FROM qa_part LIKE 'status_penyerahan'")->num_rows) {
    if (!$konek->query("ALTER TABLE qa_part ADD status_penyerahan VARCHAR(30) NOT NULL DEFAULT 'DITERIMA_SEKSI', ADD INDEX idx_penyerahan (status_penyerahan)")) throw new RuntimeException($konek->error);
}
echo "Status penyerahan siap. Alat lama tetap diterima/aktif; hanya registrasi baru masuk hold.\n";
