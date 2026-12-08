<?php
require_once 'config/database.php';
require_once 'includes/functions.php';
require_login('login.php');

$uid = (int)($_SESSION['user']['id'] ?? 0);
$role = (string)($_SESSION['user']['role'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? null)) {
    $delId = (int)($_POST['delete_id'] ?? 0);
    if ($delId > 0) {
        if ($role === 'admin') {
            $pdo->prepare("DELETE FROM inquiries WHERE id = :id")->execute([':id' => $delId]);
        } else {
            $pdo->prepare("
                DELETE FROM inquiries
                WHERE id = :id AND academy_id IN (SELECT id FROM academies WHERE owner_id = :uid)
            ")->execute([':id' => $delId, ':uid' => $uid]);
        }
        flash('Inquiry deleted.', 'success');
    }
    header('Location: inquiries.php');
    exit;
}

if ($role === 'admin') {
    $rows = $pdo->query("
        SELECT i.*, a.name AS academy_name
        FROM inquiries i JOIN academies a ON a.id = i.academy_id
        ORDER BY i.created_at DESC
    ")->fetchAll();
} else {
    $stmt = $pdo->prepare("
        SELECT i.*, a.name AS academy_name
        FROM inquiries i JOIN academies a ON a.id = i.academy_id
        WHERE a.owner_id = :uid
        ORDER BY i.created_at DESC
    ");
    $stmt->execute([':uid' => $uid]);
    $rows = $stmt->fetchAll();
}

$page_title = 'Inquiries';
$base = '';
require_once 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 fw-bold mb-0"><i class="bi bi-inbox-fill text-primary me-2"></i>Admission Inquiries</h1>
    <span class="badge bg-primary"><?= count($rows) ?> Total</span>
</div>

<div class="card border-0 shadow-sm rounded-4">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Academy</th>
                    <th>From</th>
                    <th>Message</th>
                    <th>Date</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No inquiries received yet.</td></tr>
                <?php else: foreach ($rows as $r): ?>
                    <tr>
                        <td class="fw-semibold"><?= h($r['academy_name']) ?></td>
                        <td>
                            <div class="small fw-bold"><?= h($r['sender_name']) ?></div>
                            <?php if (!empty($r['sender_email'])): ?>
                                <div class="small">
                                    <a href="mailto:<?= h($r['sender_email']) ?>" class="text-decoration-none">
                                        <?= h($r['sender_email']) ?>
                                    </a>
                                </div>
                            <?php else: ?>
                                <div class="small text-muted">-</div>
                            <?php endif; ?>
                        </td>
                        <td class="small"><?= nl2br(h($r['message'])) ?></td>
                        <td class="small text-muted"><?= h(substr((string)$r['created_at'], 0, 16)) ?></td>
                        <td class="text-end">
                            <form method="post" onsubmit="return confirm('Delete this inquiry?');" class="m-0">
                                <?= csrf_field() ?>
                                <input type="hidden" name="delete_id" value="<?= (int)$r['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>