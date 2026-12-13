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
