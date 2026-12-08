<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
require_login('../login.php');

if (!is_owner()) {
    http_response_code(403);
    die('Owner account access required.');
}

$ownerId = (int)$_SESSION['user']['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash('Invalid CSRF token.', 'error');
        header('Location: index.php');
        exit;
    }

    $action = $_POST['action'] ?? 'submit_academy';

    if ($action === 'submit_academy') {
        $name = trim($_POST['name'] ?? '');
        $districtId = (int)($_POST['district_id'] ?? 0);
        $address = trim($_POST['address'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');

        if ($name === '' || $districtId <= 0 || $address === '' || $desc === '') {
            flash('Please fill all required academy fields.', 'error');
        } else {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO academies (owner_id, name, district_id, address, description, phone, email, status)
                    VALUES (:owner_id, :name, :district_id, :address, :description, :phone, :email, 'pending')
                ");
                $stmt->execute([
                    ':owner_id' => $ownerId,
                    ':name' => $name,
                    ':district_id' => $districtId,
                    ':address' => $address,
                    ':description' => $desc,
                    ':phone' => $phone !== '' ? $phone : null,
                    ':email' => $email !== '' ? $email : null,
                ]);
                flash('Academy submitted! It will appear publicly once verified by admin.', 'success');
            } catch (PDOException $e) {
                flash('Could not submit academy. Check your inputs.', 'error');
            }
        }
        header('Location: index.php');
        exit;
    }

    if ($action === 'add_course') {
        $academyId = (int)($_POST['academy_id'] ?? 0);
        $courseName = trim($_POST['course_name'] ?? '');
        $duration = trim($_POST['duration'] ?? '');
        $feeRaw = trim($_POST['fee'] ?? '');
        $fee = ($feeRaw !== '' && is_numeric($feeRaw)) ? (float)$feeRaw : null;
        $courseDesc = trim($_POST['course_description'] ?? '');

        // Ensure owner owns this academy
        $check = $pdo->prepare("SELECT id FROM academies WHERE id = :id AND owner_id = :owner_id");
        $check->execute([':id' => $academyId, ':owner_id' => $ownerId]);

        if (!$check->fetch()) {
            flash('Unauthorized academy selection.', 'error');
        } elseif ($courseName === '') {
            flash('Course name is required.', 'error');
        } else {
            $ins = $pdo->prepare("
                INSERT INTO courses (academy_id, name, duration, fee, description)
                VALUES (:aid, :name, :duration, :fee, :desc)
            ");
            $ins->execute([
                ':aid' => $academyId,
                ':name' => $courseName,
                ':duration' => $duration !== '' ? $duration : null,
                ':fee' => $fee,
                ':desc' => $courseDesc !== '' ? $courseDesc : null,
            ]);
            flash('Course added successfully!', 'success');
        }
        header('Location: index.php');
        exit;
    }

    if ($action === 'add_teacher') {
        $academyId = (int)($_POST['academy_id'] ?? 0);
        $teacherName = trim($_POST['teacher_name'] ?? '');
        $subject = trim($_POST['subject'] ?? '');
        $qualification = trim($_POST['qualification'] ?? '');
        $expRaw = trim($_POST['experience_years'] ?? '');
        $experienceYears = ($expRaw !== '' && is_numeric($expRaw)) ? max(0, (int)$expRaw) : null;

        // Ensure owner owns this academy
        $check = $pdo->prepare("SELECT id FROM academies WHERE id = :id AND owner_id = :owner_id");
        $check->execute([':id' => $academyId, ':owner_id' => $ownerId]);

        if (!$check->fetch()) {
            flash('Unauthorized academy selection.', 'error');
            header('Location: index.php');
            exit;
        }

        if ($teacherName === '' || $subject === '') {
            flash('Teacher name and subject are required.', 'error');
            header('Location: index.php');
            exit;
        }

        $photoPath = null;
        if (!empty($_FILES['photo']['name']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $_FILES['photo']['tmp_name']);
            finfo_close($finfo);

            if (!isset($allowed[$mime])) {
                flash('Only JPG, PNG, or WEBP images are allowed.', 'error');
                header('Location: index.php');
                exit;
            }

            if ($_FILES['photo']['size'] > 2 * 1024 * 1024) {
                flash('Teacher photo must be under 2MB.', 'error');
                header('Location: index.php');
                exit;
            }

            $uploadDir = dirname(__DIR__) . '/uploads/teachers';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0775, true);
            }

            $filename = 'teacher_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
            if (move_uploaded_file($_FILES['photo']['tmp_name'], $uploadDir . '/' . $filename)) {
                $photoPath = 'uploads/teachers/' . $filename;
            }
        }

        $ins = $pdo->prepare("
            INSERT INTO teachers (academy_id, name, subject, qualification, experience_years, photo_path)
            VALUES (:aid, :name, :subject, :qual, :exp, :photo)
        ");
        $ins->execute([
            ':aid' => $academyId,
            ':name' => $teacherName,
            ':subject' => $subject,
            ':qual' => $qualification !== '' ? $qualification : null,
            ':exp' => $experienceYears,
            ':photo' => $photoPath,
        ]);

        flash('Teacher added successfully!', 'success');
        header('Location: index.php');
        exit;
    }
}

$districts = $pdo->query("SELECT id, name FROM districts ORDER BY name ASC")->fetchAll();

$mineStmt = $pdo->prepare("
    SELECT * FROM vw_academy_overview
    WHERE owner_id = :owner_id
    ORDER BY created_at DESC
");
$mineStmt->execute([':owner_id' => $ownerId]);
$mine = $mineStmt->fetchAll();

$inqStmt = $pdo->prepare("
    SELECT i.*, a.name AS academy_name
    FROM inquiries i
    JOIN academies a ON a.id = i.academy_id
    WHERE a.owner_id = :owner_id
    ORDER BY i.created_at DESC
");
$inqStmt->execute([':owner_id' => $ownerId]);
$inquiries = $inqStmt->fetchAll();

$page_title = 'Owner Panel';
$base = '../';
require_once '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Academy Owner Dashboard</h1>
        <p class="text-muted small mb-0">Submit your academy for verification, manage courses & teachers, and check student inquiries.</p>
    </div>
</div>

<div class="row g-4 mb-5">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-body p-4">
                <h2 class="h5 fw-bold mb-3"><i class="bi bi-building-add text-primary me-2"></i>Submit Academy for Verification</h2>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="submit_academy">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Academy Name *</label>
                            <input type="text" name="name" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">District *</label>
                            <select name="district_id" class="form-select" required>
                                <option value="">Select District</option>
                                <?php foreach ($districts as $d): ?>
                                    <option value="<?= (int)$d['id'] ?>"><?= h($d['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Complete Address *</label>
                            <input type="text" name="address" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Phone</label>
                            <input type="text" name="phone" class="form-control" placeholder="03XXXXXXXXX">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Contact Email</label>
                            <input type="email" name="email" class="form-control" placeholder="academy@example.com">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Description *</label>
                            <textarea name="description" rows="3" class="form-control" required></textarea>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-et-accent mt-3 px-4">
                        <i class="bi bi-check-circle me-1"></i>Submit for Verification
                    </button>
                </form>
            </div>
        </div>

        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4">
                <h2 class="h5 fw-bold mb-3"><i class="bi bi-person-plus-fill text-info me-2"></i>Add Teacher to My Academy</h2>
                <?php if (!$mine): ?>
                    <p class="text-muted small mb-0">Submit an academy first to add teachers.</p>
                <?php else: ?>
                    <form method="post" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_teacher">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Select Academy *</label>
                                <select name="academy_id" class="form-select" required>
                                    <?php foreach ($mine as $m): ?>
                                        <option value="<?= (int)$m['id'] ?>"><?= h($m['name']) ?> (<?= h($m['status']) ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Teacher Name *</label>
                                <input type="text" name="teacher_name" class="form-control" placeholder="e.g., Prof. Kamran Khan" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Subject / Specialty *</label>
                                <input type="text" name="subject" class="form-control" placeholder="e.g., Physics / Web Dev" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Qualification</label>
                                <input type="text" name="qualification" class="form-control" placeholder="e.g., M.Phil Physics">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Experience (Years)</label>
                                <input type="number" min="0" max="60" name="experience_years" class="form-control" placeholder="5">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Photo (Optional)</label>
                                <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="form-control">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary mt-3 px-4">
                            <i class="bi bi-person-check me-1"></i>Add Teacher
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4">
                <h2 class="h5 fw-bold mb-3"><i class="bi bi-plus-square-dotted text-success me-2"></i>Add Course to My Academy</h2>
                <?php if (!$mine): ?>
                    <p class="text-muted small mb-0">Submit an academy first to add courses.</p>
                <?php else: ?>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_course">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Select Academy *</label>
                            <select name="academy_id" class="form-select" required>
                                <?php foreach ($mine as $m): ?>
                                    <option value="<?= (int)$m['id'] ?>"><?= h($m['name']) ?> (<?= h($m['status']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Course Title *</label>
                            <input type="text" name="course_name" class="form-control" placeholder="e.g., Web Development" required>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-semibold">Duration</label>
                                <input type="text" name="duration" class="form-control" placeholder="3 Months">
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold">Fee (PKR)</label>
                                <input type="number" step="0.01" min="0" name="fee" class="form-control" placeholder="15000">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Course Notes</label>
                            <textarea name="course_description" rows="2" class="form-control" placeholder="Brief syllabus or batch details"></textarea>
                        </div>
                        <button type="submit" class="btn btn-dark w-100">Add Course</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<h2 class="h5 fw-bold mb-3">My Submitted Academies</h2>
<div class="row g-3 mb-5">
    <?php if (!$mine): ?>
        <div class="col-12"><p class="text-muted">You have not submitted any academy yet.</p></div>
    <?php else: ?>
        <?php foreach ($mine as $a): ?>
            <div class="col-md-6 col-lg-4">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <h5 class="fw-bold mb-0"><?= h($a['name']) ?></h5>
                            <?= status_badge($a['status']) ?>
                        </div>
                        <p class="text-muted small mb-2"><?= h($a['district_name']) ?> · <?= (int)$a['total_courses'] ?> course(s)</p>
                        <?php if (!empty($a['admin_note'])): ?>
                            <div class="alert alert-secondary py-2 px-3 small mb-0 mt-2">
                                <strong>Admin Note:</strong> <?= h($a['admin_note']) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<h2 class="h5 fw-bold mb-3">Student Inquiries</h2>
<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Academy</th>
                        <th>From</th>
                        <th>Message</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$inquiries): ?>
                        <tr><td colspan="4" class="text-center text-muted py-4">No student inquiries yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($inquiries as $inq): ?>
                            <tr>
                                <td class="fw-semibold"><?= h($inq['academy_name']) ?></td>
                                <td>
                                    <?= h($inq['sender_name'] ?: 'Student') ?><br>
                                    <span class="small text-muted"><?= h($inq['sender_email'] ?: '') ?></span>
                                </td>
                                <td><?= h($inq['message']) ?></td>
                                <td class="small text-muted"><?= h(substr((string)$inq['created_at'], 0, 16)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>