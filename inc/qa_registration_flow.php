<?php
/** Latest actual calibration result; a registration record is never a result. */
function qaFirstCalibrationState(mysqli $db, string $number): string {
    $stmt = $db->prepare("SELECT status_validasi,status_kalibrasi FROM qa_pengecekan
        WHERE UPPER(TRIM(no_part))=UPPER(TRIM(?))
          AND COALESCE(jenis_transaksi,'update_hasil_kalibrasi')<>'registrasi_alat'
          AND COALESCE(nomor_pengecekan,'') NOT LIKE 'QA-REG-%'
        ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('s', $number);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) return 'belum_kalibrasi';
    $validation = strtolower(trim((string)$row['status_validasi']));
    if (in_array($validation, ['menunggu_pemeriksa','menunggu_penyetuju'], true)) return 'menunggu_validasi';
    if (in_array($validation, ['ditolak_pemeriksa','ditolak_penyetuju'], true)) return 'ditolak';
    if ($validation === 'final_disetujui') {
        return in_array(strtoupper(trim((string)$row['status_kalibrasi'])), ['OK','GOOD','LULUS','PASS'], true)
            ? 'siap_diserahkan' : 'tidak_lulus';
    }
    return 'menunggu_validasi';
}

/** One readiness predicate for the picker, count and locked create endpoint. */
function qaRegistrationReadySql(string $column): string {
    if (!in_array($column, ['p.no_part','qa_part.no_part'], true)) throw new InvalidArgumentException('Kolom alat tidak valid.');
    return "(SELECT CONCAT(LOWER(TRIM(status_validasi)),':',UPPER(TRIM(status_kalibrasi)))
        FROM qa_pengecekan WHERE UPPER(TRIM(qa_pengecekan.no_part))=UPPER(TRIM($column))
          AND COALESCE(jenis_transaksi,'update_hasil_kalibrasi')<>'registrasi_alat'
          AND COALESCE(nomor_pengecekan,'') NOT LIKE 'QA-REG-%'
        ORDER BY id DESC LIMIT 1) IN ('final_disetujui:OK','final_disetujui:GOOD','final_disetujui:LULUS','final_disetujui:PASS')";
}
