<?php
/**
 * Partial: Right Sidebar Ad Banner
 *
 * Renders the right sidebar ad zone via the turnkeydir_listing_ad_zone action.
 * The Pro add-on attaches the banner renderer (and the per-listing ad_free
 * exemption); in Free no callback is attached, so this outputs nothing.
 *
 * Expected variables from the including template:
 * @param bool   $right_sidebar_enabled
 * @param string $text_color
 */

if (!defined('ABSPATH')) {
    exit;
}

?>

<!-- Right Sidebar Panel -->
<?php if ($right_sidebar_enabled): ?>
    <?php do_action('turnkeydir_listing_ad_zone', 'sidebar_right', isset($listing_id) ? $listing_id : 0, $text_color); ?>
<?php elseif ($left_sidebar_enabled): ?>
    <div class="glass-ad-sidebar-right tkd-sidebar-spacer" aria-hidden="true" style="visibility:hidden;width:300px;max-width:300px;min-height:600px;flex-shrink:0;flex-grow:0;order:3;pointer-events:none;"></div>
<?php endif; ?>
