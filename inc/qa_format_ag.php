<?php
require_once __DIR__ . '/qa_format_ab.php';

function qaFormatAGStandards($input): ?array {
    if (!is_array($input) || count($input) < 2 || count($input) > 40 || array_keys($input) !== range(0, count($input) - 1)) return null;
    $counts = ['INJECT TIME' => 0, 'COOLING TIME' => 0];
    $cooling = false;
    $out = [];
    foreach ($input as $row) {
        if (!is_array($row) || !is_scalar($row['bagian'] ?? null)) return null;
        $part = strtoupper(trim((string)$row['bagian']));
        $n = qaFormatABNumber($row['standar'] ?? null);
        if (!isset($counts[$part]) || $n === null || $n < 0 || ($cooling && $part !== 'COOLING TIME') || ++$counts[$part] > 20) return null;
        if ($part === 'COOLING TIME') $cooling = true;
        $out[] = ['bagian' => $part, 'standar' => trim((string)$row['standar'])];
    }
    return min($counts) > 0 ? $out : null;
}

function qaFormatAGTolerance($value): ?float {
    if (!is_scalar($value)) return null;
    $text = str_replace(',', '.', trim((string)$value));
    $text = preg_replace('/^(?:±|\+\/-)\s*/u', '', $text);
    if (!preg_match('/^([+]?(?:\d+(?:\.\d*)?|\.\d+))(?:\s+[\p{L}°%]+)?$/uD', $text, $m)) return null;
    return qaFormatABNumber($m[1]);
}

function qaFormatAGActual($raw, array $masters, $tolerance): ?array {
    $rows = json_decode((string)$raw, true);
    $limit = qaFormatAGTolerance($tolerance);
    if (qaFormatAGStandards($masters) === null || $limit === null || !is_array($rows) || count($rows) !== count($masters) || array_keys($rows) !== range(0, count($rows) - 1)) return null;
    $out = [];
    foreach ($masters as $i => $master) {
        $n = qaFormatABNumber($rows[$i]['hasil'] ?? null);
        if ($n === null || $n < 0) return null;
        $diff = $n - qaFormatABNumber($master['standar']);
        $out[] = $master + ['hasil' => trim((string)$rows[$i]['hasil']), 'selisih' => number_format(abs($diff) < 0.0000001 ? 0 : $diff, 2, '.', ''), 'status' => abs($diff) <= $limit + 1e-9 ? 'OK' : 'NOT GOOD'];
    }
    return $out;
}
