(() => {
  const toggle = document.querySelector('.menu-toggle');
  const nav = document.querySelector('#main-nav');
  if (toggle && nav) {
    toggle.hidden = false;
    document.documentElement.classList.add('js');
    const setOpen = (open) => { toggle.setAttribute('aria-expanded', String(open)); nav.classList.toggle('is-open', open); };
    toggle.addEventListener('click', () => setOpen(toggle.getAttribute('aria-expanded') !== 'true'));
    nav.addEventListener('click', e => { if (e.target.closest('a')) setOpen(false); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && nav.classList.contains('is-open')) { setOpen(false); toggle.focus(); } });
  }
  const form = document.querySelector('#reconcile-calculator');
  if (form) form.addEventListener('submit', e => {
    e.preventDefault();
    if (!form.reportValidity()) return;
    const [sent, accepted, rejected, rate] = ['sent','accepted','rejected','rate'].map(id => Number(document.getElementById(id).value));
    const error = document.getElementById('calc-error');
    const pending = document.getElementById('pending-output');
    const total = document.getElementById('value-output');
    if (![sent,accepted,rejected,rate].every(v => Number.isSafeInteger(v) && v >= 0) || accepted + rejected > sent) {
      error.textContent = 'Returned units cannot exceed dispatched units.'; error.hidden = false; pending.textContent = '—'; total.textContent = '—'; return;
    }
    error.hidden = true;
    pending.textContent = (sent - accepted - rejected).toLocaleString('en-IN');
    total.textContent = '₹' + (accepted * rate).toLocaleString('en-IN');
  });
})();