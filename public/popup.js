// Shows the first blood request or important notice this device has not seen, once; requests come first, notices on the next page. What was seen stays on the device.
(function () {
  var KEY = 'dis-notices', seen;
  try { seen = JSON.parse(localStorage.getItem(KEY) || '[]'); } catch (e) { return; } // nothing can be remembered: a popup on every page would be worse than none
  if (!Array.isArray(seen)) seen = [];
  function save(ids) {
    seen = seen.concat(ids).filter(function (id, i, all) { return all.indexOf(id) === i; }).slice(-50);
    try { localStorage.setItem(KEY, JSON.stringify(seen)); return true; } catch (e) { return false; }
  }
  var page = document.querySelector('[data-notice-page]');
  if (page) { save([page.dataset.noticePage]); return; }
  var fresh = Array.from(document.querySelectorAll('dialog[data-notice]')).filter(function (d) { return seen.indexOf(d.dataset.notice) < 0 && +d.dataset.until * 1000 > Date.now(); }); // a page saved for offline use can hold ended ones
  if (fresh.length) { var blood = fresh[0].dataset.notice[0] === 'b'; fresh = fresh.filter(function (d) { return (d.dataset.notice[0] === 'b') === blood; }); }
  if (!fresh.length || !fresh[0].showModal || !save(fresh.map(function (d) { return d.dataset.notice; }))) return;
  if (fresh.length > 1) {
    var more = fresh[0].querySelector('.more');
    more.firstElementChild.textContent = more.dataset.more.replace('{n}', fresh.length);
    more.style.display = '';
  }
  fresh[0].showModal();
})();
