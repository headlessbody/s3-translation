<?php
/**
 * @package Polylang-Pro
 */

namespace WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Settings;

use PLL_Model;
use WP_Error;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Clients\Langbly as Client;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Services\Langbly as Service;

defined( 'ABSPATH' ) || exit;

/**
 * Machine translation settings: Langbly.
 */
class Langbly implements Settings_Interface {
	const API_KEY_ACTION = 'pll_langbly_check_api_key';

	/**
	 * Service.
	 *
	 * @var Service
	 */
	private $service;

	/**
	 * Polylang's model.
	 *
	 * @var PLL_Model
	 */
	private $model;

	/**
	 * Base input name.
	 *
	 * @var string
	 */
	private $input_base_name;

	/**
	 * Current options.
	 *
	 * @var array
	 */
	private $options;

	/**
	 * Constructor.
	 *
	 * @param string    $input_base_name Base input name.
	 * @param array     $options         Service options.
	 * @param Service   $service         Service.
	 * @param PLL_Model $model           Polylang model.
	 */
	public function __construct( string $input_base_name, array $options, Service $service, PLL_Model $model ) {
		$this->service         = $service;
		$this->model           = $model;
		$this->input_base_name = str_replace( '{slug}', $service::get_slug(), $input_base_name );
		$this->options         = $options;

		add_action( 'wp_ajax_' . self::API_KEY_ACTION, array( $this, 'check_api_key' ) );
	}

	/**
	 * Ajax callback that checks the API key validity.
	 *
	 * @return void
	 */
	public function check_api_key() {
		check_ajax_referer( self::API_KEY_ACTION, '_pll_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( -1 );
		}

		$api_key = isset( $_GET['api_key'] ) && is_string( $_GET['api_key'] ) ? sanitize_text_field( wp_unslash( $_GET['api_key'] ) ) : '';
		$valid   = $this->is_api_key_valid( array( 'api_key' => $api_key ) );

		if ( $valid->has_errors() ) {
			wp_send_json_error(
				array(
					'message'       => esc_html( $valid->get_error_message() ),
					'message_class' => $this->get_error_message_class( $valid ),
				)
			);
		}

		wp_send_json_success();
	}

	/**
	 * {@inheritdoc}
	 */
	public function has_api_key( array $options ): bool {
		return ! empty( $options['api_key'] ) && is_string( $options['api_key'] ) && '' !== trim( $options['api_key'] );
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_api_key_valid( array $options ): WP_Error {
		$api_key = $this->has_api_key( $options ) ? (string) $options['api_key'] : '';

		$error = $this->get_new_client( $api_key )->is_api_key_valid();

		if ( ! $error->has_errors() ) {
			return $error;
		}

		$error->add_data(
			array(
				'message_class' => $this->get_error_message_class( $error ),
				'field_id'      => 'pll-langbly-api-key',
			)
		);

		return $error;
	}

	/**
	 * {@inheritdoc}
	 */
	public function print_notices() {
	}

	/**
	 * {@inheritdoc}
	 */
	public function print_settings_fields() {
		$this->print_view(
			'service-authentication-row',
			array(
				'ajax_action'     => self::API_KEY_ACTION,
				'button_label'    => sprintf( __( 'Verifica connessione a %s', 'polylang-pro' ), $this->service->get_name() ),
				'id'              => 'langbly-api-key',
				'message_default' => __( 'Inserisci la tua API key di Langbly.', 'polylang-pro' ),
				'messages_error'  => array(
					'pll-message-error-auth'        => __( 'Verifica la tua API key di Langbly.', 'polylang-pro' ),
					'pll-message-error-unavailable' => __( 'Langbly non è raggiungibile in questo momento.', 'polylang-pro' ),
				),
				'message_success' => __( 'La tua API key di Langbly è valida.', 'polylang-pro' ),
				'option'          => 'api_key',
				'title'           => __( 'API key', 'polylang-pro' ),
			)
		);
	}

	/**
	 * Prints a view.
	 *
	 * @param string $view View name.
	 * @param array  $atts View attributes.
	 * @return void
	 */
	private function print_view( string $view, array $atts = array() ) {
		$atts['slug']            = $this->service::get_slug();
		$atts['input_base_name'] = $this->input_base_name;

		if ( isset( $atts['option'] ) && ! isset( $atts['value'] ) ) {
			$atts['value'] = $this->options[ $atts['option'] ] ?? '';
		}

		include POLYLANG_PRO_DIR . "/src/modules/Machine_Translation/Views/{$view}.php";
	}

	/**
	 * Returns the UI class corresponding to the given error.
	 *
	 * @param WP_Error $error Error object.
	 * @return string
	 */
	private function get_error_message_class( WP_Error $error ): string {
		return 'pll_langbly_authentication_failure' === $error->get_error_code() ? 'pll-message-error-auth' : 'pll-message-error-unavailable';
	}

	/**
	 * Returns a new client.
	 *
	 * @param string $api_key API key.
	 * @return Client
	 */
	private function get_new_client( string $api_key = '' ): Client {
		$service = new Service( array( 'api_key' => $api_key ), $this->model );

		return $service->get_client();
	}
}
