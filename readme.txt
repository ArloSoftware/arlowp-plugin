=== Arlo Training Management Software ===
Contributors: arlosoftware
Tags: event registration, event management, events, courses, course management
Requires at least: 7.0
Tested up to: 7.2
Stable tag: 5.3.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Promote your Arlo courses and events on your own website with customisable pages, and let visitors register through Arlo.

== Description ==

[Arlo](https://www.arlo.co/?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing) is a training management system for creating, scheduling, selling, and delivering training. This plugin connects your WordPress site to your Arlo account so you can promote your courses and events on your own website, in pages that match your site's design. It imports your published courses, events, online activities, presenters, and venues, and shows them using ready-made themes you can restyle, editable templates, shortcodes, and widgets, so the layout and presentation are yours to control. When a visitor is ready to register, they continue to Arlo's checkout, where registration and payment are handled.

An Arlo account is required to show your own courses and events. You can [sign up for a free Arlo trial](https://www.arlo.co/register?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing). To try the plugin first, use *Test with demo data* in *Arlo > Settings*, which connects to Arlo's demo platform.

= How it works =

1. Enter your Arlo platform name in *Arlo > Settings* and save. Nothing is sent to Arlo until you do.
2. The plugin imports your published data and keeps it up to date with a scheduled background sync. You can also run *Synchronize now* from *Arlo > Settings* at any time.
3. The Arlo list pages (catalogue, event search, schedule, upcoming events, online activities, presenters, and venues) are created as drafts when you activate the plugin. Publish them and check their assignments in *Arlo > Settings > Pages*.
4. Visitors browse and filter your training on your site. Each course template, presenter, and venue also gets its own page that WordPress search can find, and scheduled events appear within their course template's page. Registration and payment happen on Arlo.

= What the plugin provides =

* Ready-made list pages for your catalogue, event search, schedule, upcoming events, online activities, presenters, and venues, plus a detail page for each course template, presenter, and venue.
* Ready-made themes (such as Starter, Starter Hero, Block, Jazz, Spark, and Theme Z), including designer versions for sites that need custom HTML and CSS.
* Shortcodes and editable templates, so you control how Arlo data appears on your pages.
* Widgets for upcoming events, categories, event search, and region selection.
* Page filters that show or hide courses and events by category, tag, delivery method, and location, and support for Arlo platforms that use regions.
* Event structured data for Google search results, using the `[arlo_event_rich_snippet]` shortcode.

= About Arlo =

Less admin. More training. Happier learners.

* [Course management](https://www.arlo.co/features/course-management?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing) - Create and schedule courses in minutes, and automate communication with learners across public, private, in-person, online, and blended training.
* [Registrations and payments](https://www.arlo.co/features/course-registration-software?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing) - Smart forms, flexible payment options, and integrated invoicing.
* [Reporting and CRM](https://www.arlo.co/features/crm-reporting-for-training-providers?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing) - Manage client records, relationships, and leads in one place.

Arlo also connects with tools such as Zoom, Moodle, Salesforce, Xero, and Mailchimp. These features are part of your Arlo account, not of this plugin.

= Requirements =

* Arlo account - The plugin shows data from your Arlo platform. [Sign up for a free Arlo trial](https://www.arlo.co/register?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing) if you do not have one.
* WordPress 7.0 or later - Keep WordPress up to date.
* PHP 7.4 or later
* PHP memory - 64 MB is the minimum. 128 to 256 MB is recommended, depending on how many events your platform has. If imports fail on a low-memory host, ask your host to raise the limit.
* Shared server hosting - Slow shared hosting can cause issues with the data import. If you use shared hosting, please [set up a cron job](https://developer.arlo.co/doc/wordpress/import?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing#import-cron-job).
* Cache plugins - The Arlo WordPress plugin is compatible with caching plugins. See the FAQ below for how the cache is cleared after an import.
* IP blocker plugins - Plugins that block some IP addresses can interfere with the sync system. Please allow [Arlo prod servers IPs](https://support.arlo.co/hc/en-gb/articles/211911583?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing).
* [Google Maps API key](https://developer.arlo.co/doc/wordpress/settings?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing#general-settings) is required for the maps on the venue profile pages. You need to enable the [Maps Embed API](https://developers.google.com/maps/documentation/embed/get-api-key) for the project. If you use `type="static"` in the venue map shortcode, also enable the [Maps Static API](https://developers.google.com/maps/documentation/maps-static/get-api-key).

= Support & Documentation =

* [Arlo online help centre](https://support.arlo.co/hc/en-gb/categories/201429706-Website-Integration?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing)
* [Arlo for WordPress developer documentation](https://developer.arlo.co/doc/wordpress/index?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing)
* [Arlo for WordPress frequently asked questions (FAQ)](https://support.arlo.co/hc/en-gb/articles/211908963?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing)
* [Manage themes](https://support.arlo.co/hc/en-gb/articles/115001714006?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing)

= For web designers and developers =

Use shortcodes, editable templates and widgets to control exactly how Arlo data appears on your site.

**Shortcodes** - Use shortcodes to display Arlo data on your WordPress site. Each one accepts attributes that control how it is displayed.

* [Upcoming events](https://developer.arlo.co/doc/wordpress/shortcodes/templateshortcodes/upcomingeventrelated?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing)
* [Event](https://developer.arlo.co/doc/wordpress/shortcodes/templateshortcodes/eventrelated?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing)
* [Event template](https://developer.arlo.co/doc/wordpress/shortcodes/templateshortcodes/eventtemplaterelated?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing)
* [Category](https://developer.arlo.co/doc/wordpress/shortcodes/templateshortcodes/categoryrelated?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing)
* [Venue](https://developer.arlo.co/doc/wordpress/shortcodes/templateshortcodes/venuerelated?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing)
* [Presenter](https://developer.arlo.co/doc/wordpress/shortcodes/templateshortcodes/presenterrelated?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing)

**Templates** - The plugin comes preloaded with the following templates which can all be edited.

* [Event page](https://developer.arlo.co/doc/wordpress/templates?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing#event-template)
* [Catalogue](https://developer.arlo.co/doc/wordpress/templates?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing#events-list-template)
* [Schedule](https://developer.arlo.co/doc/wordpress/templates?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing#schedule-template)
* [Upcoming events](https://developer.arlo.co/doc/wordpress/templates?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing#upcoming-events-template)
* [Venue list](https://developer.arlo.co/doc/wordpress/templates?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing#venue-list-template)
* [Venue information page](https://developer.arlo.co/doc/wordpress/templates?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing#venue-template)
* [Presenter list](https://developer.arlo.co/doc/wordpress/templates?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing#presenter-list-template)
* [Presenter profile pages](https://developer.arlo.co/doc/wordpress/templates?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing#presenter-template)

**Widgets** - The following widgets can be added to any page in your site.

* [Arlo upcoming events](https://developer.arlo.co/doc/wordpress/widgets?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing#widget-upcoming-events)
* [Arlo categories](https://developer.arlo.co/doc/wordpress/widgets?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing#widget-categories)
* [Arlo event search](https://developer.arlo.co/doc/wordpress/widgets?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing#widget-search)
* Arlo region selector (for Arlo platforms that use regions)

= Get started today! =

Sign up for a [free Arlo trial](https://www.arlo.co/register?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing) and then install the Arlo Training Management Software plugin now!

== External services ==

This plugin connects to the following external services. Each entry explains when the service is contacted and what is sent.

= Arlo platform ({platform}.arlo.co, *.arloapi.net) =

Arlo is the training management service this plugin is an interface to. The plugin imports your published courses, events, presenters and venues from your Arlo platform into your site. An Arlo account is needed to show your own data.

Nothing is sent when the plugin is installed or activated on a new install. Connections start only after you enter your platform name in *Arlo > Settings* and save, or click *Test with demo data* to use Arlo's demo platform (`websitetestdata.arlo.co`). If settings from a previous installation are kept, syncing resumes with the platform saved there.

* Sync: when an import runs, your server sends your site URL, the WordPress version and the plugin version (in the request User-Agent), and a request describing the data to return, with a callback URL and one-time token so the platform can return it. Imported data may be downloaded from `*.arloapi.net` hosts that your platform supplies.
* Platform name check: when you save a new platform name, your server makes a short request to that platform to confirm it exists. The request carries WordPress's standard User-Agent, which includes the WordPress version and your site URL.
* Images: event and presenter images are loaded by each visitor's browser from the image URLs in your Arlo content, which are usually hosted by Arlo. Because that content is authored in your Arlo account, it can also include images from other sites if you add them. The demonstration data used by *Test with demo data* includes example images hosted by Arlo. Loading an image discloses the visitor's IP address and browser details to the host serving it.
* Private event links: private events are not imported. When a visitor opens an Arlo link for a private event on your site, the plugin redirects them (HTTP 301) to that event on your Arlo platform, with the event ID and the link's `e` or `t` value in the address. Following the redirect discloses the visitor's IP address and browser details to Arlo.
* Links: registration and event links, and links in the admin to your Arlo console, Arlo support and the developer documentation, go to Arlo only when you or a visitor follows them.

[Terms](https://www.arlo.co/legal/master-subscription-agreement) | [Privacy policy](https://www.arlo.co/legal/privacy-policy)

= Google Maps (www.google.com/maps/embed, maps.googleapis.com) =

Used to show venue maps. Only enabled once you enter your own Google Maps API key in *Arlo > Settings*; without a key, no requests are made to Google.

* Embedded map (the default): when a venue map is displayed, your visitor's browser loads an embedded map from `www.google.com/maps/embed`. The request includes your API key and the venue's address. It uses the Maps Embed API.
* Static map (`type="static"` in the venue map shortcode): your visitor's browser loads a map image from `maps.googleapis.com`. The request includes your API key and the venue's coordinates. It uses the Maps Static API.
* Either way, loading the map discloses the visitor's IP address and browser details to Google. Address and directions links to `www.google.com/maps` load nothing until a visitor clicks them.

[Terms](https://cloud.google.com/maps-platform/terms) | [Privacy policy](https://policies.google.com/privacy)

== Privacy ==

= Cookies =

**Visitors (`arlo-region`)**

If your Arlo platform uses regions and they are configured in the plugin, it sets one first-party cookie, `arlo-region`, in the visitor's browser. Sites without regions do not set it. It stores only the region code the visitor is viewing, or the default region for a visitor who has not chosen one, and is used by your site to show events for that region. It is set when a visitor views your site and when the visitor changes region with the region selector, and it lasts up to 30 days by default. The plugin does not send it to Arlo or any other service.

**Administrators (`arlo-current-tab`)**

When an administrator uses *Arlo > Settings*, the plugin sets one first-party cookie, `arlo-current-tab`, in that administrator's browser to remember which settings tab was open. It stores only the tab names, lasts 7 days, and is not set for visitors. The plugin does not send it to Arlo or any other service.

= Your own privacy notices =

This section describes what the plugin does so you can reflect it in your own privacy notice. Site owners are responsible for their own privacy notices and any consent requirements that apply to them.

== Third-party code and credits ==

This plugin is licensed GPLv2 or later. It bundles third-party CSS, JavaScript, icons and fonts under the MIT, CC BY 4.0 and SIL OFL 1.1 licences. THIRD-PARTY-NOTICES.txt in the plugin folder lists each component with its version, licence, upstream source, the reason for any older version that is kept on purpose, and the licence texts.

The Arlo source code for this plugin is developed in the open at https://github.com/ArloSoftware/arlowp-plugin. The third-party libraries are bundled as published by their authors, including their minified files, except as described in THIRD-PARTY-NOTICES.txt: the Bootstrap 3 CSS is namespaced and modified, and slick.min.css is a minified copy of slick's slick.css made by Arlo. This plugin has no build step for them, and the non-minified source of each one is available at the upstream address given in THIRD-PARTY-NOTICES.txt.

== Installation ==

= From your WordPress dashboard =

1. Visit *Plugins > Add New*
2. Search for `Arlo Training Management Software`
3. Click *Install Now*, then *Activate*

= Manually =

1. [Download the plugin ZIP file](https://downloads.wordpress.org/plugin/arlo-training-and-event-management-system.latest-stable.zip) and unzip it
2. Upload the `arlo-training-and-event-management-system` folder to the `/wp-content/plugins/` directory, using FTP, SFTP or similar
3. Activate Arlo Training Management Software from your *Plugins* page

= Once activated =

You need an Arlo account to show your own data. A free Arlo trial works.

1. The plugin creates any missing Arlo pages (Events, Event search, Upcoming Events, Online Activities, Schedule, Presenters and Venues) as drafts. Go to *Pages* and publish each one.
2. Go to *Arlo > Settings*, enter your Arlo platform name (the part before `.arlo.co`) in the *Arlo platform URL* field, and click *Save Changes*. The plugin then connects to your platform and starts syncing your data. To try the plugin first, click *Test with demo data* instead.
3. Open the *Pages* tab and check that each published page is assigned to its Arlo page type. If a page that already existed is not assigned, choose it as the *Host page*, then click *Save Changes*.

= Once configured =

Use shortcodes and editable templates to control how your data appears. See the [Arlo developer documentation](https://developer.arlo.co/doc/wordpress/index?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing).

== Frequently Asked Questions ==

= Do I need an Arlo account? =

Yes, to show your own courses and events. You can [sign up for a free Arlo trial](https://www.arlo.co/register?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing). To look around first, *Test with demo data* in *Arlo > Settings* connects the plugin to Arlo's demo platform.

= Do I need to know how to code? =

No. The ready-made themes and pages work without code. Changing the layout of Arlo pages uses HTML, CSS and shortcodes, so for that you may want a developer. See the [developer documentation](https://developer.arlo.co/doc/wordpress/index?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing).

= Can I use my existing WordPress theme? =

Yes. Arlo works with most WordPress themes. You can adjust its styling with WordPress's own *Additional CSS*: *Appearance > Customize > Additional CSS* on classic themes, or *Appearance > Editor > Styles > Additional CSS* on block themes.

= Where do my visitors register and pay? =

Registration and payment happen on Arlo's checkout, not on your WordPress site. Your pages show availability and a *Register* link, and selecting it opens Arlo's checkout in a new tab. You can change how the checkout looks in your Arlo account.

= Will my pages slow down or break if Arlo is unavailable? =

No. The plugin keeps a copy of your published Arlo data on your site and builds your pages from it, so showing a page does not wait for Arlo. If Arlo cannot be reached for a while, your pages keep showing the last copy.

= How often does my site update from Arlo? =

A site set to *Production* in *Arlo > Settings > General > Deployment* checks for new data in the background about every 30 minutes. A site set to *Non-production* (for staging or test sites) syncs daily, or weekly when it uses the demo platform. A site that started with the demo platform is set to *Non-production*, so check *Deployment* and save when you connect your own platform. To update straight away, select *Synchronize now* in *Arlo > Settings*.

= Can I show only some of my courses or events? =

Yes. Page filters show or hide courses and events by category, tag, delivery method and location.

= Does it support multiple regions and currencies? =

Yes. If your Arlo platform has more than one region, map them in *Arlo > Settings > Regions*. Visitors then see the events and prices for their region, in that region's currency, and can switch region with a region selector. A page shows one currency at a time and the plugin does not convert between currencies, so create a region in Arlo for each currency you sell in. If your platform has a single region, leave the regions empty.

= Does it work on a WordPress multisite network? =

Yes. You can activate it on individual sites or network-wide. Each site has its own settings and data and connects to its own Arlo platform. See the [developer documentation](https://developer.arlo.co/doc/wordpress/import?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing) for scheduling advice on networks.

= Does it work with caching plugins and caching hosts? =

Yes. After an import makes new data live, the plugin automatically clears WP Super Cache and W3 Total Cache. On Kinsta, it can also ask Kinsta to clear its cache (*Arlo > Settings > Misc*). With other caching plugins, set a short expiry for the pages that show Arlo data, or clear the cache from the `arlo_page_cache_purge_requested` action.

= Is any part of the plugin locked or limited? =

No. Every feature of the plugin is available on every site. Nothing in the plugin is locked, limited, or switched off by a licence key, trial period, usage limit, or plan.

= Does the plugin add a Powered by Arlo link to my site? =

Not unless you choose it. The *Powered by Arlo* credit is off by default and is shown only after an administrator ticks the box in the one-time notice on the Arlo settings screen, or in *Arlo > Settings > Misc*. It appears only where a template contains the `[arlo_powered_by]` shortcode, links to `www.arlo.co`, and no feature depends on it.

= How do I get support or report a bug? =

For support, use the [Arlo online help centre](https://support.arlo.co/hc/en-gb/categories/201429706-Website-Integration?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing) or contact Arlo support. Technical help with website integration is a separate service from Arlo's web team; see [website integration services](https://www.arlo.co/pricing/professional-services?utm_source=wordpress%20marketplace&utm_medium=referral%20organic&utm_campaign=wordpress%20marketplace%20listing#website) for details. Bug reports and technical discussion are also welcome as issues on the plugin's [GitHub site](https://github.com/ArloSoftware/arlowp-plugin/issues).

== Languages ==

Arlo Training Management Software is written in English. Translations can be contributed through [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/arlo-training-and-event-management-system/).

== Screenshots ==

1. Arlo Themes
2. Theme Starter – Catalogue
3. Theme Starter – Upcoming events
4. Theme Starter – Schedule
5. Theme Starter Hero – Catalogue
6. Theme Starter Hero – Upcoming events
7. Theme Jazz – Catalogue
8. Theme Spark – Upcoming events
9. Theme Block – Catalogue
10. Theme BeSoftware – Schedule
11. Theme Starter – Presenters
12. Theme Block – Venues
13. Theme Starter – Catalogue – Mobile version
14. Admin – Custom CSS
15. Admin – Pages
16. Admin – General
17. Admin – Regions
18. Admin – System requirements


== Changelog ==

= 5.3.0 =
* Improvement: Course pages that list a large number of dates now load faster and use far fewer database queries, especially on sites with a lot of Arlo data.
* Improvement: Old import task and import request records are now removed automatically after imports finish, so these database tables no longer grow without limit on sites that have been synchronising for a long time.
* Improvement: Better error messages on sites where the scheduler's requests to the site itself are blocked or not working, such as cloned or staging sites. The Arlo log now says why an import is paused, and the import task no longer shows "Waiting on import snapshot callback" after the callback has arrived.
* Improvement: A new *Test self-request* button under *Arlo > Settings > System requirements* checks that the site can contact itself.
* Improvement: On sites hosted at Kinsta, the plugin can now ask Kinsta to clear its cache after an import. It is on for new installs, and off for sites that already have Arlo until you turn it on. You can also limit how often it happens under *Arlo > Settings > Misc*.
* Fix: In Theme Z, "Show more" no longer loads the images and tracking pixels of the page it reads the next items from a second time.
* Fix: The requests that Theme Z's "Show more" buttons make for the next courses now tell shared caches not to store the response and search engines not to index it, so a cache that ignores the query string can no longer show a batch of courses in place of the page. The page itself is unchanged.
* Fix: A caching plugin that fails when the plugin asks it to clear its cache no longer stops an import from finishing.
* Fix: *Enable connection healthchecks* and *Automatic synchronization enabled* are now on by default, and no longer change by themselves when you apply a theme, delete a shortcode or add draft pages.
* Fix: The plugin no longer stops with a fatal error when it is activated on a PHP build that does not define GLOB_BRACE, such as WordPress Playground and Alpine-based hosting.
* Compatibility: Support for WordPress 7.2.

= 5.2.2 =
* Improvement: Updated Swiper (Theme Z) to 14.4.0 and Font Awesome Free (Theme Z) to 7.3.1.
* Improvement: The Starter themes no longer load Bootstrap 3 JavaScript or selectize.js. Their filter and event card panels now use a small Arlo script instead. Custom code on those themes that uses Bootstrap's dropdown, tab, modal or carousel, collapse events, data-parent accordions or .selectize() needs to load its own copy of the library.
* Improvement: The third-party credits now match the bundled files, and an unused CodeMirror stylesheet was removed.
* Improvement: The Starter themes' stylesheets are about 45% smaller. Rules that no Starter template, script or widget uses were removed. Pages render the same as before.
* Improvement: The "Powered by Arlo" opt-in notice now previews the credit, and a site that was showing it before the 5.2.0 upgrade is labelled "Previously enabled".
* Improvement: Theme Z's presenter events slider now uses Swiper 14, which needs Chrome or Edge 110, Safari 16.4 or Firefox 110 or later. On an older browser the slider may not work and only the first events are visible.
* Improvement: The Edit links on the Arlo admin lists, and the New and Manage buttons above them, open your Arlo management console. They are no longer shown while the plugin is connected to the demo platform (Test with demo data), which has no management console. The External services section now describes these admin links.
* Improvement: The Importer mode setting now explains that delta import is a best-effort optimisation, and that the import continues with the full import when delta cannot be used.
* Improvement: The Importer mode setting is always shown, and explains why it is disabled when the database has no InnoDB tables. The Deployment setting now explains Non-production syncing and why a first save sets it.
* Improvement: Editing the "No events to show" text, the No event on a template text, the "Free" text, the Google Maps API key or the tax exempt tag now saves plain text only.
* Improvement: Hardened how the wrap attribute of Arlo shortcodes is rendered. A wrap value that is not valid where it is used is now left out. Wrappers around element content are unchanged.
* Improvement: The canonical URL callbacks wp_canonical_fix() and yoast_canonical_fix() are now filter_canonical_url() and filter_yoast_canonical(). The old names still work but are deprecated. Code that unhooks them with remove_filter() needs the new names.
* Improvement: Hardened the filter settings. A rename, exclude or show-only rule is now saved only for a value that the filter offers.
* Improvement: Hardened input checks. Malformed import responses, scheduler requests, widget fields and URL regions are now rejected or ignored without PHP warnings. A URL region that is not one of your regions is no longer saved as the visitor's region preference.
* Improvement: Hardened the sanitisation of the event search term where it is shown in the search field and the Search widget. The term still displays and submits as typed.
* Improvement: Hardened the page title and the browser title on filtered event pages. A location or search term in the address still displays as typed.
* Fix: Zero or invalid resolved pagination limits no longer cause a PHP division-by-zero error; pagination is omitted instead.
* Fix: The Block theme no longer requests the plugin's public folder as a stylesheet, and Arlo's public assets no longer carry a fixed 20170424 query string.
* Fix: In the Starter and Starter hero themes, the first click on an event card's expand button no longer leaves the card in the wrong state.
* Fix: Another plugin's custom post type named event, presenter or venue no longer has its content replaced by Arlo's event, presenter or venue template, and its canonical URL no longer gets a region segment added.
* Fix: The [arlo_event_template_rich_snippet], [arlo_oa_rich_snippet], [arlo_venue_rich_snippet] and [arlo_presenter_rich_snippet] shortcodes now render nothing when they are used outside their own list item or page, or when the row they describe is incomplete or has no name. Previously a customised template could raise PHP warnings or a fatal error, or output meaningless structured data. Presenters and venues without a page no longer get the address of another page in their structured data.
* Fix: Rewrite rules are no longer regenerated on every admin request. They are refreshed only when Arlo's page addresses change, and repaired if Arlo's routes go missing.
* Fix: Saving any Arlo setting while the "Powered by Arlo" opt-in notice was showing recorded the credit as declined and removed the notice. The notice now stays until you answer it.
* Fix: Visiting the archive of another plugin's custom post type no longer raises PHP "Undefined property" warnings from Arlo's region redirect.
* Fix: The Arlo Settings page no longer shows every tab stacked, with broken region and filter controls, for administrators who cannot edit templates.
* Fix: Test with demo data no longer publishes an existing page just because its address matches an Arlo page, such as events. It publishes only the pages assigned as Arlo pages, and the notice now lists any that still need one.
* Fix: Network activating or deactivating Arlo on a multisite network no longer leaves WordPress switched to another site afterwards, so other plugins' activation and deactivation code runs in the site it was started from.
* Fix: Upgrading from a release older than 3.3 no longer stops with a fatal error ("Class ArloTraining\Arlo_For_Wordpress not found") when the 3.2 and 3.3 upgrade steps add the Online activities and Schedule pages.
* Fix: Saving the Arlo Upcoming Events widget no longer removes backslashes from its template, so escaped content such as JSON-LD is no longer saved as invalid JSON. Templates already saved this way need to be edited again.
* Fix: Backslashes are no longer removed from filter and search values in Arlo page addresses, Arlo widget titles, or searches on the Arlo admin lists.
* Fix: Arlo no longer changes a canonical URL that is turned off, or the canonical URL of a post or page that is not an Arlo page.
* Fix: The presenter filter no longer lists presenters from an import that is not live, which could add stale names or list a renamed presenter twice, and a tag ID from an import that is not live no longer resolves to a tag name in page addresses.
* Fix: Changing the tax exempt tag now clears the tax exempt flag from events that carry only the previous tag, so their prices no longer show without tax.
* Fix: A delta import that updates event availability now clears the page cache of supported caching plugins (WP Super Cache and W3 Total Cache), so cached pages no longer show old availability until they expire.
* Fix: Saving the settings with a host page missing from a post type entry no longer raises a PHP warning or moves that type's Arlo posts out from under their host page. The stored host page is kept.
* Fix: On a site that shows prices with tax, the structured data of the [arlo_event_rich_snippet] and [arlo_oa_rich_snippet] shortcodes now compares a replacement offer's price with tax, so the low and high prices are correct when an offer has been replaced.
* Fix: An import now stops and reports the failure when the database rejects a write to a presenter, venue or event template page, or to a stored snapshot part. Previously the failure was ignored and the import carried on with incomplete data. A failed event template page creation was also ignored.
* Fix: A failed download of a snapshot fragment is now retried, except when the server answers 400, 401, 403 or 404, which cannot succeed on retry. Fragment download failures no longer count toward disabling sync after repeated platform failures, because fragments are not served by the Arlo platform.
* Fix: In Theme Z, the catalogue and schedule "Show more" buttons no longer stop working when the filter shortcode is removed or shows no filters, and the next batch of courses keeps the page's active filters and region.
* Fix: In Theme Z, a customised template that keeps a "Show more" button for a catalogue or schedule category but removes the page wrapper around it no longer stops the page's other lists from loading more.
* Fix: In Theme Z, each "Show more" button now pages only its own list, so a list with no next page no longer shows "Show more" or loads another list's page. A failed request can now be retried.
* Fix: In Theme Z, damaged customised markup around the "Show more" buttons or the session popups no longer breaks the other buttons and popups on the page.
* Fix: Migrating Custom CSS no longer leaves Additional CSS that the Site Editor rejects with "The custom CSS is invalid. Do not use <> markup." A "<" followed by a letter in an inline SVG image address, a comment or a media query is now rewritten in a way that means the same to browsers, the readiness check lists what will be adjusted, and CSS with a "<" that cannot be rewritten safely is listed under "Must fix" and is not migrated until it is changed.

= 5.2.1 =
* Fix: On block themes, Arlo's stylesheets now load before Additional CSS, so Custom CSS migrated to Additional CSS overrides them as it did before migrating.

= 5.2.0 =
* Improvement: New arlo_region_redirect_location filter lets sites control automatic region redirects without editing plugin files, supporting site-managed regional URLs.
* Improvement: New experimental enhanced import mode (preview) with more optimised performance. Off by default.
* Improvement: Diagnostic log retention can now be configured from the admin Misc settings.
* Improvement: The "Powered by Arlo" link is now off by default and appears only when a site administrator opts in, from the one-time notice on the Arlo settings screen or from Arlo > Settings > Misc. Sites that were showing the link stop showing it until they opt in; saved templates are not modified.
* Improvement: Custom CSS now lives in WordPress's own Additional CSS instead of in the plugin, so it is kept with your theme settings and no longer depends on a file in the plugin folder. Sites that have custom CSS keep it working exactly as before until an administrator migrates it from Arlo > Settings > Custom CSS, with a readiness check and a revert, or discards it if it is no longer needed. New installs and sites with no custom CSS are pointed to Additional CSS. While a migration is pending, a warning icon marks the Custom CSS tab.
* Improvement: Template source can now only be edited by users who may add raw HTML to WordPress (administrators on a single site, super administrators on a multisite network). Other users see their templates read only, and the Upcoming events widget keeps its stored template for them. Stored templates keep rendering, and theme switching and upgrades are unaffected.
* Improvement: Updated bundled front-end libraries: js-cookie 2.2.0 to 3.0.8 and Font Awesome Free in Theme Z 6.5.2 to 6.7.2. The unused jQuery UI stylesheet has been removed from the admin assets.
* Improvement: Clearer first-time setup. A new install no longer contacts Arlo until an administrator saves a platform name or chooses "Test with demo data" beside the platform field, which explains what is sent. Host pages are created as drafts.
* Improvement: Admin CSS and JavaScript cleanup: Arlo admin assets now load only on Arlo screens (or where an Arlo notice is shown), and their styles no longer affect other plugins' admin notices.
* Improvement: Removed the bundled fancyBox library. The "For designers" explanation on the Theme tab is now shown as text on the page instead of in a pop-up window.
* Improvement: Removed the old option to send logs to Arlo. Logs remain available in Arlo > Logs.
* Improvement: Removed the Icons8 icon font and replaced it with Font Awesome alternatives.
* Improvement: Site-wide Arlo error notices are now only shown to administrators.
* Improvement: Removed the "leave a review" prompt from the Arlo settings screen and the "Subscribe to our WP newsletter" row from Arlo > Settings > Misc.
* Improvement: Added backward compatibility support for region ID handling.
* Fix: The Theme Z Course Template now shows the number of date tiles set by the show attribute of [arlo_event_list_item] instead of always showing four.
* Fix: The Theme Z catalogue and schedule "Show more" buttons now follow the limit set on [arlo_event_template_list_item] instead of assuming three events per click, and always ask for their own category.
* Fix: Import scheduling and retry handling are more reliable for standard single-site imports, large and complex imports, and WordPress multisite installs.
* Fix: Persistent import failures now back off more intelligently, reducing repeated full-import attempts and the risk that failing imports consume PHP workers needed for normal site traffic.
* Fix: An import now waits up to 5 minutes for Arlo's snapshot callback; a callback that arrives later is ignored and logged.
* Fix: Scheduled automatic imports are deduplicated, and stalled or overlong imports are failed cleanly instead of occupying the import slot indefinitely.
* Fix: Import entity writes are idempotent when a large import fragment is retried after partial completion.
* Fix: PHP 8.1+ scheduler retry-backoff no longer fails with a fatal error because of invalid named cron arguments.
* Fix: Upgrades from 5.1.0 gracefully migrate the import lock table before schema validation, avoiding unnecessary schema repair during the 5.2.0 upgrade.
* Fix: Upgrading to 5.2.0 mid-import now ends that import instead of failing to resume it.
* Fix: A bug when handling state shortcode attributes that caused execution errors.
* Fix: The [arlo_oa_rich_snippet] shortcode now outputs the online activity structured data when used inside [arlo_oa_list_item] on the Event template.
* Fix: Region fields now support Arlo region IDs up to 16 characters, and upgrades widen those columns before schema validation. Sites with configured regions and evidence that the old 5-character limit may have been hit request a fresh sync.
* Fix: A temporary database error while checking the plugin's database structure no longer causes the plugin's event data tables to be dropped and rebuilt.
* Fix: Theme Z event template hero banners no longer show duplicate advertised presenter links.
* Fix: Improved security hardening of the import callback endpoint.
* Fix: A percent sign in a shortcode attribute that takes a placeholder, such as `width:100%` in a `wrap` style, no longer causes a fatal error on PHP 8. `%s` is still the placeholder and `%%` a literal percent sign.
* Fix: The `format` attribute of the event date shortcodes again follows the documented strftime conversions, as it did before 5.0.10. `%j`, `%U`, `%W`, `%C`, `%F`, `%r`, `%c`, `%x`, `%X`, `%n` and `%t` now render correctly, and flags such as `%-d`, `%-m` and `%-I` work instead of causing a fatal error on PHP 8.
* Fix: PHP 8 notices on category pages and in the Categories widget.
* Fix: The [arlo_powered_by] credit now translates its link label and logo text, and encodes the ampersands in its link.
* Fix: PHP 8.2+ deprecation notices ("Use of self in callables is deprecated") from integer filter helpers on event list pages and shortcodes.
* Fix: The permalink notice no longer appears for supported pretty permalink structures other than /%postname%/ (such as the multisite /blog prefix). It now appears only for Plain permalinks, structures without a trailing slash, and structures that start with index.php, with specific wording for each.
* Fix: Database error when sorting the admin Presenters list by name.
* Fix: Fixed a caching bug in the Search, Region selector, Categories and Upcoming events widgets on sites with a persistent object cache.
* Fix: Region values in the URL are now validated before use, so an unexpected value is ignored and the default or saved region is used.
* Fix: `[arlo_presenter_events_list_advanced]` no longer leaves the last event as the current event template for shortcodes placed after it.
* Fix: The month filter parsing has been hardened.
* Fix: The meta description of an event template page now shows an ampersand or comparison sign in the course summary as written, not as escaped text, and allows up to 160 characters before it is shortened.
* Fix: `[arlo_categories]` with `depth="0"` now lists every category level, as the Categories widget help text describes, instead of rendering nothing.
* Fix: `[arlo_event_template_advertised_price]` now shows online activity offer prices.
* Fix: `[arlo_suggest_templates]` no longer empties the event template for shortcodes placed after it in the same template.
* Fix: Event rich snippets are no longer left out for online events or for events with no time zone.
* Fix: Deleting the plugin now also removes its cached transients, and its dismissed-notice user settings when "Keep settings" is off.
* Performance: Upcoming Events list performance improved for large catalogues and complex schedules.
* Performance: Diagnostic log cleanup now runs at safe import lifecycle points instead of after every log write.
* Security: Custom CSS can no longer close its own style element.
* Security: Updated bundled Bootstrap JS from 3.3.7 to 3.4.1, which includes upstream XSS fixes.
* Security: Applied sanitisation to category breadcrumb, category path, category title and template list group markup.
* Security: Venue, presenter and template titles and descriptions are now sanitised on every import, whichever user starts it. Page addresses are unchanged.
* Security: Rejected import callbacks are now throttled in the Arlo log, so unauthenticated requests can no longer flood it.

= 5.1.2 =
* Improvement: Support for the 2026 Canadian time zone changes (British Columbia, Manitoba, Alberta, Yukon).
* Improvement: System requirements now checks for outdated server time zone data affecting the November 2026 Canadian time zone changes.
* Fix: Event times use the UTC offset from Arlo when a time zone is not recognised, and unrecognised time zones no longer cause errors.
* Fix: Corrected and added Arlo time zone mappings.
* Fix: Admin Events list start and finish dates now show local clock times rather than UTC beside local time zone abbreviations.
* Fix: Admin Events list flags events that use Arlo's stored UTC offset when the server does not recognise the time zone or its rules disagree.
* Fix: Fixed-offset time zone abbreviations now use a clear UTC offset label.

= 5.1.1 =
* Fix: [arlo_event_rich_snippet] now safely returns no output outside an event list context, preventing PHP warnings and deprecation notices.

= 5.1.0 =
* Improvement: Theme Z: new design theme.
* Improvement: Non-production deployment mode syncs daily or weekly rather than every 30 minutes.
* Improvement: Connection health tracking — sync auto-disables after sustained platform failures with admin status indicator and reconnect flow.
* Improvement: Google structured data updated to 2026 spec — attendance mode, eventStatus, RFC 3339 datetimes, and Course provider field.
* Improvement: Shortcode validation indicator on the Pages settings tab.
* Improvement: Warning shown when multiple Arlo page types share a host page.
* Improvement: Admin Pages tab shows the live URL/slug for each assigned host page, with a private-page indicator and direct View and Edit links.
* Improvement: [arlo_event_presenters] supports a layout=list attribute for list display.
* Improvement: On activation, newly created Arlo pages are automatically assigned to their page type slots — Settings → Pages no longer opens with all dropdowns blank after a fresh install.
* Improvement: Page-setup admin notice shows categorised lists — unassigned pages under 'Finish the setup', assigned-but-unpublished pages with a status label under 'Review these pages'.
* Fix: Schema hash depended on the configured table prefix, causing spurious table drops and full re-imports during plugin upgrades on non-wp_ prefixes.
* Fix: Detail pages could briefly show content from an in-progress import.
* Fix: Deleted or unpublished plugin pages show a recovery path in admin; search form degrades gracefully on the front end.
* Fix: Theme Z — corrected show-more button visibility and grouped event paging in the new theme.
* Fix: Settings saved confirmation and admin notices were silently discarded.
* Fix: Import sync throttle was permanently bypassed.
* Fix: Empty search form submission exposed the nonce in the browser address bar.
* Fix: [arlo_event_template_list_image_src] urldecode attribute was ignored.
* Fix: [arlo_event_template_summary] digest attribute mishandled for zero, negative, and non-integer values.
* Fix: [arlo_event_presenters] link='false' produced an empty anchor rather than plain text.
* Fix: Category and region filter selects had incorrect ARIA roles and missing translated labels.
* Fix: Draft or pending regionalized host page accessed by slug caused a redirect loop when regions were configured.
* Performance: Eliminated 1,000+ duplicate database queries per page load.
* Performance: Admin list pagination uses count queries — events admin reduced from ~16s to ~49ms on large datasets.
* Performance: Front-end page loads no longer scan all theme directories on each request.
* Security: Output escaping hardened across shortcodes, admin list tables, widgets, and the import log page.
* Security: Capability and nonce enforcement strengthened on admin AJAX handlers and GET-parameter action handlers.
* Security: Scheduler nonce moved from URL query string to POST body; snapshot callback nonce consumption made atomic.
* Security: HMAC verification in the import crypto layer uses timing-safe comparison.
* Security: SQL query text no longer included in importer error log messages.
* Security: Sync log CSV export sanitised against formula injection in spreadsheet applications.
* Compatibility: PHP up to 8.5. WordPress 7.0 and 7.1.

For the complete changelog see [CHANGELOG.txt](https://plugins.svn.wordpress.org/arlo-training-and-event-management-system/trunk/CHANGELOG.txt).

== Upgrade Notice ==
= 5.3.0 =
Please make sure that you have a backup (from the files and from the database) before you do any upgrades.
