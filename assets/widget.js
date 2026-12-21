/* SG Neptun Chat – Chatfenster */
(function () {
	'use strict';
	var C = window.sgnlChat;
	if (!C || !document.body) { return; }

	var BOT = C.botName || 'Neptun';
	var NEPTUN = '<svg viewBox="0 0 120 120" xmlns="http://www.w3.org/2000/svg" focusable="false" aria-hidden="true"><rect width="120" height="120" fill="#1F44B8"/> <circle cx="18" cy="30" r="3" fill="#8FC9EC" opacity=".55"/><circle cx="26" cy="18" r="2" fill="#8FC9EC" opacity=".45"/><circle cx="14" cy="46" r="1.6" fill="#8FC9EC" opacity=".5"/> <path d="M14 124 Q16 94 42 86 L72 86 Q98 94 104 124 Z" fill="#0B2A5B"/> <path d="M40 88 L74 124 L58 124 L32 94 Z" fill="#8FC9EC"/> <rect x="49" y="70" width="14" height="18" fill="#E9BFA3"/> <path d="M76 90 Q86 86 88 76" stroke="#F6D2B8" stroke-width="8" fill="none" stroke-linecap="round"/> <rect x="88" y="30" width="5.5" height="94" rx="2.5" fill="#FFD166" stroke="#E3A008" stroke-width="1"/> <path d="M90.75 6 L86.5 20 L89 20 L89 32 L92.5 32 L92.5 20 L95 20 Z" fill="#FFD166" stroke="#E3A008" stroke-width="1" stroke-linejoin="round"/> <path d="M77 12 L81.5 22 Q82 31 90.75 31 Q99.5 31 100 22 L104.5 12 L104.5 25 Q103.5 37 90.75 37 Q78 37 77 25 Z" fill="#FFD166" stroke="#E3A008" stroke-width="1" stroke-linejoin="round"/> <ellipse cx="90.75" cy="74" rx="6.5" ry="5.5" fill="#F6D2B8"/> <ellipse cx="56" cy="54" rx="19" ry="21" fill="#F6D2B8"/> <path d="M36 52 Q33 36 44 32 L68 32 Q79 36 76 52 Q74 43 68 41 L44 41 Q38 43 36 52 Z" fill="#EEF5FA"/> <circle cx="45" cy="60" r="4" fill="#F28C8C" opacity=".35"/><circle cx="67" cy="60" r="4" fill="#F28C8C" opacity=".35"/> <path d="M36 56 Q37 75 45 83 Q50 92 56 94 Q62 92 67 83 Q75 75 76 56 Q71 67 64 67 Q56 71 48 67 Q41 67 36 56 Z" fill="#FFFFFF" stroke="#C9D8E6" stroke-width="1"/> <path d="M46 73 q4 4 0 8 M56 78 q4 4 0 8 M66 73 q-4 4 0 8" stroke="#C9D8E6" stroke-width="1.4" fill="none" stroke-linecap="round"/> <path d="M52.5 67.5 q3.5 2.6 7 0" stroke="#9A4B3A" stroke-width="1.7" fill="none" stroke-linecap="round"/> <path d="M43 63 Q49.5 57 56 61.5 Q62.5 57 69 63 Q62.5 66.5 56 64 Q49.5 66.5 43 63 Z" fill="#FFFFFF" stroke="#C9D8E6" stroke-width=".9"/> <circle cx="49" cy="52" r="2.4" fill="#16213A"/><circle cx="63" cy="52" r="2.4" fill="#16213A"/> <circle cx="49.8" cy="51.2" r=".8" fill="#fff"/><circle cx="63.8" cy="51.2" r=".8" fill="#fff"/> <path d="M44 46.5 q5 -4 10 -1 M58 45.5 q5 -3 10 1" stroke="#FFFFFF" stroke-width="3.2" fill="none" stroke-linecap="round"/> <path d="M37 37 L41 22 L48 31 L56 15 L64 31 L71 22 L75 37 Z" fill="#FFD166" stroke="#E3A008" stroke-width="1.2" stroke-linejoin="round"/> <rect x="36.5" y="34" width="39" height="6" rx="2" fill="#FFC23C" stroke="#E3A008" stroke-width="1"/> <circle cx="56" cy="37" r="1.8" fill="#D7263D"/> <path d="M-4 110 q10 -7 20 0 t20 0 t20 0 t20 0 t20 0 t20 0 t20 0 V124 H-4 Z" fill="#8FC9EC" opacity=".9"/> <path d="M-14 116 q10 -6 20 0 t20 0 t20 0 t20 0 t20 0 t20 0 t20 0 V124 H-14 Z" fill="#EEF5FA" opacity=".85"/></svg>';
	function nep(cls) { return '<span class="sgnl-chat__nep ' + cls + '" aria-hidden="true">' + NEPTUN + '</span>'; }
	var KEY = 'sgnl-chat', state = load(), root, panel, body, launcher, list, form, composer, input, badge, statusBar, polling = 0, busy = false, lastId = 0, openNow = false, conv = null;

	/* ---------- Speicher ---------- */
	function load() {
		try { return JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { return {}; }
	}
	function save() {
		try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) { /* privater Modus */ }
	}

	/* ---------- Hilfen ---------- */
	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
	}
	function md(text) {
		var t = esc(text);
		t = t.replace(/\[([^\]\n]{1,200})\]\(((?:https?:\/\/|\/)[^\s)]+)\)/g, function (m, label, url) {
			return '<a href="' + url + '" target="_blank" rel="noopener">' + label + '</a>';
		});
		t = t.replace(/(^|[\s(])(https?:\/\/[^\s<)]+)/g, function (m, pre, url) {
			return pre + '<a href="' + url + '" target="_blank" rel="noopener">' + url.replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, '') + '</a>';
		});
		t = t.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
		var out = '', inList = false;
		t.split('\n').forEach(function (l) {
			var m = l.match(/^\s*(?:[-•*]|\d+\.)\s+(.*)$/);
			if (m) {
				if (!inList) { out += '<ul>'; inList = true; }
				out += '<li>' + m[1] + '</li>';
				return;
			}
			if (inList) { out += '</ul>'; inList = false; }
			out += l.trim() === '' ? '<br>' : '<p>' + l + '</p>';
		});
		if (inList) { out += '</ul>'; }
		return out.replace(/(<br>)+$/, '').replace(/^(<br>)+/, '');
	}
	function time(ts) {
		var d = new Date(ts * 1000);
		return ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2);
	}
	function api(path, data, method) {
		var opts = { method: method || (data ? 'POST' : 'GET'), headers: { 'Accept': 'application/json' }, credentials: 'omit' };
		if (data && opts.method !== 'GET') {
			opts.headers['Content-Type'] = 'application/json';
			opts.body = JSON.stringify(data);
		}
		return fetch(C.api + path, opts).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (j) {
				if (!r.ok) { var e = new Error(j && j.error ? j.error : 'Fehler ' + r.status); e.status = r.status; throw e; }
				return j;
			});
		});
	}
	var ICON = {
		chat: '<svg viewBox="0 0 24 24" width="20" height="20" focusable="false" aria-hidden="true"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3h11A2.5 2.5 0 0 1 20 5.5v8a2.5 2.5 0 0 1-2.5 2.5H10l-4.2 3.6c-.6.5-1.3.1-1.3-.6V16A2.5 2.5 0 0 1 4 13.5z" fill="currentColor"/></svg>',
		close: '<svg viewBox="0 0 24 24" width="20" height="20" focusable="false" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>',
		send: '<svg viewBox="0 0 24 24" width="20" height="20" focusable="false" aria-hidden="true"><path d="M12 19V5M5.5 11.5 12 5l6.5 6.5" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>',
		more: '<svg viewBox="0 0 24 24" width="20" height="20" focusable="false" aria-hidden="true"><circle cx="5" cy="12" r="1.8" fill="currentColor"/><circle cx="12" cy="12" r="1.8" fill="currentColor"/><circle cx="19" cy="12" r="1.8" fill="currentColor"/></svg>',
		team: '<svg viewBox="0 0 24 24" width="20" height="20" focusable="false" aria-hidden="true"><circle cx="9" cy="8" r="3.2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M3.5 19a5.5 5.5 0 0 1 11 0M16 5.2a3 3 0 0 1 0 5.6M17.5 13.6A5.5 5.5 0 0 1 20.5 19" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
		link: '<svg viewBox="0 0 24 24" width="20" height="20" focusable="false" aria-hidden="true"><path d="M14 4h6v6M10 14 20 4M20 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1h5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>'
	};

	/* ---------- Aufbau ---------- */
	function build() {
		root = document.createElement('div');
		root.className = 'sgnl-chat sgnl-chat--' + (C.position || 'right');
		root.innerHTML =
			'<button type="button" class="sgnl-chat__launcher" aria-expanded="false" aria-controls="sgnl-chat-panel" aria-label="Chat mit ' + esc(BOT) + ' öffnen">' + nep('sgnl-chat__nep--launcher') +
				'<span class="sgnl-chat__launcher-text">Frag ' + esc(BOT) + '</span><span class="sgnl-chat__badge" hidden>1</span></button>' +
			'<section class="sgnl-chat__panel" id="sgnl-chat-panel" role="dialog" aria-label="' + esc(C.title) + '" hidden>' +
				'<header class="sgnl-chat__head">' +
					nep('sgnl-chat__nep--head') +
					'<div class="sgnl-chat__head-text"><strong>' + esc(BOT) + '</strong><span class="sgnl-chat__sub"></span></div>' +
					'<button type="button" class="sgnl-chat__icon sgnl-chat__more" aria-label="Weitere Aktionen" aria-haspopup="true" aria-expanded="false">' + ICON.more + '</button>' +
					'<button type="button" class="sgnl-chat__icon sgnl-chat__close" aria-label="Chat schließen">' + ICON.close + '</button>' +
					'<div class="sgnl-chat__menu" hidden role="menu">' +
						'<button type="button" role="menuitem" data-act="new">Neuen Chat beginnen</button>' +
						'<button type="button" role="menuitem" data-act="forget">Chat löschen</button>' +
					'</div>' +
				'</header>' +
				'<div class="sgnl-chat__status" hidden></div>' +
				'<div class="sgnl-chat__body">' +
				'<div class="sgnl-chat__list" aria-live="polite"></div>' +
				'<form class="sgnl-chat__start" novalidate>' +
					'<label class="sgnl-chat__field"><span>Deine Frage</span><textarea name="question" rows="2" maxlength="2000" required placeholder="z. B. Wann ist Training für Kinder?"></textarea></label>' +
					'<div class="sgnl-chat__row">' +
						'<label class="sgnl-chat__field"><span>Name <em>(freiwillig)</em></span><input name="name" type="text" autocomplete="name" maxlength="120"></label>' +
						'<label class="sgnl-chat__field"><span>E-Mail <em>(für die Antwort)</em></span><input name="email" type="email" autocomplete="email" required maxlength="190"></label>' +
					'</div>' +
					'<label class="sgnl-chat__hp" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>' +
					'<label class="sgnl-chat__consent"><input type="checkbox" name="consent" required> <span>Einverstanden: Meine Angaben werden gespeichert und von einem KI-Assistenten (Claude, Anthropic) bzw. dem Team der SG Neptun beantwortet. ' +
						(C.privacy ? '<a href="' + esc(C.privacy) + '" target="_blank" rel="noopener">Datenschutz</a>' : '') + '</span></label>' +
					'<p class="sgnl-chat__error" role="alert" hidden></p>' +
					'<button type="submit" class="sgnl-chat__btn sgnl-chat__btn--primary">Frage senden</button>' +
				'</form>' +
				'</div>' +
				'<form class="sgnl-chat__composer" hidden>' +
					'<label class="sgnl-chat__sr" for="sgnl-chat-input">Nachricht</label>' +
					'<textarea id="sgnl-chat-input" rows="1" maxlength="2000" placeholder="Nachricht schreiben …"></textarea>' +
					'<button type="submit" class="sgnl-chat__send" aria-label="Senden">' + ICON.send + '</button>' +
				'</form>' +
				'<p class="sgnl-chat__disclaimer">' + esc(BOT) + ' ist eine KI und kann Fehler machen. Alle Angaben ohne Gewähr – im Zweifel frag das Team.</p>' +
			'</section>';
		document.body.appendChild(root);
		panel = root.querySelector('.sgnl-chat__panel');
		launcher = root.querySelector('.sgnl-chat__launcher');
		list = root.querySelector('.sgnl-chat__list');
		body = root.querySelector('.sgnl-chat__body');
		form = root.querySelector('.sgnl-chat__start');
		composer = root.querySelector('.sgnl-chat__composer');
		input = composer.querySelector('textarea');
		badge = root.querySelector('.sgnl-chat__badge');
		statusBar = root.querySelector('.sgnl-chat__status');

		launcher.addEventListener('click', function () { openNow ? close() : open(); });
		root.querySelector('.sgnl-chat__close').addEventListener('click', close);
		var more = root.querySelector('.sgnl-chat__more'), menu = root.querySelector('.sgnl-chat__menu');
		more.addEventListener('click', function () {
			var show = menu.hidden;
			menu.hidden = !show;
			more.setAttribute('aria-expanded', show ? 'true' : 'false');
		});
		menu.addEventListener('click', function (e) {
			var b = e.target.closest('button');
			if (!b) { return; }
			menu.hidden = true;
			more.setAttribute('aria-expanded', 'false');
			if (b.getAttribute('data-act') === 'new') { reset(false); }
			if (b.getAttribute('data-act') === 'forget' && window.confirm('Diesen Chat mit allen Nachrichten löschen?')) { reset(true); }
		});
		panel.addEventListener('keydown', function (e) { if (e.key === 'Escape') { close(); launcher.focus(); } });
		form.addEventListener('submit', start);
		composer.addEventListener('submit', function (e) { e.preventDefault(); send(); });
		input.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(); }
		});
		input.addEventListener('input', grow);
		list.addEventListener('click', onListClick);
		document.addEventListener('visibilitychange', schedule);
	}

	function grow() {
		input.style.height = 'auto';
		input.style.height = Math.min(input.scrollHeight, 140) + 'px';
	}

	/* ---------- Öffnen / Schließen ---------- */
	function open() {
		openNow = true;
		panel.hidden = false;
		root.classList.add('is-open');
		launcher.setAttribute('aria-expanded', 'true');
		badge.hidden = true;
		state.seen = lastId;
		save();
		render();
		window.requestAnimationFrame(function () {
			var f = state.token ? input : form.querySelector('textarea');
			if (f && window.matchMedia('(min-width: 600px)').matches) { f.focus(); }
			scrollDown();
		});
		schedule();
	}
	function close() {
		openNow = false;
		panel.hidden = true;
		root.classList.remove('is-open');
		launcher.setAttribute('aria-expanded', 'false');
		schedule();
	}

	/* ---------- Darstellung ---------- */
	var msgs = [];
	function bubble(m, isLast) {
		var cls = 'sgnl-chat__msg sgnl-chat__msg--' + m.from, h = '';
		if (m.from === 'system') {
			return '<div class="' + cls + '">' + md(m.text) + '</div>';
		}
		var who = m.from === 'visitor' ? '' : (m.from === 'agent' ? (m.name ? m.name + ' · Team SG Neptun' : 'Team SG Neptun') : BOT);
		h += '<div class="' + cls + '" data-id="' + (m.id || '') + '">' + (m.from === 'bot' ? nep('sgnl-chat__nep--msg') : '');
		if (who) { h += '<span class="sgnl-chat__who">' + (m.from === 'agent' ? ICON.team : '') + esc(who) + '</span>'; }
		h += '<div class="sgnl-chat__bubble">' + md(m.text) + '</div>';
		if (m.sources && m.sources.length) {
			h += '<div class="sgnl-chat__sources">';
			m.sources.forEach(function (s) {
				h += '<a href="' + esc(s.url) + '" target="_blank" rel="noopener">' + ICON.link + esc(s.title) + '</a>';
			});
			h += '</div>';
		}
		if (m.time) { h += '<span class="sgnl-chat__time">' + time(m.time) + '</span>'; }
		h += '</div>';
		// Übergabe anbieten (nur unter der letzten Antwort des Assistenten, solange er zuständig ist)
		if (isLast && m.from === 'bot' && conv && (conv.status === 'bot' || conv.status === 'closed') && !m.greeting) {
			if (m.handoff) {
				h += '<div class="sgnl-chat__offer"><p>Soll ich deine Frage an unser Team weitergeben? Die Antwort kommt dann per E-Mail und hier im Chat.</p>' +
					'<div><button type="button" class="sgnl-chat__btn sgnl-chat__btn--primary" data-act="handoff">Ja, ans Team geben</button>' +
					'<button type="button" class="sgnl-chat__btn" data-act="dismiss">Nein, danke</button></div></div>';
			} else {
				h += '<div class="sgnl-chat__quick"><button type="button" data-act="handoff">' + ICON.team + 'Mit dem Team schreiben</button></div>';
			}
		}
		return h;
	}
	function render() {
		var greeting = { from: 'bot', text: C.greeting + (C.ai ? '' : '\n\nSchreib uns deine Frage – unser Team antwortet dir per E-Mail und hier im Chat.'), greeting: true };
		var all = [greeting].concat(msgs);
		var h = '';
		all.forEach(function (m, i) { h += bubble(m, i === all.length - 1); });
		if (busy) { h += '<div class="sgnl-chat__msg sgnl-chat__msg--bot">' + nep('sgnl-chat__nep--msg') + '<span class="sgnl-chat__who">' + esc(BOT) + '</span><div class="sgnl-chat__bubble sgnl-chat__typing" aria-label="schreibt"><i></i><i></i><i></i></div></div>'; }
		list.innerHTML = h;
		form.hidden = !!state.token;
		panel.classList.toggle('is-intro', !state.token);
		composer.hidden = !state.token;
		var sub = root.querySelector('.sgnl-chat__sub');
		var st = conv ? conv.status : '';
		if (st === 'waiting' || st === 'open') {
			sub.textContent = 'Jetzt antwortet das Team';
			statusBar.hidden = false;
			statusBar.innerHTML = ICON.team + '<span>' + (st === 'waiting' ? 'Beim Team – ' + esc(C.replyTime) : 'Du schreibst mit dem Team. Antworten kommen auch per E-Mail.') + '</span>';
		} else {
			sub.textContent = C.ai ? 'Antwortet sofort' : 'Antwort per E-Mail und hier';
			statusBar.hidden = true;
		}
		input.disabled = busy;
		scrollDown();
	}
	function scrollDown() {
		if (!state.token) { body.scrollTop = 0; return; }
		list.scrollTop = list.scrollHeight;
	}
	function add(newMsgs) {
		(newMsgs || []).forEach(function (m) {
			if (m.id && msgs.some(function (x) { return x.id === m.id; })) { return; }
			msgs.push(m);
			if (m.id > lastId) { lastId = m.id; }
		});
		// vorläufige (noch nicht bestätigte) eigene Nachrichten entfernen, sobald die echten da sind
		msgs = msgs.filter(function (m) { return !m.pending || !newMsgs.length; });
	}
	function showError(msg) {
		var e = form.querySelector('.sgnl-chat__error');
		e.textContent = msg;
		e.hidden = !msg;
	}
	function systemNote(text) {
		msgs.push({ from: 'system', text: text });
		render();
	}

	/* ---------- Aktionen ---------- */
	function start(e) {
		e.preventDefault();
		var q = form.elements.question.value.trim(), email = form.elements.email.value.trim();
		if (!q) { showError('Bitte schreib deine Frage.'); form.elements.question.focus(); return; }
		if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) { showError('Bitte gib eine gültige E-Mail-Adresse an.'); form.elements.email.focus(); return; }
		if (!form.elements.consent.checked) { showError('Bitte bestätige den Hinweis zum Datenschutz.'); form.elements.consent.focus(); return; }
		showError('');
		var btn = form.querySelector('button[type=submit]');
		btn.disabled = true;
		api('start', { name: form.elements.name.value.trim(), email: email, consent: 1, website: form.elements.website.value, page: location.href.split('#')[0] })
			.then(function (r) {
				state = { token: r.token, seen: 0 };
				save();
				conv = r.conv;
				msgs = [];
				lastId = 0;
				form.reset();
				btn.disabled = false;
				render();
				ask(q);
			})
			.catch(function (err) { btn.disabled = false; showError(err.message); });
	}
	function send() {
		var t = input.value.trim();
		if (!t || busy) { return; }
		input.value = '';
		grow();
		ask(t);
	}
	function ask(text) {
		msgs.push({ from: 'visitor', text: text, time: Date.now() / 1000, pending: true });
		var botTurn = !conv || conv.status === 'bot' || conv.status === 'closed';
		busy = botTurn;
		render();
		api('message', { token: state.token, text: text })
			.then(function (r) {
				busy = false;
				conv = r.conv;
				msgs = msgs.filter(function (m) { return !m.pending; });
				// eigene Nachricht steht nicht in der Antwort → als bestätigt behalten
				msgs.push({ from: 'visitor', text: text, time: Date.now() / 1000 });
				add(r.messages);
				render();
				schedule();
				if (openNow) { input.focus(); }
			})
			.catch(function (err) {
				busy = false;
				msgs = msgs.filter(function (m) { return !m.pending; });
				if (err.status === 404) { reset(false, true); systemNote(err.message); return; }
				input.value = text;
				systemNote(err.message || 'Die Nachricht konnte nicht gesendet werden. Bitte versuche es noch einmal.');
			});
	}
	function handoff() {
		busy = false;
		api('handoff', { token: state.token, after: lastId })
			.then(function (r) { conv = r.conv; add(r.messages); render(); schedule(); })
			.catch(function (err) { systemNote(err.message); });
	}
	function onListClick(e) {
		var b = e.target.closest('button[data-act]');
		if (!b) { return; }
		var act = b.getAttribute('data-act');
		if (act === 'handoff') { handoff(); }
		if (act === 'dismiss') {
			var last = msgs[msgs.length - 1];
			if (last) { last.handoff = false; }
			render();
		}
	}
	function reset(forget, silent) {
		var tok = state.token;
		if (forget && tok) { api('forget', { token: tok }).catch(function () {}); }
		state = {};
		save();
		conv = null;
		msgs = [];
		lastId = 0;
		busy = false;
		render();
		if (!silent && openNow) { form.elements.question.focus(); }
		schedule();
	}

	/* ---------- Abholen neuer Nachrichten ---------- */
	function poll() {
		if (!state.token) { return; }
		api('poll?token=' + encodeURIComponent(state.token) + '&after=' + lastId)
			.then(function (r) {
				conv = r.conv;
				var before = lastId;
				add(r.messages);
				if (lastId !== before) {
					if (openNow) {
						state.seen = lastId;
						save();
						render();
					} else {
						var unseen = msgs.filter(function (m) { return m.id > (state.seen || 0) && m.from === 'agent'; }).length;
						if (unseen) {
							badge.textContent = unseen;
							badge.hidden = false;
							root.classList.add('has-news');
						}
					}
				}
			})
			.catch(function (err) { if (err.status === 404) { reset(false, true); } })
			.then(schedule);
	}
	function schedule() {
		window.clearTimeout(polling);
		if (!state.token || document.hidden) { return; }
		var st = conv ? conv.status : 'bot';
		var team = st === 'waiting' || st === 'open';
		var ms = openNow ? (team ? 5000 : 20000) : (team ? 30000 : 120000);
		polling = window.setTimeout(poll, ms);
	}

	/* ---------- Start ---------- */
	build();
	// Link aus der E-Mail: ?sgnl-chat=<Schlüssel> öffnet das Gespräch
	var m = location.search.match(/[?&]sgnl-chat=([A-Za-z0-9]{40})/);
	if (m) {
		state = { token: m[1], seen: 0 };
		save();
		if (window.history && history.replaceState) {
			history.replaceState(null, '', location.pathname + location.search.replace(/([?&])sgnl-chat=[A-Za-z0-9]{40}&?/, '$1').replace(/[?&]$/, '') + location.hash);
		}
	}
	render();
	if (state.token) {
		api('poll?token=' + encodeURIComponent(state.token) + '&after=0')
			.then(function (r) {
				conv = r.conv;
				add(r.messages);
				var unseen = msgs.filter(function (x) { return x.id > (state.seen || 0) && x.from === 'agent'; }).length;
				if (m) { open(); } else if (unseen) { badge.textContent = unseen; badge.hidden = false; root.classList.add('has-news'); }
				render();
				schedule();
			})
			.catch(function () { reset(false, true); if (m) { open(); } });
	}
})();
