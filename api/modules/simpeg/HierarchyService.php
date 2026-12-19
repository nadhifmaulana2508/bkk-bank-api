<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/config/db.php';

final class SimpegHierarchyException extends RuntimeException
{
    public int $httpStatus;

    public function __construct(int $httpStatus, string $message)
    {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
    }
}

final class HierarchyService
{
    private const MAX_CHAIN_LENGTH = 60;

    /** @return array<string, mixed> */
    public static function employeeChain(string $idPeg, string $asOf): array
    {
        global $pdo;

        $assignments = self::effectiveAssignmentsForEmployee($pdo, $idPeg, $asOf);
        if ($assignments === []) {
            throw new SimpegHierarchyException(404, 'Pegawai atau penempatan efektif tidak ditemukan pada tanggal as_of.');
        }
        if (count($assignments) > 1) {
            throw new SimpegHierarchyException(409, 'Terdapat lebih dari satu penempatan efektif untuk pegawai pada tanggal as_of.');
        }

        $placement = self::normalizeAssignment($assignments[0]);
        $parentCode = trim((string) ($placement['parent_kode_jabatan'] ?? ''));
        if (self::isBranchHead($placement)) {
            $parentCode = self::regionalHeadPositionCode($pdo);
        }

        $chain = [];
        $updatedAt = $placement['assignment_updated_at'];
        $visited = [];
        for ($depth = 0; $parentCode !== '' && $depth < self::MAX_CHAIN_LENGTH; $depth++) {
            if (isset($visited[$parentCode])) {
                throw new SimpegHierarchyException(503, 'Hirarki jabatan SIMPEG memiliki siklus parent yang tidak valid.');
            }
            $visited[$parentCode] = true;

            $parentPosition = self::masterPosition($pdo, $parentCode);
            if ($parentPosition === null) {
                throw new SimpegHierarchyException(503, 'Kode jabatan atasan tidak ditemukan pada master jabatan SIMPEG.');
            }

            $officeCode = self::targetOfficeCode($pdo, $placement, (string) ($parentPosition['lingkup'] ?? ''));
            if ($officeCode === null) {
                throw new SimpegHierarchyException(503, 'Pemetaan kantor untuk mencari rantai atasan belum tersedia.');
            }

            $holders = self::effectiveAssignmentsForPosition($pdo, $parentCode, $officeCode, $asOf);
            if (count($holders) > 1) {
                throw new SimpegHierarchyException(409, 'Terdapat lebih dari satu pemegang jabatan atasan pada tanggal as_of.');
            }
            if ($holders !== []) {
                $holder = self::normalizeAssignment($holders[0]);
                $chain[] = $holder;
                if (is_string($holder['assignment_updated_at']) && $holder['assignment_updated_at'] > (string) $updatedAt) {
                    $updatedAt = $holder['assignment_updated_at'];
                }
            }

            // Lanjutkan parent meskipun posisi ini kosong agar jabatan kosong dapat dilewati.
            $parentCode = trim((string) ($parentPosition['parent_kode_jabatan'] ?? ''));
        }

        if ($parentCode !== '') {
            throw new SimpegHierarchyException(503, 'Rantai atasan melebihi batas kedalaman yang diizinkan.');
        }

        $placement['atasan_id_peg'] = $chain[0]['id_peg'] ?? null;
        $publicChain = [];
        foreach ($chain as $index => $manager) {
            $manager['urutan'] = $index + 1;
            $manager['atasan_id_peg'] = $chain[$index + 1]['id_peg'] ?? null;
            $publicChain[] = self::publicAssignment($manager);
        }

        return [
            'as_of' => $asOf,
            'pegawai' => [
                'id_peg' => $placement['id_peg'],
                'nama' => $placement['nama'],
                'status_aktif_saat_ini' => $placement['status_aktif_saat_ini'],
                'penempatan_efektif' => self::publicAssignment($placement),
            ],
            'rantai_atasan' => $publicChain,
            'updated_at' => $updatedAt,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function effectiveAssignmentsForEmployee(PDO $pdo, string $idPeg, string $asOf): array
    {
        $statement = $pdo->prepare(self::assignmentSelect() . '
            WHERE CAST(j.id_peg AS CHAR) = :id_peg
              AND j.tmt_jabatan <= :as_of_start
              AND (
                    j.sampai_tgl IS NULL
                    OR j.sampai_tgl = \'0000-00-00\'
                    OR j.sampai_tgl >= :as_of_end
              )
            ORDER BY j.tmt_jabatan DESC, j.id_jab DESC
            LIMIT 2');
        $statement->execute([
            'id_peg' => $idPeg,
            'as_of_start' => $asOf,
            'as_of_end' => $asOf,
        ]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<int, array<string, mixed>> */
    private static function effectiveAssignmentsForPosition(PDO $pdo, string $kodeJabatan, string $kodeUnit, string $asOf): array
    {
        $statement = $pdo->prepare(self::assignmentSelect() . '
            WHERE CAST(j.kode_jabatan AS CHAR) = :kode_jabatan
              AND CAST(j.unit_kerja AS CHAR) = :kode_unit
              AND j.tmt_jabatan <= :as_of_start
              AND (
                    j.sampai_tgl IS NULL
                    OR j.sampai_tgl = \'0000-00-00\'
                    OR j.sampai_tgl >= :as_of_end
              )
            ORDER BY j.tmt_jabatan DESC, j.id_jab DESC
            LIMIT 2');
        $statement->execute([
            'kode_jabatan' => $kodeJabatan,
            'kode_unit' => $kodeUnit,
            'as_of_start' => $asOf,
            'as_of_end' => $asOf,
        ]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function assignmentSelect(): string
    {
        return '
            SELECT
                CAST(j.id_jab AS CHAR) AS id_jab,
                CAST(j.id_peg AS CHAR) AS id_peg,
                p.nama,
                CAST(p.status_aktif AS CHAR) AS status_aktif_saat_ini,
                CAST(j.kode_jabatan AS CHAR) AS kode_jabatan,
                COALESCE(NULLIF(mj.nama_jabatan, \'\'), NULLIF(j.jabatan, \'\')) AS nama_jabatan,
                CAST(mj.parent_kode_jabatan AS CHAR) AS parent_kode_jabatan,
                CAST(mj.group_jabatan AS CHAR) AS group_jabatan,
                CAST(mj.level AS CHAR) AS level,
                CAST(mj.lingkup AS CHAR) AS lingkup,
                CAST(j.unit_kerja AS CHAR) AS kode_unit,
                k.nama_kantor AS nama_unit,
                CAST(k.kode_kantor_detail AS CHAR) AS kode_kantor_detail,
                CAST(k.kode_cabang AS CHAR) AS kode_cabang,
                k.nama_kantor,
                CAST(k.level AS CHAR) AS level_kantor,
                j.tmt_jabatan,
                CASE
                    WHEN j.sampai_tgl IS NULL OR j.sampai_tgl = \'0000-00-00\' THEN NULL
                    ELSE j.sampai_tgl
                END AS sampai_tgl,
                CAST(j.status_jab AS CHAR) AS status_jab_saat_ini,
                DATE_FORMAT(COALESCE(j.updated_at, j.created_at), \'%Y-%m-%dT%H:%i:%s+07:00\') AS assignment_updated_at
            FROM tb_jabatan AS j
            INNER JOIN tb_pegawai AS p ON p.id_peg = j.id_peg
            LEFT JOIN tb_master_jabatan AS mj
                ON CAST(mj.kode_jabatan AS CHAR) = CAST(j.kode_jabatan AS CHAR)
            LEFT JOIN tb_kantor AS k
                ON CAST(k.kode_kantor_detail AS CHAR) = CAST(j.unit_kerja AS CHAR)';
    }

    /** @return array<string, mixed>|null */
    private static function masterPosition(PDO $pdo, string $kodeJabatan): ?array
    {
        $statement = $pdo->prepare(
            'SELECT
                CAST(kode_jabatan AS CHAR) AS kode_jabatan,
                CAST(parent_kode_jabatan AS CHAR) AS parent_kode_jabatan,
                CAST(lingkup AS CHAR) AS lingkup
             FROM tb_master_jabatan
             WHERE CAST(kode_jabatan AS CHAR) = :kode_jabatan
             LIMIT 2'
        );
        $statement->execute(['kode_jabatan' => $kodeJabatan]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) > 1) {
            throw new SimpegHierarchyException(503, 'Kode jabatan tidak unik pada master jabatan SIMPEG.');
        }

        return $rows[0] ?? null;
    }

    private static function regionalHeadPositionCode(PDO $pdo): string
    {
        $statement = $pdo->prepare(
            "SELECT CAST(kode_jabatan AS CHAR) AS kode_jabatan
             FROM tb_master_jabatan
             WHERE UPPER(TRIM(lingkup)) IN ('KW', 'KANWIL', 'KANTOR WILAYAH')
               AND UPPER(TRIM(group_jabatan)) = 'PE'
               AND (
                    LOWER(TRIM(level)) = 'kepala kantor wilayah'
                    OR LOWER(TRIM(nama_jabatan)) LIKE 'kepala kantor wilayah%'
               )
             LIMIT 2"
        );
        $statement->execute();
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || trim((string) ($rows[0]['kode_jabatan'] ?? '')) === '') {
            throw new SimpegHierarchyException(503, 'Master jabatan Kepala Kantor Wilayah belum tersedia atau tidak unik.');
        }

        return (string) $rows[0]['kode_jabatan'];
    }

    private static function targetOfficeCode(PDO $pdo, array $placement, string $lingkup): ?string
    {
        $scope = strtoupper(trim($lingkup));
        $sourceLevel = strtoupper(trim((string) ($placement['level_kantor'] ?? '')));
        $currentOffice = trim((string) ($placement['kode_kantor_detail'] ?? ''));
        $branchCode = self::normalizeBranchCode((string) ($placement['kode_cabang'] ?? ''));

        if (in_array($scope, ['KP', 'PUSAT', 'KANTOR PUSAT'], true)) {
            return '000000';
        }
        if (in_array($scope, ['KW', 'KANWIL', 'KANTOR WILAYAH'], true)) {
            if (in_array($sourceLevel, ['KW', 'KANWIL'], true) && $currentOffice !== '') {
                return $currentOffice;
            }
            return self::regionalOfficeCode($branchCode);
        }
        if (in_array($scope, ['KC', 'CABANG', 'KANTOR CABANG'], true)) {
            if ($sourceLevel === 'KC' && $currentOffice !== '') {
                return $currentOffice;
            }
            return self::branchOfficeCode($pdo, $branchCode);
        }
        if (in_array($scope, ['KK', 'KANKAS', 'KANTOR KAS'], true)) {
            return $sourceLevel === 'KK' && $currentOffice !== '' ? $currentOffice : null;
        }

        return $currentOffice !== '' ? $currentOffice : null;
    }

    private static function branchOfficeCode(PDO $pdo, ?string $branchCode): ?string
    {
        if ($branchCode === null) {
            return null;
        }
        $statement = $pdo->prepare(
            "SELECT CAST(kode_kantor_detail AS CHAR) AS kode_kantor_detail
             FROM tb_kantor
             WHERE UPPER(TRIM(level)) = 'KC'
               AND LPAD(CAST(kode_cabang AS CHAR), 3, '0') = :kode_cabang
             LIMIT 2"
        );
        $statement->execute(['kode_cabang' => $branchCode]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) > 1) {
            throw new SimpegHierarchyException(503, 'Kode cabang memiliki lebih dari satu kantor KC pada master kantor.');
        }

        return isset($rows[0]['kode_kantor_detail']) ? (string) $rows[0]['kode_kantor_detail'] : null;
    }

    private static function regionalOfficeCode(?string $branchCode): ?string
    {
        if ($branchCode === null || !ctype_digit($branchCode)) {
            return null;
        }
        $branch = (int) $branchCode;
        return match (true) {
            $branch >= 1 && $branch <= 7 => '000001',
            $branch >= 8 && $branch <= 14 => '000002',
            $branch >= 15 && $branch <= 21 => '000003',
            $branch >= 22 && $branch <= 28 => '000004',
            default => null,
        };
    }

    private static function normalizeBranchCode(string $branchCode): ?string
    {
        $branchCode = trim($branchCode);
        if ($branchCode === '' || !ctype_digit($branchCode)) {
            return null;
        }

        return str_pad($branchCode, 3, '0', STR_PAD_LEFT);
    }

    private static function isBranchHead(array $placement): bool
    {
        if (strtoupper(trim((string) ($placement['group_jabatan'] ?? ''))) !== 'PE') {
            return false;
        }
        $title = strtolower(trim((string) ($placement['nama_jabatan'] ?? '')));
        $level = strtolower(trim((string) ($placement['level'] ?? '')));

        return str_starts_with($title, 'kepala cabang') || str_starts_with($level, 'kepala cabang');
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private static function normalizeAssignment(array $row): array
    {
        foreach (['id_jab', 'id_peg', 'status_aktif_saat_ini', 'kode_jabatan', 'parent_kode_jabatan', 'group_jabatan', 'level', 'lingkup', 'kode_unit', 'kode_kantor_detail', 'kode_cabang', 'level_kantor'] as $field) {
            if (isset($row[$field])) {
                $row[$field] = (string) $row[$field];
            }
        }
        if (($row['sampai_tgl'] ?? null) === '0000-00-00' || ($row['sampai_tgl'] ?? null) === '') {
            $row['sampai_tgl'] = null;
        }
        return $row;
    }

    /** @param array<string, mixed> $assignment @return array<string, mixed> */
    private static function publicAssignment(array $assignment): array
    {
        $fields = [
            'id_jab', 'id_peg', 'nama', 'status_aktif_saat_ini', 'kode_jabatan',
            'nama_jabatan', 'group_jabatan', 'level', 'lingkup', 'parent_kode_jabatan',
            'kode_unit', 'nama_unit', 'kode_kantor_detail', 'kode_cabang', 'nama_kantor',
            'level_kantor', 'atasan_id_peg', 'tmt_jabatan', 'sampai_tgl', 'status_jab_saat_ini',
        ];
        $public = [];
        foreach ($fields as $field) {
            $public[$field] = $assignment[$field] ?? null;
        }
        if (isset($assignment['urutan'])) {
            $public = ['urutan' => $assignment['urutan']] + $public;
        }
        return $public;
    }
}
