<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/config/env.php';
require_once dirname(__DIR__, 3) . '/helpers/response.php';

final class FileStorageService
{
    private const MAX_FILE_BYTES = 3145728;
    private const MAX_IMAGE_PIXELS = 20000000;

    public static function maxFileBytes(): int
    {
        return self::MAX_FILE_BYTES;
    }

    /** @return array<string, mixed> */
    public static function store(string $temporaryPath, string $clientName, int $applicationId): array
    {
        $originalName = self::safeFilename($clientName);
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($temporaryPath);
        $mime = is_string($mime) && preg_match('#^[A-Za-z0-9!#$&^_.+-]+/[A-Za-z0-9!#$&^_.+-]+$#', $mime)
            ? $mime
            : 'application/octet-stream';

        $originalSize = filesize($temporaryPath);
        if (!is_int($originalSize) || $originalSize < 1 || $originalSize > self::MAX_FILE_BYTES) {
            throw new RuntimeException('Uploaded file is empty or exceeds the upload limit.');
        }

        $id = self::uuid();
        $relativeDirectory = 'uploads/' . $applicationId . '/' . $id;
        $directory = self::storagePath($relativeDirectory);
        if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create private upload directory.');
        }

        $storedPath = $directory . DIRECTORY_SEPARATOR . 'file.bin';
        $relativeStoredPath = $relativeDirectory . '/file.bin';
        $candidate = null;

        try {
            $candidate = self::optimize($temporaryPath, $mime, $originalName, $directory);
            $storedName = $originalName;
            $storedMime = $mime;
            $method = null;

            if (is_array($candidate)) {
                $candidateSize = filesize($candidate['path']);
                if (is_int($candidateSize) && $candidateSize < $originalSize) {
                    if (!@rename($candidate['path'], $storedPath)) {
                        throw new RuntimeException('Unable to save optimized file.');
                    }
                    $storedName = $candidate['name'];
                    $storedMime = $candidate['mime'];
                    $method = $candidate['method'];
                } else {
                    @unlink($candidate['path']);
                    if (!move_uploaded_file($temporaryPath, $storedPath)) {
                        throw new RuntimeException('Unable to move uploaded file into private storage.');
                    }
                }
            } elseif (!move_uploaded_file($temporaryPath, $storedPath)) {
                throw new RuntimeException('Unable to move uploaded file into private storage.');
            }

            $storedSize = filesize($storedPath);
            if (!is_int($storedSize) || $storedSize < 1) {
                throw new RuntimeException('Stored file is empty or unreadable.');
            }

            $pdo = self::database();
            $statement = $pdo->prepare(
                'INSERT INTO api_uploaded_files
                    (id, application_id, original_name, original_mime, original_size,
                     stored_name, stored_mime, stored_size, storage_key, optimizer)
                 VALUES
                    (:id, :application_id, :original_name, :original_mime, :original_size,
                     :stored_name, :stored_mime, :stored_size, :storage_key, :optimizer)'
            );
            $statement->execute([
                'id' => $id,
                'application_id' => $applicationId,
                'original_name' => $originalName,
                'original_mime' => $mime,
                'original_size' => $originalSize,
                'stored_name' => $storedName,
                'stored_mime' => $storedMime,
                'stored_size' => $storedSize,
                'storage_key' => $relativeStoredPath,
                'optimizer' => $method,
            ]);

            return self::presentMetadata([
                'id' => $id,
                'original_name' => $originalName,
                'original_mime' => $mime,
                'original_size' => $originalSize,
                'stored_name' => $storedName,
                'stored_mime' => $storedMime,
                'stored_size' => $storedSize,
                'storage_key' => $relativeStoredPath,
                'optimizer' => $method,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $exception) {
            if (is_array($candidate)) {
                @unlink($candidate['path']);
            }
            @unlink($storedPath);
            @rmdir($directory);
            throw $exception;
        }
    }

    /** @return array<string, mixed>|null */
    public static function find(string $id, int $applicationId): ?array
    {
        $statement = self::database()->prepare(
            'SELECT id, original_name, original_mime, original_size,
                    stored_name, stored_mime, stored_size, storage_key,
                    optimizer, created_at
             FROM api_uploaded_files
             WHERE id = :id AND application_id = :application_id
             LIMIT 1'
        );
        $statement->execute(['id' => $id, 'application_id' => $applicationId]);
        $file = $statement->fetch();

        return is_array($file) ? $file : null;
    }

    /** @param array<string, mixed> $file @return array<string, mixed> */
    public static function metadata(array $file): array
    {
        return self::presentMetadata($file);
    }

    /** @param array<string, mixed> $file */
    public static function stream(array $file): void
    {
        $path = self::storagePath((string) $file['storage_key']);
        if (!is_file($path) || !is_readable($path)) {
            sendResponse(404, 'File tidak ditemukan.');
        }

        $name = (string) $file['stored_name'];
        $mime = (string) $file['stored_mime'];
        if (preg_match('#^[A-Za-z0-9!#$&^_.+-]+/[A-Za-z0-9!#$&^_.+-]+$#', $mime) !== 1) {
            $mime = 'application/octet-stream';
        }

        header_remove('Content-Type');
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="download"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Content-Length: ' . (string) filesize($path));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        addResponseTimeHeader();
        readfile($path);
        exit;
    }

    /** @param array<string, mixed> $file @return array<string, mixed> */
    private static function presentMetadata(array $file): array
    {
        $originalSize = (int) $file['original_size'];
        $storedSize = (int) $file['stored_size'];
        $applied = $file['optimizer'] !== null;

        return [
            'id' => (string) $file['id'],
            'original_name' => (string) $file['original_name'],
            'mime_type' => (string) $file['original_mime'],
            'original_size' => $originalSize,
            'stored_name' => (string) $file['stored_name'],
            'stored_mime_type' => (string) $file['stored_mime'],
            'stored_size' => $storedSize,
            'optimization_applied' => $applied,
            'optimization_method' => $file['optimizer'] !== null ? (string) $file['optimizer'] : null,
            'saved_bytes' => max(0, $originalSize - $storedSize),
            'saved_percent' => $originalSize > 0
                ? round(max(0, ($originalSize - $storedSize) / $originalSize) * 100, 2)
                : 0,
            'created_at' => (string) $file['created_at'],
        ];
    }

    /** @return array{path:string,mime:string,name:string,method:string}|null */
    private static function optimize(string $source, string $mime, string $originalName, string $directory): ?array
    {
        if ($mime === 'application/pdf') {
            return self::optimizePdf($source, $originalName, $directory);
        }

        if (in_array($mime, ['image/jpeg', 'image/png', 'image/bmp', 'image/x-ms-bmp'], true)) {
            return self::optimizeImage($source, $mime, $originalName, $directory);
        }

        return null;
    }

    /** @return array{path:string,mime:string,name:string,method:string}|null */
    private static function optimizePdf(string $source, string $originalName, string $directory): ?array
    {
        if (!function_exists('proc_open')) {
            return null;
        }

        $bytes = @file_get_contents($source);
        if (
            !is_string($bytes)
            || preg_match('/\/ByteRange\b|\/Type\s*\/Sig\b|\/FT\s*\/Sig\b/', $bytes) === 1
        ) {
            return null;
        }

        $binary = trim((string) app_env_value('QPDF_BIN', 'qpdf'));
        if ($binary === '') {
            return null;
        }

        $output = $directory . DIRECTORY_SEPARATOR . '.candidate-' . bin2hex(random_bytes(8)) . '.pdf';
        $log = $output . '.log';
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $log, 'w'],
            2 => ['file', $log, 'a'],
        ];

        try {
            $options = PHP_OS_FAMILY === 'Windows' ? ['bypass_shell' => true] : [];
            $process = @proc_open([
                $binary,
                '--object-streams=generate',
                '--stream-data=compress',
                '--recompress-flate',
                '--compression-level=9',
                $source,
                $output,
            ], $descriptors, $pipes, $directory, null, $options);
            if (!is_resource($process)) {
                return null;
            }
            if (isset($pipes[0]) && is_resource($pipes[0])) {
                fclose($pipes[0]);
            }
            $exitCode = proc_close($process);
        } catch (Throwable $exception) {
            $exitCode = -1;
        } finally {
            @unlink($log);
        }

        $originalSize = filesize($source);
        $outputSize = is_file($output) ? filesize($output) : false;
        $outputMime = is_file($output) ? (new finfo(FILEINFO_MIME_TYPE))->file($output) : false;
        if (
            $exitCode !== 0
            || !is_int($originalSize)
            || !is_int($outputSize)
            || $outputSize >= $originalSize
            || $outputMime !== 'application/pdf'
        ) {
            @unlink($output);
            return null;
        }

        return [
            'path' => $output,
            'mime' => 'application/pdf',
            'name' => $originalName,
            'method' => 'qpdf_lossless',
        ];
    }

    /** @return array{path:string,mime:string,name:string,method:string}|null */
    private static function optimizeImage(string $source, string $mime, string $originalName, string $directory): ?array
    {
        if (!function_exists('getimagesize') || !function_exists('imagepng')) {
            return null;
        }

        $imageInfo = @getimagesize($source);
        $expectedMime = $mime === 'image/x-ms-bmp' ? 'image/bmp' : $mime;
        if (
            !is_array($imageInfo)
            || ($imageInfo['mime'] ?? null) !== $expectedMime
            || !self::imageSizeAllowed($imageInfo)
        ) {
            return null;
        }

        $sourceBytes = @file_get_contents($source);
        if (!is_string($sourceBytes)) {
            return null;
        }

        if ($mime === 'image/jpeg') {
            if (
                !function_exists('imagecreatefromjpeg')
                || !function_exists('imagewebp')
                || str_contains($sourceBytes, 'ICC_PROFILE')
                || self::hasExifRotation($source)
            ) {
                return null;
            }

            $image = @imagecreatefromjpeg($source);
            if (!$image instanceof GdImage) {
                return null;
            }
            $output = $directory . DIRECTORY_SEPARATOR . '.candidate-' . bin2hex(random_bytes(8)) . '.webp';
            $saved = @imagewebp($image, $output, 94);
            imagedestroy($image);
            $name = self::withExtension((string) pathinfo($originalName, PATHINFO_FILENAME), 'webp');
            return self::validImageCandidate($output, $source, $saved, 'image/webp', $name, 'webp_q94', 0.95);
        }

        if ($mime === 'image/png') {
            if (
                !function_exists('imagecreatefrompng')
                || (int) ($imageInfo['bits'] ?? 8) > 8
                || preg_match('/(?:iCCP|gAMA|cHRM|sRGB|eXIf|pHYs|acTL)/', $sourceBytes) === 1
            ) {
                return null;
            }
            $image = @imagecreatefrompng($source);
            if (!$image instanceof GdImage) {
                return null;
            }
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $output = $directory . DIRECTORY_SEPARATOR . '.candidate-' . bin2hex(random_bytes(8)) . '.png';
            $saved = @imagepng($image, $output, 9, PNG_ALL_FILTERS);
            imagedestroy($image);
            $name = self::withExtension((string) pathinfo($originalName, PATHINFO_FILENAME), 'png');
            return self::validImageCandidate($output, $source, $saved, 'image/png', $name, 'png_lossless', 1.0);
        }

        if (
            in_array($mime, ['image/bmp', 'image/x-ms-bmp'], true)
            && (int) ($imageInfo['bits'] ?? 0) === 24
            && function_exists('imagecreatefrombmp')
        ) {
            $image = @imagecreatefrombmp($source);
            if (!$image instanceof GdImage) {
                return null;
            }
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $output = $directory . DIRECTORY_SEPARATOR . '.candidate-' . bin2hex(random_bytes(8)) . '.png';
            $saved = @imagepng($image, $output, 9, PNG_ALL_FILTERS);
            imagedestroy($image);
            $name = self::withExtension((string) pathinfo($originalName, PATHINFO_FILENAME), 'png');
            return self::validImageCandidate($output, $source, $saved, 'image/png', $name, 'bmp_to_png', 1.0);
        }

        return null;
    }

    /** @param array<int, mixed> $imageInfo */
    private static function imageSizeAllowed(array $imageInfo): bool
    {
        $width = (int) ($imageInfo[0] ?? 0);
        $height = (int) ($imageInfo[1] ?? 0);

        return $width > 0 && $height > 0 && $width <= intdiv(self::MAX_IMAGE_PIXELS, $height);
    }

    private static function hasExifRotation(string $path): bool
    {
        if (!function_exists('exif_read_data')) {
            return false;
        }

        $metadata = @exif_read_data($path, 'IFD0', true);
        $orientation = is_array($metadata)
            ? (int) ($metadata['IFD0']['Orientation'] ?? $metadata['Orientation'] ?? 1)
            : 1;

        return $orientation !== 1;
    }

    /** @return array{path:string,mime:string,name:string,method:string}|null */
    private static function validImageCandidate(
        string $output,
        string $source,
        bool $saved,
        string $mime,
        string $name,
        string $method,
        float $minimumRatio
    ): ?array {
        $originalSize = filesize($source);
        $outputSize = is_file($output) ? filesize($output) : false;
        $sourceInfo = @getimagesize($source);
        $outputInfo = is_file($output) ? @getimagesize($output) : false;
        $minimumSize = is_int($originalSize) ? (int) floor($originalSize * $minimumRatio) : 0;
        if (
            !$saved
            || !is_int($outputSize)
            || $outputSize < 1
            || $outputSize > $minimumSize
            || !is_array($sourceInfo)
            || !is_array($outputInfo)
            || ($outputInfo[0] ?? null) !== ($sourceInfo[0] ?? null)
            || ($outputInfo[1] ?? null) !== ($sourceInfo[1] ?? null)
            || ($outputInfo['mime'] ?? null) !== $mime
        ) {
            @unlink($output);
            return null;
        }

        return ['path' => $output, 'mime' => $mime, 'name' => $name, 'method' => $method];
    }

    private static function safeFilename(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        if (preg_match('//u', $name) !== 1 && function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $name);
            $name = is_string($converted) ? $converted : '';
        }
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim($name, " .\t\n\r\0\x0B");
        if ($name === '' || $name === '.' || $name === '..') {
            return 'upload.bin';
        }

        return function_exists('mb_strcut') ? mb_strcut($name, 0, 240, 'UTF-8') : substr($name, 0, 240);
    }

    private static function withExtension(string $basename, string $extension): string
    {
        $basename = trim($basename, " .\t\n\r\0\x0B");
        if ($basename === '' || $basename === '.' || $basename === '..') {
            $basename = 'upload';
        }

        return self::safeFilename($basename . '.' . $extension);
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-'
            . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }

    private static function storagePath(string $relativePath): string
    {
        if ($relativePath === '' || str_contains($relativePath, '..') || str_starts_with($relativePath, '/')) {
            throw new RuntimeException('Invalid private storage key.');
        }

        return dirname(__DIR__, 3) . '/storage/' . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    }

    private static function database(): PDO
    {
        global $pdo;
        require_once dirname(__DIR__, 3) . '/config/db.php';
        if (!$pdo instanceof PDO) {
            throw new RuntimeException('Database connection unavailable.');
        }

        return $pdo;
    }
}
