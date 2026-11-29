// search-filter.js — Sewa Garau client-side filtering
// Works entirely in the browser, no page reload

(function() {
    'use strict';

    // ── Cache DOM elements ───────────────────────────────
    const searchInput     = document.getElementById('search-input');
    const locationSelect  = document.getElementById('location-select');
    const tagPills        = document.querySelectorAll('.tag-pill');
    const cards           = document.querySelectorAll('.worker-card');
    const emptyState      = document.querySelector('.empty-state');
    const countText       = document.querySelector('.results-count');

    // ── State ────────────────────────────────────────────
    let activeTag = null;

    // ── Main filter function ─────────────────────────────
    function applyFilters() {
        const textQuery     = searchInput ? searchInput.value.trim().toLowerCase() : '';
        const locationQuery = locationSelect ? locationSelect.value.toLowerCase() : '';
        const tagQuery      = activeTag ? activeTag.toLowerCase() : '';

        let visibleCount = 0;

        cards.forEach(card => {
            const cardTags     = (card.dataset.tags || '').toLowerCase();
            const cardLocation = (card.dataset.location || '').toLowerCase();

            // All three filters (AND logic)
            const matchesText = textQuery === '' || cardTags.includes(textQuery);
            const matchesLoc  = locationQuery === '' || cardLocation === locationQuery;
            const matchesTag  = tagQuery === '' || cardTags.includes(tagQuery);

            if (matchesText && matchesLoc && matchesTag) {
                card.style.display = '';
                visibleCount++;
            } else {
                card.style.display = 'none';
            }
        });

        // Show/hide empty state
        if (emptyState) {
            emptyState.style.display = visibleCount === 0 ? 'flex' : 'none';
        }

        // Update count
        if (countText) {
            countText.textContent = 'Showing ' + visibleCount + ' workers';
        }
    }

    // ── Event: text search ───────────────────────────────
    if (searchInput) {
        searchInput.addEventListener('input', applyFilters);
    }

    // ── Event: location dropdown ─────────────────────────
    if (locationSelect) {
        locationSelect.addEventListener('change', applyFilters);
    }

    // ── Event: tag pill clicks ───────────────────────────
    tagPills.forEach(pill => {
        const tagValue = pill.dataset.tag;
        if (!tagValue) return;

        pill.addEventListener('click', function() {
            // Toggle: if already active, deactivate; otherwise activate this one
            if (activeTag === tagValue) {
                activeTag = null;
                pill.classList.remove('active');
            } else {
                // Deactivate all other pills
                tagPills.forEach(p => p.classList.remove('active'));
                // Activate this one
                activeTag = tagValue;
                pill.classList.add('active');
            }

            applyFilters();
        });
    });

})();