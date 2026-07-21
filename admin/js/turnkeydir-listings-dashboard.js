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
        orderby: 'business_name',
        order: 'ASC',
        loading: false,
        searchTimer: null,
        selectAllGlobal: false,
        totalListings: 0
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
            state.page     = 1;
            clearGlobalSelect();
            loadData();
            updateFilterBadge();
        });

        // Reset filters
        $('#tkd-ls-filter-reset').on('click', function () {
            $('#tkd-ls-filter-category, #tkd-ls-filter-country, #tkd-ls-filter-state, #tkd-ls-filter-city, #tkd-ls-filter-status').val('');
            state.category = '';
            state.country  = '';
            state.state    = '';
            state.city     = '';
            state.status   = '';
            state.page     = 1;
            clearGlobalSelect();
            loadData();
            updateFilterBadge();
        });

        // Sortable columns
        $dash.on('click', 'th.tkd-sortable', function () {
            var col = $(this).data('col');
            if (state.orderby === col) {
                state.order = state.order === 'ASC' ? 'DESC' : 'ASC';
            } else {
                state.orderby = col;
                state.order   = 'ASC';
            }
            state.page = 1;
            loadData();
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

            if (!action) {
                showNotice(turnkeydir_listings_params.i18n.select_action, 'error');
                return;
            }

            if (state.selectAllGlobal) {
                if (action === 'delete') {
                    if (!confirm(turnkeydir_listings_params.i18n.confirm_delete)) return;
                    bulkDeleteAll();
                } else if (action === 'export') {
                    exportAll();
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
                exportAll();
                return;
            }
            var ids = getSelectedIds();
            if (ids.length > 0) {
                exportListings(ids);
            } else {
                exportAll();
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
            data: {
                action: 'turnkeydir_get_listings_data',
                nonce: turnkeydir_listings_params.nonce,
                page: state.page,
                per_page: state.perPage,
                search: state.search,
                category: state.category,
                country: state.country,
                state: state.state,
                city: state.city,
                status: state.status,
                orderby: state.orderby,
                order: state.order
            },
            success: function (res) {
                if (res.success) {
                    state.totalListings = parseInt(res.data.pagination.total, 10) || 0;
                    renderTable(res.data.listings);
                    renderPagination(res.data.pagination);
                    renderKPIs(res.data.kpis);
                    updateSortHeaders();
                    populateFilters(res.data.filters);
                } else {
                    showNotice(res.data || 'Failed to load listings.', 'error');
                }
            },
            error: function () {
                showNotice('Network error loading listings.', 'error');
            },
            complete: function () {
                state.loading = false;
            }
        });
    }

    /* ── render table rows ───────────────────────────────────── */

    function renderTable(listings) {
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

        var imgIcon = '';
        if (l.image_type === 'mapillary') {
            imgIcon = '<span class="tkd-ls-img-icon tkd-ls-img-has" title="Mapillary Image"><span class="dashicons dashicons-camera"></span></span>';
        } else if (l.image_type === 'uploaded') {
            imgIcon = '<span class="tkd-ls-img-icon tkd-ls-img-has" title="Uploaded Image"><span class="dashicons dashicons-format-image"></span></span>';
        } else {
            imgIcon = '<span class="tkd-ls-img-icon tkd-ls-img-none" title="No Image"><span class="dashicons dashicons-camera"></span></span>';
        }

        var statusBadge = l.is_edited == 1
            ? '<span class="tkd-ls-status-badge tkd-ls-status-edited">Edited</span>'
            : '<span class="tkd-ls-status-badge tkd-ls-status-default">Default</span>';

        return '<tr data-id="' + l.id + '">' +
            '<td class="tkd-ls-col-check"><input type="checkbox" class="tkd-ls-row-cb" value="' + l.id + '"></td>' +
            '<td class="tkd-ls-col-name"><span class="tkd-ls-business-name">' + escHtml(l.business_name) + '</span></td>' +
            '<td class="tkd-ls-col-category"><span class="tkd-ls-category-badge">' + escHtml(l.business_niche) + '</span></td>' +
            '<td class="tkd-ls-col-location"><span class="tkd-ls-location">' + locationParts.join(', ') + '</span></td>' +
            '<td class="tkd-ls-col-image">' + imgIcon + '</td>' +
            '<td class="tkd-ls-col-status">' + statusBadge + '</td>' +
            '<td class="tkd-ls-col-actions"><div class="tkd-ls-actions">' +
                '<a href="' + escHtml(l.view_url) + '" class="tkd-ls-action-btn" target="_blank" title="View"><span class="dashicons dashicons-visibility"></span></a>' +
                '<a href="' + escHtml(l.edit_url) + '" class="tkd-ls-action-btn" title="Edit"><span class="dashicons dashicons-edit"></span></a>' +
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
            html = 'All <strong>' + state.totalListings.toLocaleString() + '</strong> listings are selected. ' +
                   '<a href="#" id="tkd-ls-clear-global">Clear selection</a>';
        } else {
            html = 'All <strong>' + pageCount + '</strong> listings on this page are selected. ' +
                   '<a href="#" id="tkd-ls-select-global">Select all ' +
                   state.totalListings.toLocaleString() + ' listings</a>';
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
            'of ' + pg.total_pages.toLocaleString() + ' ' +
            (pg.total_pages === 1 ? 'page' : 'pages')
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
        $('#tkd-ls-kpi-edited').removeClass('skeleton').text(formatNumber(kpis.edited));
        $('#tkd-ls-kpi-categories').removeClass('skeleton').text(formatNumber(kpis.categories));
    }

    /* ── sort header indicators ──────────────────────────────── */

    function updateSortHeaders() {
        $dash.find('th.tkd-sortable').removeClass('sort-asc sort-desc');
        $dash.find('th.tkd-sortable[data-col="' + state.orderby + '"]')
            .addClass(state.order === 'ASC' ? 'sort-asc' : 'sort-desc');

        // Image priority is always the primary sort; reflect it visually
        // unless the user is explicitly sorting by has_image
        if (state.orderby !== 'has_image') {
            $dash.find('th.tkd-sortable[data-col="has_image"]').addClass('sort-asc');
        }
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

    function exportAll() {
        showNotice(turnkeydir_listings_params.i18n.preparing_export, 'info');
        $.ajax({
            url: turnkeydir_listings_params.ajax_url,
            type: 'POST',
            timeout: 120000,
            data: {
                action: 'turnkeydir_export_all_listings',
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
        showNotice(turnkeydir_listings_params.i18n.deleting, 'info');
        $.ajax({
            url: turnkeydir_listings_params.ajax_url,
            type: 'POST',
            data: {
                action: 'turnkeydir_delete_listings',
                listing_ids: ids,
                nonce: turnkeydir_listings_params.delete_nonce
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

    function bulkDeleteAll() {
        showNotice(turnkeydir_listings_params.i18n.deleting, 'info');
        $.ajax({
            url: turnkeydir_listings_params.ajax_url,
            type: 'POST',
            data: {
                action: 'turnkeydir_delete_all_listings',
                nonce: turnkeydir_listings_params.delete_nonce
            },
            success: function (res) {
                if (res.success) {
                    showNotice(res.data.message || turnkeydir_listings_params.i18n.delete_success, 'success');
                    clearGlobalSelect();
                    state.page = 1;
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

    /* ── helpers ──────────────────────────────────────────────── */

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

    function showNotice(msg, type) {
        var icon = type === 'success' ? 'yes-alt' : (type === 'error' ? 'warning' : 'info-outline');
        var html = '<div class="tkd-ls-notice tkd-ls-notice-' + type + '">' +
            '<span class="dashicons dashicons-' + icon + '"></span>' +
            '<span>' + msg + '</span>' +
            '<button class="tkd-ls-notice-dismiss" type="button"><span class="dashicons dashicons-no-alt"></span></button>' +
            '</div>';

        $notices.html(html);

        $notices.find('.tkd-ls-notice-dismiss').on('click', function () {
            $(this).closest('.tkd-ls-notice').fadeOut(200, function () { $(this).remove(); });
        });

        if (type !== 'error') {
            setTimeout(function () {
                $notices.find('.tkd-ls-notice').fadeOut(300, function () { $(this).remove(); });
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
        return div.innerHTML;
    }

    /* ── boot ────────────────────────────────────────────────── */

    $(document).ready(init);

})(jQuery);
