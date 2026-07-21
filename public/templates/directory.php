<?php
/**
 * Template for displaying the business directory
 */

// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Render everything inside a function so no template variable leaks into
// the global namespace: WordPress includes template_include templates at
// global scope (wp.org PrefixAllGlobals). Invoked at the end of this file.
function turnkeydir_render_directory_template() {
global $wpdb, $wp_query;



// Get the header
turnkeydir_get_header();

// Get directory data
$directory_data = TURNKEYDIR_Directory::get_directory_data();
$listings = $directory_data['listings'];
$paged = $directory_data['paged'];
$total_pages = $directory_data['total_pages'];
$total_listings = $directory_data['total_listings'];
?>

<div class="tkd-directory-container">
    <div class="tkd-directory-header">
        <h1 class="tkd-directory-title">Business Directory</h1>
        <p class="tkd-directory-meta">
            Displaying <?php echo esc_html( count($listings) ); ?> listings 
            (page <?php echo esc_html( $paged ); ?> of <?php echo esc_html( $total_pages ); ?>) 
            from a total of <?php echo esc_html( $total_listings ); ?> listings.
        </p>
    </div>

    <div class="tkd-directory-content">
        <?php if (empty($listings)) : ?>
            <div class="tkd-no-listings">
                <p>No listings found. Please check back later.</p>
            </div>
        <?php else : ?>
            <table class="tkd-directory-table">
                <thead>
                    <tr>
                        <th>Business Name</th>
                        <th>Category</th>
                        <th>Location</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($listings as $listing) : ?>
                        <tr>
                            <td><?php echo esc_html($listing->business_name); ?></td>
                            <td><?php echo esc_html($listing->business_niche); ?></td>
                            <td>
                                <?php 
                                $location_parts = array();
                                if (!empty($listing->city)) $location_parts[] = $listing->city;
                                if (!empty($listing->state)) $location_parts[] = $listing->state;
                                if (!empty($listing->country)) $location_parts[] = $listing->country;
                                echo esc_html(implode(', ', $location_parts));
                                ?>
                            </td>
                            <td>
                                <a href="<?php echo esc_url(TURNKEYDIR_Listing::get_listing_permalink($listing)); ?>" class="tkd-view-button">View</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <?php if ($total_pages > 1) : ?>
        <div class="tkd-directory-pagination">
            <?php if ($paged > 1) : ?>
                <a href="<?php echo esc_url(home_url('/directory/page/' . ($paged - 1))); ?>" class="tkd-pagination-previous">&laquo; Previous</a>
            <?php endif; ?>
            
            <span class="tkd-pagination-pages">
                Page <?php echo esc_html( $paged ); ?> of <?php echo esc_html( $total_pages ); ?>
            </span>
            
            <?php if ($paged < $total_pages) : ?>
                <a href="<?php echo esc_url(home_url('/directory/page/' . ($paged + 1))); ?>" class="tkd-pagination-next">Next &raquo;</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php
// Get the footer
turnkeydir_get_footer();
?> 
<?php
}
turnkeydir_render_directory_template();
