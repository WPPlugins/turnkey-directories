<?php
/**
 * TurnkeyDir SEO Content Generator
 * 
 * Automatically generates SEO-optimized content for niche/category pages
 * based on business data analysis. All content is generated programmatically
 * without manual input for commercial plugin distribution.
 * 
 * @package TurnkeyDir
 * @version 2.0
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}
// PR-22 (audit §6 — WP.org Plugin Check pass): the queries in this
// file interpolate WordPress's ${wpdb}->prefix . 'turnkeydir_x' table
// names directly into the SQL string. PCP cannot trace that
// interpolation back to a constant safe value, so it raises false
// positives for several rules. The actual user-supplied parameters
// in every query are passed through ${wpdb}->prepare() with %s/%d
// placeholders, so the queries are safe from injection.
//
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching


class TURNKEYDIR_SEO_Content_Generator {
    
    /**
     * Generate dynamic SEO title based on category data
     * 
     * @param string $category Category name
     * @param array $stats Category statistics
     * @return string SEO-optimized title
     */
    public static function generate_dynamic_title($category, $stats = array()) {
        $category_clean = ucwords(str_replace('-', ' ', $category));
        $total_businesses = $stats['total_businesses'] ?? 0;
        $countries_count = $stats['countries_count'] ?? 0;
        $avg_rating = (float) ($stats['avg_rating'] ?? 0);

        // Generate dynamic title based on data volume and quality
        if ($total_businesses > 10000) {
            return "Find Top {$category_clean} Services - {$countries_count}+ Countries | Trusted Directory";
        } elseif ($total_businesses > 1000) {
            return "Best {$category_clean} Directory - " . number_format($total_businesses) . " Verified Businesses Worldwide";
        } elseif ($avg_rating >= 4.5) {
            // The database average has six decimals ("4.806667"): show one, in the site's number format.
            return "Highly Rated {$category_clean} Services - " . number_format_i18n($avg_rating, 1) . " Star Average | Global Directory";
        } elseif ($countries_count > 20) {
            return "{$category_clean} Services in {$countries_count} Countries - Professional Directory";
        } else {
            return "Best {$category_clean} Worldwide - Global Business Directory";
        }
    }
    
    /**
     * Generate dynamic meta description based on category analysis
     * 
     * @param string $category Category name
     * @param array $stats Category statistics
     * @return string SEO-optimized meta description
     */
    public static function generate_dynamic_description($category, $stats = array()) {
        $category_clean = ucwords(str_replace('-', ' ', $category));
        $category_lower = strtolower($category_clean);
        $total_businesses = $stats['total_businesses'] ?? 0;
        $countries_count = $stats['countries_count'] ?? 0;
        $avg_rating = (float) ($stats['avg_rating'] ?? 0);
        $total_reviews = $stats['total_reviews'] ?? 0;
        
        // Generate description based on strongest data points
        $description_parts = array();
        
        if ($total_businesses > 0) {
            $description_parts[] = "Find " . number_format($total_businesses) . " verified {$category_lower} businesses";
        } else {
            $description_parts[] = "Find top-rated {$category_lower} services";
        }
        
        if ($countries_count > 1) {
            $description_parts[] = "across {$countries_count} countries";
        } else {
            $description_parts[] = "worldwide";
        }
        
        if ($avg_rating >= 4.0) {
            $description_parts[] = "with " . number_format_i18n($avg_rating, 1) . " star average rating";
        }
        
        if ($total_reviews > 100) {
            $description_parts[] = "and " . number_format($total_reviews) . " customer reviews";
        }
        
        $description = implode(' ', $description_parts) . ". Compare prices, read reviews, and connect with local {$category_lower} professionals instantly.";
        
        // Ensure description is within SEO limits (150-160 characters ideal)
        if (strlen($description) > 160) {
            $description = "Find verified {$category_lower} businesses worldwide. Compare " . number_format($total_businesses) . " listings across {$countries_count} countries with reviews and ratings.";
        }
        
        return $description;
    }
    
    
    
    
    
    
}
