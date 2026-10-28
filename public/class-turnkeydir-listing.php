<?php

/**
 * Class for handling business listing display and functionality
 */
// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// PR-20 (audit §6 — WP.org Plugin Check pass): the queries in this
// file interpolate WordPress's ${wpdb}->prefix . 'turnkeydir_x' table
// names directly into the SQL string. PCP cannot trace that
// interpolation back to a constant safe value, so it raises false
// positives for several rules. The actual user-supplied parameters
// in every query are passed through ${wpdb}->prepare() with %s/%d
// placeholders, so the queries are safe from injection.
//
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

class TURNKEYDIR_Listing {

    /**
     * Display a single business listing.
     *
     * The listing was resolved by TURNKEYDIR_Router (exact slug, or a legacy
     * URL that was 301-redirected to the canonical permalink). Nothing here
     * guesses listings by name or writes to the database: up to 3.1.3 a
     * fuzzy name match rewrote the matched listing's stored slug from the
     * requested URL, so any visitor could change a listing's address.
     *
     * @param string $template Template WordPress chose.
     * @return string
     */
    public static function display_listing($template) {
        global $wp_query;

        $listing = class_exists('TURNKEYDIR_Router') ? TURNKEYDIR_Router::current_listing() : null;

        if (!$listing) {
            $wp_query->set_404();
            status_header(404);
            return get_404_template();
        }

        // Apply any overrides
        $listing = self::apply_overrides($listing);

        // Store listing data in query for template use
        $wp_query->turnkeydir_listing = $listing;
        
        // Title, description and social tags: TURNKEYDIR_SEO.

        // Load template
        $template_file = 'single-listing.php';
        $template_path = locate_template($template_file);
        
        // Use plugin template if theme doesn't have one
        if (!$template_path) {
            $template_path = TURNKEYDIR_PLUGIN_DIR . 'public/templates/' . $template_file;
        }
        
        if (file_exists($template_path)) {
            return $template_path;
        }
        
        return $template;
    }

    /**
     * Get a listing by its stored slug (overrides applied).
     *
     * Public API (used by the Pro add-on). Cached per request / in the
     * persistent object cache only — one entry per listing would otherwise
     * add two rows per viewed listing to the options table.
     *
     * @param string $slug Stored slug.
     * @return object|null
     */
    public static function get_listing_by_slug($slug) {
        $slug = (string) $slug;
        return TURNKEYDIR_Cache::remember('listing_slug_' . md5($slug), function () use ($slug) {
            global $wpdb;
            $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

            $listing = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $table_name WHERE slug = %s LIMIT 1",
                $slug
            ));

            return $listing ? self::apply_overrides($listing) : null;
        }, HOUR_IN_SECONDS, false);
    }

    /**
     * Get listing data for display
     */
    public static function get_listing_data() {
        global $wp_query;
        
        if (isset($wp_query->turnkeydir_listing)) {
            return $wp_query->turnkeydir_listing;
        }
        
        return null;
    }
    
    /**
     * Apply overrides to a listing
     *
     * @param object $listing The listing to apply overrides to
     * @return object The listing with overrides applied
     */
    public static function apply_overrides($listing) {
        if (!$listing || !isset($listing->id)) {
            return $listing;
        }
        
        global $wpdb;
        $overrides_table = $wpdb->prefix . 'turnkeydir_listing_overrides';
        
        // Get any overrides for this listing
        $overrides = $wpdb->get_results($wpdb->prepare(
            "SELECT field_name, field_value FROM $overrides_table WHERE listing_id = %d",
            $listing->id
        ), OBJECT_K);
        
        // Apply overrides to the listing data
        if (!empty($overrides)) {
            foreach ($overrides as $field => $override) {
                // A saved copy of a signed street-view/Facebook photo link
                // stops working when the link expires; the stored value is
                // renewed in the background, so let it show instead.
                if (('mapillary_image_url' === $field || 'photo' === $field)
                    && TURNKEYDIR_Mapillary_API::is_signed_cdn_url($override->field_value)
                    && '' === TURNKEYDIR_Mapillary_API::displayable_url($override->field_value)) {
                    continue;
                }
                // Always set the property, even if it doesn't exist yet
                $listing->$field = $override->field_value;
            }
        }
        
        return $listing;
    }

    /**
     * Permalink of a listing.
     *
     * Uses the stored slug, which is unique (de-duplicated with -2, -3 …)
     * and honours the turnkeydir_listing_slug filter. Rebuilding the path
     * from the name/location instead (as up to 3.1.3) pointed every
     * same-named business in a city at the first one's page.
     *
     * @param object $listing Listing row.
     * @return string
     */
    public static function get_listing_permalink($listing) {
        if (!$listing) {
            return '';
        }

        $slug = isset($listing->slug) ? trim((string) $listing->slug, '/') : '';
        if ('' === $slug) {
            $slug = TURNKEYDIR_Listing_Core::generate_slug($listing);
        }

        return home_url(user_trailingslashit($slug));
    }

    /**
     * Alias for get_listing_permalink for template compatibility
     *
     * @param object $listing The listing object
     * @return string The full permalink URL
     */
    public static function generate_permalink($listing) {
        return self::get_listing_permalink($listing);
    }


    /**
     * Build the LocalBusiness schema for a listing as a plain PHP array.
     *
     * Callers that print JSON-LD should encode this with wp_json_encode()
     * plus the JSON_HEX_* flags at the point of output.
     *
     * @param object $listing The listing object
     * @return array Schema.org LocalBusiness data (empty array when no listing)
     */
    public static function generate_schema_array($listing) {
        if (!$listing) {
            return array();
        }

        // Helper function to safely get field value
        $get_field = function($field, $default = '') use ($listing) {
            return (isset($listing->$field) && $listing->$field !== '' && $listing->$field !== null) 
                ? $listing->$field 
                : $default;
        };
        
        // Automatically detect business type from available data
        $detected_business_type = self::auto_detect_business_type($listing);
        
        // Basic business information.
        //
        // Schema policy for `url` vs `mainEntityOfPage`:
        //   - `url` is the canonical URL of the business entity
        //     itself. For a LocalBusiness that's the business's own
        //     external website, with a fallback to the listing
        //     permalink when the business has no website on record.
        //   - `mainEntityOfPage` is the URL of the page (on this
        //     directory) that the business is the main entity of —
        //     i.e. this listing page. Setting it pins the directory
        //     listing as the canonical entity page on this site.
        $listing_permalink = self::get_listing_permalink($listing);
        $business_site     = $get_field('site');
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => $detected_business_type,
            'name' => $get_field('business_name'),
            'url' => !empty($business_site) ? $business_site : $listing_permalink,
            'mainEntityOfPage' => $listing_permalink,
        ];

        // Description is added below only when non-empty (avoids
        // emitting `"description": ""` for listings with no copy).
        $description = $get_field('description', $get_field('about'));
        if (!empty($description)) {
            $schema['description'] = $description;
        }

        // Business image: the one the listing page shows (never a marker,
        // an expired photo link or a street-view viewer page).
        $image = TURNKEYDIR_Listing_Image::resolve($listing, 'schema');
        if ('' !== $image['url']) {
            $schema['image'] = $image['url'];
        }

        // Add telephone
        if ($get_field('phone')) {
            $schema['telephone'] = $get_field('phone');
        }

        // Add email
        if ($get_field('email_1')) {
            $schema['email'] = $get_field('email_1');
        }
        
        // Add address
        $address_parts = [
            'streetAddress' => $get_field('address', $get_field('street')),
            'addressLocality' => $get_field('city'),
            'addressRegion' => $get_field('state'),
            'postalCode' => $get_field('postal_code', $get_field('zipcode')),
            'addressCountry' => $get_field('country')
        ];
        
        // Only add address if we have meaningful data
        if (!empty($address_parts['streetAddress']) || !empty($address_parts['addressLocality'])) {
            $schema['address'] = [
                '@type' => 'PostalAddress'
            ];
            
            foreach ($address_parts as $key => $value) {
                if (!empty($value)) {
                    $schema['address'][$key] = $value;
                }
            }
        }
        
        // Add geographical coordinates
        $latitude = $get_field('latitude');
        $longitude = $get_field('longitude');
        
        if (!empty($latitude) && !empty($longitude)) {
            $schema['geo'] = [
                '@type' => 'GeoCoordinates',
                'latitude' => floatval($latitude),
                'longitude' => floatval($longitude)
            ];
        }
        
        // Add business hours (working_hours matches DB column and editor override field)
        $working_hours = $get_field('working_hours', $get_field('business_working_hours'));
        if (!empty($working_hours)) {
            $opening_hours = self::parse_opening_hours($working_hours);
            if (!empty($opening_hours)) {
                $schema['openingHours'] = $opening_hours;
            }
        }
        
        // Rating/review schema. Free stores no per-listing reviews of its
        // own: it emits the imported aggregate (`listing.rating` +
        // `listing.reviews`) when the import provided meaningful values.
        // Add-ons that collect on-site reviews (e.g. the separate Pro
        // add-on) inject their own `Review` nodes + `AggregateRating`
        // through the `turnkeydir_listing_review_schema` filter, which then takes
        // precedence over the imported aggregate.
        $listing_id = isset($listing->id) ? (int) $listing->id : 0;
        $on_site = apply_filters(
            'turnkeydir_listing_review_schema',
            array('reviews' => array(), 'aggregate' => null),
            $listing_id
        );

        if (!empty($on_site['reviews'])) {
            $schema['review'] = $on_site['reviews'];
            if (!empty($on_site['aggregate'])) {
                $schema['aggregateRating'] = $on_site['aggregate'];
            }
        } else {
            $rating       = floatval($get_field('rating'));
            $review_count = intval($get_field('reviews'));
            // Imported rating (e.g. from Google): optional, see Settings.
            if ($rating > 0 && $review_count > 0 && TURNKEYDIR_SEO::include_imported_rating($listing)) {
                $schema['aggregateRating'] = array(
                    '@type'       => 'AggregateRating',
                    'ratingValue' => $rating,
                    'reviewCount' => $review_count,
                    'bestRating'  => 5,
                    'worstRating' => 1,
                );
            }
        }
        
        // Add price range only when the importer actually has data for
        // it. The previous code inferred a `$`/`$$`/`$$$` value from the
        // star rating, but a 4.7-star pizzeria is not "expensive" and a
        // 3-star one is not "cheap" — that inference fabricates a claim
        // about the business and risks Google flagging it as misleading.
        // Better to emit nothing than to invent a price range.
        $price_range = $get_field('price_range');
        if (!empty($price_range)) {
            $schema['priceRange'] = $price_range;
        }
        
        // Add additional social media links to sameAs
        $social_links = [];
        $social_fields = ['facebook', 'instagram', 'twitter', 'linkedin', 'youtube'];
        
        foreach ($social_fields as $field) {
            $link = $get_field($field);
            if (!empty($link)) {
                $social_links[] = $link;
            }
        }
        
        if (!empty($social_links)) {
            if (isset($schema['sameAs'])) {
                $schema['sameAs'] = array_merge($schema['sameAs'], $social_links);
            } else {
                $schema['sameAs'] = $social_links;
            }
        }
        
        // Add service area for service-based businesses
        $service_area = self::generate_service_area($listing);
        if (!empty($service_area)) {
            $schema['serviceArea'] = $service_area;
        }
        
        /* hasOfferCatalog removed: it inferred a per-business service list
           purely from the niche keyword (every "plumber" got the same five
           invented services) — structured data must reflect stored listing
           data, not category guesses. */

        // Add reservation info
        $accepts_reservations = self::determine_accepts_reservations($detected_business_type, $get_field('booking_appointment_link', $get_field('booking_url')));
        if ($accepts_reservations !== null) {
            $schema['acceptsReservations'] = $accepts_reservations;
        }
        
        // `paymentAccepted` and `currenciesAccepted` are intentionally
        // not emitted from this method. The scraper schema has no
        // payment-methods column, and inventing values per business
        // type ("contractors accept checks", "restaurants accept Apple
        // Pay") is the same misleading-claim hazard as priceRange. If
        // a future importer adds real fields for these, wrap them in
        // `!empty()` checks the same way `priceRange` above is handled.

        return $schema;
    }
    
    /**
     * Automatically detect business type from multiple data sources
     * This function intelligently analyzes all available data to determine the most appropriate schema type
     * 
     * @param object $listing The listing object
     * @return string The most appropriate schema.org business type
     */
    private static function auto_detect_business_type($listing) {
        // Collect all text sources for analysis
        $text_sources = [
            'primary' => isset($listing->business_niche) ? $listing->business_niche : '',
            'name' => isset($listing->business_name) ? $listing->business_name : '',
            'description' => isset($listing->description) ? $listing->description : '',
            'about' => isset($listing->about) ? $listing->about : '',
            'category' => isset($listing->category) ? $listing->category : '',
            'industry' => isset($listing->industry) ? $listing->industry : '',
            'business_type' => isset($listing->business_type) ? $listing->business_type : ''
        ];
        
        // Create combined text for comprehensive analysis
        $combined_text = implode(' ', array_filter($text_sources));
        $combined_text = strtolower(trim($combined_text));
        
        // Get business type keywords with confidence scores
        $detected_types = self::extract_business_type_keywords($combined_text, $text_sources);
        
        // Return the highest confidence business type, or LocalBusiness as fallback
        return !empty($detected_types) ? $detected_types[0]['type'] : 'LocalBusiness';
    }
    
    /**
     * Extract business type keywords from text with confidence scoring
     * 
     * @param string $combined_text All text combined for analysis
     * @param array $text_sources Individual text sources with field names
     * @return array Array of detected types with confidence scores, sorted by confidence
     */
    private static function extract_business_type_keywords($combined_text, $text_sources) {
        // Comprehensive keyword mapping with schema types and synonyms
        $business_keywords = [
            // Healthcare & Medical
            'Hospital' => ['hospital', 'medical center', 'healthcare facility', 'clinic', 'emergency room'],
            'Dentist' => ['dentist', 'dental', 'orthodontist', 'oral surgeon', 'dental care', 'teeth', 'braces'],
            'VeterinaryCare' => ['veterinarian', 'vet', 'animal hospital', 'pet care', 'animal clinic', 'veterinary'],
            'Pharmacy' => ['pharmacy', 'drugstore', 'chemist', 'medication', 'prescription'],
            'MedicalBusiness' => ['medical', 'health', 'doctor', 'physician', 'clinic', 'chiropractor', 'physical therapy', 'therapist'],
            
            // Food & Beverage
            'Restaurant' => ['restaurant', 'diner', 'eatery', 'bistro', 'grill', 'dining', 'food', 'cuisine'],
            'CafeOrCoffeeShop' => ['cafe', 'coffee', 'espresso', 'barista', 'coffee shop', 'coffee house'],
            'Bakery' => ['bakery', 'bread', 'pastry', 'cake', 'baking', 'baker', 'donut', 'muffin'],
            'BarOrPub' => ['bar', 'pub', 'tavern', 'lounge', 'cocktail', 'drinks', 'alcohol', 'beer'],
            'FastFoodRestaurant' => ['fast food', 'quick service', 'drive thru', 'takeaway', 'burger', 'pizza delivery'],
            'IceCreamShop' => ['ice cream', 'gelato', 'frozen yogurt', 'sundae', 'cone'],
            'Winery' => ['winery', 'wine', 'vineyard', 'cellar', 'tasting room'],
            'Brewery' => ['brewery', 'brewing', 'craft beer', 'microbrewery', 'brewpub'],
            
            // Professional Services
            'Plumber' => ['plumber', 'plumbing', 'pipes', 'drain', 'water heater', 'toilet', 'faucet', 'leak'],
            'Electrician' => ['electrician', 'electrical', 'wiring', 'outlet', 'circuit', 'lighting', 'electric'],
            'Locksmith' => ['locksmith', 'locks', 'keys', 'security', 'safe', 'lockout'],
            'RoofingContractor' => ['roofer', 'roofing', 'roof repair', 'shingles', 'gutters', 'roof replacement'],
            'GeneralContractor' => ['contractor', 'construction', 'handyman', 'renovation', 'remodeling', 'building'],
            'HVACBusiness' => ['hvac', 'heating', 'cooling', 'air conditioning', 'furnace', 'ac repair'],
            'HousePainter' => ['painter', 'painting', 'paint', 'house painter', 'interior painting', 'exterior painting'],
            'MovingCompany' => ['moving', 'movers', 'relocation', 'moving company', 'storage'],
            'LandscapingBusiness' => ['landscaping', 'lawn care', 'gardening', 'tree service', 'yard work'],
            'PestControlService' => ['pest control', 'exterminator', 'termite', 'bug control', 'rodent'],
            
            // Automotive
            'AutomotiveBusiness' => ['automotive', 'car', 'auto', 'vehicle', 'motor'],
            'AutoRepair' => ['auto repair', 'car repair', 'mechanic', 'garage', 'service center'],
            'AutoDealer' => ['car dealer', 'auto dealer', 'car sales', 'dealership', 'auto sales'],
            'GasStation' => ['gas station', 'fuel', 'petrol', 'service station', 'gas'],
            'AutoWash' => ['car wash', 'auto wash', 'detailing', 'car care'],
            'TireShop' => ['tire', 'tires', 'tire shop', 'wheel', 'tire service'],
            
            // Beauty & Wellness
            'BeautySalon' => ['beauty salon', 'beauty', 'salon', 'cosmetics'],
            'HairSalon' => ['hair salon', 'hair', 'hairdresser', 'hairstylist', 'hair cut'],
            'NailSalon' => ['nail salon', 'nails', 'manicure', 'pedicure', 'nail art'],
            'BarberShop' => ['barber', 'barber shop', 'mens hair', 'haircut'],
            'DaySpa' => ['spa', 'day spa', 'wellness', 'massage', 'facial', 'relaxation'],
            'TattooShop' => ['tattoo', 'tattoo shop', 'ink', 'piercing', 'body art'],
            
            // Fitness & Recreation
            'ExerciseGym' => ['gym', 'fitness', 'exercise', 'workout', 'training', 'yoga', 'pilates'],
            'GolfCourse' => ['golf', 'golf course', 'country club', 'driving range'],
            'BowlingAlley' => ['bowling', 'bowling alley', 'lanes'],
            'MovieTheater' => ['movie theater', 'cinema', 'movies', 'film'],
            
            // Retail
            'Store' => ['store', 'shop', 'retail', 'shopping', 'boutique'],
            'ClothingStore' => ['clothing', 'apparel', 'fashion', 'clothes', 'dress', 'shirt'],
            'JewelryStore' => ['jewelry', 'jeweler', 'diamonds', 'rings', 'watches'],
            'ElectronicsStore' => ['electronics', 'computers', 'phones', 'gadgets', 'tech'],
            'FurnitureStore' => ['furniture', 'home furnishing', 'sofa', 'chair', 'table'],
            'Florist' => ['florist', 'flowers', 'floral', 'bouquet', 'plants'],
            'GroceryStore' => ['grocery', 'supermarket', 'food store', 'market'],
            'ConvenienceStore' => ['convenience store', 'corner store', '7-eleven', 'quick mart'],
            'HardwareStore' => ['hardware', 'tools', 'home improvement', 'supplies'],
            'PetStore' => ['pet store', 'pet supplies', 'animals', 'pet food'],
            'BookStore' => ['bookstore', 'books', 'library', 'reading'],
            'ToyStore' => ['toy store', 'toys', 'games', 'children'],
            'SportingGoodsStore' => ['sporting goods', 'sports', 'athletic', 'equipment'],
            
            // Financial
            'BankOrCreditUnion' => ['bank', 'credit union', 'banking', 'financial', 'atm'],
            'InsuranceAgency' => ['insurance', 'insurance agency', 'coverage', 'policy'],
            'AccountingService' => ['accounting', 'accountant', 'tax', 'bookkeeping', 'cpa'],
            
            // Legal & Professional
            'Attorney' => ['lawyer', 'attorney', 'legal', 'law firm', 'counsel'],
            'RealEstateAgent' => ['real estate', 'realtor', 'property', 'homes', 'housing'],
            'TravelAgency' => ['travel', 'travel agency', 'vacation', 'tours', 'trips'],
            
            // Education
            'School' => ['school', 'education', 'academy', 'learning'],
            'Preschool' => ['preschool', 'daycare', 'childcare', 'nursery'],
            'Library' => ['library', 'books', 'public library'],
            
            // Accommodation
            'Hotel' => ['hotel', 'inn', 'resort', 'accommodation'],
            'Motel' => ['motel', 'motor inn', 'lodge'],
            'BedAndBreakfast' => ['bed and breakfast', 'b&b', 'bnb'],
            
            // Services
            'HouseCleaner' => ['cleaning', 'house cleaning', 'maid service', 'janitorial'],
            'SecurityService' => ['security', 'security service', 'guard', 'protection'],
            'WeddingService' => ['wedding', 'bridal', 'event planning', 'catering'],
            'FuneralHome' => ['funeral', 'funeral home', 'memorial', 'cemetery']
        ];
        
        $detected_types = [];
        
        // Analyze each business type and calculate confidence scores
        foreach ($business_keywords as $schema_type => $keywords) {
            $confidence = 0;
            $matches = [];
            
            foreach ($keywords as $keyword) {
                // Check for exact matches (higher confidence)
                if (strpos($combined_text, $keyword) !== false) {
                    $confidence += 10;
                    $matches[] = $keyword;
                }
                
                // Check for partial word matches (lower confidence)
                $keyword_parts = explode(' ', $keyword);
                foreach ($keyword_parts as $part) {
                    if (strlen($part) > 3 && strpos($combined_text, $part) !== false) {
                        $confidence += 3;
                        $matches[] = $part;
                    }
                }
            }
            
            // Boost confidence if keyword found in primary category field
            if (!empty($text_sources['primary'])) {
                foreach ($keywords as $keyword) {
                    if (strpos(strtolower($text_sources['primary']), $keyword) !== false) {
                        $confidence += 20; // Primary field gets highest weight
                        $matches[] = $keyword . ' (primary)';
                    }
                }
            }
            
            // Boost confidence if keyword found in business name
            if (!empty($text_sources['name'])) {
                foreach ($keywords as $keyword) {
                    if (strpos(strtolower($text_sources['name']), $keyword) !== false) {
                        $confidence += 15; // Business name gets high weight
                        $matches[] = $keyword . ' (name)';
                    }
                }
            }
            
            if ($confidence > 0) {
                $detected_types[] = [
                    'type' => $schema_type,
                    'confidence' => $confidence,
                    'matches' => $matches
                ];
            }
        }
        
        // Sort by confidence score (highest first)
        usort($detected_types, function($a, $b) {
            return $b['confidence'] - $a['confidence'];
        });
        
        return $detected_types;
    }
    
    /**
     * Parse business hours into schema.org format
     * 
     * @param string $working_hours JSON string or formatted hours
     * @return array Array of opening hours in schema format
     */
    private static function parse_opening_hours($working_hours) {
        $opening_hours = [];
        
        // Try to decode as JSON first
        $hours_array = json_decode($working_hours, true);
        
        if (!is_array($hours_array)) {
            // Clean up the string and try again
            $cleaned = str_replace(['\\"', '\"', '\\'], ['"', '"', ''], $working_hours);
            $cleaned = stripslashes($cleaned);
            $hours_array = json_decode($cleaned, true);
            
            if (!is_array($hours_array)) {
                // Last resort: regex parsing
                $hours_array = [];
                if (preg_match_all('/"?(\w+)"?\s*:\s*"?([^",}]+)"?/i', $working_hours, $matches, PREG_SET_ORDER)) {
                    foreach ($matches as $match) {
                        $hours_array[$match[1]] = trim($match[2], '"\'');
                    }
                }
            }
        }
        
        if (!is_array($hours_array)) {
            return [];
        }
        
        // Map days to schema.org format
        $day_mapping = [
            'monday' => 'Mo',
            'tuesday' => 'Tu', 
            'wednesday' => 'We',
            'thursday' => 'Th',
            'friday' => 'Fr',
            'saturday' => 'Sa',
            'sunday' => 'Su'
        ];
        
        foreach ($hours_array as $day => $hours) {
            // Clean up day name
            $clean_day = '';
            if (preg_match('/^(mon|tues|wednes|thurs|fri|satur|sun)/i', $day, $matches)) {
                $day_start = strtolower($matches[1]);
                $day_full_mapping = [
                    'mon' => 'monday',
                    'tues' => 'tuesday', 
                    'wednes' => 'wednesday',
                    'thurs' => 'thursday',
                    'fri' => 'friday',
                    'satur' => 'saturday',
                    'sun' => 'sunday'
                ];
                
                if (isset($day_full_mapping[$day_start])) {
                    $clean_day = $day_full_mapping[$day_start];
                }
            }
            
            if (empty($clean_day) || !isset($day_mapping[$clean_day])) {
                continue;
            }
            
            // Handle structured format from portal: {"open":"09:00","close":"17:00"}
            if (is_array($hours)) {
                if (isset($hours['open']) && isset($hours['close'])
                    && $hours['open'] !== '' && $hours['close'] !== '') {
                    $opening_hours[] = $day_mapping[$clean_day] . ' ' . $hours['open'] . '-' . $hours['close'];
                }
                continue;
            }

            // Skip if closed
            if (empty($hours) || strtolower($hours) === 'closed') {
                continue;
            }
            
            // Handle 24/7
            if (stripos($hours, '24') !== false) {
                $opening_hours[] = $day_mapping[$clean_day] . ' 00:00-23:59';
                continue;
            }
            
            // Parse regular hours (e.g., "9AM-5PM")
            if (preg_match('/(\d+)(:?\d+)?\s*(AM|PM)?\s*-\s*(\d+)(:?\d+)?\s*(AM|PM)?/i', $hours, $matches)) {
                $open_hour = intval($matches[1]);
                $open_minute = isset($matches[2]) ? intval(ltrim($matches[2], ':')) : 0;
                $open_ampm = isset($matches[3]) ? strtoupper($matches[3]) : 'AM';
                
                $close_hour = intval($matches[4]);  
                $close_minute = isset($matches[5]) ? intval(ltrim($matches[5], ':')) : 0;
                $close_ampm = isset($matches[6]) ? strtoupper($matches[6]) : 'PM';
                
                // Convert to 24-hour format
                if ($open_ampm === 'PM' && $open_hour < 12) {
                    $open_hour += 12;
                } elseif ($open_ampm === 'AM' && $open_hour === 12) {
                    $open_hour = 0;
                }
                
                if ($close_ampm === 'PM' && $close_hour < 12) {
                    $close_hour += 12;
                } elseif ($close_ampm === 'AM' && $close_hour === 12) {
                    $close_hour = 0;
                }
                
                $open_time = sprintf('%02d:%02d', $open_hour, $open_minute);
                $close_time = sprintf('%02d:%02d', $close_hour, $close_minute);
                
                $opening_hours[] = $day_mapping[$clean_day] . ' ' . $open_time . '-' . $close_time;
            }
        }
        
        return $opening_hours;
    }
    
    /**
     * Generate service area for service-based businesses
     * 
     * @param object $listing The listing object
     * @return array|null Service area data
     */
    private static function generate_service_area($listing) {
        $get_field = function($field, $default = '') use ($listing) {
            return (isset($listing->$field) && $listing->$field !== '' && $listing->$field !== null) 
                ? $listing->$field 
                : $default;
        };
        
        $business_type = strtolower($get_field('business_niche'));
        
        // Service-based businesses that typically serve multiple areas
        $service_businesses = [
            'plumber', 'plumbing', 'electrician', 'hvac', 'heating', 'cooling',
            'lawn care', 'landscaping', 'cleaning', 'pest control', 'roofing',
            'contractor', 'handyman', 'locksmith', 'towing', 'delivery',
            'catering', 'photography', 'wedding', 'repair', 'maintenance'
        ];
        
        $is_service_business = false;
        foreach ($service_businesses as $service) {
            if (strpos($business_type, $service) !== false) {
                $is_service_business = true;
                break;
            }
        }
        
        if (!$is_service_business) {
            return null;
        }
        
        $city = $get_field('city');
        $state = $get_field('state');
        $country = $get_field('country');
        
        if (empty($city) || empty($state)) {
            return null;
        }
        
        // Build the human-readable label and the structured address.
        // The old code returned a `GeoShape` with `address` set to a
        // plain string — but schema.org's `GeoShape.address` expects a
        // `PostalAddress` object, so that output was structurally
        // invalid (some validators silently ignore it, but Google's
        // Rich Results parser treats it as the literal string and
        // can't tie it to a real place). The correct shape per
        // Google's structured-data documentation for service-area
        // LocalBusinesses is `Place` + nested `PostalAddress`.
        $service_area_text = $city . ', ' . $state . ' and surrounding areas';

        $postal_address = [
            '@type'           => 'PostalAddress',
            'addressLocality' => $city,
            'addressRegion'   => $state,
        ];
        if (!empty($country)) {
            $postal_address['addressCountry'] = $country;
        }

        return [
            '@type'   => 'Place',
            'name'    => $service_area_text,
            'address' => $postal_address,
        ];
    }
    
    /**
     * Determine if the business accepts reservations.
     *
     * Returns `true` only when the importer/admin has supplied a real
     * booking link for this listing. Previously this method guessed
     * from the niche ("all dentists accept reservations, no gas
     * station does"), but those are stereotypes, not facts about the
     * individual business — and Google penalizes structured data that
     * makes unverifiable claims. When no booking link exists, returning
     * `null` causes the call site to skip the `acceptsReservations`
     * property entirely, which is the truthful answer ("we don't
     * know").
     *
     * @param string $business_type Business category/niche (kept for
     *                              signature compatibility; unused).
     * @param string $booking_link  Booking or appointment URL.
     * @return bool|null True if a booking link exists, null otherwise.
     */
    private static function determine_accepts_reservations($business_type, $booking_link = '') {
        unset($business_type); // Intentionally unused — see method docblock.
        return !empty($booking_link) ? true : null;
    }
    
    /**
     * Clear the "Similar Businesses" transient cache when a listing changes.
     *
     * single-listing.php caches its related-businesses query per listing
     * under `turnkeydir_related_v2_{id}_{md5(location|niche)}`. An edited or
     * deleted listing can appear in ANY other listing's cached results, so
     * the whole `turnkeydir_related_v2_` family is invalidated in one pass. Sites
     * running an external object cache fall back to the transients' own
     * 6-hour TTL (LIKE deletion only reaches option-backed transients).
     *
     * @param int $listing_id The listing that changed (unused; kept for the
     *                        editor call sites' signature).
     */
    public static function clear_related_cache($listing_id = 0) {
        unset($listing_id);
        global $wpdb;

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- {$wpdb->options} is the core table property; the LIKE pattern is a prepared placeholder built via esc_like(); targeted cache invalidation.
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like('_transient_turnkeydir_related_v2_') . '%',
            $wpdb->esc_like('_transient_timeout_turnkeydir_related_v2_') . '%'
        ) );
    }
}
