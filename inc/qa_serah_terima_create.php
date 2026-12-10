<?php
// Called only after authorization and the MyISAM table lock in the handover API.
function stCreateDocuments($kind, $section, $numbers, $note, $accessSql) {
    global $konek;

    $availability = $kind === 'registrasi'
        ? "qa_part.status_penyerahan='HOLD_QA'"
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
        $owner = trim((string)$tool['seksi_pemilik']);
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
    $sequence = stQuery(
        "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(nomor,'/',1) AS UNSIGNED)),0) jumlah
         FROM qa_st_dokumen WHERE YEAR(dibuat_at)=?",
        [$year]
    );
    $seq = (int)$sequence[0]['jumlah'];
    $created = [];
    $createdIds = [];

    try {
        foreach ($groups as $group) {
            $nomor = (++$seq) . '/ST/' . strtoupper($kind) . '/' . $month . '/' . $year;
            stQuery(
                'INSERT INTO qa_st_dokumen (nomor,seksi,pemberi,dibuat_at,jenis) VALUES (?,?,?,NOW(),?)',
                [$nomor, $group['seksi'], stActor(), $kind]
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
                        (string)$tool['spesifikasi'], (string)$tool['merk'], $note,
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
