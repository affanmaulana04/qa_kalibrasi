<?php
require_once __DIR__ . '/qa_registration.php';
function qaFormatAFRegistrationMissing(array $input): array {
    return qaRegistrationMissing($input, 'AF');
}

// AF: panjang dalam mm; sudut dalam derajat, koreksi sudut dalam menit.
function qaFormatAFNumber($value): ?float {
    if (!is_scalar($value) || is_bool($value)) return null;
    $text = str_replace(',', '.', trim((string)$value));
    if (!preg_match('/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/D', $text)) return null;
    $number = (float)$text;
    return is_finite($number) && abs($number) <= 1000000 ? $number : null;
}

function qaFormatAFAngle($value): ?float {
    if (!is_scalar($value) || is_bool($value)) return null;
    $text = trim((string)$value);
    if (preg_match('/^(\d{1,3})\s*°\s*(?:(\d{1,2}(?:[.,]\d+)?)\s*[\x{2032}\x{2019}\x{0027}])?$/uD', $text, $m)) {
        $minutes = isset($m[2]) ? qaFormatAFNumber($m[2]) : 0;
        $number = (float)$m[1] + $minutes / 60;
        return $minutes < 60 && $number <= 360 ? $number : null;
    }
    $number = qaFormatAFNumber($value);
    return $number !== null && $number >= 0 && $number <= 360 ? $number : null;
}

function qaFormatAFStandards($input): ?array {
    if (!is_array($input) || count($input) !== 4 || array_keys($input) !== [0, 1, 2, 3]) return null;
    $output = [];
    foreach ($input as $i => $row) {
        if (!is_array($row)) return null;
        $part = $i === 3 ? 'SIKU' : 'PENGGARIS';
        if (($row['bagian'] ?? '') !== $part) return null;
        $standard = $part === 'SIKU' ? qaFormatAFAngle($row['standar'] ?? null) : qaFormatAFNumber($row['standar'] ?? null);
        if ($standard === null || $standard < 0) return null;
        $output[] = ['bagian' => $part, 'standar' => trim((string)$row['standar'])];
    }
    return $output;
}

// Footer memakai toleransi gabungan, contoh ±0,3 mm / ±0,1°.
// Bila belum diisi, keputusan mengikuti pilihan petugas seperti Format W.
function qaFormatAFLimits($text): ?array {
    if (!is_scalar($text)) return null;
    $parts = preg_split('~\s*/\s*~u', trim((string)$text));
    if (count($parts) !== 2) return null;
    $limits = [];
    foreach ($parts as $i => $part) {
        if (!preg_match('/^\s*(?:±)?\s*(\d+(?:[.,]\d+)?|[.,]\d+)\s*([^\d]*)$/uD', $part, $m)) return null;
        $n = qaFormatAFNumber($m[1]);
        if ($n === null) return null;
        $limits[] = $i === 1 && !preg_match('/menit|[′\x{0027}]/u', $m[2]) ? $n * 60 : $n;
    }
    return $limits;
}

function qaFormatAFActual($raw, array $masters, $tolerance = ''): ?array {
    $masters = qaFormatAFStandards($masters);
    $rows = json_decode((string)$raw, true);
    if ($masters === null || !is_array($rows) || array_keys($rows) !== [0, 1, 2, 3]) return null;
    $output = [];
    $limits = qaFormatAFLimits($tolerance);
    foreach ($masters as $i => $master) {
        if (!is_array($rows[$i])) return null;
        $angle = $master['bagian'] === 'SIKU';
        $value = $rows[$i]['hasil'] ?? null;
        $actual = $angle ? qaFormatAFAngle($value) : qaFormatAFNumber($value);
        if ($actual === null || $actual < 0) return null;
        // Sesuai form acuan: 100 - 100,05 = -0,05 mm; (89°55′ - 90°) * 60 = -5′.
        $difference = $angle ? ($actual - qaFormatAFAngle($master['standar'])) * 60
            : qaFormatAFNumber($master['standar']) - $actual;
        $output[] = $master + ['hasil' => trim((string)$value), 'koreksi' => (string)round($difference, 6),
            'status' => $limits === null ? '' : (abs($difference) <= $limits[$angle ? 1 : 0] + 1e-9 ? 'OK' : 'NOT GOOD')];
    }
    return $output;
}
