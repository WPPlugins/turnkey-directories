<?php
/**
 * Sitemap HTML View Template
 * Displays sitemap in a formatted, readable HTML table
 */

// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from TURNKEYDIR_Sitemap::render_sitemap_html(), so every variable in this file is method-local, never global.



$urls_data = isset($urls_data) ? $urls_data : array('urls' => array(), 'total' => 0, 'page' => 1, 'per_page' => 50, 'total_pages' => 1);
$stats = isset($stats) ? $stats : array('total_urls' => 0, 'last_generated' => 0);
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr(get_locale()); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php esc_html_e('Sitemap', 'turnkey-directories'); ?> - <?php echo esc_html(get_bloginfo('name')); ?></title>
    <?php
    // wp.org Plugin Check (NoInlineStyles): the page CSS that used to live in an
    // inline style here now ships in public/css/turnkeydir-sitemap-html.css. This page
    // renders standalone with wp_head removed, so the registered handle is
    // enqueued and printed explicitly here — mirroring the pagination-script
    // pattern at the foot of this template.
    wp_register_style( 'turnkeydir-sitemap-html', TURNKEYDIR_PLUGIN_URL . 'public/css/turnkeydir-sitemap-html.css', array(), TURNKEYDIR_VERSION );
    wp_enqueue_style( 'turnkeydir-sitemap-html' );
    wp_print_styles( 'turnkeydir-sitemap-html' );
    ?>
</head>
<body>
    <div class="sitemap-container">
        <div class="sitemap-header">
            <h1><?php esc_html_e('Sitemap', 'turnkey-directories'); ?></h1>
            <p><?php esc_html_e('Complete list of all pages in this directory', 'turnkey-directories'); ?></p>
            
            <div class="sitemap-stats">
                <div class="stat-item">
                    <span class="stat-label"><?php esc_html_e('Total Pages', 'turnkey-directories'); ?></span>
                    <span class="stat-value"><?php echo esc_html( number_format($stats['total_urls']) ); ?></span>
                </div>
                <div class="stat-item">
                    <span class="stat-label"><?php esc_html_e('Last Updated', 'turnkey-directories'); ?></span>
                    <span class="stat-value">
                        <?php 
                        if ($stats['last_generated']) {
                            /* translators: %s: time span, e.g. "3 hours". */
                            echo esc_html( sprintf( __('%s ago', 'turnkey-directories'), human_time_diff($stats['last_generated'], time()) ) );
                        } else {
                            esc_html_e('Never', 'turnkey-directories');
                        }
                        ?>
                    </span>
                </div>
            </div>
            
        </div>


        <?php
        // Directory pages (niche, country and state level) on the first page.
        $directory_pages = array();
        if (1 === (int) $urls_data['page'] && class_exists('TURNKEYDIR_Sitemap')) {
            foreach (TURNKEYDIR_Sitemap::location_urls() as $location) {
                $depth = count(array_filter(explode('/', trim((string) wp_parse_url($location['url'], PHP_URL_PATH), '/'))));
                if ($depth <= 3) {
                    $directory_pages[] = $location;
                }
                if (count($directory_pages) >= 300) {
                    break;
                }
            }
        }
        if (!empty($directory_pages)): ?>
            <table class="sitemap-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Directory Pages', 'turnkey-directories'); ?></th>
                        <th><?php esc_html_e('Last Modified', 'turnkey-directories'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($directory_pages as $location): ?>
                        <tr>
                            <td><div class="page-url"><a href="<?php echo esc_url($location['url']); ?>"><?php echo esc_html($location['url']); ?></a></div></td>
                            <td class="lastmod-cell"><?php echo $location['lastmod'] ? esc_html( date_i18n(get_option('date_format'), (int) $location['lastmod']) ) : ''; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <?php if (!empty($urls_data['urls'])): ?>
            <table class="sitemap-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Page Title & URL', 'turnkey-directories'); ?></th>
                        <th><?php esc_html_e('Last Modified', 'turnkey-directories'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($urls_data['urls'] as $item): 
                        $lastmod = isset($item['lastmod']) ? $item['lastmod'] : time();
                        $title = isset($item['title']) ? $item['title'] : $item['url'];
                        $url = isset($item['url']) ? $item['url'] : '';
                    ?>
                        <tr>
                            <td>
                                <div class="page-title">
                                    <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener">
                                        <?php echo esc_html($title); ?>
                                    </a>
                                </div>
                                <div class="page-url"><?php echo esc_html($url); ?></div>
                            </td>
                            <td class="lastmod-cell">
                                <?php 
                                if (is_numeric($lastmod)) {
                                    echo esc_html( date_i18n(get_option('date_format'), $lastmod) );
                                } else {
                                    echo esc_html($lastmod);
                                }
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if ($urls_data['total_pages'] > 1): 
                $page = $urls_data['page'];
                $per_page = $urls_data['per_page'];
                $total = $urls_data['total'];
                $total_pages = $urls_data['total_pages'];
                $start = (($page - 1) * $per_page) + 1;
                $end = min($start + count($urls_data['urls']) - 1, $total);
            ?>
                <div class="sitemap-pagination">
                    <?php /* Results Info */ ?>
                    <div class="sitemap-pagination-info">
                        <span class="sitemap-results-summary">
                            <?php /* translators: %s, %s, %s: dynamic value */ ?>
                            <?php printf( esc_html__('Showing %1$s-%2$s of %3$s results', 'turnkey-directories'), number_format($start), number_format($end), number_format($total)); ?>
                        </span>
                        
                        <?php /* Results Per Page Selector */ ?>
                        <div class="sitemap-per-page-selector">
                            <label for="sitemap-per-page"><?php esc_html_e('Show:', 'turnkey-directories'); ?></label>
                            <select id="sitemap-per-page" class="sitemap-per-page-select">
                                <option value="20" <?php selected($per_page, 20); ?>>20</option>
                                <option value="50" <?php selected($per_page, 50); ?>>50</option>
                                <option value="100" <?php selected($per_page, 100); ?>>100</option>
                            </select>
                            <span><?php esc_html_e('per page', 'turnkey-directories'); ?></span>
                        </div>
                    </div>
                    
                    <?php /* Main Pagination Controls */ ?>
                    <div class="sitemap-pagination-controls">
                        <?php if ($page > 1): ?>
                            <a href="<?php echo esc_url(home_url('/sitemap.html?page=1&per_page=' . $per_page)); ?>" class="sitemap-page-btn sitemap-first" title="<?php esc_html_e('First page', 'turnkey-directories'); ?>">
                                « <?php esc_html_e('First', 'turnkey-directories'); ?>
                            </a>
                            <a href="<?php echo esc_url(home_url('/sitemap.html?page=' . ($page - 1) . '&per_page=' . $per_page)); ?>" class="sitemap-page-btn sitemap-prev" title="<?php esc_html_e('Previous page', 'turnkey-directories'); ?>">
                                ‹ <?php esc_html_e('Prev', 'turnkey-directories'); ?>
                            </a>
                        <?php endif; ?>
                        
                        <div class="sitemap-page-numbers">
                            <?php
                            $start_page = max(1, $page - 2);
                            $end_page = min($total_pages, $page + 2);
                            
                            if ($start_page > 1): ?>
                                <a href="<?php echo esc_url(home_url('/sitemap.html?page=1&per_page=' . $per_page)); ?>" class="sitemap-page-num">1</a>
                                <?php if ($start_page > 2): ?>
                                    <span class="sitemap-page-dots">...</span>
                                <?php endif; ?>
                            <?php endif; ?>
                            
                            <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                                <?php if ($i == $page): ?>
                                    <?php /* translators: %d: dynamic value */ ?>
                                    <span class="sitemap-page-num active" title="<?php printf( esc_html__('Current page %d', 'turnkey-directories'), (int) $i); ?>"><?php echo esc_html( $i ); ?></span>
                                <?php else: ?>
                                    <?php /* translators: %d: dynamic value */ ?>
                                    <a href="<?php echo esc_url(home_url('/sitemap.html?page=' . $i . '&per_page=' . $per_page)); ?>" class="sitemap-page-num" title="<?php printf( esc_html__('Go to page %d', 'turnkey-directories'), (int) $i); ?>"><?php echo esc_html( $i ); ?></a>
                                <?php endif; ?>
                            <?php endfor; ?>
                            
                            <?php if ($end_page < $total_pages): ?>
                                <?php if ($end_page < $total_pages - 1): ?>
                                    <span class="sitemap-page-dots">...</span>
                                <?php endif; ?>
                                <a href="<?php echo esc_url(home_url('/sitemap.html?page=' . $total_pages . '&per_page=' . $per_page)); ?>" class="sitemap-page-num" title="<?php esc_html_e('Last page', 'turnkey-directories'); ?>"><?php echo esc_html( number_format($total_pages) ); ?></a>
                            <?php endif; ?>
                        </div>
                        
                        <?php if ($page < $total_pages): ?>
                            <a href="<?php echo esc_url(home_url('/sitemap.html?page=' . ($page + 1) . '&per_page=' . $per_page)); ?>" class="sitemap-page-btn sitemap-next" title="<?php esc_html_e('Next page', 'turnkey-directories'); ?>">
                                <?php esc_html_e('Next', 'turnkey-directories'); ?> ›
                            </a>
                            <a href="<?php echo esc_url(home_url('/sitemap.html?page=' . $total_pages . '&per_page=' . $per_page)); ?>" class="sitemap-page-btn sitemap-last" title="<?php esc_html_e('Last page', 'turnkey-directories'); ?>">
                                <?php esc_html_e('Last', 'turnkey-directories'); ?> »
                            </a>
                        <?php endif; ?>
                    </div>
                    
                    <?php /* Jump to Page Section */ ?>
                    <div class="sitemap-jump-to-page">
                        <div class="sitemap-jump-controls">
                            <label for="sitemap-jump-page"><?php esc_html_e('Go to page:', 'turnkey-directories'); ?></label>
                            <input type="number" id="sitemap-jump-page" class="sitemap-jump-input"
                                   min="1" max="<?php echo esc_html( $total_pages ); ?>" 
                                   value="<?php echo esc_attr( $page ); ?>" placeholder="<?php echo esc_attr( $page ); ?>"
                                   <?php /* translators: %d: dynamic value */ ?>
                                   title="<?php printf( esc_html__('Enter page number (1-%d)', 'turnkey-directories'), (int) $total_pages); ?>">
                            <button type="button" class="sitemap-jump-btn" title="<?php esc_html_e('Jump to specified page', 'turnkey-directories'); ?>">
                                → <?php esc_html_e('Go', 'turnkey-directories'); ?>
                            </button>
                        </div>
                        <?php /* translators: %s: dynamic value */ ?>
                        <span class="sitemap-page-total"><?php printf( esc_html__('of %s pages', 'turnkey-directories'), number_format($total_pages)); ?></span>
                    </div>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <p><?php esc_html_e('No URLs found in sitemap.', 'turnkey-directories'); ?></p>
        <?php endif; ?>
    </div>
    
    <?php
    // wp.org review: the sitemap pagination JS is enqueued and printed through
    // the WordPress script API (no literal script src — Plugin Check
    // NonEnqueuedScript). This page renders standalone with wp_footer removed,
    // so the registered handle is printed here explicitly.
    wp_register_script( 'turnkeydir-sitemap-html', TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-sitemap-html.js', array(), TURNKEYDIR_VERSION, false );
    wp_add_inline_script( 'turnkeydir-sitemap-html', turnkeydir_js_i18n_script( 'turnkeydirI18n', turnkeydir_js_i18n_strings() ), 'before' );
    wp_enqueue_script( 'turnkeydir-sitemap-html' );
    wp_print_scripts( 'turnkeydir-sitemap-html' );
    ?>
</body>
</html>
