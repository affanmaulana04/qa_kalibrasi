<?php
require_once __DIR__ . '/qa_registration_flow.php';
require_once __DIR__ . '/qa_section_identity.php';
function stItemNotes($raw, $keyField, array $selected) {
    if (!is_string($raw) || strlen($raw) > 1000000) throw new RuntimeException('Keterangan alat tidak valid.');
    $rows = json_decode($raw, true);
    if (!is_array($rows) || count($rows) > count($selected)) throw new RuntimeException('Keterangan alat tidak sesuai pilihan.');
    $notes = [];
    $allowed = array_map('strval', $selected);
    foreach ($rows as $row) {
        if (!is_array($row) || !is_scalar($row[$keyField] ?? null) || !is_string($row['keterangan'] ?? null)) throw new RuntimeException('Keterangan alat tidak valid.');
        $key = trim((string)$row[$keyField]);
        if ($keyField === 'no_alat') $key = strtoupper($key);
        if (!in_array($key, $allowed, true) || array_key_exists($key, $notes) || strlen($row['keterangan']) > 2000) throw new RuntimeException('Keterangan alat tidak sesuai pilihan atau melebihi 2000 karakter.');
        $notes[$key] = trim($row['keterangan']);
    }
    return $notes;
}

// Caller holds WRITE locks on qa_st_dokumen and qa_st_item.
function stReleaseCancelledNumbers() {
    stQuery("UPDATE qa_st_dokumen
        JOIN (SELECT dokumen_id FROM qa_st_item GROUP BY dokumen_id
              HAVING COUNT(*)>0 AND SUM(status<>'DIBATALKAN')=0) cancelled
          ON cancelled.dokumen_id=qa_st_dokumen.id
        SET nomor=CONCAT('BATAL-',qa_st_dokumen.id)
        WHERE nomor NOT LIKE 'BATAL-%'");
}

// Called only after authorization and the MyISAM table lock in the handover API.
function stCreateDocuments($kind, $section, $numbers, $note, $accessSql, array $notes = []) {
    global $konek;

    $availability = $kind === 'registrasi'
        ? "qa_part.status_penyerahan='HOLD_QA' AND (" . qaRegistrationReadySql('qa_part.no_part') . ')'
        : "qa_part.status_penyerahan='DITERIMA_SEKSI' AND LOWER(qa_part.status)='aktif'";
    $groups = [];

    // Validate the complete selection before writing any document.
    foreach ($numbers as $number) {
        if (stQuery('SELECT id FROM qa_st_item WHERE active_key=?', [$number])) {
            throw new RuntimeException('Alat ' . $number . ' masih dalam proses serah terima.');
        }
        $rows = stQuery(
            "SELECT qa_part.no_part,qa_part.nama_part,qa_part.spesifikasi,qa_part.merk,qa_part.seksi_pemilik
             FROM qa_part
             JOIN qa_alat_registry
               ON UPPER(TRIM(qa_alat_registry.no_part))=UPPER(TRIM(qa_part.no_part))
             WHERE UPPER(TRIM(qa_part.no_part))=?
               AND qa_alat_registry.status_alat='AKTIF'
               AND ($availability) AND ($accessSql)
             LIMIT 1",
            [$number]
        );
        if (!$rows) {
            throw new RuntimeException('Alat ' . $number . ' tidak tersedia atau di luar akses seksi.');
        }
        $tool = $rows[0];
        $owner = qaCanonicalSectionName($konek, $tool['seksi_pemilik']);
        if ($owner === '' || ($section !== '' && strcasecmp($owner, $section) !== 0)) {
            throw new RuntimeException('Seksi alat ' . $number . ' tidak sesuai pilihan.');
        }
        $key = strtoupper($owner);
        if (!isset($groups[$key])) {
            $groups[$key] = ['seksi' => $owner, 'tools' => []];
        }
        $groups[$key]['tools'][] = $tool;
    }
    ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);

    $year = date('Y');
    $months = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
    $month = $months[(int)date('n')];
    stReleaseCancelledNumbers();
    $used = [];
    foreach (stQuery('SELECT nomor FROM qa_st_dokumen WHERE YEAR(dibuat_at)=?', [$year]) as $document) {
        if (preg_match('~^([1-9][0-9]*)/ST/(?:KALIBRASI|REGISTRASI)/[IVX]+/' . $year . '$~D', $document['nomor'], $match)) {
            $used[(int)$match[1]] = true;
        }
    }
    $seq = 1;
    $created = [];
    $createdIds = [];

    try {
        foreach ($groups as $group) {
            while (isset($used[$seq])) $seq++;
            $used[$seq] = true;
            $nomor = $seq . '/ST/' . strtoupper($kind) . '/' . $month . '/' . $year;
            stQuery(
                'INSERT INTO qa_st_dokumen (nomor,seksi,pemberi,dibuat_at,jenis,seksi_master_id) VALUES (?,?,?,NOW(),?,?)',
                [$nomor, $group['seksi'], stActor(), $kind, qaResolveSection($konek, $group['seksi'])['id'] ?? null]
            );
            $id = mysqli_insert_id($konek);
            $createdIds[] = $id;
            foreach ($group['tools'] as $tool) {
                stQuery(
                    'INSERT INTO qa_st_item
                        (dokumen_id,no_alat,nama_alat,spesifikasi,merk,keterangan,active_key,status)
                     VALUES (?,?,?,?,?,?,?,?)',
                    [
                        $id, $tool['no_part'], $tool['nama_part'],
                        (string)$tool['spesifikasi'], (string)$tool['merk'], $notes[strtoupper(trim($tool['no_part']))] ?? $note,
                        strtoupper(trim($tool['no_part'])),
                        $kind === 'registrasi' ? 'MENUNGGU_SEKSI' : 'MENUNGGU_QA'
                    ]
                );
            }
            $created[] = [
                'id' => $id, 'nomor' => $nomor,
                'seksi' => $group['seksi'], 'jumlah_alat' => count($group['tools'])
            ];
        }
        if ($kind === 'registrasi') {
            foreach ($numbers as $number) {
                stQuery(
                    "UPDATE qa_part SET status_penyerahan='MENUNGGU_SEKSI'
                     WHERE UPPER(TRIM(no_part))=? AND status_penyerahan='HOLD_QA'",
                    [$number]
                );
            }
        }
    } catch (Throwable $error) {
        // MyISAM has no rollback: compensate all writes while holding the same exclusive lock.
        if ($kind === 'registrasi') {
            foreach ($numbers as $number) {
                stQuery(
                    "UPDATE qa_part SET status_penyerahan='HOLD_QA'
                     WHERE UPPER(TRIM(no_part))=? AND status_penyerahan='MENUNGGU_SEKSI'",
                    [$number]
                );
            }
        }
        foreach ($createdIds as $id) {
            stQuery('DELETE FROM qa_st_item WHERE dokumen_id=?', [$id]);
            stQuery('DELETE FROM qa_st_dokumen WHERE id=?', [$id]);
        }
        throw $error;
    }

    return [
        'id' => $created[0]['id'],
        'nomor' => $created[0]['nomor'],
        'documents' => $created
    ];
}
