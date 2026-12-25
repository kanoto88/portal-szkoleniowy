(function () {
	'use strict';
	var panel = document.getElementById('psz-mega');
	var li = document.querySelector('.psz-nav__mega');
	if (!panel || !li) { return; }
	var link = li.querySelector('a');
	var header = panel.closest('header') || document.body;
	var desktop = window.matchMedia('(min-width: 721px)');
	var btn = document.createElement('button');
	var closeTimer = null;
	var openedBy = '';      // 'hover' – otwarte najechaniem, 'click' – przypięte kliknięciem lub stuknięciem
	var lastPointer = '';   // typ ostatniego wskaźnika: mouse (też gładzik), touch, pen

	btn.type = 'button';
	btn.className = 'psz-mega-toggle';
	btn.setAttribute('aria-expanded', 'false');
	btn.setAttribute('aria-controls', 'psz-mega');
	btn.setAttribute('aria-label', 'Pokaż menu szkoleń');
	btn.innerHTML = '<svg width="12" height="12" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true" focusable="false"><path d="M2 4l4 4 4-4"/></svg>';
	link.parentNode.insertBefore(btn, link.nextSibling);

	function setOpen(open, by) {
		clearTimeout(closeTimer);
		openedBy = open ? (by || 'click') : '';
		panel.hidden = !open;
		btn.setAttribute('aria-expanded', open ? 'true' : 'false');
		li.classList.toggle('is-mega-open', open);
	}
	function scheduleClose() {
		clearTimeout(closeTimer);
		closeTimer = setTimeout(function () { setOpen(false); }, 160);
	}

	document.addEventListener('pointerdown', function (e) { lastPointer = e.pointerType || ''; }, true);
	/* Klawiatura (Enter na linku) zawsze przechodzi do katalogu – kasujemy zapamiętany dotyk. */
	document.addEventListener('keydown', function () { lastPointer = ''; }, true);

	/* Kliknięcie strzałki: gdy menu otworzyło się samo po najechaniu (mysz, gładzik), kliknięcie je przypina zamiast zamykać. */
	btn.addEventListener('click', function () {
		if (panel.hidden) { setOpen(true, 'click'); } else if ('hover' === openedBy) { setOpen(true, 'click'); } else { setOpen(false); }
	});
	/* Na ekranie dotykowym (tablet) pierwsze stuknięcie w „szkolenia” rozwija menu; link do katalogu jest w samym menu. */
	link.addEventListener('click', function (e) {
		if (desktop.matches && panel.hidden && e.detail > 0 && ('touch' === lastPointer || 'pen' === lastPointer)) {
			e.preventDefault();
			setOpen(true, 'click');
		}
	});
	/* Najechanie otwiera menu tylko prawdziwym wskaźnikiem (mysz, gładzik) – nie przy emulacji po stuknięciu palcem. */
	li.addEventListener('pointerenter', function (e) { if (desktop.matches && 'mouse' === e.pointerType && panel.hidden) { setOpen(true, 'hover'); } });
	header.addEventListener('pointerleave', function (e) { if (!panel.hidden && 'hover' === openedBy && 'mouse' === e.pointerType) { scheduleClose(); } });
	header.addEventListener('pointerenter', function () { clearTimeout(closeTimer); });
	header.addEventListener('focusout', function (e) {
		if (!panel.hidden && e.relatedTarget && !header.contains(e.relatedTarget)) { setOpen(false); }
	});
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && !panel.hidden) { setOpen(false); btn.focus(); }
	});
	document.addEventListener('click', function (e) {
		if (!panel.hidden && !header.contains(e.target)) { setOpen(false); }
	});
	if (desktop.addEventListener) {
		desktop.addEventListener('change', function () { setOpen(false); });
	}
})();
