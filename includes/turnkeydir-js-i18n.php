<?php
/**
 * Translatable text used by the plugin's JavaScript.
 *
 * The scripts look up their visible text in window.turnkeydirI18n (front
 * end) and window.turnkeydirAdminI18n (admin screens), keyed by the English
 * string, and fall back to English when a key is missing. Placeholders use
 * the same %s / %1$s syntax as PHP's sprintf().
 *
 * When you add a string to a script, wrap it in tkdT( 'Text' ) there and add
 * it to the matching list below so it can be translated.
 *
 * @package TurnKey_Directories
 * @since   3.1.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end script text, keyed by the English string.
 *
 * @return array<string,string>
 */
function turnkeydir_js_i18n_strings() {
	return array(
		// Strings from turnkeydir-dynamic-city-inline.js.
		'Searching...' => __( 'Searching...', 'turnkey-directories' ),
		'Near Me' => __( 'Near Me', 'turnkey-directories' ),
		'Open Now' => __( 'Open Now', 'turnkey-directories' ),
		'Emergency Service' => __( 'Emergency Service', 'turnkey-directories' ),
		'Free Consultation' => __( 'Free Consultation', 'turnkey-directories' ),
		'Same Day Service' => __( 'Same Day Service', 'turnkey-directories' ),
		'Licensed & Insured' => __( 'Licensed & Insured', 'turnkey-directories' ),
		'24/7 Available' => __( '24/7 Available', 'turnkey-directories' ),
		'Free Estimates' => __( 'Free Estimates', 'turnkey-directories' ),
		'Licensed Electrician' => __( 'Licensed Electrician', 'turnkey-directories' ),
		'Safety Certified' => __( 'Safety Certified', 'turnkey-directories' ),
		'Licensed & Bonded' => __( 'Licensed & Bonded', 'turnkey-directories' ),
		'Project Management' => __( 'Project Management', 'turnkey-directories' ),
		'Material Sourcing' => __( 'Material Sourcing', 'turnkey-directories' ),
		'Timeline Guarantee' => __( 'Timeline Guarantee', 'turnkey-directories' ),
		'Confidential Consultation' => __( 'Confidential Consultation', 'turnkey-directories' ),
		'Case Review' => __( 'Case Review', 'turnkey-directories' ),
		'Legal Expertise' => __( 'Legal Expertise', 'turnkey-directories' ),
		'Board Certified' => __( 'Board Certified', 'turnkey-directories' ),
		'Insurance Accepted' => __( 'Insurance Accepted', 'turnkey-directories' ),
		'Same Day Appointments' => __( 'Same Day Appointments', 'turnkey-directories' ),
		'Telemedicine' => __( 'Telemedicine', 'turnkey-directories' ),
		'Payment Plans' => __( 'Payment Plans', 'turnkey-directories' ),
		'Modern Equipment' => __( 'Modern Equipment', 'turnkey-directories' ),
		'Emergency Care' => __( 'Emergency Care', 'turnkey-directories' ),
		'Experienced Stylists' => __( 'Experienced Stylists', 'turnkey-directories' ),
		'Premium Products' => __( 'Premium Products', 'turnkey-directories' ),
		'Appointment Booking' => __( 'Appointment Booking', 'turnkey-directories' ),
		'Walk-ins Welcome' => __( 'Walk-ins Welcome', 'turnkey-directories' ),
		'Fresh Ingredients' => __( 'Fresh Ingredients', 'turnkey-directories' ),
		'Dietary Options' => __( 'Dietary Options', 'turnkey-directories' ),
		'Online Ordering' => __( 'Online Ordering', 'turnkey-directories' ),
		'Catering Available' => __( 'Catering Available', 'turnkey-directories' ),
		'ASE Certified' => __( 'ASE Certified', 'turnkey-directories' ),
		'Diagnostic Services' => __( 'Diagnostic Services', 'turnkey-directories' ),
		'Parts Warranty' => __( 'Parts Warranty', 'turnkey-directories' ),
		'Loaner Vehicles' => __( 'Loaner Vehicles', 'turnkey-directories' ),
		'Eco-Friendly Products' => __( 'Eco-Friendly Products', 'turnkey-directories' ),
		'Background Checked' => __( 'Background Checked', 'turnkey-directories' ),
		'Satisfaction Guarantee' => __( 'Satisfaction Guarantee', 'turnkey-directories' ),
		'Seasonal Services' => __( 'Seasonal Services', 'turnkey-directories' ),
		'Maintenance Plans' => __( 'Maintenance Plans', 'turnkey-directories' ),
		'Market Expertise' => __( 'Market Expertise', 'turnkey-directories' ),
		'Negotiation Skills' => __( 'Negotiation Skills', 'turnkey-directories' ),
		'Full Service' => __( 'Full Service', 'turnkey-directories' ),
		'Local Knowledge' => __( 'Local Knowledge', 'turnkey-directories' ),
		'Certified Trainers' => __( 'Certified Trainers', 'turnkey-directories' ),
		'Flexible Hours' => __( 'Flexible Hours', 'turnkey-directories' ),
		'Membership Options' => __( 'Membership Options', 'turnkey-directories' ),
		'Licensed Therapists' => __( 'Licensed Therapists', 'turnkey-directories' ),
		'Relaxation Therapy' => __( 'Relaxation Therapy', 'turnkey-directories' ),
		'Customized Treatments' => __( 'Customized Treatments', 'turnkey-directories' ),
		'Gift Certificates' => __( 'Gift Certificates', 'turnkey-directories' ),
		'Professional Service' => __( 'Professional Service', 'turnkey-directories' ),
		'Customer Support' => __( 'Customer Support', 'turnkey-directories' ),
		'Quality Assurance' => __( 'Quality Assurance', 'turnkey-directories' ),
		'Live search enabled. Results will update as you type.' => __( 'Live search enabled. Results will update as you type.', 'turnkey-directories' ),
		'Live search disabled.' => __( 'Live search disabled.', 'turnkey-directories' ),
		'Updating results...' => __( 'Updating results...', 'turnkey-directories' ),
		'Results updated!' => __( 'Results updated!', 'turnkey-directories' ),
		'Advanced Filters' => __( 'Advanced Filters', 'turnkey-directories' ),
		'Hide Advanced' => __( 'Hide Advanced', 'turnkey-directories' ),
		'Page URL copied to clipboard!' => __( 'Page URL copied to clipboard!', 'turnkey-directories' ),
		/* translators: %s: page URL */
		'Failed to copy URL. Please copy manually: %s' => __( 'Failed to copy URL. Please copy manually: %s', 'turnkey-directories' ),
		'Opening...' => __( 'Opening...', 'turnkey-directories' ),

		// Strings from turnkeydir-dynamic-city-maps.js.
		'Location unavailable' => __( 'Location unavailable', 'turnkey-directories' ),
		'Map error' => __( 'Map error', 'turnkey-directories' ),
		'Map failed to load' => __( 'Map failed to load', 'turnkey-directories' ),

		// Strings from turnkeydir-dynamic-state.js.
		'Phone number not available for this business.' => __( 'Phone number not available for this business.', 'turnkey-directories' ),
		'Website not available for this business.' => __( 'Website not available for this business.', 'turnkey-directories' ),
		'Address not available for directions.' => __( 'Address not available for directions.', 'turnkey-directories' ),
		'Online booking not available for this business.' => __( 'Online booking not available for this business.', 'turnkey-directories' ),
		'This action is not available.' => __( 'This action is not available.', 'turnkey-directories' ),

		// Strings from turnkeydir-sitemap-html.js.
		/* translators: %s: highest valid page number */
		'Please enter a valid page number between 1 and %s' => __( 'Please enter a valid page number between 1 and %s', 'turnkey-directories' ),

		// Strings from turnkeydir-single-listing.js.
		'Invalid location coordinates' => __( 'Invalid location coordinates', 'turnkey-directories' ),
		'Loading Map...' => __( 'Loading Map...', 'turnkey-directories' ),
		'Map library not loaded' => __( 'Map library not loaded', 'turnkey-directories' ),
		'Get Directions' => __( 'Get Directions', 'turnkey-directories' ),

		// Strings from turnkeydir-mapillary-loader.js.
		'Street view temporarily unavailable' => __( 'Street view temporarily unavailable', 'turnkey-directories' ),

		// Strings from turnkeydir-single-mapillary-embed.js.
		'360° view unavailable' => __( '360° view unavailable', 'turnkey-directories' ),
		'Street view is not available on mobile. Please use desktop view.' => __( 'Street view is not available on mobile. Please use desktop view.', 'turnkey-directories' ),

		// Strings from turnkeydir-niche-page.js.
		'Add to favorites' => __( 'Add to favorites', 'turnkey-directories' ),
		'Added to favorites' => __( 'Added to favorites', 'turnkey-directories' ),
		'Removed from favorites' => __( 'Removed from favorites', 'turnkey-directories' ),
		'Top Rated (4.5+)' => __( 'Top Rated (4.5+)', 'turnkey-directories' ),
		'Highest Rated' => __( 'Highest Rated', 'turnkey-directories' ),
		'Most Reviews' => __( 'Most Reviews', 'turnkey-directories' ),
		/* translators: %s: number of selected businesses */
		'%s selected' => __( '%s selected', 'turnkey-directories' ),
		'You can compare up to 4 businesses at once.' => __( 'You can compare up to 4 businesses at once.', 'turnkey-directories' ),
		'Please select 2-4 businesses to compare.' => __( 'Please select 2-4 businesses to compare.', 'turnkey-directories' ),
		'Business data not loaded. Please refresh the page and try again.' => __( 'Business data not loaded. Please refresh the page and try again.', 'turnkey-directories' ),
		'Could not find business data for selected businesses. Please try selecting different businesses.' => __( 'Could not find business data for selected businesses. Please try selecting different businesses.', 'turnkey-directories' ),
		'Unknown' => __( 'Unknown', 'turnkey-directories' ),
		'Open' => __( 'Open', 'turnkey-directories' ),
		/* translators: %s: closing time, e.g. 5:00 PM */
		'closes %s' => __( 'closes %s', 'turnkey-directories' ),
		'Closed' => __( 'Closed', 'turnkey-directories' ),
		'Unnamed Business' => __( 'Unnamed Business', 'turnkey-directories' ),
		'No rating' => __( 'No rating', 'turnkey-directories' ),
		/* translators: %s: number of reviews (compare view), or the visitor's search term (search suggestion "<term> reviews") */
		'%s reviews' => __( '%s reviews', 'turnkey-directories' ),
		'Status' => __( 'Status', 'turnkey-directories' ),
		'Location' => __( 'Location', 'turnkey-directories' ),
		'Not available' => __( 'Not available', 'turnkey-directories' ),
		'Phone' => __( 'Phone', 'turnkey-directories' ),
		'Website' => __( 'Website', 'turnkey-directories' ),
		'View Details' => __( 'View Details', 'turnkey-directories' ),
		'Description' => __( 'Description', 'turnkey-directories' ),
		/* translators: %s: number of businesses */
		'Business Comparison - %s businesses' => __( 'Business Comparison - %s businesses', 'turnkey-directories' ),
		/* translators: %s: number of businesses */
		'I found %s businesses I\'d like to share:' => __( 'I found %s businesses I\'d like to share:', 'turnkey-directories' ),
		/* translators: %s: business address */
		'Location: %s' => __( 'Location: %s', 'turnkey-directories' ),
		/* translators: %s: business phone number */
		'Phone: %s' => __( 'Phone: %s', 'turnkey-directories' ),
		/* translators: %s: business page URL */
		'Link: %s' => __( 'Link: %s', 'turnkey-directories' ),
		/* translators: %s: number of businesses */
		'Check out these %s businesses:' => __( 'Check out these %s businesses:', 'turnkey-directories' ),
		'Business Comparison' => __( 'Business Comparison', 'turnkey-directories' ),
		'Copied to clipboard!' => __( 'Copied to clipboard!', 'turnkey-directories' ),
		'Could not copy to clipboard. Please copy manually:' => __( 'Could not copy to clipboard. Please copy manually:', 'turnkey-directories' ),
		'Sponsored' => __( 'Sponsored', 'turnkey-directories' ),
		'Verified' => __( 'Verified', 'turnkey-directories' ),
		'Claimed' => __( 'Claimed', 'turnkey-directories' ),
		'Top Rated' => __( 'Top Rated', 'turnkey-directories' ),
		'100+ Reviews' => __( '100+ Reviews', 'turnkey-directories' ),
		/* translators: %s: business name */
		'Street view of %s' => __( 'Street view of %s', 'turnkey-directories' ),
		'Street View' => __( 'Street View', 'turnkey-directories' ),
		'Select for comparison' => __( 'Select for comparison', 'turnkey-directories' ),
		/* translators: %s: number of reviews */
		'(%s reviews)' => __( '(%s reviews)', 'turnkey-directories' ),
		'Call' => __( 'Call', 'turnkey-directories' ),
		'Loading map...' => __( 'Loading map...', 'turnkey-directories' ),
		'Map unavailable' => __( 'Map unavailable', 'turnkey-directories' ),
		'Please check your connection or try refreshing the page' => __( 'Please check your connection or try refreshing the page', 'turnkey-directories' ),
		'Please try refreshing the page' => __( 'Please try refreshing the page', 'turnkey-directories' ),
		'Choose location' => __( 'Choose location', 'turnkey-directories' ),
		'Getting location...' => __( 'Getting location...', 'turnkey-directories' ),
		'Unable to get your location. Please enable location services or try again.' => __( 'Unable to get your location. Please enable location services or try again.', 'turnkey-directories' ),
		'Geolocation is not supported by your browser. Distance filtering requires location access.' => __( 'Geolocation is not supported by your browser. Distance filtering requires location access.', 'turnkey-directories' ),
		/* translators: %s: minimum star rating */
		'%s+ stars' => __( '%s+ stars', 'turnkey-directories' ),
		'Claimed Only' => __( 'Claimed Only', 'turnkey-directories' ),
		/* translators: %s: distance in miles */
		'Nearby (%smi)' => __( 'Nearby (%smi)', 'turnkey-directories' ),
		/* translators: %s: minimum number of reviews */
		'At least %s reviews' => __( 'At least %s reviews', 'turnkey-directories' ),
		/* translators: %s: distance in miles */
		'Within %s miles' => __( 'Within %s miles', 'turnkey-directories' ),
		'Emergency Services' => __( 'Emergency Services', 'turnkey-directories' ),
		'Residential' => __( 'Residential', 'turnkey-directories' ),
		'Commercial' => __( 'Commercial', 'turnkey-directories' ),
		'Open now' => __( 'Open now', 'turnkey-directories' ),
		'Highest rated' => __( 'Highest rated', 'turnkey-directories' ),
		'Most reviews' => __( 'Most reviews', 'turnkey-directories' ),
		'Nearest first' => __( 'Nearest first', 'turnkey-directories' ),
		'Add filters' => __( 'Add filters', 'turnkey-directories' ),
		'Filtering businesses...' => __( 'Filtering businesses...', 'turnkey-directories' ),
		/* translators: %s: number of businesses */
		'%s businesses found' => __( '%s businesses found', 'turnkey-directories' ),
		'No open businesses found' => __( 'No open businesses found', 'turnkey-directories' ),
		'Try checking back during business hours (typically 9 AM - 5 PM)' => __( 'Try checking back during business hours (typically 9 AM - 5 PM)', 'turnkey-directories' ),
		'Geolocation is not supported by this browser.' => __( 'Geolocation is not supported by this browser.', 'turnkey-directories' ),
		'Please wait' => __( 'Please wait', 'turnkey-directories' ),
		'Near me' => __( 'Near me', 'turnkey-directories' ),
		'Unable to get your location. Please select manually.' => __( 'Unable to get your location. Please select manually.', 'turnkey-directories' ),
		'Hide Map' => __( 'Hide Map', 'turnkey-directories' ),
		'Show Map' => __( 'Show Map', 'turnkey-directories' ),

		// Strings from turnkeydir-bundle.js.
		'Link copied to clipboard!' => __( 'Link copied to clipboard!', 'turnkey-directories' ),
		'Share this business listing:' => __( 'Share this business listing:', 'turnkey-directories' ),
		/* translators: %s: search term typed by the visitor */
		'%s near me' => __( '%s near me', 'turnkey-directories' ),
		/* translators: %s: search term typed by the visitor */
		'top rated %s' => __( 'top rated %s', 'turnkey-directories' ),
		/* translators: %s: search term typed by the visitor */
		'best %s' => __( 'best %s', 'turnkey-directories' ),
		/* translators: %s: search term typed by the visitor */
		'certified %s' => __( 'certified %s', 'turnkey-directories' ),
		/* translators: %s: search term typed by the visitor */
		'%s services' => __( '%s services', 'turnkey-directories' ),
		'Loading...' => __( 'Loading...', 'turnkey-directories' ),
		'No states found' => __( 'No states found', 'turnkey-directories' ),
		'Error loading states' => __( 'Error loading states', 'turnkey-directories' ),
		'No cities found' => __( 'No cities found', 'turnkey-directories' ),
		'Error loading cities' => __( 'Error loading cities', 'turnkey-directories' ),
		'All States/Regions' => __( 'All States/Regions', 'turnkey-directories' ),
		'All Cities' => __( 'All Cities', 'turnkey-directories' ),
		'Select Country First' => __( 'Select Country First', 'turnkey-directories' ),
		'Select State First' => __( 'Select State First', 'turnkey-directories' ),
		'Geolocation is not supported by this browser' => __( 'Geolocation is not supported by this browser', 'turnkey-directories' ),
		'Finding...' => __( 'Finding...', 'turnkey-directories' ),
		'Found your location! Showing nearby businesses.' => __( 'Found your location! Showing nearby businesses.', 'turnkey-directories' ),
		'Could not get your location' => __( 'Could not get your location', 'turnkey-directories' ),
		'Location access denied. Please enable location services.' => __( 'Location access denied. Please enable location services.', 'turnkey-directories' ),
		'Location information is unavailable.' => __( 'Location information is unavailable.', 'turnkey-directories' ),
		'Location request timed out.' => __( 'Location request timed out.', 'turnkey-directories' ),
		'No Image Available' => __( 'No Image Available', 'turnkey-directories' ),
		'Loading more businesses...' => __( 'Loading more businesses...', 'turnkey-directories' ),
		'Failed to load more businesses.' => __( 'Failed to load more businesses.', 'turnkey-directories' ),
		'Try again' => __( 'Try again', 'turnkey-directories' ),
		'Failed to load business details' => __( 'Failed to load business details', 'turnkey-directories' ),
		'Retry' => __( 'Retry', 'turnkey-directories' ),

		// Strings from turnkeydir-mobile-interactions.js.
		'Load More' => __( 'Load More', 'turnkey-directories' ),
		'Failed to load more businesses. Please try again.' => __( 'Failed to load more businesses. Please try again.', 'turnkey-directories' ),
		'No description has been added for this business yet.' => __( 'No description has been added for this business yet.', 'turnkey-directories' ),
		'Quick View' => __( 'Quick View', 'turnkey-directories' ),
		'View' => __( 'View', 'turnkey-directories' ),
		'Business Details' => __( 'Business Details', 'turnkey-directories' ),
		'Close quick view' => __( 'Close quick view', 'turnkey-directories' ),
		'Visit Website' => __( 'Visit Website', 'turnkey-directories' ),
		'Business Hours' => __( 'Business Hours', 'turnkey-directories' ),
		'Call Now' => __( 'Call Now', 'turnkey-directories' ),
		'Mon' => __( 'Mon', 'turnkey-directories' ),
		'Tue' => __( 'Tue', 'turnkey-directories' ),
		'Wed' => __( 'Wed', 'turnkey-directories' ),
		'Thu' => __( 'Thu', 'turnkey-directories' ),
		'Fri' => __( 'Fri', 'turnkey-directories' ),
		'Sat' => __( 'Sat', 'turnkey-directories' ),
		'Sun' => __( 'Sun', 'turnkey-directories' ),
		/* translators: %s: business name */
		'Check out %s' => __( 'Check out %s', 'turnkey-directories' ),

		// Strings from turnkeydir-map-integration.js.
		'View Type' => __( 'View Type', 'turnkey-directories' ),
		'List View' => __( 'List View', 'turnkey-directories' ),
		'Map View' => __( 'Map View', 'turnkey-directories' ),
		'Map' => __( 'Map', 'turnkey-directories' ),
		'List' => __( 'List', 'turnkey-directories' ),
		'Unknown Business' => __( 'Unknown Business', 'turnkey-directories' ),
		'Map Unavailable' => __( 'Map Unavailable', 'turnkey-directories' ),
		'Unable to load map. Please check your internet connection.' => __( 'Unable to load map. Please check your internet connection.', 'turnkey-directories' ),

		// Strings from turnkeydir-mobile-business-listing.js.
		'Business Image' => __( 'Business Image', 'turnkey-directories' ),
		'Load More Reviews' => __( 'Load More Reviews', 'turnkey-directories' ),

		// Strings from turnkeydir-live-hours.js (it also uses 'Open', 'Closed',
		// 'Unknown' and 'closes %s', listed above for turnkeydir-niche-page.js).
		'Open 24 hours' => __( 'Open 24 hours', 'turnkey-directories' ),
		/* translators: %s: today's opening hours, e.g. "9:00 AM - 5:00 PM". */
		'Today: %s' => __( 'Today: %s', 'turnkey-directories' ),
	);
}

/**
 * Admin script text, keyed by the English string.
 *
 * @return array<string,string>
 */
function turnkeydir_admin_js_i18n_strings() {
	return array(
		// Strings from turnkeydir-admin-tabs.js.
		'You have unsaved changes' => __( 'You have unsaved changes', 'turnkey-directories' ),
		'Discard' => __( 'Discard', 'turnkey-directories' ),
		'Save Changes' => __( 'Save Changes', 'turnkey-directories' ),

		// Strings from turnkeydir-analytics-dashboard.js.
		'Sessions' => __( 'Sessions', 'turnkey-directories' ),
		'Pageviews' => __( 'Pageviews', 'turnkey-directories' ),
		'Bounce Rate %' => __( 'Bounce Rate %', 'turnkey-directories' ),
		'Search Clicks' => __( 'Search Clicks', 'turnkey-directories' ),
		'CTR %' => __( 'CTR %', 'turnkey-directories' ),
		'Avg Position' => __( 'Avg Position', 'turnkey-directories' ),
		'End date must be after start date.' => __( 'End date must be after start date.', 'turnkey-directories' ),
		'Maximum range is 90 days.' => __( 'Maximum range is 90 days.', 'turnkey-directories' ),
		'Jan' => __( 'Jan', 'turnkey-directories' ),
		'Feb' => __( 'Feb', 'turnkey-directories' ),
		'Mar' => __( 'Mar', 'turnkey-directories' ),
		'Apr' => __( 'Apr', 'turnkey-directories' ),
		/* translators: three-letter abbreviation of the month May */
		'May' => __( 'May', 'turnkey-directories' ),
		'Jun' => __( 'Jun', 'turnkey-directories' ),
		'Jul' => __( 'Jul', 'turnkey-directories' ),
		'Aug' => __( 'Aug', 'turnkey-directories' ),
		'Sep' => __( 'Sep', 'turnkey-directories' ),
		'Oct' => __( 'Oct', 'turnkey-directories' ),
		'Nov' => __( 'Nov', 'turnkey-directories' ),
		'Dec' => __( 'Dec', 'turnkey-directories' ),
		'Select a site...' => __( 'Select a site...', 'turnkey-directories' ),
		'No sites found' => __( 'No sites found', 'turnkey-directories' ),
		'Failed to load sites' => __( 'Failed to load sites', 'turnkey-directories' ),
		'Please enter a Search Console property URL.' => __( 'Please enter a Search Console property URL.', 'turnkey-directories' ),
		'Save & Continue' => __( 'Save & Continue', 'turnkey-directories' ),
		'Failed to save. Please try again.' => __( 'Failed to save. Please try again.', 'turnkey-directories' ),
		/* translators: %s: number of sessions */
		'%s sessions' => __( '%s sessions', 'turnkey-directories' ),

		// Strings from turnkeydir-analytics-map.js.
		'Users:' => __( 'Users:', 'turnkey-directories' ),
		'Sessions:' => __( 'Sessions:', 'turnkey-directories' ),
		'Clicks:' => __( 'Clicks:', 'turnkey-directories' ),

		// Strings from turnkeydir-edit-listing.js.
		'Invalid file type. Supported: JPEG, PNG, GIF, WebP, HEIC, AVIF, BMP, TIFF.' => __( 'Invalid file type. Supported: JPEG, PNG, GIF, WebP, HEIC, AVIF, BMP, TIFF.', 'turnkey-directories' ),
		'File is too large. Maximum size is 50MB.' => __( 'File is too large. Maximum size is 50MB.', 'turnkey-directories' ),
		'Business Image' => __( 'Business Image', 'turnkey-directories' ),
		/* translators: separator between opening and closing time in the working-hours editor */
		'to' => __( 'to', 'turnkey-directories' ),
		'Closed' => __( 'Closed', 'turnkey-directories' ),
		'Failed to revert.' => __( 'Failed to revert.', 'turnkey-directories' ),
		'Failed to revert field.' => __( 'Failed to revert field.', 'turnkey-directories' ),
		'You have unsaved changes. Are you sure you want to leave?' => __( 'You have unsaved changes. Are you sure you want to leave?', 'turnkey-directories' ),
		'Searching...' => __( 'Searching...', 'turnkey-directories' ),
		'No results found' => __( 'No results found', 'turnkey-directories' ),
		'Search failed' => __( 'Search failed', 'turnkey-directories' ),

		// Strings from turnkeydir-listings-dashboard.js.
		'Failed to load listings.' => __( 'Failed to load listings.', 'turnkey-directories' ),
		'Network error loading listings.' => __( 'Network error loading listings.', 'turnkey-directories' ),
		'Image chosen by the owner' => __( 'Image chosen by the owner', 'turnkey-directories' ),
		'Street-view photo' => __( 'Street-view photo', 'turnkey-directories' ),
		'Photo from imported data' => __( 'Photo from imported data', 'turnkey-directories' ),
		'No Image' => __( 'No Image', 'turnkey-directories' ),
		/* translators: %s: number of listings that show a street-view photo (e.g. "1,234" or "12.3K") */
		'Street view: %s' => __( 'Street view: %s', 'turnkey-directories' ),
		/* translators: Image filter option on Manage Listings. 1: option name (e.g. "No image"), 2: number of listings */
		'%1$s (%2$s)' => __( '%1$s (%2$s)', 'turnkey-directories' ),
		'Edited' => __( 'Edited', 'turnkey-directories' ),
		/* translators: listing status badge: the listing has not been edited */
		'Default' => __( 'Default', 'turnkey-directories' ),
		'View' => __( 'View', 'turnkey-directories' ),
		'Edit' => __( 'Edit', 'turnkey-directories' ),
		/* translators: %s: total number of listings, wrapped in <strong> tags */
		'All %s listings are selected.' => __( 'All %s listings are selected.', 'turnkey-directories' ),
		'Clear selection' => __( 'Clear selection', 'turnkey-directories' ),
		/* translators: %s: number of listings on the current page, wrapped in <strong> tags */
		'All %s listings on this page are selected.' => __( 'All %s listings on this page are selected.', 'turnkey-directories' ),
		/* translators: %s: total number of listings */
		'Select all %s listings' => __( 'Select all %s listings', 'turnkey-directories' ),
		/* translators: confirmation before "Select all" + Delete with a search or filter set. %s: number of listings that match (keep it apart from a counted noun: the script can't pick a plural form) */
		'Delete the listings that match your search and filters (%s)? This cannot be undone.' => __( 'Delete the listings that match your search and filters (%s)? This cannot be undone.', 'turnkey-directories' ),
		/* translators: confirmation before "Select all" + Delete without a search or filter. %s: number of listings in the directory (keep it apart from a counted noun: the script can't pick a plural form) */
		'Delete every listing in your directory (%s in total)? This cannot be undone.' => __( 'Delete every listing in your directory (%s in total)? This cannot be undone.', 'turnkey-directories' ),
		/* translators: progress while deleting many listings. %s: number of listings deleted until now (keep it apart from a counted noun: the script can't pick a plural form) */
		'Deleting listings... Deleted so far: %s.' => __( 'Deleting listings... Deleted so far: %s.', 'turnkey-directories' ),
		'No listings match your search and filters.' => __( 'No listings match your search and filters.', 'turnkey-directories' ),
		'Try other filters, or show all listings again.' => __( 'Try other filters, or show all listings again.', 'turnkey-directories' ),
		'Show all listings' => __( 'Show all listings', 'turnkey-directories' ),
		/* translators: %s: total number of pages (shown next to the "Go to page" input) */
		'of %s page' => __( 'of %s page', 'turnkey-directories' ),
		/* translators: %s: total number of pages (shown next to the "Go to page" input) */
		'of %s pages' => __( 'of %s pages', 'turnkey-directories' ),
		/* translators: shown on Manage Listings after "Find street-view photos" started the search */
		'Looking for street-view photos in the background. You can follow the progress in Settings › Integrations.' => __( 'Looking for street-view photos in the background. You can follow the progress in Settings › Integrations.', 'turnkey-directories' ),
		/* translators: link from Manage Listings to the street-view search progress in Settings > Integrations */
		'View progress' => __( 'View progress', 'turnkey-directories' ),

		// Strings from turnkeydir-settings-tab.js.
		/* translators: %s: error message */
		'Error: %s' => __( 'Error: %s', 'turnkey-directories' ),
		'Unknown' => __( 'Unknown', 'turnkey-directories' ),
		/* translators: %s: error message */
		'Save failed: %s' => __( 'Save failed: %s', 'turnkey-directories' ),
		'Look for street-view photos again for every listing with a map location? The photos shown now stay until a newer one is found. This runs in the background, so you can leave this page.' => __( 'Look for street-view photos again for every listing with a map location? The photos shown now stay until a newer one is found. This runs in the background, so you can leave this page.', 'turnkey-directories' ),

		// Strings from turnkeydir-sitemap-tab.js.
		/* translators: link label for a search engine tool link */
		'Open' => __( 'Open', 'turnkey-directories' ),

		// Strings from turnkeydir-wizard.js.
		'Pending' => __( 'Pending', 'turnkey-directories' ),
		'Current' => __( 'Current', 'turnkey-directories' ),
		'Done' => __( 'Done', 'turnkey-directories' ),
		'API key should start with "MLY|"' => __( 'API key should start with "MLY|"', 'turnkey-directories' ),
		'Mapillary API key should start with "MLY|".' => __( 'Mapillary API key should start with "MLY|".', 'turnkey-directories' ),
		'Network error. Please check your connection and try again.' => __( 'Network error. Please check your connection and try again.', 'turnkey-directories' ),
		'Loading...' => __( 'Loading...', 'turnkey-directories' ),
	);
}

/**
 * Inline script that defines a window.* text object for the scripts.
 *
 * @param string $name    Global variable name.
 * @param array  $strings Strings keyed by their English text.
 * @return string
 */
function turnkeydir_js_i18n_script( $name, $strings ) {
	return 'window.' . $name . ' = ' . wp_json_encode( $strings, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE ) . ';';
}

/**
 * Print the front-end text object in <head> on directory pages, so it
 * exists before any plugin script runs.
 */
function turnkeydir_print_js_i18n() {
	if ( ! function_exists( 'turnkeydir_is_plugin_page' ) || ! turnkeydir_is_plugin_page() ) {
		return;
	}
	wp_print_inline_script_tag( turnkeydir_js_i18n_script( 'turnkeydirI18n', turnkeydir_js_i18n_strings() ), array( 'id' => 'turnkeydir-i18n' ) );
}
add_action( 'wp_head', 'turnkeydir_print_js_i18n', 2 );

/**
 * Print the admin text object in <head> on the plugin's admin screens.
 */
function turnkeydir_print_admin_js_i18n() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || false === strpos( (string) $screen->id, 'turnkeydir' ) ) {
		return;
	}
	wp_print_inline_script_tag( turnkeydir_js_i18n_script( 'turnkeydirAdminI18n', turnkeydir_admin_js_i18n_strings() ), array( 'id' => 'turnkeydir-admin-i18n' ) );
}
add_action( 'admin_print_scripts', 'turnkeydir_print_admin_js_i18n', 1 );
