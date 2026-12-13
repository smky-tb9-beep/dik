// The animated "AI" orb: a plain-WebGL port of OrbUI's Voice Orb shader. Each .orb gets a canvas; the CSS
// gradient under it stays when WebGL is missing. data-state="listening" / "speaking" / "thinking" speed it up. Reduced motion: one still frame.
(function () {
  var FRAG = [
    'precision highp float;',
    'varying vec2 vUv;',
    'uniform float uFlow; uniform float uLevel; uniform vec2 uResolution;',
    'uniform vec3 uDark; uniform vec3 uMid; uniform vec3 uLight;',
    'float hash(vec3 p){p=fract(p*0.3183099+0.1);p*=17.0;return fract(p.x*p.y*p.z*(p.x+p.y+p.z));}',
    'float noise(vec3 p){vec3 i=floor(p);vec3 f=fract(p);f=f*f*(3.0-2.0*f);',
    ' return mix(mix(mix(hash(i),hash(i+vec3(1,0,0)),f.x),mix(hash(i+vec3(0,1,0)),hash(i+vec3(1,1,0)),f.x),f.y),',
    '  mix(mix(hash(i+vec3(0,0,1)),hash(i+vec3(1,0,1)),f.x),mix(hash(i+vec3(0,1,1)),hash(i+vec3(1,1,1)),f.x),f.y),f.z);}',
    'float fbm(vec3 p){float v=0.0;float a=0.5;for(int i=0;i<4;i++){v+=a*noise(p);p=p*2.03+vec3(1.7,9.2,3.4);a*=0.5;}return v;}',
    'void main(){',
    ' vec2 p=vUv*2.0-1.0; float r=length(p);',
    ' float alpha=smoothstep(1.0,1.0-4.0/uResolution.x,r);',
    ' if(alpha<=0.0){gl_FragColor=vec4(0.0);return;}',
    ' vec3 n=vec3(p,sqrt(max(0.0,1.0-r*r)));',
    ' vec3 q=n*0.9+vec3(0.0,0.0,uFlow*0.3);',
    ' vec3 warp=vec3(fbm(q+uFlow*0.15),fbm(q+4.3),fbm(q-uFlow*0.12));',
    ' float field=fbm(q+warp*(0.9+uLevel*1.8));',
    ' float bands=0.5+0.5*sin(field*9.0+uFlow*0.6);',
    ' float ribbon=pow(bands,18.0)+0.45*pow(0.5+0.5*sin(field*5.0-uFlow*0.4+2.0),30.0);',
    ' vec3 L=normalize(vec3(-0.45,0.6,0.65)); float diffuse=max(dot(n,L),0.0);',
    ' float key=pow(diffuse,40.0); float fresnel=pow(1.0-n.z,3.0);',
    ' vec3 col=mix(uDark*0.45,uMid,smoothstep(0.3,1.0,diffuse)*(0.25+0.3*field));',
    ' col=mix(col,uLight,clamp(ribbon*(0.55+uLevel*0.45)*(0.4+0.6*diffuse),0.0,1.0));',
    ' col+=uLight*(fresnel*0.35+key*0.55);',
    ' gl_FragColor=vec4(col*alpha,alpha);',
    '}'
  ].join('\n');
  var VERT = 'attribute vec2 aPos;varying vec2 vUv;void main(){vUv=aPos*0.5+0.5;gl_Position=vec4(aPos,0.0,1.0);}';
  var probe = document.createElement('canvas').getContext('2d', { willReadFrequently: true });

  function rgb(el, name) { // any CSS colour in a custom property -> 0..1 RGB
    probe.fillStyle = getComputedStyle(el).getPropertyValue(name).trim() || '#000';
    probe.fillRect(0, 0, 1, 1);
    var d = probe.getImageData(0, 0, 1, 1).data;
    return [d[0] / 255, d[1] / 255, d[2] / 255];
  }

  function setup(el) {
    var canvas = document.createElement('canvas');
    var gl = canvas.getContext('webgl', { alpha: true, premultipliedAlpha: true, antialias: false });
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
    gl.uniform3fv(u('uDark'), rgb(el, '--orb-1'));
    gl.uniform3fv(u('uMid'), rgb(el, '--orb-2'));
    gl.uniform3fv(u('uLight'), rgb(el, '--orb-3'));
    el.appendChild(canvas);
    return { el: el, canvas: canvas, gl: gl, uFlow: u('uFlow'), uLevel: u('uLevel'), uRes: u('uResolution'), flow: 7, speed: 0.25, clock: 0 };
  }

  function draw(o, dt) {
    var w = Math.round(o.el.clientWidth * Math.min(window.devicePixelRatio || 1, 2));
    if (!w) return; // hidden (e.g. the panel orb while the panel is closed)
    var gl = o.gl;
    if (o.canvas.width !== w) { o.canvas.width = o.canvas.height = w; gl.viewport(0, 0, w, w); }
    var state = o.el.dataset.state;
    var thinking = state === 'thinking';
    var listening = state === 'listening' || state === 'speaking'; // speaking: the answer just arrived
    o.clock += dt;
    o.speed += ((thinking ? 1.6 : listening ? 0.6 : 0.25) - o.speed) * Math.min(1, dt * 2.5); // ease, never jump
    o.flow += o.speed * dt;
    var ms = o.clock * 1000;
    var level = listening ? 0.1 + 0.35 * Math.abs(Math.sin(ms / 140) * Math.sin(ms / 53 + 1)) : thinking ? 0.1 + 0.35 * Math.abs(Math.sin(ms / 140) * Math.sin(ms / 53 + 1)) : 0.08 * (0.5 + 0.5 * Math.sin(ms / 900));
    gl.uniform1f(o.uFlow, o.flow);
    gl.uniform1f(o.uLevel, level);
    gl.uniform2f(o.uRes, w, w);
    gl.clearColor(0, 0, 0, 0);
    gl.clear(gl.COLOR_BUFFER_BIT);
    gl.drawArrays(gl.TRIANGLES, 0, 3);
    o.el.classList.add('live');
  }

  var reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
  var orbs = [].map.call(document.querySelectorAll('.orb'), setup).filter(Boolean);
  // Orbs added later (the chat's "thinking" bubble). remove() frees the WebGL context: browsers allow only a few.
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
    }
  };
  if (reduced) {
    orbs.forEach(function (o) { draw(o, 0); });
    // the panel orbs are hidden at load, so paint them when the panel opens
    document.addEventListener('click', function () { setTimeout(function () { orbs.forEach(function (o) { draw(o, 0); }); }, 0); });
    return;
  }
  var last = 0;
  requestAnimationFrame(function frame(now) {
    requestAnimationFrame(frame);
    if (!orbs.length) return;
    if (last && now - last < 33) return; // ~30 fps is plenty for a slow orb and spares phone batteries
    var dt = last ? Math.min((now - last) / 1000, 0.1) : 0;
    last = now;
    orbs.forEach(function (o) { draw(o, dt); });
  });
})();
