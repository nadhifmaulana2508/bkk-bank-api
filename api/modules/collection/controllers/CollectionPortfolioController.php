<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/CollectionPortfolioService.php';
require_once dirname(__DIR__, 2) . '/simpeg/EmployeeService.php';
require_once dirname(__DIR__, 3) . '/Core/Http/ApiRequest.php';
require_once dirname(__DIR__, 3) . '/global/auth/SsoAuthenticator.php';
require_once dirname(__DIR__, 4) . '/helpers/response.php';

final class CollectionPortfolioController
{
    public static function index(): void
    {
        $segment = self::segment();
        $filters = self::filters();
        $user = SsoAuthenticator::user();

        try {
            $profile = self::scopeProfile((string) $user['id_peg']);
            $data = CollectionPortfolioService::search(
                $segment,
                $profile,
                $filters
            );
        } catch (Throwable $exception) {
            error_log('[API] Collection portfolio query failed: ' . $exception->getMessage());
            sendResponse(503, 'Data Collection sedang tidak tersedia.');
        }

        sendResponse(200, 'OK', $data);
    }

    public static function summary(): void
    {
        $segment = self::segment();
        foreach (['search', 'page', 'limit'] as $unsupportedParameter) {
            if (array_key_exists($unsupportedParameter, $_GET)) {
                sendResponse(400, 'Endpoint summary tidak menerima search, page, atau limit.');
            }
        }

        $filters = self::filters();
        if ($filters['hitung_berdasarkan'] !== 'baki_debet') {
            sendResponse(400, 'Endpoint summary V1 hanya mendukung hitung_berdasarkan=baki_debet.');
        }
        $user = SsoAuthenticator::user();

        try {
            $profile = self::scopeProfile((string) $user['id_peg']);
            $data = CollectionPortfolioService::search(
                $segment,
                $profile,
                $filters,
                true
            );
        } catch (Throwable $exception) {
            error_log('[API] Collection portfolio summary failed: ' . $exception->getMessage());
            sendResponse(503, 'Ringkasan Collection sedang tidak tersedia.');
        }

        sendResponse(200, 'Ringkasan Collection berhasil dimuat.', [
            'segment' => $data['segment'],
            'closing_date' => $data['closing_date'],
            'actual_date' => $data['actual_date'],
            'hitung_berdasarkan' => $data['hitung_berdasarkan'],
            'scope' => $data['scope'],
            'summary' => $data['summary'],
        ]);
    }

    public static function detail(): void
    {
        $segment = self::segment();
        $filters = self::filters();
        $officeCode = ApiRequest::route('kode_kantor');
        $accountNumber = ApiRequest::route('no_rekening');

        if (!is_string($officeCode) || !preg_match('/^\d{3}$/D', $officeCode)) {
            sendResponse(400, 'kode_kantor pada path harus berisi 3 digit.');
        }
        if (
            !is_string($accountNumber)
            || !preg_match('/^[A-Za-z0-9_-]{1,50}$/D', $accountNumber)
        ) {
            sendResponse(400, 'no_rekening pada path tidak valid.');
        }

        $filters['kode_kantor'] = $officeCode;
        $filters['no_rekening'] = $accountNumber;
        $filters['search'] = '';
        $filters['page'] = 1;
        $filters['limit'] = 1;
        $user = SsoAuthenticator::user();

        try {
            $profile = self::scopeProfile((string) $user['id_peg']);
            $data = CollectionPortfolioService::search(
                $segment,
                $profile,
                $filters
            );
        } catch (Throwable $exception) {
            error_log('[API] Collection portfolio detail query failed: ' . $exception->getMessage());
            sendResponse(503, 'Data Collection sedang tidak tersedia.');
        }

        $item = $data['items'][0] ?? null;
        if (!is_array($item)) {
            sendResponse(404, 'Rekening tidak ditemukan dalam scope Collection pegawai ini.');
        }

        sendResponse(200, 'OK', [
            'segment' => $segment,
            'closing_date' => $data['closing_date'],
            'actual_date' => $data['actual_date'],
            'kewajiban_snapshot_date' => $data['kewajiban_snapshot_date'],
            'hitung_berdasarkan' => $data['hitung_berdasarkan'],
            'filter_status_pembayaran' => $data['filter_status_pembayaran'],
            'item' => $item,
        ]);
    }

    private static function segment(): string
    {
        $segment = strtoupper((string) ApiRequest::route('segment'));
        if (!in_array($segment, ['ALL', 'SC', 'FE', 'BE'], true)) {
            sendResponse(404, 'Segment Collection tidak tersedia.');
        }

        return $segment;
    }

    /** @return array{employee_id:string,branch_code:string,job_position:string,level:string,unit_level:string,kode_unit:string,unit_name:string} */
    private static function scopeProfile(string $employeeId): array
    {
        $profile = EmployeeService::findCurrentProfileByIdPeg($employeeId);
        $branchCode = is_array($profile) ? (string) ($profile['kode'] ?? '') : '';
        $jobPosition = is_array($profile) ? (string) ($profile['job_position'] ?? '') : '';
        $positionLevel = is_array($profile) ? (string) ($profile['level'] ?? '') : '';
        $unitLevel = is_array($profile) ? strtoupper(trim((string) ($profile['unit_level'] ?? ''))) : '';
        $unitName = is_array($profile) ? (string) ($profile['unit_name'] ?? '') : '';
        $isHeadOffice = $unitLevel === 'KP'
            || str_contains(strtolower($jobPosition . ' ' . $positionLevel), 'pusat');
        $isKorwil = $unitLevel === 'KW'
            || str_contains(strtolower($jobPosition . ' ' . $positionLevel), 'korwil');
        $hasBranchCode = preg_match('/^\d{1,3}$/D', trim($branchCode)) === 1;
        if (!is_array($profile) || (!$hasBranchCode && !$isHeadOffice && !$isKorwil)) {
            sendResponse(403, 'Profil jabatan aktif atau kode cabang pegawai tidak tersedia.');
        }

        return [
            'employee_id' => $employeeId,
            'branch_code' => $hasBranchCode ? str_pad(trim($branchCode), 3, '0', STR_PAD_LEFT) : '000',
            'job_position' => $jobPosition,
            'level' => $positionLevel,
            'unit_level' => $unitLevel,
            'kode_unit' => (string) ($profile['kode_unit'] ?? ''),
            'unit_name' => $unitName,
        ];
    }

    /**
     * @return array{
     *   closing_date:string,
     *   actual_date:string,
     *   hitung_berdasarkan:string,
     *   kode_kantor:?string,
     *   kode_ao:?string,
     *   status_pembayaran:?string,
     *   search:string,
     *   page:int,
     *   limit:int,
     *   no_rekening:?string
     * }
     */
    private static function filters(): array
    {
        $closingDate = self::dateValue($_GET['closing_date'] ?? null, 'closing_date');
        $actualDate = self::dateValue($_GET['actual_date'] ?? null, 'actual_date');
        if ($closingDate > $actualDate) {
            sendResponse(400, 'closing_date tidak boleh setelah actual_date.');
        }

        $closing = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $closingDate,
            new DateTimeZone('Asia/Jakarta')
        );
        if (!$closing instanceof DateTimeImmutable || $closing->format('Y-m-d') !== $closing->format('Y-m-t')) {
            sendResponse(400, 'closing_date harus merupakan tanggal akhir bulan.');
        }

        $basis = $_GET['hitung_berdasarkan'] ?? null;
        if (!is_string($basis) || !in_array($basis, ['baki_debet', 'saldo_bank'], true)) {
            sendResponse(400, 'hitung_berdasarkan wajib diisi dengan baki_debet atau saldo_bank.');
        }

        $office = $_GET['kode_kantor'] ?? null;
        if ($office !== null) {
            if (!is_string($office) || !preg_match('/^\d{1,3}$/D', trim($office))) {
                sendResponse(400, 'kode_kantor harus berupa 1 sampai 3 digit.');
            }
            $office = str_pad(trim($office), 3, '0', STR_PAD_LEFT);
        }

        $ao = $_GET['kode_ao'] ?? null;
        if ($ao !== null) {
            if (
                !is_string($ao)
                || !preg_match('/^[A-Za-z0-9._-]{1,80}$/D', trim($ao))
            ) {
                sendResponse(400, 'kode_ao tidak valid.');
            }
            $ao = trim($ao);
        }

        $paymentStatus = $_GET['status_pembayaran'] ?? 'semua';
        if (!is_string($paymentStatus)) {
            sendResponse(400, 'status_pembayaran harus semua, sudah_bayar, atau belum_bayar.');
        }
        $paymentStatus = strtolower(trim($paymentStatus));
        if (!in_array($paymentStatus, ['semua', 'sudah_bayar', 'belum_bayar'], true)) {
            sendResponse(400, 'status_pembayaran harus semua, sudah_bayar, atau belum_bayar.');
        }

        $search = $_GET['search'] ?? '';
        if (!is_string($search) || strlen($search) > 100) {
            sendResponse(400, 'search maksimal 100 karakter.');
        }

        $page = self::positiveInteger($_GET['page'] ?? '1', 'page');
        $limit = self::positiveInteger($_GET['limit'] ?? '20', 'limit');
        if ($limit > 100) {
            sendResponse(400, 'limit maksimal 100.');
        }
        if ($page > intdiv(PHP_INT_MAX, $limit)) {
            sendResponse(400, 'page terlalu besar.');
        }

        return [
            'closing_date' => $closingDate,
            'actual_date' => $actualDate,
            'hitung_berdasarkan' => $basis,
            'kode_kantor' => $office,
            'kode_ao' => $ao,
            'status_pembayaran' => $paymentStatus === 'semua' ? null : strtoupper($paymentStatus),
            'search' => trim($search),
            'page' => $page,
            'limit' => $limit,
            'no_rekening' => null,
        ];
    }

    private static function dateValue($value, string $field): string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            sendResponse(400, "{$field} wajib memakai format YYYY-MM-DD.");
        }

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $value,
            new DateTimeZone('Asia/Jakarta')
        );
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

    private static function positiveInteger($value, string $field): int
    {
        $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_int($parsed)) {
            sendResponse(400, "{$field} harus berupa bilangan bulat positif.");
        }

        return $parsed;
    }
}
