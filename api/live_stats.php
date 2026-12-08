<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';

try {
    $verified = (int)$pdo->query("SELECT COUNT(*) FROM academies WHERE status = 'verified'")->fetchColumn();
    $pending  = (int)$pdo->query("SELECT COUNT(*) FROM academies WHERE status = 'pending'")->fetchColumn();
    $rejected = (int)$pdo->query("SELECT COUNT(*) FROM academies WHERE status = 'rejected'")->fetchColumn();
    $courses  = (int)$pdo->query("SELECT COUNT(*) FROM courses")->fetchColumn();
    $reviews  = (int)$pdo->query("SELECT COUNT(*) FROM reviews")->fetchColumn();

    echo json_encode([
        'ok' => true,
        'timestamp' => date('c'),
        'stats' => [
            'verified_academies' => $verified,
            'pending_academies'  => $pending,
            'rejected_academies' => $rejected,
            'total_courses'      => $courses,
            'total_reviews'      => $reviews,
        ],
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Failed to fetch live stats']);
}
