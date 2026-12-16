<?php
declare(strict_types=1);

function error_controller_not_found(): void
{
    http_response_code(404);
    view('errors/404');
}
