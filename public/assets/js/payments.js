(() => {
  const root = document.querySelector('#payment-status');
  if (!root) return;
  const result = root.querySelector('[data-payment-result]');
  const pill = root.querySelector('[data-payment-pill]');
  root.querySelectorAll('[data-copy]').forEach(button => button.addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(button.dataset.copy); button.textContent = 'Đã sao chép'; }
    catch { button.textContent = 'Không sao chép được'; }
    setTimeout(() => { button.textContent = 'Sao chép'; }, 1600);
  }));
  const check = async () => {
    try {
      const response = await fetch(root.dataset.statusUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
      if (!response.ok) return;
      const state = await response.json();
      if (state.payment_status === 'paid') { pill.textContent = 'Đã thanh toán'; pill.classList.add('is-paid'); result.textContent = 'Thanh toán hoàn tất. Đơn tour đã được cập nhật.'; }
      else if (state.payment_status === 'partial') { pill.textContent = 'Đã đặt cọc'; pill.classList.add('is-paid'); result.textContent = 'Đã nhận tiền đặt cọc. Bạn có thể thanh toán phần còn lại tại trang này.'; }
    } catch { /* Poll again; never infer payment success from a network error. */ }
  };
  check(); setInterval(check, 5000);
})();
