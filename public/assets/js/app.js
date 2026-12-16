document.querySelectorAll('form').forEach(form => {
    if (form.method === 'dialog') return;
    const button = form.querySelector('button[type="submit"], button:not([type])');
    form.addEventListener('submit', () => button?.setAttribute('disabled', 'disabled'));
    if (!form.matches('[data-resend-form]')) {
        window.addEventListener('pageshow', () => button?.removeAttribute('disabled'));
    }
});

const clientHeader = document.querySelector('[data-client-header]');
const clientMenuToggle = clientHeader?.querySelector('[data-client-menu-toggle]');
if (clientMenuToggle) {
    clientHeader.classList.add('client-header-interactive');
    clientMenuToggle.hidden = false;

    function setClientMenu(open) {
        clientHeader.classList.toggle('client-menu-open', open);
        clientMenuToggle.setAttribute('aria-expanded', String(open));
    }

    clientMenuToggle.addEventListener('click', () => setClientMenu(clientMenuToggle.getAttribute('aria-expanded') !== 'true'));
    clientHeader.addEventListener('keydown', event => {
        if (event.key === 'Escape' && clientMenuToggle.getAttribute('aria-expanded') === 'true') {
            setClientMenu(false);
            clientMenuToggle.focus();
        }
    });
}

document.querySelectorAll('[data-photo]').forEach(photo => {
    const recover = () => {
        if (photo.dataset.fallback && photo.getAttribute('src') !== photo.dataset.fallback) {
            photo.src = photo.dataset.fallback;
        } else {
            photo.hidden = true;
        }
    };
    photo.addEventListener('error', recover);
    if (photo.complete && photo.naturalWidth === 0) recover();
});

const tourGallery = document.querySelector('[data-tour-gallery]');
if (tourGallery && typeof tourGallery.showModal === 'function') {
    const image = tourGallery.querySelector('[data-tour-gallery-image]');
    document.querySelectorAll('[data-tour-photo]').forEach(link => {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || tourGallery.open) return;
            event.preventDefault();
            image.src = link.href;
            image.alt = link.querySelector('img').alt;
            tourGallery.showModal();
        });
    });
}

document.querySelectorAll('[data-password-toggle]').forEach(button => {
    const input = document.getElementById(button.getAttribute('aria-controls'));
    if (!input) return;
    button.hidden = false;
    button.addEventListener('click', () => {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.textContent = show ? 'Ẩn' : 'Hiện';
        button.setAttribute('aria-pressed', String(show));
    });
});

document.querySelectorAll('[data-resend-form]').forEach(form => {
    const button = form.querySelector('[data-resend-button]');
    const label = form.parentElement.querySelector('[data-resend-label]');
    if (!button || !label) return;

    const deadline = Date.now() + Number(form.dataset.resendSeconds) * 1000;

    function updateCountdown() {
        const seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
        button.disabled = seconds > 0;
        if (seconds === 0) {
            label.textContent = 'Bạn có thể yêu cầu gửi mã mới.';
            window.clearInterval(countdown);
            return;
        }
        const minutes = String(Math.floor(seconds / 60)).padStart(2, '0');
        const remainder = String(seconds % 60).padStart(2, '0');
        label.textContent = `Gửi lại mã sau ${minutes}:${remainder}`;
    }

    const countdown = window.setInterval(updateCountdown, 1000);
    window.addEventListener('pageshow', updateCountdown);
    updateCountdown();
});

const bookingForm = document.querySelector('[data-booking-form]');
if (bookingForm) {
    const adultCount = bookingForm.elements.namedItem('adult_count');
    const childCount = bookingForm.elements.namedItem('child_count');
    const estimate = bookingForm.elements.namedItem('estimate');
    const vehicle = bookingForm.elements.namedItem('vehicle_type_id');
    const adultPrice = Number(bookingForm.dataset.adultPrice);
    const childPrice = Number(bookingForm.dataset.childPrice);
    const seats = Math.min(50, Number(bookingForm.dataset.seats));
    const currency = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND', maximumFractionDigits: 2 });

    function updateEstimate() {
        const adults = adultCount.valueAsNumber;
        const children = childCount.valueAsNumber;
        const selection = vehicle?.selectedOptions[0];
        const vehicleSelected = Boolean(selection?.value);
        const vehicleTooSmall = vehicleSelected && adults + children > Number(selection.dataset.seats);
        if (!Number.isInteger(adults) || adults < 1 || !Number.isInteger(children) || children < 0 || adults + children > seats) {
            estimate.value = '';
            return;
        }
        if (vehicleTooSmall) {
            estimate.value = 'Loại xe đã chọn không đủ chỗ cho đoàn.';
            return;
        }
        const vehicleFee = Number(selection?.dataset.price ?? 0);
        estimate.value = `${adults} người lớn · ${children} trẻ em · Tạm tính ${currency.format(adults * adultPrice + children * childPrice + vehicleFee)}`;
    }

    bookingForm.addEventListener('input', updateEstimate);
    vehicle?.addEventListener('change', updateEstimate);
    updateEstimate();
}
document.querySelectorAll('[data-staff-sidebar-toggle]').forEach(button => {
    const shell = button.closest('.staff-shell');
    if (!shell) return;

    const compactMenu = window.matchMedia('(max-width: 850px)');
    function updateToggle() {
        const compact = compactMenu.matches;
        const expanded = compact ? shell.classList.contains('staff-menu-open') : !shell.classList.contains('staff-collapsed');
        button.setAttribute('aria-expanded', String(expanded));
        button.setAttribute('aria-label', expanded ? 'Thu gọn điều hướng' : 'Mở rộng điều hướng');
        button.textContent = compact ? (expanded ? '×' : '☰') : (expanded ? '‹' : '›');
    }

    shell.classList.add('staff-menu-ready');
    compactMenu.addEventListener('change', updateToggle);
    updateToggle();

    button.addEventListener('click', () => {
        shell.classList.toggle(compactMenu.matches ? 'staff-menu-open' : 'staff-collapsed');
        updateToggle();
    });
});

document.querySelectorAll('[data-price-range]').forEach(filter => {
    const minSlider = filter.querySelector('[data-price-min]');
    const maxSlider = filter.querySelector('[data-price-max]');
    const minInput = filter.querySelector('[data-price-min-input]');
    const maxInput = filter.querySelector('[data-price-max-input]');
    const minLabel = filter.querySelector('[data-price-min-label]');
    const maxLabel = filter.querySelector('[data-price-max-label]');
    const maxValue = Number(filter.dataset.max);
    const formatPrice = value => `${new Intl.NumberFormat('vi-VN').format(value)}đ`;

    function updatePriceRange(changed) {
        let min = Number(minSlider.value);
        let max = Number(maxSlider.value);
        if (min > max) {
            if (changed === minSlider) maxSlider.value = String(min);
            else minSlider.value = String(max);
            min = Number(minSlider.value);
            max = Number(maxSlider.value);
        }
        minLabel.value = minLabel.textContent = formatPrice(min);
        maxLabel.value = maxLabel.textContent = max === maxValue ? 'Không giới hạn' : formatPrice(max);
        minInput.value = min === 0 ? '' : String(min);
        maxInput.value = max === maxValue ? '' : String(max);
        filter.style.setProperty('--price-from', `${(min / maxValue) * 100}%`);
        filter.style.setProperty('--price-to', `${(max / maxValue) * 100}%`);
    }

    minSlider.addEventListener('input', () => updatePriceRange(minSlider));
    maxSlider.addEventListener('input', () => updatePriceRange(maxSlider));
    updatePriceRange();
});

const articleFilters = document.querySelector('[data-article-filters]');
if (articleFilters) {
    const filterButtons = [...articleFilters.querySelectorAll('[data-article-filter]')];
    const articleCards = [...document.querySelectorAll('[data-article-card]')];
    filterButtons.forEach(button => button.addEventListener('click', () => {
        const selected = button.dataset.articleFilter;
        filterButtons.forEach(item => {
            const active = item === button;
            item.classList.toggle('is-active', active);
            item.setAttribute('aria-pressed', String(active));
        });
        articleCards.forEach(card => {
            card.hidden = selected !== 'all' && card.dataset.destinationId !== selected;
        });
    }));
}
