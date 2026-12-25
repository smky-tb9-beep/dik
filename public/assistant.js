// Ask DIS chat panel. Answers come from ask.php as HTML already escaped on the server;
// the visitor's own text is only ever inserted with textContent.
(function () {
  var dlg = document.getElementById('ask'), fab = document.querySelector('.ask-fab');
  if (!dlg || !fab || typeof dlg.showModal !== 'function') { if (fab) fab.hidden = true; return; }
  var log = dlg.querySelector('.ask-log'), form = dlg.querySelector('.ask-form');
  var input = form.querySelector('input'), send = form.querySelector('button:not(.mic):not(.mic-cancel)');
  var token = (document.querySelector('meta[name="csrf"]') || {}).content || '';
  var busy = false, orb = dlg.querySelector('.orb'), speaking = null, cachedCoords = null;

  function getCoordsIfNeeded(q, cb) {
    if (!/\b(near\w{0,3} me|around me|nearby|nearest|closest|qareeb|qarib|kareeb|nazdeek|mere paas)\b|قریب|نزدیک|میرے پاس/i.test(q) || !navigator.geolocation) return cb(null);
    if (cachedCoords) return cb(cachedCoords);
    var done = false, timer = setTimeout(function () { if (!done) { done = true; cb(null); } }, 2500);
    navigator.geolocation.getCurrentPosition(
      function (p) { if (done) return; done = true; clearTimeout(timer); cachedCoords = { lat: p.coords.latitude.toFixed(6), lng: p.coords.longitude.toFixed(6) }; cb(cachedCoords); },
      function () { if (!done) { done = true; clearTimeout(timer); cb(null); } },
      { enableHighAccuracy: false, timeout: 2400, maximumAge: 300000 }
    );
  }

  function bubble(cls) {
    var div = document.createElement('div');
    div.className = 'msg ' + cls; div.dir = 'auto';
    log.appendChild(div); log.scrollTop = log.scrollHeight;
    return div;
  }

  function ask(q) {
    q = q.trim();
    if (!q || busy) return;
    busy = true; send.disabled = true;
    if (orb) orb.dataset.state = 'thinking';
    var welcome = log.querySelector('.ask-welcome');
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
    var live = document.createElement('span');
    live.className = 'orb'; live.setAttribute('aria-hidden', 'true'); live.dataset.state = 'thinking';
    var status = document.createElement('span');
    status.className = 'shimmer';
    var steps = JSON.parse(dlg.dataset.steps);
    status.textContent = steps[0];
    bot.append(live, status);
    if (window.DisOrb) window.DisOrb.add(live);
    var timers = [setTimeout(function () { status.textContent = steps[1]; }, 600),
      setTimeout(function () { status.textContent = steps[2]; }, 3000)];
    var reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
    function finish(delay) {
      bot.classList.remove('pending', 'typing'); busy = false; send.disabled = false;
      setTimeout(function () { delete live.dataset.state; if (orb) delete orb.dataset.state; }, delay);
      log.scrollTop = log.scrollHeight; input.focus();
    }
    function reveal(html) {
      bot.innerHTML = html; bot.prepend(live); live.dataset.state = 'speaking'; if (orb) orb.dataset.state = 'speaking'; speaking = live;
      var p = !reduced && !bot.querySelector('ul,table') && bot.querySelector('p:not(.muted)');
      if (!p || p.children.length) return finish(1400);
      var full = p.textContent, words = full.split(/(\s+)/), i = 0;
      var rest = [].slice.call(bot.children).filter(function (c) { return c !== live && c !== p; });
      rest.forEach(function (c) { c.style.opacity = '0'; c.style.transition = 'opacity .25s'; });
      p.textContent = ''; bot.classList.add('typing');
      var iv = setInterval(function () {
        p.textContent += words.slice(i, i + 2).join(''); i += 2; log.scrollTop = log.scrollHeight;
        if (i >= words.length) { clearInterval(iv); rest.forEach(function (c) { c.style.opacity = ''; }); finish(700); }
      }, 22);
    }
    getCoordsIfNeeded(q, function (coords) {
      var payload = { q: q, csrf: token };
      if (coords) { payload.lat = coords.lat; payload.lng = coords.lng; }
      fetch('ask.php', { method: 'POST', body: new URLSearchParams(payload), credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (data) { timers.forEach(clearTimeout); reveal(data.html); })
        .catch(function () { timers.forEach(clearTimeout); bot.textContent = dlg.dataset.error; bot.prepend(live); speaking = live; finish(400); });
    });
  }

  var hints = document.getElementById('ask-hints');
  function loadHints() {
    if (!hints || hints.dataset.loaded) return;
    hints.dataset.loaded = '1';
    fetch('ask_hints.php', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (list) { list.forEach(function (h) { var o = document.createElement('option'); o.value = h; hints.appendChild(o); }); })
      .catch(function () { delete hints.dataset.loaded; });
  }
  dlg.addEventListener('focusin', loadHints);
  fab.addEventListener('click', function () { dlg.showModal(); input.focus(); });
  document.addEventListener('click', function (e) { var a = e.target.closest('a[href="#ask"]'); if (a) { e.preventDefault(); dlg.showModal(); input.focus(); } });
  dlg.querySelector('.ask-close').addEventListener('click', function () { dlg.close(); });
  dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); var c = e.target.closest('.chip'); if (c) ask(c.textContent); });
  dlg.addEventListener('close', function () { fab.focus(); });
  dlg.addEventListener('ask:question', function (e) { ask(e.detail); });
  var m = location.hash.match(/^#ask(?:=(.*))?$/);
  if (m) { dlg.showModal(); if (m[1]) ask(decodeURIComponent(m[1])); else input.focus(); }
  form.addEventListener('submit', function (e) { e.preventDefault(); var q = input.value; input.value = ''; ask(q); });
})();
