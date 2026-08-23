<?php
/**
 * Legacy slug migration helpers.
 *
 * @package Picot_Editor_Converter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Migrate data from previous slugs to picot-editor-converter.
 */
class Picot_Editor_Converter_Legacy_Migration {

	/**
	 * Option suffixes shared across slugs.
	 *
	 * @return array<int, string>
	 */
	private static function option_suffixes() {
		return array( 'api_key', 'provider', 'model', 'available_models', 'common_prompt' );
	}

	/**
	 * @return void
	 */
	public static function maybe_migrate() {
		if ( get_option( 'pec_legacy_migrated', false ) ) {
			return;
		}

		$legacy_prefixes = array(
			'picot_editor_bridge_',
			'picot_web_standards_ai_rewrite_',
			'web_standards_ai_rewrite_',
		);

		foreach ( self::option_suffixes() as $suffix ) {
			$new_key   = 'picot_editor_converter_' . $suffix;
			$new_value = get_option( $new_key, null );

			foreach ( $legacy_prefixes as $prefix ) {
				$legacy_key   = $prefix . $suffix;
				$legacy_value = get_option( $legacy_key, null );
				if ( null === $legacy_value || false === $legacy_value ) {
					delete_option( $legacy_key );
					continue;
				}

				if ( null === $new_value || false === $new_value ) {
					update_option( $new_key, $legacy_value );
					$new_value = $legacy_value;
				}

				delete_option( $legacy_key );
			}
		}

		delete_option( 'peb_legacy_migrated' );
		delete_option( 'pwsar_legacy_migrated' );
		update_option( 'pec_legacy_migrated', '1', false );
	}

	/**
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_pending_block_rewrite( $post_id ) {
		$keys = array(
			'_pec_pending_block_rewrite',
			'_peb_pending_block_rewrite',
			'_pwsar_pending_block_rewrite',
			'_wsar_pending_block_rewrite',
		);

		$content = '';
		foreach ( $keys as $key ) {
			$value = get_post_meta( $post_id, $key, true );
			if ( '' === $content && is_string( $value ) && '' !== $value ) {
				$content = $value;
			}
			delete_post_meta( $post_id, $key );
		}

		if ( '' !== $content ) {
			update_post_meta( $post_id, '_pec_pending_block_rewrite', $content );
		}

		return $content;
	}
}
