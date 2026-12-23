<?php
/**
 * تنظیمات: پیشخوان ← ووکامرس ← «تسویه‌حساب ورسکالا» (برگهٔ مستقل).
 *
 * @package VereskalaCheckout
 */

defined( 'ABSPATH' ) || exit;

final class VPC_Settings {

	const SECTION = 'vereskala_checkout';

	/** گزینه‌های نقشهٔ نشان که از ۱.۴.۰ کنار رفته‌اند (در ارتقا پاک می‌شوند، از جمله کلید سرویس). */
	const OBSOLETE = array(
		'vpc_neshan_web_key',
		'vpc_neshan_service_key',
		'vpc_neshan_sdk_js',
		'vpc_neshan_sdk_css',
	);

	/** پیش‌فرض‌ها. مختصات انبار از پیوند نقشهٔ ارسالی (۳۲٫۷۰۸۰۹۵، ۵۱٫۶۲۹۵۵۸). */
	public static function defaults() {
		return array(
			'vpc_store_lat'          => '32.708095',
			'vpc_store_lng'          => '51.629558',
			'vpc_courier_base'       => '40000',
			'vpc_courier_per_km'     => '6000',
			'vpc_courier_max_km'     => '25',
			'vpc_road_factor'        => '1.3',
			'vpc_courier_round'      => '1000',
			'vpc_courier_nopin'      => '40000',
			'vpc_post_tiers'         => "500=150000\n800=180000\n1000=199000\n1500=235000\n2000=290000\n4000=389000",
			'vpc_post_extra_step_g'  => '300',
			'vpc_post_extra_cost'    => '50000',
			'vpc_max_weight_g'       => '10000',
			'vpc_slot_days'          => '3',
			'vpc_slots'              => "10-14\n16-20",
			'vpc_closed_days'        => array( '5' ),
			'vpc_slot_lead_min'      => '120',
			'vpc_nofree_gateways'    => array(),
			'vpc_nofree_note'        => 'ارسال رایگان همگانی شامل این روش پرداخت نمی‌شود.',
			'vpc_supply_product_text' => 'این کالا از تأمین‌کننده تهیه می‌شود و {days} پس از سپارش به چرخهٔ گسیل افزوده می‌شود.',
			'vpc_supply_cart_text'   => 'برخی کالاهای این سپارش از تأمین‌کننده تهیه می‌شوند. زمان تأمین: {days}؛ همهٔ سپارش پس از آن یک‌جا گسیل می‌شود.',
			'vpc_compact_layout'     => 'yes',
			'vpc_hide_country'       => 'yes',
		);
	}

	public static function get( $key ) {
		$d = self::defaults();
		return get_option( $key, isset( $d[ $key ] ) ? $d[ $key ] : '' );
	}

	/** پیکربندی برای VPC_Core. */
	public static function cfg() {
		static $cfg = null;
		if ( null !== $cfg ) {
			return $cfg;
		}
		$n   = static function ( $k ) {
			return (float) VPC_Core::latin_digits( VPC_Settings::get( $k ) );
		};
		$cfg = array(
			'store_lat'      => $n( 'vpc_store_lat' ),
			'store_lng'      => $n( 'vpc_store_lng' ),
			'courier_base'   => $n( 'vpc_courier_base' ),
			'courier_per_km' => $n( 'vpc_courier_per_km' ),
			'courier_max_km' => $n( 'vpc_courier_max_km' ),
			'road_factor'    => $n( 'vpc_road_factor' ),
			'courier_round'  => $n( 'vpc_courier_round' ),
			'courier_nopin'  => $n( 'vpc_courier_nopin' ),
			'tiers'          => VPC_Core::parse_tiers( self::get( 'vpc_post_tiers' ) ),
			'extra_step_g'   => $n( 'vpc_post_extra_step_g' ),
			'extra_cost'     => $n( 'vpc_post_extra_cost' ),
			'max_weight_g'   => $n( 'vpc_max_weight_g' ),
		);
		return $cfg;
	}

	const PAGE = 'vereskala-checkout';

	/**
	 * برگهٔ تنظیمات مستقل زیر منوی ووکامرس.
	 *
	 * در نسخه‌های تازهٔ ووکامرس، زبانهٔ «حمل و نقل» ممکن است با رابط تازهٔ React
	 * (Settings UI) نمایش داده شود که دکمهٔ ذخیرهٔ کلاسیک را پنهان یا بی‌اثر می‌کند.
	 * برای همین فرم و ذخیره را خودمان انجام می‌دهیم و به آن زبانه وابسته نیستیم.
	 */
	/** شناسهٔ درگاه‌هایی که ارسال رایگان ندارند. */
	public static function nofree_gateways() {
		return VPC_Core::clean_nofree_list( (array) self::get( 'vpc_nofree_gateways' ) );
	}

	const RULES = 'vpc_ship_rules';

	/** قاعده‌های گسیل ویژه (دستهٔ کالا × شهر). */
	public static function rules() {
		static $rules = null;
		if ( null === $rules ) {
			$rules = VPC_Core::clean_rules( (array) get_option( self::RULES, array() ) );
		}
		return $rules;
	}

	/** گزینه‌های فهرست درگاه‌ها برای تنظیمات. */
	private static function gateway_options() {
		$opts = array();
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gw ) {
				$title       = method_exists( $gw, 'get_method_title' ) && $gw->get_method_title() ? $gw->get_method_title() : $id;
				$state       = ( isset( $gw->enabled ) && 'yes' === $gw->enabled ) ? '' : ' (غیرفعال)';
				$opts[ $id ] = wp_strip_all_tags( $title ) . ' — ' . $id . $state;
			}
		}
		return $opts;
	}

	const DB_VERSION = 'vpc_db_version';

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_filter( 'plugin_action_links_' . plugin_basename( VPC_FILE ), array( __CLASS__, 'links' ) );
		add_action( 'woocommerce_admin_field_vpc_rules', array( __CLASS__, 'render_rules' ) );
	}

	/**
	 * ارتقا به ۱.۵.۰: گزینه‌های نقشهٔ نشان (از جمله کلید سرویس) پاک می‌شوند، قاعده‌ها با کلید تازهٔ slot
	 * دوباره ذخیره می‌شوند، و هزینهٔ ثابت نسخهٔ ۱.۴.۰ هزینهٔ «نشانی بدون محل» می‌شود.
	 */
	public static function maybe_upgrade() {
		$from = (string) get_option( self::DB_VERSION, '' );
		if ( VPC_VERSION === $from ) {
			return;
		}
		if ( '' === $from || version_compare( $from, '1.5.0', '<' ) ) {
			if ( false === get_option( 'vpc_courier_nopin', false ) ) {
				// ۱.۴.۰: vpc_courier_cost؛ پیش از آن پیک بدون نقطه هزینهٔ پایه را می‌گرفت.
				$old = get_option( 'vpc_courier_cost', get_option( 'vpc_courier_base', false ) );
				if ( false !== $old && '' !== $old ) {
					update_option( 'vpc_courier_nopin', $old );
				}
			}
			delete_option( 'vpc_courier_cost' );
			delete_option( 'vpc_review_courier' );
			foreach ( self::OBSOLETE as $key ) {
				delete_option( $key );
			}
			$rules = get_option( self::RULES, null );
			if ( is_array( $rules ) ) {
				update_option( self::RULES, VPC_Core::clean_rules( $rules ), false );
			}
		}
		// یادداشت پیش‌فرض قدیمی برای عضو باشگاه درست نبود؛ متن دلخواه مدیر دست نمی‌خورد.
		if ( 'ارسال رایگان شامل این روش پرداخت نمی‌شود.' === get_option( 'vpc_nofree_note' ) ) {
			update_option( 'vpc_nofree_note', self::defaults()['vpc_nofree_note'] );
		}
		self::flush(); // نرخ‌های کش‌شدهٔ نشست خریداران با نسخهٔ تازه دوباره حساب شوند.
		update_option( self::DB_VERSION, VPC_VERSION );
	}

	public static function url() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	public static function menu() {
		$hook = add_submenu_page( 'woocommerce', 'تسویه‌حساب ورسکالا', 'تسویه‌حساب ورسکالا', 'manage_woocommerce', self::PAGE, array( __CLASS__, 'render' ) );
		if ( $hook ) {
			add_action( 'load-' . $hook, array( __CLASS__, 'maybe_save' ) );
			add_action( 'admin_print_styles-' . $hook, array( __CLASS__, 'admin_assets' ) );
		}
	}

	private static function load_admin_settings_class() {
		if ( ! class_exists( 'WC_Admin_Settings' ) && function_exists( 'WC' ) ) {
			include_once WC()->plugin_path() . '/includes/admin/class-wc-admin-settings.php';
		}
		return class_exists( 'WC_Admin_Settings' );
	}

	public static function admin_assets() {
		$base = plugin_dir_url( VPC_FILE ) . 'assets/';
		$dir  = plugin_dir_path( VPC_FILE ) . 'assets/';
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_style( 'vpc-font', 'https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700&display=swap', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_enqueue_style( 'vpc-admin', $base . 'css/admin.css', array( 'woocommerce_admin_styles', 'vpc-font' ), (string) filemtime( $dir . 'css/admin.css' ) );
		wp_enqueue_script( 'vpc-admin', $base . 'js/admin.js', array( 'jquery', 'wc-enhanced-select' ), (string) filemtime( $dir . 'js/admin.js' ), true );
	}

	/** برگه‌های تنظیمات: شناسه => [عنوان، dashicon]. */
	private static function tabs() {
		return array(
			'rules'    => array( 'شیوه‌های ویژه', 'dashicons-tag' ),
			'courier'  => array( 'پیک اصفهان', 'dashicons-location' ),
			'post'     => array( 'گسیل پستی', 'dashicons-email-alt' ),
			'slots'    => array( 'زمان گسیل', 'dashicons-clock' ),
			'supply'   => array( 'زمان تأمین', 'dashicons-backup' ),
			'gateways' => array( 'درگاه‌ها', 'dashicons-money-alt' ),
			'ui'       => array( 'چیدمان', 'dashicons-layout' ),
		);
	}

	public static function maybe_save() {
		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) || empty( $_POST['vpc_save'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'دسترسی ندارید.' );
		}
		check_admin_referer( 'vpc_settings_save', 'vpc_nonce' );

		if ( ! self::load_admin_settings_class() ) {
			wp_die( 'کلاس تنظیمات ووکامرس در دسترس نیست.' );
		}
		WC_Admin_Settings::save_fields( self::fields( array(), self::SECTION ) );
		$raw = isset( $_POST['vpc_rules'] ) ? wp_unslash( (array) $_POST['vpc_rules'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- پاک‌سازی در clean_rules.
		update_option( self::RULES, VPC_Core::clean_rules( $raw ), false );
		self::flush();

		$tab = isset( $_POST['vpc_tab'] ) ? sanitize_key( wp_unslash( $_POST['vpc_tab'] ) ) : '';
		$url = add_query_arg( 'vpc_saved', '1', self::url() );
		wp_safe_redirect( isset( self::tabs()[ $tab ] ) ? $url . '#' . $tab : $url );
		exit;
	}

	public static function render() {
		if ( ! self::load_admin_settings_class() ) {
			echo '<div class="wrap"><p>کلاس تنظیمات ووکامرس در دسترس نیست.</p></div>';
			return;
		}
		$tabs = self::tabs();

		// فهرست یکسان با ذخیره؛ هر «title» با کلید vpc_tab برگهٔ تازه‌ای آغاز می‌کند.
		$groups  = array();
		$current = 'rules';
		foreach ( self::fields( array(), self::SECTION ) as $f ) {
			if ( 'title' === $f['type'] && isset( $f['vpc_tab'] ) ) {
				$current = $f['vpc_tab'];
			}
			$groups[ $current ][] = $f;
		}
		$n_rules = count( array_filter( self::rules(), static function ( $r ) {
			return $r['enabled'];
		} ) );
		?>
		<div class="wrap woocommerce vpc-admin">
			<header class="vpc-hero">
				<div class="vpc-hero__icon"><span class="dashicons dashicons-cart"></span></div>
				<div class="vpc-hero__text">
					<h1>تسویه‌حساب ورسکالا <span class="vpc-ver">نسخهٔ <?php echo esc_html( VPC_Core::fa_digits( VPC_VERSION ) ); ?></span></h1>
					<p>هزینهٔ حمل، پیک اصفهان، شیوه‌های گسیل ویژه و چیدمان برگهٔ تسویه‌حساب.</p>
					<p>برگهٔ «شیوه گسیل»: <code dir="ltr">[vereskala_shipping]</code> همهٔ نرخ‌ها را از همین تنظیمات نشان می‌دهد؛ با ذخیره، کش آن برگه پاک می‌شود.</p>
				</div>
				<div class="vpc-hero__stats">
					<span><b><?php echo esc_html( VPC_Core::fa_digits( $n_rules ) ); ?></b> قاعدهٔ فعال</span>
					<span><b><?php echo esc_html( VPC_Core::fa_digits( (string) self::cfg()['courier_max_km'] ) ); ?></b> کیلومتر برد پیک</span>
				</div>
			</header>
			<hr class="wp-header-end">
			<?php if ( isset( $_GET['vpc_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success is-dismissible vpc-notice"><p>تنظیمات ذخیره شد و نرخ‌های حمل کش‌شده تازه شدند.</p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( self::url() ); ?>" class="vpc-form">
				<?php wp_nonce_field( 'vpc_settings_save', 'vpc_nonce' ); ?>
				<input type="hidden" name="vpc_tab" id="vpc_tab" value="rules">

				<nav class="vpc-tabs" role="tablist">
					<?php foreach ( $tabs as $id => $t ) : ?>
						<a href="#<?php echo esc_attr( $id ); ?>" class="vpc-tab" role="tab" data-tab="<?php echo esc_attr( $id ); ?>" aria-controls="vpc-panel-<?php echo esc_attr( $id ); ?>">
							<span class="dashicons <?php echo esc_attr( $t[1] ); ?>"></span><?php echo esc_html( $t[0] ); ?>
							<?php if ( 'rules' === $id && $n_rules ) : ?><em class="vpc-count"><?php echo esc_html( VPC_Core::fa_digits( $n_rules ) ); ?></em><?php endif; ?>
						</a>
					<?php endforeach; ?>
				</nav>

				<?php foreach ( $tabs as $id => $t ) : ?>
					<section class="vpc-panel" id="vpc-panel-<?php echo esc_attr( $id ); ?>" role="tabpanel" data-panel="<?php echo esc_attr( $id ); ?>">
						<?php
						if ( ! empty( $groups[ $id ] ) ) {
							WC_Admin_Settings::output_fields( $groups[ $id ] );
						}
						?>
					</section>
				<?php endforeach; ?>

				<div class="vpc-savebar">
					<span class="vpc-dirty" hidden>تغییرات ذخیره نشده دارید.</span>
					<button type="submit" name="vpc_save" value="1" class="button button-primary button-hero">ذخیرهٔ تغییرات</button>
				</div>
			</form>
		</div>
		<?php
	}

	/** دسته‌های محصول به‌صورت درختی برای فهرست انتخاب. */
	private static function cat_options() {
		$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		$kids = array();
		foreach ( $terms as $t ) {
			$kids[ (int) $t->parent ][] = $t;
		}
		$out  = array();
		$walk = static function ( $parent, $depth ) use ( &$walk, &$out, $kids ) {
			if ( empty( $kids[ $parent ] ) ) {
				return;
			}
			foreach ( $kids[ $parent ] as $t ) {
				$out[ (int) $t->term_id ] = str_repeat( '— ', $depth ) . $t->name;
				$walk( (int) $t->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );
		return $out;
	}

	/** یک کارت قاعده؛ $i = '__i__' برای الگوی «افزودن». */
	private static function rule_card( $i, $r, $cats ) {
		$n    = 'vpc_rules[' . $i . ']';
		$id   = 'vpc-r-' . $i;
		$free = (float) $r['cost'] <= 0;
		ob_start();
		?>
		<div class="vpc-rule<?php echo $r['enabled'] ? '' : ' is-off'; ?><?php echo $free ? ' is-free' : ''; ?>">
			<input type="hidden" name="<?php echo esc_attr( $n ); ?>[id]" value="<?php echo esc_attr( $r['id'] ); ?>">
			<div class="vpc-rule__head">
				<label class="vpc-switch" title="فعال / غیرفعال">
					<input type="hidden" name="<?php echo esc_attr( $n ); ?>[enabled]" value="0">
					<input type="checkbox" class="vpc-rule-on" name="<?php echo esc_attr( $n ); ?>[enabled]" value="1" <?php checked( $r['enabled'] ); ?>>
					<span aria-hidden="true"></span>
				</label>
				<input type="text" class="vpc-rule__title" name="<?php echo esc_attr( $n ); ?>[label]" value="<?php echo esc_attr( $r['label'] ); ?>" placeholder="عنوانی که خریدار می‌بیند، مثلاً: گسیل رایگان خوراکی (ویژه اصفهان)" aria-label="عنوان شیوهٔ گسیل">
				<span class="vpc-badge vpc-badge--free">رایگان · تنها گزینه</span>
				<button type="button" class="vpc-icon-btn vpc-rule-del" title="حذف قاعده" aria-label="حذف قاعده"><span class="dashicons dashicons-trash"></span></button>
			</div>
			<div class="vpc-rule__grid">
				<div class="vpc-f vpc-f--wide">
					<label for="<?php echo esc_attr( $id ); ?>-cats">دسته‌های کالا <small>زیردسته‌ها هم حساب می‌شوند</small></label>
					<select multiple id="<?php echo esc_attr( $id ); ?>-cats" name="<?php echo esc_attr( $n ); ?>[cats][]" class="vpc-cats" data-placeholder="یک یا چند دسته را برگزینید…">
						<?php foreach ( $cats as $cid => $name ) : ?>
							<option value="<?php echo esc_attr( $cid ); ?>" <?php selected( in_array( (int) $cid, $r['cats'], true ) ); ?>><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="vpc-f">
					<label for="<?php echo esc_attr( $id ); ?>-cities">شهرها <small>با ویرگول؛ خالی = همه</small></label>
					<input type="text" id="<?php echo esc_attr( $id ); ?>-cities" name="<?php echo esc_attr( $n ); ?>[cities]" value="<?php echo esc_attr( implode( '، ', $r['cities'] ) ); ?>" placeholder="همهٔ شهرها">
				</div>
				<div class="vpc-f">
					<label for="<?php echo esc_attr( $id ); ?>-cost">هزینه <small>۰ = رایگان</small></label>
					<div class="vpc-affix">
						<input type="text" class="vpc-rule-cost" id="<?php echo esc_attr( $id ); ?>-cost" name="<?php echo esc_attr( $n ); ?>[cost]" value="<?php echo esc_attr( (string) (float) $r['cost'] ); ?>" inputmode="numeric" dir="ltr">
						<span>تومان</span>
					</div>
				</div>
				<div class="vpc-f">
					<span class="vpc-f__label">شرط سبد</span>
					<div class="vpc-seg">
						<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[match]" value="all" <?php checked( $r['match'], 'all' ); ?>><span>همهٔ کالاها</span></label>
						<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[match]" value="any" <?php checked( $r['match'], 'any' ); ?>><span>دست‌کم یکی</span></label>
					</div>
				</div>
				<div class="vpc-f vpc-f--mode">
					<span class="vpc-f__label">نمایش به خریدار</span>
					<div class="vpc-seg">
						<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[mode]" value="add" <?php checked( $r['mode'], 'add' ); ?>><span>کنار روش‌های دیگر</span></label>
						<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[mode]" value="only" <?php checked( $r['mode'], 'only' ); ?>><span>فقط همین روش</span></label>
					</div>
					<small class="vpc-free-hint">گسیل رایگان همیشه تنها گزینه است.</small>
				</div>
				<div class="vpc-f">
					<span class="vpc-f__label">زمان گسیل <small>فقط اصفهان</small></span>
					<label class="vpc-switch vpc-switch--inline">
						<input type="hidden" name="<?php echo esc_attr( $n ); ?>[slot]" value="0">
						<input type="checkbox" name="<?php echo esc_attr( $n ); ?>[slot]" value="1" <?php checked( $r['slot'] ); ?>>
						<span aria-hidden="true"></span><em>خریدار زمان تحویل را برمی‌گزیند</em>
					</label>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/** کارت‌های قاعده (نوع فیلد سفارشی woocommerce_admin_field_vpc_rules). */
	public static function render_rules() {
		$cats  = self::cat_options();
		$blank = array( 'id' => '', 'enabled' => true, 'label' => '', 'cats' => array(), 'cities' => array( VPC_Core::ISFAHAN ), 'cost' => 0, 'match' => 'all', 'mode' => 'add', 'slot' => true );
		$rules = self::rules();
		?>
		<tr class="vpc-rules-row"><td colspan="2">
			<div class="vpc-rules" data-next="<?php echo (int) count( $rules ); ?>">
				<?php
				foreach ( $rules as $i => $r ) {
					echo self::rule_card( $i, $r, $cats ); // phpcs:ignore WordPress.Security.EscapeOutput -- درون rule_card گریز شده است.
				}
				?>
			</div>
			<div class="vpc-empty"<?php echo $rules ? ' hidden' : ''; ?>>
				<span class="dashicons dashicons-tag"></span>
				<p><strong>هنوز قاعده‌ای ندارید.</strong><br>مثلاً برای «خوراکی» در «اصفهان» گسیل رایگان بگذارید.</p>
			</div>
			<div class="vpc-rules-actions">
				<button type="button" class="button button-primary vpc-rule-add"><span class="dashicons dashicons-plus-alt2"></span> افزودن قاعده</button>
				<button type="button" class="button vpc-rule-add" data-preset="food"><span class="dashicons dashicons-carrot"></span> نمونه: خوراکی اصفهان، رایگان</button>
			</div>
			<script type="text/html" id="tmpl-vpc-rule"><?php echo self::rule_card( '__i__', $blank, $cats ); // phpcs:ignore WordPress.Security.EscapeOutput ?></script>
		</td></tr>
		<?php
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">تنظیمات</a>' );
		return $links;
	}

	/** پس از ذخیره، نرخ‌های حمل کش‌شده باطل شوند. */
	public static function flush() {
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
	}

	public static function fields( $settings, $section ) {
		if ( self::SECTION !== $section ) {
			return $settings;
		}
		$d   = self::defaults();
		$num = static function ( $id, $title, $desc, $step = '1' ) use ( $d ) {
			return array(
				'id'                => $id,
				'title'             => $title,
				'desc'              => $desc,
				'type'              => 'text',
				'default'           => $d[ $id ],
				'custom_attributes' => array( 'inputmode' => 'decimal', 'dir' => 'ltr' ),
			);
		};

		return array(
			array( 'type' => 'title', 'vpc_tab' => 'courier', 'id' => 'vpc_courier', 'title' => 'پیک درون‌شهری اصفهان', 'desc' => 'محل تحویل از نشانی ذخیره‌شدهٔ خریدار در ورسکونتو (نشانی‌های من، روی نقشه) خوانده می‌شود؛ برگهٔ تسویه‌حساب نقشه ندارد. هزینه = پایه + (کیلومتر جاده‌ای، رو به بالا × نرخ هر کیلومتر)، گرد به بالا. کیلومتر جاده‌ای = فاصلهٔ خط مستقیم انبار تا محل نشانی × ضریب جاده. مبلغ‌ها به تومان.' ),
			$num( 'vpc_store_lat', 'عرض جغرافیایی انبار', '' ),
			$num( 'vpc_store_lng', 'طول جغرافیایی انبار', '' ),
			$num( 'vpc_courier_base', 'هزینهٔ پایهٔ پیک', '' ),
			$num( 'vpc_courier_per_km', 'هزینهٔ هر کیلومتر', '' ),
			$num( 'vpc_courier_max_km', 'بیشترین فاصلهٔ پیک (کیلومتر)', 'بیرون از این فاصله، گسیل پستی (نرخ وزنی) پیشنهاد می‌شود.' ),
			$num( 'vpc_road_factor', 'ضریب جاده', 'معمولاً ۱٫۲ تا ۱٫۴.' ),
			$num( 'vpc_courier_round', 'گرد کردن هزینهٔ پیک به', '' ),
			$num( 'vpc_courier_nopin', 'هزینهٔ پیک برای نشانی بدون محل', 'وقتی نشانی محل روی نقشه ندارد (مهمان، نشانی تایپ‌شده یا نشانی قدیمی) این مبلغ ثابت گرفته می‌شود.' ),
			array( 'type' => 'sectionend', 'id' => 'vpc_courier' ),

			array( 'type' => 'title', 'vpc_tab' => 'post', 'id' => 'vpc_post', 'title' => 'گسیل پستی (سایر شهرها)', 'desc' => 'هر خط: بیشترین وزن پله (گرم)=هزینه. بالاتر از آخرین پله: هزینهٔ آخرین پله + هزینهٔ هر گام اضافه.' ),
			array( 'id' => 'vpc_post_tiers', 'title' => 'پله‌های وزنی', 'type' => 'textarea', 'default' => $d['vpc_post_tiers'], 'css' => 'direction:ltr;min-height:140px;width:260px' ),
			$num( 'vpc_post_extra_step_g', 'گام اضافه (گرم)', '' ),
			$num( 'vpc_post_extra_cost', 'هزینهٔ هر گام اضافه', '' ),
			$num( 'vpc_max_weight_g', 'سقف وزن سبد (گرم)', 'بیش از این، سپارش پذیرفته نمی‌شود.' ),
			array( 'type' => 'sectionend', 'id' => 'vpc_post' ),

			array( 'type' => 'title', 'vpc_tab' => 'rules', 'id' => 'vpc_rules_s', 'title' => 'شیوه‌های گسیل ویژه', 'desc' => 'برای کالاهای یک یا چند دسته در شهرهای مشخص، شیوهٔ گسیل جدا با هزینهٔ دلخواه. گسیل رایگان (هزینهٔ ۰) تنها گزینهٔ خریدار می‌شود؛ مگر با «درگاه‌های بدون ارسال رایگان» که آنگاه روش‌های عادی نمایش داده می‌شوند. «همهٔ کالاها» یعنی همهٔ کالاهای سبد باید از این دسته‌ها باشند تا با افزودن یک کالای ارزان، کل سبد رایگان نشود. سقف وزن سبد همچنان برقرار است.' ),
			array( 'id' => self::RULES, 'type' => 'vpc_rules', 'is_option' => false ),
			array( 'type' => 'sectionend', 'id' => 'vpc_rules_s' ),

			array( 'type' => 'title', 'vpc_tab' => 'slots', 'id' => 'vpc_slots_s', 'title' => 'زمان گسیل (فقط پیک اصفهان)' ),
			$num( 'vpc_slot_days', 'تعداد روزهای کاری قابل انتخاب', '' ),
			array( 'id' => 'vpc_slots', 'title' => 'بازه‌های هر روز', 'type' => 'textarea', 'default' => $d['vpc_slots'], 'desc' => 'هر خط: ساعت شروع-ساعت پایان، مثلاً 10-14', 'css' => 'direction:ltr;width:160px;min-height:80px' ),
			array(
				'id'      => 'vpc_closed_days',
				'title'   => 'روزهای تعطیل',
				'type'    => 'multiselect',
				'class'   => 'wc-enhanced-select',
				'default' => $d['vpc_closed_days'],
				'options' => array( '6' => 'شنبه', '0' => 'یکشنبه', '1' => 'دوشنبه', '2' => 'سه‌شنبه', '3' => 'چهارشنبه', '4' => 'پنجشنبه', '5' => 'جمعه' ),
			),
			$num( 'vpc_slot_lead_min', 'کمینهٔ فاصله تا شروع بازه (دقیقه)', 'بازه‌ای که کمتر از این تا شروعش مانده، بسته می‌شود.' ),
			array( 'type' => 'sectionend', 'id' => 'vpc_slots_s' ),

			array( 'type' => 'title', 'vpc_tab' => 'supply', 'id' => 'vpc_supply_s', 'title' => 'کالاهای دیرتر در چرخهٔ گسیل', 'desc' => 'بازهٔ تأمین هر کالا در «ویرایش محصول ← حمل و نقل» یا گروهی در «محصولات ← ویرایش دسته‌جمعی ← زمان تأمین» تعیین می‌شود (روز تقویمی، از روز سپارش). در برگهٔ محصول، سبد، تسویه‌حساب و سپارش نمایش داده می‌شود و بازه‌های پیک اصفهان پس از بیشترین زمان تأمین سبد آغاز می‌شوند. {days} در متن‌ها جای بازه می‌نشیند؛ متن خالی = بدون نمایش.' ),
			array( 'id' => 'vpc_supply_product_text', 'title' => 'متن برگهٔ محصول', 'type' => 'textarea', 'default' => $d['vpc_supply_product_text'], 'css' => 'width:100%;min-height:60px' ),
			array( 'id' => 'vpc_supply_cart_text', 'title' => 'متن تسویه‌حساب', 'type' => 'textarea', 'default' => $d['vpc_supply_cart_text'], 'css' => 'width:100%;min-height:60px' ),
			array( 'type' => 'sectionend', 'id' => 'vpc_supply_s' ),

			array( 'type' => 'title', 'vpc_tab' => 'gateways', 'id' => 'vpc_nofree', 'title' => 'درگاه‌های بدون ارسال رایگان', 'desc' => 'اگر خریدار یکی از این درگاه‌ها را برگزیند، ارسال رایگان (حمل رایگان ووکامرس، پیک رایگان، قاعده‌های رایگان و روش‌های بی‌هزینهٔ دیگر) برایش اعمال نمی‌شود و هزینهٔ عادی ارسال نمایش داده می‌شود. فقط «خانه اصفهان»، ارسال رایگان اعضای باشگاه ورسکونتو و دریافت از فروشگاه رایگان می‌مانند. ترب‌پی هم قابل انتخاب است؛ پیش از افزودن آن بند ۱.۲ قرارداد ترب‌پی (هزینهٔ ارسال یکسان با درگاه نقدی) را بررسی کنید.' ),
			array(
				'id'      => 'vpc_nofree_gateways',
				'title'   => 'درگاه‌ها',
				'type'    => 'multiselect',
				'class'   => 'wc-enhanced-select',
				'default' => array(),
				'options' => self::gateway_options(),
			),
			array( 'id' => 'vpc_nofree_note', 'title' => 'یادداشت زیر درگاه', 'type' => 'text', 'default' => $d['vpc_nofree_note'], 'css' => 'width:100%', 'desc' => 'زیر توضیح این درگاه‌ها در برگهٔ تسویه‌حساب نشان داده می‌شود تا خریدار پیش از پرداخت بداند. خالی = بدون یادداشت.' ),
			array( 'type' => 'sectionend', 'id' => 'vpc_nofree' ),

			array( 'type' => 'title', 'vpc_tab' => 'ui', 'id' => 'vpc_ui', 'title' => 'چیدمان برگه' ),
			array( 'id' => 'vpc_compact_layout', 'title' => 'چیدمان فشرده', 'desc' => 'فیلدهای کوتاه کنار هم (دو ستونه، حتی در تلفن همراه)', 'type' => 'checkbox', 'default' => 'yes' ),
			array( 'id' => 'vpc_hide_country', 'title' => 'پنهان کردن کشور', 'desc' => 'کشور ایران ثابت و پنهان می‌شود', 'type' => 'checkbox', 'default' => 'yes' ),
			array( 'type' => 'sectionend', 'id' => 'vpc_ui' ),
		);
	}
}
