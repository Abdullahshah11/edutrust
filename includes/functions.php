<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function verify_csrf(?string $token): bool {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function logged_in(): bool {
    return !empty($_SESSION['user']);
}

function require_login(string $redirect = '../login.php'): void {
    if (!logged_in()) {
        header('Location: ' . $redirect);
        exit;
    }
}

function is_admin(): bool {
    return logged_in() && ($_SESSION['user']['role'] ?? '') === 'admin';
}

function is_owner(): bool {
    return logged_in() && ($_SESSION['user']['role'] ?? '') === 'owner';
}

function is_student(): bool {
    return logged_in() && ($_SESSION['user']['role'] ?? '') === 'student';
}

function flash(string $message, string $type = 'success'): void {
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function show_flash(): void {
    if (!empty($_SESSION['flash'])) {
        $msg = $_SESSION['flash']['message'];
        $type = $_SESSION['flash']['type'] ?? 'success';
        $alertClass = match ($type) {
            'error' => 'alert-danger',
            'warning' => 'alert-warning',
            'info' => 'alert-info',
            default => 'alert-success',
        };
        echo '<div class="alert ' . h($alertClass) . ' alert-dismissible fade show shadow-sm border-0 rounded-3 mb-4" role="alert">'
            . '<i class="bi bi-info-circle-fill me-2"></i>' . h($msg)
            . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>'
            . '</div>';
        unset($_SESSION['flash']);
    }
}

function status_badge(string $status): string {
    return match ($status) {
        'verified' => '<span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle px-3 py-2"><i class="bi bi-patch-check-fill me-1"></i>Verified</span>',
        'rejected' => '<span class="badge rounded-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle px-3 py-2"><i class="bi bi-x-circle-fill me-1"></i>Rejected</span>',
        default => '<span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2"><i class="bi bi-hourglass-split me-1"></i>Pending</span>',
    };
}
