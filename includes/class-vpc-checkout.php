<?php
/**
 * رابط برگهٔ تسویه‌حساب کلاسیک: چیدمان فشرده و زمان گسیل پیک.
 *
 * @package VereskalaCheckout
 */

defined( 'ABSPATH' ) || exit;

final class VPC_Checkout {

	/** چیدمان: کلید => [ترتیب، پهنا]. wide = تمام عرض، half = نیم. */
	const LAYOUT = array(
		'first_name' => array( 10, 'half' ),
		'last_name'  => array( 20, 'half' ),
		'state'      => array( 30, 'half' ),
		'city'       => array( 40, 'half' ),
		'address_1'  => array( 50, 'wide' ),
		'address_2'  => array( 60, 'half' ),
		'postcode'   => array( 70, 'half' ),
		'phone'      => array( 80, 'half' ),
		'email'      => array( 90, 'half' ),
		'company'    => array( 95, 'wide' ),
		'country'    => array( 5, 'wide' ),
	);

	public static function init() {
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'fields' ), 1000 );
		add_filter( 'woocommerce_checkout_posted_data', array( __CLASS__, 'clean_posted' ) );
		add_action( 'woocommerce_after_checkout_billing_form', array( __CLASS__, 'render_block' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'woocommerce_gateway_description', array( __CLASS__, 'gateway_note' ), 20, 2 );
	}

	private static function on_checkout() {
		return function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url( 'order-received' ) && ! is_wc_endpoint_url( 'order-pay' );
	}

	public static function body_class( $classes ) {
		if ( self::on_checkout() && 'yes' === VPC_Settings::get( 'vpc_compact_layout' ) ) {
			$classes[] = 'vpc-compact';
		}
		return $classes;
	}

	/** یادداشت شفاف زیر درگاه‌هایی که ارسال رایگان ندارند. */
	public static function gateway_note( $description, $gateway_id ) {
		$note = trim( (string) VPC_Settings::get( 'vpc_nofree_note' ) );
		if ( '' === $note || ! in_array( (string) $gateway_id, VPC_Settings::nofree_gateways(), true ) ) {
			return $description;
		}
		return $description . '<p class="vpc-nofree-note">' . esc_html( $note ) . '</p>';
	}

	/* ------------------------------------------------------------------ */
	/* فیلدها                                                              */
	/* ------------------------------------------------------------------ */

	public static function fields( $fields ) {
		$compact = 'yes' === VPC_Settings::get( 'vpc_compact_layout' );
		$hide    = 'yes' === VPC_Settings::get( 'vpc_hide_country' );

		foreach ( array( 'billing', 'shipping' ) as $group ) {
			if ( empty( $fields[ $group ] ) ) {
				continue;
			}
			foreach ( $fields[ $group ] as $key => &$f ) {
				$short = substr( $key, strlen( $group ) + 1 );
				$f['class'] = isset( $f['class'] ) ? (array) $f['class'] : array();

				if ( $compact && isset( self::LAYOUT[ $short ] ) ) {
					$f['priority'] = self::LAYOUT[ $short ][0];
					$f['class']    = array_diff( $f['class'], array( 'form-row-first', 'form-row-last', 'form-row-wide' ) );
					$f['class'][]  = 'half' === self::LAYOUT[ $short ][1] ? 'vpc-half' : 'vpc-wide';
				}

				switch ( $short ) {
					case 'country':
						if ( $hide ) {
							$f['class'][] = 'vpc-hidden';
							$f['default'] = 'IR';
						}
						break;
					case 'city':
						$f['class'][] = 'update_totals_on_change';
						break;
					case 'address_1':
						$f['placeholder'] = 'خیابان، کوچه';
						break;
					case 'address_2':
						$f['label']       = 'پلاک و واحد';
						$f['label_class'] = array();
						$f['placeholder'] = 'پلاک ۱۲، واحد ۳';
						break;
					case 'postcode':
						$f['label']             = 'کد پستی';
						$f['custom_attributes'] = array( 'inputmode' => 'numeric', 'dir' => 'ltr', 'maxlength' => '12' );
						$f['placeholder']       = '۱۰ رقم';
						break;
					case 'phone':
						$f['label']             = 'تلفن همراه';
						$f['custom_attributes'] = array( 'inputmode' => 'tel', 'dir' => 'ltr' );
						$f['placeholder']       = '09xxxxxxxxx';
						break;
					case 'email':
						$f['custom_attributes'] = array( 'dir' => 'ltr' );
						break;
				}
			}
			unset( $f );
		}
		return $fields;
	}

	/** رقم فارسی در تلفن و کد پستی ← لاتین؛ فاصله حذف. */
	public static function clean_posted( $data ) {
		foreach ( array( 'billing_phone', 'billing_postcode', 'shipping_phone', 'shipping_postcode' ) as $k ) {
			if ( isset( $data[ $k ] ) ) {
				$data[ $k ] = preg_replace( '/[\s\-]+/', '', VPC_Core::latin_digits( $data[ $k ] ) );
			}
		}
		if ( 'yes' === VPC_Settings::get( 'vpc_hide_country' ) ) {
			foreach ( array( 'billing_country', 'shipping_country' ) as $k ) {
				if ( empty( $data[ $k ] ) ) {
					$data[ $k ] = 'IR';
				}
			}
		}
		return $data;
	}

	/* ------------------------------------------------------------------ */
	/* بلوک زمان گسیل پیک                                                   */
	/* ------------------------------------------------------------------ */

	public static function render_block() {
		$slots = VPC_Shipping::slots();
		$sel   = WC()->session ? (string) WC()->session->get( VPC_Shipping::SESSION_SLOT ) : '';
		?>
		<div id="vpc-isf" class="vpc-isf" hidden>
			<div class="vpc-isf__head">
				<strong id="vpc-slot-title">زمان تحویل با پیک <abbr class="required" title="ضروری">*</abbr></strong>
				<span>پیک ورسکالا سپارش را در بازهٔ انتخابی شما به نشانی بالا می‌رساند.</span>
			</div>
			<div class="vpc-slot">
				<?php if ( $slots ) : ?>
					<div class="vpc-slot__list" role="radiogroup" aria-labelledby="vpc-slot-title">
						<?php foreach ( $slots as $s ) : ?>
							<label class="vpc-chip">
								<input type="radio" name="vpc_slot" value="<?php echo esc_attr( $s[0] ); ?>" <?php checked( $sel, $s[0] ); ?>>
								<span><?php echo esc_html( $s[1] ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				<?php else : ?>
					<p class="vpc-note">فعلاً بازهٔ خالی برای گسیل با پیک نیست؛ دریافت از فروشگاه یا روش دیگری را برگزینید.</p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* دارایی‌ها                                                            */
	/* ------------------------------------------------------------------ */

	public static function assets() {
		if ( ! self::on_checkout() ) {
			return;
		}
		$base = plugin_dir_url( VPC_FILE ) . 'assets/';
		$dir  = plugin_dir_path( VPC_FILE ) . 'assets/';

		wp_enqueue_style( 'vpc-checkout', $base . 'css/checkout.css', array(), (string) filemtime( $dir . 'css/checkout.css' ) );
		wp_enqueue_script( 'vpc-checkout', $base . 'js/checkout.js', array( 'jquery', 'wc-checkout' ), (string) filemtime( $dir . 'js/checkout.js' ), true );

		wp_localize_script(
			'vpc-checkout',
			'VPC',
			array(
				'courierId' => VPC_Core::RATE_COURIER,
				'nofree'    => VPC_Settings::nofree_gateways(),
			)
		);
	}
}
