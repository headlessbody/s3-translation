<?php
/**
 * @package Polylang Pro
 */

namespace WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Clients;

use PLL_Language;
use Translations;
use WP_Error;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Services\Langbly as Service;

/**
 * Client for the Langbly translation API.
 */
class Langbly implements Client_Interface {
	const ROUTE = 'https://api.langbly.com/language/translate/v2';
	const DEBUG_TRANSIENT_PREFIX = 'pll_langbly_debug_';

	/**
	 * API key.
	 *
	 * @var string
	 */
	private $api_key;

	/**
	 * Constructor.
	 *
	 * @param array{api_key: string} $options Service options.
	 */
	public function __construct( array $options ) {
		$this->api_key = $options['api_key'];

		if ( is_admin() ) {
			add_action( 'admin_notices', array( $this, 'render_debug_notice' ) );
		}
	}

	/**
	 * {@inheritdoc}
	 */
	public function translate( Translations $translations, PLL_Language $target_language, $source_language = null ) {
		$target_code = Service::get_target_code( $target_language );

		if ( empty( $target_code ) ) {
			return new WP_Error( 'pll_langbly_target_language_unavailable', __( 'La lingua di destinazione non e disponibile con Langbly.', 'polylang-pro' ) );
		}

		$payload = array(
			'q'      => array(),
			'key'    => $this->api_key,
			'target' => $target_code,
			'format' => 'html',
		);

		if ( ! empty( $source_language ) ) {
			$source_code = Service::get_source_code( $source_language );

			if ( ! empty( $source_code ) ) {
				$payload['source'] = $source_code;
			}
		}

		foreach ( $translations->entries as $entry ) {
			$payload['q'][] = $entry->singular;
		}

		$response = $this->request( $payload );

		if ( is_wp_error( $response ) ) {
			$this->store_debug(
				array(
					'stage'   => 'translate-error',
					'payload' => $payload,
					'error'   => array(
						'code'    => $response->get_error_code(),
						'message' => $response->get_error_message(),
					),
				)
			);
			return $response;
		}

		$translated_strings = $this->extract_translations( $response );

		// Retry in plain text mode if HTML mode returns empty values.
		if ( $this->has_empty_translations( $translated_strings, $translations ) ) {
			$payload['format'] = 'text';
			$response          = $this->request( $payload );

			if ( is_wp_error( $response ) ) {
				$this->store_debug(
					array(
						'stage'   => 'retry-text-error',
						'payload' => $payload,
						'error'   => array(
							'code'    => $response->get_error_code(),
							'message' => $response->get_error_message(),
						),
					)
				);
				return $response;
			}

			$translated_strings = $this->extract_translations( $response );
		}

		if ( empty( $translated_strings ) ) {
			return new WP_Error( 'pll_langbly_no_translation', __( 'Langbly non ha restituito alcuna traduzione.', 'polylang-pro' ) );
		}

		if ( count( $translated_strings ) !== count( $translations->entries ) ) {
			return new WP_Error( 'pll_langbly_incomplete_response', __( 'La risposta di Langbly e incompleta.', 'polylang-pro' ) );
		}

		if ( $this->has_empty_translations( $translated_strings, $translations ) ) {
			$this->store_debug(
				array(
					'stage'               => 'empty-translations',
					'payload'             => $payload,
					'translated_strings'  => $translated_strings,
					'source_entries'      => $this->get_source_entries( $translations ),
				)
			);
			return new WP_Error( 'pll_langbly_empty_translation', __( 'Langbly ha restituito traduzioni vuote.', 'polylang-pro' ) );
		}

		$this->store_debug(
			array(
				'stage'              => 'translate-success',
				'payload'            => $payload,
				'translated_strings' => $translated_strings,
				'source_entries'     => $this->get_source_entries( $translations ),
			)
		);

		foreach ( $translations->entries as &$entry ) {
			$entry->translations = array( array_shift( $translated_strings ) );
		}

		return $translations;
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_api_key_valid(): WP_Error {
		if ( empty( $this->api_key ) ) {
			return new WP_Error( 'pll_langbly_authentication_failure', __( 'Compila il campo API key di Langbly.', 'polylang-pro' ) );
		}

		$result = $this->request(
			array(
				'q'      => array( 'Hello world' ),
				'key'    => $this->api_key,
				'source' => 'en',
				'target' => 'it',
				'format' => 'text',
			)
		);

		return is_wp_error( $result ) ? $result : new WP_Error();
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_usage() {
		return new WP_Error( 'pll_langbly_usage_unavailable', __( 'Le informazioni di utilizzo non sono disponibili per Langbly.', 'polylang-pro' ) );
	}

	/**
	 * Performs an API request.
	 *
	 * @param array<string, mixed> $payload Request body.
	 * @return array<string, mixed>|WP_Error
	 */
	private function request( array $payload ) {
		if ( empty( $this->api_key ) ) {
			return new WP_Error( 'pll_langbly_authentication_failure', __( 'Compila il campo API key di Langbly.', 'polylang-pro' ) );
		}

		$response = wp_remote_post(
			self::ROUTE,
			array(
				'timeout' => 20,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'X-API-Key'     => $this->api_key,
					'Authorization' => 'Bearer ' . $this->api_key,
				),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->store_debug(
				array(
					'stage'   => 'request-wp-error',
					'payload' => $payload,
					'error'   => array(
						'code'    => $response->get_error_code(),
						'message' => $response->get_error_message(),
					),
				)
			);
			return new WP_Error( 'pll_langbly_unavailable', $response->get_error_message() );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$raw_body = wp_remote_retrieve_body( $response );
		$body     = json_decode( $raw_body, true );

		$this->store_debug(
			array(
				'stage'    => 'request-response',
				'payload'  => $payload,
				'status'   => $status,
				'raw_body' => $raw_body,
				'body'     => $body,
			)
		);

		if ( 200 === $status && is_array( $body ) ) {
			return $body;
		}

		$message = __( 'Langbly non e al momento disponibile.', 'polylang-pro' );

		if ( is_array( $body ) && ! empty( $body['error']['message'] ) && is_string( $body['error']['message'] ) ) {
			$message = wp_strip_all_tags( $body['error']['message'] );
		}

		$error_code = in_array( $status, array( 401, 403 ), true ) ? 'pll_langbly_authentication_failure' : 'pll_langbly_unavailable';

		return new WP_Error( $error_code, $message );
	}

	/**
	 * Stores debug information for the current user.
	 *
	 * @param array<string, mixed> $data Debug payload.
	 * @return void
	 */
	private function store_debug( array $data ): void {
		$user_id = get_current_user_id();

		if ( $user_id <= 0 ) {
			return;
		}

		set_transient(
			self::DEBUG_TRANSIENT_PREFIX . $user_id,
			$data,
			10 * MINUTE_IN_SECONDS
		);
	}

	/**
	 * Renders the last Langbly debug payload in admin.
	 *
	 * @return void
	 */
	public function render_debug_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$user_id = get_current_user_id();
		$debug   = get_transient( self::DEBUG_TRANSIENT_PREFIX . $user_id );

		if ( empty( $debug ) || ! is_array( $debug ) ) {
			return;
		}

		delete_transient( self::DEBUG_TRANSIENT_PREFIX . $user_id );

		$json = wp_json_encode( $debug, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		?>
		<div class="notice notice-warning">
			<p><strong>Langbly debug</strong></p>
			<pre style="white-space: pre-wrap; max-height: 420px; overflow: auto;"><?php echo esc_html( (string) $json ); ?></pre>
		</div>
		<?php
	}

	/**
	 * Returns source entries in a readable debug structure.
	 *
	 * @param Translations $translations Source translations object.
	 * @return array<int, array<string, string>>
	 */
	private function get_source_entries( Translations $translations ): array {
		$entries = array();

		foreach ( $translations->entries as $entry ) {
			$entries[] = array(
				'singular' => (string) $entry->singular,
				'context'  => (string) $entry->context,
			);
		}

		return $entries;
	}

	/**
	 * Extracts translated strings from a Langbly response.
	 *
	 * @param array<string, mixed> $response API response.
	 * @return string[]
	 */
	private function extract_translations( array $response ): array {
		if ( empty( $response['data']['translations'] ) || ! is_array( $response['data']['translations'] ) ) {
			return array();
		}

		$translated_strings = array();

		foreach ( $response['data']['translations'] as $translation ) {
			if ( isset( $translation['translatedText'] ) && is_string( $translation['translatedText'] ) ) {
				$translated_strings[] = $translation['translatedText'];
			}
		}

		return $translated_strings;
	}

	/**
	 * Detects whether at least one non-empty source string received an empty translation.
	 *
	 * @param string[]     $translated_strings Extracted translated strings.
	 * @param Translations $translations       Original translations object.
	 * @return bool
	 */
	private function has_empty_translations( array $translated_strings, Translations $translations ): bool {
		if ( count( $translated_strings ) !== count( $translations->entries ) ) {
			return false;
		}

		$index = 0;

		foreach ( $translations->entries as $entry ) {
			$source = trim( (string) $entry->singular );
			$target = trim( (string) $translated_strings[ $index ] );

			if ( '' !== $source && '' === $target ) {
				return true;
			}

			++$index;
		}

		return false;
	}
}
