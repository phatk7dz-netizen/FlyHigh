<?php
$chatbotOwnerType = strtolower((string) ($_SESSION['user']['role'] ?? '')) === 'customer' ? 'user' : 'guest';
?>
<div class="fh-chatbot" id="flyhigh-chatbot"
     data-owner-type="<?= e($chatbotOwnerType) ?>"
     data-conversations-url="<?= e(base_url('/chat/conversations')) ?>"
     data-messages-url="<?= e(base_url('/chat/messages')) ?>"
     data-tour-prefix="<?= e(base_url('/tour/')) ?>"
     data-site-prefix="<?= e(base_url('/')) ?>"
     data-public-prefix="<?= e(public_url('')) ?>"
     data-history-limit="<?= $chatbotConfig->maxHistoryTurns() * 2 ?>"
     data-history-chars="<?= min(6000, $chatbotConfig->maxMessageChars() * $chatbotConfig->maxHistoryTurns()) ?>"
     data-csrf="<?= e(csrf_token()) ?>">
    <div class="fh-chatbot__invite" hidden>
        <button class="fh-chatbot__invite-open" type="button" aria-label="Mở Trợ lý FlyHigh">
            👋 Bạn muốn tìm hiểu về các địa điểm du lịch, tour và dịch vụ của FlyHigh? Hỏi mình nhé!
        </button>
        <button class="fh-chatbot__invite-dismiss" type="button" aria-label="Đóng lời mời chat" title="Đóng">×</button>
    </div>
    <button class="fh-chatbot__launcher" type="button" aria-label="Mở Trợ lý FlyHigh" aria-expanded="false" aria-controls="fh-chatbot-panel" title="Trợ lý FlyHigh">
        <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M20 11.5a7.5 7.5 0 0 1-7.5 7.5 8 8 0 0 1-3.5-.8L4 20l1.5-4A7.5 7.5 0 1 1 20 11.5Z"/>
            <path d="M8.5 11.5h.01M12 11.5h.01M15.5 11.5h.01"/>
        </svg>
        <span class="fh-chatbot__launcher-dot" aria-hidden="true"></span>
    </button>

    <section class="fh-chatbot__panel" id="fh-chatbot-panel" role="dialog" aria-modal="false" aria-labelledby="fh-chatbot-title" hidden>
        <header class="fh-chatbot__header">
            <span class="fh-chatbot__avatar" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m21 3-7.2 18-3.7-7.1L3 10.2 21 3Z"/><path d="m10.1 13.9 5-5"/>
                </svg>
            </span>
            <span class="fh-chatbot__heading">
                <strong id="fh-chatbot-title">Trợ lý FlyHigh</strong>
                <span><i aria-hidden="true"></i> Trợ lý du lịch</span>
            </span>
            <span class="fh-chatbot__header-actions">
                <button class="fh-chatbot__icon-button" type="button" data-action="new" aria-label="Cuộc trò chuyện mới" title="Cuộc trò chuyện mới">
                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                </button>
                <?php if ($chatbotOwnerType === 'user'): ?><button class="fh-chatbot__icon-button" type="button" data-action="history" aria-label="Lịch sử trò chuyện" title="Lịch sử trò chuyện">
                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 2.6-6.4L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/></svg>
                </button><?php endif; ?>
                <button class="fh-chatbot__icon-button fh-chatbot__minimize" type="button" data-action="minimize" aria-label="Thu nhỏ cửa sổ" title="Thu nhỏ">
                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M5 12h14"/></svg>
                </button>
                <button class="fh-chatbot__icon-button" type="button" data-action="close" aria-label="Đóng cửa sổ chat" title="Đóng">
                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg>
                </button>
            </span>
        </header>

        <div class="fh-chatbot__body">
            <aside class="fh-chatbot__history" aria-label="Lịch sử trò chuyện" hidden></aside>
            <div class="fh-chatbot__messages" role="log" aria-live="polite" aria-relevant="additions text"></div>
            <p class="fh-chatbot__disclosure"><?php if ($chatbotOwnerType === 'guest'): ?>Khách vãng lai: nội dung chỉ ở trong tab hiện tại và không lưu lịch sử. Tin nhắn có thể được xử lý để tạo câu trả lời.<?php else: ?>Nội dung chat được lưu trong tài khoản để bạn xem lại và có thể được xử lý để tạo câu trả lời. Không gửi OTP hoặc thông tin thanh toán.<?php endif; ?></p>
            <p class="fh-chatbot__status" role="status" aria-live="polite" hidden></p>
            <form class="fh-chatbot__composer">
                <label class="fh-chatbot__sr-only" for="fh-chatbot-input">Tin nhắn của bạn</label>
                <textarea id="fh-chatbot-input" name="message" rows="1" maxlength="<?= $chatbotConfig->maxMessageChars() ?>" placeholder="Nhập câu hỏi của bạn..." data-required aria-required="true"></textarea>
                <button class="fh-chatbot__send" type="submit" aria-label="Gửi tin nhắn" title="Gửi tin nhắn">
                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                </button>
            </form>
            <p class="fh-chatbot__footer-note">Thông tin mình cung cấp có thể chưa đầy đủ. Bạn hãy xác nhận điều kiện quan trọng với nhân viên FlyHigh.</p>
        </div>
    </section>
</div>
