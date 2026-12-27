// Search as you type. Directory page: results refresh ~250 ms after typing stops (same server-rendered HTML,
// so it always matches a normal search). Home hero: a dropdown of up to 5 places. Without JS both forms work as before.
(function () {
  function debounce(fn, ms) {
    var t;
    return function () { clearTimeout(t); t = setTimeout(fn, ms); };
  }

  // ---- Directory: live results
  var form = document.querySelector('form[data-live-search]');
  if (form) {
    var ctrl = null;
    var run = function () {
      var url = 'directory.php?' + new URLSearchParams(new FormData(form)).toString();
      if (ctrl) ctrl.abort(); // a slower, older search must not overwrite a newer one
      ctrl = new AbortController();
      fetch(url, { signal: ctrl.signal, credentials: 'same-origin' })
        .then(function (r) { return r.text(); })
        .then(function (html) {
          var doc = new DOMParser().parseFromString(html, 'text/html');
          var head = document.querySelector('[data-live="head"]'), newHead = doc.querySelector('[data-live="head"]');
          var body = document.querySelector('[data-live="body"]'), newBody = doc.querySelector('[data-live="body"]');
          if (!head || !newHead || !body || !newBody) return;
          // update the status text in place so screen readers announce the new count
          head.querySelector('[role=status]').textContent = newHead.querySelector('[role=status]').textContent;
          var was = document.activeElement && document.activeElement.form === form ? document.activeElement.name : '';
          body.replaceWith(newBody);
          var again = was && newBody.querySelector('[name="' + was + '"]'); // keep the place of a keyboard user
          if (again) again.focus();
          history.replaceState(null, '', url);
        })
        .catch(function () { /* aborted or offline: the Search button still works */ });
    };
    form.querySelector('input[name=q]').addEventListener('input', debounce(run, 250));
    document.addEventListener('change', function (e) { if (e.target.form === form && e.target.name.indexOf('f_') === 0) run(); });
    var nearBtn = form.querySelector('[data-near-me]');
    if (nearBtn) {
      if (!navigator.geolocation) {
        nearBtn.hidden = true;
      } else {
        nearBtn.addEventListener('click', function () {
          nearBtn.disabled = true;
          var orig = nearBtn.textContent;
          nearBtn.textContent = nearBtn.dataset.locating || 'Locating…';
          navigator.geolocation.getCurrentPosition(
            function (pos) {
              var params = new URLSearchParams(new FormData(form));
              params.set('lat', pos.coords.latitude.toFixed(6));
              params.set('lng', pos.coords.longitude.toFixed(6));
              location.href = 'directory.php?' + params.toString();
            },
            function () {
              nearBtn.disabled = false;
              nearBtn.textContent = orig;
              alert(nearBtn.dataset.denied || 'Location permission was denied.');
            },
            { enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 }
          );
        });
      }
    }
  }

  // ---- Mandi rates: the whole list is on the page already, so typing only hides rows
  var find = document.querySelector('[data-find]');
  if (find) {
    var word = find.querySelector('input'), kind = find.querySelector('select'), none = document.querySelector('[data-none]');
    var filter = function () {
      var w = word.value.trim().toLowerCase(), any = false;
      document.querySelectorAll('[data-group]').forEach(function (g) {
        var here = false;
        g.querySelectorAll('[data-name]').forEach(function (r) { r.hidden = r.dataset.name.indexOf(w) < 0; if (!r.hidden) here = true; });
        g.hidden = !here || (kind && kind.value !== '' && kind.value !== g.dataset.group);
        if (!g.hidden) any = true;
      });
      none.textContent = any ? '' : none.dataset.text;
    };
    find.hidden = false;
    find.addEventListener('input', filter);
    filter(); // the browser may bring back an earlier word
  }

  // ---- Home: suggestions dropdown (ARIA combobox)
  var hero = document.querySelector('form.hero-search');
  var list = document.getElementById('hero-suggest');
  if (!hero || !list) return;
  var input = hero.querySelector('input[name=q]');
  var items = [], active = -1, hctrl = null;

  function close() {
    list.hidden = true;
    list.textContent = '';
    items = [];
    active = -1;
    input.setAttribute('aria-expanded', 'false');
    input.removeAttribute('aria-activedescendant');
  }
  function mark(i) {
    active = i;
    [].forEach.call(list.children, function (li, j) { li.setAttribute('aria-selected', j === i ? 'true' : 'false'); });
    if (i >= 0) input.setAttribute('aria-activedescendant', 'hs-' + i); else input.removeAttribute('aria-activedescendant');
  }
  function render(data) {
    list.textContent = '';
    items = data;
    data.forEach(function (s, i) {
      var li = document.createElement('li');
      li.id = 'hs-' + i;
      li.setAttribute('role', 'option');
      li.setAttribute('aria-selected', 'false');
      var b = document.createElement('b');
      b.textContent = s.name;
      var small = document.createElement('small');
      small.textContent = s.category;
      li.append(b, small);
      li.addEventListener('mousedown', function (e) { e.preventDefault(); location.href = s.url; });
      list.appendChild(li);
    });
    list.hidden = !data.length;
    input.setAttribute('aria-expanded', data.length ? 'true' : 'false');
    active = -1;
  }
  input.addEventListener('input', debounce(function () {
    var q = input.value.trim();
    if (q.length < 2) return close();
    if (hctrl) hctrl.abort();
    hctrl = new AbortController();
    fetch('search_suggest.php?q=' + encodeURIComponent(q), { signal: hctrl.signal, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(render)
      .catch(function () {});
  }, 200));
  input.addEventListener('keydown', function (e) {
    if (list.hidden) return;
    if (e.key === 'ArrowDown') { e.preventDefault(); mark((active + 1) % items.length); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); mark((active - 1 + items.length) % items.length); }
    else if (e.key === 'Escape') { close(); }
    else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); location.href = items[active].url; }
  });
  input.addEventListener('blur', function () { setTimeout(close, 150); });
})();
