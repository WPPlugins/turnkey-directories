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
        $avg_rating = $stats['avg_rating'] ?? 0;
        
        // Generate dynamic title based on data volume and quality
        if ($total_businesses > 10000) {
            return "Find Top {$category_clean} Services - {$countries_count}+ Countries | Trusted Directory";
        } elseif ($total_businesses > 1000) {
            return "Best {$category_clean} Directory - " . number_format($total_businesses) . " Verified Businesses Worldwide";
        } elseif ($avg_rating >= 4.5) {
            return "Highly Rated {$category_clean} Services - {$avg_rating} Star Average | Global Directory";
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
        $avg_rating = $stats['avg_rating'] ?? 0;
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
            $description_parts[] = "with " . number_format($avg_rating, 1) . " star average rating";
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
    
    /**
     * Generate FAQ section with schema markup
     * 
     * @param string $category Category name
     * @param array $stats Category statistics
     * @return array FAQ data with questions and answers
     */
    public static function generate_faq_section($category, $stats = array()) {
        $category_clean = ucwords(str_replace('-', ' ', $category));
        $category_lower = strtolower($category_clean);
        $total_businesses = $stats['total_businesses'] ?? 0;
        $countries_count = $stats['countries_count'] ?? 0;
        $avg_rating = $stats['avg_rating'] ?? 0;
        
        $faqs = array();
        
        // FAQ 1: How many businesses
        $faqs[] = array(
            'question' => "How many {$category_lower} businesses are listed in this directory?",
            'answer' => "Our directory features " . number_format($total_businesses) . " verified {$category_lower} businesses across {$countries_count} countries. We continuously update our listings to ensure you have access to the most current information and newest businesses in your area."
        );
        
        // FAQ 2: Quality and ratings
        if ($avg_rating > 0) {
            $faqs[] = array(
                'question' => "What is the average rating for {$category_lower} services?",
                'answer' => "The average rating for {$category_lower} businesses in our directory is " . number_format($avg_rating, 1) . " out of 5 stars. We only feature businesses with verified reviews and ratings to help you make informed decisions when choosing a service provider."
            );
        }
        
        // FAQ 3: Geographic coverage
        $faqs[] = array(
            'question' => "Which countries have {$category_lower} listings?",
            'answer' => "We have {$category_lower} business listings in {$countries_count} countries worldwide. Our global directory includes major metropolitan areas as well as smaller cities and towns, ensuring comprehensive coverage wherever you need {$category_lower} services."
        );
        
        // FAQ 4: How to find the best service
        $faqs[] = array(
            'question' => "How do I find the best {$category_lower} near me?",
            'answer' => "Use our advanced search filters to find {$category_lower} services by location, rating, and customer reviews. You can sort results by highest rated, most reviews, or nearest to your location. Each listing includes contact information and customer feedback."
        );

        // FAQ 5: Verification process
        $faqs[] = array(
            'question' => "Are the {$category_lower} businesses verified?",
            'answer' => "Listing details are curated from public business information. Some businesses have confirmed their details with the directory and carry a verified badge on their listing page; others have not yet been verified."
        );
        
        // FAQ 6: Cost and pricing
        $faqs[] = array(
            'question' => "Is it free to search for {$category_lower} services?",
            'answer' => "Yes, searching our {$category_lower} directory is completely free. You can browse all listings, read reviews, compare services, and contact businesses directly at no cost. We provide this service to help connect customers with quality {$category_lower} professionals."
        );
        
        return $faqs;
    }
    
    /**
     * Generate statistical insights content
     * 
     * @param string $category Category name
     * @param array $stats Category statistics
     * @return array Statistical insights
     */
    public static function generate_statistical_insights($category, $stats = array()) {
        $category_clean = ucwords(str_replace('-', ' ', $category));
        $category_lower = strtolower($category_clean);
        
        $insights = array();

        // Plain factual summaries of what the directory actually stores —
        // no market/quality editorializing (that read as fabricated analysis).

        if (isset($stats['total_businesses']) && $stats['total_businesses'] > 0) {
            $insights['market_size'] = array(
                'title' => 'Listings',
                'content' => "This directory currently lists " . number_format($stats['total_businesses']) . " {$category_lower} businesses."
            );
        }

        if (isset($stats['countries_count']) && $stats['countries_count'] > 0) {
            $insights['geographic'] = array(
                'title' => 'Geographic Coverage',
                'content' => "The {$category_lower} listings span {$stats['countries_count']} countries, averaging " . number_format($stats['total_businesses'] / $stats['countries_count']) . " businesses per country."
            );
        }

        if (isset($stats['avg_rating']) && $stats['avg_rating'] > 0) {
            $insights['quality'] = array(
                'title' => 'Average Rating',
                'content' => "The average customer rating across {$category_lower} listings in this directory is " . number_format($stats['avg_rating'], 1) . " out of 5 stars."
            );
        }

        if (isset($stats['total_reviews']) && $stats['total_reviews'] > 0) {
            $insights['engagement'] = array(
                'title' => 'Customer Reviews',
                'content' => "Listings in this category carry a combined " . number_format($stats['total_reviews']) . " customer reviews."
            );
        }

        return $insights;
    }
    
    /**
     * Get popular locations for a category
     * 
     * @param string $category Category name
     * @param int $limit Number of locations to return
     * @return array Popular locations with statistics
     */
    public static function get_popular_locations($category, $limit = 8) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $category_db = str_replace('-', ' ', $category);
        
        // Get top countries by business count
        $popular_countries = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                country,
                COUNT(*) as business_count,
                AVG(rating) as avg_rating,
                SUM(CASE WHEN sponsored = 1 THEN 1 ELSE 0 END) as featured_count
             FROM {$table_name} 
             WHERE business_niche = %s 
             AND country IS NOT NULL AND country != ''
             GROUP BY country 
             ORDER BY business_count DESC, avg_rating DESC 
             LIMIT %d",
            $category_db,
            $limit
        ));
        
        // Get top states/regions
        $popular_states = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                CONCAT(state, ', ', country) as location,
                state,
                country,
                COUNT(*) as business_count,
                AVG(rating) as avg_rating
             FROM {$table_name} 
             WHERE business_niche = %s 
             AND state IS NOT NULL AND state != ''
             AND country IS NOT NULL AND country != ''
             GROUP BY state, country
             ORDER BY business_count DESC, avg_rating DESC 
             LIMIT %d",
            $category_db,
            $limit
        ));
        
        // Get top cities
        $popular_cities = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                CONCAT(city, ', ', state, ', ', country) as location,
                city,
                state, 
                country,
                COUNT(*) as business_count,
                AVG(rating) as avg_rating
             FROM {$table_name} 
             WHERE business_niche = %s 
             AND city IS NOT NULL AND city != ''
             AND state IS NOT NULL AND state != ''
             AND country IS NOT NULL AND country != ''
             GROUP BY city, state, country
             ORDER BY business_count DESC, avg_rating DESC 
             LIMIT %d",
            $category_db,
            $limit
        ));
        
        return array(
            'countries' => $popular_countries,
            'states' => $popular_states,
            'cities' => $popular_cities
        );
    }
    
    /**
     * Discover related services/categories
     * 
     * @param string $category Current category
     * @return array Related categories with business counts
     */
    public static function get_related_services($category) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $category_db = str_replace('-', ' ', $category);
        
        // Define related service mappings
        $service_groups = array(
            'plumber' => array('electrician', 'contractor', 'hvac', 'handyman'),
            'electrician' => array('plumber', 'contractor', 'hvac', 'solar installer'),
            'contractor' => array('plumber', 'electrician', 'architect', 'builder'),
            'restaurant' => array('catering', 'food truck', 'bakery', 'cafe'),
            'dentist' => array('orthodontist', 'oral surgeon', 'periodontist', 'doctor'),
            'lawyer' => array('attorney', 'legal advisor', 'paralegal', 'notary'),
            'doctor' => array('dentist', 'pediatrician', 'surgeon', 'specialist'),
            'mechanic' => array('auto repair', 'tire shop', 'auto parts', 'body shop')
        );
        
        $category_key = strtolower(str_replace(' ', '', $category_db));
        $related_keywords = $service_groups[$category_key] ?? array();
        
        if (empty($related_keywords)) {
            // Fallback: find categories that appear in same geographic areas
            $related_services = $wpdb->get_results($wpdb->prepare(
                "SELECT 
                    business_niche,
                    COUNT(*) as business_count,
                    AVG(rating) as avg_rating
                 FROM {$table_name} 
                 WHERE business_niche != %s
                 AND country IN (
                     SELECT DISTINCT country 
                     FROM {$table_name} 
                     WHERE business_niche = %s
                     LIMIT 10
                 )
                 GROUP BY business_niche
                 ORDER BY business_count DESC
                 LIMIT 6",
                $category_db,
                $category_db
            ));
        } else {
            // Use predefined related services
            $keywords_placeholders = implode(',', array_fill(0, count($related_keywords), '%s'));
            $related_services = $wpdb->get_results($wpdb->prepare(
                "SELECT 
                    business_niche,
                    COUNT(*) as business_count,
                    AVG(rating) as avg_rating
                 FROM {$table_name} 
                 WHERE business_niche IN ({$keywords_placeholders})
                 GROUP BY business_niche
                 ORDER BY business_count DESC
                 LIMIT 6",
                ...$related_keywords
            ));
        }
        
        return $related_services ?: array();
    }
    
    /**
     * Generate comprehensive schema markup for category pages
     * 
     * @param string $category Category name
     * @param array $stats Category statistics
     * @param array $faqs FAQ data
     * @return array Complete schema markup
     */
    public static function generate_comprehensive_schema($category, $stats, $faqs = array()) {
        $category_clean = ucwords(str_replace('-', ' ', $category));
        $category_lower = strtolower($category_clean);
        $current_url = home_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
        
        $schemas = array();
        
        // Main Organization/Service schema
        $schemas['organization'] = array(
            '@context' => 'https://schema.org',
            '@type' => 'Service',
            'name' => "{$category_clean} Directory Services",
            'description' => "Comprehensive directory of {$category_lower} businesses worldwide with reviews, ratings, and contact information.",
            'url' => $current_url,
            'provider' => array(
                '@type' => 'Organization',
                'name' => get_bloginfo('name'),
                'url' => home_url('/')
            ),
            'areaServed' => array(
                '@type' => 'Place',
                'name' => 'Worldwide'
            ),
            'hasOfferCatalog' => array(
                '@type' => 'OfferCatalog',
                'name' => "{$category_clean} Business Listings",
                'itemListElement' => array(
                    '@type' => 'Offer',
                    'itemOffered' => array(
                        '@type' => 'Service',
                        'name' => "{$category_clean} Services"
                    )
                )
            )
        );
        
        /* aggregateRating removed: it filled ratingCount with the total
           BUSINESS count because no real rating count is aggregated —
           structured data must not substitute proxies. */

        // FAQ Schema
        if (!empty($faqs)) {
            $faq_items = array();
            foreach ($faqs as $faq) {
                $faq_items[] = array(
                    '@type' => 'Question',
                    'name' => $faq['question'],
                    'acceptedAnswer' => array(
                        '@type' => 'Answer',
                        'text' => $faq['answer']
                    )
                );
            }
            
            $schemas['faq'] = array(
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => $faq_items
            );
        }
        
        // Website schema
        $schemas['website'] = array(
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => get_bloginfo('name'),
            'url' => home_url('/'),
            'potentialAction' => array(
                '@type' => 'SearchAction',
                'target' => array(
                    '@type' => 'EntryPoint',
                    'urlTemplate' => $current_url . '?search={search_term_string}'
                ),
                'query-input' => 'required name=search_term_string'
            )
        );
        
        // Breadcrumb schema
        $schemas['breadcrumb'] = array(
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array(
                array(
                    '@type' => 'ListItem',
                    'position' => 1,
                    'name' => 'Home',
                    'item' => home_url('/')
                ),
                array(
                    '@type' => 'ListItem',
                    'position' => 2,
                    'name' => $category_clean,
                    'item' => $current_url
                )
            )
        );

        // PR-11c (audit §4 Medium): the audit explicitly requires
        // category / niche pages to emit a `CollectionPage` whose
        // `mainEntity` is an `ItemList`. The existing `Service`
        // schema above is preserved (it's useful for service-area
        // markup) but Google's structured-data tooling expects
        // CollectionPage for directory pages — so we add it as a
        // separate sibling graph node.
        //
        // The ItemList is intentionally lightweight: we list the most
        // popular countries that have listings in this category as
        // sub-collections, instead of inlining hundreds of business
        // nodes (which inflates page weight and risks being flagged
        // as spam by Google for review-rich listings the user hasn't
        // visited).
        $top_countries = array();
        if (isset($stats['popular_countries']) && is_array($stats['popular_countries'])) {
            $position = 1;
            foreach (array_slice($stats['popular_countries'], 0, 10) as $country_row) {
                $name = is_array($country_row) ? ($country_row['name'] ?? '') : (string) $country_row;
                if ($name === '') {
                    continue;
                }
                $top_countries[] = array(
                    '@type'    => 'ListItem',
                    'position' => $position,
                    'name'     => $name,
                );
                $position++;
            }
        }

        $schemas['collection_page'] = array(
            '@context'  => 'https://schema.org',
            '@type'     => 'CollectionPage',
            'name'      => sprintf(
                /* translators: %s: category / niche name */
                __('%s Directory', 'turnkey-directories'),
                $category_clean
            ),
            'url'       => $current_url,
            'isPartOf'  => array(
                '@type' => 'WebSite',
                'url'   => home_url('/'),
                'name'  => get_bloginfo('name'),
            ),
            'mainEntity' => array(
                '@type'           => 'ItemList',
                'name'            => sprintf(
                    /* translators: %s: category / niche name */
                    __('%s by Country', 'turnkey-directories'),
                    $category_clean
                ),
                'numberOfItems'   => count($top_countries),
                'itemListElement' => $top_countries,
            ),
        );

        return $schemas;
    }
    
}
