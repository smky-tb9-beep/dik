// Luminous AI Orb: smooth full-color state transitions in plain WebGL.
// Idle = Emerald | Thinking = Warm Gold/Amber | Listening = Electric Cyan/Blue | Speaking = Radiant Mint-Green.
// Exposes window.DisOrb = { add, remove, setAudio }. Reduced motion: one still frame.
(function () {
  var FRAG = [
    'precision highp float;',
    'varying vec2 vUv;',
    'uniform float uTime; uniform float uEnergy; uniform float uSpin; uniform float uAudio;',
    'uniform float uPulse; uniform vec2 uPointer; uniform vec2 uResolution;',
    'uniform vec3 uDark; uniform vec3 uMid; uniform vec3 uLight;',
    'float hash(vec2 p){return fract(sin(dot(p,vec2(127.1,311.7)))*43758.5453123);}',
    'float noise(vec2 p){vec2 i=floor(p),f=fract(p);f=f*f*(3.0-2.0*f);',
    ' return mix(mix(hash(i),hash(i+vec2(1,0)),f.x),mix(hash(i+vec2(0,1)),hash(i+vec2(1,1)),f.x),f.y);}',
    'float fbm(vec2 p){float v=0.0,a=0.55;mat2 m=mat2(0.8,-0.6,0.6,0.8);',
    ' for(int i=0;i<4;i++){v+=a*noise(p);p=m*p*1.95;a*=0.48;}return v;}',
    'void main(){',
    ' vec2 p=vUv*2.0-1.0; float r=length(p);',
    ' float aa=max(2.5/uResolution.x,0.016);',
    ' float alpha=smoothstep(1.0,1.0-aa,r);',
    ' if(alpha<=0.0){gl_FragColor=vec4(0.0);return;}',
    ' float z=sqrt(max(0.0,1.0-r*r));',
    ' float ang=uSpin*0.85;',
    ' mat2 rot=mat2(cos(ang),-sin(ang),sin(ang),cos(ang));',
    ' vec2 sp=rot*((p-uPointer*0.18)/(0.65+0.35*z));',
    ' float t=uTime;',
    ' vec2 q=vec2(fbm(sp*1.5+vec2(t*0.32,-t*0.24)),fbm(sp*1.5+vec2(-t*0.26,t*0.3)+4.2));',
    ' float f=fbm(sp*1.7+q*(1.25+uEnergy*0.75+uAudio*0.7)+vec2(0.0,t*0.18));',
    ' float w1=smoothstep(0.24,0.86,f);',
    ' float w2=smoothstep(0.42,0.92,fbm(sp*2.0-q*1.05+vec2(t*0.36,-t*0.28)));',
    ' vec3 col=mix(uDark,uMid,0.38+0.62*w1);',
    ' float core=exp(-r*r*(2.2-0.55*uEnergy-0.45*uAudio))*(0.42+0.36*uEnergy+0.32*uAudio);',
    ' col=mix(col,uLight,clamp(core+w2*(0.45+0.3*uEnergy)+uPulse*0.35,0.0,1.0));',
    ' float rim=pow(1.0-z,2.1);',
    ' col+=uLight*rim*(0.55+0.35*uEnergy+0.3*uAudio);',
    ' vec3 n=vec3(p,z);',
    ' vec3 ldir=normalize(vec3(-0.36+uPointer.x*0.55,0.50-uPointer.y*0.55,0.78));',
    ' float spec=pow(max(dot(n,ldir),0.0),26.0);',
    ' col+=vec3(1.0)*spec*(0.52+0.25*uPulse);',
    ' gl_FragColor=vec4(col*alpha,alpha);',
    '}'
  ].join('\n');
  var VERT = 'attribute vec2 aPos;varying vec2 vUv;void main(){vUv=aPos*0.5+0.5;gl_Position=vec4(aPos,0.0,1.0);}';

  // Full distinct color palettes per AI state [dark, mid, light] in 0..1 RGB
  var PALETTES = {
    idle:      [[0.02, 0.31, 0.23], [0.06, 0.73, 0.51], [0.60, 0.96, 0.89]], // Emerald-teal
    thinking:  [[0.48, 0.22, 0.02], [0.96, 0.62, 0.04], [1.00, 0.93, 0.58]], // Warm Gold / Amber
    listening: [[0.03, 0.25, 0.52], [0.05, 0.74, 0.92], [0.68, 0.96, 1.00]], // Electric Cyan / Blue
    speaking:  [[0.02, 0.42, 0.32], [0.16, 0.88, 0.65], [0.80, 1.00, 0.94]]  // Radiant Mint-Emerald
  };
  var audioTarget = 0, audioSmooth = 0;

  function clonePal(p) { return [p[0].slice(), p[1].slice(), p[2].slice()]; }
  function lerp3(cur, dst, k) {
    for (var i = 0; i < 3; i++) cur[i] += (dst[i] - cur[i]) * k;
  }

  function setup(el) {
    var canvas = document.createElement('canvas');
    var gl = canvas.getContext('webgl', { alpha: true, premultipliedAlpha: true, antialias: true });
    if (!gl) return null;
    var prog = gl.createProgram();
    [[gl.VERTEX_SHADER, VERT], [gl.FRAGMENT_SHADER, FRAG]].forEach(function (s) {
      var sh = gl.createShader(s[0]);
      gl.shaderSource(sh, s[1]);
      gl.compileShader(sh);
      gl.attachShader(prog, sh);
    });
    gl.linkProgram(prog);
    if (!gl.getProgramParameter(prog, gl.LINK_STATUS)) return null;
    gl.useProgram(prog);
    gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
    var aPos = gl.getAttribLocation(prog, 'aPos');
    gl.enableVertexAttribArray(aPos);
    gl.vertexAttribPointer(aPos, 2, gl.FLOAT, false, 0, 0);
    var u = function (n) { return gl.getUniformLocation(prog, n); };
    el.appendChild(canvas);
    var o = {
      el: el, canvas: canvas, gl: gl,
      uTime: u('uTime'), uEnergy: u('uEnergy'), uSpin: u('uSpin'), uAudio: u('uAudio'),
      uPulse: u('uPulse'), uPointer: u('uPointer'), uRes: u('uResolution'),
      uDark: u('uDark'), uMid: u('uMid'), uLight: u('uLight'),
      pal: clonePal(PALETTES.idle),
      time: 3.0, spin: 0.0, energy: 0.18, pulse: 0.0, px: 0, py: 0, tx: 0, ty: 0, clock: 0
    };
    if (el.classList.contains('orb-lg')) {
      var area = el.closest('.ask-welcome') || el;
      area.addEventListener('pointermove', function (e) {
        var r = el.getBoundingClientRect();
        if (!r.width) return;
        o.tx = Math.max(-1, Math.min(1, (e.clientX - (r.left + r.width / 2)) / (r.width * 1.4)));
        o.ty = Math.max(-1, Math.min(1, (e.clientY - (r.top + r.height / 2)) / (r.height * 1.4)));
      });
      area.addEventListener('pointerleave', function () { o.tx = 0; o.ty = 0; });
      el.addEventListener('pointerdown', function () { o.pulse = 1.0; });
    }
    return o;
  }

  // Keep the header status subtitle synced with the header orb's state
  var headOrb = document.querySelector('.ask-head .orb');
  var statusEl = document.querySelector('.ask-status');
  function syncStatus() {
    if (!headOrb || !statusEl) return;
    var st = headOrb.dataset.state || 'idle';
    statusEl.dataset.state = st;
    var label = statusEl.dataset[st] || statusEl.dataset.idle;
    if (label && statusEl.textContent !== label) statusEl.textContent = label;
  }
  if (headOrb && statusEl) {
    new MutationObserver(syncStatus).observe(headOrb, { attributes: true, attributeFilter: ['data-state'] });
    syncStatus();
  }

  function draw(o, dt) {
    var w = Math.round(o.el.clientWidth * Math.min(window.devicePixelRatio || 1, 2));
    if (!w) return;
    var gl = o.gl;
    if (o.canvas.width !== w) { o.canvas.width = o.canvas.height = w; gl.viewport(0, 0, w, w); }
    var state = o.el.dataset.state || 'idle';
    var dst = PALETTES[state] || PALETTES.idle;
    var targetSpeed = state === 'thinking' ? 2.2 : state === 'listening' ? 1.4 + audioSmooth * 2.0 : state === 'speaking' ? 1.6 : 0.45;
    var targetEnergy = state === 'thinking' ? 0.85 : state === 'listening' ? 0.65 + audioSmooth * 0.5 : state === 'speaking' ? 0.72 : 0.18;
    o.clock += dt;
    var breathe = state !== 'idle' ? 0.08 * Math.sin(o.clock * 6.5) : 0.05 * Math.sin(o.clock * 2.0);
    var ease = Math.min(1, dt * 6.5);
    for (var i = 0; i < 3; i++) lerp3(o.pal[i], dst[i], ease);
    o.energy += ((targetEnergy + breathe) - o.energy) * ease;
    o.pulse = Math.max(0, o.pulse - dt * 2.2);
    o.px += (o.tx - o.px) * Math.min(1, dt * 6.0);
    o.py += (o.ty - o.py) * Math.min(1, dt * 6.0);
    o.time += targetSpeed * dt;
    o.spin += (state === 'thinking' ? 1.2 : state === 'speaking' ? 0.6 : 0.18) * dt;
    gl.uniform3fv(o.uDark, o.pal[0]);
    gl.uniform3fv(o.uMid, o.pal[1]);
    gl.uniform3fv(o.uLight, o.pal[2]);
    gl.uniform1f(o.uTime, o.time);
    gl.uniform1f(o.uEnergy, Math.max(0, Math.min(1.2, o.energy)));
    gl.uniform1f(o.uSpin, o.spin);
    gl.uniform1f(o.uAudio, state === 'listening' ? audioSmooth : 0.0);
    gl.uniform1f(o.uPulse, o.pulse);
    gl.uniform2f(o.uPointer, o.px, o.py);
    gl.uniform2f(o.uRes, w, w);
    gl.clearColor(0, 0, 0, 0);
    gl.clear(gl.COLOR_BUFFER_BIT);
    gl.drawArrays(gl.TRIANGLES, 0, 3);
    o.el.classList.add('live');
  }

  var reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
  var orbs = [].map.call(document.querySelectorAll('.orb'), setup).filter(Boolean);
  window.DisOrb = {
    add: function (el) {
      var o = setup(el);
      if (!o) return;
      orbs.push(o);
      if (reduced) requestAnimationFrame(function () { draw(o, 0); });
    },
    remove: function (el) {
      orbs = orbs.filter(function (o) {
        if (o.el !== el) return true;
        var lose = o.gl.getExtension('WEBGL_lose_context');
        if (lose) lose.loseContext();
        return false;
      });
      if (el.parentNode) el.parentNode.removeChild(el);
    },
    setAudio: function (lvl) {
      audioTarget = Math.max(0, Math.min(1, Number(lvl) || 0));
    }
  };
  if (reduced) {
    orbs.forEach(function (o) { draw(o, 0); });
    document.addEventListener('click', function () { setTimeout(function () { orbs.forEach(function (o) { draw(o, 0); }); }, 0); });
    return;
  }
  var last = 0;
  requestAnimationFrame(function frame(now) {
    requestAnimationFrame(frame);
    if (!orbs.length) return;
    var dt = last ? Math.min((now - last) / 1000, 0.05) : 0;
    last = now;
    audioSmooth += (audioTarget - audioSmooth) * Math.min(1, dt * 16.0);
    orbs.forEach(function (o) { draw(o, dt); });
  });
})();
