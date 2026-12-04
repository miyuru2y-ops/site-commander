=== Miyuru AI Content Assistant ===
Contributors: miyuru2u
Tags: ai, mcp, claude, chatgpt, seo
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: {version}
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect Claude, ChatGPT or Cursor to WordPress in one click. Direct to your site: no relay server, no account, no daily limits.

== Description ==

Miyuru AI Content Assistant connects an AI assistant to your WordPress site so it can do content and SEO work for you in plain language: "write a draft about our opening hours", "fix the missing alt text", "add a redirect from the old page".

**Direct, not relayed.** The MCP server runs inside your own WordPress. Your AI talks to your site directly: there is no middleman service, no account to create and no daily limit on how much your AI can do.

**One-click connect.** In Claude, ChatGPT, Cursor or VS Code, add your site's address as a custom connector and click Approve on your site. No key to copy. For n8n, Make, scripts and other tools you can still create a key. The plugin offers its tools over MCP (Model Context Protocol), a plain REST API and an OpenAPI description.

**What an AI can do**

* Write, edit and schedule posts and pages; categories, tags, revisions and custom fields
* Edit one Gutenberg block at a time, ACF fields, block templates, menus and widgets
* Upload media and set alt text and featured images; find heavy images; search free stock photos (Openverse, or Unsplash with your own key) and import them with the photographer's credit
* Change text, links and images on Elementor, Bricks and Breakdance pages one element at a time
* SEO: titles, meta descriptions, schema, redirects, robots.txt, broken links, internal links, a 404 log (works with Yoast, Rank Math, SEOPress and AIOSEO)
* Read form entries (Gravity Forms, WPForms, Contact Form 7 with Flamingo, Fluent Forms), moderate and answer comments
* Create Polylang or WPML translations
* Check page speed and site health, clear caches
* Follow your brand guide: voice, audience, banned words, call to action and link targets, saved once for every AI

**What it does not do**

Miyuru AI Content Assistant never installs, activates or updates plugins and themes, never edits theme or plugin files, never adds scripts or custom code to your pages and never creates or changes user accounts. Those stay with you.

**You stay in control**

* A separate key for each AI, limited to chosen tool groups or read-only
* Keys can expire, be limited to IP addresses and to a number of changes per day, and can be revoked at any time
* Approval mode: changes from a key can wait for your approval before they are applied
* Every change is recorded in an activity log, and most changes can be undone with one click
* An optional daily security check (off by default) compares WordPress core and WordPress.org plugin files with the official checksums and e-mails you when something changes

The AI never acts as an administrator: you create a user with the Editor role for it and choose that account on the plugin screen. Requests made with a key run as that user, with administrator capabilities removed, so the AI cannot manage plugins, themes, users or site options, and any HTML it saves is filtered by WordPress. Only give keys to assistants you trust, and revoke a key you no longer use.

== Installation ==

1. Install and activate the plugin.
2. Create a user with the Editor role for your AI (Users → Add New) and choose it under Settings on the plugin screen.
3. Go to Miyuru AI Content Assistant in the admin menu and add an AI connection.
4. Copy the setup text for your AI tool and paste it into the assistant.

== Frequently Asked Questions ==

= Where does my content go? =

Your AI assistant connects directly to your site with your key. The plugin itself does not send your content to any other service.

= Can an AI break my site? =

Miyuru AI Content Assistant only changes content, media, SEO and similar settings. Changes are logged and most can be undone. With approval mode on, nothing is applied until you approve it.

= Which AIs work? =

Any assistant that supports MCP or HTTP tools, including Claude, ChatGPT, Cursor and n8n.

== External services ==

The plugin calls outside services only in these cases:

* The security check, only if you turn it on or run it, downloads the official checksums of WordPress core (api.wordpress.org) and of active plugins (downloads.wordpress.org) to compare with your files. No site data is sent apart from the WordPress and plugin versions in the request. https://wordpress.org/about/privacy/
* The speed check, broken link check and page fetch tools only request pages of your own site.
* Stock photo search, only when your AI uses it: searches Openverse (api.openverse.org) with the words of the search, or Unsplash (api.unsplash.com) if you saved your own Unsplash access key, and downloads the photo you choose. Openverse: https://docs.openverse.org/terms_of_service.html and https://wordpress.org/about/privacy/ . Unsplash: https://unsplash.com/terms and https://unsplash.com/privacy
* One-click connect: when an AI app identifies itself with a web address (for example Claude), the plugin reads that app's public description from that address to show its name and check its return address. No site data is sent.

== Changelog ==

= 2.1.0 =
* Bricks and Breakdance: read a page's elements and change one element's text, links or images. Can be undone.
* Stock photos: search Openverse, or Unsplash with your own access key, and import a photo with alt text and the photographer's credit.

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
* After a week of use, a one-time, dismissible request to leave a review (only for admins, only on the Dashboard, Plugins and the plugin's own page).

= 1.8.0 =
* Brand guide: save your voice, audience, rules, banned words, call to action and link targets once. Every AI sees it when it connects and can check drafts against it.

= 1.7.4 =
* Settings page: information about the optional paid plugin, which can import this plugin's keys and settings.

= 1.7.3 =
* First release on WordPress.org.
