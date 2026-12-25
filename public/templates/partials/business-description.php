<?php
/**
 * Partial: Business Description Card
 * 
 * Displays business "About" section with read more/less functionality
 * 
 * Required variables:
 * @param string $display_content - Business description text
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}
?>

<?php // About Business glass card. ?>
<div class="glass-card-wrapper compact-card position-center glass-about-card">
    <div class="glass-card-top">
        <div class="glass-border-overlay-1"></div>
        <div class="glass-border-overlay-2"></div>
        <div class="glass-card-content">
            <div class="glass-section-header">
                <h3><i class="fas fa-info-circle"></i> <?php esc_html_e('About This Business', 'turnkey-directories'); ?></h3>
            </div>
            <div class="glass-section-content">
                <div class="glass-about-text" id="glass-about-text">
                    <?php 
                    // SECURITY FIX: Ensure proper escaping for all output
                    // Allow HTML but sanitize. Empty lines become paragraphs.
                    $turnkeydir_bd_text_content = wpautop(wp_kses_post(trim((string) $display_content)));
                    $turnkeydir_bd_char_limit = 300; // Limit to 300 characters

                    // For preview, strip HTML and truncate. The ends of
                    // paragraphs and lines stay, as line breaks.
                    // PR-20 (audit §6, strip_tags ERROR): wp_strip_all_tags() is
                    // the WordPress-blessed alternative; it also strips script
                    // and style blocks before counting / previewing.
                    $turnkeydir_bd_text_preview = preg_replace(
                        array('#<br\s*/?>\s*#i', '#</(?:p|div|h[1-6]|ul|ol|blockquote|table)>#i', '#</(?:li|tr)>\s*#i'),
                        array("\n", "$0\n\n", "$0\n"),
                        $turnkeydir_bd_text_content
                    );
                    $turnkeydir_bd_text_preview = html_entity_decode(wp_strip_all_tags((string) $turnkeydir_bd_text_preview), ENT_QUOTES, 'UTF-8');
                    $turnkeydir_bd_text_preview = trim((string) preg_replace('/[ \t]*\n\s*\n\s*/', "\n\n", $turnkeydir_bd_text_preview));
                    $turnkeydir_bd_is_long = mb_strlen($turnkeydir_bd_text_preview) > $turnkeydir_bd_char_limit;
                    $turnkeydir_bd_truncated_text = $turnkeydir_bd_is_long ? rtrim(mb_substr($turnkeydir_bd_text_preview, 0, $turnkeydir_bd_char_limit)) . '...' : $turnkeydir_bd_text_preview;
                    ?>
                    <div class="glass-text-preview"><?php echo wp_kses_post(wpautop(esc_html($turnkeydir_bd_truncated_text))); ?></div>
                    <?php if ($turnkeydir_bd_is_long): ?>
                        <div class="glass-text-full" style="display: none;"><?php echo wp_kses_post($turnkeydir_bd_text_content); ?></div>
                        <?php // Click handling: turnkeydir-bundle.js delegates '.glass-read-more-btn' clicks. ?>
                        <button type="button" class="glass-read-more-btn" aria-expanded="false">
                            <span class="read-more-text"><?php esc_html_e('Read more', 'turnkey-directories'); ?></span>
                            <span class="read-less-text" style="display: none;"><?php esc_html_e('Read less', 'turnkey-directories'); ?></span>
                            <i class="fas fa-chevron-down glass-chevron"></i>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

