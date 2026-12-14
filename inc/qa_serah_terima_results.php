<?php
/** Use submission time so external certificates with a backdated actual date still count. */
function stReturnCalibration(array $item, array $doc): array {
    $since = ($item['diterima_at'] ?? '') ?: ($doc['dibuat_at'] ?? '');
    $result = stQuery("SELECT id,status_kalibrasi,status_validasi,jenis_transaksi
        FROM qa_pengecekan
        WHERE UPPER(TRIM(no_part))=UPPER(TRIM(?)) AND created_at>=?
          AND COALESCE(jenis_transaksi,'update_hasil_kalibrasi')<>'registrasi_alat'
          AND COALESCE(nomor_pengecekan,'') NOT LIKE 'QA-REG-%'
        ORDER BY id DESC LIMIT 1", [$item['no_alat'], $since]);
    $row = $result[0] ?? null;
    $status = strtoupper(trim((string)($row['status_kalibrasi'] ?? '')));
    $aliases = ['GOOD'=>'OK','LULUS'=>'OK','PASS'=>'OK','NG'=>'NOT GOOD','BAD'=>'NOT GOOD'];
    $status = $aliases[$status] ?? $status;
    if (($row['jenis_transaksi'] ?? '') === 'pemeriksaan_visual') $status = 'RUSAK VISUAL';
    $known = in_array($status, ['OK','NOT GOOD','RUSAK','RUSAK VISUAL','DISCONTINUE','DITARIK TECHNICAL'], true);
    $rejected = in_array(strtolower(trim((string)($row['status_validasi'] ?? ''))), ['ditolak_pemeriksa','ditolak_penyetuju'], true);
    return ['calibration_ready'=>$row && $known && !$rejected,
        'calibration_status'=>$status, 'calibration_non_ok'=>$row && $known && $status !== 'OK'];
}

function stRequireReturnCalibrations(array $items, array $doc): array {
    $checked = $missing = [];
    foreach ($items as $item) {
        $state = stReturnCalibration($item, $doc);
        $checked[$item['id']] = $state;
        if (!$state['calibration_ready']) $missing[] = $item['no_alat'];
    }
    if ($missing) throw new RuntimeException('No. alat ' . implode(', ', $missing) . ' belum dilakukan kalibrasi pada serah terima ini atau hasil terakhir ditolak.');
    return $checked;
}
