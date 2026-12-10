<?php
require_once __DIR__ . '/qa_report_rules.php';

function qaTotalAlatType(array $row): string {
    $type = strtolower(trim((string)($row['jenis_laporan'] ?? '')));
    if (in_array($type, ['verifikasi', 'v'], true)) return 'V';
    if (in_array($type, ['kalibrasi', 'k'], true)) return 'K';
    // Registrasi lama menyimpan "periksa", termasuk alat verifikasi Format J.
    return strtoupper(trim((string)($row['format_laporan'] ?? ''))) === 'J' ? 'V' : 'K';
}
function qaTotalAlatExecutor(array $row, array $approved): string {
    if (strtoupper(trim((string)($row['format_laporan'] ?? ''))) === 'AE') return 'EXTERNAL';
    $payload = json_decode((string)($approved['hasil_json'] ?? ''), true);
    return is_array($payload) && strtoupper(trim((string)($payload['pelaksana_kalibrasi'] ?? ''))) === 'EXTERNAL' ? 'EXTERNAL' : 'INTERNAL';
}
function qaTotalAlatPeriod($days): string {
    $days = (int)$days;
    if ($days <= 0) return '—';
    if ($days % 365 === 0) return ($days / 365) . ' Tahun';
    return $days . ' Hari';
}
function qaTotalAlatBuild(array $masters, array $approvedByNo): array {
    $report = ['sections' => [], 'groups' => ['INTERNAL' => [], 'EXTERNAL' => []], 'totals' => [], 'total' => ['K' => 0, 'V' => 0, 'sections' => []]];
    $seen = [];
    foreach ($masters as $row) {
        if (strtolower(trim((string)($row['status'] ?? ''))) !== 'aktif' || ($row['status_penyerahan'] ?? 'DITERIMA_SEKSI') !== 'DITERIMA_SEKSI') continue;
        $no = strtoupper(trim((string)($row['no_part'] ?? '')));
        if ($no === '' || isset($seen[$no])) continue;
        $seen[$no] = true;
        $section = qaSectionKey($row['seksi_pemilik'] ?? '') ?: 'BELUM ADA SEKSI';
        $report['sections'][$section] = $section;
        $executor = qaTotalAlatExecutor($row, $approvedByNo[$no] ?? []);
        $type = qaTotalAlatType($row);
        $name = trim(preg_replace('/\s+/', ' ', (string)($row['nama_part'] ?? ''))) ?: 'Tanpa nama alat';
        $period = (int)($row['periode_kalibrasi'] ?? 0);
        $key = strtoupper($name) . '|' . $period;
        if (!isset($report['groups'][$executor][$key])) $report['groups'][$executor][$key] = ['name' => $name, 'days' => $period, 'K' => 0, 'V' => 0, 'sections' => []];
        $group = &$report['groups'][$executor][$key];
        $group[$type]++;
        if (!isset($group['sections'][$section])) $group['sections'][$section] = ['K' => 0, 'V' => 0];
        $group['sections'][$section][$type]++;
        unset($group);
    }
    natcasesort($report['sections']);
    $report['sections'] = array_values($report['sections']);
    foreach ($report['groups'] as $executor => &$groups) {
        uasort($groups, static function ($a, $b) { return strnatcasecmp($a['name'], $b['name']) ?: ($a['days'] <=> $b['days']); });
        $total = ['K' => 0, 'V' => 0, 'sections' => []];
        foreach ($report['sections'] as $section) $total['sections'][$section] = ['K' => 0, 'V' => 0];
        foreach ($groups as $group) {
            foreach (['K', 'V'] as $type) {
                $total[$type] += $group[$type];
                foreach ($group['sections'] as $section => $counts) $total['sections'][$section][$type] += $counts[$type];
            }
        }
        $report['totals'][$executor] = $total;
        foreach (['K', 'V'] as $type) {
            $report['total'][$type] += $total[$type];
            foreach ($total['sections'] as $section => $counts) {
                if (!isset($report['total']['sections'][$section])) $report['total']['sections'][$section] = ['K' => 0, 'V' => 0];
                $report['total']['sections'][$section][$type] += $counts[$type];
            }
        }
    }
    unset($groups);
    return $report;
}

function qaTotalAlatDate($value): string {
    $date = substr(trim((string)$value), 0, 10);
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date ? $date : '';
}
function qaTotalAlatNo($value): string {
    return strtoupper(trim(preg_replace('/_(?:NOTGOOD|RUSAK|DISCONTINUE|DITARIK)_\d{10,14}$/i', '', (string)$value)));
}
function qaTotalAlatNegative($value): bool {
    return in_array(strtoupper(trim((string)$value)), ['NOT GOOD','NG','RUSAK','RUSAK VISUAL','DISCONTINUE','DITARIK TECHNICAL','NONAKTIF'], true);
}
// Inventory present at any time during a year, not a count of calibration transactions.
// A final non-OK result is included in its own year; exclusion starts on January 1 of the next year.
function qaTotalAlatAnnual(array $masters, array $history, array $registries, int $year): array {
    $start = sprintf('%04d-01-01', $year);
    $end = sprintf('%04d-12-31', $year);
    $registry = [];
    $registryNo = [];
    foreach ($registries as $reg) {
        $no = qaTotalAlatNo($reg['no_part']);
        $registry[$no] = $reg;
        if (!empty($reg['id'])) $registryNo[(string)$reg['id']] = $no;
    }
    $events = [];
    foreach ($history as $event) {
        $no = $registryNo[(string)($event['alat_registry_id'] ?? '')] ?? qaTotalAlatNo($event['no_part'] ?? '');
        if ($no === '') continue;
        $events[$no][] = $event;
    }
    $candidates = [];
    foreach ($masters as $master) {
        $no = $registryNo[(string)($master['alat_registry_id'] ?? '')] ?? qaTotalAlatNo($master['no_part'] ?? '');
        if ($no === '') continue;
        $reg = $registry[$no] ?? [];
        $master['no_part'] = $no;
        $matchesSource = ($master['_table'] ?? 'qa_part') === ($reg['sumber_tabel'] ?? '') && (int)$master['id'] === (int)($reg['sumber_id'] ?? 0);
        $priority = $matchesSource ? 3 : (($master['_table'] ?? 'qa_part') === 'qa_part' ? 2 : 1);
        $master['_priority'] = $priority;
        if (!isset($candidates[$no]) || $priority > $candidates[$no]['_priority']) $candidates[$no] = $master;
    }
    $selected = [];
    $approved = [];
    foreach ($candidates as $no => $master) {
        if (($master['status_penyerahan'] ?? 'DITERIMA_SEKSI') !== 'DITERIMA_SEKSI') continue;
        $reg = $registry[$no] ?? [];
        $born = qaTotalAlatDate($master['created_at'] ?? '') ?: qaTotalAlatDate($reg['created_at'] ?? '');
        $lastState = null;
        $lastApproved = null;
        $lastStateKey = '';
        $lastApprovedKey = '';
        foreach ($events[$no] ?? [] as $event) {
            $date = qaTotalAlatDate($event['tanggal_pengecekan'] ?? '');
            $isRegistration = ($event['jenis_transaksi'] ?? '') === 'registrasi_alat';
            $isFinal = ($event['status_validasi'] ?? '') === 'final_disetujui';
            if (!$date || (!$isRegistration && !$isFinal)) continue;
            if (!$born || $date < $born) $born = $date;
            if ($date > $end || !$isFinal || $isRegistration) continue;
            $key = $date . '|' . sprintf('%020d', (int)($event['id'] ?? 0));
            if ($key > $lastApprovedKey) { $lastApprovedKey = $key; $lastApproved = $event; }
            if ($key > $lastStateKey) { $lastStateKey = $key; $lastState = ['date' => $date, 'negative' => qaTotalAlatNegative($event['status_kalibrasi'] ?? '')]; }
        }
        // Acceptance can be later than registration. It controls when the tool enters company inventory.
        $accepted = qaTotalAlatDate($master['_accepted_at'] ?? '');
        if ($accepted && $accepted > $end) continue;
        if ($born && $born > $end) continue;
        $inactive = strtoupper((string)($reg['status_alat'] ?? ''));
        if (in_array($inactive, ['BLOKIR_PERMANEN','NONAKTIF_SEMENTARA'], true) || ($master['_table'] ?? 'qa_part') !== 'qa_part' || strtolower((string)($master['status'] ?? 'aktif')) !== 'aktif') {
            $cutoff = qaTotalAlatDate($reg['tanggal_hasil_terakhir'] ?? '');
            if (!$cutoff && preg_match('/(\d{4})(\d{2})(\d{2})\d{6}$/', (string)($master['nomor_arsip'] ?? ''), $m)) $cutoff = qaTotalAlatDate($m[1].'-'.$m[2].'-'.$m[3]);
            if (!$cutoff) $cutoff = qaTotalAlatDate($master['updated_at'] ?? '');
            if ($cutoff && $cutoff <= $end && (!$lastState || $cutoff >= $lastState['date'])) $lastState = ['date' => $cutoff, 'negative' => true];
        }
        $restored = qaTotalAlatDate($reg['diaktifkan_at'] ?? '');
        if ($restored && $restored <= $end && (!$lastState || $restored > $lastState['date'])) $lastState = ['date' => $restored, 'negative' => false];
        if ($lastState && $lastState['negative'] && $lastState['date'] < $start) continue;
        // The aggregate renderer receives eligible yearly inventory, including archived tools for their final year.
        $master['status'] = 'aktif';
        $master['status_penyerahan'] = 'DITERIMA_SEKSI';
        $selected[] = $master;
        if ($lastApproved) $approved[$no] = $lastApproved;
    }
    return ['masters' => $selected, 'approved' => $approved];
}
