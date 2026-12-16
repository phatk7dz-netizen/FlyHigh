(() => {
    'use strict';

    const root = document.getElementById('flyhigh-chatbot');
    if (!root) return;

    const body = document.body;
    const launcher = root.querySelector('.fh-chatbot__launcher');
    const panel = root.querySelector('.fh-chatbot__panel');
    const invitation = root.querySelector('.fh-chatbot__invite');
    const invitationOpen = root.querySelector('.fh-chatbot__invite-open');
    const invitationDismiss = root.querySelector('.fh-chatbot__invite-dismiss');
    const messages = root.querySelector('.fh-chatbot__messages');
    const historyPanel = root.querySelector('.fh-chatbot__history');
    const status = root.querySelector('.fh-chatbot__status');
    const form = root.querySelector('.fh-chatbot__composer');
    const input = form.querySelector('textarea');
    const sendButton = form.querySelector('.fh-chatbot__send');
    const conversationsUrl = root.dataset.conversationsUrl;
    const sendUrl = root.dataset.messagesUrl;
    const tourPrefix = root.dataset.tourPrefix;
    const csrf = root.dataset.csrf;
    const isGuest = root.dataset.ownerType === 'guest';
    let activeConversationId = null;
    let guestHistory = [];
    let busy = false;
    let lastFailedMessage = null;
    let restoreFocus = null;
    let invitationTimer = null;
    let invitationAction = null;
    let invitationDeadline = 0;
    let invitationRemaining = 0;
    let invitationWasVisible = false;
    const invitationDuration = 6000;
    const invitationRepeatDelay = 30000;
    const guestHistoryMessageLimit = Number(root.dataset.historyLimit);
    const guestHistoryCharLimit = Number(root.dataset.historyChars);

    const text = (value) => String(value ?? '');
    const scrollToBottom = () => { messages.scrollTop = messages.scrollHeight; };

    function getPageQuestions() {
        const sitePrefix = root.dataset.sitePrefix;
        const relativePath = window.location.pathname.startsWith(sitePrefix)
            ? window.location.pathname.slice(sitePrefix.length) : '';
        const path = '/' + relativePath.replace(/\/+$/, '');
        const tourMatch = path.match(/^\/tours?\/([^/]+)$/i);
        if (tourMatch) {
            const tourName = text(document.querySelector('.tour-detail-page h1')?.textContent).trim();
            if (tourName) return [
                `Tour ${tourName} bao gồm những dịch vụ gì?`,
                `Tour ${tourName} khởi hành vào ngày nào?`,
                `Giá tour ${tourName} đã bao gồm những gì?`,
                `Tour ${tourName} còn chỗ không?`,
                `Lịch trình tour ${tourName} như thế nào?`,
                `Chính sách đổi hoặc hủy tour ${tourName} như thế nào?`,
            ];
        }

        const destinationDetail = path.match(/^\/(?:destination|destinations|place|places|location|locations|diem-den)\/([^/]+)$/i);
        if (destinationDetail) {
            const candidates = [
                '[data-destination-name]', '[data-location-name]', '[data-place-name]',
                '#destination-title', '.destination-detail h1', '.place-detail h1', 'main h1',
            ];
            let destinationName = '';
            for (const selector of candidates) {
                const element = document.querySelector(selector);
                destinationName = text(element?.dataset?.destinationName || element?.dataset?.locationName || element?.dataset?.placeName || element?.textContent).trim();
                if (destinationName && !/^(điểm đến|địa điểm|destinations?)$/i.test(destinationName)) break;
                destinationName = '';
            }
            if (!destinationName) {
                destinationName = destinationDetail[1]
                    .replace(/[-_]+/g, ' ')
                    .replace(/\b\p{L}/gu, (letter) => letter.toLocaleUpperCase('vi-VN'));
            }
            return [
                `${destinationName} có gì nổi bật?`,
                `Ăn gì ngon gần ${destinationName}?`,
                `Nên đi ${destinationName} vào thời điểm nào?`,
                `Giá vé tham quan và giờ mở cửa của ${destinationName} như thế nào?`,
                `Có tour nào đến ${destinationName} không?`,
                `Cần lưu ý gì khi tham quan ${destinationName}?`,
            ];
        }

        const query = new URLSearchParams(window.location.search).get('q')?.trim();
        if (path === '/' || path === '/tours') {
            const locationContext = query ? ` tại ${query}` : '';
            return [
                'Có tour nào dưới 5 triệu không?',
                'Những địa điểm nào nổi tiếng ở Ninh Bình?',
                'Tour nào đang được khuyến mãi?',
                'Tôi nên đi du lịch vào mùa nào?',
                `Tìm tour${locationContext}`,
                'Làm thế nào để đặt tour?',
            ];
        }
        return [
            'FlyHigh hiện có những tour nào?',
            'Có tour nào phù hợp với ngân sách của tôi không?',
            'Tour khởi hành vào ngày nào?',
            'Giá tour đã bao gồm những gì?',
            'Làm thế nào để đặt tour?',
            'Tôi có thể liên hệ nhân viên FlyHigh ở đâu?',
        ];
    }

    function invitationIsEligible() {
        return panel.hidden && !document.hidden && document.visibilityState !== 'hidden';
    }

    function hideInvitation() {
        invitation.hidden = true;
        invitation.classList.remove('is-visible');
        invitationWasVisible = false;
    }

    function pauseInvitationTimer() {
        if (invitationTimer !== null) {
            invitationRemaining = Math.max(0, invitationDeadline - Date.now());
            window.clearTimeout(invitationTimer);
            invitationTimer = null;
        }
    }

    function armInvitationTimer() {
        if (invitationTimer !== null || invitationAction === null || !invitationIsEligible()) return;
        invitationDeadline = Date.now() + invitationRemaining;
        invitationTimer = window.setTimeout(() => {
            invitationTimer = null;
            const action = invitationAction;
            invitationAction = null;
            invitationRemaining = 0;
            if (!invitationIsEligible()) return;
            if (action === 'show') {
                invitation.hidden = false;
                requestAnimationFrame(() => invitation.classList.add('is-visible'));
                invitationWasVisible = true;
                invitationAction = 'hide';
                invitationRemaining = invitationDuration;
                armInvitationTimer();
            } else {
                hideInvitation();
                invitationAction = 'show';
                invitationRemaining = invitationRepeatDelay;
                armInvitationTimer();
            }
        }, invitationRemaining);
    }

    function scheduleInvitation(action, delay) {
        pauseInvitationTimer();
        invitationAction = action;
        invitationRemaining = delay;
        armInvitationTimer();
    }

    function dismissInvitation() {
        pauseInvitationTimer();
        hideInvitation();
        invitationAction = 'show';
        invitationRemaining = invitationRepeatDelay;
        armInvitationTimer();
    }

    function suspendInvitation() {
        pauseInvitationTimer();
        if (invitationWasVisible) {
            invitation.hidden = true;
            invitation.classList.remove('is-visible');
        }
    }

    function resumeInvitation() {
        if (!invitationIsEligible()) return;
        if (invitationWasVisible && invitationAction === 'hide') {
            invitation.hidden = false;
            requestAnimationFrame(() => invitation.classList.add('is-visible'));
        }
        armInvitationTimer();
    }

    function setStatus(message, retryMessage = null) {
        status.replaceChildren();
        status.hidden = !message;
        if (!message) return;
        status.append(document.createTextNode(message));
        if (retryMessage) {
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.className = 'fh-chatbot__retry';
            retry.textContent = 'Thử lại';
            retry.addEventListener('click', () => sendMessage(retryMessage, true));
            status.append(retry);
        }
    }

    function showWelcome() {
        messages.replaceChildren();
        const welcome = addMessage('assistant', 'Xin chào! Mình là Trợ lý FlyHigh. Bạn muốn tìm hiểu về tour, điểm đến hay dịch vụ nào?');
        const quickReplies = document.createElement('div');
        quickReplies.className = 'fh-chatbot__quick-replies';
        quickReplies.setAttribute('role', 'group');
        quickReplies.setAttribute('aria-label', 'Câu hỏi gợi ý');

        getPageQuestions().forEach((question) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'fh-chatbot__quick-reply';
            button.textContent = question;
            button.addEventListener('click', () => {
                if (busy) return;
                quickReplies.remove();
                void sendMessage(question);
            });
            quickReplies.append(button);
        });

        welcome.after(quickReplies);
        scrollToBottom();
    }

    function removeQuickReplies() {
        messages.querySelector('.fh-chatbot__quick-replies')?.remove();
    }

    function addMessage(role, content) {
        const article = document.createElement('article');
        article.className = `fh-chatbot__message fh-chatbot__message--${role}`;
        const label = document.createElement('span');
        label.className = 'fh-chatbot__message-label';
        label.textContent = role === 'user' ? 'Bạn' : 'Trợ lý FlyHigh';
        const body = document.createElement('div');
        body.className = 'fh-chatbot__message-text';
        body.textContent = text(content);
        article.append(label, body);
        messages.append(article);
        scrollToBottom();
        return article;
    }

    function createTypingIndicator() {
        const article = document.createElement('article');
        article.className = 'fh-chatbot__message fh-chatbot__message--assistant fh-chatbot__typing';
        article.setAttribute('aria-label', 'Trợ lý FlyHigh đang trả lời');
        const label = document.createElement('span');
        label.className = 'fh-chatbot__message-label';
        label.textContent = 'Trợ lý FlyHigh đang trả lời';
        const dots = document.createElement('span');
        dots.className = 'fh-chatbot__message-text';
        dots.setAttribute('aria-hidden', 'true');
        for (let index = 0; index < 3; index += 1) dots.append(document.createElement('i'));
        article.append(label, dots);
        messages.append(article);
        scrollToBottom();
        return article;
    }

    function appendTourCards(parent, cards) {
        if (!Array.isArray(cards)) return;
        cards.forEach((card) => {
            const id = Number(card?.id);
            if (!Number.isSafeInteger(id) || id < 1) return;

            const element = document.createElement('article');
            element.className = 'fh-chatbot__tour-card';
            const imagePath = text(card.image_url);
            const isLocalImage = ['assets/', 'uploads/tours/'].some(folder =>
                imagePath.startsWith(root.dataset.publicPrefix + folder)) && !imagePath.includes('..');
            const isSecureRemoteImage = imagePath.startsWith('https://');
            if (isLocalImage || isSecureRemoteImage) {
                const image = document.createElement('img');
                image.src = imagePath;
                image.alt = text(card.name);
                image.loading = 'lazy';
                image.referrerPolicy = 'no-referrer';
                element.append(image);
            } else {
                const placeholder = document.createElement('span');
                placeholder.className = 'fh-chatbot__tour-placeholder';
                placeholder.textContent = 'FlyHigh';
                element.append(placeholder);
            }

            const info = document.createElement('div');
            info.className = 'fh-chatbot__tour-info';
            const name = document.createElement('strong');
            name.textContent = text(card.name);
            const destination = document.createElement('span');
            destination.textContent = text(card.destination);
            const firstDeparture = Array.isArray(card.departures) ? card.departures[0] : null;
            const adultPrice = document.createElement('span');
            adultPrice.textContent = firstDeparture
                ? `Người lớn ${formatPrice(firstDeparture.adult_price)} · trẻ em ${formatPrice(firstDeparture.child_price)} VND`
                : `Giá người lớn từ ${formatPrice(card.adult_from)} VND`;
            info.append(name, destination, adultPrice);

            if (firstDeparture) {
                const departure = document.createElement('span');
                departure.textContent = `Khởi hành ${text(firstDeparture.departure_date)} · còn ${text(firstDeparture.seats_left)} chỗ`;
                info.append(departure);
            }

            const link = document.createElement('a');
            link.href = `${tourPrefix}${encodeURIComponent(String(id))}`;
            link.textContent = 'Xem chi tiết';
            info.append(link);
            element.append(info);
            parent.append(element);
        });
        scrollToBottom();
    }

    function formatPrice(value) {
        const raw = text(value).trim();
        if (raw === '') return 'chưa có dữ liệu giá';
        const number = Number(raw);
        return Number.isFinite(number)
            ? new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 0 }).format(number)
            : 'chưa có dữ liệu giá';
    }

    async function request(url, options = {}) {
        let response;
        try {
            response = await fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                ...options,
                headers: {
                    Accept: 'application/json',
                    ...(options.body ? { 'Content-Type': 'application/json' } : {}),
                    ...(options.method && options.method !== 'GET' ? { 'X-CSRF-Token': csrf } : {}),
                    ...(options.headers || {}),
                },
            });
        } catch {
            throw new Error('Mình chưa thể kết nối lúc này. Bạn vui lòng thử lại sau hoặc liên hệ nhân viên FlyHigh.');
        }
        let payload;
        try { payload = await response.json(); } catch { payload = null; }
        if (!response.ok || !payload?.ok) {
            const error = new Error(text(payload?.error?.message) || 'Chưa kết nối được với Trợ lý FlyHigh. Vui lòng thử lại sau.');
            error.status = response.status;
            throw error;
        }
        return payload;
    }

    async function createConversation() {
        const result = await request(conversationsUrl, { method: 'POST', body: JSON.stringify({}) });
        activeConversationId = text(result.conversation?.id);
        if (!activeConversationId) throw new Error('Chưa tạo được cuộc trò chuyện. Vui lòng thử lại.');
        return activeConversationId;
    }

    async function sendMessage(message, isRetry = false) {
        const value = text(message).trim();
        if (!value || busy) return;
        if (value.length > 1000) {
            setStatus('Tin nhắn tối đa 1.000 ký tự.');
            return;
        }

        busy = true;
        lastFailedMessage = null;
        setStatus('');
        input.value = '';
        input.style.height = 'auto';
        input.disabled = true;
        sendButton.disabled = true;
        removeQuickReplies();
        if (!isRetry) addMessage('user', value);

        let typing = null;
        try {
            if (!activeConversationId) await createConversation();
            typing = createTypingIndicator();
            const body = { conversation_id: activeConversationId, message: value };
            if (isGuest) body.history = guestHistoryForRequest(body);
            const result = await request(sendUrl, {
                method: 'POST',
                body: JSON.stringify(body),
            });
            typing.remove();
            const answer = addMessage('assistant', result.message);
            appendTourCards(answer, result.cards);
            lastFailedMessage = null;
            if (isGuest) rememberGuestTurns(value, result.message);
            else void refreshHistory(false);
        } catch (error) {
            if (typing?.isConnected) typing.remove();
            lastFailedMessage = value;
            setStatus(error.message || 'Trợ lý đang bận. Vui lòng thử lại sau.', value);
        } finally {
            busy = false;
            input.disabled = false;
            sendButton.disabled = false;
            input.focus();
            scrollToBottom();
        }
    }

    async function refreshHistory(showError = true) {
        if (isGuest) return [];
        try {
            const result = await request(conversationsUrl);
            renderHistory(result.conversations || []);
            return result.conversations || [];
        } catch (error) {
            if (showError) setStatus(error.message);
            return [];
        }
    }

    function renderHistory(conversations) {
        historyPanel.replaceChildren();
        const heading = document.createElement('h2');
        heading.className = 'fh-chatbot__history-title';
        heading.textContent = 'Cuộc trò chuyện gần đây';
        historyPanel.append(heading);
        if (conversations.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'fh-chatbot__history-empty';
            empty.textContent = 'Chưa có cuộc trò chuyện nào được lưu.';
            historyPanel.append(empty);
            return;
        }

        conversations.forEach((conversation) => {
            const id = text(conversation?.id);
            if (!/^[a-f0-9]{32}$/.test(id)) return;
            const row = document.createElement('div');
            row.className = 'fh-chatbot__history-item';
            const open = document.createElement('button');
            open.type = 'button';
            open.className = 'fh-chatbot__history-open';
            open.textContent = text(conversation.title) || 'Cuộc trò chuyện mới';
            open.addEventListener('click', () => openConversation(id));
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'fh-chatbot__history-delete';
            remove.textContent = 'Xóa';
            remove.setAttribute('aria-label', `Xóa ${open.textContent}`);
            remove.addEventListener('click', () => deleteConversation(id, open.textContent));
            row.append(open, remove);
            historyPanel.append(row);
        });
    }

    async function openConversation(id) {
        try {
            const result = await request(`${conversationsUrl}/${encodeURIComponent(id)}/messages`);
            activeConversationId = id;
            messages.replaceChildren();
            if (result.messages.length === 0) showWelcome();
            result.messages.forEach((item) => {
                addMessage(item.role === 'assistant' ? 'assistant' : 'user', item.content);
            });
            historyPanel.hidden = true;
            setStatus('');
            input.focus();
        } catch (error) {
            setStatus(error.message);
        }
    }

    async function deleteConversation(id, title) {
        if (!window.confirm(`Xóa cuộc trò chuyện “${title}”?`)) return;
        try {
            await request(`${conversationsUrl}/${encodeURIComponent(id)}`, { method: 'DELETE' });
            if (activeConversationId === id) {
                activeConversationId = null;
                showWelcome();
            }
            setStatus('Đã xóa cuộc trò chuyện.');
            await refreshHistory(false);
        } catch (error) {
            setStatus(error.message);
        }
    }

    function startNewConversation() {
        activeConversationId = null;
        guestHistory = [];
        lastFailedMessage = null;
        historyPanel.hidden = true;
        showWelcome();
        setStatus('');
        input.focus();
    }

    function guestHistoryForRequest(body) {
        const history = guestHistory.slice(-guestHistoryMessageLimit);
        const charCount = (items) => items.reduce((sum, item) => sum + item.content.length, 0);
        const requestSize = (items) => new TextEncoder().encode(JSON.stringify({ ...body, history: items })).length;
        while (history.length > 0 && (charCount(history) > guestHistoryCharLimit || requestSize(history) > 30000)) {
            history.shift();
        }
        return history;
    }

    function rememberGuestTurns(userText, assistantText) {
        guestHistory.push(
            { role: 'user', content: text(userText).slice(0, input.maxLength) },
            { role: 'assistant', content: text(assistantText).slice(0, input.maxLength) },
        );
        if (guestHistory.length > guestHistoryMessageLimit) {
            guestHistory = guestHistory.slice(-guestHistoryMessageLimit);
        }
        while (guestHistory.length > 0 && guestHistory.reduce((sum, item) => sum + item.content.length, 0) > guestHistoryCharLimit * 2) {
            guestHistory.shift();
        }
    }

    function openPanel(returnFocusTo = document.activeElement) {
        pauseInvitationTimer();
        invitationAction = null;
        invitationRemaining = 0;
        hideInvitation();
        restoreFocus = returnFocusTo;
        panel.hidden = false;
        root.classList.remove('is-minimized');
        body.classList.add('fh-chatbot-open');
        launcher.setAttribute('aria-expanded', 'true');
        if (!isGuest) void refreshHistory(false);
        window.setTimeout(() => input.focus(), 30);
    }

    function closePanel() {
        panel.hidden = true;
        root.classList.remove('is-minimized');
        body.classList.remove('fh-chatbot-open');
        launcher.setAttribute('aria-expanded', 'false');
        if (restoreFocus instanceof HTMLElement) restoreFocus.focus();
        scheduleInvitation('show', invitationRepeatDelay);
    }

    launcher.addEventListener('click', () => {
        if (panel.hidden) openPanel();
        else if (root.classList.contains('is-minimized')) {
            root.classList.remove('is-minimized');
            body.classList.add('fh-chatbot-open');
            input.focus();
        } else closePanel();
    });

    invitationOpen.addEventListener('click', () => openPanel(launcher));
    invitationDismiss.addEventListener('click', dismissInvitation);
    showWelcome();
    scheduleInvitation('show', 900);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden || document.visibilityState === 'hidden') suspendInvitation();
        else resumeInvitation();
    });
    window.addEventListener('pagehide', suspendInvitation);
    window.addEventListener('pageshow', resumeInvitation);

    root.querySelector('[data-action="close"]').addEventListener('click', closePanel);
    root.querySelector('[data-action="minimize"]').addEventListener('click', () => {
        root.classList.toggle('is-minimized');
        const minimized = root.classList.contains('is-minimized');
        body.classList.toggle('fh-chatbot-open', !minimized && !panel.hidden);
        if (minimized) launcher.focus();
        else input.focus();
    });
    root.querySelector('[data-action="new"]').addEventListener('click', startNewConversation);
    const historyButton = root.querySelector('[data-action="history"]');
    if (historyButton) historyButton.addEventListener('click', async () => {
        if (!historyPanel.hidden) {
            historyPanel.hidden = true;
            return;
        }
        historyPanel.hidden = false;
        await refreshHistory();
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        void sendMessage(input.value);
    });

    input.addEventListener('input', () => {
        input.style.height = 'auto';
        input.style.height = `${Math.min(input.scrollHeight, 100)}px`;
    });
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            form.requestSubmit();
        }
        if (event.key === 'Escape') closePanel();
    });

    if (window.visualViewport) {
        const updateViewportHeight = () => {
            if (window.innerWidth <= 600) root.style.setProperty('--fh-chat-viewport-height', `${window.visualViewport.height}px`);
            else root.style.removeProperty('--fh-chat-viewport-height');
        };
        window.visualViewport.addEventListener('resize', updateViewportHeight);
        window.addEventListener('resize', updateViewportHeight);
        updateViewportHeight();
    }

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.hidden) closePanel();
    });
})();
