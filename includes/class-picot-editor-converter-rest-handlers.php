<?php
/**
 * REST handlers for Picot Editor Converter.
 *
 * @package Picot_Editor_Converter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API handlers.
 */
class Picot_Editor_Converter_REST_Handlers {

	/**
	 * Optimize article content for the current editor.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function review_rewrite( $request ) {
		$body   = $request->get_body();
		$params = $request->get_json_params();
		if ( ! is_array( $params ) && $body ) {
			$params = json_decode( $body, true );
		}
		$params            = is_array( $params ) ? $params : array();
		$content           = isset( $params['content'] ) ? $params['content'] : $request->get_param( 'content' );
		$individual_prompt = isset( $params['additional_prompt'] ) ? $params['additional_prompt'] : $request->get_param( 'additional_prompt' );
		if ( null !== $content && ! is_string( $content ) ) {
			$content = (string) $content;
		}

		if ( ! Picot_Editor_Converter_Ai_Client_Helper::is_ready() ) {
			return new WP_Error(
				'ai_unavailable',
				Picot_Editor_Converter_Ai_Client_Helper::readiness_error_message(),
				array( 'status' => 400 )
			);
		}

		if ( ! Picot_Editor_Converter_Ai_Client_Helper::is_any_provider_configured() ) {
			return new WP_Error(
				'provider_not_configured',
				__( 'No AI provider is connected. Open Settings → Connectors and connect Claude, Gemini, or OpenAI.', 'picot-editor-converter' ),
				array( 'status' => 400 )
			);
		}

		$provider = Picot_Editor_Converter_Ai_Client_Helper::get_selected_provider();
		if ( '' === $provider || ! Picot_Editor_Converter_Ai_Client_Helper::is_provider_configured( $provider ) ) {
			return new WP_Error(
				'provider_not_configured',
				__( 'The selected AI provider is not connected. Open Settings → Connectors and connect Claude, Gemini, or OpenAI.', 'picot-editor-converter' ),
				array( 'status' => 400 )
			);
		}

		$model_id = Picot_Editor_Converter_Ai_Client_Helper::model_spec_for_provider(
			get_option(
				'picot_editor_converter_model',
				Picot_Editor_Converter_Ai_Client_Helper::get_default_model_spec()
			),
			$provider
		);

		if ( '' === $model_id ) {
			return new WP_Error(
				'missing_model',
				__( 'Text model is not set. Choose one on the settings screen.', 'picot-editor-converter' ),
				array( 'status' => 400 )
			);
		}

		if ( null === $content || '' === $content || ( is_string( $content ) && '' === trim( $content ) ) ) {
			return new WP_Error( 'missing_content', __( 'There is no content to optimize.', 'picot-editor-converter' ), array( 'status' => 400 ) );
		}

		$common_prompt     = self::sanitize_additional_prompt( get_option( 'picot_editor_converter_common_prompt', '' ) );
		$individual_prompt = self::sanitize_additional_prompt( $individual_prompt );
		$prompt_parts      = array();
		if ( '' !== $common_prompt ) {
			$prompt_parts[] = "Common prompt:\n" . $common_prompt;
		}
		if ( '' !== $individual_prompt ) {
			$prompt_parts[] = "Individual prompt:\n" . $individual_prompt;
		}

		$result = Picot_Editor_Converter_Client::review_rewrite_with_html( $content, $model_id, implode( "\n\n", $prompt_parts ) );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			if ( ! is_array( $data ) ) {
				$data = array();
			}
			if ( empty( $data['status'] ) ) {
				$data['status'] = 500;
			}
			return new WP_Error(
				$result->get_error_code(),
				Picot_Editor_Converter_Ai_Client_Helper::localize_api_error_message( $result->get_error_message() ),
				$data
			);
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => array( 'content' => $result['content'] ),
			)
		);
	}

	/**
	 * @param mixed $prompt Raw additional prompt.
	 * @return string
	 */
	private static function sanitize_additional_prompt( $prompt ) {
		$prompt = sanitize_textarea_field( (string) $prompt );
		return function_exists( 'mb_substr' ) ? mb_substr( $prompt, 0, 4000 ) : substr( $prompt, 0, 4000 );
	}

	/**
	 * Fetch text models from configured connectors.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function fetch_models( $request ) {
		unset( $request );

		if ( ! Picot_Editor_Converter_Ai_Client_Helper::is_ready() ) {
			return new WP_Error(
				'ai_unavailable',
				Picot_Editor_Converter_Ai_Client_Helper::readiness_error_message(),
				array( 'status' => 400 )
			);
		}

		if ( ! Picot_Editor_Converter_Ai_Client_Helper::is_any_provider_configured() ) {
			return new WP_Error(
				'provider_not_configured',
				__( 'No AI provider is connected. Open Settings → Connectors and connect Claude, Gemini, or OpenAI.', 'picot-editor-converter' ),
				array( 'status' => 400 )
			);
		}

		try {
			$manager = new Picot_Editor_Converter_Model_Manager();
			$items   = $manager->list_models();
		} catch ( Throwable $e ) {
			return new WP_Error(
				'api_error',
				Picot_Editor_Converter_Ai_Client_Helper::localize_api_error_message( $e->getMessage() ),
				array( 'status' => 500 )
			);
		}

		$models = Picot_Editor_Converter_Model_Manager::to_option_map( $items );
		if ( array() === $models ) {
			return new WP_Error(
				'no_models',
				__( 'No text models were found. Check the Claude, Gemini, or OpenAI connector connection.', 'picot-editor-converter' ),
				array( 'status' => 400 )
			);
		}

		update_option( 'picot_editor_converter_available_models', $models );

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $models,
			)
		);
	}

	/**
	 * Save rewritten HTML pending classic→block conversion.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_pending_block_rewrite( $request ) {
		$params = $request->get_json_params();
		if ( empty( $params ) && $request->get_body() ) {
			$params = json_decode( $request->get_body(), true );
		}
		$params  = is_array( $params ) ? $params : array();
		$post_id = (int) $request->get_param( 'post_id' );
		if ( ! $post_id && isset( $params['post_id'] ) ) {
			$post_id = (int) $params['post_id'];
		}
		$content = isset( $params['content'] ) ? $params['content'] : $request->get_param( 'content' );

		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'You do not have permission to do this.', 'picot-editor-converter' ), array( 'status' => 403 ) );
		}
		if ( ! is_string( $content ) || '' === trim( $content ) ) {
			return new WP_Error( 'missing_content', __( 'There is no content to optimize.', 'picot-editor-converter' ), array( 'status' => 400 ) );
		}

		$content = wp_kses_post( $content );
		if ( '' === trim( $content ) ) {
			return new WP_Error( 'missing_content', __( 'There is no content to optimize.', 'picot-editor-converter' ), array( 'status' => 400 ) );
		}

		update_post_meta( $post_id, '_pec_pending_block_rewrite', $content );
		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * Get and clear pending rewritten HTML for the block editor.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_pending_block_rewrite( $request ) {
		$post_id = (int) $request->get_param( 'post_id' );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'You do not have permission to do this.', 'picot-editor-converter' ), array( 'status' => 403 ) );
		}

		$content = Picot_Editor_Converter_Legacy_Migration::get_pending_block_rewrite( $post_id );
		delete_post_meta( $post_id, '_pec_pending_block_rewrite' );
		delete_post_meta( $post_id, '_peb_pending_block_rewrite' );
		delete_post_meta( $post_id, '_pwsar_pending_block_rewrite' );
		delete_post_meta( $post_id, '_wsar_pending_block_rewrite' );

		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => array( 'content' => $content ? $content : '' ),
			)
		);
	}
}
