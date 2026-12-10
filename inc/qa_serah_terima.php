<?php
session_start();
require_once __DIR__ . '/inc_koneksi.php';
require_once __DIR__ . '/qa_rbac.php';
require_once __DIR__ . '/qa_seksi_akses.php';
require_once __DIR__ . '/qa_serah_terima_rules.php';
qaRbacRequireAny($konek, ['serah_terima', 'serah_terima_qa'], true);

function stQuery($sql, $args = []) {
    global $konek;
    $stmt = $konek->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Data serah terima belum tersedia. Pastikan database/qa_serah_terima.sql sudah diimport.');
    }
    if ($args) {
        $types = str_repeat('s', count($args));
        $stmt->bind_param($types, ...$args);
    }
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Penyimpanan gagal. Muat ulang untuk memeriksa status terakhir.');
    }
    $result = $stmt->get_result();
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
}
function stH($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function stDate($value) {
    return $value ? date('d-m-Y', strtotime($value)) : '-';
}
function stSections() {
    global $konek;
    if (qaRbacIsAdmin($konek)) {
        return array_column(stQuery("SELECT DISTINCT TRIM(seksi_pemilik) nama FROM qa_part WHERE TRIM(seksi_pemilik)<>'' ORDER BY nama"), 'nama');
    }
    return qaSeksiAkses($konek);
}
function stCanChooseSection() {
    global $konek;
    return qaRbacIsAdmin($konek) || qaRbacCan($konek, 'serah_terima_qa');
}
function stOwnerSection($requested = '') {
    global $konek;
    $requested = trim((string)$requested);
    if (stCanChooseSection()) {
        stRequireSection($requested);
        return $requested;
    }
    $sections = stSections();
    $sections = array_values(array_filter((array)$sections, function ($value) {
        return trim((string)$value) !== '';
    }));
    if (!$sections) {
        throw new RuntimeException('Akses seksi pada role belum diatur. Hubungi admin.');
    }
    $owner = '';
    if (count($sections) === 1) {
        $owner = $sections[0];
    } else {
        $rows = stQuery('SELECT seksi FROM `user` WHERE uid=? LIMIT 1', [(string)$_SESSION['userid']]);
        $identity = trim((string)($rows[0]['seksi'] ?? ''));
        foreach ($sections as $section) {
            if ($identity !== '' && strcasecmp(trim($section), $identity) === 0) {
                $owner = $section;
                break;
            }
        }
    }
    if ($owner === '') {
        throw new RuntimeException('Seksi akun belum cocok dengan akses role. Minta admin menyesuaikan seksi akun atau akses role.');
    }
    $owner = trim((string)$owner);
    if ($requested !== '' && strcasecmp($requested, $owner) !== 0) {
        throw new RuntimeException('Seksi penyerahan harus sesuai seksi akun.');
    }
    return $owner;
}
function stRequireSection($section) {
    global $konek;
    if (qaRbacIsAdmin($konek)) {
        return;
    }
    foreach (stSections() as $allowed) {
        if (strcasecmp(trim($allowed), trim($section)) === 0) {
            return;
        }
    }
    throw new RuntimeException('Seksi tidak termasuk akses role pengguna.');
}
function stDocument($id) {
    $rows = stQuery('SELECT * FROM qa_st_dokumen WHERE id=?', [$id]);
    if (!$rows) {
        throw new RuntimeException('Dokumen tidak ditemukan.');
    }
    stRequireSection($rows[0]['seksi']);
    return $rows[0];
}
function stActor() {
    global $stActorName;
    return $stActorName;
}
if (empty($_SESSION['qa_st_csrf'])) {
    $_SESSION['qa_st_csrf'] = bin2hex(random_bytes(24));
}

$actorRows = stQuery('SELECT uname FROM `user` WHERE uid=? LIMIT 1', [(string)$_SESSION['userid']]);
$stActorName = (string)($actorRows[0]['uname'] ?? $_SESSION['userid']);
