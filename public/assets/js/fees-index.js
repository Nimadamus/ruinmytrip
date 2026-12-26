/* The 2027 travel fees index: reprices, filters, sorts and compares the rows already on the page.
   The sums mirror rmt_tfi_cost(), rmt_tfi_range(), rmt_tfi_sorted() and rmt_tfi_say() in
   app/fees_index.php. Without this file the same forms work as ordinary GET requests. */
(function () {
  'use strict';
  var root = document.querySelector('[data-fi]');
  if (!root) return;
  var form = root.querySelector('[data-fi-form]'), vs = root.querySelector('[data-fi-vs]'), pick = root.querySelector('[data-fi-pick]');
  var body = root.querySelector('.fi-t tbody'), types = ['tax2027', 'ushotel', 'cruise', 'port'], byId = {};
  var rows = Array.prototype.map.call(body.rows, function (tr) {
    var r = JSON.parse(tr.getAttribute('data-row'));
    r.tr = tr; r.rate = tr.querySelector('.fi-c-rate b').textContent;
    return byId[tr.id] = r;
  });

  function trip() {
    var t = {};
    ['adults', 'kids', 'nights', 'price'].forEach(function (k) {
      var i = form.elements[k], v = Math.floor(Number(i.value));
      t[k] = i.value === '' || !isFinite(v) ? Number(i.defaultValue) : Math.min(+i.max, Math.max(+i.min, v));
    });
    return t;
  }
  function cost(r, t) {
    var people = t.adults + (r.kids ? t.kids : 0);
    var all = r.opts.map(function (o) {
      if (o.minpp && t.price / (t.adults + t.kids) < o.minpp) return 0;
      var n = o.once ? 1 : (o.cap ? Math.min(t.nights, o.cap) : t.nights);
      return n * (o.pct / 100 * t.price + o.pp * people + (o.room || 0));
    });
    return [Math.min.apply(null, all), Math.max.apply(null, all)];
  }
  function whole(v) { return Math.floor(v + 0.5); }
  function money(v) { return '$' + whole(v).toLocaleString('en-US'); }
  function range(c) { var a = money(c[0]), b = money(c[1]); return a === b ? a : a + ' to ' + b; }
  function many(n, one, more) { return n + ' ' + (n === 1 ? one : more); }
  function say(a, b) {
    var x = whole(a.cost[1]) - whole(b.cost[1]);
    if (a === b) return 'Pick two different rows to compare them.';
    if (!x) return a.place + ' and ' + b.place + ' come to the same amount at their highest rate.';
    return (x > 0 ? a : b).place + ' adds ' + money(Math.abs(x)) + ' more than ' + (x > 0 ? b : a).place + ', each at its highest rate.';
  }
  function compare() {
    ['a', 'b'].forEach(function (n) {
      var r = byId[vs.elements[n].value];
      vs.querySelector('[data-fi-out="' + n + '"]').textContent = range(r.cost);
      vs.querySelector('[data-fi-rate="' + n + '"]').textContent = r.rate;
      form.elements[n].value = r.tr.id;
    });
    vs.querySelector('[data-fi-say]').textContent = say(byId[vs.elements.a.value], byId[vs.elements.b.value]);
  }
  function text(a, b) { return a.place.localeCompare(b.place, 'en'); }
  function order() {
    var how = pick.elements.sort.value, type = pick.elements.type.value;
    var high = function (a, b) { return b.cost[1] - a.cost[1] || b.cost[0] - a.cost[0] || text(a, b); };
    var by = {
      high: high,
      low: function (a, b) { return a.cost[0] - b.cost[0] || a.cost[1] - b.cost[1] || text(a, b); },
      place: text,
      date: function (a, b) { return a.sort < b.sort ? -1 : a.sort > b.sort ? 1 : text(a, b); },
      type: function (a, b) { return types.indexOf(a.type) - types.indexOf(b.type) || high(a, b); }
    }[how];
    rows.slice().sort(by).forEach(function (r) { r.tr.hidden = type !== '' && type !== r.type; body.appendChild(r.tr); });
    var on = { place: ['place', 'ascending'], date: ['date', 'ascending'], high: ['high', 'descending'], low: ['high', 'ascending'] }[how];
    root.querySelectorAll('.fi-t [data-sort]').forEach(function (b) {
      if (on && b.getAttribute('data-sort') === on[0]) b.parentNode.setAttribute('aria-sort', on[1]);
      else b.parentNode.removeAttribute('aria-sort');
    });
  }
  function price() {
    var t = trip(), top = 1;
    rows.forEach(function (r) { r.cost = cost(r, t); top = Math.max(top, r.cost[1]); });
    rows.forEach(function (r) {
      r.tr.querySelector('[data-cost]').textContent = range(r.cost);
      r.tr.querySelector('[data-bar]').style.width = (100 * r.cost[1] / top).toFixed(1) + '%';
    });
    root.querySelector('[data-fi-party]').textContent = many(t.adults, 'adult', 'adults') + (t.kids ? ' and ' + many(t.kids, 'child', 'children') : '') + ', ' + many(t.nights, 'night', 'nights');
    root.querySelector('[data-fi-price]').textContent = t.price.toLocaleString('en-US');
    compare();
  }
  form.addEventListener('input', price);
  form.addEventListener('change', function () { price(); order(); });
  form.addEventListener('submit', function (e) {
    e.preventDefault(); price(); order();
    document.getElementById('table').scrollIntoView({ behavior: 'smooth' });
  });
  vs.addEventListener('change', compare);
  vs.addEventListener('submit', function (e) { e.preventDefault(); compare(); });
  pick.addEventListener('change', order);
  pick.addEventListener('submit', function (e) { e.preventDefault(); order(); });
  root.querySelector('.fi-t thead').addEventListener('click', function (e) {
    var b = e.target.closest('[data-sort]');
    if (!b) return;
    var s = pick.elements.sort, k = b.getAttribute('data-sort');
    s.value = k === 'high' && s.value === 'high' ? 'low' : k;
    order();
  });
  price(); order();
})();
