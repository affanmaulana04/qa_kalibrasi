<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Jalankan migrasi melalui PHP CLI.'); }
require __DIR__ . '/../inc/inc_koneksi.php';
require __DIR__ . '/../inc/qa_tool_position.php';
$tables = qaToolPositionTables($konek);
foreach ($tables as $table) {
    $column = $konek->query("SHOW COLUMNS FROM `$table` LIKE 'posisi_alat'");
    if ($column->num_rows) continue;
    if (!$konek->query("ALTER TABLE `$table` ADD posisi_alat ENUM('SEKSI','QA') NOT NULL DEFAULT 'SEKSI'")) throw new RuntimeException($konek->error);
    // Only initialize the new column. Reruns must preserve later receipt changes.
    $hasHandover = $konek->query("SHOW COLUMNS FROM `$table` LIKE 'status_penyerahan'");
    if ($hasHandover->num_rows && !$konek->query("UPDATE `$table` SET posisi_alat='QA' WHERE status_penyerahan IN ('HOLD_QA','MENUNGGU_SEKSI')")) throw new RuntimeException($konek->error);
    $hasItems = $konek->query("SHOW TABLES LIKE 'qa_st_item'");
    if ($hasItems->num_rows && !$konek->query("UPDATE `$table` JOIN qa_st_item ON qa_st_item.active_key=UPPER(TRIM(`$table`.no_part)) SET `$table`.posisi_alat='QA' WHERE qa_st_item.status IN ('DI_QA','MENUNGGU_SEKSI')")) throw new RuntimeException($konek->error);
    echo "$table: posisi_alat siap.\n";
}
echo "Posisi alat ENUM('SEKSI','QA'), default SEKSI, siap.\n";
