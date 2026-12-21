/* SG Neptun Chat – Dashboard zum Antworten */
(function () {
	'use strict';
	var A = window.sgnlChatAdmin, root = document.getElementById('sgnl-chat-admin');
	if (!A || !root) { return; }

	var filter = 'inbox', search = '', items = [], counts = {}, current = 0, conv = null, msgs = [], lastId = 0, tList = 0, tConv = 0, sending = false;
	var m = location.search.match(/[?&]c=(\d+)/);
	if (m) { current = parseInt(m[1], 10); }

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
	}
	function api(path, data, method) {
		var o = { method: method || (data ? 'POST' : 'GET'), headers: { 'X-WP-Nonce': A.nonce, 'Accept': 'application/json' }, credentials: 'same-origin' };
		if (data) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(data); }
		return fetch(A.api + path, o).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (j) {
				if (!r.ok) { throw new Error(j && (j.error || j.message) ? (j.error || j.message) : 'Fehler ' + r.status); }
				return j;
			});
		});
	}
	function ago(ts) {
		var s = Math.max(0, Date.now() / 1000 - ts);
		if (s < 60) { return 'gerade eben'; }
		if (s < 3600) { return 'vor ' + Math.floor(s / 60) + ' Min.'; }
		if (s < 86400) { return 'vor ' + Math.floor(s / 3600) + ' Std.'; }
		var d = new Date(ts * 1000);
		return ('0' + d.getDate()).slice(-2) + '.' + ('0' + (d.getMonth() + 1)).slice(-2) + '.' + String(d.getFullYear()).slice(-2);
	}
	function clock(ts) {
		var d = new Date(ts * 1000), today = new Date();
		var t = ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2);
		return d.toDateString() === today.toDateString() ? t : ('0' + d.getDate()).slice(-2) + '.' + ('0' + (d.getMonth() + 1)).slice(-2) + '. ' + t;
	}

	/* ---------- Gerüst ---------- */
	root.innerHTML =
		'<div class="sgnl-ca__side">' +
			'<div class="sgnl-ca__tabs" role="tablist"></div>' +
			'<input type="search" class="sgnl-ca__search" placeholder="Name oder E-Mail suchen …">' +
			'<ul class="sgnl-ca__list" aria-label="Gespräche"></ul>' +
		'</div>' +
		'<div class="sgnl-ca__main"><div class="sgnl-ca__empty"><span class="dashicons dashicons-format-chat"></span><p>Wähle links ein Gespräch aus.</p></div></div>';
	var tabs = root.querySelector('.sgnl-ca__tabs'), list = root.querySelector('.sgnl-ca__list'), main = root.querySelector('.sgnl-ca__main');
	root.querySelector('.sgnl-ca__search').addEventListener('input', function (e) {
		search = e.target.value.trim();
		window.clearTimeout(tList);
		tList = window.setTimeout(loadList, 300);
	});

	var TABS = [['inbox', 'Offen'], ['waiting', 'Wartet'], ['bot', 'Nur ' + A.bot], ['closed', 'Erledigt'], ['all', 'Alle']];
	function renderTabs() {
		tabs.innerHTML = TABS.map(function (t) {
			var n = t[0] === 'inbox' ? ((counts.waiting || {}).n || 0) + ((counts.open || {}).n || 0) : t[0] === 'all' ? '' : ((counts[t[0]] || {}).n || 0);
			return '<button type="button" role="tab" aria-selected="' + (filter === t[0]) + '" data-f="' + t[0] + '">' + t[1] + (n !== '' ? ' <span>' + n + '</span>' : '') + '</button>';
		}).join('');
	}
	tabs.addEventListener('click', function (e) {
		var b = e.target.closest('button');
		if (!b) { return; }
		filter = b.getAttribute('data-f');
		renderTabs();
		loadList();
	});

	/* ---------- Liste ---------- */
	function loadList() {
		window.clearTimeout(tList);
		var q = '?status=' + (filter === 'inbox' ? '' : filter) + (search ? '&q=' + encodeURIComponent(search) : '');
		api('list' + q).then(function (r) {
			items = r.items || [];
			counts = r.counts || {};
			renderTabs();
			renderList();
			var waiting = ((counts.waiting || {}).n || 0);
			document.title = document.title.replace(/^\(\d+\) /, '');
			if (waiting) { document.title = '(' + waiting + ') ' + document.title; }
		}).catch(function () {}).then(function () { tList = window.setTimeout(loadList, 15000); });
	}
	function renderList() {
		if (!items.length) {
			list.innerHTML = '<li class="sgnl-ca__none">Keine Gespräche.</li>';
			return;
		}
		list.innerHTML = items.map(function (c) {
			var who = c.name || c.email;
			var last = (c.last_sender === 'agent' ? 'Du/Team: ' : c.last_sender === 'bot' ? A.bot + ': ' : '') + c.last;
			return '<li><button type="button" data-id="' + c.id + '" class="sgnl-ca__item' + (c.id === current ? ' is-active' : '') + (c.unread || c.status === 'waiting' ? ' is-unread' : '') + '">' +
				'<span class="sgnl-ca__item-top"><strong>' + esc(who) + '</strong><time>' + ago(c.updated) + '</time></span>' +
				'<span class="sgnl-ca__item-last">' + esc(last) + '</span>' +
				'<span class="sgnl-ca__pill sgnl-ca__pill--' + c.status + '">' + esc(A.statuses[c.status] || c.status) + '</span>' +
				'</button></li>';
		}).join('');
	}
	list.addEventListener('click', function (e) {
		var b = e.target.closest('button[data-id]');
		if (!b) { return; }
		openConv(parseInt(b.getAttribute('data-id'), 10));
	});

	/* ---------- Gespräch ---------- */
	function openConv(id) {
		current = id;
		conv = null;
		msgs = [];
		lastId = 0;
		if (history.replaceState) { history.replaceState(null, '', location.pathname + '?page=sgnl-chat&c=' + id); }
		renderList();
		main.innerHTML = '<div class="sgnl-ca__empty"><p>Wird geladen …</p></div>';
		loadConv(true);
	}
	function loadConv(first) {
		window.clearTimeout(tConv);
		if (!current) { return; }
		var id = current;
		api('conv/' + id + '?after=' + lastId).then(function (r) {
			if (id !== current) { return; }
			var newMsgs = r.messages || [];
			var changed = first || !conv || conv.status !== r.conv.status || newMsgs.length;
			conv = r.conv;
			newMsgs.forEach(function (x) { msgs.push(x); if (x.id > lastId) { lastId = x.id; } });
			if (first) { renderConv(); } else if (changed) { renderHead(); renderMsgs(true); }
		}).catch(function (err) {
			if (first) { main.innerHTML = '<div class="sgnl-ca__empty"><p>' + esc(err.message) + '</p></div>'; }
		}).then(function () { if (id === current) { tConv = window.setTimeout(loadConv, 5000); } });
	}
	function renderConv() {
		main.innerHTML =
			'<div class="sgnl-ca__head"></div>' +
			'<div class="sgnl-ca__msgs" aria-live="polite"></div>' +
			'<form class="sgnl-ca__reply">' +
				'<textarea rows="4" placeholder="Antwort an ' + esc(conv.name || conv.email) + ' …"></textarea>' +
				'<div class="sgnl-ca__reply-bar">' +
					'<label><input type="checkbox" name="mail" checked> Auch per E-Mail senden <span class="sgnl-ca__muted">(' + esc(A.mail) + ')</span></label>' +
					'<label><input type="checkbox" name="close"> Danach als erledigt markieren</label>' +
					'<span class="sgnl-ca__spacer"></span>' +
					'<button type="button" class="button" data-act="note">Interne Notiz</button>' +
					'<button type="submit" class="button button-primary">Antworten</button>' +
				'</div>' +
				'<p class="sgnl-ca__hint">Strg + Enter sendet · **fett**, Listen mit „- “ und Links [Text](https://…) sind möglich.</p>' +
			'</form>';
		renderHead();
		renderMsgs(false);
		var form = main.querySelector('.sgnl-ca__reply'), ta = form.querySelector('textarea');
		form.addEventListener('submit', function (e) { e.preventDefault(); send('reply'); });
		form.querySelector('[data-act=note]').addEventListener('click', function () { send('note'); });
		ta.addEventListener('keydown', function (e) { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); send('reply'); } });
		if (conv.status === 'waiting' || conv.status === 'open') { ta.focus(); }
	}
	function renderHead() {
		var h = main.querySelector('.sgnl-ca__head');
		if (!h || !conv) { return; }
		var opts = Object.keys(A.statuses).map(function (k) {
			return '<option value="' + k + '"' + (conv.status === k ? ' selected' : '') + '>' + esc(A.statuses[k]) + '</option>';
		}).join('');
		h.innerHTML =
			'<div class="sgnl-ca__who"><strong>' + esc(conv.name || 'Ohne Namen') + '</strong>' +
				'<a href="mailto:' + esc(conv.email) + '">' + esc(conv.email) + '</a>' +
				'<span class="sgnl-ca__muted">Begonnen ' + clock(conv.created) + (conv.page ? ' auf <a href="' + esc(conv.page) + '" target="_blank" rel="noopener">' + esc(conv.page.replace(/^https?:\/\/[^/]+/, '') || '/') + '</a>' : '') + '</span></div>' +
			'<div class="sgnl-ca__actions">' +
				'<label class="screen-reader-text" for="sgnl-ca-status">Status</label><select id="sgnl-ca-status">' + opts + '</select>' +
				(conv.status !== 'closed' ? '<button type="button" class="button" data-act="close">Erledigt</button>' : '') +
				(A.canDel ? '<button type="button" class="button-link sgnl-ca__del" data-act="delete">Löschen</button>' : '') +
			'</div>';
		h.querySelector('select').addEventListener('change', function (e) { setStatus(e.target.value); });
		var c = h.querySelector('[data-act=close]');
		if (c) { c.addEventListener('click', function () { setStatus('closed'); }); }
		var d = h.querySelector('[data-act=delete]');
		if (d) {
			d.addEventListener('click', function () {
				if (!window.confirm('Gespräch mit allen Nachrichten endgültig löschen?')) { return; }
				api('conv/' + conv.id, null, 'DELETE').then(function () {
					current = 0; conv = null;
					main.innerHTML = '<div class="sgnl-ca__empty"><p>Gelöscht.</p></div>';
					loadList();
				});
			});
		}
	}
	function renderMsgs(keepScroll) {
		var box = main.querySelector('.sgnl-ca__msgs');
		if (!box) { return; }
		var atBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 60;
		box.innerHTML = msgs.map(function (x) {
			if (x.from === 'system') { return '<div class="sgnl-ca__sys">' + x.html + '</div>'; }
			var who = x.from === 'visitor' ? (conv.name || conv.email) : x.from === 'bot' ? A.bot : x.from === 'note' ? 'Interne Notiz' + (x.name ? ' · ' + x.name : '') : (x.name || 'Team');
			var src = (x.sources || []).map(function (s) { return '<a href="' + esc(s.url) + '" target="_blank" rel="noopener">' + esc(s.title) + '</a>'; }).join(' · ');
			return '<div class="sgnl-ca__msg sgnl-ca__msg--' + x.from + '">' +
				'<span class="sgnl-ca__meta">' + (x.from === 'bot' ? '<img src="' + esc(A.botImg) + '" alt="" width="18" height="18" class="sgnl-ca__nep">' : '') + esc(who) + ' · ' + clock(x.time) + (x.handoff ? ' · <em>wusste es nicht sicher</em>' : '') + '</span>' +
				'<div class="sgnl-ca__bubble">' + x.html + '</div>' +
				(src ? '<span class="sgnl-ca__src">Quellen: ' + src + '</span>' : '') +
				'</div>';
		}).join('');
		if (!keepScroll || atBottom) { box.scrollTop = box.scrollHeight; }
	}
	function send(kind) {
		if (sending || !conv) { return; }
		var form = main.querySelector('.sgnl-ca__reply'), ta = form.querySelector('textarea'), text = ta.value.trim();
		if (!text) { ta.focus(); return; }
		sending = true;
		form.classList.add('is-busy');
		var data = { text: text, after: lastId };
		if (kind === 'reply') {
			data.mail = form.querySelector('[name=mail]').checked ? 1 : 0;
			data.close = form.querySelector('[name=close]').checked ? 1 : 0;
		}
		api('conv/' + conv.id + '/' + kind, data).then(function (r) {
			ta.value = '';
			conv = r.conv;
			(r.messages || []).forEach(function (x) { msgs.push(x); if (x.id > lastId) { lastId = x.id; } });
			renderHead();
			renderMsgs(false);
			loadList();
		}).catch(function (err) { window.alert(err.message); })
			.then(function () { sending = false; form.classList.remove('is-busy'); });
	}
	function setStatus(st) {
		api('conv/' + conv.id + '/status', { status: st, after: lastId }).then(function (r) {
			conv = r.conv;
			(r.messages || []).forEach(function (x) { msgs.push(x); if (x.id > lastId) { lastId = x.id; } });
			renderHead();
			loadList();
		});
	}

	renderTabs();
	loadList();
	if (current) { openConv(current); }
})();
