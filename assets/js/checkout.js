/* تسویه‌حساب ورسکالا — زمان گسیل پیک اصفهان و بازمحاسبهٔ حمل با تغییر درگاه. */
(function ($) {
	'use strict';
	if (typeof VPC === 'undefined') { return; }

	var $box;

	function norm(t) {
		return String(t || '')
			.replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/[ۀة]/g, 'ه')
			.replace(/[‌‎‏]/g, ' ').replace(/\s+/g, ' ').trim().toLowerCase();
	}

	function city() {
		var ship = $('#ship-to-different-address-checkbox').is(':checked');
		return norm($(ship ? '#shipping_city' : '#billing_city').val());
	}

	function chosenMethod() {
		var $m = $('input[name^="shipping_method"]');
		if (!$m.length) { return ''; }
		var $c = $m.filter(':checked');
		if (!$c.length) { $c = $m.filter('[type="hidden"]'); }
		return String($c.first().val() || '');
	}

	/*
	 * نرخ‌های پیک (عادی و قاعده‌های دارای زمان گسیل) را سرور فقط برای اصفهان می‌سازد؛ پس خودِ
	 * روش انتخاب‌شده تعیین‌کننده است، نه متن فیلد شهر. پیش از نخستین بارگیری روش‌ها، شهر ملاک است.
	 */
	function courierChosen() {
		var m = chosenMethod();
		return m === '' ? city() === 'اصفهان' : m.indexOf(VPC.courierId) === 0;
	}

	function toggle() {
		$box.prop('hidden', !courierChosen());
	}

	/* درگاه‌های بدون ارسال رایگان: با تغییر درگاه، هزینهٔ ارسال دوباره حساب شود. */
	function watchGateway() {
		if (!VPC.nofree || !VPC.nofree.length) { return; }
		function current() { return $('input[name="payment_method"]:checked').val(); }
		function blocked(gw) { return VPC.nofree.indexOf(gw) !== -1; }

		var lastGw = current();
		$(document.body).on('change', 'input[name="payment_method"]', function () {
			var gw = $(this).val();
			/* فقط وقتی وضعیت ارسال رایگان عوض می‌شود؛ جابه‌جایی میان دو درگاه هم‌وضعیت درخواست اضافه نمی‌سازد. */
			var changed = blocked(gw) !== blocked(lastGw);
			lastGw = gw;
			if (changed) { $(document.body).trigger('update_checkout'); }
		});
	}

	$(function () {
		watchGateway(); // به بلوک زمان گسیل وابسته نیست.

		$box = $('#vpc-isf');
		if (!$box.length) { return; }

		/* خطای «زمان گسیل را برگزینید» → پرش به بلوک زمان. */
		$(document.body).on('checkout_error', function () {
			if (!$box.prop('hidden') && !$box.find('input[name="vpc_slot"]:checked').length) {
				$box.addClass('is-error');
				$('html, body').animate({ scrollTop: $box.offset().top - 100 }, 300);
			}
		});
		$box.on('change', 'input[name="vpc_slot"]', function () { $box.removeClass('is-error'); });

		$(document.body).on('updated_checkout', toggle);
		$(document.body).on('change', '#billing_city, #shipping_city, #ship-to-different-address-checkbox, input[name^="shipping_method"]', toggle);
		$(document.body).on('input', '#billing_city, #shipping_city', toggle);
		toggle();
	});
})(jQuery);
