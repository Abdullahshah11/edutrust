<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login('../login.php');

if (!is_admin()) {
    http_response_code(403);
    die('Administrator access required.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash('Invalid CSRF token.', 'error');
        header('Location: index.php');
        exit;
    }

    $action = $_POST['action'] ?? 'verify_academy';

    if ($action === 'update_academy') {
        $academyId = (int)($_POST['academy_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $districtId = (int)($_POST['district_id'] ?? 0);
        $address = trim($_POST['address'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $status = $_POST['status'] ?? 'pending';
        $note = trim($_POST['admin_note'] ?? '');

        $allowedStatuses = ['pending', 'verified', 'rejected'];
        if (!in_array($status, $allowedStatuses, true)) {
            $status = 'pending';
        }

        if ($academyId <= 0 || $name === '' || $address === '') {
            flash('Academy name and address are required to update details.', 'error');
            header('Location: index.php?edit=' . $academyId);
            exit;
        }

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("
                UPDATE academies
                SET name = :name,
                    district_id = :district_id,
                    address = :address,
                    phone = :phone,
                    email = :email,
                    description = :description,
                    status = :status,
                    admin_note = :note
                WHERE id = :id
            ");
            $upd->execute([
                ':name'        => $name,
                ':district_id' => $districtId > 0 ? $districtId : null,
                ':address'     => $address,
                ':phone'       => $phone !== '' ? $phone : null,
                ':email'       => $email !== '' ? $email : null,
                ':description' => $description !== '' ? $description : null,
                ':status'      => $status,
                ':note'        => $note !== '' ? $note : null,
                ':id'          => $academyId,
            ]);

            $logNote = $note !== '' ? ('[Details Edited] ' . $note) : '[Academy Details Edited]';
            $log = $pdo->prepare("
                INSERT INTO verification_logs (academy_id, admin_id, decision, note)
                VALUES (:aid, :admin_id, :decision, :note)
            ");
            $log->execute([
                ':aid'      => $academyId,
                ':admin_id' => (int)$_SESSION['user']['id'],
                ':decision' => $status,
                ':note'     => $logNote,
            ]);

            $pdo->commit();
            flash('Academy details updated and logged!', 'success');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('Failed to update academy details.', 'error');
        }

        header('Location: index.php');
        exit;
    }

    // Default action: verify_academy
    $academyId = (int)($_POST['academy_id'] ?? 0);
    $status = $_POST['status'] ?? '';
    $note = trim($_POST['admin_note'] ?? '');

    if ($academyId > 0 && in_array($status, ['verified', 'rejected'], true)) {
        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("
                UPDATE academies
                SET status = :status, admin_note = :note
                WHERE id = :id
            ");
            $upd->execute([
                ':status' => $status,
                ':note'   => $note !== '' ? $note : null,
                ':id'     => $academyId,
            ]);

            $log = $pdo->prepare("
                INSERT INTO verification_logs (academy_id, admin_id, decision, note)
                VALUES (:aid, :admin_id, :decision, :note)
            ");
            $log->execute([
                ':aid'      => $academyId,
                ':admin_id' => (int)$_SESSION['user']['id'],
                ':decision' => $status,
                ':note'     => $note !== '' ? $note : null,
            ]);

            $pdo->commit();
            flash('Academy verification decision saved and logged!', 'success');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('Failed to save review decision.', 'error');
        }
    }
    header('Location: index.php');
    exit;
}

$rows = $pdo->query("
    SELECT * FROM vw_academy_overview
    ORDER BY
        CASE status
            WHEN 'pending' THEN 1
            WHEN 'verified' THEN 2
            WHEN 'rejected' THEN 3
            ELSE 4
        END,
        created_at DESC
")->fetchAll();

$teachersByAcademy = [];
try {
    $tRows = $pdo->query("
        SELECT academy_id, name, subject, experience_years
        FROM teachers
        ORDER BY id ASC
    ")->fetchAll();
    foreach ($tRows as $t) {
        $teachersByAcademy[(int)$t['academy_id']][] = $t;
    }
} catch (Throwable $e) {
    $teachersByAcademy = [];
}

$districts = [];
try {
    $districts = $pdo->query("SELECT id, name FROM districts ORDER BY name ASC")->fetchAll();
} catch (Throwable $e) {
    $districts = [];
}

$editId = (int)($_GET['edit'] ?? 0);
$editingAcademy = null;
if ($editId > 0) {
    $eStmt = $pdo->prepare("SELECT * FROM academies WHERE id = :id LIMIT 1");
    $eStmt->execute([':id' => $editId]);
    $editingAcademy = $eStmt->fetch() ?: null;
}

$logs = $pdo->query("
    SELECT vl.*, a.name AS academy_name, u.name AS admin_name
    FROM verification_logs vl
    JOIN academies a ON a.id = vl.academy_id
    JOIN users u ON u.id = vl.admin_id
    ORDER BY vl.created_at DESC
    LIMIT 15
")->fetchAll();

$page_title = 'Admin Verification Panel';
$base = '../';
require_once '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Admin Verification Dashboard</h1>
        <p class="text-muted small mb-0">Review submitted academies, check teachers & experience, edit details, and keep an audit trail in PostgreSQL.</p>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-4">
        <div class="et-stat-card">
            <div class="small text-muted">Pending Review</div>
            <div class="fs-3 fw-bold text-warning" id="statPendingAcademies">--</div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="et-stat-card">
            <div class="small text-muted">Verified Academies</div>
            <div class="fs-3 fw-bold text-success" id="statVerifiedAcademies">--</div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="et-stat-card">
            <div class="small text-muted">Total Courses</div>
            <div class="fs-3 fw-bold text-primary" id="statTotalCourses">--</div>
        </div>
    </div>
</div>

<?php if ($editingAcademy): ?>
    <div class="card border-0 shadow-sm rounded-4 mb-4 border-start border-4 border-primary">
        <div class="card-header bg-white border-bottom py-3 px-4 d-flex justify-content-between align-items-center">
            <h2 class="h6 fw-bold mb-0">
                <i class="bi bi-pencil-square text-primary me-2"></i>Edit Academy Details — <?= h($editingAcademy['name']) ?>
            </h2>
            <a href="index.php" class="btn btn-sm btn-outline-secondary">Cancel</a>
        </div>
        <div class="card-body p-4">
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_academy">
                <input type="hidden" name="academy_id" value="<?= (int)$editingAcademy['id'] ?>">

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Academy Name *</label>
                        <input type="text" name="name" class="form-control"
                               value="<?= h($editingAcademy['name'] ?? '') ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">District</label>
                        <?php if ($districts): ?>
                            <select name="district_id" class="form-select">
                                <option value="">-- Select District --</option>
                                <?php foreach ($districts as $dist): ?>
                                    <option value="<?= (int)$dist['id'] ?>" <?= ((int)($editingAcademy['district_id'] ?? 0) === (int)$dist['id']) ? 'selected' : '' ?>>
                                        <?= h($dist['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input type="number" name="district_id" class="form-control"
                                   value="<?= (int)($editingAcademy['district_id'] ?? 0) ?>">
                        <?php endif; ?>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Status</label>
                        <select name="status" class="form-select">
                            <option value="pending" <?= ($editingAcademy['status'] ?? '') === 'pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="verified" <?= ($editingAcademy['status'] ?? '') === 'verified' ? 'selected' : '' ?>>Verified</option>
                            <option value="rejected" <?= ($editingAcademy['status'] ?? '') === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                        </select>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Address *</label>
                        <input type="text" name="address" class="form-control"
                               value="<?= h($editingAcademy['address'] ?? '') ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Phone</label>
                        <input type="text" name="phone" class="form-control"
                               value="<?= h($editingAcademy['phone'] ?? '') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Email</label>
                        <input type="email" name="email" class="form-control"
                               value="<?= h($editingAcademy['email'] ?? '') ?>">
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold">Description</label>
                        <textarea name="description" rows="3" class="form-control"><?= h($editingAcademy['description'] ?? '') ?></textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Admin Note</label>
                        <textarea name="admin_note" rows="3" class="form-control" placeholder="Optional note for audit log"><?= h($editingAcademy['admin_note'] ?? '') ?></textarea>
                    </div>
                </div>

                <button type="submit" class="btn btn-et-accent">
                    <i class="bi bi-check2-circle me-1"></i>Save Academy Changes
                </button>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm rounded-4 mb-5">
    <div class="card-header bg-white border-bottom py-3 px-4">
        <h2 class="h6 fw-bold mb-0"><i class="bi bi-list-check me-2"></i>Academy Submissions</h2>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Academy & Owner</th>
                        <th>Location & Contact</th>
                        <th>Teachers & Experience</th>
                        <th>Status</th>
                        <th style="min-width: 360px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$rows): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No academy submissions yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $a): ?>
                            <?php $acTeachers = $teachersByAcademy[(int)$a['id']] ?? []; ?>
                            <tr>
                                <td>
                                    <div class="fw-bold"><?= h($a['name']) ?></div>
                                    <div class="small text-muted"><?= h($a['owner_name']) ?> (<?= h($a['owner_email']) ?>)</div>
                                </td>
                                <td class="small">
                                    <div><i class="bi bi-geo-alt me-1"></i><?= h($a['district_name']) ?> — <?= h($a['address']) ?></div>
                                    <?php if (!empty($a['phone'])): ?>
                                        <div class="text-muted"><i class="bi bi-telephone me-1"></i><?= h($a['phone']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <?php if (!$acTeachers): ?>
                                        <span class="text-muted">No teachers added</span>
                                    <?php else: ?>
                                        <div class="fw-semibold mb-1">Teachers (<?= count($acTeachers) ?>)</div>
                                        <?php foreach ($acTeachers as $t): ?>
                                            <?php $yrs = (int)$t['experience_years']; ?>
                                            <div class="text-secondary">
                                                • <strong><?= h($t['name']) ?></strong> — <?= h($t['subject']) ?>
                                                <span class="text-muted">(<?= $yrs ?> <?= $yrs === 1 ? 'yr' : 'yrs' ?>)</span>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= status_badge($a['status']) ?></td>
                                <td>
                                    <div class="d-flex flex-column gap-2">
                                        <form method="post" class="row g-2 align-items-center m-0">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="verify_academy">
                                            <input type="hidden" name="academy_id" value="<?= (int)$a['id'] ?>">
                                            <div class="col-sm-4">
                                                <select name="status" class="form-select form-select-sm">
                                                    <option value="verified" <?= $a['status'] === 'verified' ? 'selected' : '' ?>>Verify</option>
                                                    <option value="rejected" <?= $a['status'] === 'rejected' ? 'selected' : '' ?>>Reject</option>
                                                </select>
                                            </div>
                                            <div class="col-sm-5">
                                                <input type="text" name="admin_note" class="form-control form-control-sm" placeholder="Admin note" value="<?= h($a['admin_note'] ?? '') ?>">
                                            </div>
                                            <div class="col-sm-3">
                                                <button type="submit" class="btn btn-sm btn-et-accent w-100">Save</button>
                                            </div>
                                        </form>

                                        <div>
                                            <a href="index.php?edit=<?= (int)$a['id'] ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-pencil me-1"></i>Edit Academy Details
                                            </a>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-header bg-white border-bottom py-3 px-4">
        <h2 class="h6 fw-bold mb-0"><i class="bi bi-clock-history me-2"></i>Recent Verification Audit Logs</h2>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-striped align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Academy</th>
                        <th>Decision</th>
                        <th>Admin</th>
                        <th>Note</th>
                        <th>Timestamp</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$logs): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">No logs recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td class="fw-semibold"><?= h($log['academy_name']) ?></td>
                                <td><?= status_badge($log['decision']) ?></td>
                                <td><?= h($log['admin_name']) ?></td>
                                <td><?= h($log['note'] ?: '-') ?></td>
                                <td class="small text-muted"><?= h(substr((string)$log['created_at'], 0, 16)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>