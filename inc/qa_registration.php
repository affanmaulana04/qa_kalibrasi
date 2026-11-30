<?php
// Mirrors the starred registration fields shown by qaRegVisibility.
function qaRegistrationFields(string $format): array {
    $format = strtoupper(trim($format));
    if (!in_array($format, array_merge(range('A', 'Z'), ['AA', 'AB', 'AC', 'AD', 'AE', 'AF']), true)) return [];
    $fields = [
        'no_part' => 'No. Alat', 'nama_part' => 'Nama Alat', 'fungsi' => 'Fungsi',
        'merk' => 'Merk', 'type' => 'Type', 'buatan' => 'Buatan',
        'seksi' => 'Seksi Pemilik', 'periode' => 'Periode Kalibrasi (bilangan bulat lebih dari 0)'
    ];
    if (!in_array($format, ['I', 'O', 'P'], true)) $fields['spesifikasi'] = $format === 'J' ? 'Alat Verifikasi' : 'Spesifikasi';
    if (in_array($format, ['C','D','E','F','G','K','L','M','N','R','U','V','W','X','Y','S','Z','AA','AB','AE','AF'], true)) $fields['resolusi'] = 'Resolusi';
    if (in_array($format, ['A','B','C','D','E','G','K','L','M','N','S','U','V','W','X','Z','AA','AB','AF'], true)) $fields['toleransi_global'] = 'Standar Toleransi';
    if (in_array($format, ['B','C','E','F','G','L','M','N','O','U','V','X','S','Z','AA','AB','AF'], true)) $fields['satuan'] = 'Satuan';
    if ($format !== 'AE') $fields['metode_uji'] = 'Metode Kalibrasi';
    if (!in_array($format, ['J', 'AE'], true)) {
        $fields['standar_uji'] = 'Standar Uji';
        $fields['traceability'] = 'Traceability';
    }
    return $fields;
}

function qaRegistrationMissing(array $input, string $format): array {
    $missing = [];
    foreach (qaRegistrationFields($format) as $key => $label) {
        $raw = $input[$key] ?? null;
        $text = is_string($raw) || is_int($raw) || is_float($raw) ? trim((string)$raw) : '';
        if ($text === '' || ($key === 'seksi' && $text === 'tambah') ||
            ($key === 'periode' && (!preg_match('/^\d+$/D', $text) || (float)$text <= 0 || (float)$text > 2147483647))) {
            $missing[] = $label;
        }
    }
    return $missing;
}
