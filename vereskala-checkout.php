<?php
/**
 * Plugin Name:       تسویه‌حساب ورسکالا (Vereskala Checkout)
 * Description:       برگهٔ تسویه‌حساب فشرده، هزینهٔ حمل پویا (پیک اصفهان بر پایهٔ فاصله تا محل نشانی ذخیره‌شده در ورسکونتو، سایر شهرها بر پایهٔ وزن)، شیوه‌های گسیل ویژه و انتخاب زمان گسیل برای خریداران اصفهان. جایگزین بخش حمل‌ونقل functions.php قالب فرزند.
 * Version:           1.8.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Vereskala
 * Text Domain:       vereskala-checkout
 * WC requires at least: 8.0
 *
 * @package VereskalaCheckout
 */

defined( 'ABSPATH' ) || exit;

define( 'VPC_VERSION', '1.8.0' );
define( 'VPC_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-vpc-core.php';
require_once __DIR__ . '/includes/class-vpc-settings.php';
require_once __DIR__ . '/includes/class-vpc-shipping.php';
require_once __DIR__ . '/includes/class-vpc-checkout.php';
require_once __DIR__ . '/includes/class-vpc-info.php';
require_once __DIR__ . '/includes/class-vpc-pay.php';
require_once __DIR__ . '/includes/class-vpc-supply.php';
require_once __DIR__ . '/includes/class-vpc-products.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			// این افزونه برای تسویه‌حساب کلاسیک (شورت‌کد) ساخته شده است.
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, false );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		VPC_Settings::init();
		VPC_Shipping::init();
		VPC_Checkout::init();
		VPC_Info::init();
		VPC_Pay::init();
		VPC_Supply::init();
		VPC_Products::init();
	},
	20
);

register_activation_hook(
	__FILE__,
	static function () {
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
	}
);
