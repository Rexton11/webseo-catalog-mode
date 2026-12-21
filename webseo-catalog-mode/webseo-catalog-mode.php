<?php
/**
 * Plugin Name: WebSEO Catalog Mode — Режим каталога для WooCommerce
 * Description: Лёгкий режим каталога для WooCommerce: скрытие цен и кнопки «В корзину» для всех, гостей или товаров не в наличии, замена на текст или кнопку запроса цены, исключения по категориям и ролям, редирект с корзины и чекаута.
 * Version: 1.0.0
 * Author: Андрей Парфенович
 * Author URI: https://web-seo.by/
 * Plugin URI: https://web-seo.by/modules/
 * Text Domain: webseo-catalog-mode
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 9.8
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

defined( 'ABSPATH' ) || exit;

define( 'WEBSEO_CM_VERSION', '1.0.0' );
define( 'WEBSEO_CM_OPTION_KEY', 'webseo_catalog_mode_settings' );
define( 'WEBSEO_CM_PLUGIN_FILE', __FILE__ );
define( 'WEBSEO_CM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Return default plugin settings.
 *
 * @return array<string, mixed>
 */
function webseo_cm_get_defaults() {
	return array(
		'enabled'             => 0,
		'hide_price_mode'     => 'guests', // none | all | guests | outofstock
		'price_placeholder'   => 'Цена по запросу',
		'hide_cart_mode'      => 'all',    // none | all | guests | outofstock
		'show_cta_button'     => 1,
		'cta_button_text'     => 'Уточнить цену',
		'cta_button_url'      => '',
		'cta_button_new_tab'  => 0,
		'disable_checkout'    => 0,
		'redirect_target'     => 'shop',   // shop | home | custom
		'redirect_custom_url' => '',
		'excluded_categories' => array(),
		'excluded_roles'      => array( 'administrator' ),
	);
}

/**
 * Return merged plugin settings.
 *
 * @return array<string, mixed>
 */
function webseo_cm_get_settings() {
	$saved = get_option( WEBSEO_CM_OPTION_KEY, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, webseo_cm_get_defaults() );
}

/**
 * Declare WooCommerce HPOS (High-Performance Order Storage) compatibility.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				WEBSEO_CM_PLUGIN_FILE,
				true
			);
		}
	}
);

/**
 * Show admin notice if WooCommerce is inactive.
 */
function webseo_cm_missing_wc_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>';
	echo esc_html__( 'Плагин «WebSEO Catalog Mode» требует установленного и активированного WooCommerce.', 'webseo-catalog-mode' );
	echo '</p></div>';
}

/**
 * Core storefront catalog mode logic.
 */
final class WebSEO_Catalog_Mode_Frontend {

	/**
	 * Cached settings.
	 *
	 * @var array<string, mixed>
	 */
	private $settings;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->settings = webseo_cm_get_settings();

		if ( empty( $this->settings['enabled'] ) ) {
			return;
		}

		// Price visibility.
		add_filter( 'woocommerce_get_price_html', array( $this, 'filter_price_html' ), 99, 2 );
		add_filter( 'woocommerce_variable_sale_price_html', array( $this, 'filter_price_html' ), 99, 2 );
		add_filter( 'woocommerce_variable_price_html', array( $this, 'filter_price_html' ), 99, 2 );

		// Purchasability and add-to-cart buttons.
		add_filter( 'woocommerce_is_purchasable', array( $this, 'filter_purchasable' ), 99, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', array( $this, 'filter_purchasable' ), 99, 2 );
		add_filter( 'woocommerce_loop_add_to_cart_link', array( $this, 'filter_loop_add_to_cart_link' ), 99, 2 );
		add_action( 'woocommerce_single_product_summary', array( $this, 'maybe_render_single_cta' ), 31 );

		// Cart & Checkout redirect.
		add_action( 'template_redirect', array( $this, 'maybe_redirect_cart_checkout' ), 5 );

		// Lightweight inline styles for placeholder and CTA button.
		add_action( 'wp_head', array( $this, 'output_inline_styles' ), 50 );
	}

	/**
	 * Check whether the current user belongs to an excluded role.
	 *
	 * @return bool
	 */
	private function is_user_excluded() {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$excluded_roles = isset( $this->settings['excluded_roles'] ) && is_array( $this->settings['excluded_roles'] )
			? $this->settings['excluded_roles']
			: array();
		if ( empty( $excluded_roles ) ) {
			return false;
		}
		$user = wp_get_current_user();
		if ( ! $user || empty( $user->roles ) ) {
			return false;
		}
		return (bool) array_intersect( $excluded_roles, (array) $user->roles );
	}

	/**
	 * Check whether a product belongs to an excluded category.
	 *
	 * @param mixed $product Product object.
	 * @return bool
	 */
	private function is_product_excluded( $product ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return false;
		}
		$excluded_cats = isset( $this->settings['excluded_categories'] ) && is_array( $this->settings['excluded_categories'] )
			? array_map( 'absint', $this->settings['excluded_categories'] )
			: array();
		if ( empty( $excluded_cats ) ) {
			return false;
		}
		$product_id = (int) $product->get_id();
		if ( method_exists( $product, 'is_type' ) && $product->is_type( 'variation' ) && method_exists( $product, 'get_parent_id' ) ) {
			$parent_id = (int) $product->get_parent_id();
			if ( $parent_id > 0 ) {
				$product_id = $parent_id;
			}
		}
		$term_ids = wc_get_product_term_ids( $product_id, 'product_cat' );
		if ( empty( $term_ids ) ) {
			return false;
		}
		return (bool) array_intersect( $excluded_cats, array_map( 'absint', $term_ids ) );
	}

	/**
	 * Determine if a rule mode applies to the given product right now.
	 *
	 * @param string $mode    Mode: none | all | guests | outofstock.
	 * @param mixed  $product Product object.
	 * @return bool
	 */
	private function mode_applies( $mode, $product ) {
		if ( $this->is_user_excluded() || $this->is_product_excluded( $product ) ) {
			return false;
		}
		switch ( $mode ) {
			case 'all':
				return true;
			case 'guests':
				return ! is_user_logged_in();
			case 'outofstock':
				return is_object( $product ) && method_exists( $product, 'is_in_stock' ) && ! $product->is_in_stock();
			default:
				return false;
		}
	}

	/**
	 * Build safe CTA button HTML.
	 *
	 * @param bool $is_single Whether rendered on single product page.
	 * @return string
	 */
	private function get_cta_html( $is_single = false ) {
		if ( empty( $this->settings['show_cta_button'] ) ) {
			return '';
		}
		$text = trim( (string) $this->settings['cta_button_text'] );
		if ( '' === $text ) {
			return '';
		}
		$url = trim( (string) $this->settings['cta_button_url'] );
		if ( '' === $url ) {
			$url = home_url( '/' );
		}
		$class  = $is_single ? 'button alt webseo-cm-cta webseo-cm-cta--single' : 'button webseo-cm-cta webseo-cm-cta--loop';
		$target = ! empty( $this->settings['cta_button_new_tab'] ) ? ' target="_blank" rel="noopener noreferrer"' : '';

		return sprintf(
			'<a href="%s" class="%s"%s>%s</a>',
			esc_url( $url ),
			esc_attr( $class ),
			$target,
			esc_html( $text )
		);
	}

	/**
	 * Filter product price HTML.
	 *
	 * @param string $price_html Original HTML.
	 * @param mixed  $product    Product object.
	 * @return string
	 */
	public function filter_price_html( $price_html, $product ) {
		$mode = isset( $this->settings['hide_price_mode'] ) ? (string) $this->settings['hide_price_mode'] : 'none';
		if ( ! $this->mode_applies( $mode, $product ) ) {
			return $price_html;
		}
		$placeholder = trim( (string) $this->settings['price_placeholder'] );
		if ( '' === $placeholder ) {
			return '';
		}
		return '<span class="webseo-cm-price-placeholder">' . esc_html( $placeholder ) . '</span>';
	}

	/**
	 * Filter product purchasability.
	 *
	 * @param bool  $purchasable Current state.
	 * @param mixed $product     Product object.
	 * @return bool
	 */
	public function filter_purchasable( $purchasable, $product ) {
		$mode = isset( $this->settings['hide_cart_mode'] ) ? (string) $this->settings['hide_cart_mode'] : 'none';
		if ( $this->mode_applies( $mode, $product ) ) {
			return false;
		}
		return $purchasable;
	}

	/**
	 * Replace loop add-to-cart link when cart button is hidden.
	 *
	 * @param string $link    Original link HTML.
	 * @param mixed  $product Product object.
	 * @return string
	 */
	public function filter_loop_add_to_cart_link( $link, $product ) {
		$mode = isset( $this->settings['hide_cart_mode'] ) ? (string) $this->settings['hide_cart_mode'] : 'none';
		if ( ! $this->mode_applies( $mode, $product ) ) {
			return $link;
		}
		return $this->get_cta_html( false );
	}

	/**
	 * Render CTA button on single product page when product cannot be purchased.
	 */
	public function maybe_render_single_cta() {
		global $product;
		if ( ! is_object( $product ) ) {
			return;
		}
		$mode = isset( $this->settings['hide_cart_mode'] ) ? (string) $this->settings['hide_cart_mode'] : 'none';
		if ( ! $this->mode_applies( $mode, $product ) ) {
			return;
		}
		$cta = $this->get_cta_html( true );
		if ( '' !== $cta ) {
			echo '<div class="webseo-cm-cta-wrap">' . wp_kses_post( $cta ) . '</div>';
		}
	}

	/**
	 * Redirect visitors away from Cart and Checkout when disabled.
	 */
	public function maybe_redirect_cart_checkout() {
		if ( is_admin() || wp_doing_ajax() || $this->is_user_excluded() ) {
			return;
		}
		if ( empty( $this->settings['disable_checkout'] ) ) {
			return;
		}
		if ( ! function_exists( 'is_cart' ) || ! function_exists( 'is_checkout' ) ) {
			return;
		}
		if ( ! is_cart() && ! is_checkout() ) {
			return;
		}
		// Keep order-received accessible if an order was just created.
		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			return;
		}

		$target = isset( $this->settings['redirect_target'] ) ? (string) $this->settings['redirect_target'] : 'shop';
		if ( 'custom' === $target && ! empty( $this->settings['redirect_custom_url'] ) ) {
			$url = esc_url_raw( (string) $this->settings['redirect_custom_url'] );
		} elseif ( 'shop' === $target && function_exists( 'wc_get_page_permalink' ) ) {
			$url = wc_get_page_permalink( 'shop' );
		} else {
			$url = home_url( '/' );
		}

		if ( empty( $url ) ) {
			$url = home_url( '/' );
		}

		wp_safe_redirect( $url, 302 );
		exit;
	}

	/**
	 * Print minimal CSS for placeholder and CTA button.
	 */
	public function output_inline_styles() {
		if ( is_admin() ) {
			return;
		}
		echo '<style id="webseo-catalog-mode-css">.webseo-cm-price-placeholder{display:inline-block;font-weight:600;opacity:.88}.webseo-cm-cta-wrap{margin:14px 0}.webseo-cm-cta{display:inline-block;text-align:center}</style>' . "\n";
	}
}

/**
 * Add quick links on Plugins list screen.
 *
 * @param array<int, string> $links Existing links.
 * @return array<int, string>
 */
add_filter(
	'plugin_action_links_' . plugin_basename( WEBSEO_CM_PLUGIN_FILE ),
	static function ( $links ) {
		$settings_url = admin_url( 'admin.php?page=webseo-catalog-mode' );
		$custom_links = array(
			'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Настройки', 'webseo-catalog-mode' ) . '</a>',
			'<a href="' . esc_url( 'https://t.me/webseoby' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Поддержка (@webseoby)', 'webseo-catalog-mode' ) . '</a>',
		);
		return array_merge( $custom_links, $links );
	}
);

/**
 * Initialize plugin after plugins are loaded.
 */
add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', 'webseo_cm_missing_wc_notice' );
			return;
		}

		if ( is_admin() ) {
			require_once WEBSEO_CM_PLUGIN_DIR . 'includes/class-webseo-catalog-mode-admin.php';
			new WebSEO_Catalog_Mode_Admin();
		} else {
			new WebSEO_Catalog_Mode_Frontend();
		}
	}
);
