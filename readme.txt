=== Picot Editor Bridge ===
Contributors: picot
Tags: ai, rewrite, claude, gemini, openai
Requires at least: 7.0
Tested up to: 7.0
Stable tag: 1.0.0
Requires PHP: 8.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Optimize posts and pages for the current editor with your selected AI provider and model.

== Description ==

Picot Editor Bridge uses the WordPress AI Client to optimize your WordPress posts and pages for the current editor. It improves structure, applies suitable blocks or markup, and corrects minor typographical errors. Connect Claude (Anthropic), Google Gemini, and/or OpenAI under **Settings → Connectors**, then select a model to use for optimization.

== Installation ==

1. Upload the `picot-editor-bridge` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the Plugins menu in WordPress.
3. Go to **Settings → Connectors** and connect Claude, Gemini, and/or OpenAI.
4. Go to **Settings → Picot Editor Bridge**, refresh the model list, and choose a model.

== Screenshots ==

1. Settings page showing connector status and optimization model selection.

== Changelog ==

= 1.0.0 =
* Initial release of Picot Editor Bridge.
* Supports Claude (Anthropic), Google Gemini, and OpenAI through WordPress AI Client connectors.
* Optimizes post and page content for the current Block Editor or Classic Editor format.
* Includes English and Japanese interfaces, common instructions, and per-editor additional instructions.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
