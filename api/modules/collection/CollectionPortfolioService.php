<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/config/bank_api_db.php';
require_once dirname(__DIR__, 3) . '/helpers/response.php';

final class CollectionPortfolioService
{
    /**
     * @param array{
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
     * } $filters
     * @param array{employee_id:string,branch_code:string,job_position:string,level:string,unit_level:string,kode_unit:string,unit_name:string} $profile
     * @return array<string,mixed>
     */
    public static function search(string $segment, array $profile, array $filters): array
    {
        if (!in_array($segment, ['ALL', 'SC', 'FE', 'BE'], true)) {
            sendResponse(404, 'Segment Collection tidak tersedia.');
        }

        $employeeId = $profile['employee_id'];
        $branchCode = $profile['branch_code'];
        $aoKreditOnly = in_array($segment, ['SC', 'ALL'], true)
            && self::normalizedJobPosition($profile['job_position']) === 'ao_kredit';
        $positionText = self::normalizedJobPosition($profile['job_position'] . ' ' . $profile['level']);
        $isHeadOffice = $profile['unit_level'] === 'KP' || str_contains($positionText, 'pusat');
        $isKorwil = $profile['unit_level'] === 'KW' || str_contains($positionText, 'korwil');
        if ($aoKreditOnly) {
            $scope = [
                'type' => 'ao_kredit_group',
                'office_codes' => [$branchCode],
                'ao_group_only' => true,
                'region_name' => null,
            ];
        } elseif ($isHeadOffice) {
            $scope = [
                'type' => 'head_office',
                'office_codes' => self::allCollectionOfficeCodes(),
                'ao_group_only' => false,
                'region_name' => 'Pusat',
            ];
        } elseif ($isKorwil) {
            $regionalScope = self::korwilOfficeCodes(
                $branchCode,
                $profile['unit_name'],
                $profile['job_position'],
                $profile['level']
            );
            if ($regionalScope === null) {
                sendResponse(403, 'Profil unit Korwil tidak cocok dengan mapping wilayah Collection.');
            }
            $scope = [
                'type' => 'korwil',
                'office_codes' => $regionalScope['office_codes'],
                'ao_group_only' => false,
                'region_name' => $regionalScope['region_name'],
            ];
        } else {
            $scope = [
                'type' => 'branch',
                'office_codes' => [$branchCode],
                'ao_group_only' => false,
                'region_name' => null,
            ];
        }

        $pdo = BankApiDatabase::dpk();
        self::assertFiltersWithinScope($filters, $profile, $scope);
        self::assertSnapshotsExist($pdo, $filters['closing_date'], $filters['actual_date']);
        $actualDate = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $filters['actual_date'],
            new DateTimeZone('Asia/Jakarta')
        );
        if (!$actualDate instanceof DateTimeImmutable) {
            throw new RuntimeException('Tanggal actual tidak valid untuk snapshot kewajiban.');
        }
        $obligationSnapshotDate = $actualDate->format('Y-m-t');

        [$cte, $from, $where, $parameters] =
            self::queryParts($segment, $profile, $filters, $scope, $obligationSnapshotDate);

        $filterSql = implode("\n AND ", $where);
        $summaryStatement = $pdo->prepare($cte . '
            SELECT
                COUNT(*) AS total_noa,
                SUM(CASE WHEN closing_record_present = 0 THEN 1 ELSE 0 END) AS closing_missing_count,
                SUM(CASE WHEN actual_record_present = 0 THEN 1 ELSE 0 END) AS lunas_count,
                SUM(CASE WHEN closing_record_present = 1 AND closing_present = 0 THEN 1 ELSE 0 END) AS closing_value_missing_count,
                SUM(CASE WHEN actual_record_present = 1 AND actual_present = 0 THEN 1 ELSE 0 END) AS actual_value_missing_count,
                SUM(CASE WHEN obligation_present = 0 AND actual_record_present = 1 THEN 1 ELSE 0 END) AS obligation_missing_count,
                CAST(SUM(CASE WHEN closing_present = 1 THEN COALESCE(nominal_closing, 0) ELSE 0 END) AS CHAR) AS total_nominal_closing,
                CAST(SUM(CASE WHEN actual_present = 1 THEN COALESCE(nominal_actual, 0) ELSE 0 END) AS CHAR) AS total_nominal_actual,
                CAST(SUM(CASE WHEN closing_present = 1 AND (actual_present = 1 OR actual_record_present = 0)
                    THEN COALESCE(nominal_actual, 0) - COALESCE(nominal_closing, 0) ELSE 0 END) AS CHAR) AS selisih_nominal,
                CAST(SUM(COALESCE(total_transaksi_kredit, 0)) AS CHAR) AS total_transaksi_kredit,
                CAST(SUM(CASE WHEN obligation_present = 1 AND actual_record_present = 1 THEN COALESCE(kewajiban_angsuran_pokok, 0) ELSE 0 END) AS CHAR) AS total_kewajiban_angsuran_pokok,
                CAST(SUM(CASE WHEN obligation_present = 1 AND actual_record_present = 1 THEN COALESCE(kewajiban_angsuran_bunga, 0) ELSE 0 END) AS CHAR) AS total_kewajiban_angsuran_bunga
            ' . $from . '
            WHERE ' . $filterSql
        );
        $summaryStatement->execute($parameters);
        $summary = $summaryStatement->fetch(PDO::FETCH_ASSOC) ?: [];
        $closingMissing = (int) ($summary['closing_missing_count'] ?? 0);
        $lunasCount = (int) ($summary['lunas_count'] ?? 0);
        $obligationMissing = (int) ($summary['obligation_missing_count'] ?? 0);
        $closingValueMissing = (int) ($summary['closing_value_missing_count'] ?? 0);
        $actualValueMissing = (int) ($summary['actual_value_missing_count'] ?? 0);

        $offset = ($filters['page'] - 1) * $filters['limit'];
        $listStatement = $pdo->prepare($cte . '
            SELECT
                segment,
                kode_kantor,
                nama_kantor,
                no_rekening,
                nama_nasabah,
                ao_id_peg AS kode_ao,
                nama_ao,
                ao_kredit_aktif,
                kode_group2,
                hari_menunggak_closing,
                hari_menunggak_actual,
                CAST(nominal_closing AS CHAR) AS nominal_closing,
                CAST(nominal_actual AS CHAR) AS nominal_actual,
                CAST(COALESCE(nominal_actual, 0) - nominal_closing AS CHAR) AS selisih_nominal,
                kode_group1,
                nama_kankas,
                tgl_jatuh_tempo,
                va_mandiri,
                va_permata,
                kolektibilitas,
                CAST(nilai_ckpn AS CHAR) AS nilai_ckpn,
                CAST(tunggakan_pokok AS CHAR) AS tunggakan_pokok,
                CAST(tunggakan_bunga AS CHAR) AS tunggakan_bunga,
                hari_menunggak_pokok,
                hari_menunggak_bunga,
                alamat,
                CAST(kewajiban_angsuran_pokok AS CHAR) AS kewajiban_angsuran_pokok,
                CAST(kewajiban_angsuran_bunga AS CHAR) AS kewajiban_angsuran_bunga,
                CAST(angsuran_pokok_periode AS CHAR) AS angsuran_pokok_periode,
                CAST(angsuran_bunga_periode AS CHAR) AS angsuran_bunga_periode,
                CAST(angsuran_denda_periode AS CHAR) AS angsuran_denda_periode,
                CAST(diskon_bunga_periode AS CHAR) AS diskon_bunga_periode,
                CAST(total_transaksi_kredit AS CHAR) AS total_transaksi_kredit,
                status_pembayaran,
                closing_present,
                actual_present,
                closing_record_present,
                actual_record_present
            ' . $from . '
            WHERE ' . $filterSql . '
            ORDER BY kode_kantor ASC, nama_ao ASC, nama_nasabah ASC, no_rekening ASC
            LIMIT :result_limit OFFSET :result_offset
        ');
        foreach ($parameters as $key => $value) {
            $listStatement->bindValue(':' . $key, $value);
        }
        $listStatement->bindValue(':result_limit', $filters['limit'], PDO::PARAM_INT);
        $listStatement->bindValue(':result_offset', $offset, PDO::PARAM_INT);
        $listStatement->execute();

        $rows = $listStatement->fetchAll(PDO::FETCH_ASSOC);
        $items = [];
        foreach ($rows as $row) {
            $actualFound = (int) $row['actual_present'] === 1;
            $closingFound = (int) $row['closing_present'] === 1;
            $actualRecordFound = (int) $row['actual_record_present'] === 1;
            $closingRecordFound = (int) $row['closing_record_present'] === 1;
            $aoId = $row['kode_ao'] !== null ? (string) $row['kode_ao'] : null;
            $isAoKreditRecord = $segment === 'SC'
                || ($segment === 'ALL' && (string) $row['segment'] === 'SC');
            $requiresCleansing = $isAoKreditRecord
                && (int) $row['ao_kredit_aktif'] !== 1;
            $items[] = [
                'segment' => (string) $row['segment'],
                'kode_kantor' => (string) $row['kode_kantor'],
                'nama_kantor' => $row['nama_kantor'] !== null ? (string) $row['nama_kantor'] : null,
                'no_rekening' => (string) $row['no_rekening'],
                'nama_nasabah' => (string) $row['nama_nasabah'],
                'kode_ao' => $aoId,
                'nama_ao' => $row['nama_ao'] !== null ? (string) $row['nama_ao'] : null,
                'job_position_ao' => null,
                'kode_group2' => $row['kode_group2'] !== null ? (string) $row['kode_group2'] : null,
                'wajib_cleansing' => $isAoKreditRecord ? $requiresCleansing : null,
                'keterangan_cleansing' => !$requiresCleansing
                    ? null
                    : 'Wajib cleansing: kode_group2 tidak memiliki mapping AO Kredit aktif (status=1).',
                'hari_menunggak_closing' => $row['hari_menunggak_closing'] !== null
                    ? (int) $row['hari_menunggak_closing'] : null,
                'nominal_closing' => $closingFound ? self::decimalAmount($row['nominal_closing']) : null,
                'hari_menunggak_actual' => $row['hari_menunggak_actual'] !== null
                    ? (int) $row['hari_menunggak_actual'] : null,
                'nominal_actual' => $actualFound
                    ? self::decimalAmount($row['nominal_actual'])
                    : (!$actualRecordFound ? self::decimalAmount('0') : null),
                'kode_group1' => $row['kode_group1'] !== null ? (string) $row['kode_group1'] : null,
                'nama_kankas' => $row['nama_kankas'] !== null ? (string) $row['nama_kankas'] : null,
                'tgl_jatuh_tempo' => $row['tgl_jatuh_tempo'] !== null ? (string) $row['tgl_jatuh_tempo'] : null,
                'va_mandiri' => $row['va_mandiri'] !== null ? (string) $row['va_mandiri'] : null,
                'va_permata' => $row['va_permata'] !== null ? (string) $row['va_permata'] : null,
                'kolektibilitas' => $row['kolektibilitas'] !== null ? (string) $row['kolektibilitas'] : null,
                'nilai_ckpn' => self::nullableDecimalAmount($row['nilai_ckpn']),
                'tunggakan_pokok' => self::nullableDecimalAmount($row['tunggakan_pokok']),
                'tunggakan_bunga' => self::nullableDecimalAmount($row['tunggakan_bunga']),
                'hari_menunggak_pokok' => $row['hari_menunggak_pokok'] !== null
                    ? (int) $row['hari_menunggak_pokok'] : null,
                'hari_menunggak_bunga' => $row['hari_menunggak_bunga'] !== null
                    ? (int) $row['hari_menunggak_bunga'] : null,
                'alamat' => $row['alamat'] !== null ? (string) $row['alamat'] : null,
                'kewajiban_angsuran_pokok' => !$actualRecordFound
                    ? self::decimalAmount('0') : self::nullableDecimalAmount($row['kewajiban_angsuran_pokok']),
                'kewajiban_angsuran_bunga' => !$actualRecordFound
                    ? self::decimalAmount('0') : self::nullableDecimalAmount($row['kewajiban_angsuran_bunga']),
                'angsuran_pokok_periode' => self::decimalAmount($row['angsuran_pokok_periode']),
                'angsuran_bunga_periode' => self::decimalAmount($row['angsuran_bunga_periode']),
                'angsuran_denda_periode' => self::decimalAmount($row['angsuran_denda_periode']),
                'diskon_bunga_periode' => self::decimalAmount($row['diskon_bunga_periode']),
                'total_transaksi_kredit' => self::decimalAmount($row['total_transaksi_kredit']),
                'status_pembayaran' => (string) $row['status_pembayaran'],
                'hitung_berdasarkan' => $filters['hitung_berdasarkan'],
                'selisih_nominal' => $closingFound && ($actualFound || !$actualRecordFound)
                    ? self::decimalAmount($row['selisih_nominal']) : null,
                'status_portofolio' => !$actualRecordFound
                    ? 'LUNAS'
                    : (!$actualFound ? 'ACTUAL_VALUE_UNAVAILABLE'
                    : (!$closingFound
                        ? ($closingRecordFound ? 'CLOSING_VALUE_UNAVAILABLE' : 'REALISASI')
                        : null)),
            ];
        }

        $total = (int) ($summary['total_noa'] ?? 0);

        return [
            'segment' => $segment,
            'closing_date' => $filters['closing_date'],
            'actual_date' => $filters['actual_date'],
            'kewajiban_snapshot_date' => $obligationSnapshotDate,
            'hitung_berdasarkan' => $filters['hitung_berdasarkan'],
            'filter_status_pembayaran' => $filters['status_pembayaran'] === null
                ? 'semua' : strtolower($filters['status_pembayaran']),
            'scope' => [
                'type' => $scope['type'],
                'office_codes' => $scope['office_codes'],
                'group_code' => $scope['ao_group_only'] ? $employeeId : null,
                'region_name' => $scope['region_name'],
            ],
            'summary' => [
                'total_noa' => $total,
                'total_nominal_closing' => ($closingMissing + $closingValueMissing) === 0
                    ? self::decimalAmount($summary['total_nominal_closing'] ?? '0') : null,
                'total_nominal_actual' => $actualValueMissing === 0
                    ? self::decimalAmount($summary['total_nominal_actual'] ?? '0') : null,
                'selisih_nominal' => ($closingMissing + $closingValueMissing + $actualValueMissing) === 0
                    ? self::decimalAmount($summary['selisih_nominal'] ?? '0') : null,
                'closing_snapshot_missing_count' => $closingMissing,
                'actual_snapshot_missing_count' => 0,
                'lunas_count' => $lunasCount,
                'closing_value_unavailable_count' => $closingValueMissing,
                'actual_value_unavailable_count' => $actualValueMissing,
                'kewajiban_snapshot_missing_count' => $obligationMissing,
                'total_transaksi_kredit' => self::decimalAmount($summary['total_transaksi_kredit'] ?? '0'),
                'total_kewajiban_angsuran_pokok' => $obligationMissing === 0
                    ? self::decimalAmount($summary['total_kewajiban_angsuran_pokok'] ?? '0') : null,
                'total_kewajiban_angsuran_bunga' => $obligationMissing === 0
                    ? self::decimalAmount($summary['total_kewajiban_angsuran_bunga'] ?? '0') : null,
            ],
            'items' => $items,
            'pagination' => [
                'page' => $filters['page'],
                'limit' => $filters['limit'],
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $filters['limit'])),
            ],
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @param array{employee_id:string,branch_code:string,job_position:string,level:string,unit_level:string,kode_unit:string,unit_name:string} $profile
     * @param array{type:string,office_codes:array<int,string>,ao_group_only:bool,region_name:?string} $scope
     */
    private static function assertFiltersWithinScope(array $filters, array $profile, array $scope): void
    {
        if ($filters['kode_kantor'] !== null && !in_array($filters['kode_kantor'], $scope['office_codes'], true)) {
            sendResponse(403, 'Filter kantor berada di luar scope jabatan pegawai yang login.');
        }
        if (
            $scope['ao_group_only']
            && $filters['kode_ao'] !== null
            && $filters['kode_ao'] !== $profile['employee_id']
        ) {
            sendResponse(403, 'AO Kredit hanya dapat melihat group miliknya.');
        }
    }

    private static function assertSnapshotsExist(PDO $pdo, string $closingDate, string $actualDate): void
    {
        $statement = $pdo->prepare('SELECT 1 FROM nominatif WHERE created = :snapshot_date LIMIT 1');
        $statement->execute(['snapshot_date' => $closingDate]);
        if ($statement->fetchColumn() === false) {
            sendResponse(404, 'Snapshot closing tidak tersedia.');
        }

        $statement->execute(['snapshot_date' => $actualDate]);
        if ($statement->fetchColumn() === false) {
            sendResponse(404, 'Snapshot actual tidak tersedia.');
        }
    }

    /**
     * @param array{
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
     * } $filters
     * @param array{employee_id:string,branch_code:string,job_position:string,level:string,unit_level:string,kode_unit:string,unit_name:string} $profile
     * @param array{type:string,office_codes:array<int,string>,ao_group_only:bool,region_name:?string} $scope
     * @return array{0:string,1:string,2:array<int,string>,3:array<string,mixed>}
     */
    private static function queryParts(
        string $segment,
        array $profile,
        array $filters,
        array $scope,
        string $obligationSnapshotDate
    ): array
    {
        $basis = $filters['hitung_berdasarkan'] === 'saldo_bank' ? 'saldo_bank' : 'baki_debet';
        $closingOfficePlaceholders = [];
        $actualOfficePlaceholders = [];
        $transactionOfficePlaceholders = [];
        $parameters = [
            'closing_date' => $filters['closing_date'],
            'actual_date' => $filters['actual_date'],
            'transaction_closing_date' => $filters['closing_date'],
            'transaction_actual_date' => $filters['actual_date'],
            'obligation_snapshot_date' => $obligationSnapshotDate,
        ];
        foreach ($scope['office_codes'] as $index => $officeCode) {
            if (in_array($segment, ['SC', 'ALL'], true)) {
                $closingPlaceholder = 'closing_scope_office_' . $index;
                $closingOfficePlaceholders[] = ':' . $closingPlaceholder;
                $parameters[$closingPlaceholder] = $officeCode;
            }
            if (in_array($segment, ['FE', 'BE', 'ALL'], true)) {
                $actualPlaceholder = 'actual_scope_office_' . $index;
                $actualOfficePlaceholders[] = ':' . $actualPlaceholder;
                $parameters[$actualPlaceholder] = $officeCode;
            }
            $transactionPlaceholder = 'transaction_office_' . $index;
            $transactionOfficePlaceholders[] = ':' . $transactionPlaceholder;
            $parameters[$transactionPlaceholder] = $officeCode;
        }
        $closingOfficeCondition = 'LPAD(CAST(c.kode_cabang AS CHAR), 3, \'0\') IN ('
            . implode(', ', $closingOfficePlaceholders) . ')';
        $actualOfficeCondition = 'LPAD(CAST(a.kode_cabang AS CHAR), 3, \'0\') IN ('
            . implode(', ', $actualOfficePlaceholders) . ')';
        $transactionOfficeCondition = 'LPAD(CAST(kode_kantor AS CHAR), 3, \'0\') IN ('
            . implode(', ', $transactionOfficePlaceholders) . ')';

        $transactionsCte = '
            transactions_period AS (
                SELECT
                    LPAD(CAST(kode_kantor AS CHAR), 3, \'0\') AS kode_kantor,
                    TRIM(no_rekening) AS no_rekening,
                    SUM(COALESCE(angsuran_pokok, 0)) AS angsuran_pokok,
                    SUM(COALESCE(angsuran_bunga, 0)) AS angsuran_bunga,
                SUM(COALESCE(angsuran_denda, 0)) AS angsuran_denda,
                    SUM(COALESCE(diskon_bunga, 0)) AS diskon_bunga
                FROM transaksi_kredit
                WHERE ' . $transactionOfficeCondition . '
                  AND tgl_trans > :transaction_closing_date
                  AND tgl_trans <= :transaction_actual_date
                GROUP BY LPAD(CAST(kode_kantor AS CHAR), 3, \'0\'), TRIM(no_rekening)
            ),
        ';

        $obligationCte = '
            proyeksi_angsuran AS (
                SELECT
                    TRIM(no_rekening) AS no_rekening,
                    SUM(COALESCE(angs_pokok, 0)) AS kewajiban_angsuran_pokok,
                    SUM(COALESCE(angs_bunga, 0)) AS kewajiban_angsuran_bunga
                FROM nominatif_proyeksi_va
                WHERE created = :obligation_snapshot_date
                GROUP BY TRIM(no_rekening)
            ),
        ';

        $closingPresent = 'CASE WHEN c.no_rekening IS NULL OR c.' . $basis . ' IS NULL THEN 0 ELSE 1 END';
        $actualPresent = 'CASE WHEN a.no_rekening IS NULL OR a.' . $basis . ' IS NULL THEN 0 ELSE 1 END';
        $closingRecordPresent = $segment === 'SC' ? '1' : 'CASE WHEN c.no_rekening IS NULL THEN 0 ELSE 1 END';
        $actualRecordPresent = $segment === 'SC' ? 'CASE WHEN a.no_rekening IS NULL THEN 0 ELSE 1 END' : '1';
        $nominalClosing = 'CASE WHEN c.no_rekening IS NULL THEN NULL ELSE c.' . $basis . ' END';
        $nominalActual = 'CASE WHEN a.no_rekening IS NULL THEN NULL ELSE a.' . $basis . ' END';

        if ($segment === 'SC') {
            $aoCte = '
                WITH ao_ranked AS (
                    SELECT
                        LPAD(CAST(kode_kantor AS CHAR), 3, \'0\') AS kode_kantor,
                        TRIM(kode_group2) AS kode_group2,
                        NULLIF(TRIM(id_peg), \'\') AS id_peg,
                        NULLIF(TRIM(nama_ao), \'\') AS nama_ao,
                        ROW_NUMBER() OVER (
                            PARTITION BY LPAD(CAST(kode_kantor AS CHAR), 3, \'0\'), TRIM(kode_group2)
                            ORDER BY status DESC, id DESC
                        ) AS urutan
                    FROM ao_kredit
                    WHERE status = 1
                      AND NULLIF(TRIM(kode_group2), \'\') IS NOT NULL
                ),
                ao_master AS (
                    SELECT kode_kantor, kode_group2, id_peg, nama_ao
                    FROM ao_ranked
                    WHERE urutan = 1
                ),
            ' . $transactionsCte . $obligationCte;
            $from = '
                FROM nominatif c
                LEFT JOIN nominatif a ON a.no_rekening = c.no_rekening AND a.created = :actual_date
                LEFT JOIN ao_master ao
                    ON ao.kode_kantor = LPAD(CAST(c.kode_cabang AS CHAR), 3, \'0\')
                   AND ao.kode_group2 = TRIM(c.kode_group2)
                LEFT JOIN kankas kh
                    ON TRIM(kh.kode_group1) = TRIM(a.kode_group1)
                LEFT JOIN proyeksi_angsuran pa
                    ON pa.no_rekening = TRIM(COALESCE(a.no_rekening, c.no_rekening))
                LEFT JOIN transactions_period tx
                    ON tx.kode_kantor = LPAD(CAST(COALESCE(a.kode_cabang, c.kode_cabang) AS CHAR), 3, \'0\')
                   AND tx.no_rekening = TRIM(c.no_rekening)
                LEFT JOIN kode_kantor kk
                    ON LPAD(CAST(kk.kode_kantor AS CHAR), 3, \'0\') = LPAD(CAST(c.kode_cabang AS CHAR), 3, \'0\')
            ';
            $scopeCondition = '';
            if ($scope['ao_group_only']) {
                $scopeCondition = ' AND TRIM(c.kode_group2) = :employee_id';
                $parameters['employee_id'] = $profile['employee_id'];
            }
            $cte = $aoCte . '
                portfolio AS (
                    SELECT DISTINCT
                        \'SC\' AS segment,
                        LPAD(CAST(c.kode_cabang AS CHAR), 3, \'0\') AS kode_kantor,
                        kk.nama_kantor,
                        c.no_rekening,
                        COALESCE(NULLIF(a.nama_nasabah, \'\'), c.nama_nasabah) AS nama_nasabah,
                        NULLIF(TRIM(ao.id_peg), \'\') AS ao_id_peg,
                        ao.nama_ao,
                        CASE WHEN ao.kode_group2 IS NULL THEN 0 ELSE 1 END AS ao_kredit_aktif,
                        COALESCE(a.kode_group2, c.kode_group2) AS kode_group2,
                        a.kode_group1,
                        kh.deskripsi_group1 AS nama_kankas,
                        a.tgl_jatuh_tempo,
                        a.va_mandiri,
                        a.va_permata,
                        a.kolektibilitas,
                        a.nilai_ckpn,
                        a.tunggakan_pokok,
                        a.tunggakan_bunga,
                        a.hari_menunggak_pokok,
                        a.hari_menunggak_bunga,
                        a.alamat,
                        pa.kewajiban_angsuran_pokok,
                        pa.kewajiban_angsuran_bunga,
                        CASE WHEN pa.no_rekening IS NULL THEN 0 ELSE 1 END AS obligation_present,
                        c.hari_menunggak AS hari_menunggak_closing,
                        a.hari_menunggak AS hari_menunggak_actual,
                        ' . $nominalClosing . ' AS nominal_closing,
                        ' . $nominalActual . ' AS nominal_actual,
                        COALESCE(tx.angsuran_pokok, 0) AS angsuran_pokok_periode,
                        COALESCE(tx.angsuran_bunga, 0) AS angsuran_bunga_periode,
                        COALESCE(tx.angsuran_denda, 0) AS angsuran_denda_periode,
                        COALESCE(tx.diskon_bunga, 0) AS diskon_bunga_periode,
                        COALESCE(tx.angsuran_pokok, 0) + COALESCE(tx.angsuran_bunga, 0)
                            - COALESCE(tx.diskon_bunga, 0) AS total_transaksi_kredit,
                        CASE
                            WHEN COALESCE(tx.angsuran_pokok, 0) + COALESCE(tx.angsuran_bunga, 0)
                                + COALESCE(tx.angsuran_denda, 0) > 0
                            THEN \'SUDAH_BAYAR\' ELSE \'BELUM_BAYAR\'
                        END AS status_pembayaran,
                        ' . $closingPresent . ' AS closing_present,
                        ' . $actualPresent . ' AS actual_present,
                        ' . $closingRecordPresent . ' AS closing_record_present,
                        ' . $actualRecordPresent . ' AS actual_record_present
                    ' . $from . '
                    WHERE c.created = :closing_date
                      AND ' . $closingOfficeCondition . '
                      AND COALESCE(c.hari_menunggak, 0) BETWEEN 0 AND 30
                      AND COALESCE(c.baki_debet, 0) > 0' . $scopeCondition . '
                )
            ';
        } elseif (in_array($segment, ['FE', 'BE'], true)) {
            $field = $segment === 'FE' ? 'ao_fe_id_peg' : 'ao_be_id_peg';
            $nameField = $segment === 'FE' ? 'ao_fe_nama' : 'ao_be_nama';
            $remedialMapCte = '
                remedial_map AS (
                    SELECT
                        LPAD(CAST(kode_kantor AS CHAR), 3, \'0\') AS kode_kantor,
                        TRIM(no_rekening) AS no_rekening,
                        MAX(NULLIF(TRIM(' . $field . '), \'\')) AS ao_id_peg,
                        MAX(NULLIF(TRIM(' . $nameField . '), \'\')) AS nama_ao
                    FROM mapping_ao_remedial
                    GROUP BY LPAD(CAST(kode_kantor AS CHAR), 3, \'0\'), TRIM(no_rekening)
                ),
            ';
            $dpdWhere = $segment === 'FE'
                ? 'COALESCE(a.hari_menunggak, 0) > 30'
                : 'COALESCE(a.hari_menunggak, 0) > 180';
            $from = '
                FROM nominatif a
                LEFT JOIN nominatif c ON c.no_rekening = a.no_rekening AND c.created = :closing_date
                LEFT JOIN remedial_map m
                    ON m.no_rekening = TRIM(a.no_rekening)
                   AND m.kode_kantor = LPAD(CAST(a.kode_cabang AS CHAR), 3, \'0\')
                LEFT JOIN kankas kh
                    ON TRIM(kh.kode_group1) = TRIM(a.kode_group1)
                LEFT JOIN proyeksi_angsuran pa
                    ON pa.no_rekening = TRIM(a.no_rekening)
                LEFT JOIN transactions_period tx
                    ON tx.kode_kantor = LPAD(CAST(a.kode_cabang AS CHAR), 3, \'0\')
                   AND tx.no_rekening = TRIM(a.no_rekening)
                LEFT JOIN kode_kantor kk
                    ON LPAD(CAST(kk.kode_kantor AS CHAR), 3, \'0\') = LPAD(CAST(a.kode_cabang AS CHAR), 3, \'0\')
            ';
            $segmentValue = "'" . $segment . "'";
            $cte = 'WITH ' . $transactionsCte . $obligationCte . $remedialMapCte . '
                portfolio AS (
                    SELECT DISTINCT
                        ' . $segmentValue . ' AS segment,
                        LPAD(CAST(a.kode_cabang AS CHAR), 3, \'0\') AS kode_kantor,
                        kk.nama_kantor,
                        a.no_rekening,
                        a.nama_nasabah,
                        m.ao_id_peg,
                        m.nama_ao,
                        0 AS ao_kredit_aktif,
                        a.kode_group2 AS kode_group2,
                        a.kode_group1,
                        kh.deskripsi_group1 AS nama_kankas,
                        a.tgl_jatuh_tempo,
                        a.va_mandiri,
                        a.va_permata,
                        a.kolektibilitas,
                        a.nilai_ckpn,
                        a.tunggakan_pokok,
                        a.tunggakan_bunga,
                        a.hari_menunggak_pokok,
                        a.hari_menunggak_bunga,
                        a.alamat,
                        pa.kewajiban_angsuran_pokok,
                        pa.kewajiban_angsuran_bunga,
                        CASE WHEN pa.no_rekening IS NULL THEN 0 ELSE 1 END AS obligation_present,
                        c.hari_menunggak AS hari_menunggak_closing,
                        a.hari_menunggak AS hari_menunggak_actual,
                        ' . $nominalClosing . ' AS nominal_closing,
                        ' . $nominalActual . ' AS nominal_actual,
                        COALESCE(tx.angsuran_pokok, 0) AS angsuran_pokok_periode,
                        COALESCE(tx.angsuran_bunga, 0) AS angsuran_bunga_periode,
                        COALESCE(tx.angsuran_denda, 0) AS angsuran_denda_periode,
                        COALESCE(tx.diskon_bunga, 0) AS diskon_bunga_periode,
                        COALESCE(tx.angsuran_pokok, 0) + COALESCE(tx.angsuran_bunga, 0)
                            - COALESCE(tx.diskon_bunga, 0) AS total_transaksi_kredit,
                        CASE
                            WHEN COALESCE(tx.angsuran_pokok, 0) + COALESCE(tx.angsuran_bunga, 0)
                                + COALESCE(tx.angsuran_denda, 0) > 0
                            THEN \'SUDAH_BAYAR\' ELSE \'BELUM_BAYAR\'
                        END AS status_pembayaran,
                        ' . $closingPresent . ' AS closing_present,
                        ' . $actualPresent . ' AS actual_present,
                        ' . $closingRecordPresent . ' AS closing_record_present,
                        ' . $actualRecordPresent . ' AS actual_record_present
                    ' . $from . '
                    WHERE a.created = :actual_date
                      AND ' . $actualOfficeCondition . '
                      AND ' . $dpdWhere . '
                      AND COALESCE(a.baki_debet, 0) > 0
                )
            ';
        } else {
            $parameters['all_closing_candidate_date'] = $filters['closing_date'];
            $parameters['all_actual_candidate_date'] = $filters['actual_date'];
            $aoCte = '
                ao_ranked AS (
                    SELECT
                        LPAD(CAST(kode_kantor AS CHAR), 3, \'0\') AS kode_kantor,
                        TRIM(kode_group2) AS kode_group2,
                        NULLIF(TRIM(id_peg), \'\') AS id_peg,
                        NULLIF(TRIM(nama_ao), \'\') AS nama_ao,
                        ROW_NUMBER() OVER (
                            PARTITION BY LPAD(CAST(kode_kantor AS CHAR), 3, \'0\'), TRIM(kode_group2)
                            ORDER BY status DESC, id DESC
                        ) AS urutan
                    FROM ao_kredit
                    WHERE status = 1
                      AND NULLIF(TRIM(kode_group2), \'\') IS NOT NULL
                ),
                ao_master AS (
                    SELECT kode_kantor, kode_group2, id_peg, nama_ao
                    FROM ao_ranked
                    WHERE urutan = 1
                ),
            ';
            $remedialMapCte = '
                remedial_map AS (
                    SELECT
                        LPAD(CAST(kode_kantor AS CHAR), 3, \'0\') AS kode_kantor,
                        TRIM(no_rekening) AS no_rekening,
                        MAX(NULLIF(TRIM(ao_fe_id_peg), \'\')) AS ao_fe_id_peg,
                        MAX(NULLIF(TRIM(ao_be_id_peg), \'\')) AS ao_be_id_peg,
                        MAX(NULLIF(TRIM(ao_fe_nama), \'\')) AS ao_fe_nama,
                        MAX(NULLIF(TRIM(ao_be_nama), \'\')) AS ao_be_nama
                    FROM mapping_ao_remedial
                    GROUP BY LPAD(CAST(kode_kantor AS CHAR), 3, \'0\'), TRIM(no_rekening)
                ),
            ';
            $closingCandidateOfficeCondition = 'LPAD(CAST(c0.kode_cabang AS CHAR), 3, \'0\') IN ('
                . implode(', ', $closingOfficePlaceholders) . ')';
            $actualCandidateOfficeCondition = 'LPAD(CAST(a0.kode_cabang AS CHAR), 3, \'0\') IN ('
                . implode(', ', $actualOfficePlaceholders) . ')';
            $cte = 'WITH ' . $aoCte . $transactionsCte . $obligationCte . $remedialMapCte . '
                all_candidates AS (
                    SELECT
                        LPAD(CAST(c0.kode_cabang AS CHAR), 3, \'0\') AS kode_kantor,
                        TRIM(c0.no_rekening) AS no_rekening
                    FROM nominatif c0
                    WHERE c0.created = :all_closing_candidate_date
                      AND ' . $closingCandidateOfficeCondition . '
                      AND COALESCE(c0.hari_menunggak, 0) BETWEEN 0 AND 30
                      AND COALESCE(c0.baki_debet, 0) > 0
                    UNION
                    SELECT
                        LPAD(CAST(a0.kode_cabang AS CHAR), 3, \'0\') AS kode_kantor,
                        TRIM(a0.no_rekening) AS no_rekening
                    FROM nominatif a0
                    WHERE a0.created = :all_actual_candidate_date
                      AND ' . $actualCandidateOfficeCondition . '
                      AND COALESCE(a0.hari_menunggak, 0) > 30
                      AND COALESCE(a0.baki_debet, 0) > 0
                ),
                portfolio AS (
                    SELECT DISTINCT
                        CASE
                            WHEN COALESCE(a.hari_menunggak, 0) > 180 THEN \'BE\'
                            WHEN COALESCE(a.hari_menunggak, 0) > 30 THEN \'FE\'
                            ELSE \'SC\'
                        END AS segment,
                        all_candidates.kode_kantor,
                        kk.nama_kantor,
                        COALESCE(a.no_rekening, c.no_rekening) AS no_rekening,
                        COALESCE(NULLIF(a.nama_nasabah, \'\'), c.nama_nasabah) AS nama_nasabah,
                        CASE
                            WHEN COALESCE(a.hari_menunggak, 0) > 180 THEN m.ao_be_id_peg
                            WHEN COALESCE(a.hari_menunggak, 0) > 30 THEN m.ao_fe_id_peg
                            ELSE NULLIF(TRIM(ao.id_peg), \'\')
                        END AS ao_id_peg,
                        CASE
                            WHEN COALESCE(a.hari_menunggak, 0) > 180 THEN m.ao_be_nama
                            WHEN COALESCE(a.hari_menunggak, 0) > 30 THEN m.ao_fe_nama
                            ELSE ao.nama_ao
                        END AS nama_ao,
                        CASE WHEN ao.kode_group2 IS NULL THEN 0 ELSE 1 END AS ao_kredit_aktif,
                        COALESCE(a.kode_group2, c.kode_group2) AS kode_group2,
                        a.kode_group1,
                        kh.deskripsi_group1 AS nama_kankas,
                        a.tgl_jatuh_tempo,
                        a.va_mandiri,
                        a.va_permata,
                        a.kolektibilitas,
                        a.nilai_ckpn,
                        a.tunggakan_pokok,
                        a.tunggakan_bunga,
                        a.hari_menunggak_pokok,
                        a.hari_menunggak_bunga,
                        a.alamat,
                        pa.kewajiban_angsuran_pokok,
                        pa.kewajiban_angsuran_bunga,
                        CASE WHEN pa.no_rekening IS NULL THEN 0 ELSE 1 END AS obligation_present,
                        c.hari_menunggak AS hari_menunggak_closing,
                        a.hari_menunggak AS hari_menunggak_actual,
                        ' . $nominalClosing . ' AS nominal_closing,
                        ' . $nominalActual . ' AS nominal_actual,
                        COALESCE(tx.angsuran_pokok, 0) AS angsuran_pokok_periode,
                        COALESCE(tx.angsuran_bunga, 0) AS angsuran_bunga_periode,
                        COALESCE(tx.angsuran_denda, 0) AS angsuran_denda_periode,
                        COALESCE(tx.diskon_bunga, 0) AS diskon_bunga_periode,
                        COALESCE(tx.angsuran_pokok, 0) + COALESCE(tx.angsuran_bunga, 0)
                            - COALESCE(tx.diskon_bunga, 0) AS total_transaksi_kredit,
                        CASE
                            WHEN COALESCE(tx.angsuran_pokok, 0) + COALESCE(tx.angsuran_bunga, 0)
                                + COALESCE(tx.angsuran_denda, 0) > 0
                            THEN \'SUDAH_BAYAR\' ELSE \'BELUM_BAYAR\'
                        END AS status_pembayaran,
                        CASE WHEN c.no_rekening IS NULL OR c.' . $basis . ' IS NULL THEN 0 ELSE 1 END AS closing_present,
                        CASE WHEN a.no_rekening IS NULL OR a.' . $basis . ' IS NULL THEN 0 ELSE 1 END AS actual_present,
                        CASE WHEN c.no_rekening IS NULL THEN 0 ELSE 1 END AS closing_record_present,
                        CASE WHEN a.no_rekening IS NULL THEN 0 ELSE 1 END AS actual_record_present
                    FROM all_candidates
                    LEFT JOIN nominatif c
                        ON c.created = :closing_date
                       AND LPAD(CAST(c.kode_cabang AS CHAR), 3, \'0\') = all_candidates.kode_kantor
                       AND TRIM(c.no_rekening) = all_candidates.no_rekening
                    LEFT JOIN nominatif a
                        ON a.created = :actual_date
                       AND LPAD(CAST(a.kode_cabang AS CHAR), 3, \'0\') = all_candidates.kode_kantor
                       AND TRIM(a.no_rekening) = all_candidates.no_rekening
                    LEFT JOIN ao_master ao
                        ON ao.kode_kantor = all_candidates.kode_kantor
                       AND ao.kode_group2 = TRIM(COALESCE(a.kode_group2, c.kode_group2))
                    LEFT JOIN remedial_map m
                        ON m.kode_kantor = all_candidates.kode_kantor
                       AND m.no_rekening = all_candidates.no_rekening
                    LEFT JOIN kankas kh ON TRIM(kh.kode_group1) = TRIM(a.kode_group1)
                    LEFT JOIN proyeksi_angsuran pa
                        ON pa.no_rekening = all_candidates.no_rekening
                    LEFT JOIN transactions_period tx
                        ON tx.kode_kantor = all_candidates.kode_kantor
                       AND tx.no_rekening = all_candidates.no_rekening
                    LEFT JOIN kode_kantor kk
                        ON LPAD(CAST(kk.kode_kantor AS CHAR), 3, \'0\') = all_candidates.kode_kantor
                )
            ';
        }

        $where = ['1 = 1'];
        if ($filters['kode_kantor'] !== null) {
            $where[] = 'kode_kantor = :filter_kode_kantor';
            $parameters['filter_kode_kantor'] = $filters['kode_kantor'];
        }
        if ($filters['kode_ao'] !== null) {
            $where[] = 'ao_id_peg = :filter_kode_ao';
            $parameters['filter_kode_ao'] = $filters['kode_ao'];
        }
        if ($scope['ao_group_only'] && $segment === 'ALL') {
            $where[] = 'kode_group2 = :filter_group_code';
            $parameters['filter_group_code'] = $profile['employee_id'];
        }
        if ($filters['status_pembayaran'] !== null) {
            $where[] = 'status_pembayaran = :filter_status_pembayaran';
            $parameters['filter_status_pembayaran'] = $filters['status_pembayaran'];
        }
        if ($filters['search'] !== '') {
            $where[] = '(no_rekening LIKE :search_rekening OR nama_nasabah LIKE :search_nasabah OR nama_kantor LIKE :search_kantor OR nama_ao LIKE :search_ao)';
            $search = '%' . $filters['search'] . '%';
            $parameters['search_rekening'] = $search;
            $parameters['search_nasabah'] = $search;
            $parameters['search_kantor'] = $search;
            $parameters['search_ao'] = $search;
        }
        if ($filters['no_rekening'] !== null) {
            $where[] = 'no_rekening = :filter_no_rekening';
            $parameters['filter_no_rekening'] = $filters['no_rekening'];
        }

        return [$cte, 'FROM portfolio', $where, $parameters];
    }

    private static function normalizedJobPosition(string $jobPosition): string
    {
        $normalized = strtolower(trim($jobPosition));
        $normalized = preg_replace('/[^a-z0-9]+/', '_', $normalized) ?? '';

        return trim($normalized, '_');
    }

    /** @return array<int,string> */
    private static function allCollectionOfficeCodes(): array
    {
        return array_map(
            static fn(int $officeNumber): string => str_pad((string) $officeNumber, 3, '0', STR_PAD_LEFT),
            range(1, 28)
        );
    }

    /** @return array{region_name:string,office_codes:array<int,string>}|null */
    private static function korwilOfficeCodes(
        string $branchCode,
        string $unitName,
        string $jobPosition,
        string $level
    ): ?array
    {
        $regions = [
            ['region_name' => 'Semarang Raya', 'first' => 1, 'last' => 7],
            ['region_name' => 'Solo Raya', 'first' => 8, 'last' => 14],
            ['region_name' => 'Banyumas Raya', 'first' => 15, 'last' => 21],
            ['region_name' => 'Pekalongan Raya', 'first' => 22, 'last' => 28],
        ];
        $anchorCode = (int) $branchCode;
        $officeName = self::normalizedJobPosition($unitName . ' ' . $jobPosition . ' ' . $level);

        foreach ($regions as $region) {
            $regionMatch = match ($region['region_name']) {
                'Semarang Raya' => str_contains($officeName, 'semarang'),
                'Solo Raya' => str_contains($officeName, 'solo') || str_contains($officeName, 'surakarta'),
                'Banyumas Raya' => str_contains($officeName, 'banyumas') || str_contains($officeName, 'purwokerto'),
                'Pekalongan Raya' => str_contains($officeName, 'pekalongan'),
                default => false,
            };
            if ($regionMatch) {
                return self::regionalOfficeCodes($region);
            }
        }

        foreach ($regions as $region) {
            if ($anchorCode < $region['first'] || $anchorCode > $region['last']) {
                continue;
            }

            return self::regionalOfficeCodes($region);
        }

        return null;
    }

    /** @param array{region_name:string,first:int,last:int} $region
     * @return array{region_name:string,office_codes:array<int,string>}
     */
    private static function regionalOfficeCodes(array $region): array
    {
        $codes = [];
        for ($officeNumber = $region['first']; $officeNumber <= $region['last']; $officeNumber++) {
            $codes[] = str_pad((string) $officeNumber, 3, '0', STR_PAD_LEFT);
        }

        return ['region_name' => $region['region_name'], 'office_codes' => $codes];
    }

    private static function decimalAmount($value): string
    {
        $amount = trim((string) ($value ?? '0'));
        if (!preg_match('/^(-?\d+)(?:\.(\d+))?$/D', $amount, $matches)) {
            throw new RuntimeException('Nilai nominal snapshot tidak valid.');
        }
        $fraction = $matches[2] ?? '';

        return $matches[1] . '.' . str_pad($fraction, 2, '0');
    }

    private static function nullableDecimalAmount($value): ?string
    {
        return $value === null ? null : self::decimalAmount($value);
    }
}
