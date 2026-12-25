// Voice for the Ask AI chat. The mic records a question and listen.php turns it into text (Whisper); the text then
// goes through assistant.js's ask() via the 'ask:question' event, so it is only ever shown with textContent.
// The speaker button reads an answer aloud with the device's own voice (hidden when it has none for that language).
(function () {
  var dlg = document.getElementById('ask');
  var mic = dlg && dlg.querySelector('.mic');
  if (!mic) return;
  var log = dlg.querySelector('.ask-log');
  var input = dlg.querySelector('.ask-form input');
  var send = dlg.querySelector('.ask-form button:not(.mic):not(.mic-cancel)');
  var cancelBtn = dlg.querySelector('.mic-cancel');
  var orb = dlg.querySelector('.orb');
  var secs = mic.querySelector('.secs');
  var label = mic.getAttribute('aria-label');
  var token = (document.querySelector('meta[name="csrf"]') || {}).content || '';
  var rec = null;
  var timer = 0;
  var busy = false;
  var cancelled = false;
  var audioCtx = null, meterRaf = 0;

  function stopMeter() {
    cancelAnimationFrame(meterRaf);
    meterRaf = 0;
    if (window.DisOrb && window.DisOrb.setAudio) window.DisOrb.setAudio(0);
    if (audioCtx) { try { audioCtx.close(); } catch (e) {} audioCtx = null; }
  }

  function startMeter(stream) {
    var AC = window.AudioContext || window.webkitAudioContext;
    if (!AC || !window.DisOrb || !window.DisOrb.setAudio) return;
    try {
      audioCtx = new AC();
      var src = audioCtx.createMediaStreamSource(stream);
      var an = audioCtx.createAnalyser();
      an.fftSize = 256;
      src.connect(an);
      var data = new Uint8Array(an.frequencyBinCount);
      (function tick() {
        if (!audioCtx) return;
        an.getByteTimeDomainData(data);
        var sum = 0;
        for (var i = 0; i < data.length; i++) { var v = (data[i] - 128) / 128; sum += v * v; }
        window.DisOrb.setAudio(Math.min(1, Math.sqrt(sum / data.length) * 4.5));
        meterRaf = requestAnimationFrame(tick);
      })();
    } catch (e) { stopMeter(); }
  }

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
    stopMeter();
    rec = null;
    busy = false;
    mic.disabled = false;
    send.disabled = false;
    if (input) input.disabled = false;
    if (cancelBtn) cancelBtn.hidden = true;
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
    if (input) input.disabled = true;
    if (cancelBtn) cancelBtn.hidden = true;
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
        stopMeter();
        stream.getTracks().forEach(function (t) { t.stop(); });
        if (cancelled) { idle(); return; }
        upload(new Blob(chunks, { type: r.mimeType || 'audio/webm' }));
      };
      r.start();
      startMeter(stream);
      var began = Date.now();
      send.disabled = true;
      if (input) input.disabled = true;
      if (cancelBtn) cancelBtn.hidden = false;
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
    if (window.speechSynthesis) window.speechSynthesis.cancel();
    start();
  });
  if (cancelBtn) {
    cancelBtn.addEventListener('click', function () {
      cancelled = true;
      stop();
    });
  }
  dlg.addEventListener('cancel', function (e) {
    if (rec && rec.state === 'recording') {
      e.preventDefault();
      cancelled = true;
      stop();
    }
  });
  dlg.addEventListener('close', function () {
    cancelled = true;
    stop();
  });

  // Read aloud: uses server neural TTS (speak.php) when configured, else best browser neural voice
  var useServerTts = mic.dataset.tts === '1';
  var synth = window.speechSynthesis;
  var icon = document.getElementById('speak-icon');
  var speaking = null, activeAudio = null;
  if (!icon || (!useServerTts && (!synth || !window.SpeechSynthesisUtterance))) return;

  function stopRead() {
    if (synth) synth.cancel();
    if (activeAudio) { activeAudio.pause(); activeAudio = null; }
    if (speaking) mark(speaking, false);
  }

  function voiceScore(v, lang) {
    var l = (v.lang || '').toLowerCase();
    if (l.indexOf(lang) !== 0) return -1;
    var n = (v.name || '').toLowerCase();
    var s = 10;
    if (lang === 'ur' && l === 'ur-pk') s += 25;
    if (/online\s*\(natural\)|natural|neural/i.test(n)) s += 60;
    else if (/google/i.test(n)) s += 45;
    else if (/siri|enhanced|premium|aria|jenny|guy|uzma|asad/i.test(n)) s += 35;
    if (v.localService === false) s += 15;
    if (/david|zira|mark|espeak|festival/i.test(n)) s -= 20;
    return s;
  }

  function voiceFor(lang) {
    if (!synth) return null;
    var list = synth.getVoices(), best = null, bestScore = -1;
    for (var i = 0; i < list.length; i++) {
      var sc = voiceScore(list[i], lang);
      if (sc > bestScore) { bestScore = sc; best = list[i]; }
    }
    return best;
  }

  function mark(btn, on) {
    btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    btn.setAttribute('aria-label', on ? mic.dataset.stopRead : mic.dataset.read);
    speaking = on ? btn : (speaking === btn ? null : speaking);
    setOrb(on ? 'speaking' : null);
    var bubbleOrb = btn.parentNode && btn.parentNode.querySelector('.orb');
    if (bubbleOrb) { if (on) bubbleOrb.dataset.state = 'speaking'; else delete bubbleOrb.dataset.state; }
  }

  function addSpeak(bubble) {
    if (bubble.querySelector('.speak')) return;
    var text = [].filter.call(bubble.querySelectorAll('p'), function (p) { return !p.classList.contains('muted'); })
      .map(function (p) { return p.textContent; }).join(' ').trim();
    if (!text) return;
    var voice = useServerTts ? null : voiceFor(/[؀-ۿ]/.test(text) ? 'ur' : 'en');
    if (!useServerTts && !voice) return;
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'speak';
    btn.appendChild(icon.content.cloneNode(true));
    mark(btn, false);
    btn.addEventListener('click', function () {
      var again = speaking === btn;
      stopRead();
      if (again) return;
      if (useServerTts) {
        mark(btn, true);
        var fd = new URLSearchParams({ text: text, csrf: token });
        fetch('speak.php', { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (r) { if (!r.ok) throw new Error(); return r.blob(); })
          .then(function (blob) {
            if (speaking !== btn) return;
            var url = URL.createObjectURL(blob);
            var audio = new Audio(url);
            activeAudio = audio;
            audio.onended = audio.onerror = function () { URL.revokeObjectURL(url); if (activeAudio === audio) activeAudio = null; mark(btn, false); };
            audio.play().catch(function () { mark(btn, false); });
          })
          .catch(function () { mark(btn, false); });
        return;
      }
      var u = new SpeechSynthesisUtterance(text);
      u.voice = voice;
      u.lang = voice.lang;
      u.rate = 0.98;
      u.pitch = 1.0;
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
  if (synth && 'onvoiceschanged' in synth) synth.addEventListener('voiceschanged', scan);
  scan();
  dlg.addEventListener('close', stopRead);
})();
