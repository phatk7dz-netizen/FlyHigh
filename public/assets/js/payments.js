(() => {
  const root = document.querySelector('#payment-status');
  if (!root) return;
  const result = root.querySelector('[data-payment-result]');
  const pill = root.querySelector('[data-payment-pill]');
  const balanceLink = root.querySelector('[data-balance-link]');

  root.querySelectorAll('[data-copy]').forEach(button => button.addEventListener('click', async () => {
    const original = button.textContent;
    try { await navigator.clipboard.writeText(button.dataset.copy); button.textContent = 'Đã sao chép'; }
    catch { button.textContent = 'Không sao chép được'; }
    setTimeout(() => { button.textContent = original; }, 1600);
  }));

  root.querySelectorAll('[data-qr-value]').forEach(target => {
    if (typeof qrcode !== 'function') { target.textContent = 'Không thể tạo mã QR. Hãy dùng nút mở trang giả lập.'; return; }
    try {
      const qr = qrcode(0, 'M');
      qr.addData(target.dataset.qrValue, 'Byte');
      qr.make();
      target.innerHTML = qr.createSvgTag(5, 2);
      const svg = target.querySelector('svg');
      if (svg) { svg.setAttribute('role', 'img'); svg.setAttribute('aria-label', 'Mã QR giao dịch thử nghiệm'); }
    } catch { target.textContent = 'Không thể tạo mã QR. Hãy dùng nút mở trang giả lập.'; }
  });

  let redirected = false;
  const check = async () => {
    try {
      const response = await fetch(root.dataset.statusUrl, { headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin' });
      if (!response.ok) return;
      const state = await response.json();
      const transactionStatus = state.mock_transaction?.transaction_status;
      if (root.dataset.paymentType === 'deposit' && ['partial', 'partially_paid'].includes(state.payment_status)) {
        pill.textContent = 'Đã đặt cọc';
        pill.classList.add('is-paid');
        result.textContent = 'Đã nhận tiền đặt cọc. Đang chuyển đến QR thanh toán 75% còn lại…';
        const qr = root.querySelector('.mock-qr');
        if (qr) qr.hidden = true;
        if (!redirected && root.dataset.balanceUrl) {
          redirected = true;
          setTimeout(() => { window.location.href = root.dataset.balanceUrl; }, 900);
        }
        return;
      }
      if (transactionStatus === 'verified' || transactionStatus === 'success') {
        pill.textContent = 'Giao dịch thành công';
        pill.classList.add('is-paid');
        result.textContent = 'Đã cập nhật tiền thanh toán. Đang chuyển tới chi tiết đơn hàng…';
        const qr = root.querySelector('.mock-qr');
        if (qr) qr.hidden = true;
        if (!redirected) { redirected = true; setTimeout(() => { window.location.href = state.success_url || root.dataset.successUrl; }, 1200); }
      } else if (transactionStatus === 'failed' || transactionStatus === 'expired' || transactionStatus === 'rejected') {
        pill.textContent = transactionStatus === 'expired' ? 'Giao dịch hết hạn' : 'Giao dịch thất bại';
        result.textContent = transactionStatus === 'expired'
          ? 'Giao dịch đã hết hạn. Quay về đơn hàng để tạo mã QR mới.'
          : 'Giao dịch thử nghiệm thất bại. Trạng thái đơn hàng không thay đổi.';
        const qr = root.querySelector('.mock-qr');
        if (qr) qr.hidden = true;
      } else if (balanceLink && ['partial', 'partially_paid'].includes(state.payment_status)) {
        pill.textContent = 'Đã đặt cọc';
        pill.classList.add('is-paid');
        result.textContent = 'Đã nhận tiền đặt cọc. Bạn có thể thanh toán phần còn lại.';
        balanceLink.hidden = false;
      } else if (state.payment_status === 'paid') {
        pill.textContent = 'Đã thanh toán';
        pill.classList.add('is-paid');
        result.textContent = 'Đơn tour đã được thanh toán đầy đủ.';
      }
    } catch { /* Keep polling; never infer success from a network error. */ }
  };
  check();
  window.setInterval(check, 3000);
})();
