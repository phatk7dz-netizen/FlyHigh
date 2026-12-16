<?php
declare(strict_types=1);

final class ChatPrivacyService
{
    public function redactForProvider(string $text): string
    {
        $patterns = [
            '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/iu' => '[email đã ẩn]',
            '/(?<!\w)(?:\+?84|0)(?:[ .()\-]*\d){8,10}(?!\d)/u' => '[số điện thoại đã ẩn]',
            '/\bFH[- ]?[A-Z0-9][A-Z0-9-]{3,}\b/iu' => '[mã đơn đã ẩn]',
            '/(?:mã\s*(?:otp|xác thực|đặt lại)|otp|verification\s+code)\s*[:：]?\s*\d{4,8}\b/iu' => '[mã xác thực đã ẩn]',
            '/(?:địa\s*chỉ(?:\s+(?:nhà|của tôi|liên hệ))?|my\s+address|home\s+address|address|số\s+nhà)\s*[:：]?\s*[^\r\n]+/iu' => '[địa chỉ đã ẩn]',
            '/(?:tên\s+hành\s+khách|thông\s+tin\s+hành\s+khách|danh\s+sách\s+hành\s+khách|passenger\s+name|passenger\s+details)\s*[:：]?\s*[^\r\n]+/iu' => '[thông tin hành khách đã ẩn]',
            '/(?:nội\s+dung\s+(?:đơn\s+)?(?:đặt\s+tour|booking)|thông\s+tin\s+đặt\s+tour|booking\s+details|reservation\s+details)\s*[:：]?\s*[^\r\n]+/iu' => '[nội dung booking đã ẩn]',
            '/(?:các\s+đơn\s+đặt\s+tour\s+gần\s+đây|đơn\s+đặt\s+tour\s+gần\s+đây)\s*[:：]?\s*[\s\S]*/iu' => '[thông tin đơn đặt tour đã ẩn]',
            '/(?:số\s+cccd|cccd|căn\s+cước\s+công\s+dân|số\s+hộ\s+chiếu|passport\s+(?:number|no\.))\s*[:：]?\s*[A-Z0-9-]{8,15}/iu' => '[giấy tờ tùy thân đã ẩn]',
            '/(?:số\s+tài\s+khoản|account\s+number)\s*[:：]?\s*\d[\d .-]{5,24}/iu' => '[số tài khoản đã ẩn]',
            '/\b(?:sk-(?:proj-|live-|svcacct-)?[A-Za-z0-9_-]{16,}|Bearer\s+[A-Za-z0-9._-]{16,})\b/u' => '[khóa truy cập đã ẩn]',
            '/(?:mật\s+khẩu|password|secret|api\s*key)\s*[:：]\s*\S+/iu' => '[bí mật đã ẩn]',
            '/\b(?:mã đơn|mã booking|mã đặt tour)\s*[:：]?\s*(?:FH[- ]?)?[A-Z0-9-]{4,}/iu' => '[mã đơn đã ẩn]',
            '/\b(?:\d[ -]*?){13,19}\b/u' => '[số thẻ đã ẩn]',
        ];
        return preg_replace(array_keys($patterns), array_values($patterns), $text) ?? '[nội dung đã được ẩn]';
    }
}
