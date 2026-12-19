<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/HierarchyService.php';
require_once dirname(__DIR__, 3) . '/Core/Http/ApiRequest.php';
require_once dirname(__DIR__, 4) . '/helpers/response.php';

final class HierarchyController
{
    public static function employeeChain(): void
    {
        $idPeg = ApiRequest::route('id_peg');
        if ($idPeg === null || $idPeg === '' || strlen($idPeg) > 80 || preg_match('/^[A-Za-z0-9._-]+$/D', $idPeg) !== 1) {
            sendResponse(400, 'Format id_peg tidak valid.');
        }

        $asOf = $_GET['as_of'] ?? null;
        if (!is_string($asOf)) {
            sendResponse(422, 'Parameter as_of wajib diisi dengan format YYYY-MM-DD.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $asOf);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (
            $date === false
            || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $date->format('Y-m-d') !== $asOf
        ) {
            sendResponse(422, 'Parameter as_of harus berupa tanggal kalender yang valid dengan format YYYY-MM-DD.');
        }

        try {
            $data = HierarchyService::employeeChain($idPeg, $asOf);
        } catch (SimpegHierarchyException $exception) {
            sendResponse($exception->httpStatus, $exception->getMessage());
        } catch (Throwable $exception) {
            error_log('[API] SIMPEG hierarchy lookup failed: ' . $exception->getMessage());
            sendResponse(503, 'Data SIMPEG untuk penempatan dan rantai atasan sementara tidak tersedia.');
        }

        sendResponse(200, 'OK', $data);
    }
}
