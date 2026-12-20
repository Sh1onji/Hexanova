/* Checkout page interactions. */
const $ = id => document.getElementById(id);
const peso = n => new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 2 }).format(n);

const form = $('booking-form');
if (form) {
  const rate = parseFloat($('summary').dataset.rate) || 0;
  const trav = $('travelers');
  const deps = [...document.querySelectorAll('input[name="schedule_id"]')];
  const companions = $('companions');
  const types = ['adult', 'child', 'infant'];
  const maxTravelers = parseInt(trav.max, 10) || 1;

  const currentDep = () => deps.find(r => r.checked);

  function updateSummary() {
    const d = currentDep();
    const n = Math.min(maxTravelers, Math.max(1, parseInt(trav.value, 10) || 1));
    const nights = d ? +d.dataset.nights : 0;
    const unit = rate * nights;
    $('s-name').textContent  = $('full_name').value.trim() || '—';
    $('s-phone').textContent = $('phone').value.trim() || '—';
    if (d) {
      $('s-dep').textContent = d.dataset.dep;
      $('s-ret').textContent = d.dataset.ret;
      $('s-nights').textContent = `${nights} night${nights === 1 ? '' : 's'}`;
    }
    $('s-trav').textContent  = n;
    $('s-unit').textContent  = peso(unit);
    $('s-sub').textContent   = peso(unit * n);
    $('s-total').textContent = peso(unit * n);
  }

  /* the chosen departure limits how many travelers can be added */
  function applySlotLimit() {
    const d = currentDep();
    const cap = d ? Math.min(maxTravelers, +d.dataset.slots) : maxTravelers;
    trav.max = cap;
    if (+trav.value > cap) trav.value = cap;
    $('slots-note').textContent = d ? `${d.dataset.slots} slot${d.dataset.slots === '1' ? '' : 's'} left on this departure (max ${cap} per booking).` : '';
  }

  /* one name + type field for every traveler besides the lead booker (kept when the count changes) */
  function syncCompanions() {
    const need = Math.max(0, (parseInt(trav.value, 10) || 1) - 1);
    let have = companions.querySelectorAll('.comp').length;
    while (have > need) { companions.lastElementChild.remove(); have--; }
    while (have < need) {
      const i = have++;
      const wrap = document.createElement('div'); wrap.className = 'comp';
      const f1 = document.createElement('div'); f1.className = 'field';
      const l1 = document.createElement('label'); l1.htmlFor = `comp-name-${i}`; l1.textContent = `Traveler ${i + 2} full name`;
      const in1 = document.createElement('input'); Object.assign(in1, { type: 'text', id: `comp-name-${i}`, name: `companions[${i}][name]`, minLength: 2, maxLength: 60, required: true });
      f1.append(l1, in1);
      const f2 = document.createElement('div'); f2.className = 'field';
      const l2 = document.createElement('label'); l2.htmlFor = `comp-type-${i}`; l2.textContent = 'Type';
      const sel = document.createElement('select'); sel.id = `comp-type-${i}`; sel.name = `companions[${i}][type]`;
      types.forEach(t => { const o = document.createElement('option'); o.value = t; o.textContent = t[0].toUpperCase() + t.slice(1); sel.append(o); });
      f2.append(l2, sel);
      wrap.append(f1, f2); companions.append(wrap);
    }
  }

  function refresh() { applySlotLimit(); syncCompanions(); updateSummary(); }

  document.querySelectorAll('[data-step]').forEach(b => b.addEventListener('click', () => {
    trav.value = Math.min(+trav.max, Math.max(1, (parseInt(trav.value, 10) || 1) + +b.dataset.step));
    refresh();
  }));
  trav.addEventListener('input', refresh);
  trav.addEventListener('change', () => { trav.value = Math.min(+trav.max, Math.max(1, parseInt(trav.value, 10) || 1)); refresh(); });
  deps.forEach(r => r.addEventListener('change', refresh));
  ['full_name', 'phone'].forEach(id => $(id).addEventListener('input', updateSummary));
  refresh();

  /* Card inputs are never submitted (they have no name), but must be complete when card is selected. */
  const cardFields = $('card-fields');
  const cardNumber = $('card_number');
  const expiryDate = $('expiry_date');
  const cvv = $('cvv');
  const cardError = $('card-error');
  const formError = $('form-error');

  const cardIsSelected = () => $('m-card').checked;
  const syncMethod = () => {
    const selected = cardIsSelected();
    cardFields.hidden = !selected;
    [cardNumber, expiryDate, cvv].forEach(input => {
      input.required = selected;
      if (!selected) input.setCustomValidity('');
    });
    if (!selected) cardError.hidden = true;
  };
  document.querySelectorAll('input[name="method"]').forEach(r => r.addEventListener('change', syncMethod));

  function validateCard() {
    if (!cardIsSelected()) return true;

    const number = cardNumber.value.replace(/\D/g, '');
    const expiry = expiryDate.value;
    const cvvDigits = cvv.value.replace(/\D/g, '');
    let message = '';

    if (number.length !== 16) {
      message = 'Enter a 16-digit card number.';
      cardNumber.setCustomValidity(message);
    } else {
      cardNumber.setCustomValidity('');
    }

    const expiryMatch = expiry.match(/^(\d{2})\/(\d{2})$/);
    if (!expiryMatch) {
      message = message || 'Enter the card expiry in MM/YY format.';
      expiryDate.setCustomValidity('Enter the card expiry in MM/YY format.');
    } else {
      const month = Number(expiryMatch[1]);
      const year = 2000 + Number(expiryMatch[2]);
      const now = new Date();
      if (month < 1 || month > 12 || year < now.getFullYear() ||
          (year === now.getFullYear() && month < now.getMonth() + 1)) {
        message = message || 'Enter a valid, unexpired card expiry date.';
        expiryDate.setCustomValidity('Enter a valid, unexpired card expiry date.');
      } else {
        expiryDate.setCustomValidity('');
      }
    }

    if (cvvDigits.length < 3 || cvvDigits.length > 4) {
      message = message || 'Enter a 3 or 4-digit CVV.';
      cvv.setCustomValidity('Enter a 3 or 4-digit CVV.');
    } else {
      cvv.setCustomValidity('');
    }

    cardError.textContent = message;
    cardError.hidden = message === '';
    return message === '';
  }

  cardNumber.addEventListener('input', e => {
    e.target.value = e.target.value.replace(/\D/g, '').slice(0, 16).replace(/(.{4})/g, '$1 ').trim();
    validateCard();
  });
  expiryDate.addEventListener('input', e => {
    const v = e.target.value.replace(/\D/g, '').slice(0, 4);
    e.target.value = v.length > 2 ? v.slice(0, 2) + '/' + v.slice(2) : v;
    validateCard();
  });
  cvv.addEventListener('input', e => {
    e.target.value = e.target.value.replace(/\D/g, '').slice(0, 4);
    validateCard();
  });
  syncMethod();

  /* prevent duplicate submissions: lock the button after the first valid submit (the server token is the real guard) */
  const payBtn = $('pay-btn');
  form.addEventListener('invalid', () => {
    formError.hidden = false;
  }, true);
  form.addEventListener('submit', e => {
    if (!validateCard()) {
      e.preventDefault();
      cardError.hidden = false;
      (cardNumber.validationMessage ? cardNumber : expiryDate.validationMessage ? expiryDate : cvv).reportValidity();
      return;
    }
    formError.hidden = true;
    payBtn.disabled = true;
    payBtn.textContent = 'Saving your booking…';
  });
  window.addEventListener('pageshow', e => {
    if (e.persisted) {
      window.location.replace(form.dataset.dashboardUrl);
    }
  });

  /* reviews (sample text from js/packages.js) */
  const reviews = (window.REVIEWS || {})[document.body.dataset.nation || ''];
  if (reviews) {
    const avg = reviews.reduce((s, r) => s + r.rating, 0) / reviews.length;
    $('rating-line').textContent = `★ ${avg.toFixed(1)} · ${reviews.length} traveler reviews`;
    reviews.forEach(r => {
      const card = document.createElement('article'); card.className = 'review';
      const s = document.createElement('div'); s.className = 'stars'; s.textContent = '★'.repeat(r.rating) + '☆'.repeat(5 - r.rating);
      const t = document.createElement('p'); t.textContent = '“' + r.text + '”';
      const n = document.createElement('span'); n.textContent = '— ' + r.name;
      card.append(s, t, n); $('review-grid').append(card);
    });
    $('reviews').hidden = false;
  }
}
