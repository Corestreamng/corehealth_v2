/**
 * CoreHealth v2 — Hospital Configuration Workspace JS
 * Handles category navigation, cross-category search, dirty tracking,
 * CKEditor 5 consent editor, and structured dose toggle sync.
 */
(function (window, $) {
    'use strict';

    const LEGACY_HASH_MAP = {
        '#general-settings': 'branding',
        '#consent-template': 'clinical',
        '#llm-settings': 'ai',
        '#wecare-settings': 'integrations',
        '#sdk-settings': 'integrations'
    };

    let activeCategory = 'branding';

    function resolveCategoryFromHash(hash) {
        if (!hash) return null;
        if (LEGACY_HASH_MAP[hash]) return LEGACY_HASH_MAP[hash];
        if (hash.startsWith('#cat-')) return hash.replace('#cat-', '');
        return null;
    }

    function activateCategory(catKey, updateHash) {
        if (!catKey) return;
        const $panel = $('#cat-' + catKey);
        if (!$panel.length) return;

        activeCategory = catKey;
        $('.hc-rail-btn').removeClass('active');
        $('.hc-rail-btn[data-category="' + catKey + '"]').addClass('active');

        $('.hc-cat-panel').removeClass('active');
        $panel.addClass('active');

        if (updateHash !== false && window.history && window.history.replaceState) {
            window.history.replaceState(null, '', '#cat-' + catKey);
        }
    }

    function runSearch(rawQuery) {
        const query = (rawQuery || '').trim().toLowerCase();
        const $shell = $('.hc-shell');
        const $empty = $('#hc-search-empty');
        const $countBadge = $('#hc-search-count');
        const $clearBtn = $('#hc-search-clear');
        const $kbd = $('.hc-search-kbd');

        if (!query) {
            $shell.removeClass('hc-searching');
            $('.hc-cat-panel').removeClass('has-matches');
            $('.hc-card, .hc-searchable-row').removeClass('hc-search-hidden hc-search-match');
            $('.hc-rail-btn .hc-rail-match-count').text('');
            $empty.addClass('d-none');
            $countBadge.addClass('d-none');
            $clearBtn.addClass('d-none');
            $kbd.removeClass('d-none');
            activateCategory(activeCategory, false);
            return;
        }

        $shell.addClass('hc-searching');
        $kbd.addClass('d-none');
        $clearBtn.removeClass('d-none');

        let totalMatches = 0;

        $('.hc-cat-panel').each(function () {
            const $panel = $(this);
            const catKey = $panel.data('category');
            let catMatches = 0;

            $panel.find('.hc-card').each(function () {
                const $card = $(this);
                const cardTitle = ($card.find('.hc-card-header').text() || '').toLowerCase();
                const cardKeywords = ($card.data('keywords') || '').toString().toLowerCase();
                const cardMatchesDirect = cardTitle.includes(query) || cardKeywords.includes(query);

                const $rows = $card.find('.hc-searchable-row');
                if ($rows.length === 0) {
                    const fullText = ($card.text() || '').toLowerCase() + ' ' + cardKeywords;
                    if (fullText.includes(query)) {
                        $card.removeClass('hc-search-hidden');
                        catMatches++;
                        totalMatches++;
                    } else {
                        $card.addClass('hc-search-hidden');
                    }
                    return;
                }

                let rowMatchesInCard = 0;
                $rows.each(function () {
                    const $row = $(this);
                    const text = ($row.text() || '').toLowerCase() + ' ' + (($row.data('keywords') || '').toString().toLowerCase());
                    if (cardMatchesDirect || text.includes(query)) {
                        $row.removeClass('hc-search-hidden').addClass('hc-search-match');
                        rowMatchesInCard++;
                        catMatches++;
                        totalMatches++;
                    } else {
                        $row.addClass('hc-search-hidden').removeClass('hc-search-match');
                    }
                });

                if (rowMatchesInCard > 0) {
                    $card.removeClass('hc-search-hidden');
                } else {
                    $card.addClass('hc-search-hidden');
                }
            });

            if (catMatches > 0) {
                $panel.addClass('has-matches');
                $('.hc-rail-btn[data-category="' + catKey + '"] .hc-rail-match-count').text(catMatches);
            } else {
                $panel.removeClass('has-matches');
                $('.hc-rail-btn[data-category="' + catKey + '"] .hc-rail-match-count').text('');
            }
        });

        $countBadge.text(totalMatches + (totalMatches === 1 ? ' match' : ' matches')).removeClass('d-none');
        if (totalMatches === 0) {
            $empty.removeClass('d-none');
        } else {
            $empty.addClass('d-none');
        }
    }

    function syncDoseModeRow() {
        const $toggle = $('#enable_structured_dose');
        if (!$toggle.length) return;
        const enabled = $toggle.is(':checked');
        $('#default_dose_mode_row').toggle(enabled);
        if (!enabled) {
            $('#dose_mode_simple').prop('checked', true);
        }
    }

    function initConsentEditor() {
        const el = document.querySelector('#consent_template_editor');
        if (!el || typeof ClassicEditor === 'undefined') return;
        ClassicEditor.create(el, {
            toolbar: {
                items: [
                    'undo', 'redo',
                    '|', 'heading',
                    '|', 'bold', 'italic',
                    '|', 'link', 'insertTable',
                    '|', 'bulletedList', 'numberedList', 'outdent', 'indent',
                    '|', 'blockQuote'
                ]
            }
        }).catch(function (err) {
            console.error('Consent template editor init failed:', err);
        });
    }

    $(document).ready(function () {
        // Initial category from URL hash
        const hash = window.location.hash;
        const initialCat = resolveCategoryFromHash(hash) || 'branding';
        activateCategory(initialCat, false);

        if (hash === '#sdk-settings') {
            const target = document.getElementById('sdk-settings');
            if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } else if (hash === '#wecare-settings') {
            const target = document.getElementById('wecare-settings');
            if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } else if (hash === '#consent-template') {
            const target = document.getElementById('consent-template');
            if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        // Rail click
        $(document).on('click', '.hc-rail-btn', function () {
            const cat = $(this).data('category');
            if ($('#config-search').val()) {
                $('#config-search').val('');
                runSearch('');
            }
            activateCategory(cat, true);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });

        // Search input
        $(document).on('input', '#config-search', function () {
            runSearch($(this).val());
        });

        $(document).on('click', '#hc-search-clear, #hc-search-reset-btn', function () {
            $('#config-search').val('').focus();
            runSearch('');
        });

        // Keyboard shortcuts (/ or Ctrl/Cmd+K to focus search, Esc to clear)
        $(document).on('keydown', function (e) {
            const tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
            const isTyping = tag === 'input' || tag === 'textarea' || tag === 'select' || (e.target && e.target.isContentEditable);

            if (((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') || (!isTyping && e.key === '/')) {
                e.preventDefault();
                $('#config-search').focus().select();
            } else if (e.key === 'Escape' && document.activeElement && document.activeElement.id === 'config-search') {
                $('#config-search').val('');
                runSearch('');
            }
        });

        // Dirty tracking per category form
        $(document).on('change input', '.hc-cat-form input, .hc-cat-form select, .hc-cat-form textarea', function () {
            const $panel = $(this).closest('.hc-cat-panel');
            const catKey = $panel.data('category');
            $panel.addClass('is-dirty');
            $('.hc-rail-btn[data-category="' + catKey + '"]').addClass('is-dirty');
        });

        // Consent placeholder quick-copy chips
        $(document).on('click', '.hc-placeholder-chip', function () {
            const token = $(this).data('token');
            if (!token) return;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(token);
            }
            if (typeof toastr !== 'undefined') {
                toastr.info('Copied placeholder ' + token);
            }
        });

        // Dose mode toggle
        $(document).on('change', '#enable_structured_dose', syncDoseModeRow);
        syncDoseModeRow();

        // CKEditor 5
        initConsentEditor();
    });

    window.HospitalConfigUI = {
        activateCategory: activateCategory,
        runSearch: runSearch
    };
})(window, jQuery);
