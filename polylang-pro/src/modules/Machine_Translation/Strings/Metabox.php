<?php
/**
 * @package Polylang Pro
 */

namespace WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Strings;

use PLL_Model;
use PLL_Settings;
use PLL_Admin_Base;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Clients\Client_Interface;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Strings\Action;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Services\Service_Interface;

/**
 * Class to manage machine translation metabox for strings translations.
 *
 * @since 3.7
 */
class Metabox {
	/**
	 * @var PLL_Model
	 */
	private $model;

	/**
	 * @var Action
	 */
	private $action;

	/**
	 * Constructor
	 *
	 * @since 3.7
	 *
	 * @param PLL_Settings          $polylang Instance of Polylang main object for settings page.
	 * @param Service_Interface     $service  Instance of the machine translation service.
	 * @param Client_Interface|null $client   Optional chained client used for fallback.
	 */
	public function __construct( PLL_Settings $polylang, Service_Interface $service, Client_Interface $client = null ) {
		$this->model  = $polylang->model;
		$this->action = new Action( $polylang, $service, $client );
	}

	/**
	 * Initializes the machine translations metabox.
	 *
	 * @since 3.7
	 *
	 * @return self Instance of the current class.
	 */
	public function init(): self {
		add_action( 'load-' . PLL_Admin_Base::get_screen_id( 'strings' ), array( $this, 'add' ) );

		/*
		 * See the hook `mlang_action_{$action}` in `PLL_Settings::handle_actions()`.
		 */
		add_action(
			'mlang_action_machine-translations',
			array( $this->action, 'validate_form' )
		);

		return $this;
	}

	/**
	 * Adds the machine translation metabox.
	 *
	 * @since 3.7
	 *
	 * @return void
	 */
	public function add() {
		if ( empty( $this->model->languages->filter( 'translator' )->filter( 'hide_default' )->get_list() ) ) {
			return;
		}
		add_meta_box(
			'pll-machine-strings-translations',
			__( 'Traduzioni automatiche', 'polylang-pro' ),
			array( $this, 'render' ),
			PLL_Admin_Base::get_screen_id( 'strings' ),
			'normal'
		);
	}

	/**
	 * Renders the machine translation metabox.
	 *
	 * @since 3.7
	 *
	 * @return void
	 */
	public function render() {
		$model = $this->model;
		include POLYLANG_PRO_DIR . '/src/modules/Machine_Translation/Views/string-form.php';
	}
}
