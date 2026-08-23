<?php
/**
 * Model Manager — list text models from Claude / Gemini / OpenAI connectors.
 *
 * @package Picot_Editor_Converter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Providers\Models\DTO\ModelRequirements;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;

/**
 * Discovers text-generation models from configured AI connectors.
 */
class Picot_Editor_Converter_Model_Manager {

	/**
	 * List text-generation models from all configured supported providers.
	 *
	 * @return array<int, array{id: string, name: string, provider: string}>
	 * @throws Exception When discovery fails for every configured provider.
	 */
	public function list_models() {
		if (
			! Picot_Editor_Converter_Ai_Client_Helper::is_available()
			|| ! class_exists( AiClient::class )
		) {
			return array();
		}

		$configured = Picot_Editor_Converter_Ai_Client_Helper::get_configured_providers();
		if ( array() === $configured ) {
			return array();
		}

		$registry     = AiClient::defaultRegistry();
		$requirements = new ModelRequirements( array( CapabilityEnum::textGeneration() ), array() );
		$models       = array();
		$errors       = array();

		foreach ( $configured as $provider ) {
			try {
				$model_metadata_list = $registry->findProviderModelsMetadataForSupport(
					$provider,
					$requirements
				);
			} catch ( Throwable $e ) {
				$errors[] = $provider . ': ' . $e->getMessage();
				continue;
			}

			foreach ( $model_metadata_list as $model_meta ) {
				$model_id  = $model_meta->getId();
				$name      = $model_meta->getName();
				$check_str = $model_id . ' ' . $name;
				$is_image  = (bool) preg_match( '/(imagen|banana|nano-|image-preview|gpt-image|dall-e|flux)/i', $check_str );
				if ( $is_image ) {
					continue;
				}

				$spec     = Picot_Editor_Converter_Ai_Client_Helper::format_model_spec( $provider, $model_id );
				$models[] = array(
					'id'       => $spec,
					'name'     => $name . ' (' . $provider . '/' . $model_id . ')',
					'provider' => $provider,
				);
			}
		}

		if ( array() === $models && array() !== $errors ) {
			$message = Picot_Editor_Converter_Ai_Client_Helper::localize_api_error_message( implode( '; ', $errors ) );
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This message is returned to the REST handler, not rendered here.
			throw new Exception( $message );
		}

		return $models;
	}

	/**
	 * Convert list_models() rows to id => label map for options storage.
	 *
	 * @param array<int, array{id: string, name: string, provider: string}> $items Model rows.
	 * @return array<string, string>
	 */
	public static function to_option_map( array $items ) {
		$map = array();
		foreach ( $items as $item ) {
			if ( empty( $item['id'] ) || empty( $item['name'] ) ) {
				continue;
			}
			$map[ (string) $item['id'] ] = (string) $item['name'];
		}
		return $map;
	}

	/**
	 * Read stored model list option (id => label). Clears legacy Gemini API arrays.
	 *
	 * @return array<string, string>
	 */
	public static function get_stored_models() {
		$models = get_option( 'picot_editor_converter_available_models', array() );
		if ( ! is_array( $models ) || array() === $models ) {
			return array();
		}

		$first = reset( $models );
		// Legacy Google Models API shape: list of arrays with "name" / "displayName".
		if ( is_array( $first ) ) {
			delete_option( 'picot_editor_converter_available_models' );
			return array();
		}

		$normalized = array();
		foreach ( $models as $id => $label ) {
			if ( ! is_string( $id ) || ! is_string( $label ) || '' === $label ) {
				continue;
			}
			$normalized[ $id ] = $label;
		}

		return $normalized;
	}

	/**
	 * Filter stored models to one provider.
	 *
	 * @param array<string, string> $models   Full id => label map.
	 * @param string                $provider Provider slug.
	 * @return array<string, string>
	 */
	public static function filter_models_by_provider( array $models, $provider ) {
		$provider = Picot_Editor_Converter_Ai_Client_Helper::sanitize_provider( $provider );
		if ( '' === $provider || array() === $models ) {
			return array();
		}

		$prefix   = $provider . '/';
		$filtered = array();
		foreach ( $models as $id => $label ) {
			if ( 0 === strpos( (string) $id, $prefix ) ) {
				$filtered[ $id ] = $label;
			}
		}

		return $filtered;
	}
}
