document.addEventListener('DOMContentLoaded', function () {

  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // --- sticky nav shadow on scroll ---
  var nav = document.getElementById('nav');
  if (nav) {
    var onScroll = function () {
      if (window.scrollY > 8) nav.classList.add('scrolled');
      else nav.classList.remove('scrolled');
    };
    document.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }

  // --- scroll reveal ---
  var revealEls = document.querySelectorAll('.reveal');
  if ('IntersectionObserver' in window && revealEls.length) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          io.unobserve(entry.target);
        }
      });
    }, { threshold: 0.15, rootMargin: '0px 0px -40px 0px' });
    revealEls.forEach(function (el) { io.observe(el); });
  } else {
    revealEls.forEach(function (el) { el.classList.add('is-visible'); });
  }

  // --- count-up numbers ---
  var counters = document.querySelectorAll('.count');
  if ('IntersectionObserver' in window && counters.length) {
    var cio = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        var el = entry.target;
        var target = parseInt(el.getAttribute('data-count'), 10) || 0;
        var suffix = el.getAttribute('data-suffix') || '';
        var duration = 900;
        var startTime = null;
        function step(ts) {
          if (!startTime) startTime = ts;
          var progress = Math.min((ts - startTime) / duration, 1);
          el.textContent = Math.round(target * progress) + suffix;
          if (progress < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
        cio.unobserve(el);
      });
    }, { threshold: 0.6 });
    counters.forEach(function (el) { cio.observe(el); });
  }

  // --- subtle mouse parallax on the hero app mockup ---
  var visual = document.querySelector('.hero-visual');
  var manifest = document.querySelector('.manifest');
  if (visual && manifest && !reduceMotion && window.matchMedia('(min-width: 961px)').matches) {
    visual.addEventListener('mousemove', function (e) {
      var rect = visual.getBoundingClientRect();
      var x = (e.clientX - rect.left) / rect.width - 0.5;
      var y = (e.clientY - rect.top) / rect.height - 0.5;
      manifest.style.transform = 'perspective(1100px) rotateY(' + (-6 + x * 8) + 'deg) rotateX(' + (2 - y * 6) + 'deg)';
    });
    visual.addEventListener('mouseleave', function () {
      manifest.style.transform = '';
    });
  }

  // --- lead form submit ---
  var form = document.getElementById('lead-form');
  var status = document.getElementById('lead-status');
  var success = document.getElementById('form-success');
  if (!form) return;

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var btn = form.querySelector('button[type="submit"]');
    var data = new FormData(form);

    status.textContent = '';
    status.className = 'lead-status';
    btn.disabled = true;
    var originalLabel = btn.textContent;
    btn.textContent = 'Отправляем…';

    fetch(window.location.pathname, {
      method: 'POST',
      body: data,
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
      .then(function (res) { return res.json().then(function (json) { return { ok: res.ok, json: json }; }); })
      .then(function (result) {
        if (result.ok && result.json && result.json.ok) {
          form.reset();
          if (success) success.classList.add('show');
        } else {
          status.textContent = (result.json && result.json.error) || 'Не получилось отправить, попробуйте ещё раз.';
          status.className = 'lead-status err';
        }
      })
      .catch(function () {
        status.textContent = 'Не получилось отправить, проверьте соединение и попробуйте ещё раз.';
        status.className = 'lead-status err';
      })
      .finally(function () {
        btn.disabled = false;
        btn.textContent = originalLabel;
      });
  });
});
