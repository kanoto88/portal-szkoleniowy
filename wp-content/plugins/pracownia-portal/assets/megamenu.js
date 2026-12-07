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

	btn.type = 'button';
	btn.className = 'psz-mega-toggle';
	btn.setAttribute('aria-expanded', 'false');
	btn.setAttribute('aria-controls', 'psz-mega');
	btn.setAttribute('aria-label', 'Pokaż menu szkoleń');
	btn.innerHTML = '<svg width="12" height="12" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true" focusable="false"><path d="M2 4l4 4 4-4"/></svg>';
	link.parentNode.insertBefore(btn, link.nextSibling);

	function setOpen(open) {
		clearTimeout(closeTimer);
		panel.hidden = !open;
		btn.setAttribute('aria-expanded', open ? 'true' : 'false');
		li.classList.toggle('is-mega-open', open);
	}
	function scheduleClose() {
		clearTimeout(closeTimer);
		closeTimer = setTimeout(function () { setOpen(false); }, 160);
	}

	btn.addEventListener('click', function () { setOpen(panel.hidden); });
	li.addEventListener('mouseenter', function () { if (desktop.matches) { setOpen(true); } });
	header.addEventListener('mouseleave', function () { if (!panel.hidden) { scheduleClose(); } });
	header.addEventListener('mouseenter', function () { clearTimeout(closeTimer); });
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
