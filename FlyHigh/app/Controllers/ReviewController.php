<?php
final class ReviewController
{
    public function submit(string $id): void
    {
        AuthMiddleware::handle();
        verify_csrf();
        $db = Database::connection();
        $q = $db->prepare("SELECT id FROM bookings WHERE id=? AND user_id=? AND status='completed'");
        $q->execute([(int) $id, (int) $_SESSION['user']['id']]);
        if (!$q->fetchColumn()) { flash('error', 'Chỉ đơn đã hoàn thành mới được đánh giá.'); redirect('/bookings/' . (int) $id); }
        $rating = (int) ($_POST['rating'] ?? 0);
        $content = input_text($_POST, 'content');
        if ($rating < 1 || $rating > 5 || $content === '' || !text_fits($content, 2000)) { flash('error', 'Vui lòng chọn số sao và nhập nội dung tối đa 2.000 ký tự.'); redirect('/bookings/' . (int) $id); }
        $q = $db->prepare('INSERT INTO reviews (booking_id, rating, content, status) SELECT ?, ?, ?, \'visible\' WHERE NOT EXISTS (SELECT 1 FROM reviews WHERE booking_id=?)');
        $q->execute([(int) $id, $rating, $content, (int) $id]);
        flash('success', 'Cảm ơn bạn đã gửi đánh giá.');
        redirect('/bookings/' . (int) $id);
    }
}
