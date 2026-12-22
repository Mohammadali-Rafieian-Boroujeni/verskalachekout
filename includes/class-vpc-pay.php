<?php
/**
 * پرداخت دوبارهٔ سفارش (برگهٔ order-pay) با «درگاه‌های بدون ارسال رایگان».
 *
 * هزینهٔ ارسال هنگام ثبت سفارش ثابت می‌شود؛ پس سفارشی که با درگاه دیگری رایگان ثبت شده بود، بعداً با
 * ترب‌پی هم رایگان پرداخت می‌شد. اکنون هنگام ثبت، هزینهٔ عادی همان سبد کنار سفارش نگه داشته می‌شود و
 * با رفتن به درگاه محدود به سفارش افزوده و با برگشتن از آن برداشته می‌شود. خریدار همیشه مبلغ تازه را
 * می‌بیند و خودش دوباره پرداخت را می‌زند؛ هیچ‌گاه مبلغی بیش از آنچه دیده فرستاده نمی‌شود.
 *
 * هزینهٔ عادی از همان فیلترهای حمل می‌آید، پس ارسال رایگان باشگاه و «خانه اصفهان» رایگان می‌ماند.
 *
 * @package VereskalaCheckout
 */

defined( 'ABSPATH' ) || exit;

final class VPC_Pay {

	const META_RATE = '_vpc_nofree_rate'; // [شناسه، نام، هزینه] نرخ عادی.
	const META_ORIG = '_vpc_nofree_orig'; // [نام، شناسهٔ روش، هزینه] پیش از افزودن؛ بودنش یعنی افزوده شده است.
	const PACKAGE   = 'vpc_nofree';       // کلید نشست جدا، تا نرخ‌های خود سبد دست نخورد.

	public static function init() {
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'remember' ), 25 );
		add_action( 'woocommerce_before_pay_action', array( __CLASS__, 'before_pay' ) );
		add_filter( 'woocommerce_gateway_description', array( __CLASS__, 'note' ), 21, 2 );
	}

	private static function blocks( $gateway ) {
		return VPC_Core::gateway_blocks_free( $gateway, VPC_Settings::nofree_gateways() );
	}

	private static function shipping_item( $order ) {
		$items = $order->get_items( 'shipping' );
		return 1 === count( $items ) ? reset( $items ) : null;
	}

	/** هنگام ثبت سفارش: اگر ارسال رایگان همگانی گرفته، هزینهٔ عادی را نگه دار. */
	public static function remember( $order ) {
		// سفارش نیمه‌کاره ممکن است از سر گرفته شده باشد.
		$order->delete_meta_data( self::META_RATE );
		$order->delete_meta_data( self::META_ORIG );

		if ( self::blocks( $order->get_payment_method() ) || ! VPC_Settings::nofree_gateways() || ! WC()->cart || ! WC()->session ) {
			return;
		}
		$packages = WC()->cart->get_shipping_packages();
		$item     = self::shipping_item( $order );
		$chosen   = (array) WC()->session->get( 'chosen_shipping_methods' );
		if ( ! $item || 1 !== count( $packages ) || (float) $item->get_total() > 0 ) {
			return;
		}
		$package               = reset( $packages );
		$package['vpc_nofree'] = 1;
		$package               = WC()->shipping()->calculate_shipping_for_package( $package, self::PACKAGE );
		$rates                 = array();
		foreach ( ! empty( $package['rates'] ) ? $package['rates'] : array() as $id => $rate ) {
			$rates[] = array( (string) $id, $rate->get_label(), (float) $rate->get_cost() );
		}
		$normal = VPC_Core::normal_rate( (string) reset( $chosen ), $rates );
		if ( $normal ) {
			$order->update_meta_data( self::META_RATE, $normal );
		}
	}

	/** پیش از پرداخت: مبلغ سفارش را با درگاه انتخاب‌شده هماهنگ کن؛ اگر عوض شد، به خریدار نشان بده. */
	public static function before_pay( $order ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce را ووکامرس بررسی کرده است.
		$gateway = isset( $_POST['payment_method'] ) ? wc_clean( wp_unslash( $_POST['payment_method'] ) ) : '';
		if ( ! is_string( $gateway ) || '' === $gateway ) {
			return;
		}
		$message = self::sync( $order, $gateway );
		if ( '' === $message ) {
			return;
		}
		if ( WC()->session ) {
			WC()->session->set( 'chosen_payment_method', $gateway );
		}
		wc_add_notice( $message, 'notice' );
		wp_safe_redirect( $order->get_checkout_payment_url() );
		exit;
	}

	/**
	 * @return string پیام برای خریدار؛ خالی = مبلغ عوض نشد.
	 */
	public static function sync( $order, $gateway ) {
		$rate = $order->get_meta( self::META_RATE );
		$orig = $order->get_meta( self::META_ORIG );
		$item = self::shipping_item( $order );
		$on   = is_array( $orig ) && 3 === count( $orig );
		if ( ! $item || ! is_array( $rate ) || 3 !== count( $rate ) || self::blocks( $gateway ) === $on ) {
			return '';
		}

		if ( $on ) {
			$order->delete_meta_data( self::META_ORIG );
			self::reprice( $order, $item, $orig[0], $orig[1], (float) $orig[2] );
			$order->add_order_note( 'ورسکالا: با تغییر درگاه، ارسال این سفارش دوباره رایگان شد.' );
			return 'با این روش پرداخت، ارسال رایگان است و مبلغ سپارش به‌روز شد. برای پرداخت، دوباره دکمهٔ پرداخت را بزنید.';
		}

		$order->update_meta_data( self::META_ORIG, array( $item->get_method_title(), $item->get_method_id(), (float) $item->get_total() ) );
		self::reprice( $order, $item, $rate[1], 'manual', (float) $rate[2] );
		$order->add_order_note( 'ورسکالا: ارسال رایگان همگانی شامل درگاه انتخاب‌شده نیست؛ هزینهٔ ارسال ' . VPC_Core::money( $rate[2] ) . ' افزوده شد.' );
		return 'ارسال رایگان همگانی شامل این روش پرداخت نمی‌شود؛ ' . VPC_Core::money( $rate[2] ) . ' هزینهٔ ارسال به سپارش افزوده شد. اگر موافقید دوباره دکمهٔ پرداخت را بزنید، یا روش پرداخت دیگری برگزینید.';
	}

	/** فقط اختلاف هزینهٔ ارسال به جمع افزوده می‌شود؛ تخفیف، کیف پول و ردیف‌های دیگر دوباره حساب نمی‌شوند. */
	private static function reprice( $order, $item, $title, $method_id, $cost ) {
		$delta = $cost - (float) $item->get_total();
		$item->set_method_title( $title );
		$item->set_method_id( $method_id );
		$item->set_total( $cost );
		$item->save();
		$order->set_shipping_total( (float) $order->get_shipping_total() + $delta );
		$order->set_total( (float) $order->get_total() + $delta );
		$order->save();
	}

	/** در برگهٔ پرداخت سفارش، مبلغی که افزوده می‌شود از پیش زیر درگاه نوشته شود. */
	public static function note( $description, $gateway_id ) {
		if ( ! is_wc_endpoint_url( 'order-pay' ) || ! self::blocks( (string) $gateway_id ) ) {
			return $description;
		}
		$order = wc_get_order( absint( get_query_var( 'order-pay' ) ) );
		$rate  = $order ? $order->get_meta( self::META_RATE ) : '';
		if ( ! is_array( $rate ) || 3 !== count( $rate ) || $order->get_meta( self::META_ORIG ) ) {
			return $description;
		}
		return $description . '<p class="vpc-nofree-note">' . esc_html( 'با این روش ' . VPC_Core::money( $rate[2] ) . ' هزینهٔ ارسال به سپارش افزوده می‌شود.' ) . '</p>';
	}
}
