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
		function running() { return !rail && !userPaused && !hover && !focus; }
		function sync() {
			if (timer) { clearInterval(timer); timer = null; }
			if (running()) { timer = setInterval(function () { show(current + 1); }, INTERVAL); }
			slidesBox.setAttribute('aria-live', running() ? 'off' : 'polite');
		}

		/* Telefon: wszystkie slajdy obok siebie w pasie przewijanym palcem, bez automatycznego przełączania. */
		var phone = window.matchMedia('(max-width: 720px)');
		var rail = false;
		function setRail(on) {
			rail = on;
			root.classList.toggle('is-rail', on);
			if (on) {
				slides.forEach(function (s) { s.hidden = false; });
				pause.hidden = true;
				slidesBox.setAttribute('aria-live', 'off');
				if (timer) { clearInterval(timer); timer = null; }
			} else {
				slidesBox.scrollLeft = 0;
				pause.hidden = false;
				show(current);
				sync();
			}
		}
		slidesBox.addEventListener('scroll', function () {
			if (!rail) { return; }
			var w = slides[0].offsetWidth + 12, n = Math.round(slidesBox.scrollLeft / w);
			n = Math.max(0, Math.min(slides.length - 1, n));
			if (n !== current) {
				current = n;
				items.forEach(function (a, i) { if (i === n) { a.setAttribute('aria-current', 'true'); } else { a.removeAttribute('aria-current'); } });
			}
		}, { passive: true });

		root.classList.add('is-ready');
		pause.hidden = false;
		function label() {
			pause.setAttribute('aria-pressed', userPaused ? 'true' : 'false');
			pause.textContent = userPaused ? 'Wznów przewijanie' : 'Wstrzymaj przewijanie';
		}
		label();
		pause.addEventListener('click', function () { userPaused = !userPaused; label(); sync(); });
		items.forEach(function (a, i) {
			a.addEventListener('click', function (e) {
				e.preventDefault();
				if (rail) { slidesBox.scrollTo({ left: slides[i].offsetLeft - slides[0].offsetLeft, behavior: reduce ? 'auto' : 'smooth' }); return; }
				show(i); sync();
			});
		});
		root.addEventListener('mouseenter', function () { hover = true; sync(); });
		root.addEventListener('mouseleave', function () { hover = false; sync(); });
		root.addEventListener('focusin', function () { focus = true; sync(); });
		root.addEventListener('focusout', function (e) {
			if (!root.contains(e.relatedTarget)) { focus = false; sync(); }
		});
		show(0);
		sync();
		if (phone.matches) { setRail(true); }
		var onPhone = function () { setRail(phone.matches); };
		if (phone.addEventListener) { phone.addEventListener('change', onPhone); } else if (phone.addListener) { phone.addListener(onPhone); }
	}

	document.addEventListener('DOMContentLoaded', function () {
		Array.prototype.forEach.call(document.querySelectorAll('[data-psz-hero]'), init);
	});
})();
