<?php
require __DIR__ . '/../../../inc/qa_serah_terima.php';
header('Content-Type: application/json; charset=utf-8');
$locked = false;
try {
    $action = (string)($_GET['action'] ?? $_POST['action'] ?? '');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['qa_st_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Sesi formulir kedaluwarsa. Muat ulang halaman.');
        }
    }
    if ($action === 'tools') {
        $section = stOwnerSection($_GET['seksi'] ?? '');
        $rows = stQuery("SELECT p.no_part,p.nama_part,p.spesifikasi,p.merk,i.status,i.dokumen_id
            FROM qa_part p JOIN qa_alat_registry r ON UPPER(TRIM(r.no_part))=UPPER(TRIM(p.no_part))
            LEFT JOIN qa_st_item i ON i.active_key=UPPER(TRIM(p.no_part))
            WHERE TRIM(p.seksi_pemilik)=? AND r.status_alat='AKTIF' ORDER BY p.no_part", [$section]);
        $unique = [];
        foreach ($rows as $row) {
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
            $data[] = $doc;
        }
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new RuntimeException('Permintaan tidak valid.');
    } elseif ($action === 'create') {
        qaRbacRequire($konek, 'serah_terima', true);
        $section = stOwnerSection($_POST['seksi'] ?? '');
        $numbers = array_values(array_unique(array_map(function ($no) {
            return strtoupper(trim((string)$no));
        }, (array)($_POST['numbers'] ?? []))));
        $note = trim((string)($_POST['note'] ?? ''));
        if (!$numbers || strlen($note) > 2000 || $section === '') {
            throw new RuntimeException('Pilih alat dan isi seksi. Keterangan maksimal 2000 karakter.');
        }
        if (!mysqli_query($konek, 'LOCK TABLES qa_st_dokumen WRITE, qa_st_item WRITE, qa_part READ, qa_alat_registry READ')) {
            throw new RuntimeException('Serah terima sedang diproses. Coba lagi.');
        }
        $locked = true;
        $tools = [];
        foreach ($numbers as $number) {
            if (stQuery('SELECT id FROM qa_st_item WHERE active_key=?', [$number])) {
                throw new RuntimeException('Alat ' . $number . ' masih dalam proses serah terima.');
            }
            $rows = stQuery("SELECT qa_part.no_part,qa_part.nama_part,qa_part.spesifikasi,qa_part.merk
                FROM qa_part JOIN qa_alat_registry ON UPPER(TRIM(qa_alat_registry.no_part))=UPPER(TRIM(qa_part.no_part))
                WHERE UPPER(TRIM(qa_part.no_part))=? AND TRIM(qa_part.seksi_pemilik)=? AND qa_alat_registry.status_alat='AKTIF' LIMIT 1", [$number, $section]);
            if (!$rows) {
                throw new RuntimeException('Alat ' . $number . ' tidak aktif atau bukan milik seksi yang dipilih.');
            }
            $tools[] = $rows[0];
        }
        $year = date('Y');
        $month = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][(int)date('n')];
        $seq = (int)stQuery('SELECT COUNT(*) jumlah FROM qa_st_dokumen WHERE YEAR(dibuat_at)=?', [$year])[0]['jumlah'] + 1;
        $nomor = $seq . '/ST/KALIBRASI/' . $month . '/' . $year;
        stQuery('INSERT INTO qa_st_dokumen (nomor,seksi,pemberi,dibuat_at) VALUES (?,?,?,NOW())', [$nomor, $section, stActor()]);
        $id = mysqli_insert_id($konek);
        try {
            foreach ($tools as $tool) {
                stQuery('INSERT INTO qa_st_item (dokumen_id,no_alat,nama_alat,spesifikasi,merk,keterangan,active_key) VALUES (?,?,?,?,?,?,?)',
                    [$id, $tool['no_part'], $tool['nama_part'], (string)$tool['spesifikasi'], (string)$tool['merk'], $note, strtoupper(trim($tool['no_part']))]);
            }
        } catch (Throwable $e) {
            stQuery('DELETE FROM qa_st_item WHERE dokumen_id=?', [$id]);
            stQuery('DELETE FROM qa_st_dokumen WHERE id=?', [$id]);
            throw $e;
        }
        $data = ['id' => $id, 'nomor' => $nomor];
    } else {
        $id = (int)($_POST['id'] ?? 0);
        stDocument($id);
        $ids = array_values(array_unique(array_map('intval', (array)($_POST['items'] ?? []))));
        $rules = [
            'receive' => ['serah_terima_qa', 'MENUNGGU_QA', "status='DI_QA',diterima_qa=?,diterima_at=NOW()"],
            'return' => ['serah_terima_qa', 'DI_QA', "status='MENUNGGU_SEKSI',dikembalikan_qa=?,dikembalikan_at=NOW()"],
            'finish' => ['serah_terima', 'MENUNGGU_SEKSI', "status='SELESAI',diterima_seksi=?,selesai_at=NOW(),active_key=NULL"],
            'cancel' => ['serah_terima', 'MENUNGGU_QA', "status='DIBATALKAN',dibatalkan_oleh=?,dibatalkan_at=NOW(),active_key=NULL,alasan_batal=COALESCE(?, '')"]
        ];
        if (!isset($rules[$action]) || !$ids) {
            throw new RuntimeException('Pilih alat dan tindakan yang sesuai.');
        }
        list($permission, $expected, $set) = $rules[$action];
        qaRbacRequire($konek, $permission, true);
        $reason = trim((string)($_POST['reason'] ?? ''));
        if ($action === 'cancel' && ($reason === '' || strlen($reason) > 2000)) {
            throw new RuntimeException('Isi alasan pembatalan maksimal 2000 karakter.');
        }
        if (!mysqli_query($konek, 'LOCK TABLES qa_st_item WRITE')) {
            throw new RuntimeException('Dokumen sedang diproses. Coba lagi.');
        }
        $locked = true;
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $rows = stQuery("SELECT id,status FROM qa_st_item WHERE dokumen_id=? AND id IN ($marks)", array_merge([$id], $ids));
        if (count($rows) !== count($ids)) {
            throw new RuntimeException('Pilihan alat tidak sesuai dokumen.');
        }
        foreach ($rows as $row) {
            if ($row['status'] !== $expected) {
                throw new RuntimeException('Status alat sudah berubah. Muat ulang daftar.');
            }
        }
        $args = [stActor()];
        if ($action === 'cancel') {
            $args[] = $reason;
        }
        stQuery("UPDATE qa_st_item SET $set WHERE dokumen_id=? AND id IN ($marks) AND status=?", array_merge($args, [$id], $ids, [$expected]));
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
