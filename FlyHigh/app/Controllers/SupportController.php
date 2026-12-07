<?php
final class SupportController
{
    public function form(): void
    {
        AuthMiddleware::handle();
        $pageTitle = 'Hỗ trợ khách hàng';
        require __DIR__ . '/../Views/support/form.php';
    }

    public function submit(): void
    {
        AuthMiddleware::handle();
        verify_csrf();
        $content = input_text($_POST, 'content');
        $type = input_text($_POST, 'request_type') ?: 'general';
        if (!in_array($type, ['booking', 'payment', 'change', 'general'], true)) {
            $type = 'general';
        }
        if ($content === '' || !text_fits($content, 5000)) {
            flash('error', 'Vui lòng nhập nội dung cần hỗ trợ.');
            redirect('/support');
        }
        $q = Database::connection()->prepare('SELECT full_name,email,phone FROM users WHERE id=?');
        $q->execute([(int) $_SESSION['user']['id']]);
        $user = $q->fetch();
        $q = Database::connection()->prepare('INSERT INTO support_requests (user_id, request_type, content, contact_name, contact_phone, contact_email, status) VALUES (?, ?, ?, ?, ?, ?, \'pending\')');
        $q->execute([(int) $_SESSION['user']['id'], $type, $content, $user['full_name'], $user['phone'], $user['email']]);
        flash('success', 'Đã gửi yêu cầu hỗ trợ.');
        redirect('/client/dashboard');
    }
}
