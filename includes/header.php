<?php
require_once __DIR__ . '/functions.php';
$base = $base ?? '';
$page_title = $page_title ?? 'EduTrust';
$current_script = basename($_SERVER['PHP_SELF'] ?? '');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($page_title) ?> | EduTrust</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= h($base) ?>assets/style.css">
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
</head>
<body class="bg-light text-dark d-flex flex-column min-vh-100" data-base="<?= h($base) ?>">

<nav class="navbar navbar-expand-lg navbar-dark et-navbar sticky-top shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= h($base) ?>index.php">
            <span class="et-logo-badge"><i class="bi bi-shield-check"></i></span>
            <span>EduTrust</span>
            <span class="badge bg-teal-soft text-white fw-normal small d-none d-sm-inline">PostgreSQL Edition</span>
        </a>

        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#edutrustNav" aria-controls="edutrustNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="edutrustNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 gap-lg-1">
                <li class="nav-item">
                    <a class="nav-link <?= $current_script === 'index.php' && $base === '' ? 'active fw-semibold' : '' ?>" href="<?= h($base) ?>index.php">
                        <i class="bi bi-search me-1"></i>Find Academies
                    </a>
                </li>
                <?php if (logged_in() && is_owner()): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= strpos($_SERVER['PHP_SELF'], '/owner/') !== false ? 'active fw-semibold' : '' ?>" href="<?= h($base) ?>owner/index.php">
                            <i class="bi bi-building-gear me-1"></i>Owner Panel
                        </a>
                    </li>
                <?php endif; ?>
                <?php if (logged_in() && is_admin()): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= strpos($_SERVER['PHP_SELF'], '/admin/') !== false ? 'active fw-semibold' : '' ?>" href="<?= h($base) ?>admin/index.php">
                            <i class="bi bi-shield-lock me-1"></i>Admin Panel
                        </a>
                    </li>
                <?php endif; ?>
                <?php if (logged_in()): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $current_script === 'inquiries.php' ? 'active fw-semibold' : '' ?>" href="<?= h($base) ?>inquiries.php">
                            <i class="bi bi-inbox me-1"></i>Inquiries
                        </a>
                    </li>
                <?php endif; ?>
            </ul>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <button type="button" class="btn btn-sm btn-outline-light position-relative" id="livePulseBtn" title="Real-time status & sync">
                    <span class="et-live-dot me-1"></span>
                    <span>Live</span>
                    <span class="badge rounded-pill bg-info text-dark ms-1" id="liveVerifiedCount">--</span>
                </button>

                <?php if (logged_in()): ?>
                    <span class="text-light small px-2">
                        <i class="bi bi-person-circle me-1"></i><?= h($_SESSION['user']['name']) ?>
                        <span class="badge bg-secondary ms-1 text-uppercase"><?= h($_SESSION['user']['role']) ?></span>
                    </span>
                    <a class="btn btn-sm btn-outline-light" href="<?= h($base) ?>logout.php">
                        <i class="bi bi-box-arrow-right me-1"></i>Logout
                    </a>
                <?php else: ?>
                    <a class="btn btn-sm btn-outline-light" href="<?= h($base) ?>login.php">
                        <i class="bi bi-box-arrow-in-right me-1"></i>Login
                    </a>
                    <a class="btn btn-sm btn-et-accent" href="<?= h($base) ?>register.php">
                        <i class="bi bi-person-plus me-1"></i>Register
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<div class="toast-container position-fixed bottom-0 end-0 p-3" id="etToastContainer" style="z-index: 1090;"></div>

<main class="container py-4 flex-grow-1">
    <?php show_flash(); ?>