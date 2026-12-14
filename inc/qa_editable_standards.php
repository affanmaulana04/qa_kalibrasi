<?php
function qaEditableStandards($raw, $format, array $stored): array {
    if (!is_string($raw) || strlen($raw) > 200000) {
        throw new RuntimeException('Data standar tidak valid atau melebihi 200 KB.');
    }
    $input = json_decode($raw, true);
    if (!is_array($input) || !$input || count($input) > 120 ||
        array_keys($input) !== range(0, count($input) - 1) || count($input) !== count($stored)) {
        throw new RuntimeException('Jumlah baris standar harus sesuai dengan alat terdaftar.');
    }
    $fields = [
        'A' => ['std_spesifikasi', 'std_no_alat', 'std_out', 'tol_out', 'std_pitch', 'tol_pitch'],
        'B' => ['tekanan', 'handle', 'baut', 'std_min', 'std_max'],
        'C' => ['setting', 'alat_std', 'toleransi'],
        'D' => ['setting', 'standar', 'unit', 'mode'],
        'E' => ['standar', 'toleransi'],
        'F' => ['std_sec1', 'std_sec3', 'standar', 'zona', 'sec1_zona', 'sec3_zona'],
        'G' => ['standar', 'toleransi'],
        'H' => ['std_spesifikasi', 'std_no_alat', 'std_out', 'std_pitch', 'tol_out', 'tol_pitch',
            'tol_out_lower', 'tol_out_upper', 'tol_pitch_lower', 'tol_pitch_upper'],
        'I' => ['spesifikasi_alat', 'std_spesifikasi', 'std_no_alat'],
        'J' => ['spesifikasi', 'spesifikasi_alat_verifikasi'],
        'K' => ['nilai_ditentukan', 'toleransi_persen'],
        'L' => ['applied_value', 'toleransi'],
        'M' => ['std_x', 'std_y', 'std_mm', 'std_angle', 'std_degree', 'toleransi_axis',
            'toleransi_x', 'toleransi_y', 'toleransi_angle', 'toleransi_sudut'],
        'N' => ['standar', 'toleransi'],
        'O' => ['spesifikasi', 'go_std', 'go_tol_near', 'go_tol_far', 'notgo_std', 'notgo_tol'],
        'P' => ['type_ukuran', 'alat_nama', 'alat_no', 'std_label', 'standar', 'toleransi', 'tol_minus', 'tol_plus'],
        'Q' => ['std_spesifikasi', 'std_no_alat', 'std', 'tol_minus', 'tol_plus'],
        'R' => ['standar'],
        'S' => ['standar', 'toleransi'],
        'T' => ['spesifikasi_standar', 'no_alat_standar', 'standar', 'tol_minus', 'tol_plus'],
        'U' => ['standar', 'toleransi', 'u_toleransi_per_titik'],
        'V' => ['standar'],
        'W' => ['standar'],
        'X' => ['standar'],
        'Y' => ['standar', 'toleransi'],
        'Z' => ['setting'],
        'AA' => ['cairan_std', 'standar'],
        'AB' => ['skala', 'standar', 'toleransi'],
        'AC' => ['setting', 'standar'],
        'AD' => ['setting', 'alat_std'],
        'AG' => ['standar'],
        'AF' => ['standar']
    ];
    if (!isset($fields[$format])) {
        throw new RuntimeException('Format tidak mendukung perubahan standar.');
    }
    $output = [];
    foreach ($stored as $index => $old) {
        if (!is_array($old) || !is_array($input[$index])) {
            throw new RuntimeException('Struktur baris standar tidak valid.');
        }
        $row = $old;
        foreach ($fields[$format] as $key) {
            if (!array_key_exists($key, $input[$index])) {
                continue;
            }
            $value = $input[$index][$key];
            if ((!is_scalar($value) && $value !== null) || strlen((string)$value) > 2000) {
                throw new RuntimeException('Nilai standar tidak valid atau terlalu panjang.');
            }
            $row[$key] = trim((string)$value);
        }
        $output[] = $row;
    }
    if ($format === 'H' && !qaHValidStandards($output)) {
        throw new RuntimeException('Lengkapi standar dan batas bawah/atas Format H.');
    }
    $normalizers = [
        'S' => 'qaFormatSStandards', 'Z' => 'qaFormatZStandards',
        'Y' => 'qaFormatYStandards', 'X' => 'qaFormatXStandards',
        'AA' => 'qaFormatAAStandards', 'AB' => 'qaFormatABStandards', 'AG' => 'qaFormatAGStandards', 'AF' => 'qaFormatAFStandards'
    ];
    if (isset($normalizers[$format])) {
        $output = $normalizers[$format]($output);
    } elseif ($format === 'AC' || $format === 'AD') {
        $output = qaFormatACADStandards($output, $format);
    }
    if ($output === null) {
        throw new RuntimeException('Standar Format ' . $format . ' belum lengkap atau tidak valid.');
    }
    if ($format === 'U') qaValidateUTolerances($output);
    return $output;
}

function qaValidateUTolerances(array $rows): void {
    $mode = null;
    foreach ($rows as $row) {
        $flag = (string)($row['u_toleransi_per_titik'] ?? '0');
        if (!in_array($flag, ['0', '1'], true) || ($mode !== null && $mode !== $flag))
            throw new RuntimeException('Mode toleransi Format U harus sama untuk semua nomor.');
        $mode = $flag;
        if ($flag !== '1') continue;
        $text = str_replace(',', '.', trim((string)($row['toleransi'] ?? '')));
        $text = preg_replace('/^(?:±|\+\/-)\s*/u', '', $text);
        if (!preg_match('/^[+]?(?:\d+(?:\.\d*)?|\.\d+)$/D', $text))
            throw new RuntimeException('Lengkapi toleransi Format U setiap nomor dengan angka nol atau positif.');
    }
}
