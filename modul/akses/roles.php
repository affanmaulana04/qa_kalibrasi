<?php
session_start();
if (empty($_SESSION['login'])) {
    header('Location: ../../index.php');
    exit;
}
require_once __DIR__ . '/../../inc/inc_koneksi.php';
require_once __DIR__ . '/../../inc/qa_rbac.php';
if (!qaRbacIsAdmin($konek)) {
    http_response_code(403);
    exit('Hanya Admin QA yang dapat mengatur Custom Role.');
}
function rh($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
function saveRoleQaSections($db, $roleId, $sections) {
    if (!mysqli_query($db, 'LOCK TABLES qa_st_role_seksi WRITE')) {
        return false;
    }
    $oldSections = [];
    try {
        $query = mysqli_query($db, 'SELECT nama_seksi FROM qa_st_role_seksi WHERE role_id=' . (int)$roleId);
        if (!$query) {
            return false;
        }
        while ($row = mysqli_fetch_assoc($query)) {
            $oldSections[] = $row['nama_seksi'];
        }
        $insert = $db->prepare('INSERT INTO qa_st_role_seksi (role_id,nama_seksi) VALUES (?,?)');
        if (!$insert) {
            return false;
        }
        if (!mysqli_query($db, 'DELETE FROM qa_st_role_seksi WHERE role_id=' . (int)$roleId)) {
            $insert->close();
            return false;
        }
        try {
            foreach ($sections as $section) {
                $insert->bind_param('is', $roleId, $section);
                if (!$insert->execute()) {
                    throw new RuntimeException('Gagal menyimpan seksi role.');
                }
            }
        } catch (Throwable $exception) {
            mysqli_query($db, 'DELETE FROM qa_st_role_seksi WHERE role_id=' . (int)$roleId);
            foreach ($oldSections as $section) {
                $insert->bind_param('is', $roleId, $section);
                $insert->execute();
            }
            return false;
        } finally {
            $insert->close();
        }
        return true;
    } finally {
        mysqli_query($db, 'UNLOCK TABLES');
    }
}
$sectionTable = mysqli_query($konek, "SHOW TABLES LIKE 'qa_st_role_seksi'");
$serahTerimaReady = $sectionTable && mysqli_num_rows($sectionTable) > 0;
$sectionOptions = [];
$sectionsByRole = [];
if ($serahTerimaReady) {
    $sectionQuery = mysqli_query($konek, "SELECT nama_seksi FROM qa_seksi_master
        UNION SELECT DISTINCT seksi_pemilik AS nama_seksi FROM qa_part
        UNION SELECT nama_seksi FROM qa_st_role_seksi ORDER BY nama_seksi");
    if ($sectionQuery) {
        while ($sectionRow = mysqli_fetch_assoc($sectionQuery)) {
            $section = trim((string)$sectionRow['nama_seksi']);
            if ($section !== '') {
                $sectionOptions[strtoupper($section)] = $section;
            }
        }
    }
    $sectionQuery = mysqli_query($konek, 'SELECT role_id,nama_seksi FROM qa_st_role_seksi');
    if ($sectionQuery) {
        while ($sectionRow = mysqli_fetch_assoc($sectionQuery)) {
            $sectionsByRole[(int)$sectionRow['role_id']][strtoupper(trim($sectionRow['nama_seksi']))] = true;
        }
    }
}
$ready = qaRbacReady($konek);
if (empty($_SESSION['qa_role_csrf']))
    $_SESSION['qa_role_csrf'] = bin2hex(random_bytes(20));
$csrf = $_SESSION['qa_role_csrf'];
if (empty($_SESSION['qa_user_admin_csrf']))
    $_SESSION['qa_user_admin_csrf'] = bin2hex(random_bytes(20));
$userCsrf = $_SESSION['qa_user_admin_csrf'];
$error = '';
$notice = '';
$catalog = qaRbacCatalog();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Token keamanan tidak valid.');
    }
    if (!$ready) {
        $error = 'Tabel role belum tersedia. Import SQL migrasi terlebih dahulu.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        $id = (int)($_POST['role_id'] ?? 0);
        if ($action === 'save') {
            $name = trim((string)($_POST['nama_role'] ?? ''));
            $desc = trim((string)($_POST['deskripsi'] ?? ''));
            $selected = $_POST['permissions'] ?? [];
            if (!is_array($selected))
                $selected = [];
            $selected = array_values(array_intersect(array_keys($catalog), array_map('strval', $selected)));
            $requestedSections = $_POST['qa_role_sections'] ?? [];
            $invalidSections = !is_array($requestedSections);
            $selectedSections = [];
            foreach (is_array($requestedSections) ? $requestedSections : [] as $section) {
                if (!is_string($section) || !isset($sectionOptions[strtoupper(trim($section))])) {
                    $invalidSections = true;
                    break;
                }
                $selectedSections[strtoupper(trim($section))] = $sectionOptions[strtoupper(trim($section))];
            }
            $sectionPermissions = [
                'kalibrasi', 'masterdata', 'pengajuan_jadwal', 'approval_pemeriksa',
                'approval_penyetuju', 'jadwal_harian', 'jadwal_bulanan',
                'jadwal_bulanan_internal', 'jadwal_bulanan_external',
                'laporan_bbrau', 'laporan_hasil', 'laporan_total_alat', 'serah_terima', 'serah_terima_qa'
            ];
            $needsSections = (bool)array_intersect($sectionPermissions, $selected);
            if ($name === '' || strlen($name) > 70 || strlen($desc) > 255)
                $error = 'Nama role wajib diisi (maks. 70 karakter).';
            elseif (!$selected)
                $error = 'Pilih minimal satu izin akses untuk role.';
            elseif ($needsSections && !$serahTerimaReady)
                $error = 'Import database/qa_serah_terima.sql dahulu agar seksi role bisa disimpan.';
            elseif ($invalidSections)
                $error = 'Pilihan seksi tidak valid. Muat ulang halaman dan pilih kembali.';
            elseif ($needsSections && !$selectedSections)
                $error = 'Centang minimal satu Akses Seksi QA untuk role ini.';
            else {
                if ($id > 0) {
                    $s = $konek->prepare('UPDATE qa_roles SET nama_role=?,deskripsi=?,updated_at=NOW() WHERE id=?');
                    if ($s) {
                        $s->bind_param('ssi', $name, $desc, $id);
                        $ok = $s->execute();
                        $s->close();
                    } else {
                        $ok = false;
                    }
                } else {
                    $s = $konek->prepare('INSERT INTO qa_roles (nama_role,deskripsi,aktif,created_at) VALUES (?,?,1,NOW())');
                    if ($s) {
                        $s->bind_param('ss', $name, $desc);
                        $ok = $s->execute();
                        $id = (int)$konek->insert_id;
                        $s->close();
                    } else {
                        $ok = false;
                    }
                }
                if (!$ok)
                    $error = 'Gagal menyimpan role: ' . mysqli_error($konek);
                else {
                    $ok = mysqli_query($konek, 'DELETE FROM qa_role_permissions WHERE role_id=' . (int)$id);
                    $s = $konek->prepare('INSERT INTO qa_role_permissions (role_id,permission_key) VALUES (?,?)');
                    if (!$s)
                        $ok = false;
                    else {
                        foreach ($selected as $permission) {
                            $s->bind_param('is', $id, $permission);
                            if (!$s->execute()) {
                                $ok = false;
                                break;
                            }
                        }
                        $s->close();
                    }
                    if ($ok && $serahTerimaReady) {
                        $ok = saveRoleQaSections($konek, $id, array_values($selectedSections));
                    }
                    if ($ok) {
                        header('Location: roles.php?edit=' . (int)$id . '&success=save');
                        exit;
                    }
                    $error = 'Role tersimpan tetapi hak akses atau seksi belum berhasil diperbarui. Coba simpan ulang.';
                }
            }
        } elseif ($action === 'delete' && $id > 0) {
            $used = mysqli_query($konek, 'SELECT uid FROM qa_user_roles WHERE role_id=' . $id . ' LIMIT 1');
            if ($used && mysqli_num_rows($used) > 0)
                $error = 'Role masih dipakai user. Pindahkan user ke role lain sebelum menghapus.';
            elseif ($serahTerimaReady && !saveRoleQaSections($konek, $id, [])) {
                $error = 'Gagal membersihkan akses seksi role. Coba lagi.';
            } else {
                if (mysqli_query($konek, 'DELETE FROM qa_roles WHERE id=' . $id)) {
                    mysqli_query($konek, 'DELETE FROM qa_role_permissions WHERE role_id=' . $id);
                    header('Location: roles.php?success=delete');
                    exit;
                }
                $error = 'Gagal menghapus role.';
            }
        }
    }
}
if (isset($_GET['success']))
    $notice = $_GET['success'] === 'delete'?'Role berhasil dihapus.':'Role berhasil disimpan.';
$roles = [];
$permissionsByRole = [];
$counts = [];
if ($ready) {
    $q = mysqli_query($konek, 'SELECT r.id,r.nama_role,r.deskripsi,r.aktif,COUNT(a.uid) AS jumlah_user FROM qa_roles r LEFT JOIN qa_user_roles a ON a.role_id=r.id GROUP BY r.id,r.nama_role,r.deskripsi,r.aktif ORDER BY r.nama_role');
    if ($q)
        while ($r = mysqli_fetch_assoc($q))
            $roles[] = $r;
    $q = mysqli_query($konek, 'SELECT role_id,permission_key FROM qa_role_permissions');
    if ($q)
        while ($r = mysqli_fetch_assoc($q))
            $permissionsByRole[(int)$r['role_id']][$r['permission_key']] = true;
}
$editing = null;
$editId = max(0, (int)($_GET['edit'] ?? 0));
foreach ($roles as $r)
    if ((int)$r['id'] === $editId) {
    $editing = $r;
    break;
}
$groups = [];
foreach ($catalog as $key => $cfg) {
    if ($key === 'pengguna')
        continue;
    $groups[$cfg[0]][$key] = $cfg[1];
}
?><!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <title>Custom Role & Hak Akses</title>
        <link rel="icon" type="image/png" href="../../images/favicon-toto-qa.png?v=1">
        <link rel="stylesheet" href="../../css/bootstrap.min.css">
        <link rel="stylesheet" href="../../font-awesome-4.3.0/css/font-awesome.min.css">
        <link rel="stylesheet" href="../../css/jquery.dataTables.css">
        <link rel="stylesheet" href="../../css/bootstrap-dialog.css">
        <style>
            body {
                background: #f4f6f9;
                padding-top: 25px
            }
            .panel {
                border-radius: 8px
            }
            .permission {
                display: block;
                margin: 9px 0;
                font-weight: normal
            }
            .permission small {
                color: #666
            }
            .section-title {
                border-bottom: 1px solid #ddd;
                padding-bottom: 8px;
                margin: 20px 0 10px
            }
            .table td {
                vertical-align: middle!important
            }
            .header {
                margin-bottom: 20px
            }
            .muted {
                color: #777
            }
            #daftar-pemakai .panel-body {
                padding: 12px;
            }
            #tblUser th, #tblUser td {
                white-space: nowrap;
                vertical-align: middle;
            }
            #tblUser .btn {
                margin-right: 2px;
            }
            #tblUser_wrapper {
                margin-top: 18px;
            }
            #daftar-pemakai .dataTables_length,
            #daftar-pemakai .dataTables_filter {
                display: flex;
                align-items: center;
                min-height: 32px;
                font-size: 12px;
                margin-top: 0;
                margin-bottom: 16px;
            }
            #daftar-pemakai .dataTables_length label,
            #daftar-pemakai .dataTables_filter label {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                min-height: 32px;
                margin: 0;
                font-weight: normal;
            }
            #daftar-pemakai .dataTables_length select,
            #daftar-pemakai .dataTables_filter input {
                height: 30px;
                margin: 0;
                padding: 4px 8px;
                border: 1px solid #ccc;
                border-radius: 4px;
            }
            #daftar-pemakai .dataTables_info,
            #daftar-pemakai .dataTables_paginate {
                font-size: 12px;
                margin-bottom: 8px;
            }
            #daftar-pemakai .dataTables_filter input {
                width: 130px;
            }
        </style>
    </head>
    <body>
        <div class="container-fluid" style="max-width:1250px">
            <div class="header"><a class="btn btn-default" href="../../media.php"><i class="fa fa-arrow-left"></i> Menu Utama</a></div>
            <h2 style="color:#1e3f66">Custom Role &amp; Hak Akses</h2>
<?php if (!$ready): ?><div class="alert alert-danger"><b>Tabel hak akses belum terpasang.</b> Import <code>database/migrations/20261020_qa_custom_roles.sql</code> lewat phpMyAdmin sebelum membuat role.</div><?php endif; ?>
<?php if ($notice): ?><div class="alert alert-success"><?= rh($notice)?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= rh($error)?></div><?php endif; ?>
<div class="row">
                <div class="col-md-5">
                    <div class="panel panel-default">
                        <div class="panel-heading"><b>Daftar Role</b></div>
                        <div class="panel-body">
<a class="btn btn-success btn-sm" href="roles.php"><i class="fa fa-plus"></i> Role Baru</a>
<div class="table-responsive" style="margin-top:15px">
                                <table class="table table-bordered table-striped">
                                    <thead>
                                        <tr>
                                            <th>Nama Role</th>
                                            <th>User</th>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
<?php foreach ($roles as $r): ?><tr>
                                            <td><b><?= rh($r['nama_role'])?></b><div class="small muted"><?= rh($r['deskripsi'])?></div>
                                            </td>
                                            <td class="text-center"><?= (int)$r['jumlah_user']?></td>
                                            <td style="white-space:nowrap"><a class="btn btn-xs btn-primary" href="?edit=<?= (int)$r['id']?>">Edit</a>
<?php if ((int)$r['jumlah_user'] === 0): ?><form method="post" style="display:inline" onsubmit="return confirm('Hapus role ini?')"><input type="hidden" name="csrf" value="<?= rh($csrf)?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="role_id" value="<?= (int)$r['id']?>"><button class="btn btn-xs btn-danger" type="submit">Hapus</button></form><?php endif; ?>
</td>
                                        </tr><?php endforeach; ?><?php if (!$roles): ?><tr>
                                            <td colspan="3" class="text-center">Belum ada role custom.</td>
                                        </tr><?php endif; ?>
</tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="panel panel-default" id="daftar-pemakai">
                        <div class="panel-heading"><b>Daftar Pemakai QA</b></div>
                        <div class="panel-body">
                            <a class="btn btn-success btn-sm" href="../tabel/pemakai_tambah.php"><i class="fa fa-plus"></i> Tambah User</a>
                            <div id="tblUserError" class="alert alert-danger" style="display:none;margin-top:12px">Daftar user gagal dimuat. Coba muat ulang halaman.</div>
                            <table id="tblUser" class="table table-bordered table-striped table-condensed" style="width:100%;margin-top:12px">
                                <thead><tr><th>ID</th><th>Nama</th><th>Role</th><th>Seksi</th><th>Aksi</th></tr></thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-md-7">
                    <div class="panel panel-default">
                        <div class="panel-heading"><b><?= $editing?'Edit Role: ' . rh($editing['nama_role']):'Buat Role Baru'?></b></div>
                        <div class="panel-body">
                            <form method="post">
<input type="hidden" name="csrf" value="<?= rh($csrf)?>"><input type="hidden" name="action" value="save"><input type="hidden" name="role_id" value="<?= (int)($editing['id'] ?? 0)?>">
<div class="form-group"><label>Nama Role *</label><input type="text" name="nama_role" maxlength="70" class="form-control" required value="<?= rh($editing['nama_role'] ?? '')?>" placeholder="Contoh: Management, Kalibrator, Pemeriksa"></div>
                                <div class="form-group"><label>Deskripsi</label><input type="text" name="deskripsi" maxlength="255" class="form-control" value="<?= rh($editing['deskripsi'] ?? '')?>"></div>
<b>Pilih halaman & hak aksi:</b>
<?php foreach ($groups as $group => $items): ?><h4 class="section-title"><?= rh($group)?></h4>
<?php foreach ($items as $key => $desc): ?><label class="permission"><input type="checkbox" name="permissions[]" value="<?= rh($key)?>" <?= !empty($permissionsByRole[$editId][$key])?'checked':''?>> <b><?= rh(ucwords(str_replace('_', ' ', $key)))?></b> <small>— <?= rh($desc)?></small></label><?php endforeach; ?><?php endforeach; ?>
<h4 class="section-title">Akses Seksi QA</h4>
<p class="help-block">Seksi yang dicentang berlaku untuk seluruh user dengan role ini pada alat, master data, jadwal, laporan, riwayat, cetak, dan serah terima. Hak halaman tetap mengikuti izin yang dicentang di atas.</p>
<?php if (!$serahTerimaReady): ?>
<div class="alert alert-warning">Import <code>database/qa_serah_terima.sql</code> untuk mengatur akses seksi.</div>
<?php else: ?>
<label class="permission"><input type="checkbox" id="st-sections-all"> <b>Pilih semua seksi</b></label>
<div style="max-height:260px;overflow-y:auto;border:1px solid #ddd;border-radius:4px">
<?php foreach ($sectionOptions as $sectionKey => $section): ?>
<label style="display:block;padding:10px 12px;margin:0;border-bottom:1px solid #ddd;font-weight:normal">
<input type="checkbox" name="qa_role_sections[]" value="<?= rh($section) ?>" <?= !empty($sectionsByRole[$editId][$sectionKey]) ? 'checked' : '' ?>> <?= rh($section) ?>
</label>
<?php endforeach; ?>
<?php if (!$sectionOptions): ?><p class="help-block" style="padding:12px">Belum ada seksi di master alat.</p><?php endif; ?>
</div>
<?php endif; ?>
<div style="margin-top:22px"><button type="submit" class="btn btn-primary" <?= $ready?'':'disabled'?>> <i class="fa fa-save"></i> Simpan Role</button> <a class="btn btn-default" href="roles.php">Batal</a></div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <script src="../../js/jquery.js"></script>
        <script src="../../js/bootstrap.min.js"></script>
        <script src="../../js/jquery.dataTables.js"></script>
        <script src="../../js/bootstrap-dialog.js"></script>
        <script>
            $(function () {
                $.fn.dataTable.ext.errMode = 'none';
                $('#tblUser').DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: {url: '../tabel/pemakai_data.php', type: 'POST', data: {view: 'compact'}},
                    scrollX: true,
                    pageLength: 5,
                    lengthMenu: [[5, 10, 25], [5, 10, 25]],
                    order: [[0, 'asc']],
                    columnDefs: [{targets: 4, orderable: false, searchable: false}],
                    language: {
                        processing: 'Memuat data user...',
                        search: 'Cari:',
                        lengthMenu: 'Tampilkan _MENU_',
                        zeroRecords: 'User tidak ditemukan',
                        info: '_START_–_END_ dari _TOTAL_ user',
                        infoEmpty: 'Tidak ada user',
                        paginate: {previous: '‹', next: '›'}
                    }
                });
                $('#tblUser').on('error.dt', function () { $('#tblUserError').show(); });
                $('#tblUser').on('xhr.dt', function (e, settings, json) {
                    if (json && !json.error) $('#tblUserError').hide();
                });
                $('#tblUser').on('click', '.btn-hapus', function () {
                    var uid = $(this).attr('data-uid');
                    var safeUid = $('<div>').text(uid).html();
                    BootstrapDialog.confirm({
                        title: 'Hapus User',
                        type: BootstrapDialog.TYPE_DANGER,
                        message: 'Hapus user <b>' + safeUid + '</b>?',
                        btnCancelLabel: 'Batal',
                        btnOKLabel: 'Hapus',
                        callback: function (ok) {
                            if (!ok) return;
                            $.post('../tabel/pemakai_hapus.php', {uid: uid, qa_user_csrf: <?= json_encode($userCsrf) ?>})
                                .done(function (result) {
                                    var success = result.indexOf('berhasil') >= 0;
                                    BootstrapDialog.alert({
                                        title: 'Hasil', message: result,
                                        type: success ? BootstrapDialog.TYPE_SUCCESS : BootstrapDialog.TYPE_DANGER,
                                        callback: function () { if (success) window.location.reload(); }
                                    });
                                })
                                .fail(function (xhr) {
                                    BootstrapDialog.alert(xhr.responseText || 'Gagal menghapus user.');
                                });
                        }
                    });
                });
            });
            (function () {
                var all = document.getElementById('st-sections-all');
                if (!all) {
                    return;
                }
                var sections = document.querySelectorAll('input[name="qa_role_sections[]"]');
                function updateSelection() {
                    var checked = 0;
                    Array.prototype.forEach.call(sections, function (checkbox) {
                        if (checkbox.checked) {
                            checked++;
                        }
                    });
                    all.checked = sections.length > 0 && checked === sections.length;
                    all.indeterminate = checked > 0 && checked < sections.length;
                }
                all.addEventListener('change', function () {
                    Array.prototype.forEach.call(sections, function (checkbox) {
                        checkbox.checked = all.checked;
                    });
                    updateSelection();
                });
                Array.prototype.forEach.call(sections, function (checkbox) {
                    checkbox.addEventListener('change', updateSelection);
                });
                updateSelection();
            }());
        </script>
    </body>
</html>
