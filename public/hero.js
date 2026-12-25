// Home hero: blends to the next photo every 7 s, and makes the header solid once the page scrolls.
(function () {
  var header = document.querySelector('.site-header');
  function onScroll() { header.classList.toggle('at-top', window.scrollY < 8); }
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  var photos = document.querySelectorAll('.hero-bg figure');
  var button = document.querySelector('.hero-pause');
  if (photos.length < 2 || !button) return;
  var at = 0, timer = null, pauseLabel = button.getAttribute('aria-label');
  function next() {
    var to = (at + 1) % photos.length;
    photos[to].querySelector('img').decode().then(function () { // a photo that is not ready never replaces one that is
      photos[at].classList.remove('on');
      photos[to].classList.add('on');
      at = to;
    }, function () {});
  }
  function play(on) {
    clearInterval(timer);
    timer = on ? setInterval(next, 7000) : null;
    button.classList.toggle('paused', !on);
    button.setAttribute('aria-label', on ? pauseLabel : button.dataset.play);
  }
  button.hidden = false;
  button.addEventListener('click', function () { if (!timer) next(); play(!timer); });
  play(!matchMedia('(prefers-reduced-motion: reduce)').matches);
})();
