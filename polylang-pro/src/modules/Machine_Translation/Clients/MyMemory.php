<?php
/**
 * @package Polylang Pro
 */

namespace WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Clients;

use PLL_Language;
use Translations;
use WP_Error;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Services\MyMemory as Service;

/**
 * Client for the MyMemory translation API.
 */
class MyMemory implements Client_Interface {
	const ROUTE = 'https://api.mymemory.translated.net/get';

	/**
	 * Contact email.
	 *
	 * @var string
	 */
	private $email;

	/**
	 * Constructor.
	 *
	 * @param array{email: string} $options Service options.
	 */
	public function __construct( array $options ) {
		$this->email = $options['email'];
	}

	/**
	 * {@inheritdoc}
	 */
	public function translate( Translations $translations, PLL_Language $target_language, $source_language = null ) {
		$target_code = Service::get_target_code( $target_language );
		$source_code = ! empty( $source_language ) ? Service::get_source_code( $source_language ) : 'auto';

		foreach ( $translations->entries as &$entry ) {
			$text = (string) $entry->singular;

			if ( strlen( $text ) > 500 ) {
				return new WP_Error(
					'pll_mymemory_request_too_large',
					__( 'MyMemory puo tradurre solo segmenti di testo brevi in una singola richiesta.', 'polylang-pro' )
				);
			}

			$result = $this->request(
				array(
					'q'        => $text,
					'langpair' => "{$source_code}|{$target_code}",
					'de'       => $this->email,
					'mt'       => '1',
				)
			);

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$entry->translations = array( $result );
		}

		return $translations;
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_api_key_valid(): WP_Error {
		if ( empty( $this->email ) || ! is_email( $this->email ) ) {
			return new WP_Error( 'pll_mymemory_authentication_failure', __( 'Inserisci un indirizzo email valido per MyMemory.', 'polylang-pro' ) );
		}

		$result = $this->request(
			array(
				'q'        => 'Hello world',
				'langpair' => 'en|it',
				'de'       => $this->email,
				'mt'       => '1',
			)
		);

		return is_wp_error( $result ) ? $result : new WP_Error();
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_usage() {
		return new WP_Error( 'pll_mymemory_usage_unavailable', __( 'Le informazioni di utilizzo non sono disponibili per MyMemory.', 'polylang-pro' ) );
	}

	/**
	 * Performs an API request and returns the translated text.
	 *
	 * @param array<string, string> $query_args API query arguments.
	 * @return string|WP_Error
	 */
	private function request( array $query_args ) {
		$response = wp_remote_get(
			add_query_arg( $query_args, self::ROUTE ),
			array(
				'timeout' => 20,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'pll_mymemory_unavailable', $response->get_error_message() );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $status || ! is_array( $body ) ) {
			return new WP_Error( 'pll_mymemory_unavailable', __( 'MyMemory non e al momento disponibile.', 'polylang-pro' ) );
		}

		if ( ! empty( $body['responseStatus'] ) && 200 !== (int) $body['responseStatus'] ) {
			return new WP_Error(
				'pll_mymemory_authentication_failure',
				! empty( $body['responseDetails'] ) ? wp_strip_all_tags( (string) $body['responseDetails'] ) : __( 'MyMemory ha rifiutato la richiesta.', 'polylang-pro' )
			);
		}

		if ( ! empty( $body['responseData']['translatedText'] ) && is_string( $body['responseData']['translatedText'] ) ) {
			return $body['responseData']['translatedText'];
		}

		return new WP_Error( 'pll_mymemory_no_translation', __( 'MyMemory non ha restituito alcuna traduzione.', 'polylang-pro' ) );
	}
}
