<?php
require_once __DIR__ . '/../inc/qa_registration.php';
$formats = array_merge(range('A', 'Z'), ['AA','AB','AC','AD','AE','AF']);
$cases = 0;
foreach ($formats as $format) {
    $fields = qaRegistrationFields($format);
    $valid = array_fill_keys(array_keys($fields), 'terisi');
    $valid['periode'] = '180';
    if (qaRegistrationMissing($valid, $format)) throw new RuntimeException("Complete $format registration failed.");
    foreach ($fields as $key => $label) {
        foreach (['', '   ', null, []] as $empty) {
            $invalid = array_replace($valid, [$key => $empty]);
            if (qaRegistrationMissing($invalid, $format) !== [$label]) throw new RuntimeException("$format accepted missing $key.");
            $cases++;
        }
    }
    foreach (['0','-1','1.5','invalid','2147483648'] as $period) {
        if (!qaRegistrationMissing(array_replace($valid, ['periode' => $period]), $format)) throw new RuntimeException("$format accepted invalid period.");
    }
    // Blank optional fields must never become mandatory.
    foreach (['tgl_manual','no_fa','kalibrator','lokasi','foto_alat','kls'] as $key) $valid[$key] = '';
    if (qaRegistrationMissing($valid, $format)) throw new RuntimeException("$format rejected optional fields.");
}
foreach (['AE' => ['metode_uji','standar_uji','traceability','toleransi_global','satuan'], 'J' => ['standar_uji','traceability'], 'I' => ['spesifikasi'], 'T' => ['toleransi_global']] as $format => $hidden) {
    foreach ($hidden as $key) if (isset(qaRegistrationFields($format)[$key])) throw new RuntimeException("Hidden $format field $key required.");
}
echo 'PASS: ' . count($formats) . " formats, $cases missing-field cases, optional/hidden fields, and invalid periods.\n";
