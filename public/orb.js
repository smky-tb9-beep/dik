// Lehar: live 3D glass orb in plain WebGL (glass shell, moving liquid, gold thread, core light).
// The app draws the same orb from mobile/shaders/lehar.frag: change both together.
// data-state = listening | thinking | speaking, none = idle. Without WebGL the still image from style.css stays.
// Exposes window.DisOrb = { add, remove, setAudio }. Reduced motion: one still frame.
(function () {
  var FRAG = `
precision highp float;
varying vec2 v;
uniform vec4 uW;      // weights: idle, listening, thinking, speaking
uniform vec4 uPh;     // running phase of each state
uniform vec2 uTilt;   // pointer tilt
uniform float uLevel, uPx, uTap;

const vec3 AX = vec3(.95,.72,.95);
const vec3 GOLD = vec3(.86,.65,.29);

mat3 rotX(float a){float c=cos(a),s=sin(a);return mat3(1.,0.,0.,0.,c,s,0.,-s,c);}
mat3 rotY(float a){float c=cos(a),s=sin(a);return mat3(c,0.,-s,0.,1.,0.,s,0.,c);}
mat2 rot(float a){float c=cos(a),s=sin(a);return mat2(c,s,-s,c);}

// Photo-studio surroundings: soft key light upper left, strip light right, dark cards for contrast.
float studio(vec3 d){
  float e=.62+.3*d.y;
  e+=1.1*smoothstep(.72,.9,dot(d,normalize(vec3(-.55,.65,.55))));
  e+=.6*smoothstep(.9,.97,dot(d,normalize(vec3(.85,.15,.45))));
  e-=.42*smoothstep(.55,.9,dot(d,normalize(vec3(.25,-.55,.8))));
  e-=.35*smoothstep(.7,.95,dot(d,normalize(vec3(-.9,-.1,.2))));
  return max(e,.08);
}
// Marbled streaks seen through moving liquid.
float marble(vec3 d){
  float s=sin(d.x*4.2+d.y*5.+1.7*sin(d.z*3.4+d.x*2.6)+.8);
  return .5+.5*smoothstep(-.75,.75,s)*2.-.5;
}
// distance to an ellipsoid along a ray, x = near, y = far, x > y on a miss
vec2 ell(vec3 o,vec3 d,vec3 ax){
  o/=ax;d/=ax;float a=dot(d,d),b=dot(o,d),c=dot(o,o)-1.,h=b*b-a*c;
  if(h<0.)return vec2(1.,-1.);h=sqrt(h);return vec2(-b-h,-b+h)/a;
}
void over(inout vec4 acc,vec3 c,float a){a=clamp(a,0.,1.);acc.rgb+=(1.-acc.a)*a*c;acc.a+=(1.-acc.a)*a;}

/* ---------- pool: listening, thinking, speaking ---------- */
float height(vec2 p){
  float r=length(p),edge=smoothstep(.97,.6,r);
  float l=(.05+.06*uLevel)*cos(r*17.+uPh.y)*edge*smoothstep(0.,.25,r)-.2*exp(-r*r*20.);
  float arm=sin(3.*atan(p.y,p.x)+8.*log(r+.12)-uPh.z);
  float t=-.34*exp(-r*r*6.)+.105*(arm+.4*arm*arm)*edge*smoothstep(.0,.35,r);
  float bend=p.y*8.5+1.9*sin(p.x*2.7-uPh.w);
  float s=(.105+.05*uLevel)*(sin(bend)+.30*sin(bend*2.+1.1))*edge;
  return .07-uW.x*1.1+uW.y*l+uW.z*t+uW.w*s;
}
vec3 hnorm(vec2 p){
  float e=.008;
  return normalize(vec3(height(p-vec2(e,0.))-height(p+vec2(e,0.)),2.*e,height(p-vec2(0.,e))-height(p+vec2(0.,e))));
}
vec4 pool(vec3 o,vec3 d,mat3 toWorld){
  vec4 acc=vec4(0.);
  vec2 T=ell(o,d,AX);if(T.x>T.y)return acc;
  vec3 deep=uW.y*vec3(.01,.25,.36)+uW.z*vec3(.42,.17,.02)+uW.w*vec3(.0,.30,.24)+uW.x*vec3(.01,.25,.18);
  vec3 mid =uW.y*vec3(.03,.60,.74)+uW.z*vec3(.93,.57,.07)+uW.w*vec3(.10,.74,.60)+uW.x*vec3(.06,.62,.44);
  vec3 lite=uW.y*vec3(.66,.93,.98)+uW.z*vec3(1.,.88,.55)+uW.w*vec3(.74,.98,.91)+uW.x*vec3(.6,.95,.86);
  vec3 p=o+d*T.x;float t=T.x;bool wall=p.y<height(p.xz);vec3 n;
  if(wall)n=normalize(p/(AX*AX));
  else{
    float dt=(T.y-T.x)/44.;bool hit=false;
    for(int i=0;i<44;i++){t+=dt;p=o+d*t;if(p.y<height(p.xz)){hit=true;break;}}
    if(!hit)return acc;
    float a=t-dt,b=t;
    for(int i=0;i<6;i++){t=.5*(a+b);p=o+d*t;if(p.y<height(p.xz))b=t;else a=t;}
    n=hnorm(p.xz);
  }
  float r=length(p.xz);
  // light bends into the liquid, then leaves through the bowl or the underside of the surface
  vec3 rd=refract(d,n,.75);
  float L=max(ell(p,rd,AX).y,0.);vec3 q=p+rd*L,m=-normalize(q/(AX*AX));
  if(wall){
    float st=L/18.,s=0.;
    for(int i=0;i<18;i++){s+=st;vec3 w=p+rd*s;if(s>.05&&w.y>height(w.xz)){L=s;q=w;m=-hnorm(w.xz);break;}}
  }
  vec3 back=reflect(rd,m);
  float inside=studio(toWorld*back),through=studio(toWorld*normalize(mix(rd,-m,.45)));
  float ab=1.-exp(-L*1.25);
  vec3 c=mix(lite,mid,smoothstep(.12,.72,ab));
  c=mix(c,deep,smoothstep(.62,1.,ab)*.62);
  float mb=marble(back+.6*n);
  c*=.50+.26*min(through,1.3)+.16*min(inside,1.3)+.34*mb;
  c=mix(c,deep*(.7+.5*mb),.42*(1.-mb)*smoothstep(.2,.8,ab));
  if(wall)c=mix(c,mid*1.12,.30+.35*smoothstep(.55,.0,abs(p.x))*smoothstep(-.6,.0,p.y));
  if(!wall)c*=clamp(.92+1.7*(p.y-.05+uW.x*1.1),.62,1.25);
  c=mix(c,deep*.9,.55*smoothstep(.55,.95,1.-abs(dot(n,d)))*(wall?1.:.5));
  c+=lite*.10*min(pow(inside*.6,3.),1.6);
  float F=.03+.97*pow(1.-abs(dot(n,d)),5.);
  c+=F*studio(toWorld*reflect(d,n))*.55;
  float spec=pow(max(dot(toWorld*reflect(d,n),normalize(vec3(-.45,.7,.55))),0.),60.);
  c+=spec*.7;
  if(!wall){
    // emerald streak inside the gold spiral keeps thinking tied to the brand colour
    float arm=sin(3.*atan(p.z,p.x)+8.*log(r+.12)-uPh.z+2.6);
    float arm1=sin(atan(p.z,p.x)+2.667*log(r+.12)-uPh.z/3.+.6);
    c=mix(c,vec3(.03,.36,.22)*(.6+.6*inside),uW.z*.8*smoothstep(.86,.98,arm)*smoothstep(-.2,.5,arm1)*smoothstep(.2,.34,r)*smoothstep(.75,.5,r));
    // gold rings float on the ripples
    float k=uPx*1.3,breath=.018*sin(uPh.y*.5)+.03*uLevel;
    float ring=smoothstep(.010+k,.006,abs(r-.29-breath))+smoothstep(.010+k,.006,abs(r-.57-breath));
    c=mix(c,GOLD*(.55+.75*studio(toWorld*reflect(d,normalize(n+vec3(p.x,0.,p.z))))),clamp(ring,0.,1.)*uW.y);
    // core light
    vec2 g=p.xz;g.x*=.72+.28*(1.-uW.w);
    float core=exp(-dot(g,g)*(uW.w>.5?9.:22.))*(uW.y*.9+uW.z*1.15+uW.w*(1.+.4*uLevel));
    c=mix(c,mix(lite,vec3(1.),.55),clamp(core,0.,1.));
  }else{
    float line=abs(p.y-height(p.xz));
    c=mix(c,lite,.55*smoothstep(.035,.0,line));
  }
  over(acc,c,mix(.60,.97,smoothstep(.0,.6,ab)));
  return acc;
}

/* ---------- ribbons: idle ---------- */
// Swirl space: straight bands along x become S-curves through the sphere.
vec3 swirl(vec3 p){
  float r=length(p.xy);
  p.xy=rot(.16-1.45*r*r+.08*sin(uPh.x*.7)-p.z*.22)*p.xy;
  return p;
}
float band(vec3 q,vec2 c,float tw,vec2 s){
  vec2 w=vec2(q.y-c.x,q.z-c.y);
  w=rot(tw)*w;
  vec2 e=abs(w)-s;
  return length(max(e,0.))+min(max(e.x,e.y),0.)-.018;
}
vec2 ribbons(vec3 p){
  vec3 q=swirl(p);
  float f=sqrt(max(.0,.80-dot(p.xy,p.xy)));
  float a=q.x*1.5+.22*sin(uPh.x+q.x*2.);
  vec2 res=vec2(band(q,vec2(.0,.10*f),a*.55+.25,vec2(.20,.028)),1.);
  float b=min(band(q,vec2(.33,.66*f),.6+a*.8,vec2(.095,.016)),band(vec3(-q.x,-q.y,q.z),vec2(.33,.66*f),.6+a*.8,vec2(.095,.016)));
  if(b<res.x)res=vec2(b,2.);
  float g=min(band(q,vec2(.43,-.25*f),-.45+a*.8,vec2(.15,.018)),band(vec3(-q.x,-q.y,q.z),vec2(.43,-.25*f),-.45+a*.8,vec2(.15,.018)));
  if(g<res.x)res=vec2(g,3.);
  float w=length(vec2(q.y-.10*sin(q.x*2.2+.4),q.z-.86*f))-.011-uPx*.35;
  if(w<res.x)res=vec2(w,4.);
  return res;
}
vec4 idle(vec3 o,vec3 d,mat3 toWorld){
  vec4 acc=vec4(0.);
  vec2 T=ell(o,d,vec3(.965));if(T.x>T.y)return acc;
  float t=T.x+.002;bool out_=true;
  for(int i=0;i<150;i++){
    if(t>T.y||acc.a>.985)break;
    vec3 p=o+d*t;vec2 h=ribbons(p);
    if(h.x<.003&&out_){
      out_=false;
      vec2 e=vec2(.004,0.);
      vec3 n=normalize(vec3(ribbons(p+e.xyy).x-ribbons(p-e.xyy).x,ribbons(p+e.yxy).x-ribbons(p-e.yxy).x,ribbons(p+e.yyx).x-ribbons(p-e.yyx).x));
      vec3 R=toWorld*reflect(d,n);float fr=pow(1.-abs(dot(n,d)),3.);
      float li=studio(R),tr=studio(toWorld*normalize(refract(d,n,.7)-n*.5));
      float mb=marble(R*.7+n*.8+p*.6);vec3 c;float al;
      if(h.y>3.5){c=GOLD*(.5+.8*li);al=1.;}
      else if(h.y>2.5){c=mix(vec3(.04,.60,.40),vec3(.50,.90,.70),smoothstep(.5,1.5,tr))*(.42+.32*tr+.42*mb);al=.55+.35*fr;}
      else if(h.y>1.5){c=mix(vec3(.24,.76,.64),vec3(.68,.98,.90),smoothstep(.35,1.1,li))*(.62+.22*tr+.30*mb);al=.66+.3*fr;}
      else{c=mix(vec3(.01,.22,.16),vec3(.03,.50,.35),smoothstep(.35,1.2,tr))*(.45+.35*li+.55*mb);al=.86;}
      c=mix(c,c*.45,fr*.5*step(h.y,3.5));
      c+=.30*pow(max(dot(R,normalize(vec3(-.45,.7,.55))),0.),24.);
      over(acc,c,al);
      t+=.02;
    }else{if(h.x>.004)out_=true;t+=max(abs(h.x)*.45,.005);}
  }
  return acc;
}

void main(){
  vec2 uv=v*1.03;float rr=length(uv);
  float cover=smoothstep(1.+uPx,1.-uPx,rr);
  if(cover<=0.){gl_FragColor=vec4(0.);return;}
  float z=sqrt(max(0.,1.-rr*rr));
  vec3 N=vec3(uv,z);
  vec3 o=vec3(uv*(1.-.05*z),2.),d=vec3(0.,0.,-1.);
  vec4 acc=vec4(0.);
  // front glass: slim bright rim, window reflection, crisp highlight (stays with the light, not the liquid)
  vec2 h=uv-uTilt*vec2(-.05,.05);
  float win=smoothstep(.0,.05,h.x+.72+.10*h.y)*smoothstep(-.26,-.33,h.x-.28*h.y)*smoothstep(.10,.18,h.y)*smoothstep(.70,.60,length(h));
  float dot1=smoothstep(.040,.022,length((h-vec2(-.53,.50))*vec2(1.,1.15)));
  float arc=smoothstep(.02,.0,abs(rr-.955))*smoothstep(.1,.9,dot(normalize(uv+1e-4),normalize(vec2(.6,-.75))));
  over(acc,vec3(1.),win*.27+dot1*.96+arc*.55);
  float fres=pow(1.-z,2.6);
  over(acc,vec3(.70,.80,.81)*(.75+.4*N.y),fres*.62);
  // liquid
  if(uW.x>.004){
    mat3 m=rotX(uTilt.y*.35)*rotY(uTilt.x*.45+.16*sin(uPh.x*.5));
    vec4 c=idle(o*m,d*m,m);c*=smoothstep(0.,1.,uW.x);
    acc+=(1.-acc.a)*c;
  }
  if(uW.x<.996){
    mat3 m=rotX(.72+uTilt.y*.22)*rotY(uTilt.x*.5);
    vec4 c=pool(o*m,d*m,m);c*=smoothstep(0.,.7,1.-uW.x);
    acc+=(1.-acc.a)*c;
  }
  // back glass
  over(acc,vec3(.80,.85,.87),.16+.20*smoothstep(.2,-1.,uv.y)+.25*fres);
  acc.rgb+=uTap*.16*acc.a*(1.-rr*.6);
  gl_FragColor=vec4(min(acc.rgb,vec3(acc.a)),acc.a)*cover;
}`;
  var VERT = 'attribute vec2 a;varying vec2 v;void main(){v=a;gl_Position=vec4(a,0.,1.);}';
  var STATES = ['idle', 'listening', 'thinking', 'speaking'], SPEED = [0.55, 3.2, 2.1, 2.3];
  var audioTarget = 0, audioSmooth = 0;

  function setup(el) {
    var canvas = document.createElement('canvas');
    var gl = canvas.getContext('webgl', { alpha: true, premultipliedAlpha: true });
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
    var a = gl.getAttribLocation(prog, 'a');
    gl.enableVertexAttribArray(a);
    gl.vertexAttribPointer(a, 2, gl.FLOAT, false, 0, 0);
    el.appendChild(canvas);
    var u = {};
    ['uW', 'uPh', 'uTilt', 'uLevel', 'uPx', 'uTap'].forEach(function (n) { u[n] = gl.getUniformLocation(prog, n); });
    var now = el.dataset.state || 'idle';
    var o = {
      el: el, canvas: canvas, gl: gl, u: u, ph: [0, 0, 0, 0], tilt: [0, 0], aim: [0, 0], tap: 0, level: 0,
      w: STATES.map(function (s) { return s === now ? 1 : 0; })
    };
    if (el.classList.contains('orb-lg')) {
      var area = el.closest('.ask-welcome') || el;
      area.addEventListener('pointermove', function (e) {
        var r = el.getBoundingClientRect();
        if (!r.width) return;
        o.aim = [(e.clientX - r.left - r.width / 2) / (r.width * 1.4), (e.clientY - r.top - r.height / 2) / (r.height * 1.4)]
          .map(function (x) { return Math.max(-1, Math.min(1, x)); });
      });
      area.addEventListener('pointerleave', function () { o.aim = [0, 0]; });
      el.addEventListener('pointerdown', function () { o.tap = 1; });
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
    // twice the screen size, scaled down, keeps the gold line and ribbon edges smooth
    var px = Math.round(o.el.clientWidth * Math.min(window.devicePixelRatio || 1, 2) * 2);
    if (!px) return;
    var gl = o.gl, u = o.u, state = o.el.dataset.state || 'idle', i;
    if (o.canvas.width !== px) { o.canvas.width = o.canvas.height = px; gl.viewport(0, 0, px, px); }
    var k = reduced ? 1 : 1 - Math.exp(-dt * 4.2);
    for (i = 0; i < 4; i++) {
      o.w[i] += ((STATES[i] === state ? 1 : 0) - o.w[i]) * k;
      o.ph[i] += SPEED[i] * dt;
    }
    for (i = 0; i < 2; i++) o.tilt[i] += (o.aim[i] - o.tilt[i]) * Math.min(1, dt * 5);
    // the microphone moves the ripples; there is no level for spoken replies, so those get a gentle rhythm
    var level = state === 'listening' ? audioSmooth : state === 'speaking' ? 0.3 + 0.2 * Math.sin(o.ph[3] * 2.3) : 0;
    o.level += (level - o.level) * Math.min(1, dt * 9);
    o.tap = Math.max(0, o.tap - dt * 2.4);
    gl.uniform4fv(u.uW, o.w);
    gl.uniform4fv(u.uPh, o.ph);
    gl.uniform2fv(u.uTilt, o.tilt);
    gl.uniform1f(u.uLevel, o.level);
    gl.uniform1f(u.uPx, 2.06 / px);
    gl.uniform1f(u.uTap, o.tap);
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
    // about 30 frames a second: smooth at these sizes, and easy on a phone battery
    if (!orbs.length || now - last < 30) return;
    var dt = last ? Math.min((now - last) / 1000, 0.05) : 0;
    last = now;
    audioSmooth += (audioTarget - audioSmooth) * Math.min(1, dt * 16.0);
    orbs.forEach(function (o) { draw(o, dt); });
  });
})();
