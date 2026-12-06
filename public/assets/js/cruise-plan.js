(function () {
  var root = document.querySelector('[data-cp]');
  if (!root) return;
  var key = root.getAttribute('data-cp-key');
  var boxes = root.querySelectorAll('[data-cp-item]');
  var saved = {};
  try { saved = JSON.parse(localStorage.getItem(key) || '{}') || {}; } catch (e) { saved = {}; }
  var out = root.querySelector('[data-cp-count]');
  function show() {
    var n = 0;
    boxes.forEach(function (b) { if (b.checked) n++; });
    if (out) out.textContent = n + ' of ' + boxes.length + ' done';
  }
  boxes.forEach(function (b) {
    b.checked = !!saved[b.getAttribute('data-cp-item')];
    b.addEventListener('change', function () {
      saved[b.getAttribute('data-cp-item')] = b.checked;
      try { localStorage.setItem(key, JSON.stringify(saved)); } catch (e) {}
      show();
    });
  });
  show();
})();
