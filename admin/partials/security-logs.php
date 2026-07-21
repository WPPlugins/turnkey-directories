<?php
/**
 * Security Logs Template
 * 
 * @package    Turnkey_Directories
 * @subpackage Turnkey_Directories/admin/partials
 */

// If accessed directly, exit
if (!defined('ABSPATH')) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// -- This file is included from a TURNKEYDIR_Core admin render method — method scope, not global.


// Verify admin access again
if (!TURNKEYDIR_Security::user_can_access('manage_options')) {
    wp_die( esc_html__('You do not have sufficient permissions to access this page.', 'turnkey-directories'));
}

// Process actions
if (isset($_POST['action']) && isset($_POST['_wpnonce'])) {
    if (wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'turnkeydir_security_action')) {
        $turnkeydir_sec_action = sanitize_key( wp_unslash( $_POST['action'] ) );
        switch ($turnkeydir_sec_action) {
            case 'clear_logs':
                update_option('turnkeydir_security_log', array());
                echo '<div class="notice notice-success"><p>' . esc_html__('Security logs cleared successfully.', 'turnkey-directories') . '</p></div>';
                $logs = array(); // Clear local copy
                break;
                
            case 'unblock_ip':
                if (isset($_POST['ip']) && filter_var(sanitize_text_field( wp_unslash( $_POST['ip'] ) ), FILTER_VALIDATE_IP)) {
                    $ip = sanitize_text_field( wp_unslash( $_POST['ip'] ) );
                    $blocked_ips = get_option('turnkeydir_blocked_ips', array());
                    $key = array_search($ip, $blocked_ips);
                    if ($key !== false) {
                        unset($blocked_ips[$key]);
                        update_option('turnkeydir_blocked_ips', array_values($blocked_ips));
                        /* translators: %s: dynamic value */
                        echo '<div class="notice notice-success"><p>' . sprintf( esc_html__('IP %s has been unblocked.', 'turnkey-directories'), esc_html( $ip ) ) . '</p></div>';
                        $blocked_ips = get_option('turnkeydir_blocked_ips', array()); // Refresh local copy
                    }
                }
                break;
                
            case 'block_ip':
                if (isset($_POST['manual_ip']) && !empty($_POST['manual_ip'])) {
                    $ip = sanitize_text_field( wp_unslash( $_POST['manual_ip'] ) );
                    if (filter_var($ip, FILTER_VALIDATE_IP)) {
                        if (TURNKEYDIR_Security::block_ip($ip, 'Manually blocked by admin')) {
                            /* translators: %s: dynamic value */
                            echo '<div class="notice notice-success"><p>' . sprintf( esc_html__('IP %s has been blocked.', 'turnkey-directories'), esc_html( $ip ) ) . '</p></div>';
                            $blocked_ips = get_option('turnkeydir_blocked_ips', array()); // Refresh local copy
                        } else {
                            echo '<div class="notice notice-error"><p>' . esc_html__('IP could not be blocked or is already blocked.', 'turnkey-directories') . '</p></div>';
                        }
                    } else {
                        echo '<div class="notice notice-error"><p>' . esc_html__('Invalid IP address format.', 'turnkey-directories') . '</p></div>';
                    }
                }
                break;
        }
    } else {
        echo '<div class="notice notice-error"><p>' . esc_html__('Security check failed.', 'turnkey-directories') . '</p></div>';
    }
}

// Get updated log data
if (!isset($logs)) {
    $logs = get_option('turnkeydir_security_log', array());
}

// Calculate metrics
$total_events = count($logs);
$suspicious_types = array();
$ip_count = array();
$recent_window = time() - (7 * DAY_IN_SECONDS); // Last 7 days

foreach ($logs as $entry) {
    // Count by type
    if (isset($entry['type'])) {
        if (!isset($suspicious_types[$entry['type']])) {
            $suspicious_types[$entry['type']] = 0;
        }
        $suspicious_types[$entry['type']]++;
    }
    
    // Count by IP
    if (isset($entry['ip'])) {
        if (!isset($ip_count[$entry['ip']])) {
            $ip_count[$entry['ip']] = 0;
        }
        $ip_count[$entry['ip']]++;
    }
}

// Sort IP count by highest
arsort($ip_count);

// Most active IPs (top 5)
$most_active_ips = array_slice($ip_count, 0, 5, true);
?>

<div class="wrap">
    <h1><?php esc_html_e('Security Logs', 'turnkey-directories'); ?></h1>
    
    <div class="notice notice-info">
        <p><?php esc_html_e('This page shows security-related events and blocked IPs. Use these logs to monitor and respond to potential security threats.', 'turnkey-directories'); ?></p>
    </div>
    
    <div class="tkd-security-dashboard">
        <!-- Security Metrics -->
        <div class="tkd-card tkd-security-metrics">
            <h2><?php esc_html_e('Security Metrics', 'turnkey-directories'); ?></h2>
            
            <div class="tkd-metrics-grid">
                <div class="tkd-metric">
                    <div class="tkd-metric-value"><?php echo esc_html( count($blocked_ips) ); ?></div>
                    <div class="tkd-metric-label"><?php esc_html_e('Blocked IPs', 'turnkey-directories'); ?></div>
                </div>
                
                <div class="tkd-metric">
                    <div class="tkd-metric-value"><?php echo esc_html( $total_events ); ?></div>
                    <div class="tkd-metric-label"><?php esc_html_e('Security Events', 'turnkey-directories'); ?></div>
                </div>
                
                <div class="tkd-metric">
                    <div class="tkd-metric-value"><?php echo (int) ( isset($suspicious_types['nonce_failure']) ? $suspicious_types['nonce_failure'] : 0 ); ?></div>
                    <div class="tkd-metric-label"><?php esc_html_e('CSRF Attempts', 'turnkey-directories'); ?></div>
                </div>

                <div class="tkd-metric">
                    <div class="tkd-metric-value"><?php echo (int) ( isset($suspicious_types['permission_denied']) ? $suspicious_types['permission_denied'] : 0 ); ?></div>
                    <div class="tkd-metric-label"><?php esc_html_e('Auth Violations', 'turnkey-directories'); ?></div>
                </div>
            </div>
            
            <!-- Security Actions -->
            <h3><?php esc_html_e('Security Actions', 'turnkey-directories'); ?></h3>
            <div class="tkd-security-actions">
                <form method="post">
                    <?php wp_nonce_field('turnkeydir_security_action'); ?>
                    <input type="hidden" name="action" value="clear_logs">
                    <button type="submit" class="tkd-btn-compact" data-tkd-confirm="<?php esc_attr_e('Are you sure you want to clear all security logs?', 'turnkey-directories'); ?>">
                        <?php esc_html_e('Clear Logs', 'turnkey-directories'); ?>
                    </button>
                </form>
                
                <form method="post" class="tkd-block-ip-form">
                    <?php wp_nonce_field('turnkeydir_security_action'); ?>
                    <input type="hidden" name="action" value="block_ip">
                    <input type="text" name="manual_ip" placeholder="<?php esc_attr_e('Enter IP to block', 'turnkey-directories'); ?>">
                    <button type="submit" class="tkd-btn-compact tkd-btn-primary">
                        <?php esc_html_e('Block IP', 'turnkey-directories'); ?>
                    </button>
                </form>
            </div>
        </div>
        
        <!-- Most Active IPs -->
        <div class="tkd-card tkd-active-ips">
            <h2><?php esc_html_e('Most Active IPs', 'turnkey-directories'); ?></h2>
            
            <?php if (!empty($most_active_ips)): ?>
                <table class="widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('IP Address', 'turnkey-directories'); ?></th>
                            <th><?php esc_html_e('Event Count', 'turnkey-directories'); ?></th>
                            <th><?php esc_html_e('Status', 'turnkey-directories'); ?></th>
                            <th><?php esc_html_e('Actions', 'turnkey-directories'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($most_active_ips as $ip => $count): ?>
                            <tr>
                                <td><?php echo esc_html($ip); ?></td>
                                <td><?php echo esc_html($count); ?></td>
                                <td>
                                    <?php 
                                    if (in_array($ip, $blocked_ips)) {
                                        echo '<span class="tkd-status tkd-blocked">' . esc_html__('Blocked', 'turnkey-directories') . '</span>';
                                    } else {
                                        echo '<span class="tkd-status tkd-active">' . esc_html__('Active', 'turnkey-directories') . '</span>';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php if (in_array($ip, $blocked_ips)): ?>
                                        <form method="post" style="display:inline;">
                                            <?php wp_nonce_field('turnkeydir_security_action'); ?>
                                            <input type="hidden" name="action" value="unblock_ip">
                                            <input type="hidden" name="ip" value="<?php echo esc_attr($ip); ?>">
                                            <button type="submit" class="tkd-btn-compact"><?php esc_html_e('Unblock', 'turnkey-directories'); ?></button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post" style="display:inline;">
                                            <?php wp_nonce_field('turnkeydir_security_action'); ?>
                                            <input type="hidden" name="action" value="block_ip">
                                            <input type="hidden" name="manual_ip" value="<?php echo esc_attr($ip); ?>">
                                            <button type="submit" class="tkd-btn-compact"><?php esc_html_e('Block', 'turnkey-directories'); ?></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p><?php esc_html_e('No suspicious IP activity detected yet.', 'turnkey-directories'); ?></p>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Blocked IPs -->
    <div class="tkd-card">
        <h2><?php esc_html_e('Blocked IPs', 'turnkey-directories'); ?></h2>
        
        <?php if (!empty($blocked_ips)): ?>
            <table class="widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('IP Address', 'turnkey-directories'); ?></th>
                        <th><?php esc_html_e('Blocked On', 'turnkey-directories'); ?></th>
                        <th><?php esc_html_e('Reason', 'turnkey-directories'); ?></th>
                        <th><?php esc_html_e('Actions', 'turnkey-directories'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($block_log as $entry): ?>
                        <tr>
                            <td><?php echo esc_html($entry['ip']); ?></td>
                            <td><?php echo esc_html($entry['time']); ?></td>
                            <td><?php echo esc_html($entry['reason']); ?></td>
                            <td>
                                <form method="post">
                                    <?php wp_nonce_field('turnkeydir_security_action'); ?>
                                    <input type="hidden" name="action" value="unblock_ip">
                                    <input type="hidden" name="ip" value="<?php echo esc_attr($entry['ip']); ?>">
                                    <button type="submit" class="tkd-btn-compact"><?php esc_html_e('Unblock', 'turnkey-directories'); ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p><?php esc_html_e('No IP addresses are currently blocked.', 'turnkey-directories'); ?></p>
        <?php endif; ?>
    </div>
    
    <!-- Recent Suspicious Activity -->
    <div class="tkd-card">
        <h2><?php esc_html_e('Recent Suspicious Activity', 'turnkey-directories'); ?></h2>
        
        <?php if (!empty($logs)): ?>
            <table class="widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Time', 'turnkey-directories'); ?></th>
                        <th><?php esc_html_e('IP Address', 'turnkey-directories'); ?></th>
                        <th><?php esc_html_e('User ID', 'turnkey-directories'); ?></th>
                        <th><?php esc_html_e('Event Type', 'turnkey-directories'); ?></th>
                        <th><?php esc_html_e('URI', 'turnkey-directories'); ?></th>
                        <th><?php esc_html_e('Details', 'turnkey-directories'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    // Show only the last 50 events to avoid overwhelming the page
                    $recent_logs = array_slice($logs, -50);
                    foreach ($recent_logs as $entry): 
                    ?>
                        <tr>
                            <td><?php echo esc_html($entry['time']); ?></td>
                            <td><?php echo esc_html($entry['ip']); ?></td>
                            <td><?php echo esc_html($entry['user_id']); ?></td>
                            <td><?php echo esc_html($entry['type']); ?></td>
                            <td title="<?php echo esc_attr($entry['request_uri']); ?>">
                                <?php echo esc_html(substr($entry['request_uri'], 0, 30) . (strlen($entry['request_uri']) > 30 ? '...' : '')); ?>
                            </td>
                            <td>
                                <?php if (!empty($entry['data'])): ?>
                                    <a href="#" class="tkd-view-details" data-details="<?php echo esc_attr( wp_json_encode( $entry['data'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?>">
                                        <?php esc_html_e('View', 'turnkey-directories'); ?>
                                    </a>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p><?php esc_html_e('No suspicious activity has been logged.', 'turnkey-directories'); ?></p>
        <?php endif; ?>
    </div>
    
    <!-- Details Modal -->
    <div id="tkd-details-modal" class="tkd-modal">
        <div class="tkd-modal-content">
            <span class="tkd-modal-close">&times;</span>
            <h3><?php esc_html_e('Event Details', 'turnkey-directories'); ?></h3>
            <pre id="tkd-details-content"></pre>
        </div>
    </div>
</div>

<?php
// wp.org Plugin Check (NoInlineStyles): the security-dashboard / modal CSS that
// used to live in an inline style here now ships in admin/css/turnkeydir-admin-extracted.css,
// enqueued on all TurnkeyDir admin pages by TURNKEYDIR_Admin::enqueue_styles().
wp_enqueue_script( 'turnkeydir-security-logs', TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-security-logs.js', array( 'jquery' ), TURNKEYDIR_VERSION, true );
?>
