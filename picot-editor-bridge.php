<?php
// phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- WordPress requires the main plugin file to remain picot-editor-bridge.php.

/**
 * Plugin Name: Picot Editor Bridge
 * Description: Reviews posts and pages and adapts them to the current editor format, applying AI-powered blocks, markup, structure optimization, and fine-grained proofreading.
 * Version: 1.0.0
 * Author: PICOT
 * Author URI: https://picot.tokyo/aio/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: picot-editor-bridge
 * Domain Path: /languages
 * Requires at least: 7.0
 * Requires PHP: 8.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PICOT_EDITOR_BRIDGE_VERSION', '1.0.0' );
define( 'PICOT_EDITOR_BRIDGE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PICOT_EDITOR_BRIDGE_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'PICOT_EDITOR_BRIDGE_API_TIMEOUT', 90 );

require_once PICOT_EDITOR_BRIDGE_PLUGIN_PATH . 'includes/class-picot-editor-bridge-ai-client-helper.php';
require_once PICOT_EDITOR_BRIDGE_PLUGIN_PATH . 'includes/class-picot-editor-bridge-model-manager.php';
require_once PICOT_EDITOR_BRIDGE_PLUGIN_PATH . 'includes/class-picot-editor-bridge-client.php';
require_once PICOT_EDITOR_BRIDGE_PLUGIN_PATH . 'includes/class-picot-editor-bridge-admin-views.php';
require_once PICOT_EDITOR_BRIDGE_PLUGIN_PATH . 'includes/class-picot-editor-bridge-rest-handlers.php';
require_once PICOT_EDITOR_BRIDGE_PLUGIN_PATH . 'includes/class-picot-editor-bridge-legacy-migration.php';

add_action( 'plugins_loaded', array( 'Picot_Editor_Bridge_Legacy_Migration', 'maybe_migrate' ), 5 );

/**
 * Main plugin bootstrap.
 */
class Picot_Editor_Bridge {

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
	}

	/**
	 * Prompt to install/activate the official AI plugin on relevant screens.
	 *
	 * @return void
	 */
	public function maybe_show_ai_plugin_notice() {
		if ( ! current_user_can( 'activate_plugins' ) || Picot_Editor_Bridge_Ai_Client_Helper::is_ai_plugin_active() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}

		$is_settings = ( 'settings_page_picot-editor-bridge' === $screen->id );
		$is_editor   = in_array( $screen->base, array( 'post', 'post-new' ), true );
		if ( ! $is_settings && ! $is_editor ) {
			return;
		}

		// Settings page already shows an inline status row.
		if ( $is_settings ) {
			return;
		}

		// Prompt for the AI plugin after connectors are connected.
		if ( ! Picot_Editor_Bridge_Ai_Client_Helper::is_any_provider_configured() ) {
			return;
		}

		Picot_Editor_Bridge_Ai_Client_Helper::print_ai_plugin_requirement_notice();
	}

	/**
	 * Settings save and option registration.
	 */
	public function admin_init() {
		if ( isset( $_POST['picot_editor_bridge_manual_save'] ) && sanitize_text_field( wp_unslash( $_POST['picot_editor_bridge_manual_save'] ) ) === '1' ) {
			if ( ! isset( $_POST['picot_editor_bridge_save_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['picot_editor_bridge_save_nonce'] ) ), 'picot_editor_bridge_save_settings' ) ) {
				wp_die( esc_html__( 'Security check failed.', 'picot-editor-bridge' ) );
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to do this.', 'picot-editor-bridge' ) );
			}

			$provider = '';
			if ( isset( $_POST['picot_editor_bridge_provider'] ) ) {
				$provider = Picot_Editor_Bridge_Ai_Client_Helper::sanitize_provider(
					sanitize_text_field( wp_unslash( $_POST['picot_editor_bridge_provider'] ) )
				);
				if ( '' !== $provider ) {
					update_option( 'picot_editor_bridge_provider', $provider );
				}
			} else {
				$provider = Picot_Editor_Bridge_Ai_Client_Helper::get_selected_provider();
			}

			if ( isset( $_POST['picot_editor_bridge_model'] ) ) {
				$model = Picot_Editor_Bridge_Ai_Client_Helper::normalize_model_spec(
					sanitize_text_field( wp_unslash( $_POST['picot_editor_bridge_model'] ) )
				);
				if ( '' !== $provider ) {
					$model = Picot_Editor_Bridge_Ai_Client_Helper::model_spec_for_provider( $model, $provider );
				}
				if ( '' !== $model ) {
					update_option( 'picot_editor_bridge_model', $model );
					list($model_provider, ) = Picot_Editor_Bridge_Ai_Client_Helper::parse_model_spec( $model );
					if ( '' !== $model_provider ) {
						update_option( 'picot_editor_bridge_provider', $model_provider );
					}
				}
			}

			if ( isset( $_POST['picot_editor_bridge_common_prompt'] ) ) {
				update_option(
					'picot_editor_bridge_common_prompt',
					sanitize_textarea_field( wp_unslash( $_POST['picot_editor_bridge_common_prompt'] ) )
				);
			}

			// Drop legacy API key if still present.
			delete_option( 'picot_editor_bridge_api_key' );

			$redirect_url = add_query_arg( 'settings-updated', 'true', admin_url( 'options-general.php?page=picot-editor-bridge' ) );
			wp_safe_redirect( $redirect_url );
			exit;
		}

		register_setting(
			'picot_editor_bridge_settings_group',
			'picot_editor_bridge_provider',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Picot_Editor_Bridge_Ai_Client_Helper', 'sanitize_provider' ),
			)
		);
		register_setting(
			'picot_editor_bridge_settings_group',
			'picot_editor_bridge_model',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'Picot_Editor_Bridge_Ai_Client_Helper', 'normalize_model_spec' ),
			)
		);
		register_setting(
			'picot_editor_bridge_settings_group',
			'picot_editor_bridge_common_prompt',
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
		$settings_link = '<a href="' . esc_url( admin_url( 'options-general.php?page=picot-editor-bridge' ) ) . '">' . esc_html__( 'Settings', 'picot-editor-bridge' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Register settings page.
	 */
	public function add_admin_menu() {
		add_options_page(
			__( 'Picot Editor Bridge', 'picot-editor-bridge' ),
			__( 'Picot Editor Bridge', 'picot-editor-bridge' ),
			'manage_options',
			'picot-editor-bridge',
			array( 'Picot_Editor_Bridge_Admin_Views', 'admin_page' )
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
			'picot_editor_bridge_meta_box',
			__( 'Picot Editor Bridge', 'picot-editor-bridge' ),
			array( 'Picot_Editor_Bridge_Admin_Views', 'render_meta_box' ),
			array( 'post', 'page' ),
			'side',
			'default'
		);
	}

	/**
	 * Register REST routes.
	 */
	public function register_rest_routes() {
		$ns = 'picot-editor-bridge/v1';
		register_rest_route(
			$ns,
			'/review-rewrite',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Picot_Editor_Bridge_REST_Handlers', 'review_rewrite' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' );
				},
				'args'                => array(
					'content'           => array(
						'description' => __( 'Article content', 'picot-editor-bridge' ),
						'type'        => 'string',
						'required'    => false,
					),
					'additional_prompt' => array(
						'description' => __( 'Additional instructions for this optimization', 'picot-editor-bridge' ),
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
				'callback'            => array( 'Picot_Editor_Bridge_REST_Handlers', 'fetch_models' ),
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
				'callback'            => array( 'Picot_Editor_Bridge_REST_Handlers', 'save_pending_block_rewrite' ),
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
				'callback'            => array( 'Picot_Editor_Bridge_REST_Handlers', 'get_pending_block_rewrite' ),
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
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		$screen          = get_current_screen();
		$is_block_editor = $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor();

		wp_enqueue_script(
			'picot-editor-bridge-overlay',
			PICOT_EDITOR_BRIDGE_PLUGIN_URL . 'assets/loading-overlay.js',
			array(),
			PICOT_EDITOR_BRIDGE_VERSION,
			true
		);
		wp_enqueue_style(
			'picot-editor-bridge-overlay',
			PICOT_EDITOR_BRIDGE_PLUGIN_URL . 'assets/loading-overlay.css',
			array(),
			PICOT_EDITOR_BRIDGE_VERSION
		);

		wp_enqueue_script(
			'picot-editor-bridge-block',
			PICOT_EDITOR_BRIDGE_PLUGIN_URL . 'assets/block-editor.js',
			array( 'picot-editor-bridge-overlay', 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-blocks', 'wp-data' ),
			PICOT_EDITOR_BRIDGE_VERSION,
			true
		);
		wp_localize_script( 'picot-editor-bridge-block', 'picotEditorBridge', $this->get_script_strings() );

		if ( ! $is_block_editor ) {
			wp_enqueue_script(
				'picot-editor-bridge',
				PICOT_EDITOR_BRIDGE_PLUGIN_URL . 'assets/classic-editor.js',
				array( 'jquery', 'picot-editor-bridge-overlay' ),
				PICOT_EDITOR_BRIDGE_VERSION,
				true
			);
			wp_localize_script( 'picot-editor-bridge', 'picotEditorBridge', $this->get_script_strings() );
		}
	}

	/**
	 * @return array
	 */
	private function get_script_strings() {
		return array(
			'rest_url_review_rewrite'            => rest_url( 'picot-editor-bridge/v1/review-rewrite' ),
			'rest_url_get_pending_block_rewrite' => rest_url( 'picot-editor-bridge/v1/get-pending-block-rewrite' ),
			'rest_nonce'                         => wp_create_nonce( 'wp_rest' ),
			'strings'                            => array(
				'sidebar_title'              => __( 'Picot Editor Bridge', 'picot-editor-bridge' ),
				'sidebar_description'        => __( 'Optimizes the editor content with AI for the current editor. It also optimizes the structure and corrects minor typographical errors.', 'picot-editor-bridge' ),
				'individual_prompt_label'    => __( 'Additional instructions', 'picot-editor-bridge' ),
				'individual_prompt_help'     => __( 'Use this only for the current optimization. It is not saved.', 'picot-editor-bridge' ),
				'block_convert_btn'          => __( 'Convert for Block Editor', 'picot-editor-bridge' ),
				'classic_convert_btn'        => __( 'Convert for Classic Editor', 'picot-editor-bridge' ),
				'processing'                 => __( 'Optimizing content…', 'picot-editor-bridge' ),
				'overlay_submessage'         => __( 'Please wait while AI processes your content.', 'picot-editor-bridge' ),
				'success'                    => __( 'Optimization complete.', 'picot-editor-bridge' ),
				'error'                      => __( 'An error occurred.', 'picot-editor-bridge' ),
				'no_content'                 => __( 'There is no content to optimize.', 'picot-editor-bridge' ),
				'confirm_optimization'       => __( 'The current content will be optimized for the Classic Editor with AI. Its structure and markup may be adjusted. Do you want to replace the current content?', 'picot-editor-bridge' ),
				'block_confirm_optimization' => __( 'The current content will be optimized for the Block Editor with AI. Its structure and markup may be adjusted and converted into appropriate blocks. Do you want to replace the current content?', 'picot-editor-bridge' ),
				'error_permission'           => __( 'You do not have permission to do this.', 'picot-editor-bridge' ),
				'error_bad_request'          => __( 'The request is invalid.', 'picot-editor-bridge' ),
				'to_block_btn'               => __( 'Convert for Block Editor', 'picot-editor-bridge' ),
				'to_block_confirm'           => __( 'The current content will be optimized with AI and opened in the Block Editor. Do you want to continue?', 'picot-editor-bridge' ),
				'to_block_processing'        => __( 'Optimizing content… The Block Editor will open when it is complete.', 'picot-editor-bridge' ),
				'classic_to_blocks_btn'      => __( 'Convert Classic content for Block Editor', 'picot-editor-bridge' ),
				'classic_to_blocks_confirm'  => __( 'The current Classic Editor content will be optimized with AI and converted into appropriate blocks, such as paragraphs, headings, and lists. Do you want to replace the current content?', 'picot-editor-bridge' ),
			),
		);
	}
}

new Picot_Editor_Bridge();
