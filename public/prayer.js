// Keeps the home page prayer countdown and "next" highlights current. Mirrors prayer_soonest() in src/widgets.php.
(function () {
  var el = document.querySelector('.countdown[data-times]');
  if (!el) return;
  var d = JSON.parse(el.getAttribute('data-times'));
  var PRAYERS = ['Fajr', 'Dhuhr', 'Asr', 'Maghrib', 'Isha'];
  var clock = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Karachi', hour: '2-digit', minute: '2-digit', hour12: false });
  function mins(hm) { return parseInt(hm.slice(0, 2), 10) * 60 + parseInt(hm.slice(3, 5), 10); }
  function next(times, now) {
    for (var i = 0; i < PRAYERS.length; i++) if (mins(times[PRAYERS[i]]) > now) return PRAYERS[i];
    return 'Fajr';
  }
  function tick() {
    var now = mins(clock.format(new Date()).replace(/^24/, '00'));
    var best = null;
    Object.keys(d.times).forEach(function (f) {
      var p = next(d.times[f], now);
      var m = (mins(d.times[f][p]) - now + 1440) % 1440;
      if (!best || m < best.m) best = { f: f, p: p, m: m };
      var row = document.querySelector('tr[data-fiqh="' + f + '"]');
      if (!row) return;
      row.querySelectorAll('td[data-p]').forEach(function (td) {
        var on = td.getAttribute('data-p') === p;
        td.classList.toggle('next', on);
        if (on) td.setAttribute('aria-current', 'true'); else td.removeAttribute('aria-current');
      });
    });
    if (!best) return;
    el.textContent = (best.m >= 60 ? d.h : d.m).replace('{prayer}', d.names[best.p]).replace('{fiqh}', d.labels[best.f])
      .replace('{h}', Math.floor(best.m / 60)).replace('{m}', best.m % 60);
  }
  tick();
  setInterval(tick, 30000);
})();
