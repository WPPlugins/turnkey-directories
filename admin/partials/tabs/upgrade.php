<?php
/**
 * Upgrade page — informational comparison with the separate Pro add-on.
 *
 * This plugin is complete and fully functional on its own. "TurnKey
 * Directories Pro" is a SEPARATE plugin sold on turnkeydirectories.com
 * (never hosted on WordPress.org); it adds its own features on top of this
 * one. This page only describes that separate product and links to its
 * website — nothing in this plugin is unlocked, limited, or changed by it.
 * Checkout URLs route through turnkeydir_upgrade_url()/turnkeydir_pricing_url() filters.
 *
 * @package TurnKey_Directories
 * @subpackage Admin/Partials
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plan headers for the separate Pro add-on (plus this free plugin for context).
$turnkeydir_plans = array(
	'free'    => array( 'name' => __( 'Free', 'turnkey-directories' ),    'price' => '$0',     'annual' => '' ),
	'starter' => array( 'name' => __( 'Starter', 'turnkey-directories' ), 'price' => '$299',   'annual' => '$129/yr' ),
	'growth'  => array( 'name' => __( 'Growth', 'turnkey-directories' ),  'price' => '$549',   'annual' => '$199/yr' ),
	'pro'     => array( 'name' => __( 'Pro', 'turnkey-directories' ),     'price' => '$899',   'annual' => '$329/yr' ),
	'agency'  => array( 'name' => __( 'Agency', 'turnkey-directories' ),  'price' => '$1,499', 'annual' => '$549/yr' ),
);
$turnkeydir_order = array_keys( $turnkeydir_plans ); // free, starter, growth, pro, agency

// Feature matrix for the ADD-ON's own features. Rows list only what the
// separate add-on itself provides; everything this free plugin does is listed
// in the "included in every plan" note below the table.
// Values: true = included, false = not included, string = a specific value.
$turnkeydir_rows = array(
	__( 'Bulk CSV/XLSX import', 'turnkey-directories' )         => array( false, '10,000', '30,000', '50,000', '50,000' ),
	__( 'Bulk data import via the Outscraper API', 'turnkey-directories' ) => array( false, false, true, true, true ),
	// Free (GPL, no license system) installs on any number of sites; the
	// per-site counts describe the separate Pro add-on's license only.
	__( 'Site activations', 'turnkey-directories' )             => array( __( 'Unlimited', 'turnkey-directories' ), '1', '1', '1', __( 'Unlimited', 'turnkey-directories' ) ),
	__( 'Reviews (Google import + on-site)', 'turnkey-directories' ) => array( false, true, true, true, true ),
	__( 'Google Indexing API', 'turnkey-directories' )          => array( false, true, true, true, true ),
	__( 'IndexNow (Bing / Yandex / Seznam / Naver)', 'turnkey-directories' ) => array( false, false, true, true, true ),
	__( 'Claimable listings', 'turnkey-directories' )           => array( false, true, true, true, true ),
	__( 'Customer portal', 'turnkey-directories' )              => array( false, true, true, true, true ),
	__( 'Stripe billing', 'turnkey-directories' )               => array( false, true, true, true, true ),
	__( 'Owner subscription plans', 'turnkey-directories' )     => array( false, '2', __( 'Unlimited', 'turnkey-directories' ), __( 'Unlimited', 'turnkey-directories' ), __( 'Unlimited', 'turnkey-directories' ) ),
	__( 'Display ad zones', 'turnkey-directories' )             => array( false, true, true, true, true ),
	__( 'A la carte upgrade marketplace', 'turnkey-directories' ) => array( false, false, true, true, true ),
	__( 'Sponsored placement', 'turnkey-directories' )          => array( false, false, true, true, true ),
	__( 'Keyword tracker (base tabs)', 'turnkey-directories' )  => array( false, false, true, true, true ),
	__( 'Keyword tracker (Opportunities + Cannibalization)', 'turnkey-directories' ) => array( false, false, false, true, true ),
	__( 'Network Hub', 'turnkey-directories' )                  => array( false, false, true, true, true ),
	__( 'Email support', 'turnkey-directories' )                => array( false, true, true, true, true ),
	__( 'Priority email', 'turnkey-directories' )               => array( false, false, true, true, true ),
	__( 'Direct Discord access', 'turnkey-directories' )        => array( false, false, false, true, true ),
);
?>

<div class="tkd-upgrade-hub">

	<div class="tkd-up-head">
		<h2><?php esc_html_e( 'TurnKey Directories Pro (separate add-on)', 'turnkey-directories' ); ?></h2>
		<p><?php esc_html_e( 'This plugin is complete and fully functional on its own — unlimited manual listings, directory pages, schema, sitemaps, analytics, and branding controls are all included. TurnKey Directories Pro is a separate plugin, sold on our website, that adds bulk import, monetization, and SEO tooling on top. It installs alongside this plugin; your data and settings carry over as-is.', 'turnkey-directories' ); ?></p>
		<a class="tkd-up-fullpricing" href="<?php echo esc_url( turnkeydir_pricing_url() ); ?>" target="_blank" rel="noopener">
			<?php esc_html_e( 'See full pricing and FAQs', 'turnkey-directories' ); ?> &rarr;
		</a>
	</div>

	<div class="tkd-up-table-wrap">
		<table class="tkd-up-table">
			<thead>
				<tr>
					<th class="tkd-up-feat-col"><?php esc_html_e( 'Feature', 'turnkey-directories' ); ?></th>
					<?php foreach ( $turnkeydir_order as $turnkeydir_slug ) : ?>
						<th>
							<div class="tkd-up-plan-name"><?php echo esc_html( $turnkeydir_plans[ $turnkeydir_slug ]['name'] ); ?></div>
							<div class="tkd-up-plan-price"><?php echo esc_html( $turnkeydir_plans[ $turnkeydir_slug ]['price'] ); ?></div>
							<div class="tkd-up-plan-annual"><?php echo $turnkeydir_plans[ $turnkeydir_slug ]['annual'] ? esc_html__( 'or ', 'turnkey-directories' ) . esc_html( $turnkeydir_plans[ $turnkeydir_slug ]['annual'] ) : '&nbsp;'; ?></div>
							<?php if ( 'free' !== $turnkeydir_slug ) : ?>
								<a class="tkd-up-buy" href="<?php echo esc_url( turnkeydir_upgrade_url( $turnkeydir_slug ) ); ?>" target="_blank" rel="noopener">
									<?php esc_html_e( 'View plan', 'turnkey-directories' ); ?>
								</a>
							<?php endif; ?>
						</th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $turnkeydir_rows as $turnkeydir_label => $turnkeydir_vals ) : ?>
					<tr>
						<td class="tkd-up-feat-col"><?php echo esc_html( $turnkeydir_label ); ?></td>
						<?php foreach ( $turnkeydir_order as $turnkeydir_i => $turnkeydir_slug ) : ?>
							<td>
								<?php if ( true === $turnkeydir_vals[ $turnkeydir_i ] ) : ?>
									<span class="tkd-up-yes dashicons dashicons-yes-alt" aria-label="<?php esc_attr_e( 'Included', 'turnkey-directories' ); ?>"></span>
								<?php elseif ( false === $turnkeydir_vals[ $turnkeydir_i ] ) : ?>
									<span class="tkd-up-no" aria-label="<?php esc_attr_e( 'Not included', 'turnkey-directories' ); ?>">&minus;</span>
								<?php else : ?>
									<span class="tkd-up-val"><?php echo esc_html( $turnkeydir_vals[ $turnkeydir_i ] ); ?></span>
								<?php endif; ?>
							</td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<p class="tkd-up-note">
		<?php esc_html_e( 'Included in every plan (this free plugin does all of this on its own): the setup wizard, unlimited manual listing creation, the virtual directory page engine, faceted search + Leaflet map, Mapillary street view, live working hours, the GSC + GA4 analytics dashboard, XML and HTML sitemaps, LocalBusiness schema on listings plus directory-level schema on city / state / country / category pages, accent-color and typography customization, and the optional (off by default) footer credit setting.', 'turnkey-directories' ); ?>
	</p>

	<div class="tkd-up-foot">
		<a class="tkd-up-fullpricing" href="<?php echo esc_url( turnkeydir_pricing_url() ); ?>" target="_blank" rel="noopener">
			<?php esc_html_e( 'Compare all plans on turnkeydirectories.com', 'turnkey-directories' ); ?> &rarr;
		</a>
	</div>

</div>
