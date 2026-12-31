<?php
/**
 * Admin menu and provider settings.
 *
 * @package KUKIN_AI_Marketing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class KUKIN_AI_Marketing_Admin {

	const OPTION_NAME = 'kukin_ai_marketing_settings';

	/**
	 * @var KUKIN_AI_Marketing_Admin|null
	 */
	private static $instance = null;

	/**
	 * Return the singleton.
	 *
	 * @return KUKIN_AI_Marketing_Admin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Register the private admin menu.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_menu_page(
			__( 'KUKIN AI Marketing', 'kukin-ai-marketing' ),
			__( 'AI Marketing', 'kukin-ai-marketing' ),
			'manage_options',
			'kukin-ai-marketing',
			array( $this, 'render_settings_page' ),
			'dashicons-edit-page',
			58
		);
	}

	/**
	 * Register settings with WordPress Settings API.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'kukin_ai_marketing',
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => array(
					'provider'       => 'gemini',
					'gemini_api_key' => '',
					'openai_api_key' => '',
				),
			)
		);

		add_settings_section(
			'kukin_ai_provider_section',
			__( 'AI provider connection', 'kukin-ai-marketing' ),
			array( $this, 'render_provider_description' ),
			'kukin-ai-marketing'
		);

		add_settings_field(
			'kukin_ai_provider',
			__( 'Active AI provider', 'kukin-ai-marketing' ),
			array( $this, 'render_provider_field' ),
			'kukin-ai-marketing',
			'kukin_ai_provider_section'
		);

		add_settings_field(
			'kukin_ai_gemini_api_key',
			__( 'Gemini API key', 'kukin-ai-marketing' ),
			array( $this, 'render_gemini_api_key_field' ),
			'kukin-ai-marketing',
			'kukin_ai_provider_section'
		);

		add_settings_field(
			'kukin_ai_openai_api_key',
			__( 'OpenAI API key', 'kukin-ai-marketing' ),
			array( $this, 'render_openai_api_key_field' ),
			'kukin-ai-marketing',
			'kukin_ai_provider_section'
		);
	}

	/**
	 * Sanitize settings without rewriting provider keys.
	 *
	 * @param mixed $input Submitted settings.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = get_option( self::OPTION_NAME, array() );
		$current = is_array( $current ) ? $current : array();

		$provider = isset( $input['provider'] ) && is_scalar( $input['provider'] )
			? sanitize_key( (string) $input['provider'] )
			: 'gemini';

		if ( ! in_array( $provider, array( 'gemini', 'openai' ), true ) ) {
			$provider = 'gemini';
		}

		$settings = array(
			'provider'       => $provider,
			'gemini_api_key' => isset( $current['gemini_api_key'] ) && is_string( $current['gemini_api_key'] ) ? $current['gemini_api_key'] : '',
			'openai_api_key' => isset( $current['openai_api_key'] ) && is_string( $current['openai_api_key'] ) ? $current['openai_api_key'] : '',
		);

		// Preserve compatibility if an earlier development build stored one legacy key.
		if ( ! empty( $current['api_key'] ) && empty( $settings['gemini_api_key'] ) && empty( $settings['openai_api_key'] ) ) {
			$legacy_provider = isset( $current['provider'] ) && 'openai' === $current['provider'] ? 'openai' : 'gemini';
			$settings[ $legacy_provider . '_api_key' ] = trim( (string) $current['api_key'] );
		}

		foreach ( array( 'gemini', 'openai' ) as $key_provider ) {
			$field = $key_provider . '_api_key';

			if ( ! isset( $input[ $field ] ) || ! is_scalar( $input[ $field ] ) ) {
				continue;
			}

			$submitted_key = trim( (string) $input[ $field ] );

			// An empty password field means keep the existing key.
			if ( '' !== $submitted_key && false === strpos( $submitted_key, "\n" ) && false === strpos( $submitted_key, "\r" ) ) {
				$settings[ $field ] = $submitted_key;
			}
		}

		return $settings;
	}

	/**
	 * Explain the current setup.
	 *
	 * @return void
	 */
	public function render_provider_description() {
		echo '<p>';
		echo esc_html__(
			'Choose the active AI service. Gemini and OpenAI keys are stored separately. API requests are not enabled in this foundation release.',
			'kukin-ai-marketing'
		);
		echo '</p>';
	}

	/**
	 * Render provider selector.
	 *
	 * @return void
	 */
	public function render_provider_field() {
		$settings = get_option( self::OPTION_NAME, array() );
		$value    = isset( $settings['provider'] ) ? $settings['provider'] : 'gemini';
		?>
		<select name="<?php echo esc_attr( self::OPTION_NAME ); ?>[provider]" id="kukin-ai-provider">
			<option value="gemini" <?php selected( $value, 'gemini' ); ?>>Gemini</option>
			<option value="openai" <?php selected( $value, 'openai' ); ?>>OpenAI</option>
		</select>
		<p class="description"><?php esc_html_e( 'Switching providers will not overwrite the other provider’s saved key.', 'kukin-ai-marketing' ); ?></p>
		<?php
	}

	/**
	 * Render the Gemini key field.
	 *
	 * @return void
	 */
	public function render_gemini_api_key_field() {
		$this->render_api_key_field( 'gemini' );
	}

	/**
	 * Render the OpenAI key field.
	 *
	 * @return void
	 */
	public function render_openai_api_key_field() {
		$this->render_api_key_field( 'openai' );
	}

	/**
	 * Render a provider key field without exposing the stored key.
	 *
	 * @param string $provider Provider identifier.
	 * @return void
	 */
	private function render_api_key_field( $provider ) {
		$settings  = get_option( self::OPTION_NAME, array() );
		$key_name  = $provider . '_api_key';
		$has_key   = ! empty( $settings[ $key_name ] );
		$field_name = self::OPTION_NAME . '[' . $key_name . ']';
		?>
		<input
			type="password"
			name="<?php echo esc_attr( $field_name ); ?>"
			id="<?php echo esc_attr( 'kukin-ai-' . $key_name ); ?>"
			value=""
			class="regular-text"
			autocomplete="new-password"
		/>
		<p class="description">
			<?php
			echo $has_key
				? esc_html__( 'A key is stored. Leave this field blank to keep it unchanged.', 'kukin-ai-marketing' )
				: esc_html__( 'No key is stored yet. Leave blank if you do not want to configure this provider.', 'kukin-ai-marketing' );
			?>
		</p>
		<?php
	}

	/**
	 * Render settings page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'kukin-ai-marketing' ) );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'KUKIN AI Marketing Lite', 'kukin-ai-marketing' ); ?></h1>
			<p><?php esc_html_e( 'Private workspace foundation for bilingual promotional content and Insights publishing.', 'kukin-ai-marketing' ); ?></p>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'kukin_ai_marketing' );
				do_settings_sections( 'kukin-ai-marketing' );
				submit_button( __( 'Save settings', 'kukin-ai-marketing' ) );
				?>
			</form>
			<hr />
			<p><strong><?php esc_html_e( 'Current release:', 'kukin-ai-marketing' ); ?></strong> 0.1.1 — <?php esc_html_e( 'settings foundation only; no AI requests or content publishing are performed.', 'kukin-ai-marketing' ); ?></p>
		</div>
		<?php
	}
}
