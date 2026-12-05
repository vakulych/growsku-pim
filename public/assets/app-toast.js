/* SKAY toast helper — подключить после app.js */
(function () {
  window.toast = function (msg, type) {
    var box = document.getElementById('toasts');
    if (!box) { box = document.createElement('div'); box.id = 'toasts'; document.body.appendChild(box); }
    var t = document.createElement('div');
    t.className = 'toast' + (type ? ' ' + type : '');
    t.textContent = msg;
    box.appendChild(t);
    setTimeout(function () { t.classList.add('out'); setTimeout(function () { t.remove(); }, 260); }, 2800);
  };

  // Скелетоны: добавляй класс skeleton элементам при старте fetch, снимай после
  window.skeletonize = function (el, on) {
    if (!el) return;
    if (on) { el.classList.add('skeleton'); }
    else { el.classList.remove('skeleton'); }
  };
})();
