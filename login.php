<?php
require_once 'config/database.php';
require_once 'includes/functions.php';
$pdo->exec("UPDATE users SET role = 'admin' WHERE LOWER(TRIM(email)) = 'admin@edutrust.com'");

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid form token. Please refresh and try again.';
    } else {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        $stmt = $pdo->prepare("SELECT id, name, email, password, role FROM users WHERE LOWER(email) = :email LIMIT 1");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            unset($user['password']);
            session_regenerate_id(true);
            $_SESSION['user'] = $user;
            flash('Welcome back, ' . $user['name'] . '!', 'success');

            if ($user['role'] === 'admin') {
                header('Location: admin/index.php');
            } elseif ($user['role'] === 'owner') {
                header('Location: owner/index.php');
            } else {
                header('Location: index.php');
            }
            exit;
        } else {
            $error = 'Incorrect email or password.';
        }
    }
}

$page_title = 'Login';
$base = '';
require_once 'includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4 p-md-5">
                <h2 class="h4 fw-bold mb-1">Login to EduTrust</h2>
                <p class="text-muted small mb-4">Sign in to manage academies, verify listings, or post reviews.</p>

                <?php if ($error): ?>
                    <div class="alert alert-danger small"><?= h($error) ?></div>
                <?php endif; ?>

                <form method="post">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Address</label>
                        <input type="email" name="email" class="form-control" required autofocus>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Password</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-et-accent w-100 py-2">
                        <i class="bi bi-box-arrow-in-right me-1"></i>Login
                    </button>
                </form>

                <hr class="my-4">
              
                <p class="small mt-3 mb-0">New here? <a href="register.php" class="fw-semibold">Create an account</a>.</p>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>
