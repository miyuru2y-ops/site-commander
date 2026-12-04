=== Site Commander ===
Contributors: miyuru2y
Tags: ai, mcp, claude, chatgpt, seo
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect Claude, ChatGPT or Cursor to WordPress in one click and manage the whole site directly: no relay server, no daily limits.

== Description ==

Site Commander connects an AI assistant to your WordPress site, then you ask for things in plain language: "publish this post", "fix the missing alt text", "update my plugins".

**Direct, not relayed.** The MCP server runs inside your own WordPress, so your AI talks to your site directly. No middleman service, no daily tool-call limits.

**One-click connect.** In Claude, ChatGPT, Cursor or VS Code, add your site's address as a custom connector and click Approve. No key to copy. For n8n, Make and scripts you can still create scoped keys. Tools are offered over MCP, a plain REST API and an OpenAPI spec.

**What an AI can do**

* Write, edit and schedule posts and pages; manage categories, tags, revisions and custom fields
* Upload media from a URL or file data; set alt text and featured images
* Change the design: Additional CSS, theme settings, block-theme styles and templates, menus, widgets
* Fix SEO: titles, meta descriptions, schema, alt text, redirects, robots.txt (works with Yoast, Rank Math, SEOPress and AIOSEO)
* Maintenance: updates, caches, Site Health, debug log, cron
* Edit pages built with Elementor (and, in beta, Divi and WPBakery) or one Gutenberg block at a time
* Read form entries (Gravity Forms, WPForms, Contact Form 7 + Flamingo, Fluent Forms), edit ACF fields, create Polylang/WPML translations
* Check page speed, find heavy images, resize them and switch new uploads to WebP
* Send site events to n8n, Zapier or Make with signed webhooks

**You stay in control**

* A separate key per AI, each limited to chosen tool groups or read-only
* Keys only work on the site that issued them and can be revoked at any time
* Risky abilities are off until you enable them
* Every change is written to an activity log, and most changes can be undone with one click
* Approval mode: changes from a connection can wait for your approval before they are applied
* Keys can expire, be limited to certain IP addresses and to a number of changes per day
* Built-in security check: compares WordPress core files with the official checksums, looks for unknown PHP files and new administrator accounts, and can email you and reinstall damaged core files

= Free and Pro =

The free plugin includes the core content tools, one AI key, the activity log and the security check. A Pro plan unlocks the full toolbox (SEO tools, page-builder tools, more keys). Pro is sold through Freemius.

== Installation ==

1. Upload the plugin and activate it.
2. Go to Site Commander in the admin menu and add an AI connection.
3. Copy the setup text for your AI tool from the same screen and paste it into the assistant.

== Frequently Asked Questions ==

= Is my content sent anywhere? =

Your AI connects directly to your own site using your key. Site Commander does not route your content through a copy of your site.

= Can an AI break my site? =

Risky tools are disabled until you turn them on, theme file edits keep backups, and every action is logged so you can see what changed.

= Which AIs work? =

Any assistant that supports MCP or HTTP tools, including Claude, ChatGPT, Cursor and n8n.

== Third-party services ==

This plugin uses the Freemius SDK for licensing, optional opt-in usage data and updates of paid plans. Data is sent to Freemius only after you choose to opt in or start a trial. Service: https://freemius.com – Terms: https://freemius.com/terms/ – Privacy: https://freemius.com/privacy/

The security check and link checker make HTTP requests to your own site's URLs only.

Stock photo search, only when your AI uses it, searches Openverse (api.openverse.org) or, if you saved your own access key, Unsplash (api.unsplash.com) with the words of the search, and downloads the photo you choose. Openverse terms: https://docs.openverse.org/terms_of_service.html. Unsplash terms: https://unsplash.com/terms, privacy: https://unsplash.com/privacy.

One-click connect reads the public description of an AI app (for example from claude.ai) when the app identifies itself with a web address. No site data is sent.

If you connect Google Search Console, the plugin signs in with your service account at oauth2.googleapis.com and reads data from www.googleapis.com and searchconsole.googleapis.com with the read-only scope. Google's [terms](https://developers.google.com/terms) and [privacy policy](https://policies.google.com/privacy) apply.

== Changelog ==

= 2.1.0 =
* Bricks and Breakdance: read a page's elements and change one element's text, links or images (get_bricks_data, update_bricks_element, get_breakdance_data, update_breakdance_element). Can be undone.
* Stock photos: search Openverse, or Unsplash with your own access key, and import a photo with alt text and the photographer's credit.
* White label: show the plugin under your agency's name in the Plugins list, the admin menu and to AI apps, and hide upgrade and account links.

= 2.0.5 =
* Staged copy preview links now use ?sc_preview=, because some hosting firewalls block URLs with a parameter named sc_token (old links still work where the host allows them).
* The connection log no longer fills up with repeated optional stream checks from ChatGPT.

= 2.0.4 =
* One-click connect works on hosts whose firewall blocks /.well-known/ for apps like Claude: the sign-in details now also live under /wp-json/.

= 2.0.3 =
* Connection log: the last 40 one-click sign-in events with the reason for any failure (get_connection_log tool).
* One-click connect also answers /authorize, /token and /register on the site root for older MCP apps, and accepts Claude Code's local sign-in on any port.

= 2.0.2 =
* AI apps now detect one-click sign-in automatically (the MCP address answers a GET without a key with the sign-in hint).

= 2.0.1 =
* One-click connect now also accepts apps that identify themselves with a Client ID Metadata Document (how Claude connects by default).

= 2.0.0 =
* One-click connect: paste only the MCP server URL into Claude, ChatGPT, Cursor or VS Code and click Approve on your site. No key to copy. Built-in OAuth 2.1 (PKCE, dynamic client registration); each app gets its own connection you can limit or remove.

= 1.9.2 =
* Small internal changes.

= 1.9.1 =
* The plugin's "Visit plugin site" link now goes to getsitecommander.com.

= 1.9.0 =
* Google Search Console (read-only): performance by query, page, country, device or date; quick-win keywords; winners and losers between periods; URL inspection; sitemap status. Connect with a service account key under Site Commander → Search Console.

= 1.8.0 =
* Brand guide: save your voice, audience, rules, banned words, call to action and link targets once. Every AI sees it when it connects (get_brand_guide, set_brand_guide, check_brand).
* Staged copies: the AI edits a hidden copy of a live page, you check it with a private preview link, then apply (undoable) or discard.
* Scheduled jobs: alt text, broken links, plugin updates, security check, SEO audit, speed check or the activity report on a daily or weekly schedule, with an e-mail of the result.
* WooCommerce: order details, order notes, refunds (recorded only unless you ask for a gateway refund), coupons, variations, bulk price changes and sales with a dry run, stock report, sales report, customers and product categories.

= 1.7.4 =
* Moving from the free Miyuru AI Content Assistant plugin: one-click import of its AI keys, activity log, redirects and SEO extras. Its MCP/REST address keeps working once it is deactivated.

= 1.7.3 =
* activity_report only returns the report; e-mailing it is a separate write tool (send_activity_report) that sends only to the address set in WordPress.
* The backup folder is created only when it is first needed.

= 1.7.2 =
* Fix: plugin updates run by an AI could add HTML to the JSON reply. Tool output is now kept clean.
* Clearer description for block attribute changes.

= 1.7.1 =
* Security: roles that can manage users, plugins, themes or settings can no longer be assigned; Site Commander's own options can't be changed with update_option; read-only keys can no longer clear the 404 log or run the security check.
* JSON-LD output hex-escapes HTML characters; request URLs are sanitized; admin styles are enqueued.

= 1.7.0 =
* Undo for most AI changes, from the activity log or with the undo_change tool.
* Approval mode per connection, with an e-mail when changes are waiting.
* Key expiry dates, IP allow-lists and daily change limits.
* Gutenberg block editing tools, ACF fields, form entries, Polylang/WPML translations, internal links.
* Page speed check, image audit, image resizing and WebP uploads.
* Webhooks, agency client sites and an e-mailed activity report.
* Security check also compares active WordPress.org plugins with their official checksums.

= 1.6.0 =
* Security check: core checksum comparison, unknown PHP file detection, new administrator alerts, daily email alert, one-click core repair.

= 1.5.1 =
* Flushing permalinks now rewrites the rewrite rules fully.

= 1.5.0 =
* Tool to reinstall damaged or missing WordPress core files.

= 1.1.0 =
* Separate key per AI, each limited to chosen tool groups or read-only.

= 1.0.0 =
* First release.
