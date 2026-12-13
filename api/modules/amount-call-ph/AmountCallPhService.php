<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/config/bank_api_db.php';

final class AmountCallPhService
{
    /**
     * @param array<int, string> $officeCodes
     * @return array<int, array<string, mixed>>
     */
    public static function summaries(string $closingDate, string $actualDate, array $officeCodes): array
    {
        $pdo = BankApiDatabase::dpk();
        $codeParameters = [];
        $parameters = [
            'closing_date' => $closingDate,
            'actual_date' => $actualDate,
        ];

        foreach ($officeCodes as $index => $officeCode) {
            $parameterName = 'office_code_' . $index;
            $codeParameters[] = ':' . $parameterName;
            $parameters[$parameterName] = $officeCode;
        }

        $statement = $pdo->prepare('
            WITH filtered_transactions AS (
                SELECT kode_kantor, no_rekening, tanggal_transaksi, total
                FROM transaksi_ph
                WHERE tanggal_transaksi > :closing_date
                  AND tanggal_transaksi <= :actual_date
                  AND kode_kantor IN (' . implode(', ', $codeParameters) . ')
            ),
            amounts AS (
                SELECT kode_kantor, no_rekening, COALESCE(SUM(total), 0) AS amount_call
                FROM filtered_transactions
                GROUP BY kode_kantor, no_rekening
            ),
            latest_dates AS (
                SELECT kode_kantor, no_rekening, MAX(tanggal_transaksi) AS latest_date
                FROM filtered_transactions
                GROUP BY kode_kantor, no_rekening
            ),
            latest_payments AS (
                SELECT f.kode_kantor, f.no_rekening, f.tanggal_transaksi, COALESCE(SUM(f.total), 0) AS total
                FROM filtered_transactions f
                INNER JOIN latest_dates d
                    ON d.kode_kantor = f.kode_kantor
                    AND d.no_rekening = f.no_rekening
                    AND d.latest_date = f.tanggal_transaksi
                GROUP BY f.kode_kantor, f.no_rekening, f.tanggal_transaksi
            )
            SELECT
                CAST(a.no_rekening AS CHAR) AS no_rekening,
                CAST(a.kode_kantor AS CHAR) AS kode_kantor,
                CAST(a.amount_call AS CHAR) AS amount_call,
                DATE_FORMAT(p.tanggal_transaksi, \'%Y-%m-%d\') AS last_payment_date,
                CAST(p.total AS CHAR) AS last_payment_total
            FROM amounts a
            LEFT JOIN latest_payments p
                ON p.kode_kantor = a.kode_kantor
                AND p.no_rekening = a.no_rekening
            ORDER BY a.kode_kantor ASC, a.no_rekening ASC
        ');
        $statement->execute($parameters);

        $items = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $lastPaymentDate = $row['last_payment_date'] ?? null;
            $items[] = [
                'no_rekening' => (string) $row['no_rekening'],
                'kode_kantor' => (string) $row['kode_kantor'],
                'amount_call' => self::decimalAmount($row['amount_call']),
                'last_payment' => $lastPaymentDate === null ? null : [
                    'tanggal_transaksi' => (string) $lastPaymentDate,
                    'total' => self::decimalAmount($row['last_payment_total']),
                ],
            ];
        }

        return $items;
    }

    /**
     * @param array<int, string> $officeCodes
     * @return array<int, array{kode_kantor:string,cabang:?string,pokok:string,bunga:string,total:string}>
     */
    public static function branchSummaries(string $closingDate, string $actualDate, array $officeCodes): array
    {
        $codeParameters = [];
        $officeParameters = [];
        $parameters = [
            'closing_date' => $closingDate,
            'actual_date' => $actualDate,
        ];

        foreach ($officeCodes as $index => $officeCode) {
            $parameterName = 'office_code_' . $index;
            $codeParameters[] = ':' . $parameterName;
            $parameters[$parameterName] = $officeCode;
            $officeParameters[$parameterName] = $officeCode;
        }

        $statement = BankApiDatabase::dpk()->prepare('
            SELECT
                CAST(kode_kantor AS CHAR) AS kode_kantor,
                CAST(COALESCE(SUM(pokok), 0) AS CHAR) AS pokok,
                CAST(COALESCE(SUM(bunga), 0) AS CHAR) AS bunga,
                CAST(COALESCE(SUM(total), 0) AS CHAR) AS total
            FROM transaksi_ph
            WHERE tanggal_transaksi > :closing_date
              AND tanggal_transaksi <= :actual_date
              AND kode_kantor IN (' . implode(', ', $codeParameters) . ')
            GROUP BY kode_kantor
        ');
        $statement->execute($parameters);

        $amountsByOffice = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $amountsByOffice[(string) $row['kode_kantor']] = $row;
        }

        $branchStatement = BankApiDatabase::branch()->prepare(
            'SELECT CAST(kode_kantor AS CHAR) AS kode_kantor, nama_kantor
             FROM kode_kantor
             WHERE kode_kantor IN (' . implode(', ', $codeParameters) . ')'
        );
        $branchStatement->execute($officeParameters);

        $branchesByOffice = [];
        foreach ($branchStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $branchesByOffice[(string) $row['kode_kantor']] = (string) $row['nama_kantor'];
        }

        $items = [];
        foreach ($officeCodes as $officeCode) {
            $amounts = $amountsByOffice[$officeCode] ?? [];
            $items[] = [
                'kode_kantor' => $officeCode,
                'cabang' => $branchesByOffice[$officeCode] ?? null,
                'pokok' => self::decimalAmount($amounts['pokok'] ?? '0'),
                'bunga' => self::decimalAmount($amounts['bunga'] ?? '0'),
                'total' => self::decimalAmount($amounts['total'] ?? '0'),
            ];
        }

        return $items;
    }

    /** Preserve the exact integer returned by SUM without converting it to float. */
    private static function decimalAmount($value): string
    {
        $amount = (string) $value;

        return str_contains($amount, '.') ? $amount : $amount . '.00';
    }
}
