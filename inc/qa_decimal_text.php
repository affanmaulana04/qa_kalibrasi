<?php
/**
 * Numeric XLSX cells can expose binary double tails that Excel does not display.
 * Excel numeric precision is 15 significant decimal digits. Work on strings so
 * expanding an exponent or trimming that tail never introduces another float.
 * Text cells (including identifiers and intentionally precise text) bypass this.
 */
function qaDecimalNumberText(string $raw): string {
    if (!preg_match('/^([+-]?)([0-9]+)(?:\.([0-9]*))?(?:[Ee]([+-]?[0-9]+))?$/D', $raw, $m)) return $raw;
    $exponent = isset($m[4]) ? (int)$m[4] : 0;
    if (abs($exponent) > 1000 || strlen($raw) > 2000) {
        throw new RuntimeException('Nilai angka Excel terlalu besar atau terlalu kecil. Simpan sebagai teks bila merupakan nomor identitas.');
    }
    // Do not shorten integer identifiers, leading zeroes, or ordinary decimals.
    $digits = $m[2] . ($m[3] ?? '');
    $leading = strlen($digits) - strlen(ltrim($digits, '0'));
    $digits = ltrim($digits, '0');
    if ($digits === '') return $exponent === 0 && !isset($m[4]) ? $raw : '0';
    $point = strlen($m[2]) + $exponent - $leading;
    $longDecimal = isset($m[3]) && strlen(rtrim($digits, '0')) > 15;
    if (!$longDecimal && !isset($m[4])) return $raw;
    if (strlen($digits) > 15 && ($longDecimal || isset($m[4]))) {
        $roundUp = (int)$digits[15] >= 5;
        $digits = substr($digits, 0, 15);
        if ($roundUp) {
            $i = strlen($digits) - 1;
            while ($i >= 0 && $digits[$i] === '9') { $digits[$i] = '0'; $i--; }
            if ($i < 0) { $digits = '1' . $digits; $point++; }
            else $digits[$i] = (string)((int)$digits[$i] + 1);
        }
    }
    if ($point <= 0) $value = '0.' . str_repeat('0', -$point) . $digits;
    elseif ($point >= strlen($digits)) $value = $digits . str_repeat('0', $point - strlen($digits));
    else $value = substr($digits, 0, $point) . '.' . substr($digits, $point);
    if (strpos($value, '.') !== false) $value = rtrim(rtrim($value, '0'), '.');
    return ($m[1] === '-' ? '-' : '') . $value;
}

/** Repair known float tails in measurement display, never in identity fields. */
function qaMeasurementDisplayText($value): string {
    return preg_replace_callback('/(?<![A-Za-z0-9_.])[+-]?[0-9]+(?:[.,][0-9]+)?(?:[eE][+-]?[0-9]+)?(?![0-9.])/', static function ($match) {
        $token = $match[0];
        $numeric = str_replace(',', '.', $token);
        $scientific = stripos($numeric, 'e') !== false;
        $mantissa = preg_split('/[eE]/', $numeric)[0];
        $fraction = explode('.', $mantissa, 2)[1] ?? '';
        $tail = strlen($fraction) >= 13 && preg_match('/(?:9{8,}[0-9]{0,2}|0{8,}[1-9][0-9]{0,2})$/D', $fraction);
        if (!$scientific && !$tail) return $token;
        try { $clean = qaDecimalNumberText($numeric); }
        catch (RuntimeException $e) { return $token; }
        return strpos($token, ',') !== false ? str_replace('.', ',', $clean) : $clean;
    }, (string)$value);
}
