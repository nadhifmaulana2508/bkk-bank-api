<?php
declare(strict_types=1);

require_once __DIR__ . '/FileStorageService.php';
require_once dirname(__DIR__) . '/auth/AppTokenAuthenticator.php';
require_once dirname(__DIR__, 2) . '/Core/Http/ApiRequest.php';
require_once dirname(__DIR__, 3) . '/helpers/response.php';

final class FileController
{
    public static function upload(): void
    {
        $applicationId = self::applicationId();
        $file = $_FILES['file'] ?? null;
        if (!is_array($file) || is_array($file['name'] ?? null)) {
            sendResponse(400, "Field 'file' wajib berisi satu file.");
        }

        $uploadError = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if (!is_int($uploadError)) {
            sendResponse(400, 'Data upload tidak valid.');
        }
        if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
            sendResponse(413, 'Ukuran file melebihi batas upload server.');
        }
        if ($uploadError !== UPLOAD_ERR_OK) {
            sendResponse($uploadError === UPLOAD_ERR_NO_FILE ? 400 : 500, 'Upload file gagal.');
        }

        $temporaryPath = $file['tmp_name'] ?? null;
        $clientName = $file['name'] ?? null;
        if (
            !is_string($temporaryPath)
            || !is_uploaded_file($temporaryPath)
            || !is_string($clientName)
        ) {
            sendResponse(400, 'File upload tidak valid.');
        }

        $size = filesize($temporaryPath);
        if (!is_int($size) || $size < 1) {
            sendResponse(400, 'File kosong atau tidak dapat dibaca.');
        }
        if ($size > FileStorageService::maxFileBytes()) {
            sendResponse(413, 'Ukuran file melebihi batas upload.');
        }

        $savedFile = FileStorageService::store($temporaryPath, $clientName, $applicationId);
        $savedFile['download_url'] = self::contentUrl((string) $savedFile['id']);

        sendResponse(201, 'File berhasil diunggah.', $savedFile);
    }

    public static function show(): void
    {
        $file = self::findOwnedFile();
        sendResponse(200, 'OK', self::present($file));
    }

    public static function content(): void
    {
        $file = self::findOwnedFile();
        FileStorageService::stream($file);
    }

    /** @return array<string, mixed> */
    private static function findOwnedFile(): array
    {
        $id = ApiRequest::route('id');
        if (!is_string($id) || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/', $id)) {
            sendResponse(404, 'File tidak ditemukan.');
        }

        $file = FileStorageService::find($id, self::applicationId());
        if ($file === null) {
            sendResponse(404, 'File tidak ditemukan.');
        }

        return $file;
    }

    private static function applicationId(): int
    {
        $application = AppTokenAuthenticator::current();
        $applicationId = is_array($application) ? (int) ($application['id'] ?? 0) : 0;
        if ($applicationId < 1) {
            sendResponse(403, 'Aplikasi belum terautentikasi.');
        }

        return $applicationId;
    }

    /** @param array<string, mixed> $file */
    private static function present(array $file): array
    {
        $metadata = FileStorageService::metadata($file);
        $metadata['download_url'] = self::contentUrl((string) $metadata['id']);

        return $metadata;
    }

    private static function contentUrl(string $id): string
    {
        $basePath = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
        if ($basePath === '/' || $basePath === '.') {
            $basePath = '';
        }

        return $basePath . '/api/v1/files/' . rawurlencode($id) . '/content';
    }
}
