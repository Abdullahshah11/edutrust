<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';

$q = trim($_GET['q'] ?? '');
$district = (int)($_GET['district'] ?? 0);

$sql = "SELECT * FROM vw_academy_overview WHERE status = 'verified'";
$params = [];

if ($q !== '') {
    $sql .= " AND (name ILIKE :q OR description ILIKE :q OR address ILIKE :q OR district_name ILIKE :q)";
    $params[':q'] = '%' . $q . '%';
}

if ($district > 0) {
    $sql .= " AND district_id = :district";
    $params[':district'] = $district;
}

$sql .= " ORDER BY verified_at DESC NULLS LAST, created_at DESC";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $desc = (string)($row['description'] ?? '');
        $row['short_description'] = mb_strimwidth($desc, 0, 145, '…', 'UTF-8');
    }
    unset($row);

    echo json_encode([
        'ok' => true,
        'academies' => $rows,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Failed to load academies']);
}
