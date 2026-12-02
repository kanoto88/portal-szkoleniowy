(function () {
	'use strict';
	var INTERVAL = 7000;

	function init(root) {
		var slides = Array.prototype.slice.call(root.querySelectorAll('.psz-hero-slide'));
		var items = Array.prototype.slice.call(root.querySelectorAll('[data-psz-slide]'));
		var slidesBox = root.querySelector('.psz-hero-slider__slides');
		if (slides.length < 2) {
			return;
		}
		var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		var current = 0, timer = null, hover = false, focus = false;

		function show(n) {
			current = (n + slides.length) % slides.length;
			slides.forEach(function (s, i) { s.hidden = i !== current; });
			items.forEach(function (a, i) {
				if (i === current) { a.setAttribute('aria-current', 'true'); } else { a.removeAttribute('aria-current'); }
			});
		}
		// Przewijanie zatrzymuje się po najechaniu i po fokusie; przy prefers-reduced-motion jest wyłączone.
		function running() { return !reduce && !hover && !focus; }
		function sync() {
			if (timer) { clearInterval(timer); timer = null; }
			if (running()) { timer = setInterval(function () { show(current + 1); }, INTERVAL); }
			slidesBox.setAttribute('aria-live', running() ? 'off' : 'polite');
		}

		root.classList.add('is-ready');
		items.forEach(function (a, i) {
			a.addEventListener('click', function (e) { e.preventDefault(); show(i); sync(); });
		});
		root.addEventListener('mouseenter', function () { hover = true; sync(); });
		root.addEventListener('mouseleave', function () { hover = false; sync(); });
		root.addEventListener('focusin', function () { focus = true; sync(); });
		root.addEventListener('focusout', function (e) {
			if (!root.contains(e.relatedTarget)) { focus = false; sync(); }
		});
		show(0);
		sync();
	}

	document.addEventListener('DOMContentLoaded', function () {
		Array.prototype.forEach.call(document.querySelectorAll('[data-psz-hero]'), init);
	});
})();
