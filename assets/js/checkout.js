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

	$(function () {
		$box = $('#vpc-isf');
		if (!$box.length) { return; }

		/* درگاه‌های بدون ارسال رایگان: با تغییر درگاه، هزینهٔ ارسال دوباره حساب شود. */
		if (VPC.nofree && VPC.nofree.length) {
			var lastGw = $('input[name="payment_method"]:checked').val();
			$(document.body).on('change', 'input[name="payment_method"]', function () {
				var gw = $(this).val();
				var affects = VPC.nofree.indexOf(gw) !== -1 || VPC.nofree.indexOf(lastGw) !== -1;
				lastGw = gw;
				if (affects) { $(document.body).trigger('update_checkout'); }
			});
		}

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
