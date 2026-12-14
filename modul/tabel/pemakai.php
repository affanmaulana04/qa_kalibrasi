<?php
session_start();
if (empty($_SESSION['login'])) {
    header('Location: ../../logout.php');
    exit;
}

require_once __DIR__ . '/../../inc/inc_koneksi.php';
require_once __DIR__ . '/../../inc/qa_rbac.php';

if (!qaRbacIsAdmin($konek)) {
    http_response_code(403);
    exit('Hanya Admin QA.');
}
qaRbacRequire($konek, 'pengguna', false);

header('Location: ../akses/roles.php#daftar-pemakai');
exit;
