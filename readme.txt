=== TurnKey Directories ===
Contributors: turnkeydirectories
Tags: directory, business directory, listings, directory plugin, local seo
Requires at least: 5.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 3.1.13
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

High-performance business directory. Create listings manually, dynamic directory pages, LocalBusiness schema, and XML + HTML sitemaps.

== Description ==

TurnKey Directories turns a WordPress install into a structured business directory. The free plugin lets you create unlimited listings manually — one at a time through a simple "Add a Listing" form — and ships with a setup wizard, a public-facing search and listing UI, dynamic virtual directory pages, LocalBusiness and directory-level schema, and XML + HTML sitemaps. Need to populate a directory in bulk? Bulk CSV/XLSX import and business-data import via the Outscraper API are available in the optional Pro add-on.

= Watch it in action =

https://youtu.be/P7u6VxR8YuU

Prefer shorter chapters? The same walkthrough is split into individual clips in [this YouTube playlist](https://www.youtube.com/playlist?list=PLGGOM5Ysk_ulJtMMcZpfgNEEZIxUPJOZA).

= Core Features =

* **Setup wizard** that walks through the optional integrations (Google Search Console/GA4, Mapillary), adding your first listings, and sitemap generation.
* **Manual listing creation** — add unlimited listings one at a time through an "Add a Listing" form, with a full editor for photos, working hours, and contact details.
* **Dynamic virtual directory pages** across niche, country, state, city, and business levels, generated on the fly from your listings.
* **Faceted search + Leaflet map** with filtering, search, and pagination.
* **Schema.org JSON-LD**: LocalBusiness and BreadcrumbList on every listing page, directory-level CollectionPage / ItemList schema on category (niche/country/state/city) pages, plus WebSite + SearchAction site-wide.
* **XML and HTML sitemaps** so newly added listings and directory pages are discoverable. The XML sitemap is an index at `/turnkeydir-sitemap.xml` (files of up to 10,000 addresses), listed in your robots.txt and, when active, in Yoast SEO's or Rank Math's own sitemap.
* **Works with SEO plugins** — with Yoast SEO, Rank Math, All in One SEO or SEOPress active, directory pages hand their title, description and canonical URL to that plugin; without one, the plugin prints them itself.
* **Accent-color and typography customization** (Settings → Appearance) to match your brand.
* **Two shortcodes** — `[turnkeydir_dynamic_directory]` renders the category overview anywhere; `[turnkeydir_city_directory category="" state="" city=""]` embeds a city listing block.
* **Mapillary integration** to pull street-view imagery for listings with coordinates, found automatically in the background (also right after a bulk import).
* **Listings with a picture first** — on every list, listings with their own image come first, then street view, then the imported photo, then the rest (paid listings from the Pro add-on stay on top).
* **Google Search Console + Analytics (GA4)** connection with per-page analytics.
* **Optional "Pwrd by turnkey.directories" credit** — opt-in (off by default). When switched on, one small nofollow link appears at the foot of the first page of each niche search page, and nowhere else.
* **Performance-first architecture**: object-cache-aware caching layer, prepared statements throughout, encrypted secrets at rest, rate-limited customer-facing AJAX endpoints.

= Upgrade to Pro =

[TurnKey Directories Pro](https://turnkeydirectories.com/) adds bulk CSV/XLSX import, business-data import via the Outscraper API, business-owner claims and a customer portal, on-site reviews, multi-engine indexing (Google Indexing API + IndexNow), keyword-rank tracking, Stripe subscription billing, display ad zones, and the cross-site directory link network (Network Hub). The free plugin runs fully on its own; Pro is an optional add-on.

= External services =

This plugin can talk to a number of third-party services. No service is contacted on its own: the Mapillary and Google integrations are opt-in via the setup wizard or the relevant settings tab, and the admin-side Nominatim geocoding runs only when you save an address in the listing editor. On the visitor side, directory pages load OpenStreetMap map tiles (the maps are a core feature of the directory pages), and a listing page embeds a video or street-view frame only when that listing has one. Listing images load from wherever they are stored (see "Listing images from other websites" below).

* **OpenStreetMap tile server** (`tile.openstreetmap.org`) — whenever a directory page renders its Leaflet map (and likewise for the map preview in the wp-admin listing editor), the browser requests the map-tile images for the viewed area directly from OpenStreetMap. As with any image request, the viewer's IP address and user agent reach the tile server, along with the tile coordinates of the map area being viewed. Operated by the OpenStreetMap Foundation. [Tile usage policy](https://operations.osmfoundation.org/policies/tiles/) · [Privacy policy](https://osmfoundation.org/wiki/Privacy_Policy). The maps always show the required OpenStreetMap credit; busy sites can switch to another tile provider (see the FAQ).
* **OpenStreetMap Nominatim** (`nominatim.openstreetmap.org`) — geocoding lookups (forward and reverse). Used in two places: (1) the admin listing editor sends the address text or coordinates you enter; (2) on the public directory search, when a visitor chooses to use their current location, their browser sends those coordinates to resolve them to a place name (user-initiated; the browser also asks for geolocation permission first). [Usage policy](https://operations.osmfoundation.org/policies/nominatim/) · [Privacy policy](https://osmfoundation.org/wiki/Privacy_Policy).
* **Mapillary / Meta** (`graph.mapillary.com`) — opt-in; when a Mapillary client token is configured, your server (not the visitor's browser) contacts Mapillary to look up and renew street-view photos: in the background after a listing is added or imported, when you save the token, when you use "Find street-view photos", "Refresh Images" or "Look up now", and in the regular background task that renews photo links. Each lookup sends a listing's latitude/longitude plus your token. Visitors' pages never wait for these lookups. The returned images are then loaded by visitors' browsers from Mapillary's image CDN, which is run by Facebook (`tiles.mapillary.com`, `scontent-*.fbcdn.net`), and where a listing shows an interactive street-view embed the visitor's browser loads Mapillary's embed viewer from `www.mapillary.com` (the visitor's IP address and user agent reach Meta's servers). [Terms of use](https://www.mapillary.com/terms) · [Privacy policy](https://www.mapillary.com/privacy).
* **Listing images from other websites** — a listing's image is loaded by the visitor's browser from wherever it is stored. Images you upload come from your own site. An imported photo (for example the "Image URL" in a Google Maps export, hosted by Google on `googleusercontent.com`) or an image address you paste in the listing editor loads from that website, and street-view photos load from Facebook's CDN for Mapillary (see above). As with any image, the visitor's IP address and user agent reach that website. Google Maps and Google API links (`google.com`, `googleapis.com`) are never shown as images; developers can block more hosts with the `turnkeydir_blocked_image_hosts` filter.
* **Google** — opt-in: when you connect Google integration, the admin requests Google Search Console and Analytics (GA4) reporting on your behalf, sending your OAuth tokens and your site URL (`accounts.google.com`, `oauth2.googleapis.com`, `googleapis.com`). This connection is used only to read your own reporting data into the admin Analytics dashboard; the plugin does not add any Google tracking tag to your public pages. [Terms of service](https://policies.google.com/terms) · [Privacy policy](https://policies.google.com/privacy).
* **YouTube / Vimeo video embeds** — when a listing has a video URL on record, its listing page embeds that video player in the visitor's browser (`youtube.com` / `player.vimeo.com`); the embed provider receives the visitor's IP address and user agent, as with any embedded player. No video services are contacted on pages without a listing video. [YouTube terms](https://www.youtube.com/t/terms) · [Google privacy](https://policies.google.com/privacy) · [Vimeo terms](https://vimeo.com/terms) · [Vimeo privacy](https://vimeo.com/privacy).
* **Directions links** — the "Get Directions" buttons are plain user-initiated links that open the visitor's maps application (Google Maps or the platform's geo: handler); nothing is contacted until the visitor taps them.
* **Share links** — the share buttons on directory pages are likewise plain user-initiated links to the visitor's chosen network (Facebook, X/Twitter, LinkedIn, or an email draft); nothing is contacted until the visitor taps one, at which point the shared page URL and title travel to that network as part of the link.

= Bundled third-party libraries =

All front-end libraries are bundled locally — the plugin loads none of its own assets from any CDN. (The only external scripts are the per-listing video/street-view embeds — see the external-services list above.) Bundled (with links to their readable source): [Leaflet 1.9.4](https://github.com/Leaflet/Leaflet) (BSD-2), [Chart.js 4.5.1](https://github.com/chartjs/Chart.js) (MIT), [Font Awesome Free 6.7.2](https://github.com/FortAwesome/Font-Awesome) (icons CC BY 4.0, code MIT, fonts OFL), [jsVectorMap 1.7.0](https://github.com/themustafaomar/jsvectormap) (MIT), and the [Inter](https://github.com/rsms/inter) typeface (OFL). Each library's full license text ships alongside it under `public/vendor/`.

= Source Code & Bug Reports =

Source code, issue tracker, and contribution guidelines are available at [turnkeydirectories.com](https://turnkeydirectories.com/).

== Installation ==

1. Upload the `turnkey-directories` folder to `/wp-content/plugins/`, or install the plugin through the WordPress Plugins screen.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Visit **TurnKey Directories** in the admin sidebar to launch the setup wizard.
4. Follow the wizard to connect the optional integrations (Google, Mapillary), add your first listings, and generate the sitemap. Branding (accent color, typography) lives under **Settings → Appearance**.

== Recommended hosting setup ==

The plugin schedules daily background tasks for Google Analytics / Search Console sync and Mapillary image fetching. By default WordPress's `wp_cron` piggybacks on regular page loads — meaning a logged-in admin viewing a public page can be the one that synchronously runs an overdue background task. If a Google API call is slow that day, that page load is slow too.

For best front-end performance, offload `wp_cron` to a real server cron:

1. In `wp-config.php`, above the "stop editing" comment, add:

   `define('DISABLE_WP_CRON', true);`

2. In your hosting control panel's cron-job manager (Hostinger hPanel → Advanced → Cron Jobs, or cPanel → Cron Jobs), add an every-five-minute job that hits `wp-cron.php`:

   `*/5 * * * * curl -s https://YOUR-DOMAIN.com/wp-cron.php?doing_wp_cron >/dev/null 2>&1`

   (replace `YOUR-DOMAIN.com` with your actual site)

After this, all background tasks run in their own short-lived process and never block a visitor's page render.

As a defense-in-depth, each scheduled callback also has a `DOING_CRON` guard and an in-flight transient lock so even with default `wp_cron` enabled, a slow Google API call can't be re-entered by a concurrent page load and is bounded by a short HTTP timeout. With both the server-cron offload and the in-plugin guards in place, the impact of any third-party API outage on your front-end response time is effectively zero.

== Frequently Asked Questions ==

= Does this plugin work without any third-party services? =

Yes. The core directory (manual listing creation, public pages, schema, sitemap) works without any external integrations. Mapillary and Google are opt-in.

= How many listings can the plugin handle? =

Architecturally targeted at large directories on standard shared hosting. Performance scales with your DB, hosting tier, and whether you have an external object cache (Redis or Memcached) configured. The dynamic-routing layer caches city/state/country queries through `wp_cache_*` (with a transient fallback) so high-traffic pages do not hammer MySQL. The free plugin supports an unlimited number of manually created listings; to populate a directory in bulk, the Pro add-on adds CSV/XLSX import and business-data import via the Outscraper API.

= Are stored API keys encrypted? =

Yes. All third-party credentials (Mapillary, Google OAuth refresh/access tokens) are encrypted at rest using `sodium_crypto_secretbox` (XSalsa20-Poly1305) with a key derived from `wp_salt('auth')`. Existing plaintext options are migrated transparently on first read.

= What visitor data does the plugin store? =

The directory stores the business listings you create. For abuse prevention, the built-in security log records the IP address, user agent and request path of requests that trip a rate limit or look malicious, keeping only a rolling window of the most recent entries so repeat offenders can be blocked. No cookies are set on visitors, and the plugin adds no analytics or tracking tag to your public pages. You can clear the security log at any time from **Dashboard → Health → Security Logs**.

= Which XML sitemap address do I submit to Google? =

Submit `https://your-site.com/turnkeydir-sitemap.xml`. It is a sitemap index that lists your listing pages and your niche, country, state and city pages, split into files of up to 10,000 addresses. It is built when requested, so it is always current. If no SEO plugin serves `/sitemap.xml`, that address shows the same index. With Yoast SEO or Rank Math, the directory sitemap is also listed inside their sitemap, so submitting theirs is enough.

= Does it work with Yoast SEO or Rank Math? =

Yes. On directory and listing pages the plugin passes its title, meta description, canonical URL and social tags to Yoast SEO, Rank Math, All in One SEO or SEOPress, so each page has exactly one set of tags. Without an SEO plugin, the plugin prints them itself.

= Can I use a different map tile provider? =

Yes. The maps use OpenStreetMap's public tile server, which is meant for light use. Busy sites should use a commercial tile provider; add this to a small plugin or your theme's functions.php and fill in your provider's details:

    add_filter( 'turnkeydir_map_tiles', function ( $tiles ) {
        $tiles['url']         = 'https://tiles.example.com/{z}/{x}/{y}.png?key=YOUR_KEY';
        $tiles['attribution'] = '&copy; Example Maps &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';
        return $tiles;
    } );

= Can developers extend the plugin? =

Yes. Every action and filter is listed with its arguments in `includes/class-turnkeydir-hooks.php`. New in 3.1.4:

* **Listing images:** `turnkeydir_listing_image( $row, $context )` (or `TURNKEYDIR_Listing_Image::resolve()`) returns the image a listing shows — owner image, else street view, else imported photo, else none — and the `turnkeydir_listing_image` filter changes it. `TURNKEYDIR_Listing_Image::tier_for_row()` gives a listing's image group (0 own image, 1 street view, 2 imported photo, 3 none).
* **Changing images:** `TURNKEYDIR_Listing_Image::set_custom_image( $id, $url, $by )` and `clear_custom_image( $id, $by )` set or remove a listing's own image. Code that writes `custom_featured_image`, `mapillary_image_url` or `photo` itself must call `TURNKEYDIR_Listing_Image::touch( $ids )` afterwards; importers fire the `turnkeydir_listings_imported` action with the new listing IDs instead. The `turnkeydir_image_tiers_ready` action fires when the one-time image update has finished.
* **Image hosts:** the `turnkeydir_blocked_image_hosts` filter lists hosts whose images are never shown (default `google.com`, `googleapis.com`).
* **Order of listings:** `TURNKEYDIR_Listing_Image::order_by( $sort, $geo, $alias )` builds the order used on every list; the `turnkeydir_listing_order_by` filter changes it (keep a unique last key so paging stays correct).
* **Street view:** `TURNKEYDIR_Mapillary_API::refresh_listing( $id )` looks up one listing now; `TURNKEYDIR_Mapillary_API::start_fast_pass()` starts the background search. Filters `turnkeydir_mapillary_fast_concurrency`, `turnkeydir_mapillary_fast_rpm`, `turnkeydir_mapillary_fast_purge_interval` and `turnkeydir_mapillary_api_base` tune it. `turnkeydir_mapillary_viewer_center` sets where the listing page's interactive viewer first looks in an ordinary (not 360°) photo: `array( x, y )`, each 0-1 across and down the photo, default `array( 0.5, 0.62 )`. The page keeps the point inside the range its viewer box allows, so the photo always fills the box; return an empty array to keep Mapillary's own view.
* **Edit Listing:** the `turnkeydir_edit_listing_sections` action adds admin-only panels below the listing fields (they are posted with Save, so don't reuse listing field names).
* **Setup wizard:** the `turnkeydir_wizard_leave` action and the `turnkeydir_wizard_activities`, `turnkeydir_wizard_sections`, `turnkeydir_wizard_substeps` and `turnkeydir_wizard_exit_url` filters let add-ons add their own sections, steps and running work. `TURNKEYDIR_Installation_Wizard::instance()` offers `get_step_url()`, `get_step_number()`, `get_resume_slug()`, `next_url()`, `prev_url()`, `leave_url()` and `reset_progress()`; in the browser, `TURNKEYDIRWizard.setBusy()` / `clearBusy()`.
* **Admin helpers:** `turnkeydir_admin_current_tab()` (the dashboard tab being shown), `turnkeydir_asset_version( $file )` (a version that changes whenever the file changes) and `turnkeydir_admin_send_nocache()`.

Add-ons should check that a function or class exists before calling it, so they keep working with older versions of the plugin.

= How do I delete all plugin data on uninstall? =

Visit **Settings → Danger Zone → Delete all plugin data on uninstall** and check the box BEFORE deleting the plugin from the Plugins page. The default behavior preserves your data so you can reinstall without loss.

== Screenshots ==

1. Setup wizard — connect integrations and add your first listings.
2. Add a Listing — the manual listing editor.
3. Dynamic directory pages, cross-linked to nearby cities.
4. Single business listing with photos, hours, and contact details.
5. Admin dashboard with analytics.

== Changelog ==

= 3.1.13 =
* Fixed: listings of tree services, chimney sweeps and insulation companies showed the wrong "Common Services", for example lawn care on a tree service page or kitchen remodeling on an insulation contractor's page. These three trades now have their own lists.
* Fixed: the city, state and postcode appeared twice when a listing's address already contained them ("315 Carrick Ave, Pittsburgh, PA 15210, Pittsburgh, Pennsylvania"). Now only the missing parts are added, on all pages, in the Directions link and in the data for Google. Your stored addresses are not changed.
* Fixed: on listing pages with a paid plan, photos were cut off on computers and hidden behind the next box on phones. All photos now show, and on phones each photo fills its square.
* Fixed: some buttons had dark text on a dark color: the owner's own button, "Submit Review" and "Claim This Listing". The text is now white. On a light button color, the owner's button gets dark text.
* Fixed: "About This Business" keeps its paragraphs.
* New: a small line under "Business Highlights" says that they come from the business and that your site has not checked them. The filter `turnkeydir_highlights_note` changes or hides it.
* The owner's own button and picture are now marked as paid links (`rel="sponsored"`), as Google asks for.
* New for developers: the filter `turnkeydir_specialties_for_niche` changes the services shown for a category.
* After the update, cached pages are cleared once (the next time an administrator opens wp-admin). If you use a CDN, clear it after updating.

= 3.1.12 =
* Fixed: on large directories, every page number above 1,000 opened page 1,000, so visitors could not page past listing 20,000. All pages now open, however many listings you have. A page number that is too high shows the last page.
* Fixed: the canonical address (the address search engines use) always names the page the visitor sees. Before, page 1,500 told search engines it was page 1,000.
* Fixed: the "Open now" filter only checked the first 10,000 listings. It now checks all of them. On large directories the result is kept for up to five minutes, so only the first visitor waits for it.
* Fixed: "Open now" together with "Verified" now shows the listings that have the Verified mark, the same as "Verified" alone.
* Fixed: a claimed listing without a photo no longer says "This business has not been claimed yet", and the claim button in that box is gone.
* Fixed: on city pages, the Average Rating, Customer Reviews and Claimed boxes now count every listing in the city, not only the 10 listings on the page.
* Fixed: when two countries have a state with the same name, the state page no longer mixes their numbers (Claimed box, city ratings and business insights).
* Fixed: old listing addresses now lead to the listing in large cities too. Before, only 500 listings of a city were checked.
* Fixed: the HTML sitemap no longer stops at page 10,000.
* Faster: on large directories, finding the listings of a page takes about 40% less time.
* After the update, cached pages are cleared once (the next time an administrator opens wp-admin). If you use a CDN, clear it after updating.

= 3.1.11 =
* Fixed: the Google (Search Console and Analytics) connection dropped about once a week. This is Google's rule for apps whose Google Cloud consent screen is still in "Testing": Google ends their connections after 7 days. The setup wizard now has a "Publish the app" step (Google Auth Platform → Audience → Publish app) and explains the "Google hasn't verified this app" screen. If your connection keeps dropping, publish the app there and reconnect once.
* When Google ends the connection, the plugin now says why and what to do: an admin notice, one email to the site admin, a "Reconnect needed" state on the setup tile, and the reason in Settings and on the Health page. Before, it disconnected silently.
* Your chosen Search Console site and Analytics property are kept when Google ends the connection, so reconnecting with the same Google account brings your data back without picking them again.
* "Connected since" in Settings now shows when you connected, not the last token renewal. The Health page shows the latest analytics sync entries, and warns when saved keys can't be read because the WordPress security keys were changed.
* Disconnecting now also asks Google to revoke the plugin's access.

= 3.1.10 =
* Fixed: the interactive street view on listing pages opened looking at the sky for ordinary street photos (most are phone photos taken with the camera tilted up), so visitors had to drag the view down to see the street. It now opens aimed at the street. 360° panoramas keep Mapillary's own level view. Developers can change the starting point with the `turnkeydir_mapillary_viewer_center` filter.
* After the update, cached pages are cleared once (the next time an administrator opens wp-admin), so listing pages pick up the change. If you use a CDN, clear it after updating.

= 3.1.9 =
* Fixed: when hours were imported in Outscraper's usual format (`{"Monday": ["8AM-5PM"], …}`), the listing page's Business Hours box showed "Closed" on every day, although the Open/Closed badge read them correctly. The box now shows the real hours, including split shifts and "Open 24 hours".
* Fixed: hours imported from Outscraper's `working_hours_csv_compatible` column (`Monday,7:30AM,5:30PM|Tuesday,…`) were not read at all. The hours box said "Closed" every day and the search, city and state pages showed no Open/Closed badge. They are now read, including closed days, 24-hour days, split shifts and hours past midnight. No re-import is needed.
* New: the Open/Closed badge is right at the moment the visitor looks, also on cached pages. The page carries each business's weekly hours, and a small script works out the badge in the visitor's browser when the page opens and every minute after, so it no longer shows the status from when the page was cached.
* New: each business is open or closed on its own clock. Listings have a new Time Zone field, which imports fill from Outscraper's `time_zone` column (with TurnKey Directories Pro 2.1.4). A listing without one uses the time zone of its US state (and of its location in states that span two zones), else of its country when the country has a single time zone, else your site's time zone. Before, every business used your site's time zone.
* Changed: a listing with no hours, or with hours that can't be read, shows no Open/Closed badge and no hours box, instead of a red "Closed" badge and "Closed" on every day. Days the hours don't mention are no longer shown as closed, and text such as "By appointment" is shown as written.
* Fixed: the Compare window on niche search pages showed "Unknown" for businesses with Outscraper-format hours.
* Fixed: the mobile quick view showed no hours for most imported listings. It now lists the same hours as the listing page.
* Fixed: the "Open now" filter checks each business on its own clock. A page of "Open now" results stays in the LiteSpeed Cache for at most 5 minutes.
* Fixed: the structured data for search engines (openingHours) now covers every hours format, splits hours past midnight correctly and leaves out closed days. City pages include it too.
* Fixed: in Edit Listing, a listing whose stored hours couldn't be read showed made-up 9:00 to 17:00 hours. It now shows empty fields.
* The Time Zone column is added to the listings table the next time an administrator opens wp-admin after updating, and cached pages are cleared once, as in earlier updates. If you use a CDN, clear it after updating.

= 3.1.8 =
* Fixed: niche search page titles showed the average rating with six decimals, for example "4.806667 Star Average". They now show one decimal ("4.8 Star Average"), written the way your site's language writes numbers. The meta description uses the same format.
* Fixed: when the directory landing page is not the site's front page, its old-style page addresses (such as `/your-landing-page/2/`) redirected to themselves forever. They now go once to `?tkd_page=2` on the landing page.
* Fixed: with plain permalinks (Settings → Permalinks → Plain) and the landing page as the front page, a post or page split into several pages with a page break could not show page 2 or later. The directory now only touches those addresses on its own pages.
* Fixed: directory redirects lost encoded characters in the address. A search for "Austin, TX" arrived as "Austin TX" (and some values lost their spaces) after a redirect, for example from an old `/directory/` link or an upper-case address. They now arrive unchanged.
* Fixed: a broken leftover in the search page stylesheet hid one unused style rule. Nothing on your pages looks different.
* After the update, cached pages are cleared once, as in 3.1.7, so the new titles show. If you use a CDN, clear it after updating.

= 3.1.7 =
* Changed: the optional "Pwrd by turnkey.directories" credit (Settings → Integrations → Credit, off by default) now appears only at the foot of the first page of each niche search page, including the directory landing page. Country, state, city and listing pages, later result pages and "not found" pages no longer carry it. The link stays nofollow. The credit's text now follows your theme's text colour, so it is readable on light and dark themes.
* Fixed: when the directory landing page is also the site's front page, the home page's "next page" links (`/?tkd_page=2`) and its search form (`/?search=...`) showed the blog instead of the directory. They now show the directory.
* Fixed: page 2 and later of a niche search page declared `?page=N` as their canonical address while linking to `?tkd_page=N`. Both now use `?tkd_page=N`.
* Fixed: a "not found" page whose address looked like a directory page (for example a deleted listing) loaded the full directory stylesheet.
* After an update, the plugin clears the page cache of LiteSpeed Cache, WP Rocket, W3 Total Cache and WP Super Cache once (when the plugin is activated, or the next time an administrator opens wp-admin), so cached pages pick up the change. If you use another page cache or a CDN, clear it after updating.

= 3.1.6 =
* Fixed: the street-view search kept saying "Mapillary is busy or can't be reached" and was very slow (days instead of hours on a large directory). Mapillary wasn't busy. A few listings it can't answer for (mostly in very dense areas) made the search think Mapillary was down, so it slowed to one request at a time and waited 2 minutes, again and again. Now, when every request in a round fails, it first checks whether Mapillary answers at all. If it does, those listings are left to the hourly street-view job and the search carries on at full speed. It only waits when Mapillary is really down or asks it to slow down.
* Changed: when there is no street-view photo within 50 m of a listing, the search now looks about 200 m and 500 m around it before searching wider areas. Dense areas answer much faster, and the photo found is usually closer to the business.
* The street-view card in Settings → Integrations shows how many listings are left for a later try. While the search waits because Mapillary is busy or can't be reached, the card also shows the last error (usually Mapillary's own message), so you can see what is going on.
* Fixed: one listing that Mapillary kept answering with a temporary error could hold back the street-view search and the hourly street-view job. That listing is now tried again later instead.

= 3.1.5 =
* Fixed: the 4 warnings Plugin Check reported. It now shows 0 errors and 0 warnings.
* Changed: the street-view box at the top of the plugin's screens is gone. The search's progress (bar, counts, time left) now shows in Settings → Integrations, in the street-view card (next to Street-view coverage and Refresh Images), with Pause and Resume. A search paused in 3.1.4 shows Resume there, even if you dismissed its box. "Find street-view photos" on Manage Listings says the search has started, with a link to its progress.
* Fixed: the street-view search could stop before every listing was checked, mostly when nobody was logged in (some hosts, such as LiteSpeed, cut off its background requests). It now carries on by itself until every listing is checked, also after you leave the page or log out.
* Fixed: when Mapillary was busy or couldn't be reached, the search paused until someone opened an admin page. It now waits a few minutes and tries again by itself, and a short Mapillary outage no longer marks listings as failed. If the problem lasts more than an hour, the search pauses for 30 minutes and then carries on; listings that still fail are retried by the hourly street-view job.
* If your server blocks the search's background requests, the Settings card says so. The search then moves on when WordPress runs its scheduled tasks, or while a TurnKey Directories page is open.
* Changed: the setup wizard's top bar shows the TurnKey Directories logo, the same as the dashboard.
* Fixed on phones: the Health tab no longer scrolls sideways, and the close button of Manage Listings messages is bigger and easier to tap.

= 3.1.4 =
A reliability, SEO and performance release based on a full code audit. It also puts listings with a picture first, finds street-view photos much faster and makes the setup wizard easier to use. No settings need to change; existing listing URLs keep working.

**Your website**
* Fixed: while the plugin was active, many normal WordPress pages returned "Page not found" — blog categories, tags, author pages, date archives, comment feeds, sub-pages and WooCommerce products. Directory pages no longer take over those addresses.
* Fixed: a visitor could change a listing's web address just by opening a made-up URL. Listing addresses now only change when you edit the listing; old addresses redirect (301) to the current one.
* Fixed: the plugin could adopt, rename or delete pages it didn't create (for example your own "Business Directory" page, or your customised directory page after the top category changed). It now only touches its own page, renames it in place, and moves it to the trash instead of deleting it.
* Fixed: /directory/ crashed with a fatal error. It now redirects to your directory page.
* Fixed: pages 2, 3 … of the directory search page redirected back to page 1.

**Street-view photos**
* Fixed: street-view photos broke about a month after they were fetched, and listing pages then showed a blank white box or a broken-image icon. Mapillary's photo links expire after about 30 days, and nothing renewed them. The plugin now stores each photo's Mapillary ID and renews its link automatically in the background about two weeks before it expires (up to 50 links per request to Mapillary, renewals first). No reinstalling or "Refresh Images" needed. After updating, the plugin finds a photo again for every listing that needs one: once the one-time image update (see "Listing images and order") has finished, the fast street-view search below looks them up in the background.
* Pages never show a photo link that is about to expire, and if a photo still can't load (for example a privacy filter blocks it) the listing shows a dark street-view panel instead of a broken image, with or without JavaScript.
* Listings added later get their street-view photo automatically (after a bulk import straight away, see below), and listings marked "no coverage" are checked again every 90 days.
* New: after a Pro bulk import, street-view photos for the new listings are looked up straight away in the background, many at a time, instead of one listing at a time over hours or days. On a test site with simulated Mapillary answers, 18,000 listings took about 16 minutes. The same fast search starts when you save a Mapillary token (also when you switch Mapillary on for the first time), when the one-time image update has finished, and from the new "Find street-view photos" button on Manage Listings.
* A notice at the top of the plugin's screens shows the search's progress (bar, counts, time left) with Pause and Resume. If your server blocks background requests, it says "Keep this tab open" and the search carries on while a TurnKey Directories page is open.
* The search stays under Mapillary's limits and slows down when Mapillary asks it to. If Mapillary refuses your token, it stops for 6 hours, shows one red notice and then tries again by itself (or at once when you save the token or press Resume).
* Without a Mapillary token, the dashboard says after an import: "Add a Mapillary token to show street-view listings first."
* Settings → Refresh Images no longer empties every photo first: it checks every listing again in the background and keeps the photos shown until a newer one is found. Its Stop button is now Pause.
* Settings → Integrations: the street-view card shows the same numbers on load as while it refreshes, and its progress can reach 100%.
* While new photos turn up, the page cache is cleared fully at most every 10 minutes, and once at the end.
* Photos are chosen better: the best photo within 50 m of the business first (Mapillary weighs distance, recency and 360°), otherwise the nearest one, instead of whichever photo came first in a 2 km box. The largest search box also respects Mapillary's current size limit, which made those lookups fail.
* Photo pages credit Mapillary with a link to the photo (CC BY-SA licence).
* The dashboard warns when photos can't be renewed (no Mapillary token, token rejected, or WordPress background tasks not running). While an administrator has the dashboard open, renewals also run from there, for sites whose WP-Cron doesn't run.
* With LiteSpeed Cache, a listing page is never cached longer than its photo link stays valid.
* Fixed: on iPhones and Macs (Safari), the map on listing pages didn't load because of a script error.

**Listing images and order**
* New: one rule picks a listing's image everywhere (pages, cards, share previews and search-engine tags): the listing's own image, set by you or (with Pro) the business owner, first; then the street-view photo; then the photo from your imported data; else the placeholder. Before, each page chose differently.
* New: every list of listings uses one order. Paid listings (Sponsored or Priority, with Pro) come first, then listings with their own image, then street view, then the imported photo, then no image. Inside each group the visitor's choice (best rated, most reviews, A–Z, newest, nearest) decides. This covers category pages, "Load more", city, state and country pages, related listings on a listing page, the city directory shortcode and Manage Listings.
* Fixed: paging through a list could show a listing twice or skip one. Every listing now appears exactly once.
* "Nearest first" puts listings without a location at the end of their group. The "Top Rated" box on city and state pages is still sorted by rating only.
* Imported photos hosted by Google (the usual "Image URL" in Google Maps exports) now show on listing pages too, not only on cards. Google Maps and Street View API links are still never shown.
* Fixed: the "Street View" badge showed on every image; it now only shows on street-view photos. City pages now also show street-view photos that were saved without their photo ID.
* Mapillary viewer pages saved as an image, and broken links that only look like street-view photos, are never shown as an image.
* After updating, a one-time background update moves images that older versions kept in other places to where cards and the order of listings see them: uploaded images become the listing's own image, other image links its imported photo. On a test site with 50,000 listings it took about 2 seconds. It clears the page cache once at the end.

**Edit Listing and Manage Listings**
* Fixed: in Manage Listings, "Select all N listings" followed by Delete or Export acted on the whole directory, even with a search or filter. Deleting the listings found with a filter could delete every listing. It now acts only on the matching listings, large deletes run in steps with a progress message, and the question before deleting says how many listings it affects.
* Edit Listing has a new image panel. It shows which image the site shows now (Owner image, Street view, Imported photo or Placeholder), lets you upload or paste your own image and remove it with "Remove custom image", shows the street-view status (found, none nearby, not checked yet, not set up) with a "Look up now" button, and shows the imported photo.
* Fixed: an image uploaded or pasted in Edit Listing was missing from directory cards and Manage Listings. It is now saved on the listing itself. An uploaded file that is replaced or removed is deleted when no other listing uses it.
* Fixed: pasting something that isn't a picture's web address (a "data:" link, a file path from your computer, a Google search result or Maps link) silently removed the listing's image. It now shows a message and saves nothing.
* Fixed: a page left open while the image was changed elsewhere (another tab, the business owner) brought the old image back when you saved another field.
* Manage Listings: new Image filter (own image, street view, imported photo, no image, no location) with the number of listings for each. The image icon shows where each image comes from (star = own image, camera = street view, picture = imported photo, crossed out = none), and the "With Images" card also shows how many listings show a street-view photo.
* Manage Listings: the default order is now the order of your directory pages. Column headers sort A–Z, then Z–A, then back to the default order; the Image column sorts by image group.
* Manage Listings: a search or filter with no matches says so, with a "Show all listings" button.

**Setup wizard**
* Every setup step has a bar at the top that jumps straight to Google, Mapillary or Listings (each shows done, not set up yet or running) and has "Exit setup" to leave at any time. If an import or scrape is still running, Exit setup asks whether to keep it running or stop it.
* The setup remembers where you stopped: "Continue where you left off" and the dashboard's "Continue setup" go back there. Old bookmarks to a step open it instead of failing, and a page left open overnight refreshes itself instead of ending on "The link you followed has expired."
* Next and Skip no longer land on an empty column-mapping page. The data step's button is now "Finish setup".
* The dashboard's Setup tab is rebuilt: Google, Mapillary and Listings cards with their status and a Set up / Change button. "Run the full setup again" restarts the steps but no longer deletes your Google connection, Mapillary key, listings or scrape results.
* "Add your first listing manually" stays inside the setup: after saving you see "Listing created" with Continue setup, Add another and Edit this listing.
* Fixed: the wizard's own colours, borders and shadows were faint or missing, the Google Maps scrape window could open off-centre with a second dark layer and a squeezed form, and the import cards didn't line up. Four import cards now fit side by side on a laptop; on phones the wizard's buttons are full width and its bar scrolls to the current section.

**Directory pages**
* Fixed: city, state and country pages were empty for names with punctuation or accents (St. Louis, Winston-Salem, O'Fallon, Coeur d'Alene, São Paulo) and for countries stored by full name (United Kingdom).
* Fixed: two businesses with the same name in the same city could not both be reached; each now has its own address.
* Fixed: "Open now" and the Open/Closed badges were wrong for late-night hours (e.g. 6 PM – 2 AM), hours written without AM/PM (8-6), and several import formats, and used UTC instead of your site's timezone.
* Fixed: made-up state, city or business addresses showed an empty page instead of a proper "Page not found".
* Fixed: maps now show the OpenStreetMap credit and use OpenStreetMap's current tile address, as their usage policy requires (sites that don't comply can be blocked). High-traffic sites can switch map provider with the `turnkeydir_map_tiles` filter.
* Fixed on listing pages: the Website, Directions and Book buttons could stay stuck on a spinner after a click, and "Read more" was hidden under the next card on phones.
* Fixed on city pages: search suggestions stopped working after the first click on the page; statistics counted up twice and could end on a wrong number; a "Map" button on phones did nothing.
* Fixed: the search bar on the directory search page flickered between sticky and not sticky while scrolling.

**SEO**
* Each directory and listing page now has exactly one title, description and canonical URL. Before, some pages had several descriptions and robots tags (some inside the page body) and most had no canonical URL.
* Works with Yoast SEO, Rank Math, All in One SEO and SEOPress: the plugin hands its titles and descriptions to your SEO plugin. With Yoast in 3.1.3, directory pages were titled with just the site name and pointed their canonical URL at the homepage.
* Listing pages are titled with the business name, and the description comes from the listing's About text.
* New XML sitemap: a sitemap index at /turnkeydir-sitemap.xml with files of up to 10,000 addresses, now including your country, state and city pages. It is built on request (nothing is rebuilt when you save a listing) and is added to your robots.txt and to Yoast's / Rank Math's sitemap. /sitemap.xml is left to your SEO plugin when you have one.
* New setting: "Include imported ratings in structured data" (on by default, same as before).

**Speed**
* Directory pages load about half as many stylesheet files (the search page 9 instead of 19): the plugin's CSS is served as a few combined, minified files, with exactly the same styling. A script that rearranged the layout on phones after the page had loaded is replaced by plain CSS, so the page no longer jumps.
* About a third fewer database queries on directory pages, and cached statistics.
* Street view no longer slows pages down: visitors never wait for Mapillary. Photos are looked up and renewed in the background, and pages are refreshed in page caches when a photo arrives. Before, a slow Mapillary response delayed city and listing pages by up to 15 seconds and then left a broken image in the cached page.
* Caches now clear correctly on hosts with Redis or Memcached, and saving settings no longer empties your whole site's object cache.
* Search results and visitor input are no longer stored in the database.
* The new order of listings stays fast: each listing stores its image group, and on a test site with 50,000 listings a category page loads its listings in about 25 ms.
* Country pages no longer run two listing searches they never showed.
* When one listing's image changes, only that listing's page and its category and city pages are cleared from the page cache. Bulk changes clear the whole cache at most once every 10 minutes.

**Security**
* The plugin's REST API lock could be bypassed; it now checks the actual API route.
* Fixed a setting that told browsers and CDNs to cache some admin pages publicly for a year.
* Visitor IP addresses are detected correctly behind Cloudflare and other proxies, so rate limits no longer treat every visitor as one; you can no longer accidentally block your own IP; the security log is capped and no longer slows every page.
* Listing fields are checked by type when saved (web addresses, e-mail, colours, numbers).
* Business names are escaped in admin tables and tooltips.
* A crafted Settings address can no longer cause an error on older WordPress versions.

**Translations and multisite**
* Nearly all visible text — directory pages, listing pages, messages shown by the page scripts and the admin screens — is now translatable.
* Network activation sets up every site in a multisite network, and new sites are set up automatically. Uninstall cleans up each site.

**Admin**
* Fixed: saving Settings switched off "Include column headers" for CSV exports, because that option is not on the form. Options that are not on the submitted form now keep their value.
* Fixed: the "You have unsaved changes" bar appeared without any change on screens with radio buttons or colour pickers, and stayed after a change was undone.
* The analytics page table has an index for page lookups, so analytics syncs on large directories are faster.
* Fixed: when Google answered a token renewal with an error page instead of a token (an outage or a proxy error), the stored Google connection was damaged. The connection is now kept and renewed on the next try.
* Fixed: pop-up windows inside a dashboard tab (for example Manage Listings → Bulk Upload) could open below the bottom of the screen; on a phone, Bulk Upload looked like it did nothing. They now cover the whole screen and open in the middle.
* Fixed on phones: with nothing to save, the hidden "You have unsaved changes" bar still caught taps meant for buttons under it, such as Save Ad Banners. While the bar shows, the page now leaves room for it, so the last fields and buttons can be scrolled above it.
* Fixed: opening the dashboard from the menu could load a tab without its styles (the Pro Ad Banners panel showed as plain text), and a tab name with capital letters in the address showed a blank panel.
* Settings remembers the open section after a refresh.
* Admin styles and scripts are fetched fresh whenever a file changes, so a browser or host cache can't serve an old copy. The setup wizard and the Add Listing page are never cached, so the Back button can't show an out-of-date screen.
* Security Logs keeps its own look without changing other screens, and the Export All / Add New Listing / Bulk Upload buttons on Manage Listings wrap onto a second line on phones.

**For the Pro add-on**
* Listing pages render the Pro photo gallery through a new `turnkeydir_listing_gallery` action.
* A listing address that no longer exists (for example after the business owner renamed the listing in the owner portal) can be redirected to the listing's current address through the `turnkeydir_listing_redirect_slug` filter.
* Listings that must be kept, for example ones whose owner has an active paid subscription, are skipped by Delete and Delete all (`turnkeydir_deletable_listing_ids` and `turnkeydir_protected_listing_ids` filters) and the message says how many were kept. New `turnkeydir_before_listings_delete` action.
* The optional "delete all data" uninstall keeps the options and photo table that belong to the Pro add-on (its licence and payment settings); the add-on removes them with its own uninstall.
* Edit Listing has a spot below the listing fields for Pro panels (`turnkeydir_edit_listing_sections` action); Pro uses it for its private "Contacts & details" panel. Without Pro, or with an older Pro, the page is unchanged.
* Pro imports report the listings they wrote (`turnkeydir_listings_imported` action), so imported listings get their place in the order straight away and their street-view search as soon as the import ends.
* The Pro add-on can add its own sections, steps and running work (imports, scrapes) to the setup wizard. Older versions of the add-on keep working.
* Developer notes for all new hooks and functions are in the FAQ ("Can developers extend the plugin?").

**Under the hood**
* Removed unused code, duplicate scripts and developer notes that were printed into the page HTML.
* Plugin debug logging is now opt-in with the `TURNKEYDIR_DEBUG` constant instead of following `WP_DEBUG`.
* Database version 3.0: a new column stores each listing's image group. An hourly check keeps it right when an older add-on changes an image or a street-view link expires.
* Removed an unused block of old card code and the old importer's leftover styles.
* Uninstalling always removes the street-view search's progress record; your listings and settings stay unless you chose "Delete all plugin data on uninstall".

= 3.1.3 =
* WordPress 7.1 compatibility: tested against the 7.1 release candidate.
* Changed: the Directory Listings editor block now registers with block API version 3, matching WordPress 7.1's always-iframed post editor.
* Fixed: the block's editor placeholder icon could render as an empty box in the iframed editor, where the admin icon font isn't loaded. The placeholder now uses a self-contained inline icon.
* Removed: an unused media-library enqueue on the Edit Listing screen (the screen uses its own uploader), so no unneeded media scripts are loaded there.

= 3.1.2 =
* Fixed: the directory landing page (your search page) 404'd after a bulk import. On a new install the page is created before any listings exist, so it falls back to a generic "/business/" slug; if the post-import refresh didn't reach it, the page stayed there while every link pointed at "/your-niche/". It now self-heals: once real listings exist, the landing page is regenerated at the correct slug.
* Fixed: PHP warning "Undefined variable $accent_color" on state pages, which also emitted empty theme-color meta tags.
* Fixed: bulk imports silently dropped several mapped columns (review counts, website, email, description, opening hours, image and booking links) whenever the source column names differed from the internal database names. All mapped fields are now resolved to their real columns before saving, on every import path (CSV, XLSX, scraped data, and the manual Add-a-Listing form). Re-import your data file to backfill listings imported before this release.
* Fixed: the Google review link on a listing pointed at the on-page review section instead of the business's Google reviews URL whenever the review count was zero. The link target is now chosen from the stored reviews URL independently of the count.
* Fixed: filtering a category search by rating (or any non-search filter) still showed the "All Businesses" heading and full count, so the filter looked like it did nothing. The results header now reflects the active filters and the filtered total.
* Fixed: opening-hours import corrupted day names that were already spelled out (e.g. "Monday" became "Mondayday"). Day-abbreviation expansion is now word-boundary aware.
* Fixed: the interactive street view showed only sky with its controls cut off. The embed was forced 100px taller than its container (which clips overflow), so it was cropped to the top of the image. It now fills the container exactly — the view is centred on the street and every control is visible. Also relabelled "360° View" to "Interactive Street View" (most coverage is flat perspective).

= 3.1.1 =
* Initial release.

== Upgrade Notice ==

= 3.1.13 =
Listing pages: the city no longer appears twice in addresses, all photos and buttons show correctly, and tree service, chimney sweep and insulation listings show the right services.

= 3.1.12 =
Large directories: visitors can now open every page of the list, also above page 1,000. City pages show the right numbers for the whole city.

= 3.1.11 =
Explains and helps fix a Google connection that drops every 7 days (Google Cloud app still in "Testing"), and keeps your Search Console and Analytics choices when you reconnect.

= 3.1.10 =
The interactive street view on listing pages now opens aimed at the street instead of the sky.

= 3.1.9 =
Business hours imported from Outscraper (both formats) now show correctly, and the Open/Closed badge is worked out live in the visitor's browser on each business's own clock. The new Time Zone column is added on your next wp-admin visit.

= 3.1.8 =
Bug fixes: average ratings in niche page titles are rounded to one decimal, a redirect loop on the landing page's page 2 is gone, split posts work again with plain permalinks, and redirects keep searches such as "Austin, TX" intact.

= 3.1.7 =
The optional credit link now appears only on the first page of each niche search page. Fixes the home page's pagination and search when the directory landing page is the front page. Clear any CDN cache after updating.

= 3.1.6 =
Fixes the street-view search crawling along with "Mapillary is busy" messages. A search that is already running picks up speed by itself after the update.

= 3.1.5 =
Fixes the Plugin Check warnings. The street-view box at the top is gone: its progress, with Pause and Resume, is now in Settings → Integrations, and the search carries on by itself until every listing is checked. Install this before Pro 2.1.1.

= 3.1.4 =
Fixes normal WordPress pages returning "Page not found", puts listings with a picture first, finds street-view photos much faster and makes setup easier. After updating, a one-time image update and the street-view search run in the background. Clear your page cache after updating.
