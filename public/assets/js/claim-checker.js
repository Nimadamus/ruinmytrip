/* The claim checker: every answer is worked out on the server (rmt_claim_result() in
   app/claim_checker.php). This swaps the result in place when a choice changes, shows the questions
   that go with it, and prints. Without it the form is an ordinary GET form. */
(function () {
  'use strict';
  var root = document.querySelector('[data-cc]');
  if (!root || !window.fetch || !window.DOMParser) return;
  var form = root.querySelector('[data-cc-form]'), turn = 0;

  function address() {
    return form.getAttribute('action') + '?' + new URLSearchParams(new FormData(form)).toString();
  }
  function update(scroll) {
    var mine = ++turn, to = address();
    fetch(to, { headers: { Accept: 'text/html' } }).then(function (r) {
      if (!r.ok) throw new Error(r.status);
      return r.text();
    }).then(function (html) {
      if (mine !== turn) return;                       // a newer choice is already on its way
      var page = new DOMParser().parseFromString(html, 'text/html');
      var now = page.querySelector('[data-cc-result]');
      if (!now) throw new Error('no result');
      page.querySelectorAll('[data-cc-q]').forEach(function (q) {
        var here = form.querySelector('[data-cc-q="' + q.getAttribute('data-cc-q') + '"]');
        here.hidden = q.hidden;
        here.querySelector('select').disabled = q.hidden;
        here.querySelector('select').value = q.querySelector('select').value;
      });
      root.querySelector('[data-cc-result]').replaceWith(document.importNode(now, true));
      history.replaceState(null, '', to);
      if (scroll) root.querySelector('[data-cc-result]').scrollIntoView({ behavior: 'smooth' });
    }).catch(function () { if (mine === turn) location.href = to; });
  }
  form.addEventListener('change', function () { update(false); });
  form.addEventListener('submit', function (e) { e.preventDefault(); update(true); });
  root.addEventListener('click', function (e) { if (e.target.closest('[data-cc-print]')) window.print(); });
})();
