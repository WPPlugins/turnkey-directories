<?php
/**
 * Partial: Contact Information Card
 * 
 * Displays business contact information in a glass card design
 * 
 * Required variables:
 * @param string $phone - Business phone number
 * @param string $address_display - Formatted address
 * @param string $real_distance - Distance in miles/km
 * @param string $distance_km - Distance in km
 * @param string $city - City name
 * @param string $website - Business website URL
 * @param string $email - Business email address
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}
?>

<?php // Contact Information Glass Card ?>
<div class="glass-card-wrapper position-center">
    <div class="glass-card-top">
        <div class="glass-border-overlay-1"></div>
        <div class="glass-border-overlay-2"></div>
        <div class="glass-card-content">
            <div class="glass-section-header">
                <h3><i class="fas fa-address-book"></i> <?php esc_html_e('Contact Information', 'turnkey-directories'); ?></h3>
            </div>
            <div class="glass-section-content">
                <div class="glass-contact-grid">
                    <?php // Phone Number ?>
                    <?php if (!empty($phone)): ?>
                        <div class="glass-contact-item">
                            <i class="fas fa-phone"></i>
                            <a href="<?php echo esc_url('tel:' . preg_replace('/[^0-9+]/', '', $phone)); ?>"><?php echo esc_html($phone); ?></a>
                        </div>
                    <?php endif; ?>
                    
                    <?php // Address ?>
                    <?php if (!empty($address_display)): ?>
                        <div class="glass-contact-item">
                            <i class="fas fa-map-marker-alt"></i>
                            <span><?php echo esc_html($address_display); ?></span>
                        </div>
                    <?php endif; ?>
                    
                    <?php // Distance from Center ?>
                    <?php if (!empty($real_distance)): ?>
                        <div class="glass-contact-item glass-distance-item">
                            <i class="fas fa-location-arrow"></i>
                            <div class="glass-distance-content">
                                <span class="glass-distance-main"><?php echo esc_html($real_distance); ?> • <?php echo esc_html($distance_km); ?></span>
                                <span class="glass-distance-label"><?php
                                    /* translators: %s: city name */
                                    echo esc_html(sprintf(__('from %s center', 'turnkey-directories'), $city));
                                ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <?php // Website ?>
                    <?php if (!empty($website)): ?>
                        <div class="glass-contact-item">
                            <i class="fas fa-globe"></i>
                            <a href="<?php echo esc_url($website); ?>" target="_blank" rel="noopener"><?php echo esc_html(str_replace(['http://', 'https://'], '', $website)); ?></a>
                        </div>
                    <?php endif; ?>
                    
                    <?php // Email ?>
                    <?php if (!empty($email)): ?>
                        <div class="glass-contact-item">
                            <i class="fas fa-envelope"></i>
                            <a href="<?php echo esc_url('mailto:' . $email); ?>"><?php echo esc_html($email); ?></a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

