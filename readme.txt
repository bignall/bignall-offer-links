=== Bignall Offer Links ===
Contributors: bignall
Donate link: https://rbcreativesolutions.net/support/?plugin=bignall-offer-links
Tags: affiliate links, link cloaking, redirect, click tracking, affiliate marketing
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.9.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn your affiliate offers into short links on your own site, with click counts. Import them from WarriorPlus, or paste links from any network.

== Description ==

Website and guide: https://bignall.github.io/bignall-offer-links/

Bignall Offer Links gives each affiliate offer a short link on your own site, such as https://yoursite.com/go/ai-video-maker/. Use it in posts, emails and social media. If the offer's address changes, you change it in one place.

* **Import from WarriorPlus.** Add your API key and see every offer you're an affiliate for, with an "Approved only" filter. Tick the ones you want and get a link for each.
* **Paste links from any network**, one per line ("Name | URL", or just the URL). If you paste a network's page instead of your affiliate link, you're told what to use instead.
* **Links that stay current.** Twice a day, the plugin picks up changed affiliate addresses and renamed offers from WarriorPlus, and flags offers that have ended or that you've been paused from. It can also add links for newly approved offers.
* **Fallback page.** Send clicks on ended offers somewhere useful instead of to a page that won't pay you.
* **Click counts**: total, last 30 days and last 7 days. Add a sub-ID, as in /go/ai-video-maker/facebook/, and it's recorded with the click. Bots and link previews aren't counted, and IP addresses are stored only as salted hashes.
* **Networks and categories.** Each link gets its network from its address (Amazon, ClickBank, JVZoo, Walmart, WarriorPlus and more), or choose one yourself. Filter your links by network, by category or both, and add your own networks.
* **Redirects your way**: 301, 302 or 307, for the whole site or one link. Search engines are told not to index the links.
* **Shortcode** for posts and pages, with rel="nofollow sponsored" added for you.
* **Works with Recommendation Shelf.** If you use Bignall Recommendation Shelf, make an item from any link in one click, see which links have items, and sync your categories and networks between the two plugins.
* **A setup checklist** that ticks off each step as you finish it, and a Help page with answers that link to the setting you need.

"Cloaking" here means a short address on your own site that redirects to the offer. Everyone is sent to the same place. Keep your affiliate disclosures, and check the rules of each network and ad platform before you use these links: Amazon, for example, requires that people can tell a link goes to Amazon.

Bignall Offer Links was called Offer Link Cloaker before version 0.7.0. Installing it moves everything over: see the questions below.

This plugin is not affiliated with or endorsed by WarriorPlus, JVZoo or any other network it names.

== Installation ==

1. Install from Plugins → Add New, or upload the zip. Then open Offer Links → Setup Checklist, which takes you through the steps below.
2. Under Settings → Permalinks, choose anything except "Plain" for links like /go/name/. With plain permalinks, links look like ?bignall_ol=name.
3. For WarriorPlus, open Offer Links → Settings and paste your API key (in WarriorPlus: My Account → API Key). To keep it out of the database, add `define( 'BIGNALL_OL_WARRIORPLUS_API_KEY', '...' );` to wp-config.php instead.
4. Open Offer Links → Import Offers, tick your offers and choose "Create cloaked links for selected offers". Or use the Paste links tab.

== Frequently Asked Questions ==

= I used Offer Link Cloaker or Affiliate Link Cloaker. What happens when I install this? =

Your links, clicks, networks, categories and settings move over, and the old plugin is turned off. Links you've already shared keep working. The shortcode in your posts, widgets and page builder content is changed to its new name. If you use Bignall Recommendation Shelf, update it to 0.16.1 or newer first. Custom code needs the new hook names, listed under Hooks below.

= Do I need a WarriorPlus account? =

No. You can paste links from any affiliate network.

= Can it list my JVZoo offers? =

JVZoo's API only covers vendors, so the plugin can't list the offers you promote. Paste your JVZoo links instead, as "Name | URL". Without a name, a link is called "JVZoo product" and its number until you rename it. The plugin never contacts JVZoo.

= Does the network see my sub-IDs? =

JVZoo does: they're passed on as its tracking ID (tid). For other networks they stay in your own click log. The `bignall_ol_destination_url` filter can pass them on in another network's format.

= What is deleted when I delete the plugin? =

Nothing, unless you tick "Delete all links, click history and settings when the plugin is deleted" in Offer Links → Settings first.

== Works with Bignall Recommendation Shelf ==

[Bignall Recommendation Shelf](https://wordpress.org/plugins/bignall-recommendation-shelf/) (free) shows the things you recommend with a photo, a short description and a button for each place to get them, and any button can use one of these links. [Affiliate Tools](https://rbcreativesolutions.net/bignall-recommendation-shelf-affiliate-tools/), a free add-on, turns your WarriorPlus and JVZoo offers into Recommendation Shelf items and counts clicks for each one.

== Shortcode ==

    [bignall_ol_link slug="ai-video-maker"]Get it now[/bignall_ol_link]
    [bignall_ol_link id="42" subid="sidebar" class="button"]
    [bignall_ol_link slug="ai-video-maker" url_only="1"]

== REST API ==

For adding links from your own tools. Sign in with an Application Password (Users → Profile).

    GET  /wp-json/bignall-ol/v1/status
    POST /wp-json/bignall-ol/v1/links   {"links":[{"url":"https://www.jvzoo.com/c/1/2","name":"Optional"}],"draft":false}

Links get the same checks as the Paste links tab, and links you already have are reported, not added twice. It needs a user who can edit posts. Users who can't publish get drafts.

== Hooks ==

* `bignall_ol_register_sources( SourceRegistry $sources )`: add more networks (implement `BignallOL\Sources\Source`).
* `bignall_ol_destination_url( $url, $link_id, $subid )`: filter where a click goes.
* `bignall_ol_before_redirect( $link_id, $url, $subid )`: runs just before the redirect.

The names from before 0.7.0 (`offer_link_cloaker_…` and `alc_…`) no longer work: use these instead.

== External services ==

Bignall Offer Links contacts outside services only for the features you use:

* **WarriorPlus** (warriorplus.com). When you add a WarriorPlus API key, the plugin sends it to the WarriorPlus API to list your affiliate offers and their links: when you open Import Offers, reload the list, sync or test the connection, and twice a day while the sync is on. Nothing else about your site or visitors is sent. Terms: https://warriorplus.com/legal/tos. Privacy policy: https://warriorplus.com/legal/privacy
* **RB Creative Solutions** (rbcreativesolutions.net), only if you choose to register (free and optional, from the box on the Settings and About screens). When you submit the form, it sends your name, email address, site address, plugin version, WordPress version and language. The plugin works the same if you don't register. You confirm your address by email first. Registering means occasional emails about plugin updates; regular tips and news need their own tick box, and every email has an unsubscribe link. Terms: https://rbcreativesolutions.net/terms/. Privacy policy: https://rbcreativesolutions.net/privacy-policy/

Visitors who click a link are redirected to the address you set. The plugin itself sends nothing about them anywhere. The deactivation survey keeps answers on your own site.

== Screenshots ==

1. Your links: each with its short address, shortcode, network and clicks, and filters for network and category.
2. Import Offers: tick your approved WarriorPlus offers and create a link for each.
3. Editing a link: its short address, shortcode, affiliate URL, network and clicks.

== Upgrade Notice ==

= 0.7.0 =
Offer Link Cloaker is now Bignall Offer Links. Your links, clicks and settings move over. Update Bignall Recommendation Shelf to 0.16.1 first if you use it.

== Changelog ==

= 0.9.3 =
* Pasting a link that's already on the site only renames it if you're allowed to edit that link.
* Making a Recommendation Shelf item from a link only adds new item categories if you're allowed to manage categories.

= 0.9.2 =
With Bignall Recommendation Shelf active:
* Create a Recommendation Shelf item from a link, on its edit screen or in the Offer Links list. You get a draft with the link's name, short description, categories and cloaked link.
* The Offer Links list shows which links have an item, and links to it.
* Offer Links → Shelf Sync: copy categories, and networks and link sources, from one plugin to the other. You choose what to copy, and nothing is deleted.
Also:
* The Offer Links list has more room for titles.
* Import Offers and Settings have tabs that switch without reloading the page. The uninstall setting has a tab of its own, and Test WarriorPlus connection is beside the API key.
* If you choose to delete your data with the plugin, the Uninstall tab shows a red mark, and saving asks you to confirm first.

= 0.8.0 =
* Setup Checklist: the steps from a new install to working links, with your progress in the menu. Steps tick themselves when they're done. Once you're finished, or if you hide it, it leaves the menu.
* Help: answers to common questions, with links to the settings that fix them, and details to copy when you ask for help.
* About: what the plugin can do, the free plugins that work with it, and more from RB Creative Solutions.
* The plugin's screens have its own line and version number at the bottom.

= 0.7.1 =
* The plugin no longer loads JVZoo pages to look up product names. Type a name when you paste a JVZoo link ("Name | URL"), or rename the link afterwards. Links you already have keep their names.
* Fixed: each time you saved a link, apostrophes, quotes and & signs in its short description turned into code such as &#039;. Descriptions already affected are repaired when you update.

= 0.7.0 =
* Offer Link Cloaker is now Bignall Offer Links. Installing it moves your links, clicks, networks, categories and settings over, turns the old plugin off, and keeps the links you've shared working. The shortcode is now `[bignall_ol_link]`; the ones in your posts, widgets and page builder content are changed for you.
* Developers: hooks start with `bignall_ol_`, the namespace is `BignallOL`, the REST address is `bignall-ol/v1`, and links made by the shortcode have the class `bignall-ol-link`. The old names no longer work.
* Filter the Offer Links list by link category, or show links with no category. Use it together with the network filter.
* The Settings screen has a box with ways to support the plugin, and free, optional registration.
* Built on WP Foundation 0.1.11.

= 0.6.0 =
* Networks: each link now has a network, set from its affiliate URL or chosen by hand on the edit screen, in Quick Edit or in Bulk Edit. Existing links get theirs when you update.
* Filter the Offer Links list by network, or show links with no network. The Network column replaces Source.
* Offer Links → Networks: add, rename or delete networks and list the affiliate domains that belong to each. Starts with Amazon, Best Buy, ClickBank, Digistore24, eBay, Etsy, JVZoo, Target, Walmart and WarriorPlus.
* Fields on the edit screen no longer spill over the sidebar in narrower windows.

= 0.5.3 =
* Where to Buy is now Recommendation Shelf, and its add-on Recommendation Shelf Affiliate Tools. The note on the Settings page and the link on the Plugins screen use the new names, and hide once either the new or the old add-on is active.

= 0.5.2 =
* The menu is now Offer Links, with matching labels throughout. Import Offers is headed Import Affiliate Offers, and the settings page Offer Link Cloaker Settings.
* A line under the Offer Links title says what the links are for, with a link to Import Offers while you have none.

= 0.5.1 =
* Hooks now start with `offer_link_cloaker_` instead of `alc_`, for example `offer_link_cloaker_destination_url`. The old names still work and show a deprecation notice when debugging is on. Nothing changes for anyone who doesn't use the hooks.

= 0.5.0 =
* New name: Offer Link Cloaker (formerly Affiliate Link Cloaker), ready for WordPress.org. The plugin folder is now offer-link-cloaker.
* Moving from Affiliate Link Cloaker: install this version, then deactivate and delete the old one. Your links, clicks and settings are kept. If both are active, a notice says so.
* Where to Buy Pro is now a free add-on, and the note about it is hidden by checking for Pro itself, not its folder.

= 0.4.0 =
* Ready for WordPress.org: tested with WordPress 7.1, an External services section in this readme, and fixes from Plugin Check.
* A short note at the bottom of Settings, and a link on the Plugins screen, about Where to Buy and its Pro add-on. Hidden once Where to Buy Pro is active.

= 0.3.1 =
* Sending a product again renames a link whose title is only a label ("Seller Information", "Integrations", "Bonuses") to the real product name, and updates its address to match.

= 0.3.0 =
* JVZoo support: paste JVZoo affiliate links; sub-IDs are passed as JVZoo's tid tracking ID, and the same product isn't added twice.
* Pasting a network's page instead of your affiliate link (e.g. a WarriorPlus offer page) is now rejected with an explanation instead of becoming a link that earns nothing.
* Edit screen: the shortcode is a proper row with a Copy button, and WordPress's Excerpt box is now a "Short description" box for your own notes.
* Links list: new Shortcode column with a Copy button.
* Developers: the `Source` interface gained `hasOfferApi()` and `applySubId()`, and `offerFromUrl()` may return a WP_Error. Custom sources registered with `alc_register_sources` need updating.

= 0.2.1 =
* Import results link each new cloaked link to its edit screen again.
* Updated WP Foundation to 0.1.3: uninstall now also removes the link categories' hierarchy cache.
* Release builds resolve dependencies for PHP 8.1.

= 0.2.0 =
* WarriorPlus V2 API: list your affiliate offers (approved only or all) and create cloaked links in bulk.
* Paste a list of affiliate links from any network.
* Background sync, dead-offer detection and fallback URL.
* Rebuilt on WP Foundation (PHP 8.1+, WordPress 6.4+). Uninstall only deletes data if you opt in under Settings.
* Removed the "affiliate ID" setting and page scraping; links now store the exact affiliate URL. Existing links are migrated automatically.

= 0.1.0 =
* Initial release.
