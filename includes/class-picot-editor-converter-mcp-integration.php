<?php
/**
 * Picot MCP integration for Editor Converter.
 *
 * @package Picot_Editor_Converter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the picot_editor_converter MCP tool via Picot MCP.
 */
class Picot_Editor_Converter_Mcp_Integration {

	const FEATURE = 'editor_converter';
	const ABILITY = 'picot-editor-converter/convert';
	const TOOL    = 'picot_editor_converter';

	/**
	 * Hook into Picot MCP when available.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'boot' ), 20 );
	}

	/**
	 * Register filters after Picot MCP has loaded.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( ! class_exists( 'Picot_Mcp_Abilities' ) ) {
			return;
		}

		add_filter( 'picot_mcp_ability_names', array( __CLASS__, 'filter_ability_names' ) );
		add_filter( 'picot_mcp_tool_name_map', array( __CLASS__, 'filter_tool_name_map' ) );
		add_filter( 'picot_mcp_tool_feature_map', array( __CLASS__, 'filter_tool_feature_map' ) );
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_ability' ) );
	}

	/**
	 * @param string[] $names Ability names.
	 * @return string[]
	 */
	public static function filter_ability_names( $names ) {
		if ( ! is_array( $names ) ) {
			$names = array();
		}
		if ( self::is_feature_enabled() ) {
			$names[] = self::ABILITY;
		}
		return $names;
	}

	/**
	 * @param array<string, string> $map Ability => tool.
	 * @return array<string, string>
	 */
	public static function filter_tool_name_map( $map ) {
		if ( ! is_array( $map ) ) {
			$map = array();
		}
		$map[ self::ABILITY ] = self::TOOL;
		return $map;
	}

	/**
	 * @param array<string, string> $map Tool => feature.
	 * @return array<string, string>
	 */
	public static function filter_tool_feature_map( $map ) {
		if ( ! is_array( $map ) ) {
			$map = array();
		}
		$map[ self::TOOL ] = self::FEATURE;
		return $map;
	}

	/**
	 * @return bool
	 */
	private static function is_feature_enabled() {
		return class_exists( 'Picot_Mcp_Settings' )
			&& Picot_Mcp_Settings::instance()->is_feature_enabled( self::FEATURE );
	}

	/**
	 * @return void
	 */
	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			'picot-editor-converter',
			array(
				'label'       => __( 'Picot Editor Converter', 'picot-editor-converter' ),
				'description' => __( 'AI editor-format conversion and proofreading.', 'picot-editor-converter' ),
			)
		);
	}

	/**
	 * @return void
	 */
	public static function register_ability() {
		if ( ! function_exists( 'wp_register_ability' ) || ! self::is_feature_enabled() ) {
			return;
		}

		wp_register_ability(
			self::ABILITY,
			array(
				'label'               => __( 'Editor convert', 'picot-editor-converter' ),
				'description'         => __( 'Convert and proofread content for the current editor format. Optionally apply the result to a post or page.', 'picot-editor-converter' ),
				'category'            => 'picot-editor-converter',
				'input_schema'        => Picot_Mcp_Abilities::action_input_schema(
					array( 'convert' ),
					array(
						'post_id' => array(
							'type'        => 'integer',
							'description' => __( 'Post or page ID. Content is loaded from it when not provided.', 'picot-editor-converter' ),
						),
						'content' => array(
							'type'        => 'string',
							'description' => __( 'HTML content to convert (optional when post_id is set).', 'picot-editor-converter' ),
						),
						'additional_prompt' => array(
							'type'        => 'string',
							'description' => __( 'Optional individual conversion prompt.', 'picot-editor-converter' ),
						),
						'apply' => array(
							'type'        => 'boolean',
							'description' => __( 'When true, update the post content (requires post_id).', 'picot-editor-converter' ),
						),
					)
				),
				'output_schema'       => Picot_Mcp_Abilities::output_schema(),
				'execute_callback'    => array( __CLASS__, 'execute' ),
				'permission_callback' => array( __CLASS__, 'permission' ),
				'meta'                => array(
					'annotations' => array(
						'readonly' => false,
					),
				),
			)
		);
	}

	/**
	 * @param array $input Input.
	 * @return bool|WP_Error
	 */
	public static function permission( $input ) {
		$action = isset( $input['action'] ) ? sanitize_key( $input['action'] ) : '';
		$check  = Picot_Mcp_Permissions::assert( self::FEATURE, $action, is_array( $input ) ? $input : array() );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$post_id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
		if ( $post_id > 0 ) {
			$need = ! empty( $input['apply'] ) ? 'edit' : 'read';
			return Picot_Mcp_Permissions::assert_post_cap( $need, $post_id );
		}

		return true;
	}

	/**
	 * @param array $input Input.
	 * @return array
	 */
	public static function execute( $input ) {
		$action = sanitize_key( $input['action'] ?? '' );
		if ( 'convert' !== $action ) {
			return Picot_Mcp_Abilities::respond(
				self::FEATURE,
				$action,
				Picot_Mcp_Errors::make( 'invalid_parameter', __( 'Unsupported action.', 'picot-editor-converter' ) )
			);
		}

		$resolved = self::resolve_content( $input );
		if ( is_wp_error( $resolved ) ) {
			return Picot_Mcp_Abilities::respond( self::FEATURE, $action, $resolved );
		}

		$request = new WP_REST_Request( 'POST' );
		$request->set_body(
			wp_json_encode(
				array(
					'content'           => $resolved['content'],
					'additional_prompt' => isset( $input['additional_prompt'] ) ? (string) $input['additional_prompt'] : '',
				)
			)
		);
		$request->set_header( 'Content-Type', 'application/json' );

		$response = Picot_Editor_Converter_REST_Handlers::review_rewrite( $request );
		if ( is_wp_error( $response ) ) {
			return Picot_Mcp_Abilities::respond( self::FEATURE, $action, $response );
		}

		$payload = self::unwrap_rest_data( $response );
		$content = '';
		if ( is_array( $payload ) && isset( $payload['data']['content'] ) ) {
			$content = (string) $payload['data']['content'];
		}

		$result = array(
			'post_id' => $resolved['post_id'],
			'content' => $content,
			'applied' => false,
		);

		if ( ! empty( $input['apply'] ) && $resolved['post_id'] > 0 && '' !== $content ) {
			$cap = Picot_Mcp_Permissions::assert_post_cap( 'edit', $resolved['post_id'] );
			if ( is_wp_error( $cap ) ) {
				return Picot_Mcp_Abilities::respond( self::FEATURE, $action, $cap );
			}
			$updated = wp_update_post(
				wp_slash(
					array(
						'ID'           => $resolved['post_id'],
						'post_content' => $content,
					)
				),
				true
			);
			if ( is_wp_error( $updated ) ) {
				return Picot_Mcp_Abilities::respond( self::FEATURE, $action, $updated );
			}
			$result['applied'] = true;
		}

		return Picot_Mcp_Abilities::respond( self::FEATURE, $action, $result );
	}

	/**
	 * @param array $input Input.
	 * @return array{post_id:int,content:string}|WP_Error
	 */
	private static function resolve_content( array $input ) {
		$post_id = absint( $input['post_id'] ?? 0 );
		$content = isset( $input['content'] ) ? (string) $input['content'] : '';

		if ( $post_id > 0 && '' === trim( $content ) ) {
			$post = get_post( $post_id );
			if ( ! $post ) {
				return Picot_Mcp_Errors::make( 'resource_not_found', __( 'Content not found.', 'picot-editor-converter' ) );
			}
			$content = (string) $post->post_content;
		}

		if ( '' === trim( $content ) ) {
			return Picot_Mcp_Errors::make( 'invalid_parameter', __( 'There is no content to optimize.', 'picot-editor-converter' ) );
		}

		return array(
			'post_id' => $post_id,
			'content' => $content,
		);
	}

	/**
	 * @param mixed $response REST response.
	 * @return mixed
	 */
	private static function unwrap_rest_data( $response ) {
		if ( $response instanceof WP_REST_Response ) {
			return $response->get_data();
		}
		return $response;
	}
}
