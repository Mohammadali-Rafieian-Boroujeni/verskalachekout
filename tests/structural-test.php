<?php
/**
 * آزمون ساختاری — اجرا: php tests/structural-test.php  (بدون وردپرس)
 *
 * @package VereskalaCheckout
 */

define( 'VPC_TESTING', true );
$root = dirname( __DIR__ );
require $root . '/includes/class-vpc-core.php';

$pass = 0;
$fail = 0;
function check( $name, $got, $want ) {
	global $pass, $fail;
	if ( $got === $want ) {
		$pass++;
		return;
	}
	$fail++;
	echo "FAIL: $name\n  got:  " . var_export( $got, true ) . "\n  want: " . var_export( $want, true ) . "\n";
}

$cfg = array(
	'store_lat'      => 32.708095,
	'store_lng'      => 51.629558,
	'courier_base'   => 40000,
	'courier_per_km' => 6000,
	'courier_max_km' => 25,
	'road_factor'    => 1.3,
	'courier_round'  => 1000,
	'courier_nopin'  => 55000,
	'tiers'          => VPC_Core::parse_tiers( "500=150000\n800=180000\n1000=199000\n1500=235000\n2000=290000\n4000=389000" ),
	'extra_step_g'   => 300,
	'extra_cost'     => 50000,
	'max_weight_g'   => 10000,
);

/* --- نرخ وزنی باید دقیقاً همان functions.php قدیمی باشد --- */
function legacy_cost( $w ) {
	foreach ( array( 500 => 150000, 800 => 180000, 1000 => 199000, 1500 => 235000, 2000 => 290000, 4000 => 389000 ) as $m => $c ) {
		if ( $w <= $m ) {
			return $c;
		}
	}
	return 389000 + ( (int) ceil( ( $w - 4000 ) / 300 ) * 50000 );
}
foreach ( array( 100, 500, 501, 800, 999, 1000, 1500, 1501, 2000, 3999, 4000, 4001, 4300, 4301, 7000, 10000 ) as $w ) {
	check( "weight cost = legacy @ {$w}g", VPC_Core::weight_cost( $w, $cfg ), legacy_cost( $w ) );
}
check( 'tiers parse Persian digits', VPC_Core::parse_tiers( "۵۰۰=۱۵۰۰۰۰\n800 : 180000" ), array( 500 => 150000, 800 => 180000 ) );

/* --- برنامهٔ نرخ‌ها --- */
$ctx = static function ( $over ) {
	return array_merge( array( 'city' => 'تهران', 'address' => 'تهران خیابان آزادی', 'weight_g' => 900, 'has_free' => false, 'pin' => null ), $over );
};
$ids = static function ( $plan ) {
	return array_map( static function ( $r ) {
		return $r[0];
	}, $plan['rates'] );
};

$p = VPC_Core::plan_rates( $ctx( array() ), $cfg );
check( 'other city: append post', array( $p['mode'], $ids( $p ) ), array( 'append', array( 'vereskala_post_shipping' ) ) );
check( 'other city: post cost', $p['rates'][0][2], 199000 );

$p = VPC_Core::plan_rates( $ctx( array( 'has_free' => true ) ), $cfg );
check( 'other city + free: keep free only', $p['mode'], 'keep_free' );

$p = VPC_Core::plan_rates( $ctx( array( 'weight_g' => 10001 ) ), $cfg );
check( 'over max weight: none', $p['mode'], 'none' );

$p = VPC_Core::plan_rates( $ctx( array( 'city' => 'اصفهان', 'address' => 'اصفهان خانه‌ اصفهان کوچه ۳' ) ), $cfg );
check( 'خانه اصفهان (with ZWNJ) → free only', array( $p['mode'], $ids( $p ) ), array( 'replace', array( 'vereskala_free_hon_esfahan' ) ) );

$p = VPC_Core::plan_rates( $ctx( array( 'city' => 'اصفهان', 'address' => 'اصفهان' ) ), $cfg );
check( 'Isfahan no pin: courier + pickup', array( $p['mode'], $ids( $p ) ), array( 'append', array( 'vereskala_courier', 'vereskala_pickup' ) ) );
check( 'Isfahan no pin: fallback cost', $p['rates'][0][2], 55000.0 );
check( 'Isfahan no pin: label says why', $p['rates'][0][1], 'پیک ورسکالا (نشانی بدون محل روی نقشه)' );
check( 'negative fallback clamped to 0', VPC_Core::plan_rates( $ctx( array( 'city' => 'اصفهان' ) ), array( 'courier_nopin' => -5 ) + $cfg )['rates'][0][2], 0.0 );

$p2 = VPC_Core::plan_rates( $ctx( array( 'city' => 'اصفهان', 'pin' => array( 32.708095, 51.629558 ) ) ), $cfg );
check( 'pin at store: base only', $p2['rates'][0][2], 40000.0 );

$near = array( 32.6539, 51.6660 ); // میدان نقش جهان، ~۷ کیلومتر خط مستقیم.
$km   = VPC_Core::road_km( $near, $cfg );
check( 'Naqsh-e Jahan road km in 8..11', $km > 8 && $km < 11, true );
$p = VPC_Core::plan_rates( $ctx( array( 'city' => 'اصفهان', 'pin' => $near ) ), $cfg );
check( 'Isfahan pin cost = base + ceil(km)*perkm, rounded 1000', $p['rates'][0][2], VPC_Core::courier_cost( $km, $cfg ) );
check( 'courier cost multiple of 1000', fmod( $p['rates'][0][2], 1000 ), 0.0 );
check( 'courier label shows Persian km', strpos( $p['rates'][0][1], 'پیک ورسکالا (حدود ' . VPC_Core::fa_digits( number_format( $km, 1 ) ) . ' کیلومتر)' ), 0 );
check( 'km kept as rate meta', $p['rates'][0][3], array( 'vpc_km' => round( $km, 1 ) ) );
check( 'pin as strings (from package) works', VPC_Core::plan_rates( $ctx( array( 'city' => 'اصفهان', 'pin' => array( '32.6539', '51.6660' ) ) ), $cfg )['rates'][0][2], $p['rates'][0][2] );
check( 'farther address costs more', VPC_Core::plan_rates( $ctx( array( 'city' => 'اصفهان', 'pin' => array( 32.60, 51.70 ) ) ), $cfg )['rates'][0][2] > $p['rates'][0][2], true );

$far = array( 32.95, 51.40 ); // بیرون از ۲۵ کیلومتر.
$p   = VPC_Core::plan_rates( $ctx( array( 'city' => 'اصفهان', 'pin' => $far ) ), $cfg );
check( 'Isfahan out of range: post + pickup, no courier', $ids( $p ), array( 'vereskala_post_shipping', 'vereskala_pickup' ) );

$p = VPC_Core::plan_rates( $ctx( array( 'city' => 'اصفهان', 'has_free' => true, 'pin' => $near ) ), $cfg );
check( 'Isfahan + free: free courier replaces free_shipping', array( $p['mode'], $p['rates'][0][0], $p['rates'][0][1], $p['rates'][0][2] ), array( 'replace', 'vereskala_courier', 'پیک رایگان ورسکالا', 0 ) );

foreach ( array( 'zero' => array( 0, 0 ), 'outside Iran' => array( 48.85, 2.35 ), 'empty' => array( '', '' ), 'one value' => array( 32.7 ), 'text' => array( 'a', 'b' ) ) as $name => $bad ) {
	check( "invalid pin ($name) → fallback cost", VPC_Core::plan_rates( $ctx( array( 'city' => 'اصفهان', 'pin' => $bad ) ), $cfg )['rates'][0][2], 55000.0 );
}
check( 'clean_pin rounds to 6 decimals', VPC_Core::clean_pin( array( '32.65391234', '51.666' ) ), array( 32.653912, 51.666 ) );
check( 'clean_pin accepts keyed array', VPC_Core::clean_pin( array( 'lat' => 32.65, 'lng' => 51.67 ) ), array( 32.65, 51.67 ) );
check( 'pin ignored outside Isfahan', $ids( VPC_Core::plan_rates( $ctx( array( 'pin' => $near ) ), $cfg ) ), array( 'vereskala_post_shipping' ) );

$p = VPC_Core::plan_rates( $ctx( array( 'city' => ' اصفهان ' ) ), $cfg );
check( 'city whitespace normalized', $ids( $p )[0], 'vereskala_courier' );
check( 'Arabic yeh/kaf normalized', VPC_Core::normalize_fa( 'كيك' ), 'کیک' );

/* --- تاریخ خورشیدی --- */
check( 'g2j 2026-11-17', VPC_Core::g2j( 2026, 11, 17 ), array( 1405, 8, 26 ) );
check( 'g2j 2026-11-22', VPC_Core::g2j( 2026, 11, 22 ), array( 1405, 9, 1 ) );
check( 'g2j 2026-03-21', VPC_Core::g2j( 2026, 3, 21 ), array( 1405, 1, 1 ) );

/* --- بازه‌ها --- */
$tz    = new DateTimeZone( 'Asia/Tehran' );
$slots = VPC_Core::parse_slots( "10-14\n16 تا 20\n۸-۹\nbad" );
check( 'parse slots', $slots, array( array( 10, 14 ), array( 16, 20 ), array( 8, 9 ) ) );
$slots = array( array( 10, 14 ), array( 16, 20 ) );

// پنجشنبه ۲۰۲۶-۱۱-۱۹ ساعت ۹:۰۰؛ جمعه تعطیل.
$list = VPC_Core::build_slots( new DateTimeImmutable( '2026-11-19 09:00', $tz ), 3, $slots, array( 5 ), 120 );
$vals = array_map( static function ( $s ) {
	return $s[0];
}, $list );
check( 'lead 120min: 10-14 today closed at 09:00', in_array( '2026-11-19|10-14', $vals, true ), false );
check( 'today 16-20 open', in_array( '2026-11-19|16-20', $vals, true ), true );
check( 'Friday skipped', (bool) preg_grep( '/^2026-11-20/', $vals ), false );
check( 'three working days (Thu, Sat, Sun)', array_values( array_unique( array_map( static function ( $v ) {
	return substr( $v, 0, 10 );
}, $vals ) ) ), array( '2026-11-19', '2026-11-21', '2026-11-22' ) );
check( 'label today Persian', strpos( $list[0][1], 'امروز پنجشنبه ۲۸ آبان' ) === 0, true );
check( 'slot label lookup', VPC_Core::slot_label( '2026-11-21|10-14', $list ) !== '', true );
check( 'forged slot rejected', VPC_Core::slot_label( '2026-11-20|10-14', $list ), '' );

$late = VPC_Core::build_slots( new DateTimeImmutable( '2026-11-19 19:00', $tz ), 3, $slots, array( 5 ), 120 );
check( 'late evening: today not counted', substr( $late[0][0], 0, 10 ), '2026-11-21' );

/* --- ساختار --- */
$ship = file_get_contents( $root . '/includes/class-vpc-shipping.php' );
$core = file_get_contents( $root . '/includes/class-vpc-core.php' );
$ui   = file_get_contents( $root . '/includes/class-vpc-checkout.php' );
$js   = file_get_contents( $root . '/assets/js/checkout.js' );

// درگاه فقط از راه gateway_blocks_free بر حمل اثر دارد.
check( 'payment method read only once in shipping', preg_match_all( '/payment_method/', $ship ), 1 );
check( 'that read goes through gateway_blocks_free', (bool) preg_match( "/get\\( 'chosen_payment_method' \\) : '';\\s*return VPC_Core::gateway_blocks_free\\(/", $ship ), true );
check( 'core plan_rates itself ignores payment method', preg_match( '/payment_method/', $core ), 0 );
check( 'legacy rate ids kept', strpos( $core, "'vereskala_post_shipping'" ) && strpos( $core, "'vereskala_pickup'" ) && strpos( $core, "'vereskala_free_hon_esfahan'" ), true );
check( 'legacy functions.php filter removed if present', strpos( $ship, "remove_filter( 'woocommerce_package_rates', 'vereskala_dynamic_shipping_weight', 20 )" ) !== false, true );
check( 'gateway state added to package (hash changes)', strpos( $ship, "woocommerce_cart_shipping_packages" ) !== false, true );
check( 'server validates slot against generated list', strpos( $ship, 'VPC_Core::slot_label( $slot, self::slots() )' ) !== false, true );
check( 'courier with no open slot is rejected', strpos( $ship, 'if ( ! self::slots() ) {' ) !== false, true );
check( 'JS uses localized courier id', strpos( $js, 'VPC.courierId' ) !== false, true );

/* --- ۱.۴.۰: نقشه کاملاً حذف شده است --- */
$css = file_get_contents( $root . '/assets/css/checkout.css' );
foreach ( array( 'leaflet', 'neshan', 'openstreetmap', 'vpc-map', 'vpc_lat', 'vpc_lng', 'vpc_reverse', 'geolocation', 'unpkg.com' ) as $needle ) {
	check( "no map code left: $needle", stripos( $js . $ui . $css, $needle ), false );
}
check( 'no external requests from checkout', strpos( $ui, 'wp_remote_' ), false );
check( 'old orders still show their saved pin', strpos( $ship, "get_meta( '_vpc_lat' )" ) !== false, true );

/* --- ۱.۵.۰: محل از نشانی ورسکونتو --- */
check( 'session key matches Vereskonto shipping step (vpc_pin)', strpos( $ship, "const SESSION_PIN  = 'vpc_pin';" ) !== false, true );
check( 'pin() kept for Vereskonto smart shipping', strpos( $ship, 'public static function pin()' ) !== false, true );
check( 'coordinates looked up from the user\'s own address', strpos( $ship, 'VKL_Wc_Addresses::find( get_current_user_id(), $address_id )' ) !== false, true );
check( 'coordinates never taken from the request', preg_match( "/\\\$data\['vpc_l(at|ng)'\]|\\\$_POST\['vpc_l(at|ng)'\]/", $ship ), 0 );
check( 'works without Vereskonto', strpos( $ship, "class_exists( 'VKL_Wc_Addresses' )" ) !== false, true );
check( '"another address" clears the pin', strpos( $ship, "array_key_exists( 'vkl_address_id', \$data )" ) !== false, true );
check( 'pin in package hash', strpos( $ship, "\$p['vpc_pin']" ) !== false, true );
check( 'pin passed to plan_rates', strpos( $ship, "'pin'      => empty( \$package['vpc_pin'] )" ) !== false, true );
check( 'km saved on courier orders', strpos( $ship, "update_meta_data( '_vpc_km'" ) !== false, true );
check( 'city triggers totals update', strpos( $ui, "'update_totals_on_change'" ) !== false, true );


/* --- درگاه‌های بدون ارسال رایگان (۱.۱.۰) --- */
check( 'gateway in list blocks free', VPC_Core::gateway_blocks_free( 'cod', array( 'cod', 'bacs' ) ), true );
check( 'gateway not in list keeps free', VPC_Core::gateway_blocks_free( 'zarinpal', array( 'cod' ) ), false );
check( 'empty gateway keeps free', VPC_Core::gateway_blocks_free( '', array( 'cod' ) ), false );
check( 'TorobPay in list blocks free (1.7.0)', VPC_Core::gateway_blocks_free( 'WC_Gateway_TorobPay', array( 'WC_Gateway_TorobPay' ) ), true );
check( 'TorobPay not in list keeps free', VPC_Core::gateway_blocks_free( 'WC_Gateway_TorobPay', array( 'cod' ) ), false );
check( 'TorobPay kept in saved list; blanks and duplicates dropped', VPC_Core::clean_nofree_list( array( 'cod', 'WC_Gateway_TorobPay', 'cod', '' ) ), array( 'cod', 'WC_Gateway_TorobPay' ) );
$nf_ship = file_get_contents( $root . '/includes/class-vpc-shipping.php' );
$nf_set  = file_get_contents( $root . '/includes/class-vpc-settings.php' );
$nf_ui   = file_get_contents( $root . '/includes/class-vpc-checkout.php' );
check( 'nofree flag in package hash', strpos( $nf_ship, "\$p['vpc_nofree']" ) !== false, true );
check( 'nofree drops free_shipping rates', strpos( $nf_ship, "if ( \$has_free && ! empty( \$package['vpc_nofree'] ) )" ) !== false, true );
check( 'nofree list read through clean_nofree_list', strpos( $nf_set, 'VPC_Core::clean_nofree_list(' ) !== false, true );
check( 'no TorobPay special case left in code', stripos( $nf_set . $nf_ship . $core, 'is_torobpay' ), false );
check( 'gateway watcher does not depend on slot block', strpos( $js, 'watchGateway();' ) < strpos( $js, "\$box = $('#vpc-isf');" ), true );
check( 'customer sees note under excluded gateway', strpos( $nf_ui, "'woocommerce_gateway_description'" ) !== false, true );
check( 'JS recalculates on gateway change', strpos( $js, "input[name=\"payment_method\"]" ) !== false && strpos( $js, 'VPC.nofree' ) !== false, true );

check( 'nofree also drops other zero-cost methods, keeps pickup (1.7.2)', strpos( $nf_ship, "array( 'local_pickup', 'pickup_location' )" ) !== false && strpos( $nf_ship, 'unset( $others[ $id ] );' ) !== false, true );

/* --- زمان تأمین و فروش ویژهٔ گروهی (۱.۸.۰) --- */
check( 'supply 3-5', VPC_Core::clean_supply( '۳', '5' ), array( 3, 5 ) );
check( 'supply swapped', VPC_Core::clean_supply( 5, 3 ), array( 3, 5 ) );
check( 'supply only max', VPC_Core::clean_supply( '', '5' ), array( 0, 5 ) );
check( 'supply only min = exact', VPC_Core::clean_supply( '4', '' ), array( 4, 4 ) );
check( 'supply empty / zero / text / negative', array( VPC_Core::clean_supply( '', '' ), VPC_Core::clean_supply( 0, 0 ), VPC_Core::clean_supply( 'x', '5' ), VPC_Core::clean_supply( '-2', '5' ) ), array( null, null, null, null ) );
check( 'supply capped', VPC_Core::clean_supply( 10, 500 ), array( 10, 90 ) );
check( 'supply labels', array( VPC_Core::supply_label( array( 3, 5 ) ), VPC_Core::supply_label( array( 4, 4 ) ), VPC_Core::supply_label( array( 0, 5 ) ) ), array( '۳ تا ۵ روز', '۴ روز', 'تا ۵ روز' ) );
check( 'cart supply = slowest', VPC_Core::merge_supply( array( null, array( 1, 7 ), array( 3, 5 ) ) ), array( 3, 7 ) );
check( 'cart without supply', VPC_Core::merge_supply( array( null, null ) ), null );
$bad = 0;
for ( $t = gmmktime( 12, 0, 0, 1, 1, 2020 ); $t < gmmktime( 12, 0, 0, 1, 1, 2045 ); $t += 86400 ) {
	$g = array( (int) gmdate( 'Y', $t ), (int) gmdate( 'n', $t ), (int) gmdate( 'j', $t ) );
	$j = VPC_Core::g2j( $g[0], $g[1], $g[2] );
	if ( VPC_Core::j2g( $j[0], $j[1], $j[2] ) !== $g ) {
		$bad++;
	}
}
check( 'j2g reverses g2j for every day 2020–2044', $bad, 0 );
check( 'j2g rejects 31 Mehr and 30 Esfand of a common year', array( VPC_Core::j2g( 1405, 7, 31 ), VPC_Core::j2g( 1405, 12, 30 ) ), array( null, null ) );
$d1 = VPC_Core::parse_date( '۱۴۰۵/۱۰/۱', $tz, false );
check( 'Jalali start of day', $d1 ? $d1->format( 'Y-m-d H:i:s' ) : '', '2026-12-22 00:00:00' );
$d2 = VPC_Core::parse_date( '2026-12-25', $tz, true );
check( 'Gregorian end of day', $d2 ? $d2->format( 'Y-m-d H:i:s' ) : '', '2026-12-25 23:59:59' );
check( 'bad dates', array( VPC_Core::parse_date( '', $tz, false ), VPC_Core::parse_date( '1405/13/01', $tz, false ), VPC_Core::parse_date( '2026-02-30', $tz, false ), VPC_Core::parse_date( '12/10/1405', $tz, false ) ), array( null, null, null, null ) );
check( 'jalali_date', VPC_Core::jalali_date( '2026-12-22' ), '۱۴۰۵/۱۰/۰۱' );
check( 'sale labels', array( VPC_Core::sale_label( 0, 0, 100, '', '' ), VPC_Core::sale_label( 50, 200, 100, 'A', 'B' ), VPC_Core::sale_label( 150, 200, 100, 'A', 'B' ), VPC_Core::sale_label( 10, 50, 100, 'A', 'B' ) ), array( 'فعال، بدون پایان', 'فعال تا B', 'از A تا B', 'پایان‌یافته در B' ) );
$sup = VPC_Core::build_slots( new DateTimeImmutable( '2026-11-19 09:00', $tz ), 3, array( array( 10, 14 ), array( 16, 20 ) ), array( 5 ), 120, 8 );
check( 'slots start after supply days (8 days → Fri closed → Sat 28)', $sup[0][0], '2026-11-28|10-14' );
$sup = VPC_Core::build_slots( new DateTimeImmutable( '2026-11-19 09:00', $tz ), 3, array( array( 10, 14 ) ), array( 5 ), 120, 90 );
check( 'slots exist for the longest supply time', count( $sup ), 3 );
check( 'slots() passes cart supply', strpos( $ship, '$supply ? $supply[1] : 0' ) !== false, true );

/* --- پرداخت دوبارهٔ سفارش با درگاه محدود (۱.۷.۲) --- */
$post = array( 'vereskala_post_shipping', 'گسیل سپارش', 150000.0 );
$cour = array( 'vereskala_courier', 'پیک', 40000.0 );
$pick = array( 'vereskala_pickup', 'دریافت', 0.0 );
check( 'normal rate: free_shipping → post', VPC_Core::normal_rate( 'free_shipping:1', array( $post ) ), $post );
check( 'normal rate: free courier → paid courier', VPC_Core::normal_rate( 'vereskala_courier', array( $cour, $pick ) ), $cour );
check( 'normal rate: free rule → courier, not pickup', VPC_Core::normal_rate( 'vereskala_courier_rule_x', array( $pick, $cour ) ), $cour );
check( 'normal rate: pickup stays free', VPC_Core::normal_rate( 'vereskala_pickup', array( $cour, $pick ) ), null );
check( 'normal rate: khane isfahan stays free', VPC_Core::normal_rate( 'vereskala_free_hon_esfahan', array( array( 'vereskala_free_hon_esfahan', 'x', 0.0 ) ) ), null );
check( 'normal rate: club stays free', VPC_Core::normal_rate( 'free_shipping:1', array( array( 'vereskala_post_shipping', 'x — رایگان برای طلایی', 0.0 ) ) ), null );
check( 'normal rate: nothing offered', VPC_Core::normal_rate( 'free_shipping:1', array() ), null );
check( 'pay class loaded and initialised', substr_count( file_get_contents( $root . '/vereskala-checkout.php' ), 'VPC_Pay::init();' ) + substr_count( file_get_contents( $root . '/vereskala-checkout.php' ), 'class-vpc-pay.php' ), 2 );

/* --- شیوه‌های گسیل ویژه (۱.۲.۰) --- */
$FOOD  = 10; // خوراکی
$SNACK = 11; // زیردستهٔ خوراکی (والدها را item_cats می‌افزاید)
$BOOK  = 20;
$rules = VPC_Core::clean_rules(
	array(
		array( 'id' => 'food1', 'enabled' => '1', 'label' => 'گسیل رایگان خوراکی', 'cats' => array( (string) $FOOD ), 'cities' => 'اصفهان، شاهین شهر', 'cost' => '۰', 'match' => 'all', 'mode' => 'add' ),
		array( 'label' => '', 'cats' => array( 1 ) ),            // بی‌عنوان ← دور ریخته
		array( 'label' => 'بی‌دسته', 'cats' => array() ),          // بی‌دسته ← دور ریخته
	)
);
check( 'clean_rules drops incomplete rules', count( $rules ), 1 );
check( 'clean_rules parses cities (Persian comma)', $rules[0]['cities'], array( 'اصفهان', 'شاهین شهر' ) );
check( 'clean_rules Persian digit cost', $rules[0]['cost'], 0.0 );
check( 'clean_rules defaults (slot on when not sent)', array( $rules[0]['match'], $rules[0]['mode'], $rules[0]['slot'], $rules[0]['enabled'] ), array( 'all', 'add', true, true ) );
check( 'form slot=0 turns slot off', VPC_Core::clean_rules( array( array( 'label' => 'x', 'cats' => array( 1 ), 'slot' => '0' ) ) )[0]['slot'], false );
check( 'legacy saved map=false migrates to slot=false', VPC_Core::clean_rules( array( array( 'label' => 'x', 'cats' => array( 1 ), 'map' => false ) ) )[0]['slot'], false );
check( 'legacy map key dropped after clean', array_key_exists( 'map', VPC_Core::clean_rules( array( array( 'label' => 'x', 'cats' => array( 1 ), 'map' => true ) ) )[0] ), false );
check( 'form enabled=0 (hidden field) disables', VPC_Core::clean_rules( array( array( 'label' => 'x', 'cats' => array( 1 ), 'enabled' => '0' ) ) )[0]['enabled'], false );
check( 'clean_rules generates id when missing', (bool) preg_match( '/^[a-z0-9]{8}$/', VPC_Core::clean_rules( array( array( 'label' => 'x', 'cats' => array( 1 ) ) ) )[0]['id'] ), true );

$m = VPC_Core::match_rules( $rules, array( 'city' => 'اصفهان', 'items' => array( array( $FOOD ), array( $SNACK, $FOOD ) ) ) );
check( 'food in Isfahan → free rule is the only option, with slot', array( $m['only'], $m['rates'][0][0], $m['rates'][0][2] ), array( true, 'vereskala_courier_rule_food1', 0.0 ) );
check( 'rule courier id recognised', VPC_Core::is_rule_courier( $m['rates'][0][0] ), true );
check( 'normal courier is not a rule courier', VPC_Core::is_rule_courier( 'vereskala_courier' ), false );
$m = VPC_Core::match_rules( $rules, array( 'city' => 'شاهين‌شهر', 'items' => array( array( $FOOD ) ) ) );
check( 'second city with Arabic yeh + ZWNJ matches', count( $m['rates'] ), 1 );
$m = VPC_Core::match_rules( $rules, array( 'city' => 'تهران', 'items' => array( array( $FOOD ) ) ) );
check( 'food in Tehran → no rule', $m['rates'], array() );
$m = VPC_Core::match_rules( $rules, array( 'city' => 'اصفهان', 'items' => array( array( $FOOD ), array( $BOOK ) ) ) );
check( 'mixed cart + match=all → no rule', $m['rates'], array() );
$any = $rules;
$any[0]['match'] = 'any';
check( 'mixed cart + match=any → rule', count( VPC_Core::match_rules( $any, array( 'city' => 'اصفهان', 'items' => array( array( $FOOD ), array( $BOOK ) ) ) )['rates'] ), 1 );
check( 'empty cart → no rule', VPC_Core::match_rules( $rules, array( 'city' => 'اصفهان', 'items' => array() ) )['rates'], array() );
check( 'free rule hidden for nofree gateway', VPC_Core::match_rules( $rules, array( 'city' => 'اصفهان', 'items' => array( array( $FOOD ) ), 'nofree' => true ) )['rates'], array() );
$paid = $rules;
$paid[0]['cost'] = 20000.0;
$m = VPC_Core::match_rules( $paid, array( 'city' => 'اصفهان', 'items' => array( array( $FOOD ) ), 'nofree' => true ) );
check( 'paid add-rule kept for nofree gateway, beside other methods', array( count( $m['rates'] ), $m['only'] ), array( 1, false ) );
$both = array_merge( $paid, $rules );
$both[1]['id'] = 'food2';
check( 'free rule wins over paid rule', array_map( static function ( $r ) { return $r[2]; }, VPC_Core::match_rules( $both, array( 'city' => 'اصفهان', 'items' => array( array( $FOOD ) ) ) )['rates'] ), array( 0.0 ) );
$noslot = $rules;
$noslot[0]['slot'] = false;
check( 'slot off → plain rule id', VPC_Core::match_rules( $noslot, array( 'city' => 'اصفهان', 'items' => array( array( $FOOD ) ) ) )['rates'][0][0], 'vereskala_rule_food1' );
$off = $rules;
$off[0]['enabled'] = false;
check( 'disabled rule ignored', VPC_Core::match_rules( $off, array( 'city' => 'اصفهان', 'items' => array( array( $FOOD ) ) ) )['rates'], array() );
$cr = $rules;
$cr[0]['cost'] = 15000.0;
$cr[0]['mode'] = 'only';
$m = VPC_Core::match_rules( $cr, array( 'city' => 'اصفهان', 'items' => array( array( $FOOD ) ) ) );
check( 'paid only-rule in Isfahan uses courier id prefix (slot)', array( $m['only'], strpos( $m['rates'][0][0], VPC_Core::RATE_COURIER ) === 0 ), array( true, true ) );
$m = VPC_Core::match_rules( $cr, array( 'city' => 'شاهین شهر', 'items' => array( array( $FOOD ) ) ) );
check( 'slot flag ignored outside Isfahan', strpos( $m['rates'][0][0], VPC_Core::RATE_COURIER ), false );
$all_cities = $rules;
$all_cities[0]['cities'] = array();
check( 'no cities = every city', count( VPC_Core::match_rules( $all_cities, array( 'city' => 'تبریز', 'items' => array( array( $FOOD ) ) ) )['rates'] ), 1 );
$rs = file_get_contents( $root . '/includes/class-vpc-shipping.php' );
$rt = file_get_contents( $root . '/includes/class-vpc-settings.php' );
check( 'rules fed nofree from package, not payment method', strpos( $rs, "'nofree' => ! empty( \$package['vpc_nofree'] )" ) !== false, true );
check( 'item cats include parent categories', strpos( $rs, "get_ancestors( \$id, 'product_cat', 'taxonomy' )" ) !== false, true );
check( 'rules saved through clean_rules', strpos( $rt, 'update_option( self::RULES, VPC_Core::clean_rules( $raw ), false )' ) !== false, true );
check( 'JS shows slot block from chosen method (not city text)', strpos( $js, "\$box.prop('hidden', !courierChosen());" ) !== false, true );
check( 'upgrade deletes Neshan service key', strpos( $rt, "'vpc_neshan_service_key'," ) !== false && strpos( $rt, 'delete_option( $key );' ) !== false, true );
check( 'upgrade runs on admin_init and is versioned', strpos( $rt, "add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ) )" ) !== false && strpos( $rt, 'update_option( self::DB_VERSION, VPC_VERSION )' ) !== false, true );
check( '1.4.0 fixed fee migrates to no-location fee', strpos( $rt, "get_option( 'vpc_courier_cost', get_option( 'vpc_courier_base', false ) )" ) !== false, true );
check( 'distance settings present', strpos( $rt, "\$num( 'vpc_courier_per_km'" ) !== false && strpos( $rt, "\$num( 'vpc_courier_nopin'" ) !== false, true );
check( 'distance settings NOT deleted on upgrade', preg_match( "/const OBSOLETE = array\([^)]*vpc_courier_base/s", $rt ), 0 );
check( 'no Neshan fields in settings', strpos( $rt, "'id' => 'vpc_neshan" ), false );
$adm = file_get_contents( $root . '/assets/js/admin.js' );
check( 'every settings section belongs to a tab', substr_count( $rt, "'type' => 'title', 'vpc_tab' =>" ), substr_count( $rt, "'type' => 'title'" ) );
check( 'saved tab remembered after save', strpos( $rt, "'#' . \$tab" ) !== false && strpos( $adm, "#vpc_tab" ) !== false, true );
check( 'checkboxes post explicit 0 (hidden before checkbox)', strpos( $rt, '[slot]" value="0">' ) !== false && strpos( $rt, '[enabled]" value="0">' ) !== false, true );
check( 'rules field not saved by save_fields', strpos( $rt, "'type' => 'vpc_rules', 'is_option' => false" ) !== false, true );

/* --- نگهبان باگ ۱.۰.۰: دکمهٔ ذخیره در زبانهٔ حمل و نقل کار نمی‌کرد --- */
$set = file_get_contents( $root . '/includes/class-vpc-settings.php' );
check( 'settings NOT inside WooCommerce shipping tab', preg_match( "/add_filter\(\s*'woocommerce_get_(settings|sections)_shipping'/", $set ), 0 );
check( 'own admin page registered', strpos( $set, "add_submenu_page( 'woocommerce'" ) !== false, true );
check( 'own save handler on load- hook', strpos( $set, "add_action( 'load-' . \$hook, array( __CLASS__, 'maybe_save' ) )" ) !== false, true );
check( 'save checks nonce', strpos( $set, "check_admin_referer( 'vpc_settings_save', 'vpc_nonce' )" ) !== false, true );
check( 'save checks capability', strpos( $set, "current_user_can( 'manage_woocommerce' )" ) !== false, true );
check( 'form posts the save flag the handler expects', strpos( $set, 'name="vpc_save"' ) !== false && strpos( $set, "empty( \$_POST['vpc_save'] )" ) !== false, true );
check( 'nonce field name matches check', strpos( $set, "wp_nonce_field( 'vpc_settings_save', 'vpc_nonce' )" ) !== false, true );
check( 'same field list used for output and save', substr_count( $set, 'self::fields( array(), self::SECTION )' ), 2 );
check( 'shipping cache flushed after save', strpos( $set, 'self::flush();' ) !== false, true );

/* --- ۱.۶.۰: برگهٔ «شیوه گسیل» پویا --- */
$live = $cfg;
$live['tiers'] = VPC_Core::parse_tiers( "500=179000\n800=199000\n1000=209000\n1500=235000\n2000=250000\n4000=289000" );
$pt = VPC_Core::post_table( $live );
check( 'post table: one row per tier', count( $pt['rows'] ), 6 );
check( 'post table: first row', $pt['rows'][0], array( 'تا ۵۰۰ گرم', '۱۷۹٬۰۰۰ تومان' ) );
check( 'post table: middle row', $pt['rows'][3], array( 'بیش از ۱ کیلو تا ۱٫۵ کیلو', '۲۳۵٬۰۰۰ تومان' ) );
check( 'post table: extra step text', $pt['extra'], 'بیش از ۴ کیلو: به ازای هر ۳۰۰ گرم بیشتر، ۵۰٬۰۰۰ تومان افزوده می‌شود' );
check( 'post table: max weight', $pt['max'], '۱۰ کیلو' );
// هر ردیف جدول همان چیزی است که weight_cost برای بالاترین وزنِ آن ردیف می‌گیرد.
$i = 0;
foreach ( $live['tiers'] as $max => $cost ) {
	check( "post table row $i = weight_cost($max)", $pt['rows'][ $i ][1], VPC_Core::money( VPC_Core::weight_cost( $max, $live ) ) );
	$i++;
}
check( 'money: Persian digits + Persian separator', VPC_Core::money( 42500 ), '۴۲٬۵۰۰ تومان' );
check( 'weight label grams', VPC_Core::weight_label( 300 ), '۳۰۰ گرم' );
check( 'weight label kilos', VPC_Core::weight_label( 2000 ), '۲ کیلو' );
$live['courier_base']   = 42500;
$live['courier_per_km'] = 7500;
$ex = VPC_Core::courier_examples( $live );
check( 'courier examples end at max km', end( $ex )[0], 25 );
check( 'courier examples use courier_cost', $ex[0], array( 2, VPC_Core::courier_cost( 2, $live ) ) );
check( 'courier example 10 km = 42500 + 10*7500, rounded up to 1000', $ex[2][1], 118000.0 );
check( 'courier examples skip km beyond range', count( VPC_Core::courier_examples( array( 'courier_max_km' => 6 ) + $live ) ), 3 );
check( 'free threshold: lowest enabled min', VPC_Core::free_threshold( array(
	array( 'enabled' => true, 'requires' => 'min_amount', 'min' => '5500000' ),
	array( 'enabled' => false, 'requires' => 'min_amount', 'min' => '1000' ),
	array( 'enabled' => true, 'requires' => 'coupon', 'min' => '2000' ),
	array( 'enabled' => true, 'requires' => 'either', 'min' => '۷۰۰۰۰۰۰' ),
) ), 5500000.0 );
check( 'free threshold: none', VPC_Core::free_threshold( array() ), 0.0 );
// باگ پنهان: [""] از فهرست خالی intval می‌شد ← ۰ = یکشنبه تعطیل.
check( 'empty closed-days list closes nothing', VPC_Core::clean_closed_days( array( '' ) ), array() );
check( 'closed days keep real days', VPC_Core::clean_closed_days( array( '5', '', '۵', 'x', '9' ) ), array( 5 ) );
check( 'day names', VPC_Core::day_names( array( 5, 0 ) ), array( 'جمعه', 'یکشنبه' ) );
$info = file_get_contents( $root . '/includes/class-vpc-info.php' );
$main = file_get_contents( $root . '/vereskala-checkout.php' );
check( 'slots() reads cleaned closed days', strpos( $ship, 'VPC_Core::clean_closed_days( VPC_Settings::get( \'vpc_closed_days\' ) )' ) !== false, true );
check( 'shortcode registered', strpos( $info, "add_shortcode( self::SHORTCODE" ) !== false && strpos( $info, "const SHORTCODE = 'vereskala_shipping';" ) !== false, true );
check( 'info class loaded and initialised', strpos( $main, "class-vpc-info.php" ) !== false && strpos( $main, 'VPC_Info::init();' ) !== false, true );
check( 'page reads the same cfg as the rates', strpos( $info, '$cfg = VPC_Settings::cfg();' ) !== false && strpos( $info, 'VPC_Core::post_table( $cfg )' ) !== false && strpos( $info, 'VPC_Core::courier_examples( $cfg )' ) !== false, true );
check( 'free threshold read from WooCommerce free_shipping', strpos( $info, "'free_shipping' !== \$m->id" ) !== false, true );
check( 'club free shipping read from Vereskonto tiers', strpos( $info, "\$tiers->perk( \$slug, 'free_shipping' )" ) !== false, true );
check( 'club lookup guarded (works without Vereskonto)', strpos( $info, "class_exists( 'VKL_Loyalty_Tiers' )" ) !== false && strpos( $info, 'catch ( Throwable $e )' ) !== false, true );
check( 'no hard-coded toman amounts in page code', preg_match( '/\b\d{4,}\b/', preg_replace( '/0\.\d+|\d{4}-\d|LIMIT 50/', '', $info ) ), 0 );
foreach ( array( 'vpc_courier_base', 'woocommerce_free_shipping_8_settings', 'vkl_loyalty_tier_perks', 'vpc_ship_rules' ) as $opt ) {
	check( "option $opt purges pages", (bool) preg_match( '/^(vpc_|woocommerce_free_shipping_\d+_settings$|vkl_loyalty_)/', $opt ), true );
}
check( 'unrelated option does not purge', (bool) preg_match( '/^(vpc_|woocommerce_free_shipping_\d+_settings$|vkl_loyalty_)/', 'blogname' ), false );
check( 'purge pattern in code matches test', strpos( $info, "'/^(vpc_|woocommerce_free_shipping_\\d+_settings$|vkl_loyalty_)/'" ) !== false, true );
check( 'purge runs once at shutdown via LiteSpeed', strpos( $info, "add_action( 'shutdown', array( __CLASS__, 'purge' ) )" ) !== false && strpos( $info, "do_action( 'litespeed_purge_post', \$id )" ) !== false, true );
check( 'club page purged too', strpos( $info, "'vereskonto_club'" ) !== false, true );
check( 'FAQ schema built from the same answers', strpos( $info, "'FAQPage'" ) !== false && strpos( $info, '$q = self::faq( $d );' ) !== false, true );
check( 'shortcode output escaped', substr_count( $info, 'esc_html(' ) >= 25, true );

echo "passed: $pass, failed: $fail\n";
exit( $fail ? 1 : 0 );
