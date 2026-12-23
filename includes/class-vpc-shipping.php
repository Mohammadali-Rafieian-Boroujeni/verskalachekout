<?php
/**
 * نرخ‌های حمل، محل تحویل از نشانی ورسکونتو، زمان گسیل، اعتبارسنجی و ذخیره در سپارش.
 *
 * محل تحویل (برای هزینهٔ پیک بر پایهٔ فاصله) از نشانی ذخیره‌شدهٔ خریدار در ورسکونتو می‌آید:
 *   - گام انتخاب ارسال ورسکونتو آن را در نشست «vpc_pin» می‌گذارد؛
 *   - در برگهٔ تسویه‌حساب، فهرست «ارسال به نشانی ذخیره‌شده» (vkl_address_id) با هر بازمحاسبه فرستاده می‌شود
 *     و مختصات در سرور از نشانی‌های خود همان کاربر خوانده می‌شود، هرگز از درخواست.
 *
 * @package VereskalaCheckout
 */

defined( 'ABSPATH' ) || exit;

final class VPC_Shipping {

	const SESSION_PIN  = 'vpc_pin'; // همان کلیدی که VKL_Wc_Shipping_Step::VPC_PIN می‌نویسد.
	const SESSION_SLOT = 'vpc_slot';

	public static function init() {
		// اگر functions.php قدیمی هنوز سر جایش است، منطق تکراری‌اش را بردار.
		add_action( 'init', array( __CLASS__, 'remove_legacy' ), 99 );

		add_filter( 'woocommerce_cart_shipping_packages', array( __CLASS__, 'tag_packages' ) );
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'rates' ), 20, 2 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check_weight' ) );

		add_action( 'woocommerce_checkout_update_order_review', array( __CLASS__, 'capture_from_review' ) );
		add_action( 'woocommerce_checkout_process', array( __CLASS__, 'capture_from_post' ), 1 );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_to_order' ), 20, 2 );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'clear_session' ) );

		add_filter( 'woocommerce_get_order_item_totals', array( __CLASS__, 'order_totals_rows' ), 20, 2 );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'admin_box' ) );
	}

	public static function remove_legacy() {
		if ( function_exists( 'vereskala_dynamic_shipping_weight' ) ) {
			remove_filter( 'woocommerce_package_rates', 'vereskala_dynamic_shipping_weight', 20 );
		}
		if ( function_exists( 'vereskala_check_cart_weight_limit' ) ) {
			remove_action( 'woocommerce_check_cart_items', 'vereskala_check_cart_weight_limit' );
		}
	}

	/* ------------------------------------------------------------------ */
	/* نشست                                                                */
	/* ------------------------------------------------------------------ */

	private static function session() {
		return ( function_exists( 'WC' ) && WC()->session ) ? WC()->session : null;
	}

	/** محل تحویل [lat,lng] در نشست، یا null. (ورسکونتو هم این را می‌خواند.) */
	public static function pin() {
		$s = self::session();
		return VPC_Core::clean_pin( $s ? $s->get( self::SESSION_PIN ) : null );
	}

	/**
	 * محل نشانی ذخیره‌شدهٔ ورسکونتو — فقط از نشانی‌های همین کاربر.
	 *
	 * @param string $address_id شناسهٔ نشانی.
	 * @return array|null [lat,lng]
	 */
	public static function address_pin( $address_id ) {
		$address_id = (string) $address_id;
		if ( '' === $address_id || ! class_exists( 'VKL_Wc_Addresses' ) || ! is_user_logged_in() ) {
			return null;
		}
		$a = VKL_Wc_Addresses::find( get_current_user_id(), $address_id );
		if ( ! is_array( $a ) ) {
			return null;
		}
		return VPC_Core::clean_pin( array( isset( $a['lat'] ) ? $a['lat'] : '', isset( $a['lng'] ) ? $a['lng'] : '' ) );
	}

	private static function store( array $data ) {
		$s = self::session();
		if ( ! $s ) {
			return;
		}
		// فهرست نشانی‌های ورسکونتو در فرم هست: انتخاب «نشانی دیگری» ('') محل را پاک می‌کند.
		if ( array_key_exists( 'vkl_address_id', $data ) ) {
			$id = sanitize_key( wp_unslash( (string) $data['vkl_address_id'] ) );
			$s->set( self::SESSION_PIN, self::address_pin( $id ) );
		}
		if ( isset( $data['vpc_slot'] ) ) {
			$s->set( self::SESSION_SLOT, sanitize_text_field( wp_unslash( $data['vpc_slot'] ) ) );
		}
	}

	/** @param string $post_data رشتهٔ فرم از update_order_review. */
	public static function capture_from_review( $post_data ) {
		$data = array();
		parse_str( (string) $post_data, $data );
		self::store( $data );
	}

	public static function capture_from_post() {
		self::store( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- nonce را ووکامرس بررسی کرده است.
	}

	public static function clear_session() {
		$s = self::session();
		if ( $s ) {
			$s->set( self::SESSION_PIN, null );
			$s->set( self::SESSION_SLOT, null );
		}
	}

	/** محل تحویل و وضعیت درگاه در بسته تا هش بسته و نرخ کش‌شده با تغییر نشانی یا درگاه عوض شود. */
	public static function tag_packages( $packages ) {
		$pin    = self::pin();
		$nofree = self::gateway_blocks_free();
		foreach ( $packages as &$p ) {
			$p['vpc_pin']    = $pin ? $pin[0] . ',' . $pin[1] : '';
			$p['vpc_nofree'] = $nofree ? 1 : 0;
		}
		unset( $p );
		return $packages;
	}

	/* ------------------------------------------------------------------ */
	/* نرخ‌ها                                                               */
	/* ------------------------------------------------------------------ */

	/** درگاه انتخاب‌شده (نشست ووکامرس) ارسال رایگان را برمی‌دارد؟ */
	public static function gateway_blocks_free() {
		$s  = self::session();
		$gw = $s ? (string) $s->get( 'chosen_payment_method' ) : '';
		return VPC_Core::gateway_blocks_free( $gw, VPC_Settings::nofree_gateways() );
	}

	public static function weight_g( $items ) {
		$total = 0.0;
		foreach ( (array) $items as $item ) {
			if ( empty( $item['data'] ) || ! $item['data']->needs_shipping() ) {
				continue;
			}
			$total += (float) $item['data']->get_weight() * (int) $item['quantity'];
		}
		$grams = (float) wc_get_weight( $total, 'g' );
		return $grams > 0 ? $grams : 100.0;
	}

	public static function rates( $rates, $package ) {
		$dest = isset( $package['destination'] ) ? $package['destination'] : array();

		$has_free = false;
		$free     = array();
		$others   = array();
		foreach ( $rates as $id => $rate ) {
			if ( 'free_shipping' === $rate->get_method_id() ) {
				$has_free     = true;
				$free[ $id ] = $rate;
			} else {
				$others[ $id ] = $rate;
			}
		}

		// درگاه بدون ارسال رایگان: نرخ‌های free_shipping کنار می‌روند و هزینهٔ عادی حساب می‌شود.
		if ( $has_free && ! empty( $package['vpc_nofree'] ) ) {
			$has_free = false;
			$free     = array();
		}
		// روش‌های دیگرِ بی‌هزینه (نرخ ثابت صفر، افزونه‌های دیگر) هم برای این درگاه‌ها کنار می‌روند؛ دریافت حضوری می‌ماند.
		// ارسال رایگان باشگاه ورسکونتو بعداً (اولویت ۹۹۹) روی نرخ‌های عادی اعمال می‌شود و دست‌نخورده است.
		if ( ! empty( $package['vpc_nofree'] ) ) {
			foreach ( $others as $id => $rate ) {
				if ( (float) $rate->get_cost() <= 0 && ! in_array( $rate->get_method_id(), array( 'local_pickup', 'pickup_location' ), true ) ) {
					unset( $others[ $id ] );
				}
			}
		}

		$plan = VPC_Core::plan_rates(
			array(
				'city'     => isset( $dest['city'] ) ? $dest['city'] : '',
				'address'  => ( isset( $dest['city'] ) ? $dest['city'] : '' ) . ' ' . ( isset( $dest['address_1'] ) ? $dest['address_1'] : '' ) . ' ' . ( isset( $dest['address_2'] ) ? $dest['address_2'] : '' ),
				'weight_g' => self::weight_g( isset( $package['contents'] ) ? $package['contents'] : array() ),
				'has_free' => $has_free,
				'pin'      => empty( $package['vpc_pin'] ) ? null : explode( ',', (string) $package['vpc_pin'] ),
			),
			VPC_Settings::cfg()
		);

		switch ( $plan['mode'] ) {
			case 'keep_free':
				$out = $free;
				break;
			case 'none':
				return array();
			case 'replace':
				$out = array();
				break;
			default:
				$out = $others;
		}

		$extra = $plan['rates'];

		// قاعده‌های گسیل ویژه (دستهٔ کالا × شهر)، مثلاً «خوراکی در اصفهان: گسیل رایگان».
		$rules = VPC_Core::match_rules(
			VPC_Settings::rules(),
			array(
				'city'   => isset( $dest['city'] ) ? $dest['city'] : '',
				'items'  => self::item_cats( isset( $package['contents'] ) ? $package['contents'] : array() ),
				'nofree' => ! empty( $package['vpc_nofree'] ),
			)
		);
		if ( $rules['only'] ) {
			$out   = array();
			$extra = $rules['rates'];
		} else {
			$extra = array_merge( $rules['rates'], $extra );
		}

		foreach ( $extra as $r ) {
			// method_id «manual» مانند نسخهٔ قبلی در functions.php، برای سازگاری با افزونه‌های دیگر.
			$rate = new WC_Shipping_Rate( $r[0], $r[1], $r[2], array(), 'manual' );
			if ( isset( $r[3]['vpc_km'] ) ) {
				$rate->add_meta_data( 'فاصله (کیلومتر)', $r[3]['vpc_km'] );
			}
			$out[ $r[0] ] = $rate;
		}
		return $out;
	}

	/**
	 * دسته‌های هر کالای حمل‌شدنی، همراه با دسته‌های والد (تا زیردستهٔ «خوراکی» هم بخورد).
	 *
	 * @return array [ [cat_id, ...], ... ]
	 */
	public static function item_cats( $items ) {
		static $cache = array();
		$out = array();
		foreach ( (array) $items as $item ) {
			if ( empty( $item['data'] ) || ! $item['data']->needs_shipping() ) {
				continue;
			}
			$pid = ! empty( $item['product_id'] ) ? (int) $item['product_id'] : (int) $item['data']->get_id();
			if ( ! isset( $cache[ $pid ] ) ) {
				$ids = wc_get_product_term_ids( $pid, 'product_cat' );
				foreach ( $ids as $id ) {
					$ids = array_merge( $ids, get_ancestors( $id, 'product_cat', 'taxonomy' ) );
				}
				$cache[ $pid ] = array_values( array_unique( array_map( 'intval', $ids ) ) );
			}
			$out[] = $cache[ $pid ];
		}
		return $out;
	}

	public static function check_weight() {
		if ( ! WC()->cart ) {
			return;
		}
		$max = VPC_Settings::cfg()['max_weight_g'];
		if ( self::weight_g( WC()->cart->get_cart() ) > $max ) {
			wc_add_notice(
				sprintf( 'مشتری گرامی، وزن کل سپارش شما بیش از %s کیلو است. لطفاً برخی کالاها را حذف کرده و با یک سپارش جدید اقدام کنید.', VPC_Core::fa_digits( round( $max / 1000, 1 ) ) ),
				'error'
			);
		}
	}

	/* ------------------------------------------------------------------ */
	/* زمان گسیل                                                           */
	/* ------------------------------------------------------------------ */

	public static function slots() {
		static $list = null;
		if ( null === $list ) {
			$supply = VPC_Supply::cart_days();
			$list   = VPC_Core::build_slots(
				new DateTimeImmutable( 'now', wp_timezone() ),
				max( 1, (int) VPC_Settings::get( 'vpc_slot_days' ) ),
				VPC_Core::parse_slots( VPC_Settings::get( 'vpc_slots' ) ),
				VPC_Core::clean_closed_days( VPC_Settings::get( 'vpc_closed_days' ) ),
				(int) VPC_Core::latin_digits( VPC_Settings::get( 'vpc_slot_lead_min' ) ),
				$supply ? $supply[1] : 0
			);
		}
		return $list;
	}

	/** شناسهٔ نرخ پیکِ انتخاب‌شده (پیک عادی یا قاعدهٔ دارای زمان گسیل)، یا ''. */
	public static function chosen_courier_id() {
		$chosen = WC()->session ? (array) WC()->session->get( 'chosen_shipping_methods' ) : array();
		if ( isset( $_POST['shipping_method'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$chosen = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['shipping_method'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		foreach ( $chosen as $c ) {
			if ( 0 === strpos( (string) $c, VPC_Core::RATE_COURIER ) ) {
				return (string) $c;
			}
		}
		return '';
	}

	public static function chosen_is_courier() {
		return '' !== self::chosen_courier_id();
	}

	/* ------------------------------------------------------------------ */
	/* اعتبارسنجی و سپارش                                                   */
	/* ------------------------------------------------------------------ */

	private static function posted_slot() {
		return isset( $_POST['vpc_slot'] ) ? sanitize_text_field( wp_unslash( $_POST['vpc_slot'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- nonce را ووکامرس بررسی کرده است.
	}

	public static function validate( $data, $errors ) {
		if ( ! self::chosen_is_courier() ) {
			return;
		}
		if ( ! self::slots() ) {
			$errors->add( 'vpc_slot', 'فعلاً بازهٔ خالی برای گسیل با پیک نیست؛ دریافت از فروشگاه یا روش دیگری را برگزینید.' );
			return;
		}
		$slot = self::posted_slot();
		if ( '' === $slot ) {
			$errors->add( 'vpc_slot', 'زمان گسیل سپارش را برگزینید.' );
		} elseif ( '' === VPC_Core::slot_label( $slot, self::slots() ) ) {
			$errors->add( 'vpc_slot', 'بازهٔ انتخاب‌شده دیگر در دسترس نیست؛ لطفاً زمان دیگری برگزینید.' );
		}
	}

	/**
	 * @param WC_Order $order سپارش.
	 */
	public static function save_to_order( $order, $data ) {
		if ( ! self::chosen_is_courier() ) {
			return;
		}
		$pin = self::pin();
		if ( $pin ) {
			$order->update_meta_data( '_vpc_km', round( VPC_Core::road_km( $pin, VPC_Settings::cfg() ), 1 ) );
		}
		$slot  = self::posted_slot();
		$label = VPC_Core::slot_label( $slot, self::slots() );
		if ( $label ) {
			$order->update_meta_data( '_vpc_slot', $slot );
			$order->update_meta_data( '_vpc_slot_label', $label );
		}
	}

	/** ردیف «زمان گسیل» در برگهٔ سپاس، رایانامه و حساب کاربری. */
	public static function order_totals_rows( $rows, $order ) {
		$label = $order->get_meta( '_vpc_slot_label' );
		if ( ! $label ) {
			return $rows;
		}
		$new = array();
		foreach ( $rows as $k => $v ) {
			$new[ $k ] = $v;
			if ( 'shipping' === $k ) {
				$new['vpc_slot'] = array( 'label' => 'زمان گسیل:', 'value' => esc_html( $label ) );
			}
		}
		if ( ! isset( $new['vpc_slot'] ) ) {
			$new['vpc_slot'] = array( 'label' => 'زمان گسیل:', 'value' => esc_html( $label ) );
		}
		return $new;
	}

	/**
	 * زمان گسیل و فاصلهٔ برآوردی در پیشخوان سپارش (زیر نشانی حمل). پیوند نقشهٔ نشانی را ورسکونتو نشان می‌دهد؛
	 * سپارش‌های پیش از ۱.۴.۰ پیوند نقطهٔ تحویل خودشان را هم دارند.
	 */
	public static function admin_box( $order ) {
		$label = $order->get_meta( '_vpc_slot_label' );
		$km    = (string) $order->get_meta( '_vpc_km' );
		$lat   = $order->get_meta( '_vpc_lat' );
		$lng   = $order->get_meta( '_vpc_lng' );
		$pin   = '' !== (string) $lat && '' !== (string) $lng;
		if ( ! $label && ! $pin && '' === $km ) {
			return;
		}
		echo '<div class="vpc-admin" style="margin-top:12px;padding:10px;border:1px solid #dcdcde;border-radius:6px;background:#f6fbf7">';
		if ( $label ) {
			echo '<p style="margin:0"><strong>زمان گسیل:</strong> ' . esc_html( $label ) . '</p>';
		}
		if ( '' !== $km ) {
			echo '<p style="margin:6px 0 0"><strong>فاصلهٔ برآوردی:</strong> ' . esc_html( $km ) . ' کیلومتر</p>';
		}
		if ( $pin ) {
			$url = 'https://www.google.com/maps?q=' . rawurlencode( $lat . ',' . $lng );
			echo '<p style="margin:6px 0 0"><strong>نقطهٔ تحویل (سپارش قدیمی):</strong> <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $lat . ', ' . $lng ) . '</a></p>';
		}
		echo '</div>';
	}
}
