#!/usr/bin/env python3
"""
Build "Miyuru AI Content Assistant" (the free edition) for WordPress.org from this repository.

The Lite edition is fully free: no licensing code, no Freemius SDK, and none of the
administrative tools (plugin/theme management, updates, code snippets, theme file
editing, users, database and options tools, client sites). Code for those is wrapped in
// @pro-start ... // @pro-end in the source and removed here. Names are re-prefixed
(SC_/sc_ -> MIYURU_/miyuru_) and the REST namespace becomes miyuru-ai-content-assistant/v1 so
Lite and Pro never collide.

Usage: python3 tools/build_lite.py            -> build/miyuru-ai-content-assistant.zip
"""
import os
import re
import shutil
import subprocess
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT_DIR = os.path.join(ROOT, 'build')
SLUG = 'miyuru-ai-content-assistant'
OUT = os.path.join(OUT_DIR, SLUG)

SKIP_DIRS = {'.git', '.github', 'build', 'tools', 'assets', os.path.join('includes', 'freemius')}
SKIP_FILES = {'README.md', '.gitignore', os.path.join('includes', 'class-sc-hub.php'), os.path.join('includes', 'class-sc-webhooks.php'), os.path.join('includes', 'class-sc-migrate.php'), os.path.join('includes', 'class-sc-staging.php'), os.path.join('includes', 'class-sc-jobs.php'), os.path.join('includes', 'class-sc-gsc.php'), os.path.join('includes', 'class-sc-white-label.php'), os.path.join('includes', 'class-sc-license.php'), 'readme.txt', 'site-commander.php'}

LITE_CARD = '''			<div class="sc-card" id="plan">
				<h2>3. This plugin is free</h2>
				<p>Everything here is free to use: content, media, SEO, blocks, menus, forms and more, with undo and approval.</p>
			</div>
			<div class="sc-card" id="upgrade" style="border-color:#6d4aff">
				<h2>Need more? Try the Pro plugin</h2>
				<p class="sc-sub">Our paid plugin, from the same author, lets your AI do the admin work this one leaves to you:</p>
				<ul style="list-style:disc;margin:0 0 14px 20px">
					<li>Install, update and manage plugins and themes, with a site check after every update</li>
					<li>Elementor, Divi and WPBakery page editing, custom CSS and code snippets</li>
					<li>Send site events to n8n, Zapier and Make, plus client sites and reports for agencies</li>
				</ul>
				<p class="sc-sub">It imports this plugin's AI keys and settings in one click, and keeps the same address working, so nothing changes in your AI tools.</p>
				<p><a class="button button-primary" href="https://getsitecommander.com/?utm_source=wporg-plugin&amp;utm_medium=plugin-settings&amp;utm_campaign=upgrade#pricing" target="_blank" rel="noopener">See Pro and the 7-day free trial</a></p>
			</div>'''

HEADER = '''<?php
/**
 * Plugin Name:       Miyuru AI Content Assistant
 * Description:       Let any AI (Claude, ChatGPT, Cursor, n8n) work on your WordPress content, media and SEO through MCP or a REST API, with a separate key per AI, an activity log, undo and approval.
 * Version:           {version}
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Miyuru Gomes
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       miyuru-ai-content-assistant
 *
 * @package MiyuruAIContentAssistant
 */
'''

UNINSTALL = '''<?php
/**
 * Removes Miyuru AI Content Assistant settings when the plugin is deleted. SEO fields saved on posts are kept.
 *
 * @package MiyuruAIContentAssistant
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'miyuru_settings', 'miyuru_keys', 'miyuru_key_hash', 'miyuru_key_hint', 'miyuru_activity_log', 'miyuru_404_log', 'miyuru_redirects', 'miyuru_robots_extra', 'miyuru_home_seo', 'miyuru_guard_report', 'miyuru_guard_admins', 'miyuru_pending', 'miyuru_webhooks', 'miyuru_key_usage', 'miyuru_report_last', 'miyuru_review', 'miyuru_oauth_clients', 'miyuru_oauth_refresh', 'miyuru_oauth_trace', 'miyuru_unsplash_access', 'miyuru_brand', 'miyuru_jobs' ) as $miyuru_opt ) {
	delete_option( $miyuru_opt );
}
foreach ( (array) get_option( 'miyuru_undo_index', array() ) as $miyuru_uid ) {
	delete_option( 'miyuru_undo_' . $miyuru_uid );
}
delete_option( 'miyuru_undo_index' );
wp_clear_scheduled_hook( 'miyuru_guard_scan' );
wp_clear_scheduled_hook( 'miyuru_report_check' );
'''


def strip_pro(text, path):
    out, skip = [], 0
    for line in text.split('\n'):
        if '@pro-start' in line:
            skip += 1
            continue
        if '@pro-end' in line:
            skip -= 1
            continue
        if skip:
            continue
        m = re.match(r'(\s*)// @lite: (.*)$', line)
        if m:
            out.append(m.group(1) + m.group(2))
            continue
        if '@lite-card' in line:
            out.append(LITE_CARD)
            continue
        out.append(line)
    if skip:
        sys.exit('Unbalanced @pro markers in ' + path)
    return '\n'.join(out)


def rename(text):
    text = text.replace("'admin_post_sc_action'", "'admin_post_miyuru_action'")
    text = text.replace("'x_sc_key'", "'x_miyuru_key'")
    text = re.sub(r'(?<![A-Za-z0-9_$\\-])SC_', 'MIYURU_', text)
    text = re.sub(r'(?<![A-Za-z0-9_$\\-])sc_', 'miyuru_', text)
    text = re.sub(r'(?<![\w.-])site-commander(?![\w-])', SLUG, text)
    text = text.replace('@package SiteCommander\n', '@package MiyuruAIContentAssistant\n')
    text = text.replace('Site Commander', 'Miyuru AI Content Assistant').replace('SiteCommander', 'Miyuru AI Content Assistant')
    text = text.replace('site-commander-backups', 'miyuru-ai-backups').replace("'site_commander'", "'miyuru_ai'")
    return text


def main():
    src_main = open(os.path.join(ROOT, 'site-commander.php')).read()
    version = re.search(r"Version:\s*([0-9.]+)", src_main).group(1)
    if os.path.exists(OUT):
        shutil.rmtree(OUT)
    os.makedirs(OUT)

    for dirpath, dirnames, filenames in os.walk(ROOT):
        rel = os.path.relpath(dirpath, ROOT)
        rel = '' if rel == '.' else rel
        dirnames[:] = [d for d in dirnames if os.path.join(rel, d) not in SKIP_DIRS and not d.startswith('.') and os.path.join(rel, d) not in SKIP_DIRS]
        for f in filenames:
            rf = os.path.join(rel, f)
            if f.startswith('.') or rf in SKIP_FILES:
                continue
            dst = os.path.join(OUT, rf)
            os.makedirs(os.path.dirname(dst), exist_ok=True)
            if f.endswith('.php'):
                t = rename(strip_pro(open(os.path.join(dirpath, f)).read(), rf))
                open(dst, 'w').write(t)
            elif f.endswith('.css'):
                open(dst, 'w').write(open(os.path.join(dirpath, f)).read().replace('Site Commander', 'Miyuru AI Content Assistant'))
            else:
                shutil.copy2(os.path.join(dirpath, f), dst)

    # Main file: new header, no Hub, no licensing.
    body = src_main.split('*/', 1)[1]
    body = '\n'.join(l for l in body.split('\n') if 'class-sc-hub.php' not in l and 'class-sc-webhooks.php' not in l and 'class-sc-migrate.php' not in l and 'class-sc-staging.php' not in l and 'class-sc-jobs.php' not in l and 'class-sc-gsc.php' not in l and 'class-sc-white-label.php' not in l and 'class-sc-license.php' not in l)
    body = body.replace("define( 'SC_VERSION'", "define( 'SC_LITE', true );\ndefine( 'SC_VERSION'", 1)
    main_php = HEADER.format(version=version) + rename(strip_pro(body, 'site-commander.php'))
    open(os.path.join(OUT, SLUG + '.php'), 'w').write(main_php)
    open(os.path.join(OUT, 'uninstall.php'), 'w').write(UNINSTALL)
    shutil.copy2(os.path.join(ROOT, 'tools', 'lite-readme.txt'), os.path.join(OUT, 'readme.txt'))
    rd = open(os.path.join(OUT, 'readme.txt')).read().replace('{version}', version)
    open(os.path.join(OUT, 'readme.txt'), 'w').write(rd)

    # Sanity checks.
    bad = []
    for dirpath, _, filenames in os.walk(OUT):
        for f in filenames:
            if not f.endswith('.php'):
                continue
            p = os.path.join(dirpath, f)
            t = open(p).read()
            for needle in ('SC_License', 'MIYURU_License', 'sc_fs', 'miyuru_fs', 'Site Commander', 'SiteCommander', 'freemius', 'Freemius', 'MIYURU_Hub', 'MIYURU_Staging', 'MIYURU_Jobs', 'MIYURU_GSC', 'MIYURU_White_Label', 'refund_order', '@pro-', 'write_theme_file', 'save_code_snippet', "'install_plugin'", 'database_search_replace', 'wp_insert_user', 'kses_remove_filters', 'flush_rewrite_rules', 'external_link_ok', 'resize_large_images', 'Webhooks', "'wp-admin', ", "includes/admin.php'"):
                if needle in t:
                    bad.append(os.path.relpath(p, OUT) + ': ' + needle)
            r = subprocess.run(['php', '-l', p], capture_output=True, text=True)
            if r.returncode:
                bad.append(r.stdout + r.stderr)
    if bad:
        print('\n'.join(bad))
        sys.exit('Lite build check failed.')

    zip_path = os.path.join(OUT_DIR, SLUG + '.zip')
    if os.path.exists(zip_path):
        os.remove(zip_path)
    subprocess.run(['zip', '-qr', SLUG + '.zip', SLUG], cwd=OUT_DIR, check=True)
    print('Built ' + zip_path + ' (v' + version + ')')


if __name__ == '__main__':
    main()
