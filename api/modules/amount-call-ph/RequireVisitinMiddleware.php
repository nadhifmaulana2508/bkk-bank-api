<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/global/auth/RequireAppMiddleware.php';
require_once dirname(__DIR__, 2) . '/global/auth/AppTokenAuthenticator.php';
require_once dirname(__DIR__, 3) . '/helpers/response.php';

final class RequireVisitinMiddleware
{
    public static function handle(callable $next): void
    {
        RequireAppMiddleware::handleRegisteredApplication(static function () use ($next): void {
            $application = AppTokenAuthenticator::current();
            if (strtolower((string) ($application['app_code'] ?? '')) !== 'visitin') {
                sendResponse(403, 'Endpoint ini hanya dapat dipakai oleh aplikasi Visitin.');
            }

            $next();
        });
    }
}
