<?php
require_once 'config/database.php';
$page_title = 'Find Academies';
$base = '';

$q = trim($_GET['q'] ?? '');
$district = (int)($_GET['district'] ?? 0);

$sql = "SELECT * FROM vw_academy_overview WHERE status = 'verified'";
$params = [];

if ($q !== '') {
    $sql .= " AND (
        name ILIKE :q 
        OR description ILIKE :q 
        OR address ILIKE :q 
        OR district_name ILIKE :q
        OR id IN (SELECT academy_id FROM courses WHERE name ILIKE :q)
        OR id IN (SELECT academy_id FROM teachers WHERE name ILIKE :q OR subject ILIKE :q)
    )";
    $params[':q'] = '%' . $q . '%';
}
if ($district > 0) {
    $sql .= " AND district_id = :district";
    $params[':district'] = $district;
}
$sql .= " ORDER BY verified_at DESC NULLS LAST, created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$academies = $stmt->fetchAll();

$districts = $pdo->query("SELECT id, name FROM districts ORDER BY name ASC")->fetchAll();

require_once 'includes/header.php';
?>

<section class="et-hero mb-4">
    <div class="row align-items-center g-4">
        <div class="col-lg-8">
            <span class="badge rounded-pill bg-teal-soft text-teal-emphasis bg-white border px-3 py-2 mb-3">
                <i class="bi bi-check2-circle text-success me-1"></i>Trusted Academic Verification Directory
            </span>
            <h1 class="display-6 fw-bold text-dark mb-2">Find a learning academy you can trust.</h1>
            <p class="text-secondary fs-6 mb-4">
                Explore verified coaching centers, tuition academies, and technical institutes with real-time PostgreSQL search, course details, and student reviews.
            </p>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-et-accent px-4 py-2" href="register.php">
                    <i class="bi bi-building-add me-1"></i>Register Your Academy
                </a>
                <a class="btn btn-outline-dark px-4 py-2" href="#searchSection">
                    <i class="bi bi-search me-1"></i>Browse Verified Centers
                </a>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="row g-3">
                <div class="col-6">
                    <div class="et-stat-card text-center">
                        <div class="text-success fw-bold fs-3" id="statVerifiedAcademies">--</div>
                        <div class="small text-muted">Verified Academies</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="et-stat-card text-center">
                        <div class="text-primary fw-bold fs-3" id="statTotalCourses">--</div>
                        <div class="small text-muted">Listed Courses</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="et-stat-card text-center">
                        <div class="text-warning fw-bold fs-3" id="statTotalReviews">--</div>
                        <div class="small text-muted">Student Reviews</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="et-stat-card text-center">
                        <div class="text-secondary fw-bold fs-3" id="statPendingAcademies">--</div>
                        <div class="small text-muted">In Review Queue</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section id="searchSection" class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-4">
        <form id="liveSearchForm" method="get" action="index.php" class="row g-3 align-items-end">
            <div class="col-md-6">
                <label for="liveSearchInput" class="form-label fw-semibold">Search Academy or Course (Live AJAX)</label>
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" id="liveSearchInput" name="q" value="<?= h($q) ?>" class="form-control" placeholder="Type academy name, city, course, or teacher...">
                </div>
            </div>
            <div class="col-md-4">
                <label for="liveDistrictSelect" class="form-label fw-semibold">District</label>
                <select id="liveDistrictSelect" name="district" class="form-select">
                    <option value="0">All Districts</option>
                    <?php foreach ($districts as $d): ?>
                        <option value="<?= (int)$d['id'] ?>" <?= $district === (int)$d['id'] ? 'selected' : '' ?>>
                            <?= h($d['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-et-accent flex-grow-1">Search</button>
                <button type="button" id="resetFiltersBtn" class="btn btn-outline-secondary" title="Reset filters">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </button>
            </div>
        </form>
        <div class="d-flex justify-content-between align-items-center mt-3 small text-muted">
            <span id="resultCounter"><?= count($academies) ?> verified academy(ies) matched</span>
            <span id="searchStatusBadge" class="d-none text-primary">
                <span class="spinner-border spinner-border-sm me-1" role="status"></span>Updating results...
            </span>
        </div>
    </div>
</section>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="h4 fw-bold mb-0">Verified Academies</h2>
    <span class="badge bg-light text-dark border"><i class="bi bi-lightning-charge-fill text-warning me-1"></i>Real-Time Sync Active</span>
</div>

<div id="academiesGrid" class="row g-4">
    <?php if (!$academies): ?>
        <div class="col-12">
            <div class="alert alert-light border text-center py-5 rounded-4">
                <i class="bi bi-building-x fs-2 text-muted d-block mb-2"></i>
                <h5 class="mb-1">No verified academies found</h5>
                <p class="text-muted small mb-0">Try another search keyword or district.</p>
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($academies as $a): ?>
            <div class="col-md-6 col-lg-4">
                <article class="card et-academy-card h-100 shadow-sm">
                    <div class="card-body d-flex flex-column p-4">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <?= status_badge($a['status']) ?>
                            <span class="small text-warning fw-semibold">
                                <i class="bi bi-star-fill"></i> <?= h(number_format((float)$a['avg_rating'], 1)) ?>
                                <span class="text-muted fw-normal">(<?= (int)$a['total_reviews'] ?>)</span>
                            </span>
                        </div>
                        <h5 class="card-title fw-bold mt-1 mb-1"><?= h($a['name']) ?></h5>
                        <p class="text-muted small mb-3">
                            <i class="bi bi-geo-alt-fill me-1"></i><?= h($a['district_name']) ?> · <?= h($a['address']) ?>
                        </p>
                        <p class="card-text text-secondary small flex-grow-1">
                            <?= h(mb_strimwidth((string)$a['description'], 0, 145, '…', 'UTF-8')) ?>
                        </p>
                        <div class="d-flex align-items-center justify-content-between border-top pt-3 mt-3">
                            <span class="small text-muted">
                                <i class="bi bi-book me-1"></i><?= (int)$a['total_courses'] ?> Course(s)
                            </span>
                            <a href="academy.php?id=<?= (int)$a['id'] ?>" class="btn btn-sm btn-et-accent">
                                View Details <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        </div>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php require_once 'includes/footer.php'; ?>