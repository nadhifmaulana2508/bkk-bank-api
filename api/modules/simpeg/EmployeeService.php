<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/config/db.php';

final class EmployeeService
{
    /**
     * Search active employee profiles by employee ID and/or name.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function searchActive(
        ?string $idPeg = null,
        ?string $name = null,
        bool $includeProfileFields = false,
        bool $includeBranchCode = false,
        bool $includeSearchFields = false
    ): array
    {
        global $pdo;

        $columns = [
            'j.id_peg AS employee_id',
            'p.nama AS full_name',
        ];
        if ($includeProfileFields) {
            $columns = array_merge($columns, [
                'p.email',
                'p.telp',
                'k.nama_kantor AS branch_name',
                'mj.nama_unit_kerja AS unit_kerja',
                'mj.nama_jabatan AS job_position',
                'mj.level',
                'mj.group_jabatan',
            ]);
            if ($includeBranchCode) {
                array_unshift($columns, 'k.kode_cabang AS kode');
            }
        }
        if ($includeSearchFields) {
            $columns = array_merge($columns, [
                'k.kode_cabang AS kode',
                'mj.nama_jabatan AS job_position',
                'mj.nama_unit_kerja AS unit_kerja',
            ]);
        }

        $conditions = ["j.status_jab = 'Aktif'"];
        $params = [];

        if ($idPeg !== null && $idPeg !== '') {
            $conditions[] = 'p.id_peg = :id_peg';
            $params['id_peg'] = $idPeg;
        }

        if ($name !== null && $name !== '') {
            $conditions[] = 'p.nama LIKE :nama';
            $params['nama'] = '%' . $name . '%';
        }

        $stmt = $pdo->prepare('
            SELECT ' . implode(",\n                ", $columns) . '
            FROM tb_jabatan j
            INNER JOIN tb_pegawai p ON j.id_peg = p.id_peg
            INNER JOIN tb_master_jabatan mj
                ON CAST(j.kode_jabatan AS CHAR) = CAST(mj.kode_jabatan AS CHAR)
            LEFT JOIN tb_kantor k
                ON j.unit_kerja = k.kode_kantor_detail
            WHERE ' . implode(' AND ', $conditions) . '
            ORDER BY p.nama ASC
            LIMIT 50
        ');
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Return the compact employee directory response used by public search.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function searchDirectory(?string $idPeg = null, ?string $name = null): array
    {
        return self::searchActive($idPeg, $name, false, false, true);
    }

    /**
     * Return the active employee profile used by the whoami response.
     *
     * @return array<string, mixed>|false
     */
    public static function findActiveByIdPeg(string $idPeg): array|false
    {
        $results = self::searchActive($idPeg, null, true, true);

        return $results[0] ?? false;
    }

    /**
     * Return the employee's latest active position and branch for data scoping.
     *
     * @return array<string, mixed>|false
     */
    public static function findCurrentProfileByIdPeg(string $idPeg): array|false
    {
        global $pdo;

        $statement = $pdo->prepare(
            'SELECT
                k.kode_cabang AS kode,
                j.unit_kerja AS kode_unit,
                k.level AS unit_level,
                k.nama_kantor AS unit_name,
                j.id_peg AS employee_id,
                p.nama AS full_name,
                mj.nama_jabatan AS job_position,
                mj.level,
                mj.group_jabatan
             FROM tb_jabatan j
             INNER JOIN tb_pegawai p ON j.id_peg = p.id_peg
             INNER JOIN tb_master_jabatan mj
                ON CAST(j.kode_jabatan AS CHAR) = CAST(mj.kode_jabatan AS CHAR)
             LEFT JOIN tb_kantor k
                ON j.unit_kerja = k.kode_kantor_detail
             WHERE j.id_peg = :id_peg
               AND j.status_jab = \'Aktif\'
               AND NOT EXISTS (
                    SELECT 1
                    FROM tb_jabatan newer
                    WHERE newer.id_peg = j.id_peg
                      AND newer.status_jab = \'Aktif\'
                      AND (
                            (newer.tmt_jabatan IS NOT NULL AND j.tmt_jabatan IS NULL)
                            OR newer.tmt_jabatan > j.tmt_jabatan
                            OR (newer.tmt_jabatan = j.tmt_jabatan AND newer.id_jab > j.id_jab)
                            OR (newer.tmt_jabatan IS NULL AND j.tmt_jabatan IS NULL AND newer.id_jab > j.id_jab)
                      )
               )
             ORDER BY j.id_jab DESC
             LIMIT 1'
        );
        $statement->execute(['id_peg' => $idPeg]);
        $profile = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($profile) ? $profile : false;
    }

    /**
     * Return the base profile for an employee without an active assignment.
     * This is used by the attendance app for non-job employees.
     *
     * @return array<string, mixed>|false
     */
    public static function findByIdPeg(string $idPeg): array|false
    {
        global $pdo;

        $statement = $pdo->prepare(
            'SELECT
                p.id_peg AS employee_id,
                p.nama AS full_name,
                p.email,
                p.telp,
                NULL AS kode,
                NULL AS branch_name,
                NULL AS unit_kerja,
                NULL AS job_position,
                NULL AS level,
                NULL AS group_jabatan
             FROM tb_pegawai p
             WHERE p.id_peg = :id_peg
             LIMIT 1'
        );
        $statement->execute(['id_peg' => $idPeg]);
        $employee = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($employee) ? $employee : false;
    }

    /** @param mixed $idPeg @param mixed $status @return array<string, mixed> */
    public static function updateLoginStatus($idPeg, $status): array
    {
        global $pdo;

        if (!is_string($idPeg)) {
            throw new InvalidArgumentException('ID pegawai tidak valid.');
        }
        $idPeg = trim($idPeg);
        if ($idPeg === '' || strlen($idPeg) > 12 || !preg_match('/^[A-Za-z0-9._-]+$/', $idPeg)) {
            throw new InvalidArgumentException('ID pegawai tidak valid.');
        }

        if (is_int($status)) {
            $status = (string) $status;
        }
        if (!is_string($status)) {
            throw new InvalidArgumentException("Status harus '0', '1', atau 'non job'.");
        }
        $status = strtolower(trim($status));
        $status = preg_replace('/\s+/', ' ', str_replace(['_', '-'], ' ', $status));
        if (!in_array($status, ['0', '1', 'non job'], true)) {
            throw new InvalidArgumentException("Status harus '0', '1', atau 'non job'.");
        }

        $accountQuery = $pdo->prepare(
            'SELECT a.id_peg, p.nama
             FROM tb_apk a
             LEFT JOIN tb_pegawai p ON p.id_peg = a.id_peg
             WHERE a.id_peg = :id_peg
             LIMIT 1'
        );
        $accountQuery->execute(['id_peg' => $idPeg]);
        $account = $accountQuery->fetch(PDO::FETCH_ASSOC);
        if (!is_array($account)) {
            throw new InvalidArgumentException('Akun login pegawai tidak ditemukan.');
        }

        $update = $pdo->prepare('UPDATE tb_apk SET status = :status WHERE id_peg = :id_peg');
        $update->execute(['status' => $status, 'id_peg' => $idPeg]);

        return [
            'id_peg' => $idPeg,
            'nama' => (string) ($account['nama'] ?? ''),
            'status' => $status,
            'can_login' => $status !== '0',
            'login_scope' => match ($status) {
                '0' => 'none',
                'non job' => 'ruang_hadir',
                default => 'all_registered_apps',
            },
        ];
    }
}
