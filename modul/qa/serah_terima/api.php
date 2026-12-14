<?php
require __DIR__ . '/../../../inc/qa_serah_terima.php';
require_once __DIR__ . '/../../../inc/qa_serah_terima_create.php';
require_once __DIR__ . '/../../../inc/qa_tool_position.php';
require_once __DIR__ . '/../../../inc/qa_serah_terima_results.php';
header('Content-Type: application/json; charset=utf-8');
$locked = false;
try {
    $action = (string)($_GET['action'] ?? $_POST['action'] ?? '');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['qa_st_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Sesi formulir kedaluwarsa. Muat ulang halaman.');
        }
    }
    if ($action === 'hold_count') {
        qaRbacRequire($konek, 'serah_terima_qa', true);
        $count = 0;
        foreach (stQuery("SELECT seksi_pemilik FROM qa_part WHERE status_penyerahan='HOLD_QA' AND (" . qaRegistrationReadySql('qa_part.no_part') . ')') as $row) {
            try { stRequireSection($row['seksi_pemilik']); $count++; } catch (RuntimeException $e) {}
        }
        $data = ['count' => $count];
    } elseif ($action === 'tools') {
        $kind = stKind($_GET['jenis'] ?? 'kalibrasi');
        qaRbacRequire($konek, $kind === 'registrasi' ? 'serah_terima_qa' : 'serah_terima', true);
        $requestedSection = $_GET['seksi'] ?? '';
        if (!is_string($requestedSection)) throw new RuntimeException('Seksi tidak valid.');
        $section = $kind === 'registrasi' && trim($requestedSection) === ''
            ? '' : stOwnerSection($requestedSection);
        if ($kind === 'kalibrasi' && $section === '') {
            throw new RuntimeException('Pilih seksi untuk serah terima kalibrasi.');
        }
        $availability = $kind === 'registrasi'
            ? "p.status_penyerahan='HOLD_QA' AND (" . qaRegistrationReadySql('p.no_part') . ')'
            : "p.status_penyerahan='DITERIMA_SEKSI' AND LOWER(p.status)='aktif'";
        $sectionFilter = $section === '' ? '' : ' AND TRIM(p.seksi_pemilik)=?';
        $accessSql = qaSeksiSql($konek, 'p.seksi_pemilik');
        $orderBy = $kind === 'registrasi'
            ? 'UPPER(TRIM(p.seksi_pemilik)),p.created_at,p.no_part'
            : "(p.jadwal_kalibrasi IS NULL OR p.jadwal_kalibrasi='0000-00-00'),p.jadwal_kalibrasi,p.no_part";
        $rows = stQuery(
            "SELECT p.no_part,p.nama_part,p.spesifikasi,p.merk,p.jadwal_kalibrasi,
                    p.seksi_pemilik,p.created_at,
                    GREATEST(0,DATEDIFF(CURDATE(),p.created_at)) hari_menunggu,
                    i.status,i.dokumen_id
             FROM qa_part p
             JOIN qa_alat_registry r ON UPPER(TRIM(r.no_part))=UPPER(TRIM(p.no_part))
             LEFT JOIN qa_st_item i ON i.active_key=UPPER(TRIM(p.no_part))
             WHERE r.status_alat='AKTIF' AND ($availability) AND ($accessSql) $sectionFilter
             ORDER BY $orderBy",
            $section === '' ? [] : [$section]
        );

        $unique = [];
        foreach ($rows as $row) {
            $row['kelompok_jadwal'] = stScheduleGroup($row['jadwal_kalibrasi'], date('Y-m-d'));
            $unique[strtoupper(trim($row['no_part']))] = $row;
        }
        $data = array_values($unique);
    } elseif ($action === 'list') {
        $data = [];
        foreach (stQuery('SELECT * FROM qa_st_dokumen ORDER BY id DESC') as $doc) {
            try {
                stRequireSection($doc['seksi']);
            } catch (RuntimeException $e) {
                continue;
            }
            $doc['items'] = stQuery('SELECT * FROM qa_st_item WHERE dokumen_id=? ORDER BY id', [$doc['id']]);
            if (($doc['jenis'] ?? 'kalibrasi') === 'kalibrasi') {
                foreach ($doc['items'] as &$item) {
                    if ($item['status'] === 'DI_QA') $item = array_merge($item, stReturnCalibration($item, $doc));
                }
                unset($item);
            }
            $doc['nomor'] = stDocumentNumberLabel($doc['nomor']);
            $data[] = $doc;
        }
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new RuntimeException('Permintaan tidak valid.');
    } elseif ($action === 'create') {
        $kind = stKind($_POST['jenis'] ?? 'kalibrasi');
        qaRbacRequire($konek, $kind === 'registrasi' ? 'serah_terima_qa' : 'serah_terima', true);
        $requestedSection = $_POST['seksi'] ?? '';
        if (!is_string($requestedSection)) throw new RuntimeException('Seksi tidak valid.');
        $section = $kind === 'registrasi' && trim($requestedSection) === ''
            ? '' : stOwnerSection($requestedSection);
        if ($kind === 'kalibrasi' && $section === '') {
            throw new RuntimeException('Pilih seksi untuk serah terima kalibrasi.');
        }
        $inputNumbers = $_POST['numbers'] ?? [];
        if (!is_array($inputNumbers) || array_filter($inputNumbers, static function ($no) {
            return !is_string($no);
        })) {
            throw new RuntimeException('Daftar nomor alat tidak valid.');
        }
        $numbers = array_values(array_unique(array_map(static function ($no) {
            return strtoupper(trim($no));
        }, $inputNumbers)));
        $note = is_string($_POST['note'] ?? '') ? trim($_POST['note'] ?? '') : '';
        if (!$numbers || in_array('', $numbers, true) || strlen($note) > 2000) {
            throw new RuntimeException('Pilih alat. Keterangan maksimal 2000 karakter.');
        }
        $notes = stItemNotes($_POST['notes'] ?? '[]', 'no_alat', $numbers);
        // Resolve section permissions before acquiring the MyISAM lock.
        $accessSql = qaSeksiSql($konek, 'qa_part.seksi_pemilik');
        if (!mysqli_query(
            $konek,
            'LOCK TABLES qa_st_dokumen WRITE, qa_st_item WRITE, qa_part WRITE, qa_alat_registry READ, qa_pengecekan READ, qa_seksi_master READ'
        )) {
            throw new RuntimeException('Serah terima sedang diproses. Coba lagi.');
        }
        $locked = true;
        $data = stCreateDocuments($kind, $section, $numbers, $note, $accessSql, $notes);

    } else {
        $id = (int)($_POST['id'] ?? 0);
        $doc = stDocument($id);
        $ids = array_values(array_unique(array_map('intval', (array)($_POST['items'] ?? []))));
        if (!$ids) throw new RuntimeException('Pilih minimal satu alat.');
        $notes = $action === 'return' ? stItemNotes($_POST['notes'] ?? '[]', 'id', $ids) : [];
        list($permission, $expected, $set) = stTransition($doc['jenis'] ?? 'kalibrasi', $action);
        qaRbacRequire($konek, $permission, true);
        $reason = trim((string)($_POST['reason'] ?? ''));
        if ($action === 'cancel' && ($reason === '' || strlen($reason) > 2000)) {
            throw new RuntimeException('Isi alasan pembatalan maksimal 2000 karakter.');
        }
        $positionTables = qaToolPositionTables($konek);
        $transitionLocks = 'qa_st_dokumen WRITE, qa_st_item WRITE';
        if ($action === 'return') $transitionLocks .= ',qa_pengecekan READ';
        foreach ($positionTables as $positionTable) $transitionLocks .= ',`' . $positionTable . '` WRITE';
        if (!mysqli_query($konek, 'LOCK TABLES ' . $transitionLocks)) {
            throw new RuntimeException('Dokumen sedang diproses. Coba lagi.');
        }
        $locked = true;
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $rows = stQuery("SELECT id,status,no_alat,diterima_at FROM qa_st_item WHERE dokumen_id=? AND id IN ($marks)", array_merge([$id], $ids));
        if (count($rows) !== count($ids)) {
            throw new RuntimeException('Pilihan alat tidak sesuai dokumen.');
        }
        foreach ($rows as $row) {
            if ($row['status'] !== $expected) {
                throw new RuntimeException('Status alat sudah berubah. Muat ulang daftar.');
            }
        }
        if ($action === 'return') {
            $calibrations = stRequireReturnCalibrations($rows, $doc);
            foreach ($calibrations as $itemId => $state) {
                if ($state['calibration_non_ok'] && !array_key_exists($itemId, $notes)) $notes[$itemId] = 'Kondisi alat (' . $state['calibration_status'] . ')';
            }
        }
        $args = [stActor()];
        if ($action === 'cancel') {
            $args[] = $reason;
        }
        if ($notes) {
            $set .= ',keterangan=CASE qa_st_item.id';
            foreach ($notes as $itemId => $itemNote) {
                $set .= ' WHEN ? THEN ?';
                $args[] = (string)$itemId;
                $args[] = $itemNote;
            }
            $set .= ' ELSE qa_st_item.keterangan END';
        }
        if (($doc['jenis'] ?? 'kalibrasi') === 'registrasi') {
            // One locked statement changes receipt and tool availability together; the DB uses MyISAM.
            $heldIds = [];
            foreach ($rows as $row) {
                $part = stQuery("SELECT id,status_penyerahan FROM qa_part WHERE UPPER(TRIM(no_part))=? AND status_penyerahan IN ('MENUNGGU_SEKSI','DITERIMA_SEKSI')", [strtoupper(trim($row['no_alat']))]);
                if (!$part) throw new RuntimeException('Status penyerahan alat berubah. Muat ulang daftar.');
                if ($part[0]['status_penyerahan'] === 'MENUNGGU_SEKSI') $heldIds[] = (int)$part[0]['id'];
            }
            $nextState = $action === 'finish' ? 'DITERIMA_SEKSI' : 'HOLD_QA';
            $nextStatus = $action === 'finish' ? 'aktif' : 'nonaktif';
            // Legacy registration documents may refer to an already-active tool: retain its availability.
            $heldIdSql = $heldIds ? implode(',', $heldIds) : '0';
            $partSet = "qa_part.status=IF(qa_part.id IN ($heldIdSql),'$nextStatus',qa_part.status),qa_part.status_penyerahan=IF(qa_part.id IN ($heldIdSql),'$nextState',qa_part.status_penyerahan)";
            $itemSet = preg_replace('/^status=/', 'qa_st_item.status=', $set);
            $itemSet = str_replace(',keterangan=', ',qa_st_item.keterangan=', $itemSet);
            stQuery("UPDATE qa_st_item JOIN qa_part ON UPPER(TRIM(qa_part.no_part))=UPPER(TRIM(qa_st_item.no_alat)) SET $itemSet,$partSet WHERE qa_st_item.dokumen_id=? AND qa_st_item.id IN ($marks) AND qa_st_item.status=?", array_merge($args, [$id], $ids, [$expected]));
        } else {
            stQuery("UPDATE qa_st_item SET $set WHERE dokumen_id=? AND id IN ($marks) AND status=?", array_merge($args, [$id], $ids, [$expected]));
        }
        $nextPosition = qaToolPositionAfterReceipt($action);
        if ($nextPosition !== null) qaUpdateToolPosition($konek, $positionTables, array_column($rows, 'no_alat'), $nextPosition);
        if ($action === 'cancel') stReleaseCancelledNumbers();
        $data = true;
    }
    if ($locked) {
        mysqli_query($konek, 'UNLOCK TABLES');
    }
    echo json_encode(['status' => 'success', 'data' => $data], JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    if ($locked) {
        mysqli_query($konek, 'UNLOCK TABLES');
    }
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'Proses gagal. Muat ulang dan periksa status terakhir.'], JSON_INVALID_UTF8_SUBSTITUTE);
}
