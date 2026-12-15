(() => {
  const reveal = document.querySelector('[data-show-password]');
  if (reveal) {
    const password = reveal.closest('form').querySelector('input[name=password]');
    const toggle = reveal.querySelector('input');
    password.after(reveal);
    reveal.hidden = false;
    toggle.checked = false;
    toggle.addEventListener('change', () => {
      password.type = toggle.checked ? 'text' : 'password';
    });
  }
  const buddySearch = document.querySelector('[data-buddy-search]');
  if (buddySearch) {
    const {from, to} = buddySearch.elements;
    const sync = () => { to.min = from.value; };
    from.addEventListener('input', sync);
    sync();
  }
  const filters = document.querySelector('[data-meet-filter]');
  if (filters) {
    const cards = Array.from(document.querySelectorAll('[data-meet-city]'));
    const city = filters.querySelector('select');
    const [from, to] = filters.querySelectorAll('input');
    const status = filters.querySelector('output');
    const fallback = filters.querySelector('[data-buddy-fallback]');
    const link = fallback.querySelector('a');
    const search = new URL(link.href);
    const names = new Set(cards.map(card => card.dataset.meetCity).filter(Boolean));
    Array.from(names).sort().forEach(name => city.add(new Option(name, name)));
    function update() {
      const invalid = from.value && to.value && from.value > to.value;
      let count = 0;
      for (const card of cards) {
        const {meetCity, first, last} = card.dataset;
        card.hidden = Boolean(!invalid && ((city.value && city.value !== meetCity) ||
          (from.value && last < from.value) || (to.value && first > to.value)));
        if (!card.hidden) count++;
      }
      fallback.hidden = Boolean(invalid || count);
      if (!fallback.hidden) {
        search.search = '';
        for (const [key, value] of [['where', city.value], ['from', from.value], ['to', to.value]]) {
          if (value) search.searchParams.set(key, value);
        }
        link.href = search.href;
      } else {
        link.href = search.origin + search.pathname;
      }
      status.textContent = invalid ? 'Choose an end date on or after the start. Showing all plans.' :
        count ? count + (count === 1 ? ' plan' : ' plans') : 'No overlap. Try other dates or clear the filters.';
    }
    filters.addEventListener('change', update);
    filters.querySelector('button').addEventListener('click', () => {
      city.value = from.value = to.value = '';
      update();
      city.focus();
    });
    filters.hidden = false;
    update();
  }
  const bio = document.querySelector('#bio');
  const count = document.querySelector('[data-bio-count]');
  if (bio && count) {
    const refresh = () => {
      count.hidden = false;
      count.textContent = (bio.maxLength - bio.value.length) + ' characters left';
    };
    bio.addEventListener('input', refresh);
    refresh();
  }
  const start = document.querySelector('#date_from');
  const end = document.querySelector('#date_to');
  const length = document.querySelector('#stay-length');
  if (!start || !end || !length) return;
  const refresh = () => {
    const nights = (end.valueAsNumber - start.valueAsNumber) / 86400000;
    const error = nights < 0 ? 'Leaving must be on or after arrival.' :
      nights > 400 ? 'Choose a stay of 400 nights or fewer.' : '';
    start.required = Boolean(end.value);
    end.required = Boolean(start.value);
    end.setCustomValidity(error);
    length.textContent = !Number.isFinite(nights) ? '' : error ||
      (nights === 0 ? 'Day trip.' : nights + (nights === 1 ? ' night.' : ' nights.'));
  };
  start.addEventListener('input', refresh);
  end.addEventListener('input', refresh);
  refresh();
})();
