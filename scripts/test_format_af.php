<?php
// php scripts/test_format_af.php [--db] (DB check uses temporary tables only).
require_once __DIR__ . '/../inc/qa_format_af.php';
require_once __DIR__ . '/../inc/qa_editable_standards.php';
function checkAF($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
$registration = [
    'no_part' => 'TEST-AF', 'nama_part' => 'Penggaris Siku', 'spesifikasi' => '0-300 mm',
    'resolusi' => '1 mm', 'fungsi' => 'Mengukur panjang dan sudut', 'merk' => 'TEST',
    'type' => 'SIKU', 'buatan' => 'Indonesia', 'seksi' => 'QA', 'periode' => '180',
    'metode_uji' => 'SOP QA', 'toleransi_global' => '±0.3 mm / ±0.1°',
    'standar_uji' => 'Height gage', 'satuan' => 'mm', 'traceability' => 'Gauge Block'
];
checkAF(qaFormatAFRegistrationMissing($registration) === [], 'Complete registration must pass without optional fields.');
foreach (array_keys($registration) as $key) {
    foreach (['', '   ', null, []] as $empty) {
        $incomplete = $registration;
        $incomplete[$key] = $empty;
        checkAF(count(qaFormatAFRegistrationMissing($incomplete)) === 1, 'Required field must be rejected: ' . $key);
    }
}
foreach (['0', '-1', '1.5', 'abc', '2147483648'] as $badPeriod) {
    checkAF(count(qaFormatAFRegistrationMissing(array_replace($registration, ['periode' => $badPeriod]))) === 1, 'Invalid period must be rejected.');
}
checkAF(count(qaFormatAFRegistrationMissing(array_replace($registration, ['seksi' => 'tambah']))) === 1, 'Unselected new section must be rejected.');
echo "PASS: server rejects every missing required registration field and invalid period.\n";
$standards = [
    ['bagian' => 'PENGGARIS', 'standar' => '100'],
    ['bagian' => 'PENGGARIS', 'standar' => '200'],
    ['bagian' => 'PENGGARIS', 'standar' => '300'],
    ['bagian' => 'SIKU', 'standar' => '90°00′']
];
$raw = json_encode(array_map(static function($v) { return ['hasil' => $v, 'koreksi' => '999']; }, ['100,05', '200,08', '300,06', '89°55′']));
$masters = qaFormatAFStandards($standards);
checkAF($masters === $standards, 'Standards must not require or add per-row tolerances/units.');
$actual = qaFormatAFActual($raw, $masters);
checkAF(array_column($actual, 'koreksi') === ['-0.05', '-0.08', '-0.06', '-5'], 'Correction signs / server recalculation.');
checkAF(array_column($actual, 'status') === ['', '', '', ''], 'No invented tolerance or decision.');
$pass = qaFormatAFActual($raw, $masters, '±0,3 mm / ±0,1°');
checkAF(array_column($pass, 'status') === ['OK', 'OK', 'OK', 'OK'], 'Combined footer tolerance.');
$fail = qaFormatAFActual($raw, $masters, '±0,01 mm / ±4′');
checkAF(array_column($fail, 'status') === ['NOT GOOD', 'NOT GOOD', 'NOT GOOD', 'NOT GOOD'], 'Out-of-tolerance readings.');
$reverse = qaFormatAFActual(json_encode(array_map(static function($v) { return ['hasil' => $v]; }, ['99.95', '199.92', '299.94', '90°05\''])), $masters);
checkAF(array_column($reverse, 'koreksi') === ['0.05', '0.08', '0.06', '5'], 'Opposite correction signs.');
foreach (['89°60′', '361', '-1', '', 'abc', [], true] as $bad) {
    checkAF(qaFormatAFAngle($bad) === null, 'Reject invalid angle.');
}
checkAF(qaFormatAFStandards(array_slice($standards, 0, 3)) === null, 'Require both sections.');
$bad = $standards;
$bad[3]['bagian'] = 'PENGGARIS';
checkAF(qaFormatAFStandards($bad) === null, 'Reject forged section.');
$edited = $standards;
$edited[0]['standar'] = '101';
$edited[0]['bagian'] = 'SIKU';
$edited[0]['toleransi'] = '999';
$edited = qaEditableStandards(json_encode($edited), 'AF', $standards);
checkAF($edited[0] === ['bagian' => 'PENGGARIS', 'standar' => '101'], 'Editable standards keep section fixed.');
echo "PASS: AF standards, corrections, angle validation, editable standards, footer tolerances.\n";

if (in_array('--db', $argv, true)) {
    require_once __DIR__ . '/../inc/inc_koneksi.php';
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $konek->query('CREATE TEMPORARY TABLE qa_af_test_part LIKE qa_part');
    $konek->query('CREATE TEMPORARY TABLE qa_af_test_check LIKE qa_pengecekan');
    $masterJson = json_encode($masters);
    $unit = 'cm'; // Deliberately different: must round-trip user-selected unit.
    $stmt = $konek->prepare("INSERT INTO qa_af_test_part (no_part,nama_part,format_laporan,jenis_laporan,satuan,titik_standar_json) VALUES ('TEST-AF','Penggaris siku','AF','kalibrasi',?,?)");
    $stmt->bind_param('ss', $unit, $masterJson);
    $stmt->execute();
    $master = $konek->query('SELECT * FROM qa_af_test_part')->fetch_assoc();
    checkAF($master['satuan'] === 'cm' && $master['format_laporan'] === 'AF', 'Master format/unit round-trip.');
    $storedRows = qaFormatAFActual($raw, json_decode($master['titik_standar_json'], true));
    $snapshot = json_encode(['version' => 2, 'format' => 'AF', 'header' => ['satuan' => $master['satuan'], 'titik_standar_json' => $masterJson], 'rows' => $storedRows]);
    $stmt = $konek->prepare("INSERT INTO qa_af_test_check (alat_id,no_part,nomor_pengecekan,created_by,jenis_laporan,hasil_json) VALUES (1,'TEST-AF','TEST-AF','TEST','kalibrasi',?)");
    $stmt->bind_param('s', $snapshot);
    $stmt->execute();
    $stored = json_decode($konek->query('SELECT hasil_json FROM qa_af_test_check')->fetch_assoc()['hasil_json'], true);
    checkAF($stored['rows'] === $actual && $stored['header']['satuan'] === 'cm', 'Transaction snapshot round-trip.');
    echo "PASS: master and result snapshot round-trip using temporary copies of actual DB schemas.\n";
}
