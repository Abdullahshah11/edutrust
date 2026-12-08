<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid form token. Please refresh and try again.';
    } else {
        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $pass = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? 'student';

        if (!in_array($role, ['owner', 'student'], true)) {
            $role = 'student';
        }

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please provide a valid name and email address.';
        } elseif (strlen($pass) < 6) {
            $error = 'Password must be at least 6 characters long.';
        } else {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO users (name, email, password, role)
                    VALUES (:name, :email, :password, :role)
                ");
                $stmt->execute([
                    ':name' => $name,
                    ':email' => $email,
                    ':password' => password_hash($pass, PASSWORD_DEFAULT),
                    ':role' => $role,
                ]);
                flash('Account created successfully. Please log in.', 'success');
                header('Location: login.php');
                exit;
            } catch (PDOException $e) {
                if ($e->getCode() === '23505') {
                    $error = 'This email address is already registered.';
                } else {
                    $error = 'Could not create account right now.';
                }
            }
        }
    }
}

$page_title = 'Register';
$base = '';
require_once 'includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-7 col-lg-6">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4 p-md-5">
                <h2 class="h4 fw-bold mb-1">Create an Account</h2>
                <p class="text-muted small mb-4">Join EduTrust as a student or register as an academy owner.</p>

                <?php if ($error): ?>
                    <div class="alert alert-danger small"><?= h($error) ?></div>
                <?php endif; ?>

                <form method="post">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Full Name</label>
                        <input type="text" name="name" class="form-control" maxlength="120" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Address</label>
                        <input type="email" name="email" class="form-control" maxlength="160" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Password (minimum 6 characters)</label>
                        <input type="password" name="password" class="form-control" minlength="6" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-semibold">Account Type</label>
                        <select name="role" class="form-select">
                            <option value="student">Student / Public User</option>
                            <option value="owner">Academy Owner</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-et-accent w-100 py-2">
                        <i class="bi bi-person-check me-1"></i>Create Account
                    </button>
                </form>
                <p class="small mt-3 mb-0 text-muted">Already registered? <a href="login.php">Login here</a>.</p>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>
