// Voice for the Ask AI chat. The mic records a question and listen.php turns it into text (Whisper); the text then
// goes through assistant.js's ask() via the 'ask:question' event, so it is only ever shown with textContent.
// The speaker button reads an answer aloud with the device's own voice (hidden when it has none for that language).
(function () {
  var dlg = document.getElementById('ask');
  var mic = dlg && dlg.querySelector('.mic');
  if (!mic) return;
  var log = dlg.querySelector('.ask-log');
  var send = dlg.querySelector('.ask-form button:not(.mic)');
  var orb = dlg.querySelector('.orb');
  var secs = mic.querySelector('.secs');
  var label = mic.getAttribute('aria-label');
  var token = (document.querySelector('meta[name="csrf"]') || {}).content || '';
  var rec = null;
  var timer = 0;
  var busy = false;
  var cancelled = false;

  function say(text, cls) {
    var div = document.createElement('div');
    div.className = 'msg bot' + (cls ? ' ' + cls : '');
    div.dir = 'auto';
    var p = document.createElement('p');
    p.textContent = text;
    div.appendChild(p);
    log.appendChild(div);
    log.scrollTop = log.scrollHeight;
    return div;
  }

  function setOrb(state) {
    if (!orb) return;
    if (state) orb.dataset.state = state; else delete orb.dataset.state;
  }

  function idle() {
    clearInterval(timer);
    rec = null;
    busy = false;
    mic.disabled = false;
    send.disabled = false;
    mic.classList.remove('rec');
    mic.setAttribute('aria-pressed', 'false');
    mic.setAttribute('aria-label', label);
    secs.textContent = '';
    setOrb(null);
  }

  function upload(blob) {
    busy = true;
    mic.disabled = true;
    send.disabled = true;
    setOrb('thinking');
    var wait = say(mic.dataset.listening, 'pending');
    var body = new FormData();
    body.append('csrf', token);
    body.append('audio', blob, /mp4|m4a|aac/.test(blob.type) ? 'question.m4a' : 'question.webm');
    fetch('listen.php', { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        wait.remove();
        idle();
        if (data.text) dlg.dispatchEvent(new CustomEvent('ask:question', { detail: data.text }));
        else say(data.error || dlg.dataset.error);
      })
      .catch(function () {
        wait.remove();
        idle();
        say(dlg.dataset.error);
      });
  }

  function start() {
    navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
      var chunks = [];
      var r = new MediaRecorder(stream);
      rec = r;
      cancelled = false;
      r.ondataavailable = function (e) { if (e.data && e.data.size) chunks.push(e.data); };
      r.onstop = function () {
        stream.getTracks().forEach(function (t) { t.stop(); });
        if (cancelled) { idle(); return; }
        upload(new Blob(chunks, { type: r.mimeType || 'audio/webm' }));
      };
      r.start();
      var began = Date.now();
      mic.classList.add('rec');
      mic.setAttribute('aria-pressed', 'true');
      mic.setAttribute('aria-label', mic.dataset.stop);
      secs.textContent = '0s';
      setOrb('listening');
      timer = setInterval(function () {
        var s = Math.floor((Date.now() - began) / 1000);
        secs.textContent = s + 's';
        if (s >= 15) stop(); // spec: at most 15 seconds
      }, 250);
      try {
        if (!localStorage.getItem('dis-voice-note')) {
          say(mic.dataset.note, 'note');
          localStorage.setItem('dis-voice-note', '1');
        }
      } catch (e) { /* private mode: skip the one-time note */ }
    }).catch(function () {
      say(mic.dataset.blocked);
    });
  }

  function stop() {
    clearInterval(timer);
    if (rec && rec.state === 'recording') rec.stop();
  }

  var canRecord = window.isSecureContext && window.MediaRecorder && navigator.mediaDevices && navigator.mediaDevices.getUserMedia;
  mic.hidden = !canRecord;
  mic.addEventListener('click', function () {
    if (rec && rec.state === 'recording') { stop(); return; }
    if (busy || send.disabled) return; // an answer is still loading
    start();
  });
  dlg.addEventListener('close', function () {
    cancelled = true;
    stop();
  });

  // Read aloud
  var synth = window.speechSynthesis;
  var icon = document.getElementById('speak-icon');
  var speaking = null;
  if (!synth || !window.SpeechSynthesisUtterance || !icon) return;

  function voiceFor(lang) {
    var list = synth.getVoices();
    for (var i = 0; i < list.length; i++) if ((list[i].lang || '').toLowerCase().indexOf(lang) === 0) return list[i];
    return null;
  }

  function mark(btn, on) {
    btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    btn.setAttribute('aria-label', on ? mic.dataset.stopRead : mic.dataset.read);
    speaking = on ? btn : (speaking === btn ? null : speaking);
  }

  function addSpeak(bubble) {
    if (bubble.querySelector('.speak')) return;
    var text = [].filter.call(bubble.querySelectorAll('p'), function (p) { return !p.classList.contains('muted'); })
      .map(function (p) { return p.textContent; }).join(' ').trim();
    if (!text) return;
    var voice = voiceFor(/[؀-ۿ]/.test(text) ? 'ur' : 'en');
    if (!voice) return;
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'speak';
    btn.appendChild(icon.content.cloneNode(true));
    mark(btn, false);
    btn.addEventListener('click', function () {
      var again = speaking === btn;
      synth.cancel();
      if (again) return;
      var u = new SpeechSynthesisUtterance(text);
      u.voice = voice;
      u.lang = voice.lang;
      u.onend = u.onerror = function () { mark(btn, false); };
      mark(btn, true);
      synth.speak(u);
    });
    bubble.appendChild(btn);
  }

  function scan() {
    [].forEach.call(log.querySelectorAll('.msg.bot:not(.pending):not(.note)'), addSpeak);
  }
  new MutationObserver(scan).observe(log, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
  if ('onvoiceschanged' in synth) synth.addEventListener('voiceschanged', scan);
  scan();
  dlg.addEventListener('close', function () { synth.cancel(); });
})();
