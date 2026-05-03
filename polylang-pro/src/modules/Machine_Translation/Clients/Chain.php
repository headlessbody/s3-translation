<?php
/**
 * @package Polylang Pro
 */

namespace WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Clients;

use PLL_Language;
use Translations;
use WP_Error;

/**
 * Chains multiple translation clients and falls back to the next one on error.
 */
class Chain implements Client_Interface {
	/**
	 * Ordered list of clients to try.
	 *
	 * @var Client_Interface[]
	 */
	private $clients;

	/**
	 * Constructor.
	 *
	 * @param Client_Interface[] $clients Ordered list of clients.
	 */
	public function __construct( array $clients ) {
		$this->clients = array_values(
			array_filter(
				$clients,
				function ( $client ) {
					return $client instanceof Client_Interface;
				}
			)
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function translate( Translations $translations, PLL_Language $target_language, $source_language = null ) {
		$last_error = new WP_Error(
			'pll_machine_translation_no_client',
			__( 'No machine translation provider is configured.', 'polylang-pro' )
		);

		foreach ( $this->clients as $client ) {
			$candidate = $this->duplicate_translations( $translations );
			$result    = $client->translate( $candidate, $target_language, $source_language );

			if ( ! is_wp_error( $result ) ) {
				return $result;
			}

			$last_error = $result;
		}

		return $last_error;
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_api_key_valid(): WP_Error {
		if ( empty( $this->clients ) ) {
			return new WP_Error( 'pll_machine_translation_no_client', __( 'No machine translation provider is configured.', 'polylang-pro' ) );
		}

		return $this->clients[0]->is_api_key_valid();
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_usage() {
		if ( empty( $this->clients ) ) {
			return new WP_Error( 'pll_machine_translation_no_client', __( 'No machine translation provider is configured.', 'polylang-pro' ) );
		}

		return $this->clients[0]->get_usage();
	}

	/**
	 * Creates a deep copy of a `Translations` object for safe fallback retries.
	 *
	 * @param Translations $translations The source translations object.
	 * @return Translations
	 */
	private function duplicate_translations( Translations $translations ): Translations {
		$copy = unserialize( serialize( $translations ) );

		return $copy instanceof Translations ? $copy : $translations;
	}
}
