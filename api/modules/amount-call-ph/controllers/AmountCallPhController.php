<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/AmountCallPhService.php';
require_once dirname(__DIR__, 4) . '/helpers/request.php';
require_once dirname(__DIR__, 4) . '/helpers/response.php';

final class AmountCallPhController
{
    public static function index(): void
    {
        [$closingDate, $actualDate, $officeCodes] = self::requestFilters();

        try {
            $items = AmountCallPhService::summaries($closingDate, $actualDate, $officeCodes);
        } catch (Throwable $exception) {
            error_log('[API] Amount Call PH query failed: ' . $exception->getMessage());
            sendResponse(503, 'Data Amount Call PH sedang tidak tersedia.');
        }

        sendResponse(200, 'OK', [
            'closing_date' => $closingDate,
            'actual_date' => $actualDate,
            'items' => $items,
        ]);
    }

    public static function rekap(): void
    {
        [$closingDate, $actualDate, $officeCodes] = self::requestFilters();

        try {
            $items = AmountCallPhService::branchSummaries($closingDate, $actualDate, $officeCodes);
        } catch (Throwable $exception) {
            error_log('[API] Rekap PH query failed: ' . $exception->getMessage());
            sendResponse(503, 'Data rekap PH sedang tidak tersedia.');
        }

        sendResponse(200, 'OK', [
            'closing_date' => $closingDate,
            'actual_date' => $actualDate,
            'items' => $items,
        ]);
    }

    /** @return array{0:string,1:string,2:array<int,string>} */
    private static function requestFilters(): array
    {
        $input = jsonRequestBody();
        $closingDate = self::dateField($input, 'closing_date');
        $actualDate = self::dateField($input, 'actual_date');

        if ($closingDate > $actualDate) {
            sendResponse(400, 'closing_date tidak boleh setelah actual_date.');
        }

        return [$closingDate, $actualDate, self::officeCodes($input['kode_kantor'] ?? null)];
    }

    /** @param array<string, mixed> $input */
    private static function dateField(array $input, string $field): string
    {
        $value = $input[$field] ?? null;
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            sendResponse(400, "{$field} wajib berupa tanggal dengan format YYYY-MM-DD.");
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if (
            !$date instanceof DateTimeImmutable
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            sendResponse(400, "{$field} bukan tanggal kalender yang valid.");
        }

        return $value;
    }

    /** @return array<int, string> */
    private static function officeCodes($value): array
    {
        if (
            !is_array($value)
            || $value === []
            || array_keys($value) !== range(0, count($value) - 1)
        ) {
            sendResponse(400, 'kode_kantor wajib berupa array kode kantor yang tidak kosong.');
        }
        if (count($value) > 100) {
            sendResponse(400, 'kode_kantor maksimal berisi 100 kode kantor.');
        }

        $codes = [];
        foreach ($value as $code) {
            if (!is_string($code)) {
                sendResponse(400, 'Setiap kode_kantor harus berupa string.');
            }

            $code = trim($code);
            if (!preg_match('/^[A-Za-z0-9_-]{1,5}$/D', $code)) {
                sendResponse(400, 'Setiap kode_kantor harus berisi 1 sampai 5 huruf, angka, garis bawah, atau tanda hubung.');
            }
            $codes[$code] = $code;
        }

        return array_values($codes);
    }
}
