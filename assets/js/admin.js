/* تسویه‌حساب ورسکالا — برگهٔ تنظیمات: برگه‌ها، کارت‌های قاعده، هشدار تغییرات ذخیره‌نشده. */
(function ($) {
	'use strict';

	var KEY = 'vpc_admin_tab';

	function store(k, v) { try { if (v === undefined) { return localStorage.getItem(k); } localStorage.setItem(k, v); } catch (e) { return null; } }

	/* ---------------- برگه‌ها ---------------- */
	function activate(id, push) {
		var $tab = $('.vpc-tab[data-tab="' + id + '"]');
		if (!$tab.length) { $tab = $('.vpc-tab').first(); id = $tab.data('tab'); }
		$('.vpc-tab').removeClass('is-active').attr('aria-selected', 'false');
		$tab.addClass('is-active').attr('aria-selected', 'true');
		$('.vpc-panel').prop('hidden', true).filter('[data-panel="' + id + '"]').prop('hidden', false);
		$('#vpc_tab').val(id);
		store(KEY, id);
		if (push && history.replaceState) { history.replaceState(null, '', '#' + id); }
		/* select2 در برگهٔ پنهان پهنای صفر می‌گیرد؛ پس از نمایش دوباره اندازه بگیرد. */
		$(document.body).trigger('wc-enhanced-select-init');
	}

	/* ---------------- قاعده‌ها ---------------- */
	function fa2en(s) { return String(s || '').replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); }).replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }); }

	function initCats($ctx) {
		if (!$.fn.selectWoo) { return; }
		$ctx.find('select.vpc-cats').each(function () {
			var $s = $(this);
			if ($s.data('select2')) { return; }
			$s.selectWoo({ width: '100%', dir: 'rtl', placeholder: $s.data('placeholder'), closeOnSelect: false });
		});
	}

	function refresh($rule) {
		var cost = parseFloat(fa2en($rule.find('.vpc-rule-cost').val()).replace(/[^\d.]/g, '')) || 0;
		$rule.toggleClass('is-free', cost <= 0);
		$rule.toggleClass('is-off', !$rule.find('.vpc-rule-on').is(':checked'));
	}

	function syncEmpty() {
		$('.vpc-empty').prop('hidden', $('.vpc-rules .vpc-rule').length > 0);
	}

	var dirty = false;
	function markDirty() {
		if (dirty) { return; }
		dirty = true;
		$('.vpc-dirty').prop('hidden', false);
		$('.vpc-savebar').addClass('is-dirty');
	}

	$(function () {
		var $admin = $('.vpc-admin');
		if (!$admin.length) { return; }

		var start = (location.hash || '').replace('#', '') || store(KEY) || 'rules';
		activate(start, false);
		$admin.on('click', '.vpc-tab', function (e) { e.preventDefault(); activate($(this).data('tab'), true); });
		$admin.on('keydown', '.vpc-tab', function (e) {
			var $t = $('.vpc-tab'), i = $t.index(this);
			/* راست‌به‌چپ: ← برگهٔ بعدی، → برگهٔ قبلی */
			if (e.key === 'ArrowLeft') { $t.eq((i + 1) % $t.length).focus().click(); }
			if (e.key === 'ArrowRight') { $t.eq((i - 1 + $t.length) % $t.length).focus().click(); }
		});

		var $list = $('.vpc-rules');
		var next = parseInt($list.data('next'), 10) || 0;
		initCats($list);
		$list.find('.vpc-rule').each(function () { refresh($(this)); });

		$admin.on('click', '.vpc-rule-add', function () {
			var html = $('#tmpl-vpc-rule').html().replace(/__i__/g, String(1000 + next++));
			var $r = $(html).appendTo($list);
			if ($(this).data('preset') === 'food') {
				$r.find('.vpc-rule__title').val('گسیل رایگان خوراکی (ویژه اصفهان)');
				$r.find('.vpc-rule-cost').val('0');
				$r.find('select.vpc-cats option').each(function () {
					if (/خوراک|غذا|خوردنی/.test($(this).text())) { $(this).prop('selected', true); }
				});
			}
			initCats($r);
			refresh($r);
			syncEmpty();
			markDirty();
			$r.addClass('is-new');
			$('html, body').animate({ scrollTop: $r.offset().top - 80 }, 250);
			$r.find('.vpc-rule__title').trigger('focus');
		});

		$admin.on('click', '.vpc-rule-del', function () {
			var $r = $(this).closest('.vpc-rule');
			var name = $.trim($r.find('.vpc-rule__title').val());
			if (name && !window.confirm('قاعدهٔ «' + name + '» حذف شود؟ (پس از ذخیره)')) { return; }
			$r.remove();
			syncEmpty();
			markDirty();
		});

		$admin.on('input change', '.vpc-rule-cost, .vpc-rule-on', function () { refresh($(this).closest('.vpc-rule')); });

		/* ---------------- تغییرات ذخیره‌نشده ---------------- */
		$('.vpc-form').on('input change', ':input', markDirty).on('submit', function () {
			dirty = false;
			$('.vpc-savebar .button-primary').addClass('is-busy');
		});
		$(window).on('beforeunload', function () { if (dirty) { return true; } });
	});
})(jQuery);
