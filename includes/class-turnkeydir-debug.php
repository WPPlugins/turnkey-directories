<?php

/**
 * Debug Helper Functions
 * 
 * Provides conditional debug logging based on TURNKEYDIR_DEBUG constant
 * 
 * @package TurnkeyDir
 * @since 2.0.1
 */

// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


if (!function_exists('turnkeydir_debug_log')) {
    /**
     * Log a debug message (only when TURNKEYDIR_DEBUG is enabled)
     * 
     * @param string $message The message to log
     * @param mixed $data Optional data to log (will be converted to string)
     */
    function turnkeydir_debug_log($message, $data = null) {
        if (!defined('TURNKEYDIR_DEBUG') || !TURNKEYDIR_DEBUG) {
            return;
        }
        
        if ($data !== null) {
            if (is_array($data) || is_object($data)) {
                $data = print_r($data, true); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- diagnostic helper, gated on TURNKEYDIR_DEBUG above
            }
            $message .= ': ' . $data;
        }
        
        error_log('[TurnkeyDir] ' . $message); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
    }
}

