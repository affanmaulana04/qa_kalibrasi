<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Jalankan melalui PHP CLI.'); }
require __DIR__ . '/../inc/inc_koneksi.php';
require __DIR__ . '/../inc/qa_section_identity.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = $konek;
$index = qaSectionIdentityIndex(qaSectionIdentityRows($db));
$merges = [];
foreach (qaSectionIdentityRows($db) as $row) {
    $target = $index[qaSectionKey($row['nama_seksi'])];
    if ((int)$row['id'] !== $target['id']) $merges[(int)$row['id']] = ['from'=>$row['nama_seksi'],'to'=>$target['nama_seksi'],'id'=>$target['id']];
}
echo json_encode(['merge'=>$merges],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),"\n";
if (!in_array('--apply',$argv,true)) exit;
$backup = '';
foreach ($argv as $arg) if (strpos($arg,'--backup=')===0) $backup=substr($arg,9);
if (!$backup || !is_file($backup) || filesize($backup)===0) throw new RuntimeException('Cadangan SQL wajib tersedia sebelum penggabungan.');
$refs = ['qa_part'=>'seksi_pemilik','qa_alat_ng'=>'seksi_pemilik','qa_alat_rusak'=>'seksi_pemilik','qa_alat_discontinue'=>'seksi_pemilik','qa_alat_ditarik'=>'seksi_pemilik','qa_st_dokumen'=>'seksi','qa_st_role_seksi'=>'nama_seksi','qa_user_seksi_akses'=>'nama_seksi','user'=>'seksi'];
// These IDs are deliberately separate from legacy seksi_id / seksi_pemilik_id.
foreach ($refs as $table=>$field) {
    if (!$db->query("SHOW COLUMNS FROM `$table` LIKE 'seksi_master_id'")->num_rows) $db->query("ALTER TABLE `$table` ADD seksi_master_id INT UNSIGNED NULL, ADD INDEX idx_seksi_master (seksi_master_id)");
}
$locks=['qa_seksi_master WRITE'];foreach($refs as $table=>$field)$locks[]="`$table` WRITE";
$db->query('LOCK TABLES '.implode(',',$locks));
try {
    // Re-read under lock: abort on newly ambiguous aliases before changing data.
    $index=qaSectionIdentityIndex(qaSectionIdentityRows($db,true));
    $snapshots=[];$counts=[];$roleMembership=[];$preserveTimes=[];
    foreach ($refs as $table=>$field) {
        $rows=$db->query("SELECT * FROM `$table`")->fetch_all(MYSQLI_ASSOC);
        $counts[$table]=count($rows);
        $preserveTimes[$table]='';
        foreach($db->query("SHOW COLUMNS FROM `$table`")->fetch_all(MYSQLI_ASSOC) as $col) if(stripos($col['Extra'],'on update')!==false) $preserveTimes[$table].=',`'.$col['Field'].'`=`'.$col['Field'].'`';
        if (in_array($table,['qa_st_role_seksi','qa_user_seksi_akses'],true)) {
            $roleMembership[$table]=[];
            $owner=$table==='qa_st_role_seksi'?'role_id':'uid';
            foreach($rows as $row){$canonical=$index[qaSectionKey($row[$field])]??null;$roleMembership[$table][$row[$owner].'|'.qaSectionKey($canonical['nama_seksi']??$row[$field])]=true;}
        } else {
            $snapshots[$table]=[];
            foreach($rows as $row){unset($row[$field],$row['seksi_master_id']);$snapshots[$table][] = hash('sha256',json_encode($row));}
            sort($snapshots[$table]);
        }
        // Verify all canonical names fit before any updates (notably user.seksi).
        $type=$db->query("SHOW COLUMNS FROM `$table` WHERE Field='$field'")->fetch_assoc()['Type'];
        preg_match('/varchar\(([0-9]+)\)/i',$type,$max);
        foreach($rows as $row){$canonical=$index[qaSectionKey($row[$field])]??null;if($canonical && isset($max[1]) && strlen($canonical['nama_seksi'])>(int)$max[1])throw new RuntimeException('Nama seksi melebihi kolom '.$table.'.'.$field);}
    }
    foreach($refs as $table=>$field) {
        if(in_array($table,['qa_st_role_seksi','qa_user_seksi_akses'],true)) {
            $owner=$table==='qa_st_role_seksi'?'role_id':'uid';
            $rows=$db->query("SELECT `$owner`,`$field` FROM `$table`")->fetch_all(MYSQLI_ASSOC);
            foreach($rows as $row) {
                $target=$index[qaSectionKey($row[$field])]??null;if(!$target)continue;
                $stmt=$db->prepare("INSERT INTO `$table` (`$owner`,`$field`,seksi_master_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE `$field`=VALUES(`$field`),seksi_master_id=VALUES(seksi_master_id)");
                $stmt->bind_param('ssi',$row[$owner],$target['nama_seksi'],$target['id']);$stmt->execute();$stmt->close();
                if($row[$field]!==$target['nama_seksi']){$stmt=$db->prepare("DELETE FROM `$table` WHERE `$owner`=? AND BINARY `$field`=BINARY ?");$stmt->bind_param('ss',$row[$owner],$row[$field]);$stmt->execute();$stmt->close();}
            }
        } else {
            $labels=$db->query("SELECT DISTINCT BINARY `$field` label FROM `$table`")->fetch_all(MYSQLI_ASSOC);
            foreach($labels as $label){$target=$index[qaSectionKey($label['label'])]??null;if(!$target)continue;
                $stmt=$db->prepare("UPDATE `$table` SET `$field`=?,seksi_master_id=?".$preserveTimes[$table]." WHERE BINARY `$field`=BINARY ?");$stmt->bind_param('sis',$target['nama_seksi'],$target['id'],$label['label']);$stmt->execute();$stmt->close();
            }
        }
    }
    foreach($refs as $table=>$field) {
        $rows=$db->query("SELECT * FROM `$table`")->fetch_all(MYSQLI_ASSOC);
        if(isset($roleMembership[$table])) {
            $owner=$table==='qa_st_role_seksi'?'role_id':'uid';$after=[];
            foreach($rows as $row)$after[$row[$owner].'|'.qaSectionKey($row[$field])]=true;
            if(array_diff_key($roleMembership[$table],$after) || array_diff_key($after,$roleMembership[$table]))throw new RuntimeException('Akses seksi berubah tidak sesuai: '.$table);
        } else {
            $hashes=[];foreach($rows as $row){unset($row[$field],$row['seksi_master_id']);$hashes[]=hash('sha256',json_encode($row));}sort($hashes);
            if(count($rows)!==$counts[$table] || $hashes!==$snapshots[$table])throw new RuntimeException('Isi data selain seksi berubah: '.$table);
        }
    }
    // Delete only redundant master identities after references and invariants pass.
    foreach(qaSectionIdentityRows($db) as $row){$target=$index[qaSectionKey($row['nama_seksi'])];if((int)$row['id']!==$target['id']){$db->query('DELETE FROM qa_seksi_master WHERE id='.(int)$row['id']);}}
    echo "Penggabungan selesai. Jumlah/isi alat dan dokumen tetap; gabungan akses role/pengguna terverifikasi.\n";
} finally { $db->query('UNLOCK TABLES'); }
