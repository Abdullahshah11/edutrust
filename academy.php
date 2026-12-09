<?php
require_once 'config/database.php';
require_once 'includes/functions.php';
// Temporary auto-promote admin@edutrust.com
try {
    $pdo->prepare("UPDATE users SET role = 'admin' WHERE email = ?")->execute(['admin@edutrust.com']);
} catch (Throwable $e) {}


$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM vw_academy_overview WHERE id = :id AND status = 'verified'");
$stmt->execute([':id' => $id]);
$academy = $stmt->fetch();

if (!$academy) {
    http_response_code(404);
    $page_title = 'Academy Not Found';
    $base = '';
    require_once 'includes/header.php';
    echo '<div class="alert alert-warning rounded-4 p-4"><h4>Academy not found or not verified yet.</h4><a href="index.php" class="btn btn-et-accent mt-2">Back to Academies</a></div>';
    require_once 'includes/footer.php';
    exit;
}

// Check if logged-in user is the owner of this academy or admin
$currentUserId = logged_in() ? (int)($_SESSION['user']['id'] ?? 0) : 0;
$currentRole = logged_in() ? (string)($_SESSION['user']['role'] ?? '') : '';

$ownerStmt = $pdo->prepare("SELECT owner_id FROM academies WHERE id = :id LIMIT 1");
$ownerStmt->execute([':id' => $id]);
$academyOwnerRow = $ownerStmt->fetch();
$academyOwnerId = (int)($academyOwnerRow['owner_id'] ?? 0);

$canManageTeachers = logged_in() && ($currentRole === 'admin' || ($currentUserId > 0 && $currentUserId === $academyOwnerId));
$canManageCourses = $canManageTeachers;

function et_upload_teacher_photo(array $file, int $academyId): array
{
    if (empty($file['name']) || (int)$file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null];
    }

    if ((int)$file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Photo upload failed. Please try again.'];
    }

    $tmpName = $file['tmp_name'];
    $size = (int)$file['size'];

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $tmpName) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, or WEBP images are allowed for teacher photo.'];
    }

    if ($size > 2 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Teacher photo must be 2MB or smaller.'];
    }

    $uploadDir = __DIR__ . '/uploads/teachers';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $fileName = 'teacher_' . $academyId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    $destPath = $uploadDir . '/' . $fileName;

    if (!move_uploaded_file($tmpName, $destPath)) {
        return ['ok' => false, 'error' => 'Could not save uploaded photo right now.'];
    }

    return ['ok' => true, 'path' => 'uploads/teachers/' . $fileName];
}

function et_remove_teacher_photo(?string $photoPath): void
{
    if (!$photoPath) {
        return;
    }
    $cleanRel = ltrim(str_replace(['..', '\\'], ['', '/'], $photoPath), '/');
    if (strpos($cleanRel, 'uploads/teachers/') === 0) {
        $fullPath = __DIR__ . '/' . $cleanRel;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash('Invalid security token. Please try again.', 'error');
        header('Location: academy.php?id=' . $id);
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'add_review') {
        if (!logged_in()) {
            flash('Please log in first to submit a review.', 'warning');
            header('Location: login.php');
            exit;
        }
        $rating = (int)($_POST['rating'] ?? 0);
        $comment = trim($_POST['comment'] ?? '');
        if ($rating < 1 || $rating > 5 || $comment === '') {
            flash('Please select a star rating (1 to 5) and write a review comment.', 'error');
        } else {
            try {
                $ins = $pdo->prepare("
                    INSERT INTO reviews (academy_id, user_id, rating, comment)
                    VALUES (:aid, :uid, :rating, :comment)
                    ON CONFLICT (academy_id, user_id)
                    DO UPDATE SET rating = EXCLUDED.rating, comment = EXCLUDED.comment, created_at = CURRENT_TIMESTAMP
                ");
                $ins->execute([
                    ':aid' => $id,
                    ':uid' => $_SESSION['user']['id'],
                    ':rating' => $rating,
                    ':comment' => $comment,
                ]);
                flash('Your review has been saved in PostgreSQL!', 'success');
            } catch (PDOException $e) {
                flash('Could not save review right now.', 'error');
            }
        }
        header('Location: academy.php?id=' . $id . '#reviewsSection');
        exit;
    }

    if ($action === 'send_inquiry') {
        $message = trim($_POST['message'] ?? '');
        $senderName = logged_in() ? $_SESSION['user']['name'] : trim($_POST['sender_name'] ?? 'Guest Student');
        $senderEmail = logged_in() ? $_SESSION['user']['email'] : trim($_POST['sender_email'] ?? '');
        $userId = logged_in() ? (int)$_SESSION['user']['id'] : null;

        if ($message === '') {
            flash('Please write your inquiry message before sending.', 'error');
        } else {
            try {
                $ins = $pdo->prepare("
                    INSERT INTO inquiries (academy_id, user_id, sender_name, sender_email, message)
                    VALUES (:aid, :uid, :name, :email, :msg)
                ");
                $ins->execute([
                    ':aid' => $id,
                    ':uid' => $userId,
                    ':name' => $senderName !== '' ? $senderName : 'Student',
                    ':email' => $senderEmail !== '' ? $senderEmail : null,
                    ':msg' => $message,
                ]);
                flash('Your inquiry has been sent to the academy!', 'success');
            } catch (PDOException $e) {
                flash('Could not send inquiry right now.', 'error');
            }
        }
        header('Location: academy.php?id=' . $id . '#inquirySection');
        exit;
    }

    if ($action === 'add_course' || $action === 'update_course' || $action === 'delete_course') {
        if (!$canManageCourses) {
            flash('Only the academy owner can manage courses.', 'error');
            header('Location: academy.php?id=' . $id . '#coursesSection');
            exit;
        }

        if ($action === 'add_course') {
            $cName = trim($_POST['course_name'] ?? '');
            $cDesc = trim($_POST['course_description'] ?? '');
            $cDuration = trim($_POST['duration'] ?? '');
            $cFeeRaw = trim($_POST['fee'] ?? '');
            $cFee = ($cFeeRaw !== '' && is_numeric($cFeeRaw) && (float)$cFeeRaw >= 0) ? (float)$cFeeRaw : null;

            if ($cName === '') {
                flash('Course name is required.', 'error');
            } else {
                try {
                    $insCourse = $pdo->prepare("
                        INSERT INTO courses (academy_id, name, description, duration, fee)
                        VALUES (:aid, :name, :desc, :dur, :fee)
                    ");
                    $insCourse->execute([
                        ':aid'  => $id,
                        ':name' => $cName,
                        ':desc' => $cDesc !== '' ? $cDesc : null,
                        ':dur'  => $cDuration !== '' ? $cDuration : null,
                        ':fee'  => $cFee,
                    ]);
                    flash('Course added successfully!', 'success');
                } catch (PDOException $e) {
                    flash('Could not add course right now.', 'error');
                }
            }
            header('Location: academy.php?id=' . $id . '#coursesSection');
            exit;
        }

        if ($action === 'update_course') {
            $courseId = (int)($_POST['course_id'] ?? 0);
            $cName = trim($_POST['course_name'] ?? '');
            $cDesc = trim($_POST['course_description'] ?? '');
            $cDuration = trim($_POST['duration'] ?? '');
            $cFeeRaw = trim($_POST['fee'] ?? '');
            $cFee = ($cFeeRaw !== '' && is_numeric($cFeeRaw) && (float)$cFeeRaw >= 0) ? (float)$cFeeRaw : null;

            if ($courseId <= 0 || $cName === '') {
                flash('Course name is required.', 'error');
                header('Location: academy.php?id=' . $id . '&edit_course=' . $courseId . '#coursesSection');
                exit;
            }

            try {
                $updCourse = $pdo->prepare("
                    UPDATE courses
                    SET name = :name,
                        description = :desc,
                        duration = :dur,
                        fee = :fee
                    WHERE id = :cid AND academy_id = :aid
                ");
                $updCourse->execute([
                    ':name' => $cName,
                    ':desc' => $cDesc !== '' ? $cDesc : null,
                    ':dur'  => $cDuration !== '' ? $cDuration : null,
                    ':fee'  => $cFee,
                    ':cid'  => $courseId,
                    ':aid'  => $id,
                ]);
                flash('Course updated successfully!', 'success');
            } catch (PDOException $e) {
                flash('Could not update course right now.', 'error');
            }
            header('Location: academy.php?id=' . $id . '#coursesSection');
            exit;
        }

        if ($action === 'delete_course') {
            $courseId = (int)($_POST['course_id'] ?? 0);
            if ($courseId > 0) {
                try {
                    $delCourse = $pdo->prepare("DELETE FROM courses WHERE id = :cid AND academy_id = :aid");
                    $delCourse->execute([':cid' => $courseId, ':aid' => $id]);
                    flash('Course removed.', 'success');
                } catch (PDOException $e) {
                    flash('Could not remove course right now.', 'error');
                }
            }
            header('Location: academy.php?id=' . $id . '#coursesSection');
            exit;
        }
    }

    if ($action === 'add_teacher' || $action === 'update_teacher' || $action === 'delete_teacher') {
        if (!$canManageTeachers) {
            flash('Only the academy owner can manage teachers.', 'error');
            header('Location: academy.php?id=' . $id . '#teachersSection');
            exit;
        }

        if ($action === 'add_teacher') {
            $name = trim($_POST['name'] ?? '');
            $subject = trim($_POST['subject'] ?? '');
            $qualification = trim($_POST['qualification'] ?? '');
            $experienceYears = max(0, (int)($_POST['experience_years'] ?? 0));

            if ($name === '' || $subject === '') {
                flash('Teacher name and subject are required.', 'error');
            } else {
                $upload = et_upload_teacher_photo($_FILES['photo'] ?? [], $id);
                if (!$upload['ok']) {
                    flash($upload['error'], 'error');
                    header('Location: academy.php?id=' . $id . '#teachersSection');
                    exit;
                }

                try {
                    $ins = $pdo->prepare("
                        INSERT INTO teachers (academy_id, name, subject, qualification, experience_years, photo_path)
                        VALUES (:aid, :name, :subject, :qual, :exp, :photo)
                    ");
                    $ins->execute([
                        ':aid'     => $id,
                        ':name'    => $name,
                        ':subject' => $subject,
                        ':qual'    => $qualification !== '' ? $qualification : null,
                        ':exp'     => $experienceYears,
                        ':photo'   => $upload['path'],
                    ]);
                    flash('Teacher added successfully!', 'success');
                } catch (PDOException $e) {
                    et_remove_teacher_photo($upload['path']);
                    flash('Could not add teacher right now.', 'error');
                }
            }
            header('Location: academy.php?id=' . $id . '#teachersSection');
            exit;
        }

        if ($action === 'update_teacher') {
            $teacherId = (int)($_POST['teacher_id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $subject = trim($_POST['subject'] ?? '');
            $qualification = trim($_POST['qualification'] ?? '');
            $experienceYears = max(0, (int)($_POST['experience_years'] ?? 0));
            $removePhoto = !empty($_POST['remove_photo']);

            $exStmt = $pdo->prepare("SELECT id, photo_path FROM teachers WHERE id = :tid AND academy_id = :aid");
            $exStmt->execute([':tid' => $teacherId, ':aid' => $id]);
            $existing = $exStmt->fetch();

            if (!$existing) {
                flash('Teacher record not found.', 'error');
                header('Location: academy.php?id=' . $id . '#teachersSection');
                exit;
            }

            if ($name === '' || $subject === '') {
                flash('Teacher name and subject are required.', 'error');
                header('Location: academy.php?id=' . $id . '&edit_teacher=' . $teacherId . '#teachersSection');
                exit;
            }

            $finalPhoto = $existing['photo_path'];
            $newUploadedPhoto = null;

            if (!empty($_FILES['photo']['name']) && (int)$_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
                $upload = et_upload_teacher_photo($_FILES['photo'], $id);
                if (!$upload['ok']) {
                    flash($upload['error'], 'error');
                    header('Location: academy.php?id=' . $id . '&edit_teacher=' . $teacherId . '#teachersSection');
                    exit;
                }
                $newUploadedPhoto = $upload['path'];
                $finalPhoto = $newUploadedPhoto;
            } elseif ($removePhoto) {
                $finalPhoto = null;
            }

            try {
                $upd = $pdo->prepare("
                    UPDATE teachers
                    SET name = :name,
                        subject = :subject,
                        qualification = :qual,
                        experience_years = :exp,
                        photo_path = :photo
                    WHERE id = :tid AND academy_id = :aid
                ");
                $upd->execute([
                    ':name'    => $name,
                    ':subject' => $subject,
                    ':qual'    => $qualification !== '' ? $qualification : null,
                    ':exp'     => $experienceYears,
                    ':photo'   => $finalPhoto,
                    ':tid'     => $teacherId,
                    ':aid'     => $id,
                ]);

                if ($newUploadedPhoto !== null && !empty($existing['photo_path'])) {
                    et_remove_teacher_photo($existing['photo_path']);
                } elseif ($removePhoto && !empty($existing['photo_path'])) {
                    et_remove_teacher_photo($existing['photo_path']);
                }

                flash('Teacher updated successfully!', 'success');
            } catch (PDOException $e) {
                if ($newUploadedPhoto !== null) {
                    et_remove_teacher_photo($newUploadedPhoto);
                }
                flash('Could not update teacher right now.', 'error');
            }
            header('Location: academy.php?id=' . $id . '#teachersSection');
            exit;
        }

        if ($action === 'delete_teacher') {
            $teacherId = (int)($_POST['teacher_id'] ?? 0);
            if ($teacherId > 0) {
                try {
                    $rowStmt = $pdo->prepare("SELECT photo_path FROM teachers WHERE id = :tid AND academy_id = :aid");
                    $rowStmt->execute([':tid' => $teacherId, ':aid' => $id]);
                    $row = $rowStmt->fetch();

                    if ($row) {
                        $del = $pdo->prepare("DELETE FROM teachers WHERE id = :tid AND academy_id = :aid");
                        $del->execute([':tid' => $teacherId, ':aid' => $id]);
                        et_remove_teacher_photo($row['photo_path'] ?? null);
                        flash('Teacher removed.', 'success');
                    }
                } catch (PDOException $e) {
                    flash('Could not remove teacher right now.', 'error');
                }
            }
            header('Location: academy.php?id=' . $id . '#teachersSection');
            exit;
        }
    }
}

$stmt->execute([':id' => $id]);
$academy = $stmt->fetch();

$cStmt = $pdo->prepare("SELECT * FROM courses WHERE academy_id = :id ORDER BY name ASC");
$cStmt->execute([':id' => $id]);
$courses = $cStmt->fetchAll();

$editingCourse = null;
$editCourseId = $canManageCourses ? (int)($_GET['edit_course'] ?? 0) : 0;
if ($editCourseId > 0) {
    foreach ($courses as $cItem) {
        if ((int)$cItem['id'] === $editCourseId) {
            $editingCourse = $cItem;
            break;
        }
    }
}

$teacherStmt = $pdo->prepare("
    SELECT id, name, subject, qualification, experience_years, photo_path
    FROM teachers
    WHERE academy_id = :id
    ORDER BY id ASC
");
$teacherStmt->execute([':id' => $id]);
$teachers = $teacherStmt->fetchAll();

$editingTeacher = null;
$editTeacherId = $canManageTeachers ? (int)($_GET['edit_teacher'] ?? 0) : 0;
if ($editTeacherId > 0) {
    foreach ($teachers as $tItem) {
        if ((int)$tItem['id'] === $editTeacherId) {
            $editingTeacher = $tItem;
            break;
        }
    }
}

$rStmt = $pdo->prepare("
    SELECT r.*, u.name AS reviewer_name
    FROM reviews r
    JOIN users u ON u.id = r.user_id
    WHERE r.academy_id = :id
    ORDER BY r.created_at DESC
");
$rStmt->execute([':id' => $id]);
$reviews = $rStmt->fetchAll();

$page_title = $academy['name'];
$base = '';
require_once 'includes/header.php';
?>

<div class="mb-3">
    <a href="index.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back to Academies</a>
</div>

<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-4 p-md-5">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <?= status_badge($academy['status']) ?>
            <div class="text-warning fw-semibold">
                <i class="bi bi-star-fill"></i> <?= h(number_format((float)$academy['avg_rating'], 1)) ?> / 5.0
                <span class="text-muted small fw-normal">(<?= (int)$academy['total_reviews'] ?> reviews)</span>
            </div>
        </div>

        <h1 class="h2 fw-bold mb-2"><?= h($academy['name']) ?></h1>
        <p class="text-muted mb-3">
            <i class="bi bi-geo-alt-fill me-1"></i><?= h($academy['district_name']) ?> · <?= h($academy['address']) ?>
        </p>

        <p class="lead fs-6 text-secondary"><?= nl2br(h($academy['description'])) ?></p>

        <div class="row g-3 mt-3 pt-3 border-top small">
            <?php if (!empty($academy['phone'])): ?>
                <div class="col-sm-6 col-md-4">
                    <i class="bi bi-telephone-fill text-success me-1"></i>
                    <strong>Phone:</strong> <?= h($academy['phone']) ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($academy['email'])): ?>
                <div class="col-sm-6 col-md-4">
                    <i class="bi bi-envelope-fill text-primary me-1"></i>
                    <strong>Email:</strong> <?= h($academy['email']) ?>
                </div>
            <?php endif; ?>
            <div class="col-sm-6 col-md-4">
                <i class="bi bi-person-badge text-info me-1"></i>
                <strong>Owner:</strong> <?= h($academy['owner_name']) ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div id="coursesSection" class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h5 fw-bold mb-0"><i class="bi bi-journal-bookmark-fill text-primary me-2"></i>Courses Offered</h2>
                    <span class="badge bg-primary"><?= count($courses) ?></span>
                </div>

                <?php if (!$courses): ?>
                    <p class="text-muted mb-0">Course details have not been added yet.</p>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($courses as $course): ?>
                            <div class="list-group-item px-0 py-3">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div>
                                        <h6 class="fw-bold mb-1"><?= h($course['name']) ?></h6>
                                        <?php if (!empty($course['description'])): ?>
                                            <p class="text-muted small mb-1"><?= h($course['description']) ?></p>
                                        <?php endif; ?>
                                        <span class="badge bg-light text-dark border">
                                            <i class="bi bi-clock me-1"></i><?= h($course['duration'] ?: 'Duration not specified') ?>
                                        </span>
                                    </div>

                                    <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                        <?php if ($course['fee'] !== null): ?>
                                            <span class="badge bg-primary-subtle text-primary-emphasis px-3 py-2 fs-6">
                                                Rs. <?= number_format((float)$course['fee'], 0) ?>
                                            </span>
                                        <?php endif; ?>

                                        <?php if ($canManageCourses): ?>
                                            <a href="academy.php?id=<?= $id ?>&edit_course=<?= (int)$course['id'] ?>#coursesSection"
                                               class="btn btn-sm btn-outline-primary" title="Edit Course">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <form method="post" onsubmit="return confirm('Remove this course?');" class="m-0">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete_course">
                                                <input type="hidden" name="course_id" value="<?= (int)$course['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Course">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($canManageCourses): ?>
                    <hr class="my-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h3 class="h6 fw-bold mb-0">
                            <?= $editingCourse ? 'Update Course' : 'Add Course (Academy Owner)' ?>
                        </h3>
                        <?php if ($editingCourse): ?>
                            <a href="academy.php?id=<?= $id ?>#coursesSection" class="btn btn-sm btn-outline-secondary">Cancel Edit</a>
                        <?php endif; ?>
                    </div>

                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="<?= $editingCourse ? 'update_course' : 'add_course' ?>">
                        <?php if ($editingCourse): ?>
                            <input type="hidden" name="course_id" value="<?= (int)$editingCourse['id'] ?>">
                        <?php endif; ?>

                        <div class="row g-2 mb-2">
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold">Course Name *</label>
                                <input type="text" name="course_name" class="form-control form-control-sm"
                                       value="<?= h($editingCourse['name'] ?? '') ?>"
                                       placeholder="e.g. FSC Pre-Engineering" required>
                            </div>
                            <div class="col-sm-3">
                                <label class="form-label small fw-semibold">Duration</label>
                                <input type="text" name="duration" class="form-control form-control-sm"
                                       value="<?= h($editingCourse['duration'] ?? '') ?>"
                                       placeholder="e.g. 6 Months">
                            </div>
                            <div class="col-sm-3">
                                <label class="form-label small fw-semibold">Fee (Rs.)</label>
                                <input type="number" step="1" min="0" name="fee" class="form-control form-control-sm"
                                       value="<?= h($editingCourse['fee'] ?? '') ?>"
                                       placeholder="Optional">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Description (Optional)</label>
                            <input type="text" name="course_description" class="form-control form-control-sm"
                                   value="<?= h($editingCourse['description'] ?? '') ?>"
                                   placeholder="Short course overview...">
                        </div>

                        <button type="submit" class="btn btn-sm btn-et-accent">
                            <?= $editingCourse ? 'Save Course Changes' : 'Add Course' ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div id="teachersSection" class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h5 fw-bold mb-0"><i class="bi bi-person-workspace text-info me-2"></i>Teachers & Faculty</h2>
                    <span class="badge bg-secondary"><?= count($teachers) ?></span>
                </div>

                <?php if (empty($teachers)): ?>
                    <p class="text-muted mb-0">No teacher information added for this academy yet.</p>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($teachers as $teacher): ?>
                            <div class="col-md-6">
                                <div class="border rounded-3 p-3 h-100 d-flex justify-content-between align-items-start gap-2">
                                    <div class="d-flex gap-3 align-items-start min-w-0">
                                        <?php if (!empty($teacher['photo_path'])): ?>
                                            <img src="<?= h($teacher['photo_path']) ?>"
                                                 alt="<?= h($teacher['name']) ?>"
                                                 class="rounded-circle object-fit-cover flex-shrink-0 border"
                                                 style="width: 52px; height: 52px;">
                                        <?php else: ?>
                                            <div class="rounded-circle bg-light border d-flex align-items-center justify-content-center flex-shrink-0 text-secondary"
                                                 style="width: 52px; height: 52px;">
                                                <i class="bi bi-person-fill fs-5"></i>
                                            </div>
                                        <?php endif; ?>

                                        <div class="min-w-0">
                                            <div class="fw-bold"><?= h($teacher['name']) ?></div>
                                            <div class="small text-primary fw-semibold"><?= h($teacher['subject']) ?></div>
                                            <?php if (!empty($teacher['qualification'])): ?>
                                                <div class="small text-muted mt-1"><?= h($teacher['qualification']) ?></div>
                                            <?php endif; ?>
                                            <div class="small text-muted mt-1">
                                                Experience: <?= (int)$teacher['experience_years'] ?> <?= ((int)$teacher['experience_years'] === 1) ? 'year' : 'years' ?>
                                            </div>
                                        </div>
                                    </div>

                                    <?php if ($canManageTeachers): ?>
                                        <div class="d-flex flex-column gap-1 flex-shrink-0">
                                            <a href="academy.php?id=<?= $id ?>&edit_teacher=<?= (int)$teacher['id'] ?>#teachersSection"
                                               class="btn btn-sm btn-outline-primary"
                                               title="Edit Teacher">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <form method="post" onsubmit="return confirm('Remove this teacher?');" class="m-0">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete_teacher">
                                                <input type="hidden" name="teacher_id" value="<?= (int)$teacher['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Teacher">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($canManageTeachers): ?>
                    <hr class="my-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h3 class="h6 fw-bold mb-0">
                            <?= $editingTeacher ? 'Update Teacher' : 'Add Teacher (Academy Owner)' ?>
                        </h3>
                        <?php if ($editingTeacher): ?>
                            <a href="academy.php?id=<?= $id ?>#teachersSection" class="btn btn-sm btn-outline-secondary">Cancel Edit</a>
                        <?php endif; ?>
                    </div>

                    <form method="post" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="<?= $editingTeacher ? 'update_teacher' : 'add_teacher' ?>">
                        <?php if ($editingTeacher): ?>
                            <input type="hidden" name="teacher_id" value="<?= (int)$editingTeacher['id'] ?>">
                        <?php endif; ?>

                        <div class="row g-2 mb-2">
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold">Teacher Name *</label>
                                <input type="text" name="name" class="form-control form-control-sm"
                                       value="<?= h($editingTeacher['name'] ?? '') ?>"
                                       placeholder="e.g. Sir Kamran Khan" required>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold">Subject *</label>
                                <input type="text" name="subject" class="form-control form-control-sm"
                                       value="<?= h($editingTeacher['subject'] ?? '') ?>"
                                       placeholder="e.g. Mathematics" required>
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-sm-8">
                                <label class="form-label small fw-semibold">Qualification</label>
                                <input type="text" name="qualification" class="form-control form-control-sm"
                                       value="<?= h($editingTeacher['qualification'] ?? '') ?>"
                                       placeholder="e.g. M.Sc Mathematics (optional)">
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label small fw-semibold">Experience (Yrs)</label>
                                <input type="number" name="experience_years" class="form-control form-control-sm"
                                       min="0" max="60" value="<?= (int)($editingTeacher['experience_years'] ?? 1) ?>">
                            </div>
                        </div>

                        <?php if ($editingTeacher && !empty($editingTeacher['photo_path'])): ?>
                            <div class="mb-2 p-2 border rounded-3 d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center gap-2">
                                    <img src="<?= h($editingTeacher['photo_path']) ?>" alt=""
                                         class="rounded-circle object-fit-cover border" style="width: 36px; height: 36px;">
                                    <span class="small text-muted">Current photo</span>
                                </div>
                                <div class="form-check m-0">
                                    <input class="form-check-input" type="checkbox" name="remove_photo" value="1" id="remTeacherPhoto">
                                    <label class="form-check-label small" for="remTeacherPhoto">Remove</label>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Photo (Optional)</label>
                            <input type="file" name="photo" class="form-control form-control-sm"
                                   accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                        </div>

                        <button type="submit" class="btn btn-sm btn-et-accent">
                            <?= $editingTeacher ? 'Save Teacher Changes' : 'Add Teacher' ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div id="reviewsSection" class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4">
                <h2 class="h5 fw-bold mb-3"><i class="bi bi-chat-square-quote-fill text-warning me-2"></i>Student Reviews</h2>
                <?php if (!$reviews): ?>
                    <p class="text-muted">No reviews submitted yet. Be the first to share feedback!</p>
                <?php else: ?>
                    <?php foreach ($reviews as $rev): ?>
                        <div class="border-bottom pb-3 mb-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <strong class="small"><?= h($rev['reviewer_name']) ?></strong>
                                <span class="text-warning small">
                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                        <i class="bi <?= $i <= (int)$rev['rating'] ? 'bi-star-fill' : 'bi-star' ?>"></i>
                                    <?php endfor; ?>
                                </span>
                            </div>
                            <p class="text-secondary small mt-1 mb-0"><?= nl2br(h($rev['comment'])) ?></p>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <form method="post" class="mt-3">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_review">
                    <h6 class="fw-bold">Write or Update Your Review</h6>
                    <div class="row g-2 mb-2">
                        <div class="col-sm-4">
                            <label class="form-label small">Rating (1-5)</label>
                            <select name="rating" class="form-select form-select-sm" required>
                                <option value="5">5 - Excellent</option>
                                <option value="4">4 - Very Good</option>
                                <option value="3">3 - Good</option>
                                <option value="2">2 - Fair</option>
                                <option value="1">1 - Poor</option>
                            </select>
                        </div>
                        <div class="col-sm-8">
                            <label class="form-label small">Comment</label>
                            <input type="text" name="comment" class="form-control form-control-sm" placeholder="Share your experience..." required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-sm btn-et-accent">Submit Review</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5" id="inquirySection">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4">
                <h2 class="h5 fw-bold mb-2"><i class="bi bi-envelope-paper-fill text-success me-2"></i>Ask About Admissions</h2>
                <p class="text-muted small mb-3">Send a direct question about fees, batch timings, or eligibility.</p>

                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="send_inquiry">
                    <?php if (!logged_in()): ?>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Your Name</label>
                            <input type="text" name="sender_name" class="form-control" placeholder="Enter your name" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Your Email</label>
                            <input type="email" name="sender_email" class="form-control" placeholder="student@example.com">
                        </div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Message</label>
                        <textarea name="message" rows="4" class="form-control" placeholder="Ask about batch dates, fee structure, or scholarships..." required></textarea>
                    </div>
                    <button type="submit" class="btn btn-et-accent w-100">
                        <i class="bi bi-send me-1"></i>Send Inquiry
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>