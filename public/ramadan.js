// Ramadan page: the print button, and the countdown. Mirrors fast_next() in src/ramadan.php; times are D.I. Khan's.
(function () {
  var print = document.querySelector('[data-print]');
  if (print) { print.hidden = false; print.addEventListener('click', function () { window.print(); }); }
  var el = document.querySelector('[data-fast]');
  if (!el) return;
  var d = JSON.parse(el.getAttribute('data-fast'));
  var clock = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Karachi', hour: '2-digit', minute: '2-digit', hour12: false });
  var date = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Karachi', year: 'numeric', month: '2-digit', day: '2-digit' });
  function mins(hm) { return parseInt(hm.slice(0, 2), 10) * 60 + parseInt(hm.slice(3, 5), 10); }
  function tick() {
    var at = new Date();
    if (date.format(at) !== d.today.date) { location.reload(); return; } // a new day: new times
    var now = mins(clock.format(at).replace(/^24/, '00'));
    var what = mins(d.today.sehri) > now ? 'sehri' : mins(d.today.iftar) > now ? 'iftar' : null;
    var left = what ? mins(d.today[what]) - now : d.tomorrow ? mins(d.tomorrow.sehri) + 1440 - now : null;
    el.textContent = left === null ? '' : d.text[what || 'sehri'][left >= 60 ? 0 : 1].replace('{h}', Math.floor(left / 60)).replace('{m}', left % 60);
  }
  if (date.format(new Date()) === d.today.date) { tick(); setInterval(tick, 30000); } else el.hidden = true; // an old saved page must not count down
})();
