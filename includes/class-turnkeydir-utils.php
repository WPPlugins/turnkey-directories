<?php
/**
 * TurnkeyDir Utility Functions
 * 
 * Centralized utility functions used across templates and classes.
 * This class consolidates duplicate functions to ensure maintainability.
 *
 * @package TurnKey_Directories
 * @since 2.0.2
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('turnkeydir_get_specialties_for_niche')) {

    /**
     * Resolve a niche/category name to an appropriate list of specialties.
     *
     * Single source of truth for the directory's "Specialties" feature
     * (previously duplicated in 3 templates with naive substring matching that
     * mapped e.g. "Roofing Contractor" to the generic *contractor* list —
     * Drywall/Bathroom/Kitchen — instead of roofing). Matching order:
     *   1. exact alias  2. exact map key
     *   3. longest whole-phrase match (multi-word aliases like "roofing
     *      contractor" outrank the bare "contractor" key, so the most specific
     *      trade wins)
     *   4. a niche-aware GENERIC fallback that is never a wrong specific service.
     *
     * @param string $category The business niche/category (any free text).
     * @return string[] Specialty labels.
     */
    function turnkeydir_get_specialties_for_niche($category) {
        /**
         * Filters the services shown for a category.
         *
         * @since 3.1.13
         *
         * @param string[] $specialties Services.
         * @param string   $category    The business niche/category, as stored.
         */
        return (array) apply_filters('turnkeydir_specialties_for_niche', turnkeydir_match_specialties($category), $category);
    }
}

if (!function_exists('turnkeydir_match_specialties')) {

    /**
     * The plugin's own services for a category (matching order: see above).
     *
     * @param string $category The business niche/category (any free text).
     * @return string[] Specialty labels.
     */
    function turnkeydir_match_specialties($category) {
        $norm = preg_replace('/\s+/', ' ', trim(strtolower(str_replace(array('-', '_', '/'), ' ', (string) $category))));
        if ($norm === '') {
            return turnkeydir_generic_specialties($category);
        }

        $map = array(
            'tree service'   => array('Tree Removal', 'Tree Trimming', 'Stump Grinding', 'Emergency Tree Service', 'Storm Cleanup', 'Tree Pruning', 'Land Clearing', 'Brush Removal', 'Tree Cabling', 'Tree Health Checks'),
            'chimney sweep'  => array('Chimney Sweeping', 'Chimney Inspection', 'Chimney Repair', 'Chimney Caps', 'Chimney Liners', 'Creosote Removal', 'Crown Repair', 'Flashing Repair', 'Masonry Repair', 'Dryer Vent Cleaning'),
            'insulation'     => array('Attic Insulation', 'Blown-In Insulation', 'Spray Foam Insulation', 'Batt Insulation', 'Air Sealing', 'Insulation Removal', 'Crawl Space Insulation', 'Wall Insulation', 'Basement Insulation', 'Soundproofing'),
            'plumber'        => array('Emergency Repairs', 'Installation Services', 'Maintenance', 'Drain Cleaning', 'Water Heater Repair', 'Pipe Replacement', 'Leak Detection', 'Bathroom Remodeling', 'Kitchen Plumbing', 'Sewer Line Services'),
            'electrician'    => array('Electrical Repairs', 'Installation', 'Safety Inspections', 'Panel Upgrades', 'Outlet Installation', 'Lighting Installation', 'Ceiling Fans', 'Smart Home Wiring', 'Generator Installation', 'Electrical Troubleshooting'),
            'contractor'     => array('Renovations', 'New Construction', 'Repairs', 'Kitchen Remodeling', 'Bathroom Renovation', 'Flooring Installation', 'Drywall Services', 'Painting', 'Deck Building', 'Home Additions'),
            'roofer'         => array('Roof Repairs', 'Roof Installation', 'Roof Inspections', 'Shingle Replacement', 'Gutter Installation', 'Roof Cleaning', 'Emergency Tarping', 'Skylight Installation', 'Chimney Repair', 'Storm Damage Repair'),
            'hvac'           => array('Heating', 'Cooling', 'Ventilation', 'AC Installation', 'Furnace Repair', 'Duct Cleaning', 'Heat Pump Services', 'Thermostat Installation', 'Air Quality Testing', 'Energy Audits'),
            'cleaner'        => array('Residential Cleaning', 'Commercial Cleaning', 'Deep Cleaning', 'Move-in/out Cleaning', 'Post-construction Cleanup', 'Window Cleaning', 'Carpet Cleaning', 'Pressure Washing', 'Office Cleaning', 'One-time Service'),
            'landscaper'     => array('Lawn Care', 'Garden Design', 'Tree Services', 'Irrigation Installation', 'Landscape Lighting', 'Hardscaping', 'Seasonal Cleanup', 'Mulching', 'Shrub Trimming', 'Lawn Installation'),
            'painter'        => array('Interior Painting', 'Exterior Painting', 'Color Consultation', 'Cabinet Painting', 'Deck Staining', 'Drywall Repair', 'Wallpaper Removal', 'Pressure Washing', 'Touch-up Services', 'Commercial Painting'),
            'handyman'       => array('Home Repairs', 'Assembly', 'Minor Renovations', 'Door Installation', 'Shelf Mounting', 'Fixture Installation', 'Caulking', 'Tile Repair', 'Gutter Cleaning', 'Furniture Assembly'),
            'flooring'       => array('Hardwood Floors', 'Tile Installation', 'Laminate Flooring', 'Vinyl Flooring', 'Carpet Installation', 'Floor Refinishing', 'Subfloor Repair', 'Baseboard Installation', 'Floor Leveling', 'Grout Sealing'),
            'lawyer'         => array('Legal Consultation', 'Document Preparation', 'Representation', 'Contract Review', 'Estate Planning', 'Family Law', 'Business Law', 'Real Estate Law', 'Personal Injury', 'Criminal Defense'),
            'accountant'     => array('Tax Preparation', 'Bookkeeping', 'Financial Planning', 'Business Consulting', 'Payroll Services', 'Audit Support', 'QuickBooks Setup', 'Tax Resolution', 'Estate Planning', 'Investment Advice'),
            'dentist'        => array('General Dentistry', 'Cleanings', 'Oral Health', 'Cosmetic Dentistry', 'Root Canals', 'Dental Implants', 'Teeth Whitening', 'Orthodontics', 'Emergency Dentistry', 'Pediatric Dentistry'),
            'doctor'         => array('General Medicine', 'Preventive Care', 'Consultations', 'Physical Exams', 'Chronic Disease Management', 'Vaccinations', 'Health Screenings', 'Telemedicine', 'Sports Medicine', 'Urgent Care'),
            'veterinarian'   => array('Pet Care', 'Vaccinations', 'Surgery', 'Dental Cleaning', 'Emergency Care', 'Spay/Neuter', 'Microchipping', 'Grooming', 'Boarding', 'Behavioral Consultation'),
            'mechanic'       => array('Auto Repairs', 'Maintenance', 'Diagnostics', 'Engine Repair', 'Brake Service', 'Oil Changes', 'Transmission Service', 'AC Repair', 'Tire Service', 'Electrical Repair'),
            'auto repair'    => array('Engine Repair', 'Brake Service', 'Oil Changes', 'Transmission Service', 'AC Repair', 'Tire Service', 'Electrical Repair', 'Suspension Service', 'Exhaust Repair', 'Diagnostic Services'),
            'salon'          => array('Hair Styling', 'Color Services', 'Treatments', 'Hair Extensions', 'Keratin Treatments', 'Highlights', 'Balayage', 'Perms', 'Hair Masks', 'Bridal Services'),
            'nails'          => array('Manicures', 'Pedicures', 'Gel Nails', 'Acrylic Nails', 'Nail Art', 'Dip Powder', 'Nail Repair', 'Polish Change', 'Paraffin Treatments', 'Hand & Foot Care'),
            'spa'            => array('Massage', 'Facials', 'Wellness Treatments', 'Hot Stone Massage', 'Deep Tissue Massage', 'Anti-aging Facials', 'Body Wraps', 'Aromatherapy', 'Couples Massage', 'Reflexology'),
            'barbershop'     => array('Haircuts', 'Shaving', 'Styling', 'Beard Trimming', 'Hot Towel Shaves', 'Hair Washing', 'Mustache Grooming', 'Straight Razor Shaves', 'Hair Styling', 'Scalp Treatments'),
            'restaurant'     => array('Dine-in', 'Takeout', 'Catering', 'Private Events', 'Happy Hour', 'Weekend Brunch', 'Wine Pairings', 'Delivery Service', 'Outdoor Seating', 'Live Music'),
            'cafe'           => array('Coffee', 'Light Meals', 'Pastries', 'Espresso Drinks', 'Fresh Smoothies', 'Breakfast Menu', 'Free WiFi', 'Study Space', 'Meeting Space', 'Custom Cakes'),
            'catering'       => array('Event Catering', 'Corporate Meals', 'Party Services', 'Wedding Catering', 'Holiday Parties', 'Box Lunches', 'Buffet Service', 'Formal Dinners', 'Cocktail Parties', 'Dietary Accommodations'),
            'gym'            => array('Personal Training', 'Group Classes', 'Equipment Access', 'Cardio Equipment', 'Weight Training', 'Fitness Assessments', 'Nutrition Counseling', 'Group Fitness', 'Specialty Classes', 'Locker Rooms'),
            'yoga'           => array('Classes', 'Private Sessions', 'Workshops', 'Beginner Classes', 'Advanced Poses', 'Meditation', 'Hot Yoga', 'Prenatal Yoga', 'Restorative Yoga', 'Teacher Training'),
            'massage'        => array('Therapeutic Massage', 'Relaxation', 'Pain Relief', 'Deep Tissue', 'Swedish Massage', 'Hot Stone', 'Sports Massage', 'Prenatal Massage', 'Reflexology', 'Aromatherapy'),
            'realtor'        => array('Home Sales', 'Property Management', 'Market Analysis', 'Buyer Representation', 'Seller Representation', 'Investment Properties', 'First-time Buyers', 'Luxury Homes', 'Commercial Real Estate', 'Property Valuation'),
            'insurance'      => array('Policy Quotes', 'Claims Processing', 'Coverage Review', 'Auto Insurance', 'Home Insurance', 'Life Insurance', 'Business Insurance', 'Health Insurance', 'Risk Assessment', 'Policy Bundling'),
            'computer repair'=> array('Hardware Repair', 'Software Support', 'Data Recovery', 'Virus Removal', 'Screen Repair', 'Laptop Repair', 'Desktop Repair', 'Network Setup', 'System Optimization', 'Backup Solutions'),
            'web design'     => array('Website Creation', 'Maintenance', 'SEO Services', 'E-commerce Sites', 'Mobile Responsive', 'Content Management', 'Domain Registration', 'Hosting Services', 'Digital Marketing', 'Website Updates'),
            'tutor'          => array('Academic Support', 'Test Prep', 'Skill Development', 'Math Tutoring', 'English Tutoring', 'Science Tutoring', 'SAT Prep', 'ACT Prep', 'Homework Help', 'Study Skills'),
            'music lessons'  => array('Instrument Instruction', 'Music Theory', 'Performance Training', 'Piano Lessons', 'Guitar Lessons', 'Voice Lessons', 'Beginner Instruction', 'Advanced Training', 'Recitals', 'Music Composition'),
            'store'          => array('Product Sales', 'Customer Service', 'Special Orders', 'Product Consultations', 'Returns & Exchanges', 'Gift Wrapping', 'Delivery Service', 'Loyalty Programs', 'Seasonal Sales', 'Product Demonstrations'),
            'florist'        => array('Fresh Arrangements', 'Event Flowers', 'Plant Care', 'Wedding Flowers', 'Funeral Arrangements', 'Holiday Decorations', 'Plant Sales', 'Flower Delivery', 'Custom Designs', 'Flower Subscriptions'),
            'taxi'           => array('Local Transport', 'Airport Service', 'City Tours', '24/7 Service', 'Corporate Accounts', 'Special Events', 'Long Distance', 'Medical Transport', 'Package Delivery', 'Group Transportation'),
            'moving'         => array('Residential Moving', 'Commercial Moving', 'Packing Services', 'Long Distance', 'Local Moving', 'Storage Solutions', 'Piano Moving', 'Furniture Assembly', 'Moving Supplies', 'Unpacking Services'),
            'locksmith'        => array('Lockouts', 'Lock Installation', 'Lock Rekeying', 'Key Duplication', 'Car Key Replacement', 'Safe Services', 'Deadbolt Installation', 'Smart Lock Setup', 'Emergency Lockout', 'Master Key Systems'),
            'pest control'     => array('Pest Inspection', 'Termite Treatment', 'Rodent Control', 'Bed Bug Treatment', 'Ant Control', 'Mosquito Control', 'Cockroach Removal', 'Wildlife Removal', 'Preventive Treatments', 'Eco-Friendly Options'),
            'pet grooming'     => array('Bathing', 'Haircuts & Styling', 'Nail Trimming', 'Ear Cleaning', 'De-shedding', 'Teeth Brushing', 'Flea Treatment', 'Breed-Specific Cuts', 'Cat Grooming', 'Nail Grinding'),
            'chiropractor'     => array('Spinal Adjustments', 'Back Pain Relief', 'Neck Pain Treatment', 'Sciatica Treatment', 'Posture Correction', 'Sports Injuries', 'Massage Therapy', 'Wellness Care', 'Headache Relief', 'Rehabilitation'),
            'bakery'           => array('Custom Cakes', 'Wedding Cakes', 'Fresh Bread', 'Pastries', 'Cupcakes', 'Cookies', 'Gluten-Free Options', 'Birthday Cakes', 'Catering', 'Specialty Desserts'),
            'bar'              => array('Craft Cocktails', 'Draft Beer', 'Wine Selection', 'Happy Hour', 'Live Music', 'Sports Viewing', 'Private Events', 'Bar Food', 'Outdoor Patio', 'Trivia Nights'),
            'towing'           => array('Emergency Towing', 'Roadside Assistance', 'Jump Starts', 'Tire Changes', 'Lockout Service', 'Fuel Delivery', 'Flatbed Towing', 'Long Distance Towing', 'Accident Recovery', 'Winching'),
            'garage door'      => array('Door Installation', 'Spring Repair', 'Opener Repair', 'Cable Replacement', 'Panel Replacement', 'Track Alignment', 'Remote Programming', 'Emergency Repair', 'Maintenance', 'Smart Opener Setup'),
            'fencing'          => array('Fence Installation', 'Wood Fencing', 'Vinyl Fencing', 'Chain Link Fencing', 'Privacy Fences', 'Gate Installation', 'Fence Repair', 'Aluminum Fencing', 'Custom Fencing', 'Fence Staining'),
            'pool service'     => array('Pool Cleaning', 'Chemical Balancing', 'Equipment Repair', 'Pool Opening', 'Pool Closing', 'Filter Maintenance', 'Leak Detection', 'Tile Cleaning', 'Pump Repair', 'Weekly Service'),
            'photographer'     => array('Portrait Sessions', 'Wedding Photography', 'Event Photography', 'Family Portraits', 'Headshots', 'Product Photography', 'Real Estate Photos', 'Photo Editing', 'Engagement Shoots', 'Senior Portraits'),
            'daycare'          => array('Infant Care', 'Toddler Programs', 'Preschool Curriculum', 'After-School Care', 'Summer Programs', 'Meals & Snacks', 'Early Learning', 'Outdoor Play', 'Flexible Scheduling', 'Licensed Staff'),
            'personal trainer' => array('1-on-1 Training', 'Weight Loss Programs', 'Strength Training', 'Nutrition Coaching', 'Group Sessions', 'Custom Plans', 'Fitness Assessments', 'Sports Conditioning', 'Online Coaching', 'Mobility Training'),
            'optometrist'      => array('Eye Exams', 'Contact Lens Fitting', 'Prescription Glasses', 'Vision Testing', 'Dry Eye Treatment', 'Pediatric Eye Care', 'Glaucoma Screening', 'Designer Frames', 'Sunglasses', 'Emergency Eye Care'),
            'pharmacy'         => array('Prescription Filling', 'Medication Counseling', 'Immunizations', 'Refill Reminders', 'Compounding', 'Health Screenings', 'Over-the-Counter Meds', 'Delivery Service', 'Medication Sync', 'Travel Vaccines'),
            'auto detailing'   => array('Interior Detailing', 'Exterior Detailing', 'Hand Wash', 'Wax & Polish', 'Ceramic Coating', 'Paint Correction', 'Headlight Restoration', 'Engine Cleaning', 'Odor Removal', 'Upholstery Cleaning'),
            'appliance repair' => array('Refrigerator Repair', 'Washer Repair', 'Dryer Repair', 'Dishwasher Repair', 'Oven Repair', 'Microwave Repair', 'Same-Day Service', 'Freezer Repair', 'Garbage Disposal Repair', 'Warranty Service'),
            'tattoo'           => array('Custom Tattoos', 'Cover-Ups', 'Black & Grey', 'Color Tattoos', 'Fine Line', 'Portrait Tattoos', 'Traditional Style', 'Piercings', 'Tattoo Touch-Ups', 'Flash Designs'),
        );

        // Alias phrases → a map key. Multi-word entries make the SPECIFIC trade
        // win over a generic word ("roofing contractor" beats "contractor").
        $aliases = array(
            'roofing' => 'roofer', 'roof' => 'roofer', 'roofing contractor' => 'roofer', 'roofing company' => 'roofer', 'roof repair' => 'roofer',
            'plumbing' => 'plumber', 'plumbing contractor' => 'plumber', 'plumbing company' => 'plumber',
            'electrical' => 'electrician', 'electrical contractor' => 'electrician', 'electric' => 'electrician',
            'general contractor' => 'contractor', 'construction' => 'contractor', 'remodeling' => 'contractor', 'home improvement' => 'contractor', 'builder' => 'contractor',
            'heating and cooling' => 'hvac', 'air conditioning' => 'hvac', 'hvac contractor' => 'hvac', 'heating' => 'hvac', 'furnace repair' => 'hvac',
            'flooring contractor' => 'flooring', 'floor installation' => 'flooring', 'hardwood flooring' => 'flooring', 'tile' => 'flooring',
            'house cleaning' => 'cleaner', 'cleaning service' => 'cleaner', 'maid service' => 'cleaner', 'janitorial' => 'cleaner', 'cleaning' => 'cleaner',
            'landscaping' => 'landscaper', 'lawn care' => 'landscaper', 'lawn service' => 'landscaper',
            'tree services' => 'tree service', 'tree company' => 'tree service', 'tree removal' => 'tree service', 'tree trimming' => 'tree service', 'arborist' => 'tree service', 'stump grinding' => 'tree service',
            'chimney' => 'chimney sweep', 'chimney service' => 'chimney sweep', 'chimney services' => 'chimney sweep', 'chimney cleaning' => 'chimney sweep', 'chimney repair' => 'chimney sweep',
            'insulation contractor' => 'insulation', 'insulation company' => 'insulation', 'insulation service' => 'insulation',
            'painting' => 'painter', 'painting contractor' => 'painter', 'house painting' => 'painter',
            'hair salon' => 'salon', 'beauty salon' => 'salon', 'hair stylist' => 'salon', 'hairdresser' => 'salon',
            'nail salon' => 'nails', 'nail technician' => 'nails', 'manicure' => 'nails', 'pedicure' => 'nails',
            'law firm' => 'lawyer', 'attorney' => 'lawyer', 'legal services' => 'lawyer', 'law office' => 'lawyer',
            'accounting' => 'accountant', 'cpa' => 'accountant', 'tax service' => 'accountant', 'bookkeeping' => 'accountant',
            'dental' => 'dentist', 'dental clinic' => 'dentist', 'orthodontist' => 'dentist', 'dental office' => 'dentist',
            'physician' => 'doctor', 'medical clinic' => 'doctor', 'family medicine' => 'doctor', 'clinic' => 'doctor',
            'vet' => 'veterinarian', 'animal hospital' => 'veterinarian', 'veterinary' => 'veterinarian',
            'auto repair' => 'auto repair', 'car repair' => 'auto repair', 'auto mechanic' => 'mechanic', 'auto shop' => 'auto repair', 'auto body' => 'auto repair', 'car mechanic' => 'mechanic',
            'day spa' => 'spa', 'massage spa' => 'spa', 'wellness spa' => 'spa',
            'barber' => 'barbershop', 'barber shop' => 'barbershop',
            'massage therapy' => 'massage', 'massage therapist' => 'massage',
            'pizza' => 'restaurant', 'diner' => 'restaurant', 'eatery' => 'restaurant', 'bistro' => 'restaurant', 'grill' => 'restaurant',
            'coffee shop' => 'cafe', 'coffeehouse' => 'cafe', 'espresso bar' => 'cafe',
            'fitness' => 'gym', 'fitness center' => 'gym', 'health club' => 'gym', 'crossfit' => 'gym',
            'yoga studio' => 'yoga', 'pilates' => 'yoga',
            'real estate' => 'realtor', 'real estate agent' => 'realtor', 'realty' => 'realtor', 'real estate broker' => 'realtor',
            'insurance agency' => 'insurance', 'insurance agent' => 'insurance',
            'computer repair' => 'computer repair', 'it services' => 'computer repair', 'pc repair' => 'computer repair',
            'web design' => 'web design', 'web development' => 'web design', 'website design' => 'web design',
            'tutoring' => 'tutor', 'test prep' => 'tutor',
            'music lessons' => 'music lessons', 'music school' => 'music lessons', 'music teacher' => 'music lessons',
            'flower shop' => 'florist', 'flowers' => 'florist',
            'taxi service' => 'taxi', 'cab' => 'taxi', 'rideshare' => 'taxi', 'car service' => 'taxi',
            'moving company' => 'moving', 'movers' => 'moving', 'moving service' => 'moving',
            'lock smith' => 'locksmith',
            'exterminator' => 'pest control', 'pest' => 'pest control', 'pest exterminator' => 'pest control',
            'pet groomer' => 'pet grooming', 'dog grooming' => 'pet grooming', 'groomer' => 'pet grooming', 'pet salon' => 'pet grooming',
            'chiropractic' => 'chiropractor',
            'bakeshop' => 'bakery', 'baker' => 'bakery', 'bake shop' => 'bakery',
            'pub' => 'bar', 'tavern' => 'bar', 'sports bar' => 'bar', 'cocktail bar' => 'bar', 'wine bar' => 'bar',
            'tow truck' => 'towing', 'towing service' => 'towing', 'wrecker' => 'towing',
            'garage door repair' => 'garage door', 'overhead door' => 'garage door', 'garage doors' => 'garage door',
            'fence' => 'fencing', 'fence company' => 'fencing', 'fence contractor' => 'fencing', 'fence installation' => 'fencing',
            'pool cleaning' => 'pool service', 'pool maintenance' => 'pool service', 'pool contractor' => 'pool service', 'pool company' => 'pool service',
            'photography' => 'photographer', 'photo studio' => 'photographer', 'photography studio' => 'photographer',
            'day care' => 'daycare', 'childcare' => 'daycare', 'child care' => 'daycare', 'preschool' => 'daycare', 'nursery school' => 'daycare',
            'personal training' => 'personal trainer', 'fitness trainer' => 'personal trainer',
            'eye doctor' => 'optometrist', 'optician' => 'optometrist', 'eye care' => 'optometrist', 'vision center' => 'optometrist', 'eye clinic' => 'optometrist',
            'drugstore' => 'pharmacy', 'drug store' => 'pharmacy', 'chemist' => 'pharmacy',
            'car detailing' => 'auto detailing', 'detailing' => 'auto detailing', 'car wash' => 'auto detailing', 'mobile detailing' => 'auto detailing', 'auto detail' => 'auto detailing',
            'appliance service' => 'appliance repair', 'appliance repairs' => 'appliance repair',
            'tattoo parlor' => 'tattoo', 'tattoo shop' => 'tattoo', 'tattoo studio' => 'tattoo', 'tattoo artist' => 'tattoo',
        );

        // 1. Exact alias, then 2. exact map key.
        if (isset($aliases[$norm], $map[$aliases[$norm]])) {
            return $map[$aliases[$norm]];
        }
        if (isset($map[$norm])) {
            return $map[$norm];
        }

        // 3. Longest whole-phrase match across aliases + keys. Most-specific wins.
        $padded   = ' ' . $norm . ' ';
        $best_key = '';
        $best_len = 0;
        $candidates = $aliases;
        foreach (array_keys($map) as $k) {
            if (!isset($candidates[$k])) {
                $candidates[$k] = $k;
            }
        }
        foreach ($candidates as $phrase => $key) {
            if (!isset($map[$key])) {
                continue;
            }
            if (strpos($padded, ' ' . $phrase . ' ') !== false && strlen($phrase) > $best_len) {
                $best_len = strlen($phrase);
                $best_key = $key;
            }
        }
        if ($best_key !== '') {
            return $map[$best_key];
        }

        // 4. Safe, niche-aware generic fallback.
        return turnkeydir_generic_specialties($category);
    }
}

if (!function_exists('turnkeydir_generic_specialties')) {

    /**
     * Niche-aware generic specialties for an unrecognised category.
     *
     * Returns a POOL of labels that are safe for ANY business type (service,
     * retail, food, health, beauty, professional) and can never read as a wrong
     * specific service. Four are niche-labelled ("{Niche} Services / Specialists
     * / Experts / Professionals" — these read correctly for every niche, unlike
     * "{Niche} Consulting" which is odd for a restaurant or shop) and the rest
     * are neutral business virtues. Templates render these under a category-level
     * "Common Services" heading — the same list for every listing in the niche,
     * never presented as attributes of a specific business.
     *
     * @param string $category The business niche/category.
     * @return string[] Specialty labels.
     */
    function turnkeydir_generic_specialties($category) {
        $label = trim((string) $category);
        $label = $label !== '' ? ucwords(strtolower($label)) : 'Professional';
        // Avoid "Drone Services Services" when the niche name already ends in
        // "service(s)" — use the label alone for that first item.
        $lc    = strtolower($label);
        $first = (preg_match('/\bservices?$/', $lc)) ? $label : ($label . ' Services');
        return array(
            $first,
            $label . ' Specialists',
            $label . ' Experts',
            $label . ' Professionals',
            'Experienced Professionals',
        );
    }
}

if (!function_exists('turnkeydir_blocked_image_hosts')) {

    /**
     * Hosts the plugin refuses to show listing images from (sub-domains
     * included).
     *
     * This is a BLOCKLIST, not a loader: imported data sometimes carries
     * Google API image links (Street View and Maps images on google.com /
     * googleapis.com, e.g. streetviewpixels-pa.googleapis.com). Those can
     * carry API keys and stop working without notice, so every image-render
     * path skips them (TURNKEYDIR_Listing_Image::host_allowed()). The host
     * names below are never fetched — no request of any kind is ever made
     * to them; they exist only so URLs pointing at them can be REFUSED.
     *
     * Photos from imported data hosted on googleusercontent.com (the
     * "Image URL" of Google Maps exports) are allowed since 3.1.4.
     *
     * @return string[] Host names that disqualify an image URL.
     */
    function turnkeydir_blocked_image_hosts() {
        $defaults = array('google.com', 'googleapis.com'); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- hosts whose image URLs are refused, never loaded.

        /**
         * Filters the hosts whose listing images are never shown (a host
         * also blocks its sub-domains).
         *
         * @since 3.1.4
         * @param string[] $hosts Host names, e.g. 'google.com'.
         */
        $hosts = apply_filters('turnkeydir_blocked_image_hosts', $defaults);
        if (!is_array($hosts)) {
            return $defaults;
        }
        $clean = array();
        foreach ($hosts as $host) {
            $host = is_string($host) ? strtolower(trim($host, " \t\n\r\0\x0B.")) : '';
            if ('' !== $host) {
                $clean[] = $host;
            }
        }
        return array_values(array_unique($clean));
    }
}

if (!function_exists('turnkeydir_is_blocked_image_host')) {

    /**
     * Whether an image URL points at a blocked host (see
     * turnkeydir_blocked_image_hosts()) and must not be rendered.
     *
     * @param string $url Image URL to check.
     * @return bool True when the URL is on a blocked host.
     */
    function turnkeydir_is_blocked_image_host($url) {
        if (!is_string($url) || $url === '') {
            return false;
        }
        foreach (turnkeydir_blocked_image_hosts() as $host) {
            if (stripos($url, $host) !== false) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('turnkeydir_esc_hex_rgb_component')) {

    /**
     * Safe 0–255 RGB integer as string for css rgba(...) from #RRGGBB (WP.org Plugin Check escaping).
     *
     * @param string $hex_color Color with optional leading #.
     * @param int    $pair_index Component index: 0 = R (byte 1–2), 1 = G, 2 = B.
     * @return string Escaped integer string suitable for embedding in css.
     */
    function turnkeydir_esc_hex_rgb_component($hex_color, $pair_index) {
        $h = strtolower(ltrim((string) $hex_color, '#'));
        $i = min(2, max(0, (int) $pair_index)) * 2;
        $pair = substr($h, $i, 2);
        if (strlen($pair) !== 2 || !ctype_xdigit($pair)) {
            return esc_html('0');
        }

        return esc_html((string) min(255, max(0, (int) hexdec($pair))));
    }
}

if (!function_exists('turnkeydir_esc_css_rgb_triple')) {

    /**
     * Comma-separated, escaped RGB components for css rgba(..., a).
     *
     * @param int $red   0–255.
     * @param int $green 0–255.
     * @param int $blue  0–255.
     * @return string e.g. "12,204,103" for use inside rgba(… , α).
     */
    function turnkeydir_esc_css_rgb_triple($red, $green, $blue) {
        $sanitize = static function ($c) {
            return esc_html((string) min(255, max(0, absint($c))));
        };

        return $sanitize($red) . ',' . $sanitize($green) . ',' . $sanitize($blue);
    }
}

if (!function_exists('turnkeydir_sanitize_css_unit')) {

    /**
     * Whitelist a CSS length unit for typography options.
     *
     * Unit values are stored as options and later concatenated into
     * generated stylesheet text, so anything outside the fixed unit set
     * is rejected both when saving and when emitting.
     *
     * @param string $unit    Raw unit value.
     * @param string $default Fallback when the value is not an allowed unit.
     * @return string One of px|em|rem|%|pt.
     */
    function turnkeydir_sanitize_css_unit($unit, $default = 'px') {
        $allowed = array('px', 'em', 'rem', '%', 'pt');
        $unit = strtolower(trim((string) $unit));

        return in_array($unit, $allowed, true) ? $unit : $default;
    }
}

if (!function_exists('turnkeydir_sanitize_css_font_family')) {

    /**
     * Whitelist a font-family name for generated stylesheet text.
     *
     * Only letters, digits, spaces and hyphens are accepted — enough for
     * every real typeface name and nothing that can break out of a CSS
     * declaration.
     *
     * @param string $family  Raw font family name (unquoted).
     * @param string $default Fallback family.
     * @return string Safe font family name.
     */
    function turnkeydir_sanitize_css_font_family($family, $default = 'Inter') {
        $family = trim((string) $family);
        if ('' === $family || !preg_match('/^[A-Za-z0-9][A-Za-z0-9 \-]*$/', $family)) {
            return $default;
        }

        return $family;
    }
}

/**
 * TURNKEYDIR_Utils class
 * 
 * Provides static utility methods used throughout the plugin.
 */
class TURNKEYDIR_Utils {

    /**
     * The listing-export folder (uploads/turnkeydir-exports), created and
     * locked against direct web access: exports are only served through
     * the nonce- and capability-checked admin-ajax download.
     *
     * @return string Absolute path, or '' if it can't be created.
     */
    public static function export_dir() {
        $upload_dir = wp_upload_dir(null, false);
        $dir        = $upload_dir['basedir'] . '/turnkeydir-exports';
        if (!is_dir($dir) && !wp_mkdir_p($dir)) {
            return '';
        }

        $files = array(
            '.htaccess'  => "Options -Indexes\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n",
            'index.php'  => "<?php\n// Silence is golden.\n",
            'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
        );
        foreach ($files as $name => $contents) {
            $path = $dir . '/' . $name;
            $current = file_exists($path) ? (string) file_get_contents($path) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
            if ($current !== $contents) {
                file_put_contents($path, $contents); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- protection files for our own folder.
            }
        }
        return $dir;
    }

    /**
     * Delete export files older than $max_age seconds (downloads that were
     * never collected stay otherwise forever).
     *
     * @param int $max_age Seconds.
     * @return int Files deleted.
     */
    public static function cleanup_exports($max_age = HOUR_IN_SECONDS) {
        // do_action() passes '' when the cron hook has no arguments.
        $max_age    = (int) $max_age > 0 ? (int) $max_age : HOUR_IN_SECONDS;
        $upload_dir = wp_upload_dir(null, false);
        $dir        = $upload_dir['basedir'] . '/turnkeydir-exports';
        if (!is_dir($dir)) {
            return 0;
        }
        $deleted = 0;
        foreach ((array) glob($dir . '/*.csv') as $file) {
            if (is_file($file) && filemtime($file) < time() - $max_age) {
                wp_delete_file($file);
                ++$deleted;
            }
        }
        return $deleted;
    }

    /**
     * Check if a URL is a Mapillary image URL
     * 
     * @since 2.0.2
     * @param string $url The URL to check
     * @return bool True if URL is from Mapillary, false otherwise
     */
    public static function is_mapillary_url($url) {
        return !empty($url) && (strpos($url, 'mapillary.com') !== false || strpos($url, 'mapillary') !== false);
    }

    /**
     * Whether a stored `mapillary_image_url` value would actually render as a
     * featured image on the front end.
     *
     * Uses the same rules as the pages (TURNKEYDIR_Listing_Image): markers
     * ('0', 'err'), expired photo links, viewer links without an image ID
     * and images on blocked hosts don't count.
     *
     * @since 2.16.16
     * @param string $url Stored mapillary_image_url value.
     * @return bool True if the value will display as an image, false otherwise.
     */
    public static function has_displayable_image($url) {
        if (!is_string($url)) {
            return false;
        }
        if (class_exists('TURNKEYDIR_Listing_Image')) {
            return TURNKEYDIR_Listing_Image::tier_for_row(array('mapillary_image_url' => $url)) < TURNKEYDIR_Listing_Image::TIER_NONE;
        }
        // Markers ('0', 'err', 'err2') and expired photo links are not
        // printed by the front end either.
        if ('' === TURNKEYDIR_Mapillary_API::displayable_url($url)) {
            return false;
        }
        // URLs on blocked hosts are discarded by the front-end renderer.
        if (turnkeydir_is_blocked_image_host(trim($url))) {
            return false;
        }
        return true;
    }

    /**
     * Calculate distance between two coordinates using Haversine formula
     * 
     * Returns distance in miles between two lat/lon points.
     * 
     * @since 2.0.2
     * @param float $lat1 Latitude of first point
     * @param float $lon1 Longitude of first point
     * @param float $lat2 Latitude of second point
     * @param float $lon2 Longitude of second point
     * @return float|null Distance in miles (rounded to 1 decimal), or null if coordinates invalid
     */
    public static function calculate_distance($lat1, $lon1, $lat2, $lon2) {
        if (empty($lat1) || empty($lon1) || empty($lat2) || empty($lon2)) {
            return null;
        }
        
        $earth_radius = 3959; // Earth's radius in miles
        
        // Convert degrees to radians
        $lat1_rad = deg2rad($lat1);
        $lon1_rad = deg2rad($lon1);
        $lat2_rad = deg2rad($lat2);
        $lon2_rad = deg2rad($lon2);
        
        // Calculate differences
        $delta_lat = $lat2_rad - $lat1_rad;
        $delta_lon = $lon2_rad - $lon1_rad;
        
        // Haversine formula
        $a = sin($delta_lat / 2) * sin($delta_lat / 2) +
             cos($lat1_rad) * cos($lat2_rad) *
             sin($delta_lon / 2) * sin($delta_lon / 2);
        
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        $distance = $earth_radius * $c;
        
        return round($distance, 1);
    }


    /**
     * Get specific business type for schema.org markup
     * 
     * Maps business categories to Schema.org business types for SEO.
     * 
     * @since 2.0.2
     * @param string $category The business category
     * @return string Schema.org business type
     */
    public static function get_specific_business_type($category) {
        $category_lower = strtolower($category);
        
        // Mapping of categories to specific schema types for commercial flexibility
        $business_type_map = [
            'plumber' => 'Plumber',
            'electrician' => 'Electrician', 
            'contractor' => 'GeneralContractor',
            'hvac' => 'HVACBusiness',
            'lawyer' => 'Attorney',
            'attorney' => 'Attorney',
            'doctor' => 'Physician',
            'dentist' => 'Dentist',
            'restaurant' => 'Restaurant',
            'mechanic' => 'AutomotiveBusiness',
            'auto repair' => 'AutomotiveBusiness',
            'salon' => 'BeautySalon',
            'beauty salon' => 'BeautySalon',
            'hair salon' => 'BeautySalon',
            'realtor' => 'RealEstateAgent',
            'real estate' => 'RealEstateAgent',
            'gym' => 'ExerciseGym',
            'fitness' => 'ExerciseGym',
            'cleaner' => 'LocalBusiness',
            'cleaning' => 'LocalBusiness',
            'accountant' => 'AccountingService',
            'insurance' => 'InsuranceAgency',
            'bank' => 'Bank',
            'hotel' => 'Hotel',
            'motel' => 'LodgingBusiness',
            'bed and breakfast' => 'BedAndBreakfast',
            'pharmacy' => 'Pharmacy',
            'veterinarian' => 'VeterinaryCare',
            'vet' => 'VeterinaryCare',
            'locksmith' => 'Locksmith',
            'painter' => 'LocalBusiness',
            'roofing' => 'RoofingContractor',
            'florist' => 'Florist',
            'bakery' => 'Bakery',
            'cafe' => 'CafeOrCoffeeShop',
            'coffee shop' => 'CafeOrCoffeeShop',
            'bar' => 'BarOrPub',
            'pub' => 'BarOrPub',
            'store' => 'Store',
            'shop' => 'Store'
        ];
        
        // Check for exact matches first
        if (isset($business_type_map[$category_lower])) {
            return $business_type_map[$category_lower];
        }
        
        // Check for partial matches
        foreach ($business_type_map as $key => $type) {
            if (strpos($category_lower, $key) !== false || strpos($key, $category_lower) !== false) {
                return $type;
            }
        }
        
        // Default to LocalBusiness if no specific type found
        return 'LocalBusiness';
    }

    /**
     * Get category price range indicator
     * 
     * Returns a price range indicator ($, $$, $$$) based on category.
     * 
     * @since 2.0.2
     * @param string $category The business category
     * @return string Price range indicator
     */
    public static function get_category_price_range($category) {
        $category_lower = strtolower($category);
        
        $price_map = [
            'plumber' => '$$',
            'electrician' => '$$', 
            'contractor' => '$$$',
            'hvac' => '$$',
            'lawyer' => '$$$',
            'attorney' => '$$$',
            'doctor' => '$$$',
            'dentist' => '$$$',
            'restaurant' => '$$',
            'mechanic' => '$$',
            'salon' => '$',
            'realtor' => '$$$',
            'gym' => '$',
            'cleaner' => '$',
            'accountant' => '$$',
            'insurance' => '$$',
            'hotel' => '$$',
            'pharmacy' => '$',
            'veterinarian' => '$$',
            'locksmith' => '$$',
            'painter' => '$',
            'roofing' => '$$',
            'florist' => '$',
            'bakery' => '$',
            'cafe' => '$',
            'bar' => '$',
            'store' => '$'
        ];
        
        // Check for matches
        foreach ($price_map as $key => $price) {
            if (strpos($category_lower, $key) !== false || strpos($key, $category_lower) !== false) {
                return $price;
            }
        }
        
        // Default to moderate pricing
        return '$$';
    }

    /**
     * Resolve a URL country slug (as used in /niche/<country>/...) into a
     * human-readable country name for use in Schema.org `Country.name`
     * and similar string fields.
     *
     * The directory plugin is sold worldwide. Hardcoding "United States"
     * everywhere — as the legacy templates did — produces wrong markup
     * for any non-US directory and trains search engines to expect the
     * wrong jurisdiction. This helper maps the lowercase ISO 3166-1
     * alpha-2 code (which the slug normally is) onto an English name.
     *
     * Falls back to an uppercased slug when no mapping is known (e.g.
     * "xx" → "XX"). That's still a defensible value: Schema.org accepts
     * either the country name or the ISO code in `Country.name`.
     *
     * @param string $slug URL country slug (e.g. "us", "gb", "de").
     * @return string Human-readable country name.
     */
    public static function get_country_name_from_slug($slug) {
        $code = strtolower(trim((string) $slug));
        if ($code === '') {
            return '';
        }
        $map = self::country_slug_map();
        if (isset($map[$code])) {
            return $map[$code];
        }
        // Multi-word slugs ("united-states-of-america") read better title-cased
        // than shouted; bare 2-3 letter codes stay uppercased ("US", "EU").
        if (strpos($code, '-') !== false || strlen($code) > 3) {
            return ucwords(str_replace('-', ' ', $code));
        }
        return strtoupper($code);
    }

    /**
     * Resolve a URL country slug into the ISO 3166-1 alpha-2 code that
     * belongs in Schema.org's `PostalAddress.addressCountry`. Google's
     * structured-data parser accepts the 2-letter code preferentially.
     *
     * For the common case where the URL slug already IS the alpha-2
     * code (e.g. "us", "gb"), this is just strtoupper. For longer slugs
     * like "united-states", we resolve via the same map.
     *
     * @param string $slug URL country slug.
     * @return string Uppercase ISO 3166-1 alpha-2 code (or uppercased
     *                slug if unrecognised).
     */
    public static function get_country_iso_from_slug($slug) {
        $code = strtolower(trim((string) $slug));
        if ($code === '') {
            return '';
        }
        if (strlen($code) === 2) {
            return strtoupper($code);
        }
        $reverse = array_flip(self::country_slug_map());
        // Try to match by name (e.g. "united-states" → "united states" → "us")
        $name_key = str_replace('-', ' ', $code);
        $name_key = ucwords($name_key);
        if (isset($reverse[$name_key])) {
            return strtoupper($reverse[$name_key]);
        }
        return strtoupper($code);
    }

    /**
     * Internal: the slug → English country name map. Covers the most
     * common directory markets; extend as needed. Keys are lowercase
     * ISO 3166-1 alpha-2; values are commonly-used English names.
     *
     * @return array<string,string>
     */
    private static function country_slug_map() {
        return [
            'us' => 'United States',
            'ca' => 'Canada',
            'mx' => 'Mexico',
            'gb' => 'United Kingdom',
            'uk' => 'United Kingdom',
            'ie' => 'Ireland',
            'au' => 'Australia',
            'nz' => 'New Zealand',
            'de' => 'Germany',
            'at' => 'Austria',
            'ch' => 'Switzerland',
            'fr' => 'France',
            'es' => 'Spain',
            'it' => 'Italy',
            'pt' => 'Portugal',
            'nl' => 'Netherlands',
            'be' => 'Belgium',
            'lu' => 'Luxembourg',
            'dk' => 'Denmark',
            'se' => 'Sweden',
            'no' => 'Norway',
            'fi' => 'Finland',
            'is' => 'Iceland',
            'pl' => 'Poland',
            'cz' => 'Czechia',
            'sk' => 'Slovakia',
            'hu' => 'Hungary',
            'ro' => 'Romania',
            'bg' => 'Bulgaria',
            'gr' => 'Greece',
            'hr' => 'Croatia',
            'si' => 'Slovenia',
            'rs' => 'Serbia',
            'tr' => 'Turkey',
            'ru' => 'Russia',
            'ua' => 'Ukraine',
            'br' => 'Brazil',
            'ar' => 'Argentina',
            'cl' => 'Chile',
            'co' => 'Colombia',
            'pe' => 'Peru',
            'za' => 'South Africa',
            'ng' => 'Nigeria',
            'ke' => 'Kenya',
            'eg' => 'Egypt',
            'ma' => 'Morocco',
            'ae' => 'United Arab Emirates',
            'sa' => 'Saudi Arabia',
            'il' => 'Israel',
            'in' => 'India',
            'pk' => 'Pakistan',
            'bd' => 'Bangladesh',
            'lk' => 'Sri Lanka',
            'cn' => 'China',
            'hk' => 'Hong Kong',
            'tw' => 'Taiwan',
            'jp' => 'Japan',
            'kr' => 'South Korea',
            'sg' => 'Singapore',
            'my' => 'Malaysia',
            'th' => 'Thailand',
            'vn' => 'Vietnam',
            'ph' => 'Philippines',
            'id' => 'Indonesia',
        ];
    }
}

/**
 * Template helper functions (turnkeydir_-prefixed wrappers around TURNKEYDIR_Utils).
 *
 * wp.org prefixing: every global function this plugin declares carries the
 * turnkeydir_ prefix to avoid collisions with other plugins/themes.
 */

if (!function_exists('turnkeydir_is_mapillary_url')) {
    /**
     * Check if a URL is a Mapillary image URL
     *
     * @param string $url The URL to check
     * @return bool True if URL is from Mapillary
     */
    function turnkeydir_is_mapillary_url($url) {
        return TURNKEYDIR_Utils::is_mapillary_url($url);
    }
}

if (!function_exists('turnkeydir_calculate_distance')) {
    /**
     * Calculate distance between two coordinates using Haversine formula
     *
     * @param float $lat1 Latitude of first point
     * @param float $lon1 Longitude of first point
     * @param float $lat2 Latitude of second point
     * @param float $lon2 Longitude of second point
     * @return float|null Distance in miles
     */
    function turnkeydir_calculate_distance($lat1, $lon1, $lat2, $lon2) {
        return TURNKEYDIR_Utils::calculate_distance($lat1, $lon1, $lat2, $lon2);
    }
}

if (!function_exists('turnkeydir_get_specific_business_type')) {
    /**
     * Get specific business type for schema.org markup
     *
     * @param string $category The business category
     * @return string Schema.org business type
     */
    function turnkeydir_get_specific_business_type($category) {
        return TURNKEYDIR_Utils::get_specific_business_type($category);
    }
}

if (!function_exists('turnkeydir_get_category_price_range')) {
    /**
     * Get category price range indicator
     *
     * @param string $category The business category
     * @return string Price range indicator
     */
    function turnkeydir_get_category_price_range($category) {
        return TURNKEYDIR_Utils::get_category_price_range($category);
    }
}

if (!function_exists('turnkeydir_get_country_name')) {
    /**
     * Resolve URL country slug → human-readable country name.
     * See TURNKEYDIR_Utils::get_country_name_from_slug() for details.
     *
     * @param string $slug Country slug (e.g. 'us', 'gb').
     * @return string English country name (or uppercased slug fallback).
     */
    function turnkeydir_get_country_name($slug) {
        return TURNKEYDIR_Utils::get_country_name_from_slug($slug);
    }
}

if (!function_exists('turnkeydir_get_country_iso')) {
    /**
     * Resolve URL country slug → ISO 3166-1 alpha-2 code suitable for
     * Schema.org `PostalAddress.addressCountry`.
     * See TURNKEYDIR_Utils::get_country_iso_from_slug() for details.
     *
     * @param string $slug Country slug.
     * @return string Uppercase alpha-2 code.
     */
    function turnkeydir_get_country_iso($slug) {
        return TURNKEYDIR_Utils::get_country_iso_from_slug($slug);
    }
}
