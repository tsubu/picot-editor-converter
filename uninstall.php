<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$picot_editor_converter_option_keys = array(
	'picot_editor_converter_api_key',
	'picot_editor_converter_provider',
	'picot_editor_converter_model',
	'picot_editor_converter_available_models',
	'picot_editor_converter_common_prompt',
	'pec_legacy_migrated',
	'peb_legacy_migrated',
	'pwsar_legacy_migrated',
	'picot_editor_bridge_api_key',
	'picot_editor_bridge_provider',
	'picot_editor_bridge_model',
	'picot_editor_bridge_available_models',
	'picot_editor_bridge_common_prompt',
	'picot_web_standards_ai_rewrite_api_key',
	'picot_web_standards_ai_rewrite_provider',
	'picot_web_standards_ai_rewrite_model',
	'picot_web_standards_ai_rewrite_available_models',
	'web_standards_ai_rewrite_api_key',
	'web_standards_ai_rewrite_provider',
	'web_standards_ai_rewrite_model',
	'web_standards_ai_rewrite_available_models',
);

foreach ( $picot_editor_converter_option_keys as $picot_editor_converter_option_key ) {
	delete_option( $picot_editor_converter_option_key );
}
