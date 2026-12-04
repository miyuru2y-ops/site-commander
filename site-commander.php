<?php
/**
 * Plugin Name:       Site Commander
 * Plugin URI:        https://getsitecommander.com/
 * Description:       Let any AI (Claude, ChatGPT, Gemini, Cursor, Copilot, n8n, your own agent) manage the WordPress backend: posts, pages, scheduling, media uploads, themes, design (CSS, global styles, templates, theme files), menus, settings and SEO fixes. Exposes one tool set over MCP, a plain REST API and an OpenAPI spec, each AI with its own scoped key.
 * Version:           2.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Site Commander
 * Author URI:        https://getsitecommander.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       site-commander
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SC_VERSION', '2.1.0' );
define( 'SC_FILE', __FILE__ );
define( 'SC_DIR', plugin_dir_path( __FILE__ ) );
define( 'SC_URL', plugin_dir_url( __FILE__ ) );

require_once SC_DIR . 'includes/class-sc-plugin.php';
require_once SC_DIR . 'includes/class-sc-license.php';
require_once SC_DIR . 'includes/class-sc-auth.php';
require_once SC_DIR . 'includes/class-sc-log.php';
require_once SC_DIR . 'includes/class-sc-mcp-server.php';
require_once SC_DIR . 'includes/class-sc-tools.php';
require_once SC_DIR . 'includes/class-sc-guard.php';
require_once SC_DIR . 'includes/class-sc-undo.php';
require_once SC_DIR . 'includes/class-sc-approval.php';
require_once SC_DIR . 'includes/class-sc-webhooks.php';
require_once SC_DIR . 'includes/class-sc-hub.php';
require_once SC_DIR . 'includes/class-sc-report.php';
require_once SC_DIR . 'includes/class-sc-brand.php';
require_once SC_DIR . 'includes/class-sc-stock.php';
require_once SC_DIR . 'includes/class-sc-white-label.php';
require_once SC_DIR . 'includes/class-sc-review.php';
require_once SC_DIR . 'includes/class-sc-oauth.php';
require_once SC_DIR . 'includes/class-sc-staging.php';
require_once SC_DIR . 'includes/class-sc-jobs.php';
require_once SC_DIR . 'includes/class-sc-gsc.php';
require_once SC_DIR . 'includes/class-sc-migrate.php';
require_once SC_DIR . 'includes/tools/class-sc-tools-content.php';
require_once SC_DIR . 'includes/tools/class-sc-tools-media.php';
require_once SC_DIR . 'includes/tools/class-sc-tools-design.php';
require_once SC_DIR . 'includes/tools/class-sc-tools-site.php';
require_once SC_DIR . 'includes/tools/class-sc-tools-seo.php';
require_once SC_DIR . 'includes/tools/class-sc-tools-people.php';
require_once SC_DIR . 'includes/tools/class-sc-tools-dev.php';
require_once SC_DIR . 'includes/tools/class-sc-tools-commerce.php';
require_once SC_DIR . 'includes/tools/class-sc-tools-builders.php';
require_once SC_DIR . 'includes/tools/class-sc-tools-shortcode-builders.php';
require_once SC_DIR . 'includes/tools/class-sc-tools-visual-builders.php';
require_once SC_DIR . 'includes/tools/class-sc-tools-blocks.php';
require_once SC_DIR . 'includes/tools/class-sc-tools-extras.php';
require_once SC_DIR . 'includes/class-sc-seo-frontend.php';
require_once SC_DIR . 'includes/class-sc-admin.php';

register_activation_hook( __FILE__, array( 'SC_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SC_Plugin', 'deactivate' ) );

SC_Plugin::init();
