<?php
/**
 * [vereskala_shipping] — هزینه و زمان گسیل برای برگهٔ «شیوه گسیل»، خوانده از همان تنظیماتی که نرخ را می‌سازند.
 *
 * هیچ عددی در این پرونده یا در برگه نوشته نمی‌شود: پیک اصفهان، پله‌های پست، زمان گسیل و قاعده‌های ویژه
 * از VPC_Settings، مرز گسیل رایگان همگانی از روش «حمل و نقل رایگان» ووکامرس، و مرز ویژهٔ اعضای باشگاه
 * از جایگاه‌های ورسکونتو (اگر فعال باشد). با ذخیرهٔ هر یک، کش LiteSpeed برگه‌های دارای این کد پاک می‌شود.
 *
 * نمونه‌ها:
 *   [vereskala_shipping]                    همه
 *   [vereskala_shipping show="free,isfahan"] فقط این بخش‌ها (free, isfahan, post, rules, faq)
 *
 * @package VereskalaCheckout
 */

defined( 'ABSPATH' ) || exit;

final class VPC_Info {

	const SHORTCODE = 'vereskala_shipping';
	const SECTIONS  = array( 'free', 'isfahan', 'post', 'rules', 'faq' );

	/** کدهای کوتاهی که برگه‌شان با دگرگونی تنظیمات گسیل یا باشگاه باید از کش پاک شود. */
	const PURGE_SHORTCODES = array( 'vereskala_shipping', 'vereskonto_club' );

	/** @var bool */
	private static $dirty = false;

	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );

		// پاک‌سازی کش: تنظیمات این افزونه، روش «حمل و نقل رایگان» ووکامرس و باشگاه ورسکونتو.
		add_action( 'updated_option', array( __CLASS__, 'watch_option' ), 10, 1 );
		add_action( 'added_option', array( __CLASS__, 'watch_option' ), 10, 1 );
		add_action( 'woocommerce_shipping_zone_method_status_toggled', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'woocommerce_shipping_zone_method_added', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'woocommerce_shipping_zone_method_deleted', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'shutdown', array( __CLASS__, 'purge' ) );
	}

	/* ------------------------------------------------------------------ */
	/* کش                                                                   */
	/* ------------------------------------------------------------------ */

	/** گزینه‌ای که بر برگه‌های گسیل یا باشگاه اثر دارد؟ */
	public static function affects_pages( $option ) {
		return (bool) preg_match( '/^(vpc_|woocommerce_free_shipping_\d+_settings$|vkl_loyalty_)/', (string) $option );
	}

	public static function watch_option( $option ) {
		if ( self::affects_pages( $option ) ) {
			self::$dirty = true;
		}
	}

	public static function mark_dirty() {
		self::$dirty = true;
	}

	/** یک بار در پایان درخواست: برگه‌ها و بلوک‌های HTML دارای این کدها از کش LiteSpeed پاک می‌شوند. */
	public static function purge() {
		if ( ! self::$dirty ) {
			return;
		}
		self::$dirty = false;
		foreach ( self::pages_with_shortcodes() as $id ) {
			clean_post_cache( $id );
			do_action( 'litespeed_purge_post', $id );
		}
	}

	/** @return int[] */
	public static function pages_with_shortcodes() {
		global $wpdb;
		$like = array();
		$args = array();
		foreach ( self::PURGE_SHORTCODES as $code ) {
			$like[] = 'post_content LIKE %s';
			$args[] = '%' . $wpdb->esc_like( '[' . $code ) . '%';
		}
		$sql = "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND (" . implode( ' OR ', $like ) . ') LIMIT 50';
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, $args ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- جای‌نگهدارها بالا ساخته شده‌اند.
	}

	/* ------------------------------------------------------------------ */
	/* داده‌ها                                                              */
	/* ------------------------------------------------------------------ */

	/** کمترین مرز «حمل و نقل رایگان» فعال در همهٔ منطقه‌ها (۰ = ندارد). */
	public static function wc_free_threshold() {
		if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
			return 0.0;
		}
		$methods = array();
		$zones   = WC_Shipping_Zones::get_zones();
		$all     = array();
		foreach ( $zones as $z ) {
			$all = array_merge( $all, isset( $z['shipping_methods'] ) ? (array) $z['shipping_methods'] : array() );
		}
		try {
			$all = array_merge( $all, ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods() );
		} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
		}
		foreach ( $all as $m ) {
			if ( ! is_object( $m ) || 'free_shipping' !== $m->id ) {
				continue;
			}
			$methods[] = array(
				'enabled'  => 'yes' === $m->enabled,
				'requires' => isset( $m->requires ) ? (string) $m->requires : '',
				'min'      => isset( $m->min_amount ) ? $m->min_amount : 0,
			);
		}
		return VPC_Core::free_threshold( $methods );
	}

	/**
	 * گسیل رایگان جایگاه‌های باشگاه ورسکونتو — همان داده‌ای که پیش‌نمایش باشگاه و نرخ سبد می‌خوانند.
	 *
	 * @return array [ [icon, name, min, cap] ]
	 */
	public static function club_free() {
		if ( ! function_exists( 'vkl' ) || ! class_exists( 'VKL_Loyalty_Tiers' ) ) {
			return array();
		}
		try {
			if ( ! vkl( 'config' )->get_bool( 'loyalty_enabled', false ) ) {
				return array();
			}
			$tiers = vkl( 'loyalty.tiers' );
			$out   = array();
			foreach ( VKL_Loyalty_Tiers::SLUGS as $slug ) {
				$perk = $tiers->perk( $slug, 'free_shipping' );
				if ( null === $perk ) {
					continue;
				}
				$out[] = array(
					isset( VKL_Loyalty_Tiers::ICONS[ $slug ] ) ? VKL_Loyalty_Tiers::ICONS[ $slug ] : '',
					$tiers->name( $slug ),
					(float) ( isset( $perk['min'] ) ? $perk['min'] : 0 ),
					(float) ( isset( $perk['cap'] ) ? $perk['cap'] : 0 ),
				);
			}
			return $out;
		} catch ( Throwable $e ) {
			return array();
		}
	}

	/** نام درگاه‌هایی که گسیل رایگان ندارند. */
	public static function nofree_titles() {
		$ids = VPC_Settings::nofree_gateways();
		if ( ! $ids || ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return array();
		}
		$all = WC()->payment_gateways()->payment_gateways();
		$out = array();
		foreach ( $ids as $id ) {
			if ( isset( $all[ $id ] ) && 'yes' === $all[ $id ]->enabled ) {
				$title = $all[ $id ]->get_title();
				$out[] = wp_strip_all_tags( $title ? $title : $id );
			}
		}
		return $out;
	}

	/** قاعده‌های فعال با نام دسته‌ها. */
	public static function rules() {
		$out = array();
		foreach ( VPC_Settings::rules() as $r ) {
			if ( empty( $r['enabled'] ) ) {
				continue;
			}
			$cats = array();
			foreach ( $r['cats'] as $id ) {
				$t = get_term( (int) $id, 'product_cat' );
				if ( $t && ! is_wp_error( $t ) ) {
					$cats[] = array( $t->name, get_term_link( $t ) );
				}
			}
			$out[] = array(
				'label'  => $r['label'],
				'cats'   => $cats,
				'cities' => $r['cities'],
				'cost'   => (float) $r['cost'],
				'all'    => 'all' === $r['match'],
			);
		}
		return $out;
	}

	public static function slots_info() {
		$closed = VPC_Core::clean_closed_days( VPC_Settings::get( 'vpc_closed_days' ) );
		return array(
			'days'   => max( 1, (int) VPC_Core::latin_digits( VPC_Settings::get( 'vpc_slot_days' ) ) ),
			'slots'  => VPC_Core::parse_slots( VPC_Settings::get( 'vpc_slots' ) ),
			'closed' => VPC_Core::day_names( $closed ),
			'lead'   => (int) VPC_Core::latin_digits( VPC_Settings::get( 'vpc_slot_lead_min' ) ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* نمایش                                                                */
	/* ------------------------------------------------------------------ */

	public static function assets() {
		$file = plugin_dir_path( VPC_FILE ) . 'assets/css/info.css';
		wp_register_style( 'vpc-info', plugin_dir_url( VPC_FILE ) . 'assets/css/info.css', array(), (string) filemtime( $file ) );
		$post = get_post();
		if ( is_singular() && $post && has_shortcode( (string) $post->post_content, self::SHORTCODE ) ) {
			wp_enqueue_style( 'vpc-info' );
		}
	}

	/** نشانی برگهٔ باشگاه: نخستین برگهٔ منتشرشده‌ای که [vereskonto_club] دارد. */
	private static function club_url() {
		global $wpdb;
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID LIMIT 1", '%' . $wpdb->esc_like( '[vereskonto_club' ) . '%' ) );
		return $id ? get_permalink( $id ) : '';
	}

	private static function fa( $n ) {
		return VPC_Core::fa_digits( $n );
	}

	private static function list_fa( $items ) {
		$items = array_values( $items );
		if ( count( $items ) < 2 ) {
			return implode( '', $items );
		}
		$last = array_pop( $items );
		return implode( '، ', $items ) . ' و ' . $last;
	}

	/** «ساعت ۱۰ تا ۱۴ یا ۱۶ تا ۲۰» */
	private static function slots_text( $slots ) {
		$parts = array();
		foreach ( $slots as $s ) {
			$parts[] = self::fa( $s[0] ) . ' تا ' . self::fa( $s[1] );
		}
		return $parts ? 'ساعت ' . implode( ' یا ', $parts ) : '';
	}

	/** پاسخ‌های پرسش‌های پرتکرار، ساخته از همان داده‌ها. */
	public static function faq( $d ) {
		$cfg = $d['cfg'];
		$q   = array();

		$q[] = array(
			'هزینهٔ ارسال در اصفهان چگونه حساب می‌شود؟',
			sprintf(
				'پیک ورسکالا در اصفهان %s پایه به‌علاوهٔ %s برای هر کیلومتر راه تا نشانی شما می‌گیرد؛ فاصله از محل نشانی‌ای که روی نقشه ثبت کرده‌اید حساب می‌شود. برای نشانی بدون محل روی نقشه %s است و دریافت از فروشگاه رایگان است.',
				VPC_Core::money( $cfg['courier_base'] ),
				VPC_Core::money( $cfg['courier_per_km'] ),
				VPC_Core::money( $cfg['courier_nopin'] )
			),
		);

		if ( $d['post']['rows'] ) {
			$first = reset( $cfg['tiers'] );
			$q[]   = array(
				'هزینهٔ ارسال به شهرهای دیگر چقدر است؟',
				sprintf( 'هزینهٔ گسیل پستی به وزن بسته بستگی دارد و از %s برای بسته‌های تا %s آغاز می‌شود. جدول کامل در همین برگه آمده است.', VPC_Core::money( $first ), VPC_Core::weight_label( key( $cfg['tiers'] ) ) ),
			);
		}

		if ( $d['free'] > 0 || $d['club'] ) {
			$a = '';
			if ( $d['free'] > 0 ) {
				$a = sprintf( 'برای همهٔ خریداران، سپارش‌های از %s به بالا ارسال رایگان دارند', VPC_Core::money( $d['free'] ) );
				$a .= '.';
			}
			if ( $d['club'] ) {
				$parts = array();
				foreach ( $d['club'] as $c ) {
					$parts[] = $c[1] . ( $c[2] > 0 ? ' از ' . VPC_Core::money( $c[2] ) : ' در هر سپارش' );
				}
				$a .= ' اعضای باشگاه مشتریان: جایگاه ' . implode( '، ', $parts ) . '.';
			}
			if ( $d['free'] > 0 && $d['nofree'] ) {
				$a .= ' ارسال رایگان همگانی شامل پرداخت با ' . self::list_fa( $d['nofree'] ) . ' نمی‌شود.';
			}
			$q[] = array( 'از چه مبلغی ارسال رایگان است؟', trim( $a ) );
		}

		if ( $d['slots']['slots'] ) {
			$a   = sprintf( 'هنگام ثبت سپارش، زمان تحویل را خودتان از %s روز آینده و در بازهٔ %s برمی‌گزینید.', self::fa( $d['slots']['days'] ), self::slots_text( $d['slots']['slots'] ) );
			$a  .= $d['slots']['closed'] ? ' ' . self::list_fa( $d['slots']['closed'] ) . '‌ها گسیل نداریم.' : ' همهٔ روزهای هفته، حتی روزهای تعطیل، گسیل داریم.';
			$q[] = array( 'سپارش در اصفهان کی می‌رسد؟', $a );
		}

		$q[] = array(
			'بیشترین وزن یک سپارش چقدر است؟',
			sprintf( 'وزن هر سپارش حداکثر %s است. برای کالاهای بیشتر، آن‌ها را در دو سپارش جدا ثبت کنید.', VPC_Core::weight_label( $cfg['max_weight_g'] ) ),
		);

		return $q;
	}

	/** همهٔ داده‌ها، یک بار برای هر برگه. */
	public static function data() {
		static $d = null;
		if ( null === $d ) {
			$cfg = VPC_Settings::cfg();
			$d   = array(
				'cfg'      => $cfg,
				'free'     => self::wc_free_threshold(),
				'club'     => self::club_free(),
				'nofree'   => self::nofree_titles(),
				'rules'    => self::rules(),
				'slots'    => self::slots_info(),
				'post'     => VPC_Core::post_table( $cfg ),
				'examples' => VPC_Core::courier_examples( $cfg ),
			);
		}
		return $d;
	}

	/**
	 * @param array|string $atts ویژگی‌ها.
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'show' => 'all' ), $atts, self::SHORTCODE );
		$show = array_filter( array_map( 'trim', explode( ',', strtolower( (string) $atts['show'] ) ) ) );
		if ( ! $show || in_array( 'all', $show, true ) ) {
			$show = self::SECTIONS;
		}
		wp_enqueue_style( 'vpc-info' );

		$d   = self::data();
		$out = '';
		foreach ( self::SECTIONS as $s ) {
			if ( in_array( $s, $show, true ) ) {
				$out .= call_user_func( array( __CLASS__, 'render_' . $s ), $d );
			}
		}
		return '<div class="vps" dir="rtl">' . $out . '</div>';
	}

	public static function render_free( $d ) {
		if ( $d['free'] <= 0 && ! $d['club'] ) {
			return '';
		}
		$h  = '<section class="vps-free"><div class="vps-free__icon" aria-hidden="true">🎁</div><div class="vps-free__body">';
		$h .= '<h3>ارسال رایگان</h3><ul>';
		if ( $d['free'] > 0 ) {
			$h .= '<li>برای همهٔ خریداران، سپارش‌های از <strong>' . esc_html( VPC_Core::money( $d['free'] ) ) . '</strong> به بالا</li>';
		}
		foreach ( $d['club'] as $c ) {
			$line = $c[2] > 0 ? 'از <strong>' . esc_html( VPC_Core::money( $c[2] ) ) . '</strong>' : 'در هر سپارش';
			if ( $c[3] > 0 ) {
				$line .= '، تا ' . esc_html( VPC_Core::money( $c[3] ) ) . ' از هزینهٔ گسیل';
			}
			$club = self::club_url();
			$name = $club ? '<a href="' . esc_url( $club ) . '">باشگاه مشتریان</a>' : 'باشگاه مشتریان';
			$h   .= '<li>' . esc_html( $c[0] ) . ' اعضای جایگاه ' . esc_html( $c[1] ) . ' ' . $name . ': ' . $line . '</li>';
		}
		$h .= '</ul>';
		if ( $d['free'] > 0 && $d['nofree'] ) {
			$h .= '<p class="vps-muted">ارسال رایگان همگانی شامل پرداخت با ' . esc_html( self::list_fa( $d['nofree'] ) ) . ' نمی‌شود.' . ( $d['club'] ? ' ارسال رایگان باشگاه مشتریان با همهٔ روش‌های پرداخت برقرار است.' : '' ) . '</p>';
		}
		return $h . '</div></section>';
	}

	public static function render_isfahan( $d ) {
		$cfg = $d['cfg'];
		$sl  = $d['slots'];
		$h   = '<section class="vps-card vps-isf"><header><span class="vps-ic" aria-hidden="true">🛵</span><div><h3>پیک ورسکالا در اصفهان</h3>';
		$h  .= '<p>تحویل در همان بازه‌ای که خودتان برمی‌گزینید</p></div></header>';

		$h .= '<div class="vps-facts">';
		$h .= '<div><b>' . esc_html( VPC_Core::money( $cfg['courier_base'] ) ) . '</b><span>هزینهٔ پایه</span></div>';
		$h .= '<div><b>' . esc_html( VPC_Core::money( $cfg['courier_per_km'] ) ) . '</b><span>هر کیلومتر راه</span></div>';
		$h .= '<div><b>' . esc_html( self::fa( (string) (float) $cfg['courier_max_km'] ) ) . ' کیلومتر</b><span>برد پیک از انبار</span></div>';
		$h .= '</div>';

		if ( $d['examples'] ) {
			$h .= '<div class="vps-tw"><table class="vps-table"><caption>نمونهٔ هزینهٔ پیک بر پایهٔ فاصله</caption><thead><tr><th scope="col">فاصلهٔ راه تا نشانی</th><th scope="col">هزینهٔ پیک</th></tr></thead><tbody>';
			foreach ( $d['examples'] as $e ) {
				$h .= '<tr><td>' . esc_html( self::fa( $e[0] ) ) . ' کیلومتر</td><td>' . esc_html( VPC_Core::money( $e[1] ) ) . '</td></tr>';
			}
			$h .= '</tbody></table></div>';
		}

		$h .= '<ul class="vps-list">';
		$h .= '<li>فاصله از محل نشانی‌ای که در <a href="' . esc_url( wc_get_account_endpoint_url( 'dashboard' ) ) . '">حساب کاربری</a> روی نقشه ثبت کرده‌اید، تا انبار ورسکالا حساب و به کیلومتر بالاتر گرد می‌شود.</li>';
		$h .= '<li>نشانی بدون محل روی نقشه: <strong>' . esc_html( VPC_Core::money( $cfg['courier_nopin'] ) ) . '</strong></li>';
		$h .= '<li>بیرون از برد پیک، سپارش با گسیل پستی فرستاده می‌شود.</li>';
		$h .= '<li>دریافت از فروشگاه: <strong>رایگان</strong></li>';
		$h .= '<li>نشانی‌های محلهٔ خانه اصفهان: ارسال رایگان</li>';
		$h .= '</ul>';

		if ( $sl['slots'] ) {
			$h .= '<div class="vps-slots"><h4>⏰ زمان تحویل</h4><p>هنگام ثبت سپارش، روز و بازهٔ تحویل را از <strong>' . esc_html( self::fa( $sl['days'] ) ) . ' روز آینده</strong> برمی‌گزینید:</p><div class="vps-chips">';
			foreach ( $sl['slots'] as $s ) {
				$h .= '<span>ساعت ' . esc_html( self::fa( $s[0] ) . ' تا ' . self::fa( $s[1] ) ) . '</span>';
			}
			$h .= '</div><p class="vps-muted">';
			$h .= $sl['closed'] ? esc_html( self::list_fa( $sl['closed'] ) ) . '‌ها گسیل نداریم.' : 'همهٔ روزهای هفته، حتی روزهای تعطیل، گسیل داریم.';
			if ( $sl['lead'] > 0 ) {
				$h .= ' هر بازه ' . esc_html( self::lead_text( $sl['lead'] ) ) . ' پیش از آغازش بسته می‌شود.';
			}
			$h .= '</p></div>';
		}
		return $h . '</section>';
	}

	private static function lead_text( $minutes ) {
		if ( $minutes >= 60 && 0 === $minutes % 60 ) {
			return self::fa( $minutes / 60 ) . ' ساعت';
		}
		return self::fa( $minutes ) . ' دقیقه';
	}

	public static function render_post( $d ) {
		$t = $d['post'];
		if ( ! $t['rows'] ) {
			return '';
		}
		$h  = '<section class="vps-card vps-post"><header><span class="vps-ic" aria-hidden="true">📮</span><div><h3>ارسال به سراسر ایران</h3>';
		$h .= '<p>با پست پیشتاز، هزینه بر پایهٔ وزن بسته</p></div></header>';
		$h .= '<div class="vps-tw"><table class="vps-table"><thead><tr><th scope="col">وزن بسته</th><th scope="col">هزینهٔ ارسال</th></tr></thead><tbody>';
		foreach ( $t['rows'] as $r ) {
			$h .= '<tr><td>' . esc_html( $r[0] ) . '</td><td>' . esc_html( $r[1] ) . '</td></tr>';
		}
		$h .= '</tbody></table></div><ul class="vps-list">';
		if ( $t['extra'] ) {
			$h .= '<li>' . esc_html( $t['extra'] ) . '.</li>';
		}
		$h .= '<li>بیشترین وزن یک سپارش: <strong>' . esc_html( $t['max'] ) . '</strong></li>';
		$h .= '<li>وزن بسته از وزن کالاهای سبد حساب می‌شود و هزینهٔ دقیق در برگهٔ پرداخت نمایش داده می‌شود.</li>';
		return $h . '</ul></section>';
	}

	public static function render_rules( $d ) {
		if ( ! $d['rules'] ) {
			return '';
		}
		$h = '<section class="vps-card vps-rules"><header><span class="vps-ic" aria-hidden="true">⭐</span><div><h3>ارسال ویژهٔ برخی کالاها</h3></div></header><ul class="vps-list">';
		foreach ( $d['rules'] as $r ) {
			$cats = array();
			foreach ( $r['cats'] as $c ) {
				$cats[] = is_wp_error( $c[1] ) ? esc_html( $c[0] ) : '<a href="' . esc_url( $c[1] ) . '">' . esc_html( $c[0] ) . '</a>';
			}
			$where = $r['cities'] ? 'در ' . esc_html( self::list_fa( $r['cities'] ) ) : 'در همهٔ شهرها';
			$cost  = $r['cost'] > 0 ? esc_html( VPC_Core::money( $r['cost'] ) ) : '<strong>رایگان</strong>';
			$cond  = $r['all'] ? ' (وقتی همهٔ کالاهای سبد از این دسته‌ها باشند)' : '';
			$h    .= '<li><strong>' . esc_html( $r['label'] ) . '</strong>: ' . implode( '، ', $cats ) . ' ' . $where . ' — ' . $cost . esc_html( $cond ) . '</li>';
		}
		return $h . '</ul></section>';
	}

	public static function render_faq( $d ) {
		$q = self::faq( $d );
		if ( ! $q ) {
			return '';
		}
		$h      = '<section class="vps-faq"><h2>پرسش‌های پرتکرار ارسال سپارش</h2>';
		$schema = array();
		foreach ( $q as $i ) {
			$h       .= '<details><summary>' . esc_html( $i[0] ) . '</summary><p>' . esc_html( $i[1] ) . '</p></details>';
			$schema[] = array(
				'@type'          => 'Question',
				'name'           => $i[0],
				'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $i[1] ),
			);
		}
		$h .= '</section>';
		$h .= '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $schema ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>';
		return $h;
	}
}
