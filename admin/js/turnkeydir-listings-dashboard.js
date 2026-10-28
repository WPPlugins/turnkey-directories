/**
 * Manage Listings Dashboard
 *
 * AJAX-driven table with search, filters, pagination, bulk actions,
 * and export. Follows the same patterns as turnkeydir-keywords-dashboard.js.
 *
 * @package TurnKey_Directories
 * @since 2.0.6
 */

(function ($) {
    'use strict';

    // Translated UI text (keys are the English strings; see turnkeydir_admin_js_i18n_strings() in PHP).
    var tkdT = function (text) {
        var dict = window.turnkeydirAdminI18n;
        var out = (dict && typeof dict[text] === 'string') ? dict[text] : text;
        var args = Array.prototype.slice.call(arguments, 1), i = 0;
        return args.length ? out.replace(/%(?:(\d+)\$)?s/g, function (m, n) {
            var v = n ? args[n - 1] : args[i++];
            return v === undefined ? m : String(v);
        }) : out;
    };

    /* ── state ───────────────────────────────────────────────── */

    var state = {
        page: 1,
        perPage: 20,
        search: '',
        category: '',
        country: '',
        state: '',
        city: '',
        status: '',
        image: '',
        // 'recommended' = the order of the directory pages (paid placement,
        // then owner image, street view, imported photo, no image). Column
        // sorts keep paid placement and the image groups first.
        orderby: 'recommended',
        order: 'ASC',
        loading: false,
        searchTimer: null,
        selectAllGlobal: false,
        totalListings: 0,
        deleting: false
    };

    var $dash, $tbody, $pagination, $pageInfo, $pageJump, $kpis, $notices, $selectAll;

    /* ── init ────────────────────────────────────────────────── */

    function init() {
        $dash       = $('#tkd-listings-dashboard');
        $tbody      = $('#tkd-ls-tbody');
        $pagination = $('#tkd-ls-page-links');
        $pageInfo   = $('#tkd-ls-page-info');
        $pageJump   = $('#tkd-ls-page-jump');
        $kpis       = $('.tkd-ls-kpi-value');
        $notices    = $('#tkd-ls-notices');
        $selectAll  = $('#tkd-ls-select-all');

        bindEvents();
        loadData();
    }

    /* ── event binding ───────────────────────────────────────── */

    function bindEvents() {
        $(document).on('turnkeydir:mapillary-fast-control', function (e, result) {
            if (!result || (result.op !== 'start' && result.type !== 'error')) return;
            if (result.message) {
                var msg = escHtml(result.message);
                // Token missing or refused: the server adds "Open Mapillary settings".
                if (result.type === 'error' && result.link && result.link_label) {
                    msg += ' <a href="' + escHtml(result.link) + '">' + escHtml(result.link_label) + '</a>';
                }
                showNotice(msg, result.type || 'info');
            } else if (result.ok && result.op === 'start') {
                var settings = window.turnkeydirMapillaryFast && window.turnkeydirMapillaryFast.settings_url;
                var text = escHtml(tkdT('Looking for street-view photos in the background. You can follow the progress in Settings › Integrations.'));
                if (settings) {
                    text += ' <a href="' + escHtml(settings) + '">' + escHtml(tkdT('View progress')) + '</a>';
                }
                // Stays until closed: it holds the only link to the progress.
                showNotice(text, 'info', true);
            }
        });

        // Search with debounce
        $('#tkd-ls-search').on('input', function () {
            clearTimeout(state.searchTimer);
            var val = $(this).val();
            state.searchTimer = setTimeout(function () {
                state.search = val;
                state.page = 1;
                clearGlobalSelect();
                loadData();
            }, 400);
        });

        // Filter toggles
        $('#tkd-ls-filters-toggle').on('click', function () {
            var $f = $('#tkd-ls-filters');
            $f.toggleClass('open');
            $(this).toggleClass('active');
        });

        // Apply filters
        $('#tkd-ls-filter-apply').on('click', function () {
            state.category = $('#tkd-ls-filter-category').val();
            state.country  = $('#tkd-ls-filter-country').val();
            state.state    = $('#tkd-ls-filter-state').val();
            state.city     = $('#tkd-ls-filter-city').val();
            state.status   = $('#tkd-ls-filter-status').val();
            state.image    = $('#tkd-ls-filter-image').val() || '';
            state.page     = 1;
            clearGlobalSelect();
            loadData();
            updateFilterBadge();
        });

        // Image filter: the chosen option drops its count (see updateImageOptions()).
        $('#tkd-ls-filter-image').on('change', updateImageOptions);

        // Reset filters
        $('#tkd-ls-filter-reset').on('click', function () {
            $('#tkd-ls-filter-category, #tkd-ls-filter-country, #tkd-ls-filter-state, #tkd-ls-filter-city, #tkd-ls-filter-status, #tkd-ls-filter-image').val('');
            updateImageOptions();
            state.category = '';
            state.country  = '';
            state.state    = '';
            state.city     = '';
            state.status   = '';
            state.image    = '';
            state.page     = 1;
            clearGlobalSelect();
            loadData();
            updateFilterBadge();
        });

        // Sortable columns: first click A-Z, second Z-A, third back to the
        // default order (the order of the directory pages).
        $dash.on('click', 'th.tkd-sortable', function () {
            var col = $(this).data('col');
            if (state.orderby !== col) {
                state.orderby = col;
                state.order   = 'ASC';
            } else if (state.order === 'ASC') {
                state.order = 'DESC';
            } else {
                state.orderby = 'recommended';
                state.order   = 'ASC';
            }
            state.page = 1;
            loadData();
        });

        // "Back to the default order" link in the note above the table.
        $dash.on('click', '#tkd-ls-sort-default', function (e) {
            e.preventDefault();
            state.orderby = 'recommended';
            state.order   = 'ASC';
            state.page    = 1;
            loadData();
        });

        // "Show all listings" in the empty table (no listing matches the
        // search and filters): clear both.
        $dash.on('click', '#tkd-ls-empty-reset', function (e) {
            e.preventDefault();
            clearTimeout(state.searchTimer);
            $('#tkd-ls-search').val('');
            state.search = '';
            $('#tkd-ls-filter-reset').trigger('click');
        });

        // Select all (page-level checkbox)
        $dash.on('change', '#tkd-ls-select-all', function () {
            var checked = $(this).prop('checked');
            $tbody.find('.tkd-ls-row-cb').prop('checked', checked);
            $tbody.find('tr').toggleClass('selected', checked);

            if (!checked) {
                clearGlobalSelect();
            }

            updateSelectedCount();
            showSelectAllBanner();
        });

        // Individual row checkboxes
        $dash.on('change', '.tkd-ls-row-cb', function () {
            $(this).closest('tr').toggleClass('selected', $(this).prop('checked'));
            var total   = $tbody.find('.tkd-ls-row-cb').length;
            var checked = $tbody.find('.tkd-ls-row-cb:checked').length;
            $('#tkd-ls-select-all').prop('checked', total > 0 && total === checked);

            if (checked < total) {
                clearGlobalSelect();
            }

            updateSelectedCount();
            showSelectAllBanner();
        });

        // "Select all X listings" banner click
        $dash.on('click', '#tkd-ls-select-global', function (e) {
            e.preventDefault();
            state.selectAllGlobal = true;
            updateSelectedCount();
            showSelectAllBanner();
        });

        // "Clear selection" link
        $dash.on('click', '#tkd-ls-clear-global', function (e) {
            e.preventDefault();
            $selectAll.prop('checked', false);
            $tbody.find('.tkd-ls-row-cb').prop('checked', false);
            $tbody.find('tr').removeClass('selected');
            clearGlobalSelect();
            updateSelectedCount();
            showSelectAllBanner();
        });

        // Bulk action apply
        $('#tkd-ls-bulk-apply').on('click', function () {
            var action = $('#tkd-ls-bulk-action').val();

            // A delete is still running (it can take several steps).
            if (state.deleting) return;

            if (!action) {
                showNotice(turnkeydir_listings_params.i18n.select_action, 'error');
                return;
            }

            // "Select all N listings": N are the listings that match the
            // search and filters (all listings when none is set). Delete and
            // export act on exactly those.
            if (state.selectAllGlobal) {
                if (action === 'delete') {
                    var total = state.totalListings.toLocaleString();
                    var question = hasActiveFilters()
                        ? tkdT('Delete the listings that match your search and filters (%s)? This cannot be undone.', total)
                        : tkdT('Delete every listing in your directory (%s in total)? This cannot be undone.', total);
                    if (!confirm(question)) return;
                    bulkDeleteAll();
                } else if (action === 'export') {
                    exportAll(true);
                }
                return;
            }

            var ids = getSelectedIds();
            if (ids.length === 0) {
                showNotice(turnkeydir_listings_params.i18n.select_listing, 'error');
                return;
            }

            if (action === 'delete') {
                if (!confirm(turnkeydir_listings_params.i18n.confirm_delete)) return;
                bulkDelete(ids);
            } else if (action === 'export') {
                exportListings(ids);
            }
        });

        // Export all / export selected via header button
        $('#tkd-ls-export-all').on('click', function () {
            if (state.selectAllGlobal) {
                exportAll(true);
                return;
            }
            var ids = getSelectedIds();
            if (ids.length > 0) {
                exportListings(ids);
            } else {
                // Nothing selected: "Export All" = the whole directory.
                exportAll(false);
            }
        });

        // Pagination clicks
        $dash.on('click', '.tkd-ls-page-btn:not(.disabled):not(.active)', function (e) {
            e.preventDefault();
            var p = $(this).data('page');
            if (p) {
                state.page = parseInt(p, 10);
                clearGlobalSelect();
                loadData();
            }
        });

        // Jump to page
        $('#tkd-ls-jump-btn').on('click', function () {
            clearGlobalSelect();
            jumpToPage();
        });
        $('#tkd-ls-jump-input').on('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                clearGlobalSelect();
                jumpToPage();
            }
        });
    }

    /* ── AJAX load ───────────────────────────────────────────── */

    function loadData() {
        if (state.loading) return;
        state.loading = true;

        showTableLoading();

        $.ajax({
            url: turnkeydir_listings_params.ajax_url,
            type: 'POST',
            data: $.extend({
                action: 'turnkeydir_get_listings_data',
                nonce: turnkeydir_listings_params.nonce,
                page: state.page,
                per_page: state.perPage,
                orderby: state.orderby,
                order: state.order
            }, filterParams()),
            success: function (res) {
                if (res.success) {
                    state.totalListings = parseInt(res.data.pagination.total, 10) || 0;
                    renderTable(res.data.listings);
                    renderPagination(res.data.pagination);
                    renderKPIs(res.data.kpis);
                    updateSortHeaders();
                    populateFilters(res.data.filters);
                } else {
                    showNotice(res.data || escHtml(tkdT('Failed to load listings.')), 'error');
                }
            },
            error: function () {
                showNotice(escHtml(tkdT('Network error loading listings.')), 'error');
            },
            complete: function () {
                state.loading = false;
            }
        });
    }

    /* ── render table rows ───────────────────────────────────── */

    function renderTable(listings) {
        if ((!listings || listings.length === 0) && hasActiveFilters()) {
            // The directory has listings, just none that match.
            $tbody.html(
                '<tr><td colspan="7" class="tkd-ls-no-data">' +
                '<div class="tkd-ls-empty-state">' +
                '<span class="dashicons dashicons-filter"></span>' +
                '<h3>' + escHtml(tkdT('No listings match your search and filters.')) + '</h3>' +
                '<p>' + escHtml(tkdT('Try other filters, or show all listings again.')) + '</p>' +
                '<button type="button" class="tkd-btn-compact tkd-btn-primary" id="tkd-ls-empty-reset">' +
                escHtml(tkdT('Show all listings')) + '</button>' +
                '</div></td></tr>'
            );
            $selectAll.prop('checked', false);
            updateSelectedCount();
            showSelectAllBanner();
            return;
        }
        if (!listings || listings.length === 0) {
            $tbody.html(
                '<tr><td colspan="7" class="tkd-ls-no-data">' +
                '<div class="tkd-ls-empty-state">' +
                '<span class="dashicons dashicons-list-view"></span>' +
                '<h3>' + turnkeydir_listings_params.i18n.no_listings + '</h3>' +
                '<p>' + turnkeydir_listings_params.i18n.no_listings_desc + '</p>' +
                '<a href="' + turnkeydir_listings_params.import_url + '" class="tkd-btn-compact tkd-btn-primary">' +
                turnkeydir_listings_params.i18n.import_listings + '</a>' +
                '</div></td></tr>'
            );
            return;
        }

        var rows = '';
        for (var i = 0; i < listings.length; i++) {
            rows += buildRow(listings[i]);
        }
        $tbody.html(rows);

        if (state.selectAllGlobal) {
            $selectAll.prop('checked', true);
            $tbody.find('.tkd-ls-row-cb').prop('checked', true);
            $tbody.find('tr').addClass('selected');
        } else {
            $selectAll.prop('checked', false);
        }

        updateSelectedCount();
        showSelectAllBanner();
    }

    function buildRow(l) {
        var locationParts = [];
        if (l.city)    locationParts.push(escHtml(l.city));
        if (l.state)   locationParts.push(escHtml(l.state));
        if (l.country) locationParts.push(escHtml(l.country));

        // The image the site shows for the listing (image_tier: 0 owner
        // image, 1 street view, 2 imported photo, 3 none).
        var tier = parseInt(l.image_tier, 10);
        if (isNaN(tier)) {
            tier = { uploaded: 0, mapillary: 1, photo: 2 }[l.image_type];
        }
        var imgIcon = '';
        if (tier === 0) {
            imgIcon = '<span class="tkd-ls-img-icon tkd-ls-img-has tkd-ls-img-owner" title="' + escHtml(tkdT('Image chosen by the owner')) + '"><span class="dashicons dashicons-star-filled"></span></span>';
        } else if (tier === 1) {
            imgIcon = '<span class="tkd-ls-img-icon tkd-ls-img-has" title="' + escHtml(tkdT('Street-view photo')) + '"><span class="dashicons dashicons-camera"></span></span>';
        } else if (tier === 2) {
            imgIcon = '<span class="tkd-ls-img-icon tkd-ls-img-has tkd-ls-img-photo" title="' + escHtml(tkdT('Photo from imported data')) + '"><span class="dashicons dashicons-format-image"></span></span>';
        } else {
            imgIcon = '<span class="tkd-ls-img-icon tkd-ls-img-none" title="' + escHtml(tkdT('No Image')) + '"><span class="dashicons dashicons-camera"></span></span>';
        }

        var statusBadge = l.is_edited == 1
            ? '<span class="tkd-ls-status-badge tkd-ls-status-edited">' + escHtml(tkdT('Edited')) + '</span>'
            : '<span class="tkd-ls-status-badge tkd-ls-status-default">' + escHtml(tkdT('Default')) + '</span>';

        return '<tr data-id="' + l.id + '">' +
            '<td class="tkd-ls-col-check"><input type="checkbox" class="tkd-ls-row-cb" value="' + l.id + '"></td>' +
            '<td class="tkd-ls-col-name"><span class="tkd-ls-business-name">' + escHtml(l.business_name) + '</span></td>' +
            '<td class="tkd-ls-col-category"><span class="tkd-ls-category-badge">' + escHtml(l.business_niche) + '</span></td>' +
            '<td class="tkd-ls-col-location"><span class="tkd-ls-location">' + locationParts.join(', ') + '</span></td>' +
            '<td class="tkd-ls-col-image">' + imgIcon + '</td>' +
            '<td class="tkd-ls-col-status">' + statusBadge + '</td>' +
            '<td class="tkd-ls-col-actions"><div class="tkd-ls-actions">' +
                '<a href="' + escHtml(l.view_url) + '" class="tkd-ls-action-btn" target="_blank" title="' + escHtml(tkdT('View')) + '"><span class="dashicons dashicons-visibility"></span></a>' +
                '<a href="' + escHtml(l.edit_url) + '" class="tkd-ls-action-btn" title="' + escHtml(tkdT('Edit')) + '"><span class="dashicons dashicons-edit"></span></a>' +
            '</div></td>' +
        '</tr>';
    }

    /* ── select-all banner ───────────────────────────────────── */

    function showSelectAllBanner() {
        var $banner = $('#tkd-ls-select-all-banner');
        var pageCount = $tbody.find('.tkd-ls-row-cb').length;
        var checkedAll = pageCount > 0 && $tbody.find('.tkd-ls-row-cb:checked').length === pageCount;
        var multiPage  = state.totalListings > state.perPage;

        if (!checkedAll || !multiPage) {
            $banner.slideUp(150);
            return;
        }

        var html;
        if (state.selectAllGlobal) {
            html = tkdT('All %s listings are selected.', '<strong>' + state.totalListings.toLocaleString() + '</strong>') + ' ' +
                   '<a href="#" id="tkd-ls-clear-global">' + escHtml(tkdT('Clear selection')) + '</a>';
        } else {
            html = tkdT('All %s listings on this page are selected.', '<strong>' + pageCount + '</strong>') + ' ' +
                   '<a href="#" id="tkd-ls-select-global">' +
                   escHtml(tkdT('Select all %s listings', state.totalListings.toLocaleString())) + '</a>';
        }

        $banner.html(html).slideDown(150);
    }

    function clearGlobalSelect() {
        state.selectAllGlobal = false;
        $('#tkd-ls-select-all-banner').slideUp(150);
    }

    /* ── render pagination ───────────────────────────────────── */

    function renderPagination(pg) {
        if (!pg || pg.total_pages <= 1) {
            $pageInfo.text(pg ? pg.showing_text : '');
            $pagination.empty();
            $pageJump.hide();
            return;
        }

        $pageInfo.text(pg.showing_text);

        var html = '';

        // Previous
        if (pg.current > 1) {
            html += '<button class="tkd-ls-page-btn" data-page="' + (pg.current - 1) + '"><span class="dashicons dashicons-arrow-left-alt2"></span></button>';
        } else {
            html += '<span class="tkd-ls-page-btn disabled"><span class="dashicons dashicons-arrow-left-alt2"></span></span>';
        }

        // Page numbers
        var start = Math.max(1, pg.current - 2);
        var end   = Math.min(pg.total_pages, pg.current + 2);

        if (start > 1) {
            html += '<button class="tkd-ls-page-btn" data-page="1">1</button>';
            if (start > 2) html += '<span class="tkd-ls-page-ellipsis">...</span>';
        }

        for (var i = start; i <= end; i++) {
            html += '<button class="tkd-ls-page-btn' + (i === pg.current ? ' active' : '') + '" data-page="' + i + '">' + i + '</button>';
        }

        if (end < pg.total_pages) {
            if (end < pg.total_pages - 1) html += '<span class="tkd-ls-page-ellipsis">...</span>';
            html += '<button class="tkd-ls-page-btn" data-page="' + pg.total_pages + '">' + pg.total_pages + '</button>';
        }

        // Next
        if (pg.current < pg.total_pages) {
            html += '<button class="tkd-ls-page-btn" data-page="' + (pg.current + 1) + '"><span class="dashicons dashicons-arrow-right-alt2"></span></button>';
        } else {
            html += '<span class="tkd-ls-page-btn disabled"><span class="dashicons dashicons-arrow-right-alt2"></span></span>';
        }

        $pagination.html(html);

        // Update "Go to page" controls
        var $input = $('#tkd-ls-jump-input');
        $input.attr('max', pg.total_pages).val(pg.current);
        $('#tkd-ls-page-total').text(
            pg.total_pages === 1
                ? tkdT('of %s page', pg.total_pages.toLocaleString())
                : tkdT('of %s pages', pg.total_pages.toLocaleString())
        );
        $pageJump.show();
    }

    function jumpToPage() {
        var $input    = $('#tkd-ls-jump-input');
        var target    = parseInt($input.val(), 10);
        var maxPage   = parseInt($input.attr('max'), 10) || 1;

        if (isNaN(target) || target < 1) {
            target = 1;
        } else if (target > maxPage) {
            target = maxPage;
        }

        $input.val(target);

        if (target !== state.page) {
            state.page = target;
            loadData();
        }
    }

    /* ── render KPIs ─────────────────────────────────────────── */

    function renderKPIs(kpis) {
        if (!kpis) return;
        $('#tkd-ls-kpi-total').removeClass('skeleton').text(formatNumber(kpis.total));
        $('#tkd-ls-kpi-images').removeClass('skeleton').text(formatNumber(kpis.with_images));
        $('#tkd-ls-kpi-street').text(kpis.street_view === undefined ? '' : tkdT('Street view: %s', formatNumber(kpis.street_view)));
        $('#tkd-ls-kpi-edited').removeClass('skeleton').text(formatNumber(kpis.edited));
        $('#tkd-ls-kpi-categories').removeClass('skeleton').text(formatNumber(kpis.categories));

        // Number of listings next to each Image filter option (whole directory).
        imageCounts = kpis;
        updateImageOptions();
    }

    // The Image filter options show their number of listings; the chosen one
    // shows its name only, so it fits the box (the table shows its count).
    var imageCounts = null;

    function updateImageOptions() {
        $('#tkd-ls-filter-image option[data-label]').each(function () {
            var $opt  = $(this);
            var count = imageCounts ? imageCounts[$opt.val()] : undefined;
            $opt.text(count === undefined || count === null || $opt.prop('selected')
                ? $opt.data('label')
                : tkdT('%1$s (%2$s)', $opt.data('label'), (parseInt(count, 10) || 0).toLocaleString()));
        });
    }

    /* ── sort header indicators ──────────────────────────────── */

    function updateSortHeaders() {
        // An arrow only on the column the table is sorted by; none in the
        // default order ('recommended', the order of the directory pages).
        $dash.find('th.tkd-sortable').removeClass('sort-asc sort-desc');
        if (state.orderby !== 'recommended') {
            $dash.find('th.tkd-sortable[data-col="' + state.orderby + '"]')
                .addClass(state.order === 'ASC' ? 'sort-asc' : 'sort-desc');
        }

        // Column sorts keep paid listings and the image groups first: say
        // so, with a way back to the default order.
        $('#tkd-ls-sort-note').prop('hidden', state.orderby === 'recommended');
    }

    /* ── populate filter dropdowns (first load only) ─────────── */

    var filtersPopulated = false;

    function populateFilters(filters) {
        if (filtersPopulated || !filters) return;
        filtersPopulated = true;

        populateSelect('#tkd-ls-filter-category', filters.categories);
        populateSelect('#tkd-ls-filter-country', filters.countries);
        populateSelect('#tkd-ls-filter-state', filters.states);
        populateSelect('#tkd-ls-filter-city', filters.cities);
    }

    function populateSelect(selector, items) {
        var $sel = $(selector);
        if (!items || !$sel.length) return;
        $sel.find('option:not(:first)').remove();
        for (var i = 0; i < items.length; i++) {
            if (items[i]) {
                $sel.append('<option value="' + escHtml(items[i]) + '">' + escHtml(items[i]) + '</option>');
            }
        }
    }

    /* ── filter badge ────────────────────────────────────────── */

    function updateFilterBadge() {
        var count = 0;
        if (state.category) count++;
        if (state.country) count++;
        if (state.state) count++;
        if (state.city) count++;
        if (state.status) count++;
        if (state.image) count++;

        var $badge = $('#tkd-ls-filter-count');
        if (count > 0) {
            $badge.text(count).show();
        } else {
            $badge.hide();
        }
    }

    /* ── export ───────────────────────────────────────────────── */

    function exportListings(ids) {
        showNotice(turnkeydir_listings_params.i18n.preparing_export, 'info');
        $.ajax({
            url: turnkeydir_listings_params.ajax_url,
            type: 'POST',
            timeout: 120000,
            data: {
                action: 'turnkeydir_export_listings',
                listing_ids: ids,
                nonce: turnkeydir_listings_params.export_nonce
            },
            success: function (res) {
                if (res.success && res.data.download_url) {
                    triggerDownload(res.data.download_url);
                    showNotice(turnkeydir_listings_params.i18n.export_complete, 'success');
                } else {
                    showNotice(res.data || turnkeydir_listings_params.i18n.export_failed, 'error');
                }
            },
            error: function (xhr) {
                showNotice(buildErrorMsg(xhr), 'error');
            }
        });
    }

    // matching: true = the listings that match the search and filters (the
    // "Select all N listings" selection), false = the whole directory.
    function exportAll(matching) {
        showNotice(turnkeydir_listings_params.i18n.preparing_export, 'info');
        $.ajax({
            url: turnkeydir_listings_params.ajax_url,
            type: 'POST',
            timeout: 120000,
            data: $.extend({
                action: 'turnkeydir_export_all_listings',
                nonce: turnkeydir_listings_params.export_nonce
            }, matching ? filterParams() : {}),
            success: function (res) {
                if (res.success && res.data.download_url) {
                    triggerDownload(res.data.download_url);
                    showNotice(turnkeydir_listings_params.i18n.export_complete, 'success');
                } else {
                    showNotice(res.data || turnkeydir_listings_params.i18n.export_failed, 'error');
                }
            },
            error: function (xhr) {
                showNotice(buildErrorMsg(xhr), 'error');
            }
        });
    }

    function triggerDownload(url) {
        var iframe = document.createElement('iframe');
        iframe.style.display = 'none';
        iframe.src = url;
        document.body.appendChild(iframe);
        setTimeout(function () {
            document.body.removeChild(iframe);
        }, 30000);
    }

    function buildErrorMsg(xhr) {
        var msg = turnkeydir_listings_params.i18n.export_failed;
        if (xhr.responseJSON && xhr.responseJSON.data) {
            msg += ' ' + xhr.responseJSON.data;
        } else if (xhr.status && xhr.statusText && xhr.statusText !== 'error') {
            msg += ' (' + xhr.status + ' ' + xhr.statusText + ')';
        }
        return msg;
    }

    /* ── bulk delete ─────────────────────────────────────────── */

    function bulkDelete(ids) {
        state.deleting = true;
        showNotice(turnkeydir_listings_params.i18n.deleting, 'info');
        $.ajax({
            url: turnkeydir_listings_params.ajax_url,
            type: 'POST',
            data: {
                action: 'turnkeydir_delete_listings',
                listing_ids: ids,
                nonce: turnkeydir_listings_params.delete_nonce
            },
            complete: function () {
                state.deleting = false;
            },
            success: function (res) {
                if (res.success) {
                    showNotice(res.data.message || turnkeydir_listings_params.i18n.delete_success, 'success');
                    clearGlobalSelect();
                    loadData();
                } else {
                    showNotice(res.data || turnkeydir_listings_params.i18n.delete_failed, 'error');
                }
            },
            error: function () {
                showNotice(turnkeydir_listings_params.i18n.delete_failed, 'error');
            }
        });
    }

    // "Select all N listings" + Delete. With a search or filter set, the
    // server deletes only the listings that match, in steps (each call
    // continues after the last listing ID it handled); without one, it
    // deletes the whole directory.
    function bulkDeleteAll() {
        var data = {
            action: 'turnkeydir_delete_all_listings',
            nonce: turnkeydir_listings_params.delete_all_nonce
        };
        if (hasActiveFilters()) {
            $.extend(data, filterParams(), { scope: 'filtered' });
        }
        state.deleting = true;
        showNotice(turnkeydir_listings_params.i18n.deleting, 'info');
        deleteAllStep(data, 0, 0, 0);
    }

    function deleteAllStep(data, cursor, deletedTotal, keptTotal) {
        $.ajax({
            url: turnkeydir_listings_params.ajax_url,
            type: 'POST',
            timeout: 60000,
            data: $.extend({}, data, { cursor: cursor, deleted_total: deletedTotal, kept_total: keptTotal }),
            success: function (res) {
                if (res.success && res.data && res.data.done === false) {
                    var done = parseInt(res.data.deleted_total, 10) || 0;
                    showNotice(escHtml(tkdT('Deleting listings... Deleted so far: %s.', done.toLocaleString())), 'info');
                    deleteAllStep(data, res.data.cursor, done, parseInt(res.data.kept_total, 10) || 0);
                    return;
                }
                state.deleting = false;
                if (res.success) {
                    showNotice(res.data.message || turnkeydir_listings_params.i18n.delete_success, 'success');
                } else {
                    showNotice(res.data || turnkeydir_listings_params.i18n.delete_failed, 'error');
                }
                clearGlobalSelect();
                state.page = 1;
                loadData();
            },
            error: function () {
                state.deleting = false;
                showNotice(turnkeydir_listings_params.i18n.delete_failed, 'error');
                // Some listings may be gone already: show the table as it is now.
                clearGlobalSelect();
                state.page = 1;
                loadData();
            }
        });
    }

    /* ── helpers ──────────────────────────────────────────────── */

    // The search and the applied filters, as the server reads them
    // (TURNKEYDIR_Admin::listing_filter_conditions()).
    function filterParams() {
        return {
            search: state.search,
            category: state.category,
            country: state.country,
            state: state.state,
            city: state.city,
            status: state.status,
            image: state.image
        };
    }

    function hasActiveFilters() {
        return !!(String(state.search || '').trim() || state.category || state.country || state.state ||
            state.city || state.status || state.image);
    }

    function getSelectedIds() {
        return $tbody.find('.tkd-ls-row-cb:checked').map(function () {
            return $(this).val();
        }).get();
    }

    function updateSelectedCount() {
        var $cnt    = $('#tkd-ls-selected-count');
        var $expBtn = $('#tkd-ls-export-all');
        var count   = $tbody.find('.tkd-ls-row-cb:checked').length;

        if (state.selectAllGlobal) {
            $cnt.text(state.totalListings.toLocaleString() + ' ' + turnkeydir_listings_params.i18n.selected).show();
            $expBtn.find('.tkd-ls-export-label').text(turnkeydir_listings_params.i18n.export_selected || 'Export Selected');
            return;
        }

        if (count > 0) {
            $cnt.text(count + ' ' + turnkeydir_listings_params.i18n.selected).show();
            $expBtn.find('.tkd-ls-export-label').text(turnkeydir_listings_params.i18n.export_selected || 'Export Selected');
        } else {
            $cnt.hide();
            $expBtn.find('.tkd-ls-export-label').text(turnkeydir_listings_params.i18n.export_all || 'Export All');
        }
    }

    function showTableLoading() {
        $tbody.html(
            '<tr><td colspan="7" style="padding:0;">' +
            '<div class="tkd-ls-loading"><span class="tkd-spinner"></span> ' +
            turnkeydir_listings_params.i18n.loading + '</div></td></tr>'
        );
    }

    // keep: the notice stays until closed (no fading out after 5 seconds,
    // also not by the timer of a notice shown just before it).
    function showNotice(msg, type, keep) {
        var icon = type === 'success' ? 'yes-alt' : (type === 'error' ? 'warning' : 'info-outline');
        var html = '<div class="tkd-ls-notice tkd-ls-notice-' + type + '"' + (keep ? ' data-keep="1"' : '') + '>' +
            '<span class="dashicons dashicons-' + icon + '"></span>' +
            '<span>' + msg + '</span>' +
            '<button class="tkd-ls-notice-dismiss" type="button"><span class="dashicons dashicons-no-alt"></span></button>' +
            '</div>';

        $notices.html(html);

        $notices.find('.tkd-ls-notice-dismiss').on('click', function () {
            $(this).closest('.tkd-ls-notice').fadeOut(200, function () { $(this).remove(); });
        });

        if (type !== 'error' && !keep) {
            setTimeout(function () {
                $notices.find('.tkd-ls-notice').not('[data-keep]').fadeOut(300, function () { $(this).remove(); });
            }, 5000);
        }
    }

    function formatNumber(n) {
        if (n === null || n === undefined) return '—';
        n = parseInt(n, 10);
        if (n >= 1000) return (n / 1000).toFixed(1).replace(/\.0$/, '') + 'K';
        return n.toLocaleString();
    }

    function escHtml(str) {
        if (!str) return '';
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        // Also escape quotes: the result is used inside attribute values too.
        return div.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    /* ── boot ────────────────────────────────────────────────── */

    $(document).ready(init);

})(jQuery);
