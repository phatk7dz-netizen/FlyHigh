<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/ClientContent.php';
require_once __DIR__ . '/../Models/Tour.php';

const CLIENT_CONTENT_CONTROLLER_SUPPORT_TYPES = [
    'booking' => 'Đặt tour', 'payment' => 'Thanh toán',
    'change' => 'Thay đổi thông tin', 'general' => 'Khác',
];

function client_content_controller_destinations(): void
{
    view('client/destinations', ['destinations' => tour_destinations(db_connection())]);
}

function client_content_controller_articles(): void
{
    $db = db_connection();
    $articles = client_content_articles($db);
    $destinations = tour_destinations($db);
    $featuredTours = tour_all($db, '', 4);
    view('client/articles', compact('articles', 'destinations', 'featuredTours'));
}

function client_content_controller_article(string $id): void
{
    $db = db_connection();
    $article = ctype_digit($id) ? client_content_article($db, (int) $id) : null;
    if ($article === null) {
        error_controller_not_found();
        return;
    }
    $tour = !empty($article['tour_id']) ? tour_find($db, (int) $article['tour_id']) : null;
    view('client/article', compact('article', 'tour'));
}

function client_content_controller_reviews(): void
{
    view('client/reviews', ['reviews' => client_content_reviews(db_connection())]);
}

function client_content_controller_policies(): void
{
    $db = db_connection();
    view('client/policies', [
        'settings' => client_content_policy_settings($db),
        'policies' => client_content_refund_policies($db),
        'conditions' => client_content_cancellation_conditions($db),
    ]);
}

function client_content_controller_support(): void
{
    role_middleware_handle('customer');
    $db = db_connection();
    view('client/support', [
        'types' => CLIENT_CONTENT_CONTROLLER_SUPPORT_TYPES,
        'requests' => client_content_support_requests($db, (int) $_SESSION['user']['id']),
    ]);
}

function client_content_controller_submit_support(): void
{
    role_middleware_handle('customer');
    verify_csrf();
    $type = input_text($_POST, 'request_type');
    $message = input_text($_POST, 'content');
    if (!isset(CLIENT_CONTENT_CONTROLLER_SUPPORT_TYPES[$type])) {
        form_error('request_type', 'Chọn một loại yêu cầu hỗ trợ.');
        redirect('/support');
    }
    if (!text_fits($message, 2000) || !preg_match('/\A.{10,}\z/us', $message)) {
        form_error('content', 'Nội dung liên hệ cần từ 10 đến 2.000 ký tự.');
        redirect('/support');
    }
    $db = db_connection();
    if (client_content_request_support($db, (int) $_SESSION['user']['id'], $type, $message)) {
        flash('success', 'Đã gửi yêu cầu. Bạn có thể theo dõi phản hồi tại đây.');
    } else {
        flash('error', 'Không thể gửi yêu cầu lúc này. Vui lòng thử lại.');
    }
    redirect('/support');
}
