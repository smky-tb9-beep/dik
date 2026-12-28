// Ramadan page: the print button, the countdown, and hiding an old saved page. Mirrors fast_next() in src/ramadan.php; times are D.I. Khan's.
(function () {
  var print = document.querySelector('[data-print]');
  if (print) { print.hidden = false; print.addEventListener('click', function () { window.print(); }); }
  var page = document.querySelector('[data-day]');
  if (!page) return;
  var date = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Karachi', year: 'numeric', month: '2-digit', day: '2-digit' });
  var clock = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Karachi', hour: '2-digit', minute: '2-digit', hour12: false });
  function old() { return date.format(new Date()) !== page.getAttribute('data-day'); }
  if (old()) { // kept by the browser from another day: its "today" is wrong
    document.querySelector('.fast-now').hidden = true;
    document.querySelector('[data-old]').hidden = false;
    var row = page.querySelector('tr.now');
    if (row) { row.classList.remove('now'); row.removeAttribute('aria-current'); }
    return;
  }
  var el = document.querySelector('[data-fast]');
  var d = el && JSON.parse(el.getAttribute('data-fast'));
  function mins(hm) { return parseInt(hm.slice(0, 2), 10) * 60 + parseInt(hm.slice(3, 5), 10); }
  function tick() {
    if (old()) { location.reload(); return; } // a new day: new times
    if (!d) return;
    var now = mins(clock.format(new Date()).replace(/^24/, '00'));
    var what = mins(d.today.sehri) > now ? 'sehri' : mins(d.today.iftar) > now ? 'iftar' : null;
    var left = what ? mins(d.today[what]) - now : d.tomorrow ? mins(d.tomorrow.sehri) + 1440 - now : null;
    el.textContent = left === null ? '' : d.text[what || 'sehri'][left >= 60 ? 0 : 1].replace('{h}', Math.floor(left / 60)).replace('{m}', left % 60);
    var show = what || !d.tomorrow ? d.today.date : d.tomorrow.date;
    document.querySelectorAll('.fast-day').forEach(function (x) { x.hidden = x.getAttribute('data-date') !== show; });
  }
  tick();
  setInterval(tick, 30000);
})();
