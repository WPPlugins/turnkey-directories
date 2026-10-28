<?php
/**
 * Manage Listings Dashboard Tab
 *
 * HTML shell for the listings management dashboard.
 * All data is loaded via AJAX by turnkeydir-listings-dashboard.js.
 *
 * @package TurnKey_Directories
 * @subpackage Admin/Partials
 * @since 2.0.6
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>

<div class="tkd-listings-dashboard" id="tkd-listings-dashboard">

    <!-- Notice Container -->
    <div id="tkd-ls-notices"></div>

    <!-- Header Bar -->
    <div class="tkd-analytics-header-bar">
        <div class="tkd-header-left">
            <h2><?php esc_html_e( 'Manage Listings', 'turnkey-directories' ); ?></h2>
            <p class="tkd-header-desc"><?php esc_html_e( 'View and manage all business listings in your directory.', 'turnkey-directories' ); ?></p>
        </div>
        <div class="tkd-header-actions">
            <?php
            // Starts the fast street-view search for listings never checked
            // (admin/js/turnkeydir-mapillary-progress.js). The outcome shows
            // in #tkd-ls-notices (turnkeydir-listings-dashboard.js, with a
            // link to the progress in Settings > Integrations).
            ?>
            <button type="button" class="tkd-btn-compact" id="tkd-ls-find-street" data-tkd-fast-start="missing"
                    title="<?php esc_attr_e( 'Look for street-view photos of the listings that have not been checked yet', 'turnkey-directories' ); ?>">
                <span class="dashicons dashicons-camera"></span>
                <?php esc_html_e( 'Find street-view photos', 'turnkey-directories' ); ?>
            </button>
            <button type="button" class="tkd-btn-compact" id="tkd-ls-export-all">
                <span class="dashicons dashicons-download"></span>
                <span class="tkd-ls-export-label"><?php esc_html_e( 'Export All', 'turnkey-directories' ); ?></span>
            </button>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=turnkeydir-add-listing' ) ); ?>" class="tkd-btn-compact tkd-btn-primary">
                <span class="dashicons dashicons-plus-alt2"></span>
                <?php esc_html_e( 'Add New Listing', 'turnkey-directories' ); ?>
            </a>
            <?php
            // Bulk CSV/XLSX import is a Pro add-on feature. Pro re-injects an
            // import button here via this action; Free shows only the manual
            // "Add New Listing" button above.
            do_action( 'turnkeydir_listings_tab_header_actions' );
            ?>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="tkd-ls-kpi-grid">
        <div class="tkd-ls-kpi-card tkd-ls-kpi-total">
            <div class="tkd-ls-kpi-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
            </div>
            <div class="tkd-ls-kpi-body">
                <div class="tkd-ls-kpi-label"><?php esc_html_e( 'Total Listings', 'turnkey-directories' ); ?></div>
                <div class="tkd-ls-kpi-value skeleton" id="tkd-ls-kpi-total">&nbsp;</div>
            </div>
        </div>
        <div class="tkd-ls-kpi-card tkd-ls-kpi-images">
            <div class="tkd-ls-kpi-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
            </div>
            <div class="tkd-ls-kpi-body">
                <div class="tkd-ls-kpi-label"><?php esc_html_e( 'With Images', 'turnkey-directories' ); ?></div>
                <div class="tkd-ls-kpi-value skeleton" id="tkd-ls-kpi-images">&nbsp;</div>
                <?php // Filled by the script: "Street view: N" (listings that show a street-view photo). ?>
                <div class="tkd-ls-kpi-sub" id="tkd-ls-kpi-street"></div>
            </div>
        </div>
        <div class="tkd-ls-kpi-card tkd-ls-kpi-edited">
            <div class="tkd-ls-kpi-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
            </div>
            <div class="tkd-ls-kpi-body">
                <div class="tkd-ls-kpi-label"><?php esc_html_e( 'Edited', 'turnkey-directories' ); ?></div>
                <div class="tkd-ls-kpi-value skeleton" id="tkd-ls-kpi-edited">&nbsp;</div>
            </div>
        </div>
        <div class="tkd-ls-kpi-card tkd-ls-kpi-categories">
            <div class="tkd-ls-kpi-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
            </div>
            <div class="tkd-ls-kpi-body">
                <div class="tkd-ls-kpi-label"><?php esc_html_e( 'Categories', 'turnkey-directories' ); ?></div>
                <div class="tkd-ls-kpi-value skeleton" id="tkd-ls-kpi-categories">&nbsp;</div>
            </div>
        </div>
    </div>

    <!-- Toolbar -->
    <div class="tkd-ls-toolbar">
        <div class="tkd-ls-toolbar-left">
            <div class="tkd-ls-search-wrap">
                <input type="text" id="tkd-ls-search" class="tkd-ls-search"
                       placeholder="<?php esc_attr_e( 'Search listings...', 'turnkey-directories' ); ?>">
            </div>
            <select id="tkd-ls-bulk-action" class="tkd-ls-select">
                <option value=""><?php esc_html_e( 'Bulk Actions', 'turnkey-directories' ); ?></option>
                <option value="export"><?php esc_html_e( 'Export Selected', 'turnkey-directories' ); ?></option>
                <option value="delete"><?php esc_html_e( 'Delete Selected', 'turnkey-directories' ); ?></option>
            </select>
            <button type="button" class="tkd-btn-compact" id="tkd-ls-bulk-apply"><?php esc_html_e( 'Apply', 'turnkey-directories' ); ?></button>
            <span id="tkd-ls-selected-count" class="tkd-ls-selected-count" style="display:none;"></span>
        </div>
        <div class="tkd-ls-toolbar-right">
            <button type="button" class="tkd-btn-compact" id="tkd-ls-filters-toggle">
                <span class="dashicons dashicons-filter"></span>
                <?php esc_html_e( 'Filters', 'turnkey-directories' ); ?>
                <span class="tkd-ls-filter-badge" id="tkd-ls-filter-count" style="display:none;"></span>
            </button>
        </div>
    </div>

    <!-- Collapsible Filters -->
    <div class="tkd-ls-filters" id="tkd-ls-filters">
        <div class="tkd-ls-filter-grid">
            <div class="tkd-ls-filter-group">
                <label for="tkd-ls-filter-category"><?php esc_html_e( 'Category', 'turnkey-directories' ); ?></label>
                <select id="tkd-ls-filter-category" class="tkd-ls-select">
                    <option value=""><?php esc_html_e( 'All', 'turnkey-directories' ); ?></option>
                </select>
            </div>
            <div class="tkd-ls-filter-group">
                <label for="tkd-ls-filter-country"><?php esc_html_e( 'Country', 'turnkey-directories' ); ?></label>
                <select id="tkd-ls-filter-country" class="tkd-ls-select">
                    <option value=""><?php esc_html_e( 'All', 'turnkey-directories' ); ?></option>
                </select>
            </div>
            <div class="tkd-ls-filter-group">
                <label for="tkd-ls-filter-state"><?php esc_html_e( 'State', 'turnkey-directories' ); ?></label>
                <select id="tkd-ls-filter-state" class="tkd-ls-select">
                    <option value=""><?php esc_html_e( 'All', 'turnkey-directories' ); ?></option>
                </select>
            </div>
            <div class="tkd-ls-filter-group">
                <label for="tkd-ls-filter-city"><?php esc_html_e( 'City', 'turnkey-directories' ); ?></label>
                <select id="tkd-ls-filter-city" class="tkd-ls-select">
                    <option value=""><?php esc_html_e( 'All', 'turnkey-directories' ); ?></option>
                </select>
            </div>
            <div class="tkd-ls-filter-group">
                <label for="tkd-ls-filter-status"><?php esc_html_e( 'Status', 'turnkey-directories' ); ?></label>
                <select id="tkd-ls-filter-status" class="tkd-ls-select">
                    <option value=""><?php esc_html_e( 'All', 'turnkey-directories' ); ?></option>
                    <option value="edited"><?php esc_html_e( 'Edited', 'turnkey-directories' ); ?></option>
                    <option value="default"><?php esc_html_e( 'Default', 'turnkey-directories' ); ?></option>
                    <option value="claimed"><?php esc_html_e( 'Claimed', 'turnkey-directories' ); ?></option>
                    <option value="sponsored"><?php esc_html_e( 'Sponsored', 'turnkey-directories' ); ?></option>
                    <option value="verified"><?php esc_html_e( 'Verified', 'turnkey-directories' ); ?></option>
                    <option value="boosted"><?php esc_html_e( 'Priority Boost', 'turnkey-directories' ); ?></option>
                </select>
            </div>
            <div class="tkd-ls-filter-group">
                <label for="tkd-ls-filter-image"><?php esc_html_e( 'Image', 'turnkey-directories' ); ?></label>
                <?php
                // The script adds the number of listings to each option
                // (data-label = the text without it). Short labels, so the
                // chosen one fits the box; the title says more.
                ?>
                <select id="tkd-ls-filter-image" class="tkd-ls-select">
                    <option value=""><?php esc_html_e( 'All', 'turnkey-directories' ); ?></option>
                    <option value="img_owner" data-label="<?php esc_attr_e( 'Owner\'s image', 'turnkey-directories' ); ?>" title="<?php esc_attr_e( 'An image chosen by you or by the business owner', 'turnkey-directories' ); ?>"><?php esc_html_e( 'Owner\'s image', 'turnkey-directories' ); ?></option>
                    <option value="img_street" data-label="<?php esc_attr_e( 'Street view', 'turnkey-directories' ); ?>" title="<?php esc_attr_e( 'Street-view photo', 'turnkey-directories' ); ?>"><?php esc_html_e( 'Street view', 'turnkey-directories' ); ?></option>
                    <option value="img_photo" data-label="<?php esc_attr_e( 'Imported photo', 'turnkey-directories' ); ?>" title="<?php esc_attr_e( 'Photo from imported data', 'turnkey-directories' ); ?>"><?php esc_html_e( 'Imported photo', 'turnkey-directories' ); ?></option>
                    <option value="img_none" data-label="<?php esc_attr_e( 'No image', 'turnkey-directories' ); ?>"><?php esc_html_e( 'No image', 'turnkey-directories' ); ?></option>
                    <option value="no_coords" data-label="<?php esc_attr_e( 'No location', 'turnkey-directories' ); ?>" title="<?php esc_attr_e( 'No map location, so no street-view photo can be found', 'turnkey-directories' ); ?>"><?php esc_html_e( 'No location', 'turnkey-directories' ); ?></option>
                </select>
            </div>
        </div>
        <div class="tkd-ls-filter-actions">
            <button type="button" class="tkd-btn-compact tkd-btn-primary" id="tkd-ls-filter-apply"><?php esc_html_e( 'Apply Filters', 'turnkey-directories' ); ?></button>
            <button type="button" class="tkd-btn-compact" id="tkd-ls-filter-reset"><?php esc_html_e( 'Reset', 'turnkey-directories' ); ?></button>
        </div>
    </div>

    <!-- Select All Banner -->
    <div class="tkd-ls-select-all-banner" id="tkd-ls-select-all-banner" style="display:none;"></div>

    <?php // Shown by the script while a column header sorts the table. ?>
    <p class="tkd-ls-sort-note" id="tkd-ls-sort-note" hidden>
        <?php esc_html_e( 'Paid listings stay first, then listings are grouped by image, as on your directory pages.', 'turnkey-directories' ); ?>
        <a href="#" id="tkd-ls-sort-default"><?php esc_html_e( 'Back to the default order', 'turnkey-directories' ); ?></a>
    </p>

    <!-- Table Card -->
    <div class="tkd-ls-table-card">
        <div class="tkd-ls-table-wrap">
            <table class="tkd-analytics-table" id="tkd-ls-table">
                <thead>
                    <tr>
                        <th class="tkd-ls-col-check"><input type="checkbox" id="tkd-ls-select-all"></th>
                        <th class="tkd-ls-col-name tkd-sortable" data-col="business_name"><?php esc_html_e( 'Business', 'turnkey-directories' ); ?></th>
                        <th class="tkd-ls-col-category tkd-sortable" data-col="business_niche"><?php esc_html_e( 'Category', 'turnkey-directories' ); ?></th>
                        <th class="tkd-ls-col-location tkd-sortable" data-col="city"><?php esc_html_e( 'Location', 'turnkey-directories' ); ?></th>
                        <th class="tkd-ls-col-image tkd-sortable" data-col="has_image"><?php esc_html_e( 'Image', 'turnkey-directories' ); ?></th>
                        <th class="tkd-ls-col-status tkd-sortable" data-col="is_edited"><?php esc_html_e( 'Status', 'turnkey-directories' ); ?></th>
                        <th class="tkd-ls-col-actions"><?php esc_html_e( 'Actions', 'turnkey-directories' ); ?></th>
                    </tr>
                </thead>
                <tbody id="tkd-ls-tbody">
                    <tr>
                        <td colspan="7" style="padding:0;">
                            <div class="tkd-ls-loading">
                                <span class="tkd-spinner"></span>
                                <?php esc_html_e( 'Loading listings...', 'turnkey-directories' ); ?>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="tkd-ls-pagination">
            <span class="tkd-ls-page-info" id="tkd-ls-page-info"></span>
            <div class="tkd-ls-page-links" id="tkd-ls-page-links"></div>
            <div class="tkd-ls-page-jump" id="tkd-ls-page-jump" style="display:none;">
                <label for="tkd-ls-jump-input"><?php esc_html_e( 'Go to page:', 'turnkey-directories' ); ?></label>
                <input type="number" id="tkd-ls-jump-input" class="tkd-ls-jump-input" min="1" value="1">
                <button type="button" class="tkd-btn-compact tkd-ls-jump-btn" id="tkd-ls-jump-btn">
                    <span class="dashicons dashicons-arrow-right-alt"></span>
                    <?php esc_html_e( 'Go', 'turnkey-directories' ); ?>
                </button>
                <span class="tkd-ls-page-total" id="tkd-ls-page-total"></span>
            </div>
        </div>
    </div>

</div>
