<?php
/**
 * @package Polylang-Pro
 */

namespace WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Settings;

use PLL_Model;
use WP_Error;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Clients\MyMemory as Client;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Services\MyMemory as Service;

defined( 'ABSPATH' ) || exit;

/**
 * Machine translation settings: MyMemory.
 */
class MyMemory implements Settings_Interface {
	const EMAIL_ACTION = 'pll_mymemory_check_email';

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

		add_action( 'wp_ajax_' . self::EMAIL_ACTION, array( $this, 'check_email' ) );
	}

	/**
	 * Ajax callback that checks the email validity.
	 *
	 * @return void
	 */
	public function check_email() {
		check_ajax_referer( self::EMAIL_ACTION, '_pll_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( -1 );
		}

		$email = isset( $_GET['email'] ) && is_string( $_GET['email'] ) ? sanitize_email( wp_unslash( $_GET['email'] ) ) : '';
		$valid = $this->is_api_key_valid( array( 'email' => $email ) );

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
		return ! empty( $options['email'] ) && is_string( $options['email'] ) && '' !== trim( $options['email'] );
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_api_key_valid( array $options ): WP_Error {
		$email = '';

		if ( $this->has_api_key( $options ) ) {
			$email = sanitize_email( $options['email'] );
		}

		$error = $this->get_new_client( $email )->is_api_key_valid();

		if ( ! $error->has_errors() ) {
			return $error;
		}

		$error->add_data(
			array(
				'message_class' => $this->get_error_message_class( $error ),
				'field_id'      => 'pll-mymemory-email',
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
				'ajax_action'     => self::EMAIL_ACTION,
				'button_label'    => sprintf( __( 'Verifica connessione a %s', 'polylang-pro' ), $this->service->get_name() ),
				'id'              => 'mymemory-email',
				'input_type'      => 'email',
				'message_default' => __( 'Inserisci l’indirizzo email da usare per le richieste MyMemory.', 'polylang-pro' ),
				'messages_error'  => array(
					'pll-message-error-auth'        => __( 'Verifica che l’indirizzo email sia valido e accettato da MyMemory.', 'polylang-pro' ),
					'pll-message-error-unavailable' => __( 'MyMemory non è raggiungibile in questo momento.', 'polylang-pro' ),
				),
				'message_success' => __( 'L’email MyMemory è valida.', 'polylang-pro' ),
				'option'          => 'email',
				'title'           => __( 'Email', 'polylang-pro' ),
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
		return 'pll_mymemory_authentication_failure' === $error->get_error_code() ? 'pll-message-error-auth' : 'pll-message-error-unavailable';
	}

	/**
	 * Returns a new client.
	 *
	 * @param string $email Email address.
	 * @return Client
	 */
	private function get_new_client( string $email = '' ): Client {
		$service = new Service( array( 'email' => $email ), $this->model );

		return $service->get_client();
	}
}
