<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Jalankan melalui PHP CLI.'); }
require __DIR__ . '/../inc/inc_koneksi.php';
// Roles already allowed to view master inventory receive its aggregate report; section access still applies.
if (!$konek->query("INSERT IGNORE INTO qa_role_permissions (role_id,permission_key) SELECT role_id,'laporan_total_alat' FROM qa_role_permissions WHERE permission_key='masterdata'")) throw new RuntimeException($konek->error);
echo "Akses laporan total alat siap untuk role Master Data.\n";
