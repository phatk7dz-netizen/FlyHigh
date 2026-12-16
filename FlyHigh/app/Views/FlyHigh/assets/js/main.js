(() => {
    'use strict';

    const menu = document.querySelector('.client-menu-toggle');
    const nav = document.querySelector('#navigation');
    if (menu && nav) {
        const mobileMenu = window.matchMedia('(max-width: 1100px)');
        const syncMenuButton = () => {
            if (mobileMenu.matches) menu.style.setProperty('display', 'grid', 'important');
            else menu.style.removeProperty('display');
        };
        syncMenuButton();
        mobileMenu.addEventListener('change', syncMenuButton);
        menu.addEventListener('click', () => {
            const open = nav.classList.toggle('open');
            menu.setAttribute('aria-expanded', String(open));
        });
        nav.querySelectorAll('a,button').forEach(item => item.addEventListener('click', () => {
            nav.classList.remove('open');
            menu.setAttribute('aria-expanded', 'false');
        }));
    }

    document.querySelectorAll('.password-toggle').forEach(button => button.addEventListener('click', () => {
        const input = button.parentElement?.querySelector('input[type="password"],input[type="text"]');
        if (!input) return;
        const reveal = input.type === 'password';
        input.type = reveal ? 'text' : 'password';
        button.textContent = reveal ? 'Ẩn' : 'Hiện';
        button.setAttribute('aria-pressed', String(reveal));
    }));

    const otpCountdown = document.querySelector('[data-otp-countdown]');
    if (otpCountdown) {
        const expiresAt = Number(otpCountdown.dataset.expiresAt || 0);
        const updateCountdown = () => {
            const seconds = Math.max(0, expiresAt - Math.floor(Date.now() / 1000));
            otpCountdown.textContent = seconds
                ? `Mã xác thực còn hiệu lực ${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}.`
                : 'Mã xác thực đã hết hạn. Hãy gửi lại mã mới.';
        };
        updateCountdown();
        window.setInterval(updateCountdown, 1000);
    }

    document.querySelectorAll('[data-resend-cooldown]').forEach(button => {
        const deadline = Date.now() + Math.max(0, Number(button.dataset.resendSeconds || 0)) * 1000;
        const label = button.dataset.resendLabel || button.textContent.trim();
        let timer = null;
        const updateResend = () => {
            const seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
            button.disabled = seconds > 0 || button.dataset.sendLimitReached === 'true';
            button.textContent = seconds > 0 ? `${label} sau ${seconds} giây` : label;
            if (seconds <= 0 && timer !== null) {
                window.clearInterval(timer);
                timer = null;
            }
        };
        updateResend();
        if (deadline > Date.now()) timer = window.setInterval(updateResend, 1000);
    });

    const bookingForm = document.querySelector('[data-booking-form]');
    if (bookingForm) {
        const adultCount = bookingForm.querySelector('[name="adult_count"]');
        const passengerList = bookingForm.querySelector('[name="passengers"]');
        const passengerCount = bookingForm.querySelector('[name="passenger_count"]');
        const vehicleType = bookingForm.querySelector('[name="vehicle_type_id"]');
        const total = bookingForm.querySelector('[data-booking-total]');
        const adultsPrice = Number(bookingForm.dataset.adultPrice || 0);
        const childPrice = Number(bookingForm.dataset.childPrice || 0);
        const seats = Number(bookingForm.dataset.seats || 0);
        const money = value => new Intl.NumberFormat('vi-VN', {style: 'currency', currency: 'VND', maximumFractionDigits: 0}).format(value);
        const update = () => {
            const rows = (passengerList?.value || '').split(/\r?\n/).filter(row => row.trim());
            const count = rows.length;
            const adults = Number(adultCount?.value || 0);
            if (passengerCount) passengerCount.value = count;
            if (!total) return;
            if (!Number.isInteger(adults) || adults < 1 || count < adults || count > seats) {
                total.textContent = `Nhập danh sách từ ${Math.max(1, adults)} đến ${seats} hành khách hợp lệ`;
                return;
            }
            const vehicleFee = Number(vehicleType?.selectedOptions[0]?.dataset.price || 0);
            total.textContent = money(adults * adultsPrice + (count - adults) * childPrice + vehicleFee);
        };
        [adultCount, passengerList, vehicleType].filter(Boolean).forEach(input => input.addEventListener('input', update));
        [vehicleType].filter(Boolean).forEach(input => input.addEventListener('change', update));
        update();
        bookingForm.addEventListener('submit', () => {
            const submit = bookingForm.querySelector('[type="submit"]');
            if (submit && bookingForm.checkValidity()) {
                submit.disabled = true;
                submit.setAttribute('aria-busy', 'true');
                submit.textContent = 'Đang gửi yêu cầu…';
            }
        });
    }

    document.querySelectorAll('[data-payment-form]').forEach(form => {
        const radios = form.querySelectorAll('[name="method"]');
        const panels = form.querySelectorAll('[data-payment-panel]');
        const update = () => {
            const selected = form.querySelector('[name="method"]:checked')?.value;
            panels.forEach(panel => { panel.hidden = panel.dataset.paymentPanel !== selected; });
        };
        radios.forEach(radio => radio.addEventListener('change', update));
        update();
    });

    document.querySelectorAll('img[data-fallback],img').forEach(image => {
        image.addEventListener('error', () => {
            const fallback = image.dataset.fallback || document.body.dataset.imageFallback;
            if (fallback && image.src !== new URL(fallback, window.location.href).href) image.src = fallback;
        }, {once: true});
    });

    const imageViewer = document.querySelector('[data-image-viewer]');
    if (imageViewer) {
        const viewerImage = imageViewer.querySelector('[data-image-viewer-content]');
        imageViewer.querySelector('.image-viewer-close')?.addEventListener('click', () => imageViewer.close());
        document.querySelectorAll('[data-gallery-src]').forEach(button => button.addEventListener('click', () => {
            if (!viewerImage) return;
            viewerImage.src = button.dataset.gallerySrc || '';
            viewerImage.alt = button.dataset.galleryAlt || '';
            imageViewer.showModal();
        }));
        imageViewer.addEventListener('click', event => {
            if (event.target === imageViewer) imageViewer.close();
        });
    }

    const modal = document.querySelector('#modal');
    if (modal) {
        const title = modal.querySelector('#modal-title');
        const content = modal.querySelector('#modal-content');
        const close = modal.querySelector('.close');
        const money = value => new Intl.NumberFormat('vi-VN', {style: 'currency', currency: 'VND', maximumFractionDigits: 0}).format(value);
        const openModal = name => {
            if (!title || !content) return;
            title.textContent = name;
            content.replaceChildren();
            if (!modal.open) modal.showModal();
        };
        const paragraph = (value, cls = '') => {
            const element = document.createElement('p');
            element.textContent = value;
            element.className = cls;
            content?.append(element);
            return element;
        };
        close?.addEventListener('click', () => modal.close());
        modal.addEventListener('click', event => {
            if (event.target === modal) {
                const bounds = modal.getBoundingClientRect();
                if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) modal.close();
            }
        });
        document.querySelectorAll('[data-info]').forEach(button => button.addEventListener('click', () => {
            openModal(button.dataset.info);
            paragraph(button.dataset.message || '');
        }));
        document.querySelectorAll('[data-tour]').forEach(button => button.addEventListener('click', () => {
            try {
                const tour = JSON.parse(button.dataset.tour);
                openModal(tour.title);
                paragraph(`${tour.location} · ${tour.days} ngày · Khởi hành ${(tour.date || '').split('-').reverse().join('/')}`);
                paragraph(`Còn ${tour.seats} chỗ · Giá ${money(tour.price)} / người lớn`);
            } catch (error) {
                console.error('Không thể hiển thị thông tin tour.', error);
            }
        }));
    }
})();
