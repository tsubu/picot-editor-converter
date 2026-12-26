<?php
/**
 * WordPress AI Client helpers (Claude / Gemini / OpenAI).
 *
 * @package Picot_Editor_Converter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WordPress\AiClient\AiClient;

/**
 * Shared helpers for the WordPress AI Client API.
 */
class Picot_Editor_Converter_Ai_Client_Helper {

	public const PROVIDER_ANTHROPIC = 'anthropic';
	public const PROVIDER_GOOGLE    = 'google';
	public const PROVIDER_OPENAI    = 'openai';

	/**
	 * Supported connector provider IDs.
	 *
	 * @return array<int, string>
	 */
	public static function supported_providers() {
		return array(
			self::PROVIDER_ANTHROPIC,
			self::PROVIDER_GOOGLE,
			self::PROVIDER_OPENAI,
		);
	}

	/**
	 * Human-readable provider labels.
	 *
	 * @return array<string, string>
	 */
	public static function provider_labels() {
		return array(
			self::PROVIDER_ANTHROPIC => __( 'Claude (Anthropic)', 'picot-editor-converter' ),
			self::PROVIDER_GOOGLE    => __( 'Google Gemini', 'picot-editor-converter' ),
			self::PROVIDER_OPENAI    => __( 'OpenAI', 'picot-editor-converter' ),
		);
	}

	/**
	 * Official WordPress AI plugin main file (wordpress.org slug: ai).
	 */
	public const AI_PLUGIN_BASENAME = 'ai/ai.php';

	/**
	 * @return string
	 */
	public static function get_settings_url() {
		return admin_url( 'options-connectors.php' );
	}

	/**
	 * Whether the official WordPress AI plugin is installed on disk.
	 *
	 * @return bool
	 */
	public static function is_ai_plugin_installed() {
		return file_exists( WP_PLUGIN_DIR . '/' . self::AI_PLUGIN_BASENAME );
	}

	/**
	 * Whether the official WordPress AI plugin is active.
	 *
	 * Required for Connector Approvals used by third-party AI plugins.
	 *
	 * @return bool
	 */
	public static function is_ai_plugin_active() {
		if ( defined( 'WPAI_VERSION' ) || defined( 'WPAI_PLUGIN_FILE' ) ) {
			return true;
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( self::AI_PLUGIN_BASENAME );
	}

	/**
	 * @return string Install search URL for the official AI plugin.
	 */
	public static function get_ai_plugin_install_url() {
		return self_admin_url( 'plugin-install.php?s=AI&tab=search&type=term' );
	}

	/**
	 * @return string Activate URL for the official AI plugin.
	 */
	public static function get_ai_plugin_activate_url() {
		return wp_nonce_url(
			self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( self::AI_PLUGIN_BASENAME ) ),
			'activate-plugin_' . self::AI_PLUGIN_BASENAME
		);
	}

	/**
	 * Message when the official AI plugin is missing or inactive.
	 *
	 * @return string
	 */
	public static function ai_plugin_required_message() {
		if ( self::is_ai_plugin_installed() ) {
			return __(
				'After connecting AI providers under Settings → Connectors, activate the official WordPress AI plugin. It is required for Connector Approvals.',
				'picot-editor-converter'
			);
		}

		return __(
			'After connecting AI providers under Settings → Connectors, install and activate the official WordPress AI plugin. It is required for Connector Approvals.',
			'picot-editor-converter'
		);
	}

	/**
	 * @return string Action label for install or activate.
	 */
	public static function get_ai_plugin_action_label() {
		if ( self::is_ai_plugin_installed() ) {
			return __( 'Activate WordPress AI plugin', 'picot-editor-converter' );
		}

		return __( 'Install WordPress AI plugin', 'picot-editor-converter' );
	}

	/**
	 * @return string Install or activate URL.
	 */
	public static function get_ai_plugin_action_url() {
		if ( self::is_ai_plugin_installed() ) {
			return self::get_ai_plugin_activate_url();
		}

		return self::get_ai_plugin_install_url();
	}

	/**
	 * Print a settings-page / admin notice prompting for the official AI plugin.
	 *
	 * @param string $notice_class Extra CSS classes for the notice wrapper.
	 * @return void
	 */
	public static function print_ai_plugin_requirement_notice( $notice_class = 'notice notice-warning' ) {
		if ( self::is_ai_plugin_active() || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$notice_class = is_string( $notice_class ) && '' !== $notice_class ? $notice_class : 'notice notice-warning';
		?>
		<div class="<?php echo esc_attr( $notice_class ); ?>">
			<p><?php echo esc_html( self::ai_plugin_required_message() ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( self::get_ai_plugin_action_url() ); ?>">
					<?php echo esc_html( self::get_ai_plugin_action_label() ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * @return bool
	 */
	public static function is_available() {
		return function_exists( 'wp_ai_client_prompt' ) && function_exists( 'wp_supports_ai' ) && wp_supports_ai();
	}

	/**
	 * Whether AI Client and the official AI plugin are ready for connector use.
	 *
	 * @return bool
	 */
	public static function is_ready() {
		return self::is_available() && self::is_ai_plugin_active();
	}

	/**
	 * User-facing error when AI Client or the official AI plugin is missing.
	 *
	 * @return string
	 */
	public static function readiness_error_message() {
		if ( ! self::is_available() ) {
			return self::unavailable_message();
		}

		if ( ! self::is_ai_plugin_active() ) {
			return self::ai_plugin_required_message();
		}

		return self::unavailable_message();
	}

	/**
	 * @param string $provider Provider slug.
	 * @return bool
	 */
	public static function is_provider_configured( $provider ) {
		if ( ! self::is_available() || ! class_exists( AiClient::class ) ) {
			return false;
		}

		$provider = sanitize_key( (string) $provider );
		if ( ! in_array( $provider, self::supported_providers(), true ) ) {
			return false;
		}

		return AiClient::isConfigured( $provider );
	}

	/**
	 * @return array<int, string>
	 */
	public static function get_configured_providers() {
		$configured = array();
		foreach ( self::supported_providers() as $provider ) {
			if ( self::is_provider_configured( $provider ) ) {
				$configured[] = $provider;
			}
		}
		return $configured;
	}

	/**
	 * @return bool
	 */
	public static function is_any_provider_configured() {
		return self::get_configured_providers() !== array();
	}

	/**
	 * @return bool
	 */
	public static function supports_text_generation() {
		if ( ! self::is_any_provider_configured() ) {
			return false;
		}

		$builder = self::create_prompt_builder( null );
		return $builder && $builder->is_supported_for_text_generation();
	}

	/**
	 * @param string|null $prompt Optional prompt text.
	 * @return \WP_AI_Client_Prompt_Builder|null
	 */
	public static function create_prompt_builder( $prompt = null ) {
		if ( ! self::is_available() ) {
			return null;
		}

		return wp_ai_client_prompt( $prompt );
	}

	/**
	 * Split a stored model value into provider and model ID.
	 *
	 * @param string $model Stored value such as "google/gemini-2.5-flash".
	 * @return array{0: string, 1: string}
	 */
	public static function parse_model_spec( $model ) {
		$model = trim( (string) $model );
		if ( '' === $model ) {
			return array( '', '' );
		}

		if ( strpos( $model, '/' ) !== false ) {
			$parts    = explode( '/', $model, 2 );
			$provider = sanitize_key( $parts[0] );
			if ( ! in_array( $provider, self::supported_providers(), true ) ) {
				return array( '', '' );
			}
			return array( $provider, $parts[1] );
		}

		// Legacy Gemini-only model IDs.
		return array( self::PROVIDER_GOOGLE, $model );
	}

	/**
	 * @param string $provider Provider slug.
	 * @param string $model_id Model ID.
	 * @return string
	 */
	public static function format_model_spec( $provider, $model_id ) {
		return sanitize_key( $provider ) . '/' . $model_id;
	}

	/**
	 * @param string $model Stored model option.
	 * @return string
	 */
	public static function normalize_model_spec( $model ) {
		list($provider, $model_id) = self::parse_model_spec( $model );
		if ( '' === $provider || '' === $model_id ) {
			return '';
		}

		return self::format_model_spec( $provider, $model_id );
	}

	/**
	 * Default model when none is saved.
	 *
	 * @return string
	 */
	public static function get_default_model_spec() {
		return self::format_model_spec( self::PROVIDER_GOOGLE, 'gemini-2.5-flash' );
	}

	/**
	 * Sanitize provider option (anthropic|google|openai).
	 *
	 * @param mixed $value Raw value.
	 * @return string Empty when invalid.
	 */
	public static function sanitize_provider( $value ) {
		$value = sanitize_key( (string) $value );
		return in_array( $value, self::supported_providers(), true ) ? $value : '';
	}

	/**
	 * Currently selected connector provider.
	 * Falls back to the model spec's provider, then first configured provider, then google.
	 *
	 * @return string
	 */
	public static function get_selected_provider() {
		$saved = self::sanitize_provider( get_option( 'picot_editor_converter_provider', '' ) );
		if ( '' !== $saved && self::is_provider_configured( $saved ) ) {
			return $saved;
		}

		$model              = self::normalize_model_spec(
			get_option( 'picot_editor_converter_model', self::get_default_model_spec() )
		);
		list($from_model, ) = self::parse_model_spec( $model );
		if ( '' !== $from_model && self::is_provider_configured( $from_model ) ) {
			return $from_model;
		}

		$configured = self::get_configured_providers();
		if ( array() !== $configured ) {
			return $configured[0];
		}

		return '' !== $saved ? $saved : self::PROVIDER_GOOGLE;
	}

	/**
	 * Ensure a model spec belongs to the given provider.
	 *
	 * @param string $model_spec Model spec.
	 * @param string $provider   Provider slug.
	 * @return string Empty when mismatched / invalid.
	 */
	public static function model_spec_for_provider( $model_spec, $provider ) {
		$provider   = self::sanitize_provider( $provider );
		$model_spec = self::normalize_model_spec( $model_spec );
		if ( '' === $provider || '' === $model_spec ) {
			return '';
		}

		list($model_provider, ) = self::parse_model_spec( $model_spec );
		return ( $provider === $model_provider ) ? $model_spec : '';
	}

	/**
	 * Pick a recommended model label for the provider from an id => label map.
	 * - OpenAI: first id/label containing "-mini"
	 * - Google: first id/label containing "-lite"
	 * - Anthropic: first id/label containing "haiku" (lightweight Claude)
	 * Falls back to the first list entry.
	 *
	 * @param array<string|int, string> $models   Model id => label.
	 * @param string                    $provider Provider slug.
	 * @return string Empty when $models is empty.
	 */
	public static function get_recommended_model_label( array $models, $provider = '' ) {
		if ( empty( $models ) ) {
			return '';
		}

		$provider = self::sanitize_provider( $provider );
		if ( '' === $provider && is_string( key( $models ) ) ) {
			list($provider, ) = self::parse_model_spec( (string) key( $models ) );
		}

		$needle = '';
		if ( self::PROVIDER_OPENAI === $provider ) {
			$needle = '-mini';
		} elseif ( self::PROVIDER_GOOGLE === $provider ) {
			$needle = '-lite';
		} elseif ( self::PROVIDER_ANTHROPIC === $provider ) {
			$needle = 'haiku';
		}

		if ( '' !== $needle ) {
			foreach ( $models as $id => $label ) {
				$haystack = is_numeric( $id )
					? (string) $label
					: (string) $id . ' ' . (string) $label;
				if ( stripos( $haystack, $needle ) !== false ) {
					return (string) $label;
				}
			}
		}

		$first = reset( $models );
		return is_string( $first ) ? $first : (string) $first;
	}

	/**
	 * Map raw AI Client / provider English errors to a locale-aware user message.
	 *
	 * @param string $raw Raw error message.
	 * @return string
	 */
	public static function localize_api_error_message( $raw ) {
		$raw = trim( wp_strip_all_tags( (string) $raw ) );
		if ( '' === $raw ) {
			return esc_html__(
				'The AI request failed. Check the AI connector settings and the selected model.',
				'picot-editor-converter'
			);
		}

		if ( preg_match( '/[\x{3040}-\x{30ff}\x{3400}-\x{9fff}]/u', $raw ) ) {
			return esc_html( $raw );
		}

		$lower   = strtolower( $raw );
		$matched = true;

		if (
			strpos( $lower, 'quota' ) !== false
			|| strpos( $lower, 'rate limit' ) !== false
			|| strpos( $lower, 'rate_limit' ) !== false
			|| strpos( $lower, 'resource_exhausted' ) !== false
			|| strpos( $lower, 'too many requests' ) !== false
			|| preg_match( '/\b429\b/', $lower )
		) {
			$message = __(
				'The AI API quota or rate limit was reached. Wait a moment and try again, or check your plan.',
				'picot-editor-converter'
			);
		} elseif (
			strpos( $lower, 'api key' ) !== false
			|| strpos( $lower, 'apikey' ) !== false
			|| strpos( $lower, 'permission_denied' ) !== false
			|| strpos( $lower, 'permission denied' ) !== false
			|| strpos( $lower, 'unauthenticated' ) !== false
			|| strpos( $lower, 'unauthorized' ) !== false
			|| strpos( $lower, 'invalid_api_key' ) !== false
			|| preg_match( '/\b401\b/', $lower )
			|| ( preg_match( '/\b403\b/', $lower ) && strpos( $lower, 'model' ) === false )
		) {
			$message = __(
				'AI authentication failed. Check the API key under Settings → Connectors.',
				'picot-editor-converter'
			);
		} elseif (
			strpos( $lower, 'not found' ) !== false
			|| strpos( $lower, 'not supported' ) !== false
			|| strpos( $lower, 'not available' ) !== false
			|| strpos( $lower, 'unsupported' ) !== false
			|| strpos( $lower, 'unknown model' ) !== false
			|| strpos( $lower, 'invalid model' ) !== false
			|| strpos( $lower, 'no longer available' ) !== false
			|| ( strpos( $lower, 'invalid_argument' ) !== false && strpos( $lower, 'model' ) !== false )
			|| (
				strpos( $lower, 'model' ) !== false
				&& ( strpos( $lower, 'does not exist' ) !== false || preg_match( '/\bis not\b/', $lower ) )
			)
		) {
			$message = __(
				'The selected model is not available with this API key. Choose another model or reconnect the provider under Settings → Connectors.',
				'picot-editor-converter'
			);
		} elseif (
			preg_match( '/\b(error|exception|failed|denied|invalid|status|code|googleapis|rpc)\b/i', $raw )
			|| strpos( $raw, '{' ) !== false
			|| strlen( $raw ) > 180
		) {
			$message = __(
				'The AI request failed. Check the AI connector settings and the selected model.',
				'picot-editor-converter'
			);
		} else {
			$matched = false;
			$message = $raw;
		}

		if ( $matched && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$message .= ' (' . $raw . ')';
		}

		return esc_html( $message );
	}

	/**
	 * @return string
	 */
	public static function unavailable_message() {
		return __(
			'WordPress AI Client is not available. Install and configure Claude, Gemini, or OpenAI under Settings → Connectors.',
			'picot-editor-converter'
		);
	}
}
