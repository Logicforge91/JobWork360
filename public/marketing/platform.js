'use strict';
document.documentElement.classList.add('js');
const nav = document.querySelector('#platform-nav');
const toggle = document.querySelector('.nav-toggle');
if (nav && toggle) toggle.addEventListener('click', () => {
  const expanded = nav.classList.toggle('expanded');
  toggle.setAttribute('aria-expanded', String(expanded));
});
// The server validates authorization, reason, state and replay keys regardless of JS.
for (const form of document.querySelectorAll('form[data-confirm]')) {
  form.addEventListener('submit', event => {
    if (!window.confirm(form.dataset.confirm)) { event.preventDefault(); return; }
    if (form.dataset.submitting === 'true') { event.preventDefault(); return; }
    form.dataset.submitting = 'true';
    for (const button of form.querySelectorAll('button[type=submit]')) button.disabled = true;
  });
}
window.addEventListener('pageshow', () => {
  for (const form of document.querySelectorAll('form[data-confirm]')) {
    delete form.dataset.submitting;
    for (const button of form.querySelectorAll('button[type=submit]')) button.disabled = false;
  }
});