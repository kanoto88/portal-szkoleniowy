(function () {
	'use strict';
	var INTERVAL = 4500;

	/*
	 * Hero strony głównej.
	 * Komputer (> 720 px): karuzela z aktywnym slajdem na środku i sąsiednimi wystającymi po bokach (przygaszone);
	 *   strzałki, kreski postępu, przewijanie gładzikiem w bok i przeciąganie myszą; przełącza się samo, z przyciskiem „Wstrzymaj”.
	 * Telefon (≤ 720 px): wszystkie slajdy obok siebie w pasie przewijanym palcem, bez automatycznego przełączania.
	 */
	function init(root) {
		var slides = Array.prototype.slice.call(root.querySelectorAll('.psz-hero-slide'));
		var items = Array.prototype.slice.call(root.querySelectorAll('[data-psz-slide]'));
		var pause = root.querySelector('[data-psz-pause]');
		var slidesBox = root.querySelector('.psz-hero-slider__slides');
		if (slides.length < 2) {
			return;
		}
		var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		var phone = window.matchMedia('(max-width: 720px)');
		var current = 0, timer = null, userPaused = reduce, hover = false, focus = false;
		var mode = '';   // 'peek' (komputer) albo 'rail' (telefon)
		var lastRel = slides.map(function () { return null; });

		/* Strzałki karuzeli (tylko komputer). */
		function arrow(dir, label, text) {
			var b = document.createElement('button');
			b.type = 'button';
			b.className = 'psz-hero-slider__arrow psz-hero-slider__arrow--' + dir;
			b.setAttribute('aria-label', label);
			b.innerHTML = '<span aria-hidden="true">' + text + '</span>';
			b.addEventListener('click', function () { show(current + ('prev' === dir ? -1 : 1)); sync(); });
			slidesBox.appendChild(b);
			return b;
		}
		var prevBtn = arrow('prev', 'Poprzednie szkolenie', '←');
		var nextBtn = arrow('next', 'Następne szkolenie', '→');

		function rel(i) {
			var n = slides.length, r = ((i - current) % n + n) % n;
			if (r > n / 2) { r -= n; }
			return r;
		}
		function layoutPeek() {
			var h = 0;
			slides.forEach(function (s, i) {
				var r = rel(i);
				/* Slajd, który przeskakuje z jednej strony na drugą, zmienia miejsce bez animacji. */
				var jump = null !== lastRel[i] && Math.abs(r - lastRel[i]) > 1;
				s.classList.toggle('is-jump', jump);
				s.style.setProperty('--rel', String(r));
				s.classList.toggle('is-active', 0 === r);
				s.classList.toggle('is-side', 1 === Math.abs(r));
				s.classList.toggle('is-far', Math.abs(r) > 1);
				var side = 0 !== r;
				s.setAttribute('aria-hidden', side ? 'true' : 'false');
				/* Wystające slajdy poza kolejnością Tab (klik myszą nadal przewija do nich). */
				Array.prototype.forEach.call(s.querySelectorAll('a,button'), function (a) { if (side) { a.setAttribute('tabindex', '-1'); } else { a.removeAttribute('tabindex'); } });
				lastRel[i] = r;
				h = Math.max(h, s.offsetHeight);
			});
			slidesBox.style.height = h ? h + 'px' : '';
			if (slides.some(function (s) { return s.classList.contains('is-jump'); })) {
				void slidesBox.offsetWidth;
				slides.forEach(function (s) { s.classList.remove('is-jump'); });
			}
		}
		function show(n) {
			current = (n + slides.length) % slides.length;
			if ('peek' === mode) {
				slides.forEach(function (s) { s.hidden = false; });
				layoutPeek();
			} else if ('rail' !== mode) {
				slides.forEach(function (s, i) { s.hidden = i !== current; });
			}
			items.forEach(function (a, i) {
				if (i === current) { a.setAttribute('aria-current', 'true'); } else { a.removeAttribute('aria-current'); }
			});
		}
		function running() { return 'rail' !== mode && !userPaused && !hover && !focus; }
		function sync() {
			if (timer) { clearInterval(timer); timer = null; }
			if (running()) { timer = setInterval(function () { show(current + 1); }, INTERVAL); }
			slidesBox.setAttribute('aria-live', running() ? 'off' : 'polite');
		}
		function clearPeek() {
			slidesBox.style.height = '';
			slides.forEach(function (s) {
				s.classList.remove('is-active', 'is-side', 'is-far', 'is-jump');
				s.style.removeProperty('--rel');
				s.removeAttribute('aria-hidden');
				Array.prototype.forEach.call(s.querySelectorAll('a,button'), function (a) { a.removeAttribute('tabindex'); });
			});
			lastRel = slides.map(function () { return null; });
		}
		function setMode(m) {
			if (m === mode) { return; }
			mode = m;
			root.classList.toggle('is-rail', 'rail' === m);
			root.classList.toggle('is-peek', 'peek' === m);
			prevBtn.hidden = nextBtn.hidden = 'peek' !== m;
			clearPeek();
			if ('rail' === m) {
				slides.forEach(function (s) { s.hidden = false; });
				pause.hidden = true;
				slidesBox.scrollLeft = 0;
				current = 0;
				show(0);
			} else {
				slidesBox.scrollLeft = 0;
				pause.hidden = false;
				show(current);
			}
			sync();
		}

		root.classList.add('is-ready');
		function label() {
			pause.setAttribute('aria-pressed', userPaused ? 'true' : 'false');
			pause.textContent = userPaused ? 'Wznów przewijanie' : 'Wstrzymaj przewijanie';
		}
		label();
		pause.addEventListener('click', function () { userPaused = !userPaused; label(); sync(); });
		items.forEach(function (a, i) {
			a.addEventListener('click', function (e) {
				e.preventDefault();
				if ('rail' === mode) { slidesBox.scrollTo({ left: slides[i].offsetLeft - slides[0].offsetLeft, behavior: reduce ? 'auto' : 'smooth' }); return; }
				show(i); sync();
			});
		});

		/* Telefon: kreska podąża za przewijaniem palcem. */
		slidesBox.addEventListener('scroll', function () {
			if ('rail' !== mode) { return; }
			var w = slides[0].offsetWidth + 12, n = Math.round(slidesBox.scrollLeft / w);
			n = Math.max(0, Math.min(slides.length - 1, n));
			if (n !== current) { current = n; show(n); }
		}, { passive: true });

		/* Komputer: kliknięcie w wystający slajd przewija do niego zamiast otwierać link. */
		slides.forEach(function (s, i) {
			s.addEventListener('click', function (e) {
				if ('peek' === mode && !s.classList.contains('is-active')) { e.preventDefault(); show(i); sync(); }
			}, true);
		});

		/* Komputer: gładzik (przewijanie w bok) i przeciąganie myszą. */
		var wheelAcc = 0, wheelLock = 0;
		slidesBox.addEventListener('wheel', function (e) {
			if ('peek' !== mode || Math.abs(e.deltaX) <= Math.abs(e.deltaY)) { return; }
			e.preventDefault();
			var now = Date.now();
			if (now < wheelLock) { return; }
			wheelAcc += e.deltaX;
			if (Math.abs(wheelAcc) > 40) {
				show(current + (wheelAcc > 0 ? 1 : -1)); sync();
				wheelAcc = 0; wheelLock = now + 650;
			}
		}, { passive: false });
		var dragX = null, dragged = false;
		slidesBox.addEventListener('pointerdown', function (e) {
			if ('peek' !== mode || 'mouse' !== e.pointerType || 0 !== e.button) { return; }
			dragX = e.clientX; dragged = false;
		});
		window.addEventListener('pointerup', function (e) {
			if (null === dragX) { return; }
			var dx = e.clientX - dragX; dragX = null;
			if (Math.abs(dx) > 60) { dragged = true; show(current + (dx < 0 ? 1 : -1)); sync(); }
		});
		slidesBox.addEventListener('click', function (e) { if (dragged) { e.preventDefault(); e.stopPropagation(); dragged = false; } }, true);
		slidesBox.addEventListener('dragstart', function (e) { if ('peek' === mode) { e.preventDefault(); } });
		root.addEventListener('keydown', function (e) {
			if ('peek' !== mode || e.target.closest('input,textarea')) { return; }
			if ('ArrowLeft' === e.key) { show(current - 1); sync(); } else if ('ArrowRight' === e.key) { show(current + 1); sync(); }
		});
		window.addEventListener('resize', function () { if ('peek' === mode) { layoutPeek(); } });
		window.addEventListener('load', function () { if ('peek' === mode) { layoutPeek(); } });

		root.addEventListener('mouseenter', function () { hover = true; sync(); });
		root.addEventListener('mouseleave', function () { hover = false; sync(); });
		root.addEventListener('focusin', function () { focus = true; sync(); });
		root.addEventListener('focusout', function (e) {
			if (!root.contains(e.relatedTarget)) { focus = false; sync(); }
		});

		var onMedia = function () { setMode(phone.matches ? 'rail' : 'peek'); };
		onMedia();
		if (phone.addEventListener) { phone.addEventListener('change', onMedia); } else if (phone.addListener) { phone.addListener(onMedia); }
	}

	document.addEventListener('DOMContentLoaded', function () {
		Array.prototype.forEach.call(document.querySelectorAll('[data-psz-hero]'), init);
	});
})();
