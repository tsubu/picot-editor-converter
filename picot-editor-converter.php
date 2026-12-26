<?php
// phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- WordPress requires the main plugin file to remain picot-editor-converter.php.

/**
 * Plugin Name: Picot Editor Converter
 * Plugin URI: https://github.com/tsubu/picot-editor-converter
 * Description: Reviews posts and pages and adapts them to the current editor format, applying AI-powered blocks, markup, structure optimization, and fine-grained proofreading.
 * Version: 1.0.3
 * Author: PICOT
 * Author URI: https://picot.tokyo/aio/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: picot-editor-converter
 * Domain Path: /languages
 * Requires at least: 7.0
 * Requires PHP: 8.0
 * Tested up to: 7.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PICOT_EDITOR_CONVERTER_VERSION', '1.0.3' );
define( 'PICOT_EDITOR_CONVERTER_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PICOT_EDITOR_CONVERTER_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'PICOT_EDITOR_CONVERTER_API_TIMEOUT', 90 );

require_once PICOT_EDITOR_CONVERTER_PLUGIN_PATH . 'includes/class-picot-editor-converter-ai-client-helper.php';
require_once PICOT_EDITOR_CONVERTER_PLUGIN_PATH . 'includes/class-picot-editor-converter-model-manager.php';
require_once PICOT_EDITOR_CONVERTER_PLUGIN_PATH . 'includes/class-picot-editor-converter-client.php';
require_once PICOT_EDITOR_CONVERTER_PLUGIN_PATH . 'includes/class-picot-editor-converter-admin-views.php';
require_once PICOT_EDITOR_CONVERTER_PLUGIN_PATH . 'includes/class-picot-editor-converter-rest-handlers.php';
require_once PICOT_EDITOR_CONVERTER_PLUGIN_PATH . 'includes/class-picot-editor-converter-legacy-migration.php';
require_once PICOT_EDITOR_CONVERTER_PLUGIN_PATH . 'includes/class-picot-editor-converter-mcp-integration.php';

add_action( 'plugins_loaded', array( 'Picot_Editor_Converter_Legacy_Migration', 'maybe_migrate' ), 5 );

/**
 * Main plugin bootstrap.
 */
class Picot_Editor_Converter {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'admin_init' ) );
		add_action( 'admin_notices', array( $this, 'maybe_show_ai_plugin_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'add_settings_link' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );

		Picot_Editor_Converter_Mcp_Integration::init();
	}

	/**
	 * Prompt to install/activate the official AI plugin on relevant screens.
	 *
	 * @return void
	 */
	public function maybe_show_ai_plugin_notice() {
		if ( ! current_user_can( 'activate_plugins' ) || Picot_Editor_Converter_Ai_Client_Helper::is_ai_plugin_active() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}

		$is_settings = ( 'settings_page_picot-editor-converter' === $screen->id );
		$is_editor   = in_array( $screen->base, array( 'post', 'post-new' ), true );
		if ( ! $is_settings && ! $is_editor ) {
			return;
		}

		// Settings page already shows an inline status row.
		if ( $is_settings ) {
			return;
		}

		// Prompt for the AI plugin after connectors are connected.
		if ( ! Picot_Editor_Converter_Ai_Client_Helper::is_any_provider_configured() ) {
			return;
		}

		Picot_Editor_Converter_Ai_Client_Helper::print_ai_plugin_requirement_notice();
	}

	/**
	 * Settings save and option registration.
	 */
	public function admin_init() {
		if ( isset( $_POST['picot_editor_converter_manual_save'] ) && sanitize_text_field( wp_unslash( $_POST['picot_editor_converter_manual_save'] ) ) === '1' ) {
			if ( ! isset( $_POST['picot_editor_converter_save_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['picot_editor_converter_save_nonce'] ) ), 'picot_editor_converter_save_settings' ) ) {
				wp_die( esc_html__( 'Security check failed.', 'picot-editor-converter' ) );
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to do this.', 'picot-editor-converter' ) );
			}

			$provider = '';
			if ( isset( $_POST['picot_editor_converter_provider'] ) ) {
				$provider = Picot_Editor_Converter_Ai_Client_Helper::sanitize_provider(
					sanitize_text_field( wp_unslash( $_POST['picot_editor_converter_provider'] ) )
				);
				if ( '' !== $provider ) {
					update_option( 'picot_editor_converter_provider', $provider );
				}
			} else {
				$provider = Picot_Editor_Converter_Ai_Client_Helper::get_selected_provider();
			}

			if ( isset( $_POST['picot_editor_converter_model'] ) ) {
				$model = Picot_Editor_Converter_Ai_Client_Helper::normalize_model_spec(
					sanitize_text_field( wp_unslash( $_POST['picot_editor_converter_model'] ) )
				);
				if ( '' !== $provider ) {
					$model = Picot_Editor_Converter_Ai_Client_Helper::model_spec_for_provider( $model, $provider );
				}
				if ( '' !== $model ) {
					update_option( 'picot_editor_converter_model', $model );
					list($model_provider, ) = Picot_Editor_Converter_Ai_Client_Helper::parse_model_spec( $model );
					if ( '' !== $model_provider ) {
						update_option( 'picot_editor_converter_provider', $model_provider );
					}
				}
			}

			if ( isset( $_POST['picot_editor_converter_common_prompt'] ) ) {
				$common_prompt = sanitize_textarea_field( wp_unslash( $_POST['picot_editor_converter_common_prompt'] ) );
				$common_prompt = function_exists( 'mb_substr' ) ? mb_substr( $common_prompt, 0, 4000 ) : substr( $common_prompt, 0, 4000 );
				update_option( 'picot_editor_converter_common_prompt', $common_prompt );
			}

			// Drop legacy API key if still present.
			delete_option( 'picot_editor_converter_api_key' );

			$redirect_url = add_query_arg( 'settings-updated', 'true', admin_url( 'options-general.php?page=picot-editor-converter' ) );
			wp_safe_redirect( $redirect_url );
			exit;
		}

		register_setting(
			'picot_editor_converter_settings_group',
			'picot_editor_converter_provider',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Picot_Editor_Converter_Ai_Client_Helper', 'sanitize_provider' ),
			)
		);
		register_setting(
			'picot_editor_converter_settings_group',
			'picot_editor_converter_model',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Picot_Editor_Converter_Ai_Client_Helper', 'normalize_model_spec' ),
			)
		);
		register_setting(
			'picot_editor_converter_settings_group',
			'picot_editor_converter_common_prompt',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
			)
		);
	}

	/**
	 * @param array $links Plugin action links.
	 * @return array
	 */
	public function add_settings_link( $links ) {
		$settings_link = '<a href="' . esc_url( admin_url( 'options-general.php?page=picot-editor-converter' ) ) . '">' . esc_html__( 'Settings', 'picot-editor-converter' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Register settings page.
	 */
	public function add_admin_menu() {
		add_options_page(
			__( 'Picot Editor Converter', 'picot-editor-converter' ),
			__( 'Picot Editor Converter', 'picot-editor-converter' ),
			'manage_options',
			'picot-editor-converter',
			array( 'Picot_Editor_Converter_Admin_Views', 'admin_page' )
		);
	}

	/**
	 * Classic editor meta box.
	 */
	public function add_meta_box() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'post', 'page' ), true ) ) {
			return;
		}
		if ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			return;
		}
		add_meta_box(
			'picot_editor_converter_meta_box',
			__( 'Picot Editor Converter', 'picot-editor-converter' ),
			array( 'Picot_Editor_Converter_Admin_Views', 'render_meta_box' ),
			array( 'post', 'page' ),
			'side',
			'default'
		);
	}

	/**
	 * Register REST routes.
	 */
	public function register_rest_routes() {
		$ns = 'picot-editor-converter/v1';
		register_rest_route(
			$ns,
			'/review-rewrite',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Picot_Editor_Converter_REST_Handlers', 'review_rewrite' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' );
				},
				'args'                => array(
					'content'           => array(
						'description' => __( 'Article content', 'picot-editor-converter' ),
						'type'        => 'string',
						'required'    => false,
					),
					'additional_prompt' => array(
						'description' => __( 'Individual prompt for this conversion only', 'picot-editor-converter' ),
						'type'        => 'string',
						'required'    => false,
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/models',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Picot_Editor_Converter_REST_Handlers', 'fetch_models' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
		register_rest_route(
			$ns,
			'/save-pending-block-rewrite',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Picot_Editor_Converter_REST_Handlers', 'save_pending_block_rewrite' ),
				'permission_callback' => function ( $request ) {
					$post_id = (int) $request->get_param( 'post_id' );
					return $post_id > 0 && current_user_can( 'edit_post', $post_id );
				},
				'args'                => array(
					'post_id' => array(
						'required' => true,
						'type'     => 'integer',
					),
					'content' => array(
						'required' => true,
						'type'     => 'string',
					),
				),
			)
		);

		register_rest_route(
			$ns,
			'/get-pending-block-rewrite',
			array(
				'methods'             => 'GET',
				'callback'            => array( 'Picot_Editor_Converter_REST_Handlers', 'get_pending_block_rewrite' ),
				'permission_callback' => function ( $request ) {
					$post_id = (int) $request->get_param( 'post_id' );
					return $post_id > 0 && current_user_can( 'edit_post', $post_id );
				},
				'args'                => array(
					'post_id' => array(
						'required' => true,
						'type'     => 'integer',
					),
				),
			)
		);
	}

	/**
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_scripts( $hook ) {
		if ( 'settings_page_picot-editor-converter' === $hook ) {
			wp_enqueue_script(
				'picot-editor-converter-settings',
				PICOT_EDITOR_CONVERTER_PLUGIN_URL . 'assets/settings-page.js',
				array( 'jquery' ),
				PICOT_EDITOR_CONVERTER_VERSION,
				true
			);
			wp_localize_script(
				'picot-editor-converter-settings',
				'picotEditorConverterSettings',
				array(
					'models'        => Picot_Editor_Converter_Model_Manager::get_stored_models(),
					'restUrlModels' => rest_url( 'picot-editor-converter/v1/models' ),
					'restNonce'     => wp_create_nonce( 'wp_rest' ),
					'strings'       => array(
						/* translators: %s: Recommended model name. */
						'recommendedTpl' => __( 'Recommended model: %s', 'picot-editor-converter' ),
						'noModels'       => __( 'No models available. Refresh the model list.', 'picot-editor-converter' ),
						'fetching'       => __( 'Fetching...', 'picot-editor-converter' ),
						'done'           => __( 'Done', 'picot-editor-converter' ),
						'error'          => __( 'Error', 'picot-editor-converter' ),
					),
				)
			);
			return;
		}

		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		$screen          = get_current_screen();
		$is_block_editor = $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor();

		wp_enqueue_script(
			'picot-editor-converter-overlay',
			PICOT_EDITOR_CONVERTER_PLUGIN_URL . 'assets/loading-overlay.js',
			array(),
			PICOT_EDITOR_CONVERTER_VERSION,
			true
		);
		wp_enqueue_style(
			'picot-editor-converter-overlay',
			PICOT_EDITOR_CONVERTER_PLUGIN_URL . 'assets/loading-overlay.css',
			array(),
			PICOT_EDITOR_CONVERTER_VERSION
		);

		wp_enqueue_script(
			'picot-editor-converter-block',
			PICOT_EDITOR_CONVERTER_PLUGIN_URL . 'assets/block-editor.js',
			array( 'picot-editor-converter-overlay', 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-blocks', 'wp-data' ),
			PICOT_EDITOR_CONVERTER_VERSION,
			true
		);
		wp_localize_script( 'picot-editor-converter-block', 'picotEditorConverter', $this->get_script_strings() );

		if ( ! $is_block_editor ) {
			wp_enqueue_script(
				'picot-editor-converter',
				PICOT_EDITOR_CONVERTER_PLUGIN_URL . 'assets/classic-editor.js',
				array( 'jquery', 'picot-editor-converter-overlay' ),
				PICOT_EDITOR_CONVERTER_VERSION,
				true
			);
			wp_localize_script( 'picot-editor-converter', 'picotEditorConverter', $this->get_script_strings() );
		}
	}

	/**
	 * @return array
	 */
	private function get_script_strings() {
		return array(
			'rest_url_review_rewrite'            => rest_url( 'picot-editor-converter/v1/review-rewrite' ),
			'rest_url_get_pending_block_rewrite' => rest_url( 'picot-editor-converter/v1/get-pending-block-rewrite' ),
			'rest_nonce'                         => wp_create_nonce( 'wp_rest' ),
			'strings'                            => array(
				'sidebar_title'                   => __( 'Picot Editor Converter', 'picot-editor-converter' ),
				'sidebar_description'             => __( 'Optimizes the editor content with AI for the current editor. It also optimizes the structure and corrects minor typographical errors.', 'picot-editor-converter' ),
				'individual_prompt_label'         => __( 'Individual prompt', 'picot-editor-converter' ),
				'individual_prompt_help'          => __( 'Used only for this conversion. It is not saved.', 'picot-editor-converter' ),
				'individual_prompt_placeholder'   => __( 'Optional instructions for this conversion only', 'picot-editor-converter' ),
				'block_convert_btn'               => __( 'Convert for Block Editor', 'picot-editor-converter' ),
				'classic_convert_btn'             => __( 'Convert for Classic Editor', 'picot-editor-converter' ),
				'processing'                      => __( 'Optimizing content…', 'picot-editor-converter' ),
				'overlay_submessage'              => __( 'Please wait while AI processes your content.', 'picot-editor-converter' ),
				'success'                         => __( 'Optimization complete.', 'picot-editor-converter' ),
				'error'                           => __( 'An error occurred.', 'picot-editor-converter' ),
				'no_content'                      => __( 'There is no content to optimize.', 'picot-editor-converter' ),
				'confirm_optimization'            => __( 'The current content will be optimized for the Classic Editor with AI. Its structure and markup may be adjusted. Do you want to replace the current content?', 'picot-editor-converter' ),
				'block_confirm_optimization'      => __( 'The current content will be optimized for the Block Editor with AI. Its structure and markup may be adjusted and converted into appropriate blocks. Do you want to replace the current content?', 'picot-editor-converter' ),
				'error_permission'                => __( 'You do not have permission to do this.', 'picot-editor-converter' ),
				'error_bad_request'               => __( 'The request is invalid.', 'picot-editor-converter' ),
				'to_block_btn'                    => __( 'Convert for Block Editor', 'picot-editor-converter' ),
				'to_block_confirm'                => __( 'The current content will be optimized with AI and opened in the Block Editor. Do you want to continue?', 'picot-editor-converter' ),
				'to_block_processing'             => __( 'Optimizing content… The Block Editor will open when it is complete.', 'picot-editor-converter' ),
				'classic_to_blocks_btn'           => __( 'Convert Classic content for Block Editor', 'picot-editor-converter' ),
				'classic_to_blocks_confirm'       => __( 'The current Classic Editor content will be optimized with AI and converted into appropriate blocks, such as paragraphs, headings, and lists. Do you want to replace the current content?', 'picot-editor-converter' ),
			),
		);
	}
}

new Picot_Editor_Converter();
