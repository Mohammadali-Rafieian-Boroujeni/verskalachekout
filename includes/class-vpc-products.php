<?php
/**
 * فهرست محصولات پیشخوان: ویرایش گروهی زمان فروش ویژه و زمان تأمین، فیلترها و ستون نمایش.
 *
 * @package VereskalaCheckout
 */

defined( 'ABSPATH' ) || exit;

final class VPC_Products {

	const NOTICE = 'vpc_bulk_result_';

	/** شمارش نتیجهٔ یک ویرایش گروهی. */
	private static $count = array();

	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'woocommerce_product_bulk_edit_end', array( __CLASS__, 'fields' ) );
		add_action( 'woocommerce_product_bulk_edit_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_filter( 'woocommerce_products_admin_list_table_filters', array( __CLASS__, 'filters' ) );
		add_filter( 'posts_clauses', array( __CLASS__, 'clauses' ), 20, 2 );
		add_filter( 'manage_edit-product_columns', array( __CLASS__, 'columns' ), 20 );
		add_action( 'admin_head-edit.php', array( __CLASS__, 'styles' ) );
		add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
	}

	/* ------------------------------------------------------------------ */
	/* ویرایش گروهی                                                        */
	/* ------------------------------------------------------------------ */

	public static function fields() {
		?>
		<div class="vpc-bulk">
			<strong>زمان فروش ویژه</strong>
			<select name="vpc_sale_action" aria-label="زمان فروش ویژه">
				<option value="">— بدون تغییر —</option>
				<option value="set">تنظیم تاریخ</option>
				<option value="clear">حذف تاریخ‌ها (بی‌پایان)</option>
			</select>
			<span>آغاز <input type="text" name="vpc_sale_from" aria-label="آغاز فروش ویژه" dir="ltr" placeholder="1405/10/05" autocomplete="off" size="11"></span>
			<span>پایان <input type="text" name="vpc_sale_to" aria-label="پایان فروش ویژه" dir="ltr" placeholder="1405/10/12" autocomplete="off" size="11"></span>
			<p class="description">تاریخ خورشیدی (یا میلادی). خانهٔ خالی = همان تاریخ قبلی. از آغازِ روز نخست تا پایانِ روز آخر. فقط برای کالاهای دارای قیمت فروش ویژه.</p>
		</div>
		<div class="vpc-bulk">
			<strong>زمان تأمین</strong>
			<select name="vpc_supply_action" aria-label="زمان تأمین">
				<option value="">— بدون تغییر —</option>
				<option value="set">تنظیم بازه</option>
				<option value="clear">حذف (آمادهٔ گسیل)</option>
			</select>
			<span>از <input type="text" inputmode="numeric" name="vpc_supply_from" aria-label="کمینهٔ روز" size="3"> تا <input type="text" inputmode="numeric" name="vpc_supply_to" aria-label="بیشینهٔ روز" size="3"> روز</span>
		</div>
		<?php
	}

	private static function req( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce و دسترسی را ووکامرس پیش از این هوک بررسی کرده است.
		return isset( $_REQUEST[ $key ] ) && is_string( $_REQUEST[ $key ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) ) : '';
	}

	private static function tally( $key ) {
		if ( ! self::$count ) {
			add_action( 'shutdown', array( __CLASS__, 'store_result' ) );
		}
		self::$count[ $key ] = ( isset( self::$count[ $key ] ) ? self::$count[ $key ] : 0 ) + 1;
	}

	/** @param WC_Product $product محصول (ووکامرس قیمت‌ها را پیش از این ذخیره کرده است). */
	public static function save( $product ) {
		$sale = self::req( 'vpc_sale_action' );
		if ( in_array( $sale, array( 'set', 'clear' ), true ) ) {
			self::tally( self::save_sale( $product, $sale ) );
		}

		$supply = self::req( 'vpc_supply_action' );
		if ( 'clear' === $supply ) {
			VPC_Supply::set( $product, null );
			$product->save();
			self::tally( 'supply_ok' );
		} elseif ( 'set' === $supply ) {
			$days = VPC_Core::clean_supply( self::req( 'vpc_supply_from' ), self::req( 'vpc_supply_to' ) );
			if ( $days ) {
				VPC_Supply::set( $product, $days );
				$product->save();
			}
			self::tally( $days ? 'supply_ok' : 'supply_bad' );
		}
	}

	/** @return string کلید شمارش. */
	private static function save_sale( $product, $action ) {
		$from = null;
		$to   = null;
		if ( 'set' === $action ) {
			$tz   = wp_timezone();
			$raw  = array( self::req( 'vpc_sale_from' ), self::req( 'vpc_sale_to' ) );
			$from = VPC_Core::parse_date( $raw[0], $tz, false );
			$to   = VPC_Core::parse_date( $raw[1], $tz, true );
			if ( ( '' !== $raw[0] && ! $from ) || ( '' !== $raw[1] && ! $to ) || ( ! $from && ! $to ) ) {
				return 'sale_bad';
			}
		}

		$targets = array( $product );
		if ( $product->is_type( 'variable' ) ) {
			$targets = array_filter( array_map( 'wc_get_product', $product->get_children() ) );
		}

		$changed = false;
		$has     = false;
		foreach ( $targets as $p ) {
			if ( '' === (string) $p->get_sale_price( 'edit' ) ) {
				continue;
			}
			$has = true;
			if ( 'clear' === $action ) {
				$p->set_date_on_sale_from( '' );
				$p->set_date_on_sale_to( '' );
			} else {
				$old_from = $p->get_date_on_sale_from( 'edit' );
				$old_to   = $p->get_date_on_sale_to( 'edit' );
				$start    = $from ? $from->getTimestamp() : ( $old_from ? $old_from->getTimestamp() : 0 );
				$end      = $to ? $to->getTimestamp() : ( $old_to ? $old_to->getTimestamp() : 0 );
				if ( $start && $end && $end < $start ) {
					continue;
				}
				if ( $from ) {
					$p->set_date_on_sale_from( $start );
				}
				if ( $to ) {
					$p->set_date_on_sale_to( $end );
				}
			}
			$p->save();
			$changed = true;
		}

		if ( $changed ) {
			if ( $product->is_type( 'variable' ) ) {
				WC_Product_Variable::sync( $product->get_id() );
			}
			wc_delete_product_transients( $product->get_id() );
			delete_transient( 'wc_products_onsale' );
			return 'sale_ok';
		}
		return $has ? 'sale_order' : 'sale_none';
	}

	public static function store_result() {
		set_transient( self::NOTICE . get_current_user_id(), self::$count, 5 * MINUTE_IN_SECONDS );
	}

	public static function notice() {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-product' !== $screen->id ) {
			return;
		}
		$key = self::NOTICE . get_current_user_id();
		$res = get_transient( $key );
		if ( ! is_array( $res ) || ! $res ) {
			return;
		}
		delete_transient( $key );
		$texts = array(
			'sale_ok'    => array( 'success', 'زمان فروش ویژهٔ %s محصول به‌روز شد.' ),
			'sale_none'  => array( 'warning', '%s محصول قیمت فروش ویژه نداشت و تغییری نکرد.' ),
			'sale_order' => array( 'error', '%s محصول تغییری نکرد: پایان فروش ویژه پیش از آغاز آن می‌شد.' ),
			'sale_bad'   => array( 'error', 'زمان فروش ویژهٔ %s محصول تغییری نکرد: تاریخ وارد نشده یا نادرست است (نمونه: 1405/10/12).' ),
			'supply_ok'  => array( 'success', 'زمان تأمین %s محصول به‌روز شد.' ),
			'supply_bad' => array( 'error', 'زمان تأمین %s محصول تغییری نکرد: بازه را با عدد وارد کنید، مثلاً ۳ تا ۵.' ),
		);
		foreach ( $texts as $k => $t ) {
			if ( ! empty( $res[ $k ] ) ) {
				echo '<div class="notice notice-' . esc_attr( $t[0] ) . ' is-dismissible"><p>' . esc_html( sprintf( $t[1], VPC_Core::fa_digits( (int) $res[ $k ] ) ) ) . '</p></div>';
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* فیلترها                                                             */
	/* ------------------------------------------------------------------ */

	private static function sale_options() {
		return array(
			'any'       => 'همهٔ دارای قیمت ویژه',
			'active'    => 'فعال',
			'soon'      => 'پایان تا ۷ روز دیگر',
			'open'      => 'فعال، بدون تاریخ پایان',
			'scheduled' => 'هنوز آغاز نشده',
			'ended'     => 'پایان‌یافته',
		);
	}

	public static function filters( $filters ) {
		$filters['vpc_sale']   = array( __CLASS__, 'render_sale_filter' );
		$filters['vpc_supply'] = array( __CLASS__, 'render_supply_filter' );
		return $filters;
	}

	private static function select( $name, $label, $options ) {
		$now = self::req( $name );
		echo '<select name="' . esc_attr( $name ) . '" aria-label="' . esc_attr( $label ) . '"><option value="">' . esc_html( $label ) . '</option>';
		foreach ( $options as $k => $v ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $now, $k, false ) . '>' . esc_html( $label . ': ' . $v ) . '</option>';
		}
		echo '</select>';
	}

	public static function render_sale_filter() {
		self::select( 'vpc_sale', 'فروش ویژه', self::sale_options() );
	}

	public static function render_supply_filter() {
		self::select( 'vpc_supply', 'زمان تأمین', array( 'yes' => 'دارد', 'no' => 'ندارد' ) );
	}

	public static function clauses( $args, $query ) {
		global $wpdb, $pagenow;
		if ( 'edit.php' !== $pagenow || ! $query->is_main_query() || 'product' !== $query->get( 'post_type' ) ) {
			return $args;
		}
		$sale = self::req( 'vpc_sale' );
		if ( isset( self::sale_options()[ $sale ] ) ) {
			$args['where'] .= " AND {$wpdb->posts}.ID IN (" . self::sale_sql( $wpdb->posts, $wpdb->postmeta, $sale, time() ) . ')';
		}
		$supply = self::req( 'vpc_supply' );
		if ( 'yes' === $supply || 'no' === $supply ) {
			$args['where'] .= " AND {$wpdb->posts}.ID " . ( 'yes' === $supply ? 'IN' : 'NOT IN' ) . " (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '" . VPC_Supply::META_MAX . "')";
		}
		return $args;
	}

	/**
	 * شناسهٔ محصولاتی که خودشان یا یکی از گونه‌هایشان این وضعیت را دارد. همهٔ ورودی‌ها ثابت یا عددی‌اند.
	 */
	public static function sale_sql( $posts, $meta, $state, $now ) {
		$now    = (int) $now;
		$from   = 'COALESCE(f.meta_value + 0, 0)';
		$to     = 'COALESCE(t.meta_value + 0, 0)';
		$active = "$from <= $now AND ($to = 0 OR $to >= $now)";
		$where  = array(
			'any'       => '1 = 1',
			'active'    => $active,
			'soon'      => "$active AND $to > 0 AND $to <= " . ( $now + 7 * 86400 ),
			'open'      => "$active AND $to = 0",
			'scheduled' => "$from > $now",
			'ended'     => "$to > 0 AND $to < $now",
		);
		return "SELECT CASE WHEN s.post_type = 'product_variation' THEN s.post_parent ELSE s.ID END FROM $posts s"
			. " INNER JOIN $meta p ON p.post_id = s.ID AND p.meta_key = '_sale_price' AND p.meta_value <> ''"
			. " LEFT JOIN $meta f ON f.post_id = s.ID AND f.meta_key = '_sale_price_dates_from'"
			. " LEFT JOIN $meta t ON t.post_id = s.ID AND t.meta_key = '_sale_price_dates_to'"
			. " WHERE s.post_type IN ('product', 'product_variation') AND s.post_status <> 'trash' AND " . $where[ $state ];
	}

	/* ------------------------------------------------------------------ */
	/* ستون                                                                */
	/* ------------------------------------------------------------------ */

	public static function columns( $columns ) {
		$out = array();
		foreach ( $columns as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'price' === $k ) {
				$out['vpc_times'] = 'فروش ویژه و تأمین';
			}
		}
		return isset( $out['vpc_times'] ) ? $out : $out + array( 'vpc_times' => 'فروش ویژه و تأمین' );
	}

	/** جدول ووکامرس عرض ستون‌ها را ثابت می‌گیرد؛ بدون این، متن حرف‌به‌حرف می‌شکند. */
	public static function styles() {
		$screen = get_current_screen();
		if ( $screen && 'edit-product' === $screen->id ) {
			echo '<style>.wp-list-table .column-vpc_times{width:12ch;font-size:12px;line-height:1.7;word-break:normal;overflow-wrap:normal}.vpc-bulk{clear:both;display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;margin:12px 0;padding:10px 12px;border:1px solid #dcdcde;border-radius:6px}.vpc-bulk strong{flex-basis:100%}.vpc-bulk select{float:none;margin:0;max-width:100%}.vpc-bulk .description{flex-basis:100%;margin:0}#wpbody-content .bulk-edit-row .vpc-bulk input[type=text]{width:auto;margin:0 4px}</style>';
		}
	}

	public static function column( $column, $post_id ) {
		if ( 'vpc_times' !== $column ) {
			return;
		}
		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return;
		}
		$lines   = array();
		$targets = $product->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $product->get_children() ) ) : array( $product );
		foreach ( $targets as $p ) {
			if ( '' === (string) $p->get_sale_price( 'edit' ) ) {
				continue;
			}
			$from = $p->get_date_on_sale_from( 'edit' );
			$to   = $p->get_date_on_sale_to( 'edit' );
			$text = VPC_Core::sale_label(
				$from ? $from->getTimestamp() : 0,
				$to ? $to->getTimestamp() : 0,
				time(),
				$from ? VPC_Core::jalali_date( $from->date( 'Y-m-d' ) ) : '',
				$to ? VPC_Core::jalali_date( $to->date( 'Y-m-d' ) ) : ''
			);
			$lines[ $text ] = '🏷️ ' . $text;
		}
		if ( count( $lines ) > 2 ) {
			$lines = array( '🏷️ گونه‌ها زمان‌های متفاوت دارند' );
		}
		$days = VPC_Supply::days( $product );
		if ( $days ) {
			$lines[] = '🕒 تأمین ' . VPC_Core::supply_label( $days );
		}
		echo $lines ? wp_kses( implode( '<br>', array_map( 'esc_html', $lines ) ), array( 'br' => array() ) ) : '–';
	}
}
