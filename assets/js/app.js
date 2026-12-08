(function ($) {
    'use strict';

    const basePath = $('body').data('base') || '';
    let lastKnownVerifiedCount = null;
    let lastKnownPendingCount = null;

    function showToast(message, type = 'info') {
        const bgMap = {
            success: 'text-bg-success',
            danger: 'text-bg-danger',
            warning: 'text-bg-warning',
            info: 'text-bg-dark'
        };
        const badgeClass = bgMap[type] || 'text-bg-dark';
        const toastId = 'et-toast-' + Date.now() + '-' + Math.floor(Math.random() * 1000);

        const html = `
            <div id="${toastId}" class="toast align-items-center ${badgeClass} border-0 shadow mb-2" role="alert" aria-live="assertive" aria-atomic="true">
                <div class="d-flex">
                    <div class="toast-body small">
                        <i class="bi bi-broadcast me-1"></i>${escapeHtml(message)}
                    </div>
                    <button type="button" class="btn-close ${type === 'warning' ? '' : 'btn-close-white'} me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                </div>
            </div>
        `;

        $('#etToastContainer').append(html);
        const toastEl = document.getElementById(toastId);
        if (toastEl && window.bootstrap) {
            const toast = new bootstrap.Toast(toastEl, { delay: 4200 });
            toast.show();
            toastEl.addEventListener('hidden.bs.toast', function () {
                $(toastEl).remove();
            });
        }
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function renderAcademiesGrid(academies) {
        const $grid = $('#academiesGrid');
        if (!$grid.length) return;

        if (!Array.isArray(academies) || academies.length === 0) {
            $grid.html(`
                <div class="col-12">
                    <div class="alert alert-light border text-center py-5 rounded-4">
                        <i class="bi bi-building-x fs-2 text-muted d-block mb-2"></i>
                        <h5 class="mb-1">No verified academies found</h5>
                        <p class="text-muted small mb-0">Try changing your search keyword or district filter.</p>
                    </div>
                </div>
            `);
            return;
        }

        let cardsHtml = '';
        academies.forEach(function (a) {
            const ratingVal = parseFloat(a.avg_rating || 0).toFixed(1);
            const reviewCount = parseInt(a.total_reviews || 0, 10);
            const courseCount = parseInt(a.total_courses || 0, 10);
            const descShort = escapeHtml(a.short_description || '');

            cardsHtml += `
                <div class="col-md-6 col-lg-4">
                    <article class="card et-academy-card h-100 shadow-sm">
                        <div class="card-body d-flex flex-column p-4">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle px-3 py-2">
                                    <i class="bi bi-patch-check-fill me-1"></i>Verified
                                </span>
                                <span class="small text-warning fw-semibold" title="${reviewCount} review(s)">
                                    <i class="bi bi-star-fill"></i> ${ratingVal} <span class="text-muted fw-normal">(${reviewCount})</span>
                                </span>
                            </div>

                            <h5 class="card-title fw-bold mt-1 mb-1">${escapeHtml(a.name)}</h5>
                            <p class="text-muted small mb-3">
                                <i class="bi bi-geo-alt-fill text-teal me-1"></i>${escapeHtml(a.district_name)} · ${escapeHtml(a.address)}
                            </p>

                            <p class="card-text text-secondary small flex-grow-1">${descShort}</p>

                            <div class="d-flex align-items-center justify-content-between border-top pt-3 mt-3">
                                <span class="small text-muted">
                                    <i class="bi bi-book me-1"></i>${courseCount} Course(s)
                                </span>
                                <a href="${basePath}academy.php?id=${encodeURIComponent(a.id)}" class="btn btn-sm btn-et-accent">
                                    View Details <i class="bi bi-arrow-right ms-1"></i>
                                </a>
                            </div>
                        </div>
                    </article>
                </div>
            `;
        });

        $grid.html(cardsHtml);
    }

    function fetchAcademiesAjax(showSpinner = false) {
        const $grid = $('#academiesGrid');
        if (!$grid.length) return;

        const q = $('#liveSearchInput').val() || '';
        const district = $('#liveDistrictSelect').val() || '0';

        if (showSpinner) {
            $('#searchStatusBadge').removeClass('d-none');
        }

        $.ajax({
            url: basePath + 'api/live_academies.php',
            method: 'GET',
            data: { q: q, district: district },
            dataType: 'json'
        }).done(function (res) {
            if (res && res.ok) {
                renderAcademiesGrid(res.academies);
                $('#resultCounter').text(res.academies.length + ' verified academy(ies) matched');
            }
        }).always(function () {
            $('#searchStatusBadge').addClass('d-none');
        });
    }

    function pollRealTimeStats(isInitial = false) {
        $.ajax({
            url: basePath + 'api/live_stats.php',
            method: 'GET',
            dataType: 'json'
        }).done(function (res) {
            if (!res || !res.ok) return;

            const vCount = parseInt(res.stats.verified_academies || 0, 10);
            const pCount = parseInt(res.stats.pending_academies || 0, 10);
            const cCount = parseInt(res.stats.total_courses || 0, 10);
            const rCount = parseInt(res.stats.total_reviews || 0, 10);

            $('#liveVerifiedCount').text(vCount);
            $('#statVerifiedAcademies').text(vCount);
            $('#statPendingAcademies').text(pCount);
            $('#statTotalCourses').text(cCount);
            $('#statTotalReviews').text(rCount);

            if (!isInitial && lastKnownVerifiedCount !== null && vCount > lastKnownVerifiedCount) {
                showToast('New verified academy published in real time!', 'success');
                if ($('#academiesGrid').length) {
                    fetchAcademiesAjax(false);
                }
            }

            if (!isInitial && lastKnownPendingCount !== null && pCount > lastKnownPendingCount) {
                showToast('New academy submission received for verification!', 'info');
            }

            lastKnownVerifiedCount = vCount;
            lastKnownPendingCount = pCount;
        });
    }

    $(document).ready(function () {
        let searchTimer = null;

        $('#liveSearchInput').on('input', function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                fetchAcademiesAjax(true);
            }, 220);
        });

        $('#liveDistrictSelect').on('change', function () {
            fetchAcademiesAjax(true);
        });

        $('#liveSearchForm').on('submit', function (e) {
            e.preventDefault();
            fetchAcademiesAjax(true);
        });

        $('#resetFiltersBtn').on('click', function () {
            $('#liveSearchInput').val('');
            $('#liveDistrictSelect').val('0');
            fetchAcademiesAjax(true);
        });

        $('#livePulseBtn').on('click', function () {
            pollRealTimeStats(true);
            showToast('Real-time PostgreSQL status synced!', 'info');
        });

        // Initial load & 12-second real-time polling interval
        pollRealTimeStats(true);
        setInterval(function () {
            pollRealTimeStats(false);
        }, 12000);
    });
})(jQuery);
