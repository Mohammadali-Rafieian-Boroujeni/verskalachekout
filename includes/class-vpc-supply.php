<?php
/**
 * زمان تأمین: کالاهایی که از جای دیگری تهیه می‌شوند و دیرتر به چرخهٔ گسیل می‌رسند.
 *
 * بازه (کمینه و بیشینهٔ روز) روی محصول نگه داشته می‌شود و برای همهٔ گونه‌های آن است. در برگهٔ محصول، سبد،
 * تسویه‌حساب و سپارش نمایش داده می‌شود و بازه‌های پیک اصفهان پس از بیشترین زمان تأمینِ سبد آغاز می‌شوند.
 *
 * @package VereskalaCheckout
 */

defined( 'ABSPATH' ) || exit;

final class VPC_Supply {

	const META_MIN = '_vpc_supply_min';
	const META_MAX = '_vpc_supply_max';

	public static function init() {
		// پیشخوان: برگهٔ ویرایش محصول.
		add_action( 'woocommerce_product_options_shipping', array( __CLASS__, 'product_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product' ) );

		// فروشگاه.
		add_action( 'woocommerce_before_add_to_cart_form', array( __CLASS__, 'product_note' ) );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 20, 2 );
		add_action( 'woocommerce_review_order_after_cart_contents', array( __CLASS__, 'checkout_row' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'styles' ), 20 );

		// سپارش.
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'line_item' ), 20, 3 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_to_order' ), 21 );
		add_filter( 'woocommerce_get_order_item_totals', array( __CLASS__, 'order_row' ), 21, 2 );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'admin_box' ), 9 );
	}

	/**
	 * بازهٔ تأمین محصول (گونه‌ها از محصول مادر می‌خوانند).
	 *
	 * @param WC_Product|mixed $product محصول.
	 * @return int[]|null [کمینه، بیشینه]
	 */
	public static function days( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return null;
		}
		$id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
		return VPC_Core::clean_supply( get_post_meta( $id, self::META_MIN, true ), get_post_meta( $id, self::META_MAX, true ) );
	}

	/** بازهٔ همهٔ سبد: دیرترین کالا تعیین‌کننده است. */
	public static function cart_days() {
		$list = array();
		if ( function_exists( 'WC' ) && WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $item ) {
				$list[] = self::days( isset( $item['data'] ) ? $item['data'] : null );
			}
		}
		return VPC_Core::merge_supply( $list );
	}

	/* ------------------------------------------------------------------ */
	/* محصول                                                               */
	/* ------------------------------------------------------------------ */

	public static function product_fields() {
		global $product_object;
		$d = self::days( $product_object );
		echo '</div><div class="options_group">';
		foreach ( array( array( 'vpc_supply_min', 'زمان تأمین: کمینه (روز)', 0 ), array( 'vpc_supply_max', 'زمان تأمین: بیشینه (روز)', 1 ) ) as $f ) {
			woocommerce_wp_text_input(
				array(
					'id'                => $f[0],
					'label'             => $f[1],
					'value'             => $d ? $d[ $f[2] ] : '',
					'type'              => 'number',
					'custom_attributes' => array( 'min' => '0', 'max' => (string) VPC_Core::SUPPLY_LIMIT, 'step' => '1' ),
					'desc_tip'          => true,
					'description'       => 'برای کالایی که از جای دیگری تهیه می‌شود. مثلاً ۳ و ۵. خالی = آمادهٔ گسیل.',
				)
			);
		}
	}

	public static function save_product( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce را ووکامرس بررسی کرده است.
		if ( ! isset( $_POST['vpc_supply_min'], $_POST['vpc_supply_max'] ) ) {
			return;
		}
		self::set( $product, VPC_Core::clean_supply( wc_clean( wp_unslash( $_POST['vpc_supply_min'] ) ), wc_clean( wp_unslash( $_POST['vpc_supply_max'] ) ) ) );
		// phpcs:enable
	}

	/** نوشتن روی شیء محصول؛ ذخیره با فراخواننده است. */
	public static function set( $product, $days ) {
		if ( $days ) {
			$product->update_meta_data( self::META_MIN, $days[0] );
			$product->update_meta_data( self::META_MAX, $days[1] );
		} else {
			$product->delete_meta_data( self::META_MIN );
			$product->delete_meta_data( self::META_MAX );
		}
	}

	private static function text( $key, $days ) {
		return trim( str_replace( '{days}', VPC_Core::supply_label( $days ), (string) VPC_Settings::get( $key ) ) );
	}

	public static function product_note() {
		global $product;
		$d = self::days( $product );
		$t = $d ? self::text( 'vpc_supply_product_text', $d ) : '';
		if ( '' !== $t ) {
			echo '<p class="vpc-supply"><span aria-hidden="true">🕒</span> ' . esc_html( $t ) . '</p>';
		}
	}

	/* ------------------------------------------------------------------ */
	/* سبد و تسویه‌حساب                                                     */
	/* ------------------------------------------------------------------ */

	public static function item_data( $data, $cart_item ) {
		$d = self::days( isset( $cart_item['data'] ) ? $cart_item['data'] : null );
		if ( $d ) {
			$data[] = array( 'key' => 'زمان تأمین', 'value' => VPC_Core::supply_label( $d ) );
		}
		return $data;
	}

	/** ردیف خلاصه در جدول سپارش؛ با هر بازمحاسبه تازه می‌شود. */
	public static function checkout_row() {
		$d = self::cart_days();
		$t = $d ? self::text( 'vpc_supply_cart_text', $d ) : '';
		if ( '' !== $t ) {
			echo '<tr class="vpc-supply-row"><td colspan="2"><p class="vpc-supply"><span aria-hidden="true">🕒</span> ' . esc_html( $t ) . '</p></td></tr>';
		}
	}

	public static function styles() {
		if ( ! is_product() && ! is_checkout() ) {
			return;
		}
		wp_register_style( 'vpc-supply', false, array(), VPC_VERSION );
		wp_enqueue_style( 'vpc-supply' );
		wp_add_inline_style( 'vpc-supply', '.vpc-supply{margin:0 0 14px;padding:10px 12px;border:1px solid #f0d9a8;border-radius:10px;background:#fffaf0;color:#7a4b00;font-size:13.5px;line-height:1.8}.vpc-supply-row .vpc-supply{margin:4px 0;text-align:start}' );
	}

	/* ------------------------------------------------------------------ */
	/* سپارش                                                               */
	/* ------------------------------------------------------------------ */

	/** کنار نام کالا در سپارش، رایانامه و پیشخوان. */
	public static function line_item( $item, $cart_item_key, $values ) {
		$d = self::days( isset( $values['data'] ) ? $values['data'] : null );
		if ( $d ) {
			$item->add_meta_data( 'زمان تأمین', VPC_Core::supply_label( $d ), true );
		}
	}

	public static function save_to_order( $order ) {
		$order->delete_meta_data( '_vpc_supply_label' );
		$order->delete_meta_data( '_vpc_supply_until' );
		$d = self::cart_days();
		if ( $d ) {
			$now   = new DateTimeImmutable( 'now', wp_timezone() );
			$until = $now->setTime( 0, 0 )->modify( '+' . $d[1] . ' days' );
			$order->update_meta_data( '_vpc_supply_label', VPC_Core::supply_label( $d ) );
			$order->update_meta_data( '_vpc_supply_until', $until->format( 'Y-m-d' ) );
		}
	}

	public static function order_row( $rows, $order ) {
		$label = (string) $order->get_meta( '_vpc_supply_label' );
		if ( '' !== $label ) {
			$rows['vpc_supply'] = array( 'label' => 'زمان تأمین:', 'value' => esc_html( $label ) );
		}
		return $rows;
	}

	public static function admin_box( $order ) {
		$label = (string) $order->get_meta( '_vpc_supply_label' );
		if ( '' === $label ) {
			return;
		}
		echo '<div style="margin-top:12px;padding:10px;border:1px solid #f0d9a8;border-radius:6px;background:#fffaf0"><p style="margin:0"><strong>زمان تأمین:</strong> ' . esc_html( $label );
		$until = strtotime( (string) $order->get_meta( '_vpc_supply_until' ) . ' 12:00 UTC' );
		if ( $until ) {
			echo ' — آماده تا ' . esc_html( VPC_Core::jalali_date( gmdate( 'Y-m-d', $until ) ) );
		}
		echo '</p></div>';
	}
}
