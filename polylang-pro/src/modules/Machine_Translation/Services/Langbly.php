<?php
/**
 * @package Polylang-Pro
 */

namespace WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Services;

defined( 'ABSPATH' ) || exit;

use PLL_Language;
use PLL_Model;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Clients\Client_Interface;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Clients\Langbly as Client;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Settings\Langbly as Settings;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Settings\Settings_Interface;

/**
 * Machine translation service: Langbly.
 */
class Langbly implements Service_Interface {
	/**
	 * Service's options.
	 *
	 * @var array{api_key: string}
	 */
	private $service_options;

	/**
	 * Polylang's model.
	 *
	 * @var PLL_Model
	 */
	private $model;

	/**
	 * Constructor.
	 *
	 * @param array     $options Service options.
	 * @param PLL_Model $model   Polylang's model.
	 */
	public function __construct( array $options, PLL_Model $model ) {
		$this->service_options = array_merge(
			array(
				'api_key' => '',
			),
			$options
		);
		$this->model = $model;
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_active(): bool {
		return ! empty( $this->service_options['api_key'] );
	}

	/**
	 * {@inheritdoc}
	 */
	public static function get_slug(): string {
		return 'langbly';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name(): string {
		return 'Langbly';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_icon_properties(): array {
		return array(
			'width'   => '20',
			'height'  => '20',
			'xmlns'   => 'http://www.w3.org/2000/svg',
			'viewBox' => '0 0 20 20',
			'path_d'  => 'M4 3h2v12h7v2H4zm4 0h8v2h-6v3h5v2h-5v3h6v2H8z',
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_icon(): string {
		$icon_properties = $this->get_icon_properties();
		return sprintf(
			'<svg width="%s" height="%s" xmlns="%s" viewBox="%s"><path d="%s"/></svg>',
			$icon_properties['width'],
			$icon_properties['height'],
			$icon_properties['xmlns'],
			$icon_properties['viewBox'],
			$icon_properties['path_d']
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_client(): Client_Interface {
		return new Client( $this->service_options );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_settings( string $input_base_name ): Settings_Interface {
		return new Settings( $input_base_name, $this->service_options, $this, $this->model );
	}

	/**
	 * {@inheritdoc}
	 */
	public static function get_option_schema(): array {
		return array(
			'api_key' => array(
				'type' => 'string',
			),
		);
	}

	/**
	 * Returns the machine translation target code.
	 *
	 * @param PLL_Language $language Language to convert.
	 * @return string
	 */
	public static function get_target_code( PLL_Language $language ): string {
		if ( ! empty( $language->slug ) && preg_match( '/^[a-z]{2,3}$/i', $language->slug ) ) {
			return strtolower( $language->slug );
		}

		if ( ! empty( $language->locale ) ) {
			return strtolower( explode( '_', $language->locale )[0] );
		}

		return '';
	}

	/**
	 * Returns the machine translation source code.
	 *
	 * @param PLL_Language $language Language to convert.
	 * @return string
	 */
	public static function get_source_code( PLL_Language $language ): string {
		return static::get_target_code( $language );
	}
}
