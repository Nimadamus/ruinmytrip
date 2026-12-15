(() => {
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
