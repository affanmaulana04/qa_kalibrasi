<?php
session_start();
if (empty($_SESSION['login'])) {
    header('Location: ../../logout.php');
    exit;
}
include '../../inc/inc_koneksi.php';
require_once __DIR__ . '/../../inc/qa_rbac.php';
if (empty($_SESSION['qa_user_admin_csrf']))
    $_SESSION['qa_user_admin_csrf'] = bin2hex(random_bytes(20));

if (!qaRbacIsAdmin($konek)) {
    http_response_code(403);
    exit('Hanya Admin QA.');
}
qaRbacRequire($konek, 'pengguna', false);
$is_admin = strtoupper((string)($_SESSION['admin'] ?? 'N')) === 'Y' || strtolower((string)($_SESSION['role'] ?? '')) === 'admin';
if (!$is_admin) {
    http_response_code(403);
    exit('Akses ditolak.');
}
$target = trim((string)($_GET['xuid'] ?? ''));
$q = mysqli_query($konek, "SELECT uid,uname FROM `user` WHERE uid='" . mysqli_real_escape_string($konek, $target) . "' LIMIT 1");
$u = $q?mysqli_fetch_assoc($q):null;
if (!$u)
    exit('User tidak ditemukan.');
$nama_pemakai = $_SESSION['username'] ?? $_SESSION['userid'] ?? '';
?>
<!DOCTYPE html>
<html lang="id">
    <head>
        <link rel="icon" type="image/png" href="/qa_kalibrasi/images/favicon-toto-qa.png?v=1">
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <title>Reset Password QA</title>
        <link href="../../css/bootstrap.min.css" rel="stylesheet">
        <link href="../../font-awesome-4.3.0/css/font-awesome.min.css" rel="stylesheet">
        <link href="../../css/bootstrap-dialog.css" rel="stylesheet">
        <style>
            body {
                padding-top: 70px;
                background: #f4f6f9
            }
            .card {
                background: #fff;
                border: 1px solid #ddd;
                border-radius: 10px;
                padding: 24px;
                margin-bottom: 20px
            }
            .navbar-brand img {
                height: 25px;
                margin-top: -3px
            }
            .form-title {
                font-weight: 700;
                color: #1E3F66;
                margin-top: 0
            }
            .flag-box {
                padding: 15px;
                background: #f7f9fb;
                border: 1px solid #d9e2ec;
                border-radius: 8px
            }
            .btn-row {
                margin-top: 25px
            }
        </style>
    </head>
    <body>
        <nav class="navbar navbar-default navbar-fixed-top">
            <div class="container-fluid">
                <div class="navbar-header"><a class="navbar-brand" href="../../media.php"><img src="../../images/toto.png"></a></div>
                <ul class="nav navbar-nav navbar-left">
                    <li><a href="../akses/roles.php#daftar-pemakai"><i class="fa fa-arrow-left"></i> Daftar Pemakai QA</a></li>
                </ul>
                <ul class="nav navbar-nav navbar-right">
                    <li><a><i class="fa fa-user"></i> <?php echo htmlspecialchars($nama_pemakai, ENT_QUOTES); ?></a></li>
                    <li><a href="../../logout.php">Logout</a></li>
                </ul>
            </div>
        </nav>
        <div class="container">
            <div class="card">
                <h3 class="form-title">Reset Password</h3>
                <form id="formReset"><input type="hidden" name="qa_user_csrf" value="<?= htmlspecialchars($_SESSION['qa_user_admin_csrf'], ENT_QUOTES, 'UTF-8')?>"><input type="hidden" name="status_proses" value="resetpwd"><input type="hidden" name="input_uid" value="<?php echo htmlspecialchars($u['uid'], ENT_QUOTES); ?>"><input type="hidden" name="xloginid" value="<?php echo htmlspecialchars($_SESSION['userid'] ?? '', ENT_QUOTES); ?>"><div class="form-group"><label>ID</label><input class="form-control" value="<?php echo htmlspecialchars($u['uid'], ENT_QUOTES); ?>" readonly></div>
                    <div class="form-group"><label>Nama</label><input class="form-control" value="<?php echo htmlspecialchars($u['uname'], ENT_QUOTES); ?>" readonly></div>
                    <div class="form-group"><label>Password Baru *</label><input type="password" class="form-control" name="input_upwd" id="input_upwd" maxlength="35" required></div><button type="button" id="simpan" class="btn btn-primary"><i class="fa fa-save"></i> Simpan</button> <button type="button" id="batal" class="btn btn-default">Kembali</button></form>
            </div>
        </div>
        <script src="../../js/jquery.js"></script>
        <script src="../../js/bootstrap.min.js"></script>
        <script src="../../js/bootstrap-dialog.js"></script>
        <script>
            $(function() {
                $('#batal').click(function() {
                    location.href = '../akses/roles.php#daftar-pemakai';
                });
                $('#simpan').click(function() {
                    var f = $('#formReset')[0];
                    if (!f.checkValidity()) {
                        f.reportValidity();
                        return;
                    }
                    $.post('pemakai_simpan.php', $('#formReset').serialize(), function(r) {
                        BootstrapDialog.alert({
                            title: r.status === 'success' ? 'Berhasil' : 'Gagal',
                            type: r.status === 'success' ? BootstrapDialog.TYPE_SUCCESS : BootstrapDialog.TYPE_DANGER,
                            message: r.message,
                            callback: function() {
                                if (r.status === 'success') location.href = '../akses/roles.php#daftar-pemakai';
                            }
                        });
                    }, 'json');
                });
            });
        </script>
    </body>
</html>
