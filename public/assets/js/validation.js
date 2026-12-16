(() => {
    const messages = new WeakMap();
    const serverErrors = new WeakMap();
    const touched = new WeakSet();
    const passwordRules = [
        { text: 'Từ 8 đến 64 ký tự', test: value => [...value].length >= 8 && [...value].length <= 64 },
        { text: 'Có ít nhất một chữ hoa', test: value => /\p{Lu}/u.test(value) },
        { text: 'Có ít nhất một chữ thường', test: value => /\p{Ll}/u.test(value) },
        { text: 'Có ít nhất một chữ số', test: value => /[0-9]/.test(value) },
        { text: 'Có ít nhất một ký tự đặc biệt', test: value => /[\p{P}\p{S}]/u.test(value) },
    ];
    let nextId = 0;

    function fields(form) {
        return [...form.elements].filter(field => field.matches('input:not([type=hidden], [type=submit], [type=button], [type=range]), select, textarea')
            && field.name && !field.disabled && !field.readOnly);
    }

    function errorFor(field) {
        const form = field.form;
        const valueOf = name => form.elements.namedItem(name)?.value?.trim() || '';
        const rawValue = ['password', 'password_confirmation'].includes(field.name) || ['tel', 'email'].includes(field.type);
        const value = rawValue ? field.value : field.value.trim();
        const length = [...value].length;
        const name = field.name;
        const vehicleSelected = valueOf('vehicle_type_id') !== '';
        const vehicleFields = ['pickup_location', 'dropoff_location', 'pickup_time'];
        const required = field.hasAttribute('data-required')
            || (vehicleSelected && vehicleFields.includes(name))
            || (name === 'response' && valueOf('status') === 'resolved')
            || (name === 'refund_percent' && valueOf('applies_to') === 'paid')
            || (name === 'image_url' && !form.elements.namedItem('image_file')?.files.length);

        if (field.validity.badInput) return field.type === 'number' ? 'Vui lòng nhập số hợp lệ.' : 'Vui lòng nhập ngày hoặc giờ hợp lệ.';
        if (field.type === 'file') {
            const file = field.files[0];
            if (!file) return '';
            if (!/\.(jpe?g|png|webp)$/i.test(file.name)
                || (file.type && !['image/jpeg', 'image/png', 'image/webp'].includes(file.type))) {
                return 'Chọn ảnh JPG, JPEG, PNG hoặc WEBP.';
            }
            if (file.size === 0 || file.size > 5 * 1024 * 1024) return 'Ảnh phải có dung lượng lớn hơn 0 và tối đa 5 MB.';
            return '';
        }
        if (name === 'vehicle_type_id' && !vehicleSelected && vehicleFields.some(key => valueOf(key))) {
            return 'Chọn loại xe hoặc xóa thông tin đưa đón.';
        }
        if (required && (field.type === 'checkbox' ? !field.checked : !value)) {
            if (field.type === 'checkbox') return 'Vui lòng đánh dấu xác nhận.';
            if (name === 'image_url') return 'Nhập đường dẫn hoặc tải một ảnh từ thiết bị.';
            return field.tagName === 'SELECT' ? 'Vui lòng chọn một giá trị.' : 'Vui lòng nhập thông tin này.';
        }
        if (!value && name === 'setting_value' && /^(deposit_percent|deposit_deadline_hours|minimum_booking_advance_days|balance_deadline_days_before_departure)$/i.test(valueOf('setting_key'))) {
            return 'Nhập giá trị cấu hình.';
        }
        if (!value || (field.type === 'checkbox' && !field.checked)) return '';
        if (field.tagName === 'SELECT' && ![...field.options].some(option => option.value === value && !option.disabled)) {
            return 'Lựa chọn không hợp lệ.';
        }
        if (field.maxLength > -1 && length > field.maxLength) return `Nhập tối đa ${field.maxLength} ký tự.`;
        if (field.minLength > -1 && length < field.minLength) return `Nhập ít nhất ${field.minLength} ký tự.`;
        if (field.type === 'email' && (field.validity.typeMismatch || /\s/.test(value))) return 'Nhập email hợp lệ và không có khoảng trắng.';
        if (field.type === 'tel' && !/^0[35789][0-9]{8}$/.test(value)) {
            return 'Số điện thoại phải có 10 chữ số, bắt đầu bằng 03, 05, 07, 08 hoặc 09.';
        }
        if (field.autocomplete === 'name' || ['full_name', 'contact_name'].includes(name)) {
            if (!/^\p{L}[\p{L}\p{M}]*(?:[ \-]+\p{L}[\p{L}\p{M}]*)*$/u.test(value)) return 'Họ tên chỉ gồm chữ cái, dấu cách và dấu gạch nối.';
        }
        if (name === 'password' && field.autocomplete === 'new-password') {
            const rule = passwordRules.find(rule => !rule.test(value));
            if (rule) return 'Mật khẩu chưa đạt yêu cầu: ' + rule.text.toLowerCase() + '.';
        }
        if (name === 'password_confirmation' && value !== form.elements.namedItem('password')?.value) {
            return 'Mật khẩu xác nhận không khớp.';
        }
        if (field.validity.patternMismatch) return name === 'otp' ? 'Nhập đúng 6 chữ số.' : 'Thông tin chưa đúng định dạng.';
        if (field.type === 'url' && (field.validity.typeMismatch || !/^https?:\/\//i.test(value))) {
            return 'Nhập đường dẫn HTTP hoặc HTTPS hợp lệ.';
        }
        if (name === 'image_url' && !form.elements.namedItem('image_file')?.files.length
            && !/^(?:https:\/\/[^\s]+|\/(?:assets\/images\/|uploads\/tours\/)[^\s]+)$/i.test(value)) {
            return 'Nhập đường dẫn ảnh HTTPS hoặc tải ảnh lên.';
        }
        if (field.type === 'number' && !/^\d+(?:\.\d{1,2})?$/.test(value)) return 'Nhập số hợp lệ, tối đa hai chữ số thập phân.';
        if (field.type === 'number' && field.validity.stepMismatch) return 'Giá trị phải là số nguyên.';
        if (field.validity.rangeUnderflow && name === 'departure_date') return 'Lịch mới phải khởi hành từ hôm nay trở đi.';
        if (field.validity.rangeUnderflow) return `Giá trị tối thiểu là ${field.min}.`;
        if (field.validity.rangeOverflow && name === 'birth_date') return 'Ngày sinh không được ở tương lai.';
        if (field.validity.rangeOverflow) return `Giá trị tối đa là ${field.max}.`;
        if (name === 'child_count' && Number(value) + Number(valueOf('adult_count')) > Math.min(50, Number(form.dataset.seats))) {
            return 'Tổng số khách vượt quá số chỗ có thể đặt.';
        }
        if (name === 'vehicle_type_id') {
            const seats = Number(field.selectedOptions[0]?.dataset.seats);
            if (Number(valueOf('child_count')) + Number(valueOf('adult_count')) > seats) return 'Loại xe đã chọn không đủ chỗ cho đoàn.';
        }
        const previous = { return_date: 'departure_date', date_to: 'date_from' }[name];
        if (previous && valueOf(previous) && value < valueOf(previous)) return 'Ngày kết thúc phải từ ngày bắt đầu trở đi.';
        if (name === 'setting_value') {
            const key = valueOf('setting_key').toLowerCase();
            const limits = { deposit_deadline_hours: [1, 720], minimum_booking_advance_days: [0, 365], balance_deadline_days_before_departure: [0, 365] };
            if (limits[key]) {
                const [min, max] = limits[key];
                if (!/^\d+$/.test(value) || Number(value) < min || Number(value) > max) return `Nhập số nguyên từ ${min} đến ${max}.`;
            }
            if (key === 'deposit_percent' && !/^25(?:\.0{1,2})?$/.test(value)) {
                return 'Tỷ lệ đặt cọc áp dụng là 25%.';
            }
        }
        return '';
    }

    function showError(field, message) {
        const anchor = field.closest('.client-password-field') || field;
        let notice = messages.get(field) || (anchor.nextElementSibling?.dataset.fieldError === field.name ? anchor.nextElementSibling : null);
        if (!message) {
            if (notice) {
                const description = (field.getAttribute('aria-describedby') || '').split(' ').filter(id => id && id !== notice.id);
                if (description.length) field.setAttribute('aria-describedby', description.join(' '));
                else field.removeAttribute('aria-describedby');
                notice.remove();
            }
            messages.delete(field);
            field.removeAttribute('aria-invalid');
            return;
        }

        if (!notice) {
            notice = document.createElement('span');
            notice.className = 'form-field-error';
            notice.dataset.fieldError = field.name;
            anchor.after(notice);
        }
        if (!notice.id) notice.id = 'form-field-error-' + (++nextId);
        notice.textContent = message;
        messages.set(field, notice);
        field.setAttribute('aria-invalid', 'true');
        const description = new Set((field.getAttribute('aria-describedby') || '').split(' ').filter(Boolean));
        description.add(notice.id);
        field.setAttribute('aria-describedby', [...description].join(' '));
    }

    function showServerError(field, message) {
        serverErrors.set(field, { value: field.value, message });
        touched.add(field);
        showError(field, message);
    }

    for (const field of document.querySelectorAll('input[name=password][autocomplete="new-password"]')) {
        const checklist = document.createElement('ul');
        checklist.className = 'password-rules';
        checklist.setAttribute('aria-label', 'Điều kiện mật khẩu');
        const anchor = field.closest('.client-password-field') || field;
        const previousError = anchor.nextElementSibling;
        (previousError?.dataset.fieldError === field.name ? previousError : anchor).after(checklist);
        const items = passwordRules.map(() => checklist.appendChild(document.createElement('li')));
        const update = () => passwordRules.forEach((rule, index) => {
            const met = rule.test(field.value);
            items[index].classList.toggle('is-met', met);
            items[index].textContent = (met ? '✓ ' : '○ ') + rule.text;
        });
        field.addEventListener('input', update);
        update();
    }

    for (const form of document.forms) {
        if (form.method === 'dialog') continue;
        form.noValidate = true;
        const validateEdited = event => {
            if (!fields(form).includes(event.target)) return;
            touched.add(event.target);
            for (const field of fields(form)) {
                if (!touched.has(field)) continue;
                const serverError = serverErrors.get(field);
                if (serverError && serverError.value === field.value) continue;
                serverErrors.delete(field);
                showError(field, errorFor(field));
            }
        };
        form.addEventListener('input', validateEdited);
        form.addEventListener('change', validateEdited);
        form.addEventListener('focusout', validateEdited);
        form.addEventListener('submit', event => {
            let firstInvalid;
            for (const field of fields(form)) {
                const message = errorFor(field);
                touched.add(field);
                showError(field, message);
                if (message && !firstInvalid) firstInvalid = field;
            }
            if (firstInvalid) {
                event.preventDefault();
                event.stopImmediatePropagation();
                const detail = firstInvalid.closest('details');
                if (detail) detail.open = true;
                firstInvalid.focus();
            }
        }, true);
        form.addEventListener('form-errors', event => {
            for (const field of fields(form)) {
                if (event.detail[field.name]) {
                    showServerError(field, event.detail[field.name]);
                }
            }
        });
    }

    const state = JSON.parse(document.getElementById('form-validation-state')?.textContent || '{}');
    if (state.action) {
        const form = [...document.forms].find(candidate => candidate.method === 'post'
            && new URL(candidate.action).pathname === state.action
            && Object.entries(state.context).every(([key, value]) => candidate.elements.namedItem(key)?.value === value)
            && [...Object.keys(state.errors), ...Object.keys(state.values)].some(key => candidate.elements.namedItem(key)));
        if (form) {
            for (const field of fields(form)) {
                if (!['password', 'file', 'checkbox', 'radio'].includes(field.type) && Object.hasOwn(state.values, field.name)) {
                    const value = state.values[field.name];
                    if (field.tagName !== 'SELECT' || [...field.options].some(option => option.value === value)) field.value = value;
                }
                if (state.errors[field.name]) {
                    const detail = field.closest('details');
                    if (detail) detail.open = true;
                    showServerError(field, state.errors[field.name]);
                }
            }
        }
    }
})();
