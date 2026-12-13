<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/DirectoryService.php';
require_once dirname(__DIR__, 4) . '/helpers/response.php';

final class DirectoryController
{
    public static function positions(): void
    {
        if (array_key_exists('updated_since', $_GET)) {
            sendResponse(400, 'Filter updated_since belum tersedia untuk master jabatan; sinkronkan seluruh halaman.');
        }

        self::respondWithPage(
            static fn(int $page, int $perPage, ?string $updatedSince): array => DirectoryService::positions($page, $perPage),
            false
        );
    }

    public static function employees(): void
    {
        self::respondWithPage(static fn(int $page, int $perPage, ?string $updatedSince): array =>
            DirectoryService::employees($page, $perPage, $updatedSince)
        );
    }

    public static function activeEmployeeNominative(): void
    {
        try {
            $result = DirectoryService::activeEmployeeNominative();
        } catch (Throwable $exception) {
            error_log('[API] SIMPEG active employee query failed: ' . $exception->getMessage());
            sendResponse(503, 'Data direktori SIMPEG sedang tidak tersedia.');
        }

        sendResponse(200, 'OK', $result['items'], $result['meta']);
    }

    public static function activeEmployeeNominativeByBranch(): void
    {
        $branchParameter = $_GET['kode_cabang'] ?? 'all';
        if (!is_string($branchParameter)) {
            sendResponse(400, 'Parameter kode_cabang harus berupa all atau kode cabang numerik.');
        }

        $branchParameter = strtolower(trim($branchParameter));
        if ($branchParameter === 'all') {
            $branchCode = null;
            $responseBranch = 'all';
        } elseif (preg_match('/^\d{1,3}$/D', $branchParameter) === 1) {
            $branchCode = str_pad($branchParameter, 3, '0', STR_PAD_LEFT);
            $responseBranch = $branchCode;
        } else {
            sendResponse(400, 'Parameter kode_cabang harus berupa all atau kode cabang 1 sampai 3 digit.');
        }

        try {
            $result = DirectoryService::activeEmployeeNominative($branchCode);
        } catch (Throwable $exception) {
            error_log('[API] SIMPEG active employee branch query failed: ' . $exception->getMessage());
            sendResponse(503, 'Data direktori SIMPEG sedang tidak tersedia.');
        }

        $meta = $result['meta'];
        $meta['kode_cabang'] = $responseBranch;
        sendResponse(200, 'OK', $result['items'], $meta);
    }

    public static function allEmployeeNominative(): void
    {
        self::respondWithPage(
            static fn(int $page, int $perPage, ?string $updatedSince): array =>
                DirectoryService::allEmployeeNominative($page, $perPage),
            false,
            [10, 50, 100]
        );
    }

    public static function assignments(): void
    {
        self::respondWithPage(static fn(int $page, int $perPage, ?string $updatedSince): array =>
            DirectoryService::assignments($page, $perPage, $updatedSince)
        );
    }

    public static function units(): void
    {
        self::respondWithPage(static fn(int $page, int $perPage, ?string $updatedSince): array =>
            DirectoryService::units($page, $perPage, $updatedSince)
        );
    }

    /** @param callable(int, int, ?string): array $fetch */
    private static function respondWithPage(
        callable $fetch,
        bool $supportsUpdatedSince = true,
        array $perPageOptions = []
    ): void
    {
        $page = self::integerParameter('page', 1, 1000000);
        $perPage = $perPageOptions === []
            ? self::integerParameter('per_page', 100, 200)
            : self::pageSizeParameter($perPageOptions);
        $updatedSince = $supportsUpdatedSince ? self::updatedSince() : null;

        try {
            $result = $fetch($page, $perPage, $updatedSince);
        } catch (Throwable $exception) {
            error_log('[API] SIMPEG directory query failed: ' . $exception->getMessage());
            sendResponse(503, 'Data direktori SIMPEG sedang tidak tersedia.');
        }

        sendResponse(200, 'OK', $result['items'], $result['meta']);
    }

    /** @param array<int, int> $allowed */
    private static function pageSizeParameter(array $allowed): int
    {
        if (!array_key_exists('per_page', $_GET)) {
            return $allowed[0];
        }

        $value = $_GET['per_page'];
        if (!is_string($value) || !ctype_digit($value)) {
            sendResponse(400, 'Parameter per_page harus berupa bilangan bulat positif.');
        }

        $integer = (int) $value;
        if (!in_array($integer, $allowed, true)) {
            sendResponse(400, 'Parameter per_page harus salah satu dari: ' . implode(', ', $allowed) . '.');
        }

        return $integer;
    }

    private static function integerParameter(string $name, int $default, int $maximum): int
    {
        if (!array_key_exists($name, $_GET)) {
            return $default;
        }

        $value = $_GET[$name];
        if (!is_string($value) || !ctype_digit($value)) {
            sendResponse(400, "Parameter {$name} harus berupa bilangan bulat positif.");
        }

        $integer = (int) $value;
        if ($integer < 1 || $integer > $maximum) {
            sendResponse(400, "Parameter {$name} di luar batas yang diizinkan.");
        }

        return $integer;
    }

    private static function updatedSince(): ?string
    {
        if (!array_key_exists('updated_since', $_GET)) {
            return null;
        }

        $value = $_GET['updated_since'];
        if (
            !is_string($value)
            || !preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})?)?$/D', trim($value))
        ) {
            sendResponse(400, 'updated_since harus berupa tanggal ISO 8601.');
        }

        try {
            $date = new DateTimeImmutable(trim($value));
        } catch (Throwable $exception) {
            sendResponse(400, 'updated_since harus berupa tanggal ISO 8601 yang valid.');
        }

        return $date
            ->setTimezone(new DateTimeZone('Asia/Jakarta'))
            ->format('Y-m-d H:i:s');
    }
}
