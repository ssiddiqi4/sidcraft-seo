(function () {
	'use strict';
	var c = window.sidcraftVS;
	if (!c || !c.url || !window.fetch) { return; }
	// wp_localize_script sends every value as a string, so compare with '1' (a '0' string is truthy in JavaScript).
	var respectDnt = String(c.dnt) === '1', isNotFound = String(c.nf) === '1';
	if (respectDnt && (navigator.doNotTrack === '1' || window.doNotTrack === '1' || navigator.globalPrivacyControl)) { return; }

	var IDLE = 30000;            // after 30 seconds without a scroll, key, tap or mouse move the clock stops
	var id = 0, key = '', active = 0, depth = 0, clicked = 0, sentActive = -1, sentDepth = -1, sentClick = 0;
	var lastTick = Date.now(), lastTouch = lastTick;

	function post(path, data, keep) {
		return fetch(c.url + path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data), keepalive: !!keep, credentials: 'omit' });
	}

	/** Active reading time: seconds when the tab is visible and the person did something in the last 30 seconds. */
	function tick() {
		var n = Date.now(), from = lastTick;
		lastTick = n;
		if (document.visibilityState !== 'visible') { return; }
		// Only the part of the gap before the idle limit counts.
		var upto = Math.min(n, lastTouch + IDLE);
		if (upto > from) { active += upto - from; }
	}
	function touch() { tick(); lastTouch = Date.now(); }

	/** How far down the article the person got (0 to 100): the bottom of the screen against the end of the article. */
	function measure() {
		var el = document.querySelector('article, .entry-content, .post-content, main') || document.body;
		var r = el.getBoundingClientRect(), h = r.height || 1;
		var seen = Math.min(window.innerHeight - r.top, h);
		var pct = Math.max(0, Math.min(100, Math.round(100 * seen / h)));
		if (h <= window.innerHeight) { pct = Math.max(pct, 100); }
		if (pct > depth) { depth = pct; }
	}

	function report(keep) {
		tick(); measure();
		var s = Math.round(active / 1000);
		if (!id || (s === sentActive && depth === sentDepth && clicked === sentClick)) { return; }
		sentActive = s; sentDepth = depth; sentClick = clicked;
		post('/time', { id: id, k: key, s: s, d: depth, c: clicked, v: 2 }, keep).catch(function () {});
	}

	['scroll', 'mousemove', 'keydown', 'touchstart', 'wheel'].forEach(function (ev) { window.addEventListener(ev, touch, { passive: true }); });
	window.addEventListener('scroll', measure, { passive: true });
	document.addEventListener('click', function (e) {
		touch();
		var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
		if (!a || a.getAttribute('href').charAt(0) === '#') { return; }
		if (a.host && a.host !== location.host) { return; }          // a click to another website is not a click-through
		if (a.pathname !== location.pathname) { clicked = 1; }       // a link to another page of this site
	}, true);
	document.addEventListener('visibilitychange', function () { tick(); if (document.visibilityState === 'hidden') { report(true); } else { lastTick = Date.now(); } });
	window.addEventListener('pagehide', function () { report(true); });

	// Phones often drop the leave event, so they also check in at 10, 30 and 60 seconds.
	var mobile = /Mobi|Android|iPhone|iPad/i.test(navigator.userAgent);
	if (mobile) { [10000, 30000, 60000].forEach(function (ms) { setTimeout(function () { report(false); }, ms); }); }
	setInterval(tick, 5000);

	post('/hit', { p: location.pathname, t: (document.title || '').slice(0, 150), r: document.referrer || '', q: location.search.slice(0, 300), n: isNotFound ? 1 : 0 })
		.then(function (r) { return r.json(); })
		.then(function (d) { if (d && d.ok) { id = d.id; key = d.k; lastTick = lastTouch = Date.now(); measure(); } })
		.catch(function () {});
})();
