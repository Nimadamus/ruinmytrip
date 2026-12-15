(() => {
  const box = document.querySelector('[data-trip-budget]');
  if (!box) return;
  const form = box.closest('form');
  const from = form.querySelector('[name=date_from]');
  const to = form.querySelector('[name=date_to]');
  const people = box.querySelector('[data-people]');
  const costs = Array.from(box.querySelectorAll('[data-cost]'));
  const out = box.querySelector('output');
  const format = new Intl.NumberFormat('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
  const money = cents => format.format(cents / 100);
  function update() {
    const nights = (to.valueAsNumber - from.valueAsNumber) / 86400000;
    const n = people.valueAsNumber;
    if (!Number.isFinite(nights) || nights < 0) {
      out.textContent = 'Choose arrival and departure dates above to calculate costs.';
      return;
    }
    if (!people.validity.valid || !Number.isInteger(n)) {
      out.textContent = 'Enter 1 to 100 travelers.';
      return;
    }
    const amounts = {};
    for (const input of costs) {
      if (!input.validity.valid) {
        out.textContent = 'Use amounts from 0 to 100,000,000 with up to two decimal places.';
        return;
      }
      amounts[input.dataset.cost] = Math.round(Number(input.value) * 100);
    }
    const {stay, daily, travel, shared, limit} = amounts;
    const total = nights * stay + shared + n * (travel + daily * (nights + 1));
    if (!Number.isSafeInteger(total)) {
      out.textContent = 'Check the trip length and amounts.';
      return;
    }
    const delta = limit * n - total;
    const balance = box.querySelector('[data-cost=limit]').value === '' ? '' :
      delta === 0 ? 'Right on budget.' : money(Math.abs(delta) / n) + (delta < 0 ? ' over' : ' under') + ' budget per person.';
    out.textContent = [nights === 0 ? 'Day trip' : (nights + 1) + ' days · ' + nights + (nights === 1 ? ' night' : ' nights'),
      money(total / n) + ' per person', money(total) + ' total', balance].filter(Boolean).join('\n');
  }
  for (const el of [from, to, box]) {
    el.addEventListener('input', update);
    el.addEventListener('change', update);
  }
  box.querySelector('[data-clear-budget]').addEventListener('click', () => {
    costs.forEach(input => { input.value = ''; });
    update();
    costs[0].focus();
  });
  box.hidden = false;
  update();
})();
