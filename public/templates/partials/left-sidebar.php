<?php
/**
 * Partial: Left Sidebar Ad Banner
 *
 * Renders the left sidebar ad zone via the turnkeydir_listing_ad_zone action.
 * The Pro add-on attaches the banner renderer (and the per-listing ad_free
 * exemption); in Free no callback is attached, so this outputs nothing.
 *
 * Expected variables from the including template:
 * @param bool   $left_sidebar_enabled
 * @param string $text_color
 */

if (!defined('ABSPATH')) {
    exit;
}

?>

<!-- Left Sidebar Panel -->
<?php if ($left_sidebar_enabled): ?>
    <?php do_action('turnkeydir_listing_ad_zone', 'sidebar_left', isset($listing_id) ? $listing_id : 0, $text_color); ?>
<?php elseif ($right_sidebar_enabled): ?>
    <div class="glass-ad-sidebar-left tkd-sidebar-spacer" aria-hidden="true" style="visibility:hidden;width:300px;max-width:300px;min-height:600px;flex-shrink:0;flex-grow:0;order:1;pointer-events:none;"></div>
<?php endif; ?>
