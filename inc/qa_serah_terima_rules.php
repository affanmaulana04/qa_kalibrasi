<?php
function stDocumentNumberLabel($number) {
    return preg_match('/^BATAL-[0-9]+$/D', (string)$number)
        ? 'Dibatalkan (tanpa nomor)' : $number;
}

function stKind($value) {
    $kind = strtolower(trim((string)$value));
    if (!in_array($kind, ['kalibrasi', 'registrasi'], true)) {
        throw new RuntimeException('Jenis serah terima tidak valid.');
    }
    return $kind;
}
function stScheduleGroup($due, $today) {
    $due = substr((string)$due, 0, 10);
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $due);
    if (!$date || $date->format('Y-m-d') !== $due) return 'lainnya';
    return $due === $today ? 'hari_ini' : ($due < $today ? 'terlewat' : 'lainnya');
}
function stTransition($kind, $action) {
    $registration = stKind($kind) === 'registrasi';
    $rules = [
        'receive' => ['serah_terima_qa', 'MENUNGGU_QA', "status='DI_QA',diterima_qa=?,diterima_at=NOW()"],
        'return' => ['serah_terima_qa', 'DI_QA', "status='MENUNGGU_SEKSI',dikembalikan_qa=?,dikembalikan_at=NOW()"],
        'finish' => ['serah_terima', 'MENUNGGU_SEKSI', "status='SELESAI',diterima_seksi=?,selesai_at=NOW(),active_key=NULL"],
        'cancel' => [$registration ? 'serah_terima_qa' : 'serah_terima', $registration ? 'MENUNGGU_SEKSI' : 'MENUNGGU_QA', "status='DIBATALKAN',dibatalkan_oleh=?,dibatalkan_at=NOW(),active_key=NULL,alasan_batal=COALESCE(?, '')"]
    ];
    if (!isset($rules[$action]) || ($registration && in_array($action, ['receive','return'], true))) {
        throw new RuntimeException('Tindakan tidak sesuai jenis serah terima.');
    }
    return $rules[$action];
}
