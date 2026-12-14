<?php
function qaToolPositionTables(mysqli $db): array {
    $existing = array_column($db->query('SHOW TABLES')->fetch_all(MYSQLI_NUM), 0);
    return array_values(array_intersect(
        ['qa_part','qa_alat_ng','qa_alat_rusak','qa_alat_discontinue','qa_alat_ditarik'], $existing
    ));
}

function qaToolPositionAfterReceipt(string $action): ?string {
    if ($action === 'receive') return 'QA';
    if ($action === 'finish') return 'SEKSI';
    return null;
}

/** Caller holds WRITE locks for the affected master/archive tables. */
function qaUpdateToolPosition(mysqli $db, array $tables, array $numbers, string $position): void {
    if (!in_array($position, ['QA','SEKSI'], true) || !$numbers) throw new InvalidArgumentException('Posisi alat tidak valid.');
    $allowed = ['qa_part','qa_alat_ng','qa_alat_rusak','qa_alat_discontinue','qa_alat_ditarik'];
    $marks = implode(',', array_fill(0, count($numbers), '?'));
    $values = array_merge([$position], array_map(static function ($no) { return strtoupper(trim((string)$no)); }, $numbers));
    foreach ($tables as $table) {
        if (!in_array($table, $allowed, true)) throw new InvalidArgumentException('Tabel posisi alat tidak valid.');
        $stmt = $db->prepare("UPDATE `$table` SET posisi_alat=? WHERE UPPER(TRIM(no_part)) IN ($marks)");
        $stmt->bind_param(str_repeat('s', count($values)), ...$values);
        $stmt->execute();
        $stmt->close();
    }
}
