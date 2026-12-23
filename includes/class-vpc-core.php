<?php
/**
 * منطق خالص (بدون وردپرس) — قابل آزمون از خط فرمان.
 *
 * @package VereskalaCheckout
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'VPC_TESTING' ) ) {
	exit;
}

final class VPC_Core {

	const RATE_POST    = 'vereskala_post_shipping';
	const RATE_PICKUP  = 'vereskala_pickup';
	const RATE_HON     = 'vereskala_free_hon_esfahan';
	const RATE_COURIER = 'vereskala_courier';

	const ISFAHAN = 'اصفهان';

	/** بیشترین زمان تأمین (روز). */
	const SUPPLY_LIMIT = 90;

	/* ------------------------------------------------------------------ */
	/* متن و عدد                                                           */
	/* ------------------------------------------------------------------ */

	/** ي/ك ← ی/ک، نیم‌فاصله و فاصله‌های تکراری ← یک فاصله. */
	public static function normalize_fa( $text ) {
		$text = str_replace( array( 'ي', 'ك', 'ۀ', 'ة' ), array( 'ی', 'ک', 'ه', 'ه' ), (string) $text );
		$text = str_replace( array( "\xE2\x80\x8C", "\xE2\x80\x8F", "\xE2\x80\x8E" ), ' ', $text );
		$text = preg_replace( '/\s+/u', ' ', $text );
		return trim( function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text ) );
	}

	/** رقم‌های فارسی و عربی ← لاتین. */
	public static function latin_digits( $text ) {
		return strtr(
			(string) $text,
			array(
				'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
				'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
			)
		);
	}

	/** رقم‌های لاتین ← فارسی (برای نمایش). */
	public static function fa_digits( $text ) {
		return strtr( (string) $text, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ) );
	}

	/* ------------------------------------------------------------------ */
	/* درگاه‌های بدون ارسال رایگان                                          */
	/* ------------------------------------------------------------------ */

	/** فهرست تنظیم‌شده، بدون شناسهٔ خالی و تکراری. هر درگاهی (از جمله ترب‌پی) پذیرفته می‌شود. */
	public static function clean_nofree_list( $ids ) {
		$out = array();
		foreach ( (array) $ids as $id ) {
			$id = trim( (string) $id );
			if ( '' !== $id ) {
				$out[] = $id;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** آیا درگاه انتخاب‌شده ارسال رایگان را از بین می‌برد؟ */
	public static function gateway_blocks_free( $gateway, $nofree_ids ) {
		$gateway = (string) $gateway;
		if ( '' === $gateway ) {
			return false;
		}
		return in_array( $gateway, self::clean_nofree_list( $nofree_ids ), true );
	}

	/**
	 * نرخ عادیِ متناظر با روشی که رایگان گرفته شده بود.
	 *
	 * @param string $chosen شناسهٔ روش سفارش.
	 * @param array  $rates  نرخ‌های همان سبد برای درگاه محدود: [ [شناسه، نام، هزینه] ].
	 * @return array|null null = با درگاه محدود هم رایگان است (باشگاه، خانه اصفهان، دریافت حضوری).
	 */
	public static function normal_rate( $chosen, $rates ) {
		$paid = array();
		foreach ( $rates as $r ) {
			if ( $r[0] === $chosen ) {
				return $r[2] > 0 ? $r : null;
			}
			if ( self::RATE_PICKUP === $r[0] || 0 === strpos( $r[0], 'local_pickup' ) || 0 === strpos( $r[0], 'pickup_location' ) ) {
				continue;
			}
			if ( $r[2] <= 0 ) {
				return null; // گسیل برای این خریدار با درگاه محدود هم رایگان است.
			}
			$paid[] = $r;
		}
		foreach ( $paid as $r ) {
			if ( in_array( $r[0], array( self::RATE_COURIER, self::RATE_POST ), true ) ) {
				return $r;
			}
		}
		return $paid ? $paid[0] : null;
	}

	/* ------------------------------------------------------------------ */
	/* زمان تأمین و تاریخ فروش ویژه (۱.۸.۰)                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * @param mixed $min کمینهٔ روز.
	 * @param mixed $max بیشینهٔ روز.
	 * @return int[]|null [کمینه، بیشینه]؛ null = زمان تأمین ندارد یا نامعتبر است.
	 */
	public static function clean_supply( $min, $max ) {
		$min = trim( self::latin_digits( (string) $min ) );
		$max = trim( self::latin_digits( (string) $max ) );
		if ( ! preg_match( '/^\d{0,3}$/', $min ) || ! preg_match( '/^\d{0,3}$/', $max ) ) {
			return null;
		}
		$a = '' === $min ? (int) $max : (int) $min;
		$b = '' === $max ? (int) $min : (int) $max;
		if ( '' === $min && $b > 0 ) {
			$a = 0;
		}
		$out = array( min( $a, $b, self::SUPPLY_LIMIT ), min( max( $a, $b ), self::SUPPLY_LIMIT ) );
		return $out[1] > 0 ? $out : null;
	}

	/** دیرترین کالا تعیین‌کننده است. */
	public static function merge_supply( $list ) {
		$out = null;
		foreach ( $list as $d ) {
			if ( $d ) {
				$out = $out ? array( max( $out[0], $d[0] ), max( $out[1], $d[1] ) ) : $d;
			}
		}
		return $out;
	}

	/** «۳ تا ۵ روز»، «۴ روز»، «تا ۵ روز» */
	public static function supply_label( $d ) {
		if ( $d[0] === $d[1] ) {
			return self::fa_digits( $d[1] ) . ' روز';
		}
		return ( $d[0] > 0 ? self::fa_digits( $d[0] ) . ' ' : '' ) . 'تا ' . self::fa_digits( $d[1] ) . ' روز';
	}

	/** خورشیدی ← میلادی؛ null اگر چنین روزی نباشد. */
	public static function j2g( $jy, $jm, $jd ) {
		if ( $jm < 1 || $jm > 12 || $jd < 1 || $jd > 31 ) {
			return null;
		}
		// نوروز همیشه ۱۹ تا ۲۲ مارس است؛ روز درست با خود g2j تأیید می‌شود.
		$offset = $jm <= 7 ? ( $jm - 1 ) * 31 : 186 + ( $jm - 7 ) * 30;
		$base   = new DateTimeImmutable( ( $jy + 621 ) . '-03-19', new DateTimeZone( 'UTC' ) );
		for ( $i = 0; $i < 5; $i++ ) {
			$d = $base->modify( '+' . ( $offset + $jd - 1 + $i ) . ' days' );
			$g = array( (int) $d->format( 'Y' ), (int) $d->format( 'n' ), (int) $d->format( 'j' ) );
			if ( self::g2j( $g[0], $g[1], $g[2] ) === array( $jy, $jm, $jd ) ) {
				return $g;
			}
		}
		return null;
	}

	/**
	 * «۱۴۰۵/۱۰/۱۲» یا «2027-01-02» ← آغاز یا پایان همان روز.
	 *
	 * @return DateTimeImmutable|null
	 */
	public static function parse_date( $text, DateTimeZone $tz, $end_of_day ) {
		if ( ! preg_match( '#^(\d{4})[/\-.](\d{1,2})[/\-.](\d{1,2})$#', trim( self::latin_digits( (string) $text ) ), $m ) ) {
			return null;
		}
		$g = array( (int) $m[1], (int) $m[2], (int) $m[3] );
		if ( $g[0] >= 1300 && $g[0] < 1500 ) {
			$g = self::j2g( $g[0], $g[1], $g[2] );
		} elseif ( $g[0] < 2000 || $g[0] > 2100 || ! checkdate( $g[1], $g[2], $g[0] ) ) {
			return null;
		}
		if ( ! $g ) {
			return null;
		}
		return new DateTimeImmutable( sprintf( '%04d-%02d-%02d %s', $g[0], $g[1], $g[2], $end_of_day ? '23:59:59' : '00:00:00' ), $tz );
	}

	/** «2027-01-02» ← «۱۴۰۵/۱۰/۱۲» */
	public static function jalali_date( $ymd ) {
		list( $y, $m, $d ) = array_map( 'intval', explode( '-', $ymd ) );
		return self::fa_digits( vsprintf( '%04d/%02d/%02d', self::g2j( $y, $m, $d ) ) );
	}

	/** وضعیت فروش ویژه برای ستون فهرست محصولات. */
	public static function sale_label( $from, $to, $now, $from_text, $to_text ) {
		if ( $to && $to < $now ) {
			return 'پایان‌یافته در ' . $to_text;
		}
		if ( $from > $now ) {
			return 'از ' . $from_text . ( $to ? ' تا ' . $to_text : '' );
		}
		return $to ? 'فعال تا ' . $to_text : 'فعال، بدون پایان';
	}

	public static function is_isfahan_city( $city ) {
		return self::ISFAHAN === self::normalize_fa( $city );
	}

	/* ------------------------------------------------------------------ */
	/* فاصله و نرخ پیک (نقطه از نشانی ذخیره‌شدهٔ ورسکونتو)                   */
	/* ------------------------------------------------------------------ */

	/** فاصلهٔ خط مستقیم (کیلومتر). */
	public static function haversine_km( $lat1, $lng1, $lat2, $lng2 ) {
		$r    = 6371.0;
		$dlat = deg2rad( $lat2 - $lat1 );
		$dlng = deg2rad( $lng2 - $lng1 );
		$a    = sin( $dlat / 2 ) ** 2 + cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) * sin( $dlng / 2 ) ** 2;
		return 2 * $r * asin( min( 1.0, sqrt( $a ) ) );
	}

	/** مختصات معتبر؟ (محدودهٔ تقریبی ایران) */
	public static function valid_pin( $lat, $lng ) {
		if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
			return false;
		}
		$lat = (float) $lat;
		$lng = (float) $lng;
		return $lat >= 24 && $lat <= 40.5 && $lng >= 43 && $lng <= 64;
	}

	/** [lat,lng] معتبر یا null. */
	public static function clean_pin( $pin ) {
		if ( ! is_array( $pin ) ) {
			return null;
		}
		$pin = array_values( $pin );
		return ( 2 === count( $pin ) && self::valid_pin( $pin[0], $pin[1] ) ) ? array( round( (float) $pin[0], 6 ), round( (float) $pin[1], 6 ) ) : null;
	}

	/** فاصلهٔ جاده‌ای برآوردی = خط مستقیم × ضریب. */
	public static function road_km( $pin, $cfg ) {
		return self::haversine_km( $cfg['store_lat'], $cfg['store_lng'], $pin[0], $pin[1] ) * max( 1.0, (float) $cfg['road_factor'] );
	}

	/** هزینهٔ پیک: پایه + هر کیلومتر (رو به بالا)، گرد به بالا. */
	public static function courier_cost( $km, $cfg ) {
		$cost  = (float) $cfg['courier_base'] + ceil( max( 0.0, $km ) ) * (float) $cfg['courier_per_km'];
		$round = (float) $cfg['courier_round'];
		if ( $round > 0 ) {
			$cost = ceil( $cost / $round - 1e-9 ) * $round;
		}
		return $cost;
	}

	/* ------------------------------------------------------------------ */
	/* نرخ وزنی (پست)                                                      */
	/* ------------------------------------------------------------------ */

	/**
	 * «500=150000» در هر خط ← [500=>150000, ...] مرتب صعودی.
	 *
	 * @param string $text متن تنظیمات.
	 * @return array
	 */
	public static function parse_tiers( $text ) {
		$tiers = array();
		foreach ( preg_split( '/[\r\n,]+/', self::latin_digits( (string) $text ) ) as $line ) {
			if ( preg_match( '/^\s*(\d+)\s*[=:]\s*(\d+)\s*$/', $line, $m ) ) {
				$tiers[ (int) $m[1] ] = (int) $m[2];
			}
		}
		ksort( $tiers );
		return $tiers;
	}

	public static function weight_cost( $grams, $cfg ) {
		$tiers = $cfg['tiers'];
		if ( empty( $tiers ) ) {
			return 0;
		}
		foreach ( $tiers as $max => $cost ) {
			if ( $grams <= $max ) {
				return $cost;
			}
		}
		end( $tiers );
		$last_max  = key( $tiers );
		$last_cost = current( $tiers );
		$step      = max( 1, (int) $cfg['extra_step_g'] );
		return $last_cost + (int) ceil( ( $grams - $last_max ) / $step ) * (int) $cfg['extra_cost'];
	}

	/* ------------------------------------------------------------------ */
	/* برنامهٔ نرخ‌ها                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * تصمیم دربارهٔ روش‌های حمل یک بسته.
	 *
	 * @param array $ctx { city, address, weight_g, has_free, pin:[lat,lng]|null (از نشانی ورسکونتو) }
	 * @param array $cfg تنظیمات.
	 * @return array { mode: replace|append|keep_free|none, rates: [ [id,label,cost,meta] ] }
	 *   replace   = فقط همین نرخ‌ها
	 *   append    = نرخ‌های غیررایگان موجود + این‌ها
	 *   keep_free = فقط free_shipping موجود
	 *   none      = هیچ روشی (وزن بیش از سقف)
	 */
	public static function plan_rates( $ctx, $cfg ) {
		$address = self::normalize_fa( $ctx['address'] );

		if ( false !== strpos( $address, 'خانه اصفهان' ) ) {
			return array(
				'mode'  => 'replace',
				'rates' => array( array( self::RATE_HON, 'گسیل رایگان ویژه خانه اصفهان', 0, array() ) ),
			);
		}

		$isf = self::is_isfahan_city( $ctx['city'] );

		if ( ! $isf && $ctx['has_free'] ) {
			return array( 'mode' => 'keep_free', 'rates' => array() );
		}

		if ( $ctx['weight_g'] > $cfg['max_weight_g'] ) {
			return array( 'mode' => 'none', 'rates' => array() );
		}

		$mode   = $ctx['has_free'] ? 'replace' : 'append';
		$pickup = array( self::RATE_PICKUP, 'دریافت از فروشگاه (ویژه اصفهان)', 0, array() );

		if ( ! $isf ) {
			return array(
				'mode'  => $mode,
				'rates' => array( array( self::RATE_POST, 'گسیل سپارش', self::weight_cost( $ctx['weight_g'], $cfg ), array() ) ),
			);
		}

		$pin = self::clean_pin( isset( $ctx['pin'] ) ? $ctx['pin'] : null );
		$km  = $pin ? self::road_km( $pin, $cfg ) : null;

		// بیرون از محدودهٔ پیک → پست + دریافت حضوری.
		if ( null !== $km && $km > (float) $cfg['courier_max_km'] ) {
			$cost = $ctx['has_free'] ? 0 : self::weight_cost( $ctx['weight_g'], $cfg );
			return array(
				'mode'  => $mode,
				'rates' => array(
					array( self::RATE_POST, 'گسیل پستی (بیرون از محدودهٔ پیک)', $cost, array( 'vpc_km' => round( $km, 1 ) ) ),
					$pickup,
				),
			);
		}

		if ( $ctx['has_free'] ) {
			$cost  = 0;
			$label = 'پیک رایگان ورسکالا';
		} elseif ( null === $km ) {
			// نشانی بدون محل روی نقشه (مهمان، نشانی تایپ‌شده یا نشانی قدیمی).
			$cost  = max( 0.0, (float) $cfg['courier_nopin'] );
			$label = 'پیک ورسکالا (نشانی بدون محل روی نقشه)';
		} else {
			$cost  = self::courier_cost( $km, $cfg );
			$label = 'پیک ورسکالا (حدود ' . self::fa_digits( number_format( $km, 1 ) ) . ' کیلومتر)';
		}

		return array(
			'mode'  => $mode,
			'rates' => array(
				array( self::RATE_COURIER, $label, $cost, null === $km ? array() : array( 'vpc_km' => round( $km, 1 ) ) ),
				$pickup,
			),
		);
	}

	/* ------------------------------------------------------------------ */
	/* قاعده‌های گسیل ویژه (دستهٔ کالا × شهر)                              */
	/* ------------------------------------------------------------------ */

	const RATE_RULE         = 'vereskala_rule';
	const RATE_COURIER_RULE = 'vereskala_courier_rule'; // با پیشوند RATE_COURIER ← زمان گسیل.

	/** «اصفهان، شاهین شهر» یا هر شهر در یک خط ← فهرست شهرها. */
	public static function parse_cities( $text ) {
		$out = array();
		foreach ( preg_split( '/[\r\n,،]+/u', (string) $text ) as $c ) {
			$c = trim( preg_replace( '/\s+/u', ' ', strip_tags( $c ) ) );
			if ( '' !== $c ) {
				$out[] = $c;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * پاک‌سازی قاعده‌های فرستاده‌شده از فرم تنظیمات.
	 *
	 * @param array $raw [ [id,enabled,label,cats[],cities,cost,match,mode,courier], ... ]
	 * @return array
	 */
	public static function clean_rules( $raw ) {
		$out  = array();
		$seen = array();
		foreach ( (array) $raw as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$label = isset( $r['label'] ) ? trim( strip_tags( (string) $r['label'] ) ) : '';
			$cats  = array_values( array_unique( array_filter( array_map( 'intval', isset( $r['cats'] ) ? (array) $r['cats'] : array() ) ) ) );
			if ( '' === $label || ! $cats ) {
				continue; // قاعدهٔ ناقص ذخیره نمی‌شود.
			}
			$id = isset( $r['id'] ) ? preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $r['id'] ) ) : '';
			if ( '' === $id || isset( $seen[ $id ] ) ) {
				$id = substr( md5( $label . count( $out ) . microtime() ), 0, 8 );
			}
			$seen[ $id ] = true;
			$cities      = isset( $r['cities'] ) ? $r['cities'] : '';
			$out[]       = array(
				'id'      => $id,
				'enabled' => ! empty( $r['enabled'] ),
				'label'   => $label,
				'cats'    => $cats,
				'cities'  => is_array( $cities ) ? self::parse_cities( implode( "\n", $cities ) ) : self::parse_cities( $cities ),
				'cost'    => max( 0.0, (float) self::latin_digits( isset( $r['cost'] ) ? $r['cost'] : 0 ) ),
				'match'   => ( isset( $r['match'] ) && 'any' === $r['match'] ) ? 'any' : 'all',
				'mode'    => ( isset( $r['mode'] ) && 'only' === $r['mode'] ) ? 'only' : 'add',
				// «زمان گسیل» برای خریدار؛ پیش‌فرض روشن. فرم همیشه slot=0|1 می‌فرستد؛
				// قاعده‌های ذخیره‌شدهٔ پیش از ۱.۴.۰ کلید map داشتند و همان معنا را نگه می‌دارند.
				'slot'    => isset( $r['slot'] ) ? ! empty( $r['slot'] ) : ( isset( $r['map'] ) ? ! empty( $r['map'] ) : true ),
			);
		}
		return $out;
	}

	/**
	 * کدام قاعده‌ها برای این سبد و شهر برقرارند؟
	 *
	 * @param array $rules قاعده‌های پاک‌شده.
	 * @param array $ctx   { city, items: [ [cat_id, ...], ... ] (هر کالای حمل‌شدنی، دسته‌ها با والدها), nofree: bool }
	 * @return array { only: bool, rates: [ [id,label,cost,meta] ] }
	 *   only = یک قاعدهٔ رایگان یا «فقط همین روش» برقرار است؛ آنگاه rates فقط نرخ‌های همان‌هاست.
	 *   اولویت: رایگان ← فقط همین روش ← کنار روش‌های دیگر.
	 */
	public static function match_rules( $rules, $ctx ) {
		$items = isset( $ctx['items'] ) ? (array) $ctx['items'] : array();
		$city  = self::normalize_fa( isset( $ctx['city'] ) ? $ctx['city'] : '' );
		$add   = array();
		$only  = array();
		$free  = array();
		if ( ! $items ) {
			return array( 'only' => false, 'rates' => array() );
		}
		foreach ( (array) $rules as $r ) {
			if ( empty( $r['enabled'] ) || empty( $r['cats'] ) ) {
				continue;
			}
			if ( ! empty( $r['cities'] ) ) {
				$ok = false;
				foreach ( $r['cities'] as $c ) {
					if ( self::normalize_fa( $c ) === $city ) {
						$ok = true;
						break;
					}
				}
				if ( ! $ok ) {
					continue;
				}
			}
			$hits = 0;
			foreach ( $items as $cats ) {
				if ( array_intersect( array_map( 'intval', (array) $cats ), $r['cats'] ) ) {
					$hits++;
				}
			}
			if ( 0 === $hits || ( 'any' !== $r['match'] && $hits < count( $items ) ) ) {
				continue;
			}
			$cost = (float) $r['cost'];
			// درگاه بدون ارسال رایگان: قاعدهٔ رایگان هم کنار می‌رود (مانند free_shipping).
			if ( $cost <= 0 && ! empty( $ctx['nofree'] ) ) {
				continue;
			}
			// زمان گسیل فقط در اصفهان (پیک ورسکالا فقط آنجا کار می‌کند).
			$slot = ! empty( $r['slot'] ) && self::ISFAHAN === $city;
			$rate = array( ( $slot ? self::RATE_COURIER_RULE : self::RATE_RULE ) . '_' . $r['id'], $r['label'], $cost, array() );
			if ( $cost <= 0 ) {
				$free[] = $rate; // گسیل رایگان: گزینه‌های دیگر نمایش داده نمی‌شوند.
			} elseif ( 'only' === $r['mode'] ) {
				$only[] = $rate;
			} else {
				$add[] = $rate;
			}
		}
		if ( $free ) {
			return array( 'only' => true, 'rates' => $free );
		}
		return $only ? array( 'only' => true, 'rates' => $only ) : array( 'only' => false, 'rates' => $add );
	}

	/** نرخ پیکِ قاعده (با زمان گسیل)؟ محدودیت کیلومتر پیک عادی بر آن نیست؛ محدوده را شهرهای قاعده تعیین می‌کنند. */
	public static function is_rule_courier( $rate_id ) {
		return 0 === strpos( (string) $rate_id, self::RATE_COURIER_RULE . '_' );
	}

	/* ------------------------------------------------------------------ */
	/* زمان گسیل                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * «10-14» در هر خط ← [[10,14], ...].
	 *
	 * @param string $text متن.
	 * @return array
	 */
	public static function parse_slots( $text ) {
		$slots = array();
		foreach ( preg_split( '/[\r\n,]+/', self::latin_digits( (string) $text ) ) as $line ) {
			if ( preg_match( '/^\s*(\d{1,2})\s*[-–تا ]+\s*(\d{1,2})\s*$/u', $line, $m ) ) {
				$a = (int) $m[1];
				$b = (int) $m[2];
				if ( $a >= 0 && $b <= 24 && $a < $b ) {
					$slots[] = array( $a, $b );
				}
			}
		}
		return $slots;
	}

	/**
	 * فهرست بازه‌های قابل انتخاب.
	 *
	 * @param DateTimeImmutable $now          اکنون در منطقهٔ زمانی سایت.
	 * @param int               $days         تعداد روز کاری.
	 * @param array             $slots        [[10,14], ...].
	 * @param int[]             $closed       روزهای تعطیل (۰=یکشنبه … ۵=جمعه، ۶=شنبه).
	 * @param int               $lead_minutes کمینهٔ فاصله تا شروع بازه.
	 * @return array [ [value,label] ]
	 */
	public static function build_slots( DateTimeImmutable $now, $days, $slots, $closed, $lead_minutes, $supply_days = 0 ) {
		$out    = array();
		$closed = array_map( 'intval', (array) $closed );
		$found  = 0;
		$limit  = $now->modify( '+' . max( 0, (int) $lead_minutes ) . ' minutes' );

		$first  = max( 0, (int) $supply_days ); // بازه‌ها پس از تأمین همهٔ کالاها آغاز می‌شوند.

		for ( $i = $first; $i < $first + 21 && $found < $days; $i++ ) {
			$day = $now->setTime( 0, 0 )->modify( "+$i day" );
			if ( in_array( (int) $day->format( 'w' ), $closed, true ) ) {
				continue;
			}
			$any = false;
			foreach ( $slots as $s ) {
				$start = $day->setTime( $s[0], 0 );
				if ( $start < $limit ) {
					continue;
				}
				$any   = true;
				$out[] = array(
					$day->format( 'Y-m-d' ) . '|' . $s[0] . '-' . $s[1],
					self::day_label( $day, $now ) . ' — ساعت ' . self::fa_digits( $s[0] ) . ' تا ' . self::fa_digits( $s[1] ),
				);
			}
			if ( $any ) {
				$found++;
			}
		}
		return $out;
	}

	public static function slot_label( $value, $slots_list ) {
		foreach ( $slots_list as $s ) {
			if ( $s[0] === $value ) {
				return $s[1];
			}
		}
		return '';
	}

	public static function day_label( DateTimeImmutable $day, DateTimeImmutable $now ) {
		$names = array( 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه' );
		$months = array( '', 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند' );
		list( , $jm, $jd ) = self::g2j( (int) $day->format( 'Y' ), (int) $day->format( 'n' ), (int) $day->format( 'j' ) );

		$prefix = '';
		$diff   = (int) $now->setTime( 0, 0 )->diff( $day )->format( '%r%a' );
		if ( 0 === $diff ) {
			$prefix = 'امروز ';
		} elseif ( 1 === $diff ) {
			$prefix = 'فردا ';
		}
		return $prefix . $names[ (int) $day->format( 'w' ) ] . ' ' . self::fa_digits( $jd ) . ' ' . $months[ $jm ];
	}

	/** میلادی ← خورشیدی. */
	public static function g2j( $gy, $gm, $gd ) {
		$g_d_m = array( 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 );
		$gy2   = ( $gm > 2 ) ? ( $gy + 1 ) : $gy;
		$days  = 355666 + ( 365 * $gy ) + intdiv( $gy2 + 3, 4 ) - intdiv( $gy2 + 99, 100 ) + intdiv( $gy2 + 399, 400 ) + $gd + $g_d_m[ $gm - 1 ];
		$jy    = -1595 + ( 33 * intdiv( $days, 12053 ) );
		$days %= 12053;
		$jy   += 4 * intdiv( $days, 1461 );
		$days %= 1461;
		if ( $days > 365 ) {
			$jy  += intdiv( $days - 1, 365 );
			$days = ( $days - 1 ) % 365;
		}
		if ( $days < 186 ) {
			$jm = 1 + intdiv( $days, 31 );
			$jd = 1 + ( $days % 31 );
		} else {
			$jm = 7 + intdiv( $days - 186, 30 );
			$jd = 1 + ( ( $days - 186 ) % 30 );
		}
		return array( $jy, $jm, $jd );
	}

	/* ------------------------------------------------------------------ */
	/* برگهٔ «شیوه گسیل» (۱.۶.۰) — نمایش همان تنظیماتی که نرخ را می‌سازند   */
	/* ------------------------------------------------------------------ */

	/**
	 * روزهای تعطیل پاک‌شده. فهرست چندگزینه‌ای خالی ممکن است [""] ذخیره شود و
	 * intval('') = 0 یعنی «یکشنبه»؛ پس رشتهٔ خالی و نارقم کنار می‌رود.
	 *
	 * @param mixed $closed مقدار ذخیره‌شده.
	 * @return int[]
	 */
	public static function clean_closed_days( $closed ) {
		$out = array();
		foreach ( (array) $closed as $d ) {
			$d = trim( self::latin_digits( (string) $d ) );
			if ( '' !== $d && ctype_digit( $d ) && (int) $d <= 6 ) {
				$out[] = (int) $d;
			}
		}
		$out = array_values( array_unique( $out ) );
		sort( $out );
		return $out;
	}

	/** نام روزهای هفته (۰=یکشنبه … ۶=شنبه). */
	public static function day_names( $days ) {
		$names = array( 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه' );
		$out   = array();
		foreach ( (array) $days as $d ) {
			if ( isset( $names[ (int) $d ] ) ) {
				$out[] = $names[ (int) $d ];
			}
		}
		return $out;
	}

	/** «۴۲٬۵۰۰ تومان» */
	public static function money( $amount ) {
		return self::fa_digits( number_format( (float) $amount, 0, '.', '٬' ) ) . ' تومان';
	}

	/** ۵۰۰ ← «۵۰۰ گرم»، ۱۵۰۰ ← «۱٫۵ کیلو» */
	public static function weight_label( $grams ) {
		$grams = (int) round( (float) $grams );
		if ( $grams >= 1000 ) {
			$kg = rtrim( rtrim( number_format( $grams / 1000, 1, '.', '' ), '0' ), '.' );
			return self::fa_digits( str_replace( '.', '٫', $kg ) ) . ' کیلو';
		}
		return self::fa_digits( $grams ) . ' گرم';
	}

	/**
	 * جدول نرخ پستی از همان پله‌هایی که weight_cost می‌خواند.
	 *
	 * @param array $cfg تنظیمات.
	 * @return array { rows: [ [برچسب وزن، هزینه] ], extra: string, max: string }
	 */
	public static function post_table( $cfg ) {
		$rows = array();
		$prev = 0;
		foreach ( (array) $cfg['tiers'] as $max => $cost ) {
			if ( $prev >= $cfg['max_weight_g'] ) {
				break;
			}
			$label  = $prev > 0 ? 'بیش از ' . self::weight_label( $prev ) . ' تا ' . self::weight_label( $max ) : 'تا ' . self::weight_label( $max );
			$rows[] = array( $label, self::money( $cost ) );
			$prev   = $max;
		}
		$extra = '';
		if ( $rows && $prev < $cfg['max_weight_g'] && (float) $cfg['extra_cost'] > 0 ) {
			$extra = 'بیش از ' . self::weight_label( $prev ) . ': به ازای هر ' . self::weight_label( max( 1, (int) $cfg['extra_step_g'] ) ) . ' بیشتر، ' . self::money( $cfg['extra_cost'] ) . ' افزوده می‌شود';
		}
		return array(
			'rows'  => $rows,
			'extra' => $extra,
			'max'   => self::weight_label( $cfg['max_weight_g'] ),
		);
	}

	/**
	 * نمونهٔ هزینهٔ پیک برای چند فاصلهٔ جاده‌ای — با همان courier_cost که نرخ را می‌سازد.
	 *
	 * @param array $cfg تنظیمات.
	 * @param int[] $kms فاصله‌های نمونه (کیلومتر جاده‌ای).
	 * @return array [ [km, cost] ]
	 */
	public static function courier_examples( $cfg, $kms = array( 2, 5, 10, 15, 20 ) ) {
		$max = (float) $cfg['courier_max_km'];
		$out = array();
		foreach ( $kms as $km ) {
			if ( $km < $max ) {
				$out[] = array( (int) $km, self::courier_cost( $km, $cfg ) );
			}
		}
		if ( $max >= 1 ) {
			$out[] = array( (int) floor( $max ), self::courier_cost( floor( $max ), $cfg ) );
		}
		return $out;
	}

	/**
	 * کمترین مرز گسیل رایگان از روش‌های «حمل و نقل رایگان» ووکامرس.
	 *
	 * @param array $methods [ [enabled:bool, requires:string, min:mixed] ]
	 * @return float ۰ = مرزی تعریف نشده است.
	 */
	public static function free_threshold( $methods ) {
		$min = 0.0;
		foreach ( (array) $methods as $m ) {
			if ( empty( $m['enabled'] ) || ! in_array( (string) $m['requires'], array( 'min_amount', 'either', 'both' ), true ) ) {
				continue;
			}
			$v = (float) self::latin_digits( (string) $m['min'] );
			if ( $v > 0 && ( 0.0 === $min || $v < $min ) ) {
				$min = $v;
			}
		}
		return $min;
	}
}
