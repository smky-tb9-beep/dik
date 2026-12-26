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
    var name = CSS.escape(p.dataset.field), el = document.querySelector('form[method=post] :is(input,select,textarea)[name="' + name + '"]:not([type=hidden]),[data-error-for="' + name + '"]');
    if (!el) return;
    var box = el.closest('details'); if (box) box.open = true;
    show(el, p.textContent); p.remove(); focus(el);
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
})();
