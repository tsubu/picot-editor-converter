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

= 1.3.2 =
* Applied WordPress.org submission guardrails for REST permissions, identifiers, coding standards, and release packaging.

= 1.3.1 =
* Added English source strings and a complete Japanese translation for the settings and editor interfaces.

= 1.3.0 =
* Renamed the plugin to Picot Editor Bridge (`picot-editor-bridge`).
* Migrated saved settings automatically from previous slugs.

= 1.2.0 =
* Renamed plugin slug to `picot-web-standards-ai-rewrite` and display name to Picot Web Standards AI Rewrite.
* Migrated saved settings automatically from the legacy slug.

= 1.1.0 =
* Migrated from direct Gemini API keys to WordPress AI Client connectors.
* Added support for Claude (Anthropic), Google Gemini, and OpenAI in one model list.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.3.0 =
Deactivate the old `picot-web-standards-ai-rewrite` folder if present, then activate this plugin. Saved model settings are migrated automatically.

= 1.2.0 =
Deactivate the old `web-standards-ai-rewrite` folder if present, then activate this plugin. Saved model settings are migrated automatically.

= 1.1.0 =
API keys are no longer stored in this plugin. Connect providers under Settings → Connectors, then refresh the model list.
