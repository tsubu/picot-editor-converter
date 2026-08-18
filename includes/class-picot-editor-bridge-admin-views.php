<?php
/**
 * Admin views for Picot Editor Bridge.
 *
 * @package Picot_Editor_Bridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page and meta box markup.
 */
class Picot_Editor_Bridge_Admin_Views {

	/**
	 * Classic editor meta box.
	 *
	 * @param WP_Post $post Post object.
	 */
	public static function render_meta_box( $post ) {
		unset( $post );
		?>
		<div id="peb-classic-ui">
			<p class="description" style="margin-bottom:12px;">
				<?php esc_html_e( 'Optimizes the editor content with AI for the current editor. It also optimizes the structure and corrects minor typographical errors.', 'picot-editor-bridge' ); ?>
			</p>
			<p>
				<label for="peb-individual-prompt"><strong><?php esc_html_e( 'Additional instructions', 'picot-editor-bridge' ); ?></strong></label>
				<textarea id="peb-individual-prompt" class="widefat" rows="4"></textarea>
				<span class="description"><?php esc_html_e( 'Use this only for the current optimization. It is not saved.', 'picot-editor-bridge' ); ?></span>
			</p>
			<p>
				<button type="button" class="button button-primary button-large" id="peb-review-rewrite-btn" style="width:100%;">
					<?php esc_html_e( 'Convert for Classic Editor', 'picot-editor-bridge' ); ?>
				</button>
			</p>
			<div id="peb-status" style="padding:8px; background:#f9f9f9; border:1px solid #ddd; min-height:24px; font-size:12px; display:none;"></div>
		</div>
		<?php
	}

	/**
	 * Settings page.
	 */
	public static function admin_page() {
		$provider = Picot_Editor_Bridge_Ai_Client_Helper::get_selected_provider();
		$model    = Picot_Editor_Bridge_Ai_Client_Helper::normalize_model_spec(
			get_option(
				'picot_editor_bridge_model',
				Picot_Editor_Bridge_Ai_Client_Helper::get_default_model_spec()
			)
		);
		$model    = Picot_Editor_Bridge_Ai_Client_Helper::model_spec_for_provider( $model, $provider );
		if ( '' === $model ) {
			$model = '';
		}

		$all_models       = Picot_Editor_Bridge_Model_Manager::get_stored_models();
		$available_models = Picot_Editor_Bridge_Model_Manager::filter_models_by_provider( $all_models, $provider );
		$labels           = Picot_Editor_Bridge_Ai_Client_Helper::provider_labels();
		$configured       = Picot_Editor_Bridge_Ai_Client_Helper::get_configured_providers();
		$connectors_url   = Picot_Editor_Bridge_Ai_Client_Helper::get_settings_url();
		$ai_available     = Picot_Editor_Bridge_Ai_Client_Helper::is_available();
		$ai_plugin_active = Picot_Editor_Bridge_Ai_Client_Helper::is_ai_plugin_active();
		$common_prompt    = (string) get_option( 'picot_editor_bridge_common_prompt', '' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Picot Editor Bridge Settings', 'picot-editor-bridge' ); ?></h1>
			<p><?php esc_html_e( 'Choose an AI provider and model for optimizing posts and pages.', 'picot-editor-bridge' ); ?></p>
			<?php if ( isset( $_GET['settings-updated'] ) && sanitize_text_field( wp_unslash( $_GET['settings-updated'] ) ) === 'true' ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'picot-editor-bridge' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="">
				<?php wp_nonce_field( 'picot_editor_bridge_save_settings', 'picot_editor_bridge_save_nonce' ); ?>
				<input type="hidden" name="picot_editor_bridge_manual_save" value="1">
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'AI connector status', 'picot-editor-bridge' ); ?></th>
						<td>
							<?php if ( ! $ai_available ) : ?>
								<p style="margin:0 0 10px; color:#856404;">
									<?php echo esc_html( Picot_Editor_Bridge_Ai_Client_Helper::unavailable_message() ); ?>
								</p>
							<?php else : ?>
								<ul style="margin:0 0 10px; list-style:disc; padding-left:1.25em;">
									<?php foreach ( $labels as $provider_id => $label ) : ?>
										<?php $is_connected = in_array( $provider_id, $configured, true ); ?>
										<li>
											<?php echo esc_html( $label ); ?>:
											<?php if ( $is_connected ) : ?>
												<span style="color:#155724;"><?php esc_html_e( 'Connected', 'picot-editor-bridge' ); ?></span>
											<?php else : ?>
												<span style="color:#856404;"><?php esc_html_e( 'Not connected', 'picot-editor-bridge' ); ?></span>
											<?php endif; ?>
										</li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
							<a href="<?php echo esc_url( $connectors_url ); ?>" class="button">
								<?php esc_html_e( 'Open AI connector settings', 'picot-editor-bridge' ); ?>
							</a>
							<p class="description">
								<?php esc_html_e( 'Connect a provider in Settings → Connectors first. This plugin uses that connection and does not store API keys.', 'picot-editor-bridge' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'WordPress AI plugin', 'picot-editor-bridge' ); ?></th>
						<td>
							<?php if ( $ai_plugin_active ) : ?>
								<p style="margin:0 0 10px; color:#155724;">
									<?php esc_html_e( 'The official WordPress AI plugin is active.', 'picot-editor-bridge' ); ?>
								</p>
							<?php else : ?>
								<p style="margin:0 0 10px; color:#856404;">
									<?php echo esc_html( Picot_Editor_Bridge_Ai_Client_Helper::ai_plugin_required_message() ); ?>
								</p>
								<p style="margin:0 0 10px;">
									<a class="button button-primary" href="<?php echo esc_url( Picot_Editor_Bridge_Ai_Client_Helper::get_ai_plugin_action_url() ); ?>">
										<?php echo esc_html( Picot_Editor_Bridge_Ai_Client_Helper::get_ai_plugin_action_label() ); ?>
									</a>
								</p>
							<?php endif; ?>
							<p class="description">
								<?php esc_html_e( 'Required only for Connector Approvals. If the WordPress AI plugin is already active, no further action is needed.', 'picot-editor-bridge' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="peb_provider"><?php esc_html_e( 'AI connector', 'picot-editor-bridge' ); ?></label></th>
						<td>
							<select name="picot_editor_bridge_provider" id="peb_provider">
								<?php foreach ( $labels as $provider_id => $label ) : ?>
									<?php
									$is_connected = in_array( $provider_id, $configured, true );
									$option_label = $is_connected
										? $label
										: sprintf(
											/* translators: %s: Provider name */
											__( '%s (not connected)', 'picot-editor-bridge' ),
											$label
										);
									?>
									<option
										value="<?php echo esc_attr( $provider_id ); ?>"
										<?php selected( $provider, $provider_id ); ?>
										<?php disabled( ! $is_connected && array() !== $configured ); ?>
									>
										<?php echo esc_html( $option_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description">
								<?php esc_html_e( 'Select the connected AI provider to use. Only connected providers can be selected.', 'picot-editor-bridge' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="peb_model"><?php esc_html_e( 'Optimization model', 'picot-editor-bridge' ); ?></label></th>
						<td>
							<select name="picot_editor_bridge_model" id="peb_model">
								<?php if ( ! empty( $available_models ) ) : ?>
									<?php foreach ( $available_models as $model_id => $model_name ) : ?>
										<option value="<?php echo esc_attr( $model_id ); ?>" <?php selected( $model, $model_id ); ?>>
											<?php echo esc_html( $model_name ); ?>
										</option>
									<?php endforeach; ?>
								<?php elseif ( '' !== $model ) : ?>
									<option value="<?php echo esc_attr( $model ); ?>" selected="selected">
										<?php echo esc_html( $model ); ?>
									</option>
								<?php else : ?>
									<option value="">
										<?php esc_html_e( 'No models available. Refresh the model list.', 'picot-editor-bridge' ); ?>
									</option>
								<?php endif; ?>
							</select>
							<button type="button" id="peb_fetch_models" class="button button-secondary" style="margin-left:8px;">
								<?php esc_html_e( 'Refresh model list', 'picot-editor-bridge' ); ?>
							</button>
							<span id="peb_fetch_status" style="margin-left:8px;"></span>
							<p class="description">
								<?php esc_html_e( 'Select a text model for optimizing. Refresh the list after changing provider connections.', 'picot-editor-bridge' ); ?>
							</p>
							<?php if ( ! empty( $available_models ) ) : ?>
								<p class="description" id="peb_recommended_model">
									<?php
									$recommended_label = Picot_Editor_Bridge_Ai_Client_Helper::get_recommended_model_label(
										$available_models,
										$provider
									);
									printf(
										/* translators: %s: Recommended model name */
										esc_html__( 'Recommended model: %s', 'picot-editor-bridge' ),
										'<strong>' . esc_html( $recommended_label ) . '</strong>'
									);
									?>
								</p>
							<?php else : ?>
								<p class="description" id="peb_recommended_model" style="display:none;"></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="peb_common_prompt"><?php esc_html_e( 'Common instructions', 'picot-editor-bridge' ); ?></label></th>
						<td>
							<textarea name="picot_editor_bridge_common_prompt" id="peb_common_prompt" class="large-text" rows="6"><?php echo esc_textarea( $common_prompt ); ?></textarea>
							<p class="description">
								<?php esc_html_e( 'These instructions are added to every optimization. Leave blank to use the default instructions only.', 'picot-editor-bridge' ); ?>
							</p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save settings', 'picot-editor-bridge' ) ); ?>
			</form>

			<script>
			jQuery(function($) {
				var allModels = <?php echo wp_json_encode( $all_models ); ?> || {};
				var recommendedTpl = 
				<?php
				/* translators: %s: Recommended model name. */
				echo wp_json_encode( __( 'Recommended model: %s', 'picot-editor-bridge' ) );
				?>
				;

				function filterModels(provider) {
					var filtered = {};
					var prefix = provider + '/';
					$.each(allModels, function(id, name) {
						if (String(id).indexOf(prefix) === 0) {
							filtered[id] = name;
						}
					});
					return filtered;
				}

				function getRecommendedLabel(models, provider) {
					var needle = '';
					if (provider === 'openai') {
						needle = '-mini';
					} else if (provider === 'google') {
						needle = '-lite';
					} else if (provider === 'anthropic') {
						needle = 'haiku';
					}
					var fallback = '';
					var recommended = '';
					$.each(models || {}, function(id, label) {
						if (!fallback) {
							fallback = label;
						}
						if (!recommended && needle) {
							var haystack = (String(id) + ' ' + String(label)).toLowerCase();
							if (haystack.indexOf(needle) !== -1) {
								recommended = label;
							}
						}
					});
					return recommended || fallback;
				}

				function fillModelSelect(provider, preferred) {
					var models = filterModels(provider);
					var $sel = $('#peb_model');
					var current = preferred || $sel.val();
					$sel.empty();
					if ($.isEmptyObject(models)) {
						$sel.append($('<option>').val('').text(<?php echo wp_json_encode( __( 'No models available. Refresh the model list.', 'picot-editor-bridge' ) ); ?>));
						$('#peb_recommended_model').hide().empty();
						return;
					}
					$.each(models, function(id, name) {
						$sel.append($('<option>').attr('value', id).text(name));
					});
					if ($sel.find('option[value="' + current + '"]').length) {
						$sel.val(current);
					}
					var recommendedLabel = getRecommendedLabel(models, provider);
					var html = recommendedTpl.replace('%s', '<strong></strong>');
					$('#peb_recommended_model').html(html).find('strong').text(recommendedLabel).end().show();
				}

				$('#peb_provider').on('change', function() {
					fillModelSelect($(this).val());
				});

				$('#peb_fetch_models').on('click', function() {
					var $btn = $(this), $status = $('#peb_fetch_status');
					$btn.prop('disabled', true);
					$status.text(<?php echo wp_json_encode( __( 'Fetching...', 'picot-editor-bridge' ) ); ?>);
					$.ajax({
						url: <?php echo wp_json_encode( rest_url( 'picot-editor-bridge/v1/models' ) ); ?>,
						type: 'POST',
						beforeSend: function(xhr) {
							xhr.setRequestHeader('X-WP-Nonce', <?php echo wp_json_encode( wp_create_nonce( 'wp_rest' ) ); ?>);
						},
						success: function(res) {
							if (res.success && res.data && typeof res.data === 'object') {
								allModels = res.data;
								fillModelSelect($('#peb_provider').val(), $('#peb_model').val());
								$status.text(<?php echo wp_json_encode( __( 'Done', 'picot-editor-bridge' ) ); ?>);
							} else {
								$status.text(<?php echo wp_json_encode( __( 'Error', 'picot-editor-bridge' ) ); ?>);
							}
						},
						error: function(xhr) {
							var msg = <?php echo wp_json_encode( __( 'Error', 'picot-editor-bridge' ) ); ?>;
							if (xhr.responseJSON && xhr.responseJSON.message) {
								msg = xhr.responseJSON.message;
							}
							$status.text(msg);
						},
						complete: function() {
							$btn.prop('disabled', false);
						}
					});
				});
			});
			</script>
		</div>
		<?php
	}
}
