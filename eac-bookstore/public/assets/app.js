document.addEventListener('click', function (event) {
  const close = event.target.closest('.alert-close');
  if (close) close.closest('.alert')?.remove();
});

document.addEventListener('submit', function (event) {
  const form = event.target;
  if (form.matches('[data-confirm]')) {
    const message = form.getAttribute('data-confirm') || 'Are you sure?';
    if (!window.confirm(message)) event.preventDefault();
  }
});

// Require a transaction reference for online payment methods, but not cash.
document.querySelectorAll('select[name="payment_method_id"]').forEach(function (select) {
  const form = select.closest('form');
  const reference = form?.querySelector('input[name="payment_reference"]');
  if (!reference) return;
  const updateRequirement = function () {
    const code = select.selectedOptions[0]?.dataset.code || '';
    reference.required = code !== 'cash';
    reference.placeholder = code === 'cash' ? 'Not required for cash' : 'Enter transaction reference';
  };
  select.addEventListener('change', updateRequirement);
  updateRequirement();
});

// Keep variant choices aligned with the selected product in staff forms.
document.querySelectorAll('select[name="product_id"]').forEach(function (productSelect) {
  const form = productSelect.closest('form');
  const variantSelect = form?.querySelector('select[name="variant_id"]');
  if (!variantSelect) return;
  const updateVariants = function () {
    const productId = productSelect.value;
    Array.from(variantSelect.options).forEach(function (option, index) {
      if (index === 0 && !option.dataset.productId) { option.hidden = false; return; }
      const matches = option.dataset.productId === productId;
      option.hidden = !matches;
      if (!matches && option.selected) variantSelect.value = '';
    });
  };
  productSelect.addEventListener('change', updateVariants);
  updateVariants();
});

// Responsive sidebar: desktop collapse, mobile drawer, keyboard and outside dismissal.
(function () {
  const body = document.body;
  const sidebar = document.getElementById('sidebar');
  const toggle = document.querySelector('.sidebar-toggle');
  const overlay = document.querySelector('.sidebar-overlay');
  if (!sidebar || !toggle || !overlay) return;
  const small = window.matchMedia('(max-width: 900px)');
  let collapsed = false;
  try { collapsed = localStorage.getItem('eac-sidebar-collapsed') === '1'; } catch (_) {}
  function sync() {
    const open = small.matches ? body.classList.contains('sidebar-open') : !collapsed;
    body.classList.toggle('sidebar-collapsed', !small.matches && collapsed);
    toggle.setAttribute('aria-expanded', String(open));
    toggle.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
    sidebar.inert = !open;
    overlay.hidden = !small.matches || !open;
  }
  function closeMobile(restoreFocus = true) {
    body.classList.remove('sidebar-open');
    sync();
    if (restoreFocus) toggle.focus();
  }
  toggle.addEventListener('click', () => {
    if (small.matches) {
      const open = body.classList.toggle('sidebar-open');
      sync();
      if (open) sidebar.querySelector('.nav-link')?.focus();
      else toggle.focus();
    } else {
      collapsed = !collapsed;
      try { localStorage.setItem('eac-sidebar-collapsed', collapsed ? '1' : '0'); } catch (_) {}
      sync();
    }
  });
  overlay.addEventListener('click', () => closeMobile());
  sidebar.querySelector('.drawer-close')?.addEventListener('click', () => closeMobile());
  sidebar.addEventListener('click', event => { if (small.matches && event.target.closest('.nav-link')) closeMobile(false); });
  small.addEventListener('change', () => { body.classList.remove('sidebar-open'); sync(); });
  document.addEventListener('keydown', event => {
    if (!small.matches || !body.classList.contains('sidebar-open')) return;
    if (event.key === 'Escape') { event.preventDefault(); closeMobile(); }
    if (event.key === 'Tab') {
      const links = Array.from(sidebar.querySelectorAll('a[href], button:not([disabled])'));
      if (event.shiftKey && document.activeElement === links[0]) { event.preventDefault(); links.at(-1)?.focus(); }
      else if (!event.shiftKey && document.activeElement === links.at(-1)) { event.preventDefault(); links[0]?.focus(); }
    }
  });
  sync();
})();

// Native details remains accessible without JS; add click-away and Escape handling.
const profileMenu = document.querySelector('.profile-menu');
if (profileMenu) {
  document.addEventListener('click', event => {
    if (!profileMenu.contains(event.target)) profileMenu.open = false;
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && profileMenu.open) {
      profileMenu.open = false;
      profileMenu.querySelector('summary')?.focus();
    }
  });
}

document.querySelectorAll('.password-toggle').forEach(button => {
  const input = document.getElementById(button.getAttribute('aria-controls'));
  if (!input) return;
  button.addEventListener('click', () => {
    const visible = input.type === 'password';
    input.type = visible ? 'text' : 'password';
    button.setAttribute('aria-pressed', String(visible));
    button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
  });
});

// Mirror the PHP creation policy. Server validation is authoritative.
function passwordStrength(value) {
  const length = Array.from(value).length;
  // PHP trim() uses these ASCII whitespace characters.
  const trimPattern = /^[ \t\n\r\v\0]|[ \t\n\r\v\0]$/;
  if (length < 7 || new TextEncoder().encode(value).length > 72 || trimPattern.test(value)) return 'weak';
  if (/^(.)\1+$/us.test(value) || /^(password|qwerty|letmein|admin|welcome|student|1234567890)[0-9!@#$%^&*._-]*$/i.test(value)) return 'weak';
  const groups = [/[a-z]/, /[A-Z]/, /[0-9]/, /[^a-zA-Z0-9]/].filter(regex => regex.test(value)).length;
  if ((length >= 14 && groups >= 3) || (length >= 18 && groups >= 2)) return 'strong';
  if ((length >= 7 && groups >= 4) || (length >= 10 && groups >= 3) || (length >= 14 && groups >= 2)) return 'moderate';
  return 'weak';
}
document.querySelectorAll('[data-password-form]').forEach(form => {
  const password = form.querySelector('[data-new-password]');
  const meter = form.querySelector('.strength-meter');
  const label = form.querySelector('[data-strength-label]');
  const confirm = form.querySelector('[name="confirm_password"]');
  const match = form.querySelector('[data-password-match]');
  if (!password || !meter || !label) return;
  const update = () => {
    const value = password.value;
    const strength = value ? passwordStrength(value) : 'empty';
    meter.dataset.strength = strength;
    label.textContent = {empty:'Password strength', weak:'Weak — choose another', moderate:'Moderate', strong:'Strong'}[strength];
    password.setCustomValidity(strength === 'weak' ? 'Choose a stronger password. Follow the requirements below.' : '');
    password.setAttribute('aria-invalid', String(strength === 'weak'));
    if (confirm && match) {
      const mismatch = confirm.value !== '' && confirm.value !== value;
      confirm.setCustomValidity(mismatch ? 'Passwords do not match.' : '');
      confirm.setAttribute('aria-invalid', String(mismatch));
      match.textContent = confirm.value ? (mismatch ? 'Passwords do not match.' : 'Passwords match.') : '';
      match.classList.toggle('password-error', mismatch);
      match.classList.toggle('password-ok', !!confirm.value && !mismatch);
    }
  };
  password.addEventListener('input', update);
  confirm?.addEventListener('input', update);
  form.addEventListener('submit', event => {
    update();
    if (!form.checkValidity()) { event.preventDefault(); form.reportValidity(); }
  });
  update();
});
