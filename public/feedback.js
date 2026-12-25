// Online RL feedback UI: thumbs up/down on Ask DIS replies + implicit click-reward tracking on Call/WhatsApp/Directions.
(function () {
  var token = (document.querySelector('meta[name="csrf"]') || {}).content || '';
  if (!token) return;

  // 1. Implicit click reward on business contact/directions buttons
  document.addEventListener('click', function (e) {
    var a = e.target.closest('a[href^="tel:"],a[href^="https://wa.me/"],a[href^="https://www.google.com/maps/dir/"]');
    if (!a) return;
    var host = a.closest('[data-biz-id]');
    if (!host) return;
    var fd = new URLSearchParams({ type: 'click', business_id: host.dataset.bizId, csrf: token });
    if (navigator.sendBeacon) {
      navigator.sendBeacon('feedback.php', new Blob([fd.toString()], { type: 'application/x-www-form-urlencoded' }));
    } else {
      fetch('feedback.php', { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true }).catch(function () {});
    }
  });

  // 2. Explicit thumbs up/down on completed Ask DIS bot replies
  var dlg = document.getElementById('ask');
  var log = dlg && dlg.querySelector('.ask-log');
  if (!dlg || !log) return;

  var upLbl = dlg.dataset.fbUp || 'Helpful';
  var downLbl = dlg.dataset.fbDown || 'Not helpful';
  var thanksLbl = dlg.dataset.fbThanks || 'Thanks for the feedback!';

  function prevUserText(bubble) {
    var cur = bubble.previousElementSibling;
    while (cur) {
      if (cur.classList.contains('user')) return cur.textContent.trim();
      cur = cur.previousElementSibling;
    }
    return '';
  }

  function addBar(bubble) {
    if (bubble.querySelector('.fb-bar')) return;
    var q = prevUserText(bubble);
    if (!q) return;
    var isAi = !!bubble.querySelector('p.muted');
    var bar = document.createElement('div');
    bar.className = 'fb-bar';
    [['1', '\uD83D\uDC4D', upLbl], ['-1', '\uD83D\uDC4E', downLbl]].forEach(function (item) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'fb-btn';
      btn.textContent = item[1];
      btn.setAttribute('aria-label', item[2]);
      btn.title = item[2];
      btn.addEventListener('click', function () {
        if (bar.dataset.sent) return;
        bar.dataset.sent = '1';
        btn.classList.add('picked');
        [].forEach.call(bar.querySelectorAll('button'), function (b) { b.disabled = true; });
        var note = document.createElement('span');
        note.className = 'fb-note';
        note.textContent = thanksLbl;
        bar.appendChild(note);
        var fd = new URLSearchParams({
          type: 'answer', q: q, intent: isAi ? 'ai' : 'local',
          source: isAi ? 'ai' : 'local', reward: item[0], csrf: token
        });
        fetch('feedback.php', { method: 'POST', body: fd, credentials: 'same-origin' }).catch(function () {});
      });
      bar.appendChild(btn);
    });
    bubble.appendChild(bar);
  }

  function scan() {
    [].forEach.call(log.querySelectorAll('.msg.bot:not(.pending):not(.typing):not(.note)'), addBar);
  }
  new MutationObserver(scan).observe(log, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
})();
