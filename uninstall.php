<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'picot_editor_bridge_api_key' );
delete_option( 'picot_editor_bridge_provider' );
delete_option( 'picot_editor_bridge_model' );
delete_option( 'picot_editor_bridge_available_models' );
delete_option( 'peb_legacy_migrated' );
delete_option( 'pwsar_legacy_migrated' );
delete_option( 'picot_web_standards_ai_rewrite_api_key' );
delete_option( 'picot_web_standards_ai_rewrite_provider' );
delete_option( 'picot_web_standards_ai_rewrite_model' );
delete_option( 'picot_web_standards_ai_rewrite_available_models' );
delete_option( 'web_standards_ai_rewrite_api_key' );
delete_option( 'web_standards_ai_rewrite_provider' );
delete_option( 'web_standards_ai_rewrite_model' );
delete_option( 'web_standards_ai_rewrite_available_models' );
