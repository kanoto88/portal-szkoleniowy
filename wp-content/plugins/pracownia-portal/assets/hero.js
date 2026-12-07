(function () {
	'use strict';
	var INTERVAL = 4500;

	function init(root) {
		var slides = Array.prototype.slice.call(root.querySelectorAll('.psz-hero-slide'));
		var items = Array.prototype.slice.call(root.querySelectorAll('[data-psz-slide]'));
		var pause = root.querySelector('[data-psz-pause]');
		var slidesBox = root.querySelector('.psz-hero-slider__slides');
		if (slides.length < 2) {
			return;
		}
		var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		var current = 0, timer = null, userPaused = reduce, hover = false, focus = false;

		function show(n) {
			current = (n + slides.length) % slides.length;
			slides.forEach(function (s, i) { s.hidden = i !== current; });
			items.forEach(function (a, i) {
				if (i === current) { a.setAttribute('aria-current', 'true'); } else { a.removeAttribute('aria-current'); }
			});
		}
		function running() { return !userPaused && !hover && !focus; }
		function sync() {
			if (timer) { clearInterval(timer); timer = null; }
			if (running()) { timer = setInterval(function () { show(current + 1); }, INTERVAL); }
			slidesBox.setAttribute('aria-live', running() ? 'off' : 'polite');
		}

		root.classList.add('is-ready');
		pause.hidden = false;
		function label() {
			pause.setAttribute('aria-pressed', userPaused ? 'true' : 'false');
			pause.textContent = userPaused ? 'Wznów przewijanie' : 'Wstrzymaj przewijanie';
		}
		label();
		pause.addEventListener('click', function () { userPaused = !userPaused; label(); sync(); });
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
