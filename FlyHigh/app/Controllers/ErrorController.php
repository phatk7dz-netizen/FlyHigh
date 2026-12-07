<?php
declare(strict_types=1);

final class ErrorController
{
    public function notFound(): void { http_response_code(404); view('errors/404'); }
}
