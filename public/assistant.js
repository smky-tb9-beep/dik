// Ask DIS chat panel. Answers come from ask.php as HTML already escaped on the server;
// the visitor's own text is only ever inserted with textContent.
(function () {
  var dlg = document.getElementById('ask');
  var fab = document.querySelector('.ask-fab');
  if (!dlg || !fab || typeof dlg.showModal !== 'function') { if (fab) fab.hidden = true; return; }
  var log = dlg.querySelector('.ask-log');
  var form = dlg.querySelector('.ask-form');
  var input = form.querySelector('input');
  var send = form.querySelector('button:not(.mic)');
  var token = (document.querySelector('meta[name="csrf"]') || {}).content || '';
  var busy = false;
  var orb = dlg.querySelector('.orb');
  var speaking = null; // the live orb beside the newest answer; older answers keep the still CSS orb

  function bubble(cls) {
    var div = document.createElement('div');
    div.className = 'msg ' + cls;
    div.dir = 'auto'; // English in Urdu mode (or the reverse) keeps its own direction and punctuation
    log.appendChild(div);
    log.scrollTop = log.scrollHeight;
    return div;
  }

  function ask(q) {
    q = q.trim();
    if (!q || busy) return;
    busy = true;
    send.disabled = true;
    if (orb) orb.dataset.state = 'thinking';
    var welcome = log.querySelector('.ask-welcome'); // the first question replaces the welcome
    if (welcome) {
      var big = welcome.querySelector('.orb');
      if (big && window.DisOrb) window.DisOrb.remove(big);
      welcome.remove();
    }
    var mine = bubble('user');
    mine.textContent = q;
    if (speaking) {
      speaking.parentNode.classList.remove('has-orb');
      if (window.DisOrb) window.DisOrb.remove(speaking); else speaking.remove();
      speaking = null;
    }
    var bot = bubble('bot pending has-orb');
    // live orb + honest progress text: we cannot know ahead whether the AI fallback runs, so no "Asking AI"
    var live = document.createElement('span');
    live.className = 'orb';
    live.setAttribute('aria-hidden', 'true');
    live.dataset.state = 'thinking';
    var status = document.createElement('span');
    status.className = 'shimmer';
    var steps = JSON.parse(dlg.dataset.steps);
    status.textContent = steps[0];
    bot.append(live, status);
    if (window.DisOrb) window.DisOrb.add(live);
    var timers = [setTimeout(function () { status.textContent = steps[1]; }, 600),
      setTimeout(function () { status.textContent = steps[2]; }, 3000)];
    var body = new URLSearchParams({ q: q, csrf: token });
    fetch('ask.php', { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) { bot.innerHTML = data.html; })
      .catch(function () { bot.textContent = dlg.dataset.error; })
      .then(function () {
        timers.forEach(clearTimeout);
        bot.prepend(live); // the orb that was thinking stays on as this answer's avatar
        live.dataset.state = 'speaking'; // a livelier moment as the answer lands, then calm
        setTimeout(function () { delete live.dataset.state; }, 2500);
        speaking = live;
        bot.classList.remove('pending');
        busy = false;
        send.disabled = false;
        if (orb) delete orb.dataset.state;
        log.scrollTop = log.scrollHeight;
        input.focus();
      });
  }

  // Autocomplete: questions answered for free (built-in or pinned). Loaded once, on first open.
  var hints = document.getElementById('ask-hints');
  function loadHints() {
    if (!hints || hints.dataset.loaded) return;
    hints.dataset.loaded = '1';
    fetch('ask_hints.php', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (list) {
        list.forEach(function (h) { var o = document.createElement('option'); o.value = h; hints.appendChild(o); });
      })
      .catch(function () { delete hints.dataset.loaded; });
  }
  dlg.addEventListener('focusin', loadHints);

  fab.addEventListener('click', function () {
    dlg.showModal();
    input.focus();
  });
  dlg.querySelector('.ask-close').addEventListener('click', function () { dlg.close(); });
  dlg.addEventListener('click', function (e) {
    if (e.target === dlg) dlg.close(); // click on the backdrop
    var chip = e.target.closest('.chip');
    if (chip) ask(chip.textContent);
  });
  dlg.addEventListener('close', function () { fab.focus(); });
  dlg.addEventListener('ask:question', function (e) { ask(e.detail); }); // from voice.js
  // links like index.php#ask (open) or #ask=tomato%20price (open and ask)
  var m = location.hash.match(/^#ask(?:=(.*))?$/);
  if (m) { dlg.showModal(); if (m[1]) ask(decodeURIComponent(m[1])); else input.focus(); }
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var q = input.value;
    input.value = '';
    ask(q);
  });
})();
