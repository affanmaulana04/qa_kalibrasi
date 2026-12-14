<?php
require_once __DIR__ . '/qa_report_rules.php';

/** Resolve only explicit name/abbreviation relationships; never guess aliases. */
function qaSectionIdentityIndex(array $rows): array {
    $byId = $names = $owners = [];
    foreach ($rows as $row) {
        $id = (int)$row['id'];
        $row['id'] = $id;
        $row['nama_seksi'] = trim((string)$row['nama_seksi']);
        $row['singkatan'] = trim((string)($row['singkatan'] ?? ''));
        $byId[$id] = $row;
        $names[qaSectionKey($row['nama_seksi'])][] = $id;
        $short = qaSectionKey($row['singkatan']);
        if ($short !== '' && $short !== qaSectionKey($row['nama_seksi'])) $owners[$short][] = $id;
    }
    $redirect = [];
    foreach ($byId as $id => $row) {
        $key = qaSectionKey($row['nama_seksi']);
        $targets = $owners[$key] ?? [];
        if (count($targets) > 1) throw new RuntimeException('Singkatan seksi ambigu: ' . $key);
        if ($targets && $targets[0] !== $id) {
            if ($row['singkatan'] !== '' && qaSectionKey($row['singkatan']) !== $key) throw new RuntimeException('Seksi memiliki pemetaan berbeda: ' . $row['nama_seksi']);
            $redirect[$id] = $targets[0];
        }
    }
    $root = static function ($id) use (&$redirect) {
        $seen = [];
        while (isset($redirect[$id])) {
            if (isset($seen[$id])) throw new RuntimeException('Pemetaan seksi berulang.');
            $seen[$id] = true; $id = $redirect[$id];
        }
        return $id;
    };
    $index = [];
    foreach ($byId as $id => $row) {
        $canonical = $byId[$root($id)];
        foreach ([$row['nama_seksi'],$row['singkatan']] as $label) {
            $key = qaSectionKey($label);
            if ($key === '') continue;
            if (isset($index[$key]) && $index[$key]['id'] !== $canonical['id']) throw new RuntimeException('Nama/singkatan seksi ambigu: ' . $label);
            $index[$key] = $canonical;
        }
    }
    return $index;
}

function qaSectionIdentityRows(mysqli $db, bool $refresh = false): array {
    static $cache = [];
    $key = spl_object_id($db);
    if ($refresh || !isset($cache[$key])) $cache[$key] = $db->query('SELECT id,nama_seksi,singkatan FROM qa_seksi_master ORDER BY id')->fetch_all(MYSQLI_ASSOC);
    return $cache[$key];
}
function qaResolveSection(mysqli $db, $value): ?array {
    $index = qaSectionIdentityIndex(qaSectionIdentityRows($db));
    return $index[qaSectionKey($value)] ?? null;
}
function qaCanonicalSectionName(mysqli $db, $value): string {
    $section = qaResolveSection($db, $value);
    return $section ? $section['nama_seksi'] : trim((string)$value);
}
function qaSectionNames(mysqli $db): array {
    $sections = [];
    foreach (qaSectionIdentityIndex(qaSectionIdentityRows($db)) as $row) $sections[$row['id']] = $row['nama_seksi'];
    natcasesort($sections);
    return array_values($sections);
}
function qaSectionAccessAliases(mysqli $db, array $names): array {
    $index = qaSectionIdentityIndex(qaSectionIdentityRows($db));
    $ids = $allowed = [];
    foreach ($names as $name) {
        $key = qaSectionKey($name);
        $allowed[$key] = $key;
        if (isset($index[$key])) $ids[$index[$key]['id']] = true;
    }
    foreach ($index as $key => $row) if (isset($ids[$row['id']])) $allowed[$key] = $key;
    return array_values($allowed);
}
