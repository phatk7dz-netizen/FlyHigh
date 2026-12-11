<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/ClientContent.php';
require_once __DIR__ . '/../Models/Tour.php';

final class ClientContentController
{
    private const SUPPORT_TYPES = [
        'booking' => 'Đặt tour', 'payment' => 'Thanh toán',
        'change' => 'Thay đổi thông tin', 'general' => 'Khác',
    ];

    public function destinations(): void
    {
        view('client/destinations', ['destinations' => (new Tour(Database::connection()))->destinations()]);
    }

    public function articles(): void
    {
        $db = Database::connection();
        $articles = (new ClientContent($db))->articles();
        $tourModel = new Tour($db);
        $destinations = $tourModel->destinations();
        $featuredTours = $tourModel->all('', 4);
        view('client/articles', compact('articles', 'destinations', 'featuredTours'));
    }

    public function article(string $id): void
    {
        $db = Database::connection();
        $article = ctype_digit($id) ? (new ClientContent($db))->article((int) $id) : null;
        if ($article === null) {
            (new ErrorController())->notFound();
            return;
        }
        $tour = !empty($article['tour_id']) ? (new Tour($db))->find((int) $article['tour_id']) : null;
        view('client/article', compact('article', 'tour'));
    }

    public function reviews(): void
    {
        view('client/reviews', ['reviews' => (new ClientContent(Database::connection()))->reviews()]);
    }

    public function policies(): void
    {
        $content = new ClientContent(Database::connection());
        view('client/policies', [
            'settings' => $content->policySettings(),
            'policies' => $content->refundPolicies(),
            'conditions' => $content->cancellationConditions(),
        ]);
    }

    public function support(): void
    {
        RoleMiddleware::handle('customer');
        $content = new ClientContent(Database::connection());
        view('client/support', [
            'types' => self::SUPPORT_TYPES,
            'requests' => $content->supportRequests((int) $_SESSION['user']['id']),
        ]);
    }

    public function submitSupport(): void
    {
        RoleMiddleware::handle('customer');
        verify_csrf();
        $type = input_text($_POST, 'request_type');
        $message = input_text($_POST, 'content');
        if (!isset(self::SUPPORT_TYPES[$type]) || $message === '' || !text_fits($message, 5000)) {
            flash('error', 'Vui lòng chọn loại yêu cầu và nhập nội dung tối đa 5.000 ký tự.');
            redirect('/support');
        }
        $content = new ClientContent(Database::connection());
        if ($content->requestSupport((int) $_SESSION['user']['id'], $type, $message)) {
            flash('success', 'Đã gửi yêu cầu. Bạn có thể theo dõi phản hồi tại đây.');
        } else {
            flash('error', 'Không thể gửi yêu cầu lúc này. Vui lòng thử lại.');
        }
        redirect('/support');
    }
}
