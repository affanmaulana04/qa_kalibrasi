<?php

require_once __DIR__ . '/../../../inc/qa_rbac.php';

function qaAmbilPenerimaValidasi($konek, $kolomRole, $isTest, $testEmail) {
    $permissions = [
        'pemeriksa' => 'approval_pemeriksa',
        'penyetuju' => 'approval_penyetuju',
    ];
    if (!isset($permissions[$kolomRole])) {
        return [];
    }

    $legacyFilter = "UPPER(COALESCE(u.$kolomRole, 'N')) = 'Y'";
    $roleFilter = $legacyFilter;
    if (qaRbacReady($konek)) {
        $permission = $permissions[$kolomRole];
        $roleFilter = "(
            (NOT EXISTS (SELECT 1 FROM qa_user_roles a WHERE a.uid = u.uid) AND $legacyFilter)
            OR EXISTS (
                SELECT 1 FROM qa_user_roles a
                INNER JOIN qa_roles r ON r.id = a.role_id AND r.aktif = 1
                INNER JOIN qa_role_permissions p ON p.role_id = r.id
                WHERE a.uid = u.uid AND p.permission_key = '$permission'
            )
        )";
    }

    $result = $konek->query("SELECT u.uid, u.uname, u.sapaan, u.email_pembuat
        FROM `user` u
        WHERE $roleFilter
          AND UPPER(COALESCE(u.block, 'N')) <> 'Y'
          AND TRIM(COALESCE(u.email_pembuat, '')) <> ''
        ORDER BY u.uname, u.uid");
    if (!$result) {
        qaDailyValidasiLog('ERROR USER ' . strtoupper($kolomRole) . ' | ' . $konek->error);
        return [];
    }

    $users = [];
    $normalizedTestEmail = strtolower(trim((string)$testEmail));
    while ($row = $result->fetch_assoc()) {
        $uid = trim((string)$row['uid']);
        $email = trim((string)$row['email_pembuat']);
        if ($uid === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || ($isTest && strtolower($email) !== $normalizedTestEmail)) {
            continue;
        }

        // The validation link is issued per account, even when users share an inbox.
        $users[$uid] = $row;
    }

    return array_values($users);
}
