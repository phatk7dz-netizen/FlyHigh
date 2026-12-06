document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', () => form.querySelector('button')?.setAttribute('disabled', 'disabled'));
    window.addEventListener('pageshow', () => form.querySelector('button')?.removeAttribute('disabled'));
});

const bookingForm = document.querySelector('[data-booking-form]');
if (bookingForm) {
    const passengers = bookingForm.elements.namedItem('passengers');
    const adultCount = bookingForm.elements.namedItem('adult_count');
    const estimate = bookingForm.elements.namedItem('estimate');
    const adultPrice = Number(bookingForm.dataset.adultPrice);
    const childPrice = Number(bookingForm.dataset.childPrice);
    const currency = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND', maximumFractionDigits: 2 });

    function updateEstimate() {
        const total = passengers.value.split(/\r?\n/).filter(name => name.trim() !== '').length;
        const adults = adultCount.valueAsNumber;
        if (!Number.isInteger(adults) || adults < 1 || adults > total) {
            estimate.value = '';
            return;
        }
        const children = total - adults;
        estimate.value = `${adults} người lớn · ${children} trẻ em · Tạm tính ${currency.format(adults * adultPrice + children * childPrice)}`;
    }

    bookingForm.addEventListener('input', updateEstimate);
    updateEstimate();
}
document.querySelectorAll('form').forEach(form=>form.addEventListener('submit',()=>form.querySelector('button')?.setAttribute('disabled','disabled')));
document.querySelectorAll('[data-staff-sidebar-toggle]').forEach(button=>button.addEventListener('click',()=>{const shell=button.closest('.staff-shell');if(!shell)return;const collapsed=shell.classList.toggle('staff-collapsed');button.setAttribute('aria-expanded',String(!collapsed));button.setAttribute('aria-label',collapsed?'Mở rộng menu':'Thu gọn menu');button.textContent=collapsed?'›':'‹';}));
