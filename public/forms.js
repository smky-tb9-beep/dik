// Puts each form error right under its field. Without this script the browser and the message above the form do the job.
(function () {
  function clear(el) {
    var em = el.getAttribute && el.getAttribute('aria-invalid') && document.getElementById(el.getAttribute('aria-describedby'));
    if (!em) return;
    em.remove(); el.removeAttribute('aria-invalid'); el.removeAttribute('aria-describedby');
  }
  function show(el, text) {
    clear(el);
    var em = document.createElement('em');
    em.className = 'field-error'; em.id = 'err-' + (el.name || el.dataset.errorFor); em.textContent = text;
    el.setAttribute('aria-invalid', 'true'); el.setAttribute('aria-describedby', em.id);
    el.insertAdjacentElement('afterend', em);
  }
  function focus(el) { (el.matches('input,select,textarea') ? el : el.querySelector('input')).focus(); el.scrollIntoView({ block: 'center' }); }
  var first = null;
  document.addEventListener('invalid', function (e) {
    var el = e.target;
    if (!el.form || el.form.method !== 'post') return;
    e.preventDefault();
    show(el, el.validity.patternMismatch && el.title ? el.title : el.validationMessage);
    if (!first) { first = el; setTimeout(function () { focus(first); first = null; }); }
  }, true);
  document.addEventListener('input', function (e) { clear(e.target); var g = e.target.closest('[data-error-for]'); if (g) clear(g); });
  document.querySelectorAll('.error[data-field]').forEach(function (p) {
    var name = CSS.escape(p.dataset.field), el = document.querySelector('form[method=post] :is(input,select,textarea)[name="' + name + '"]:not([type=hidden]):not(:disabled),[data-error-for="' + name + '"]');
    if (!el) return;
    var box = el.closest('details'); if (box) box.open = true;
    show(el, p.textContent); p.remove(); focus(el);
  });
  // Job form: more or fewer posts without reloading the page (the buttons also work without this script)
  document.querySelectorAll('[data-posts]').forEach(function (box) {
    var form = box.closest('form'), add = form.querySelector('[name=add_post]');
    function number() {
      var all = box.querySelectorAll('[data-post]');
      all.forEach(function (p, i) {
        p.querySelector('[data-n]').textContent = i + 1;
        p.querySelectorAll('[name^=p]').forEach(function (el) { clear(el); el.name = el.name.replace(/^p\d+/, 'p' + (i + 1)); });
        var b = p.querySelector('[name=remove_post]'); b.value = i + 1; b.hidden = all.length < 2;
      });
      add.hidden = all.length >= +box.dataset.max;
    }
    add.addEventListener('click', function (e) {
      e.preventDefault();
      var p = box.lastElementChild.cloneNode(true);
      p.querySelectorAll('.field-error').forEach(function (em) { em.remove(); });
      p.querySelectorAll('[name^=p]').forEach(function (el) { el.removeAttribute('aria-invalid'); el.removeAttribute('aria-describedby'); if (el.tagName === 'SELECT') el.selectedIndex = 0; else el.value = el.type === 'number' ? 1 : ''; });
      box.append(p); number(); p.querySelector('input').focus();
    });
    box.addEventListener('click', function (e) {
      var b = e.target.closest('[name=remove_post]'); if (!b) return;
      e.preventDefault(); b.closest('[data-post]').remove(); number(); add.focus();
    });
    var shop = form.querySelector('[data-shop]'), was = shop && shop.selectedOptions[0];
    if (shop) shop.addEventListener('change', function () { // a shop's own area and number, unless the person typed something else
      var now = shop.selectedOptions[0];
      ['area', 'phone'].forEach(function (k) { var el = form.elements[k]; if (el.value === '' || el.value === was.dataset[k]) el.value = now.dataset[k]; });
      was = now;
    });
  });
  // Notice form: only the fields of the chosen type
  document.querySelectorAll('[data-types]').forEach(function (box) {
    var form = box.closest('form');
    function update() {
      var on = box.querySelector(':checked'), type = on ? on.value : 'other';
      form.querySelectorAll('[data-for]').forEach(function (el) {
        var show = el.dataset.for.split(' ').indexOf(type) >= 0;
        el.style.display = show ? '' : 'none';
        el.querySelectorAll('input,select').forEach(function (f) { f.disabled = !show; f.required = show && (el.dataset.must || '').split(' ').indexOf(type) >= 0; });
      });
    }
    box.addEventListener('change', update); update();
  });
  // Business form: the details that belong to the chosen category
  document.querySelectorAll('[data-cats]').forEach(function (box) {
    var choice = box.closest('form').elements.category;
    function update() { box.hidden = box.disabled = box.dataset.cats.split(' ').indexOf(choice.value) < 0; }
    choice.addEventListener('change', update); update();
  });
  document.querySelectorAll('[data-locate]').forEach(function (b) {
    b.addEventListener('click', function () {
      var s = b.form.querySelector('[data-locate-status]');
      if (!navigator.geolocation) { s.textContent = b.dataset.none; return; }
      s.textContent = b.dataset.finding;
      navigator.geolocation.getCurrentPosition(function (p) {
        b.form.elements.lat.value = p.coords.latitude.toFixed(6);
        b.form.elements.lng.value = p.coords.longitude.toFixed(6);
        s.textContent = b.dataset.added;
      }, function () { s.textContent = b.dataset.failed; });
    });
  });
  // Mandi rates: "Same as last", and a changed price needs a new "Yes, it is right"
  document.querySelectorAll('[data-en]').forEach(function (row) {
    var same = row.querySelector('button'), box = row.querySelectorAll('input[inputmode]'), sure = row.querySelector('[type=checkbox]');
    same.hidden = false;
    same.addEventListener('click', function () { same.dataset.last.split('|').forEach(function (v, i) { box[i].value = v; }); if (sure) sure.checked = false; });
    row.addEventListener('input', function (e) { if (sure && e.target !== sure) sure.checked = false; });
  });
})();
