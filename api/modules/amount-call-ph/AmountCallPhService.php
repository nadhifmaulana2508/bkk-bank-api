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
        [$codeParameters, $officeParameters] = self::officeCodeFilter($officeCodes, 'office_code');
        $parameters = $officeParameters + [
            'closing_date' => $closingDate,
            'actual_date' => $actualDate,
        ];

        $statement = $pdo->prepare('
            WITH daily_transactions AS (
                SELECT
                    kode_kantor,
                    no_rekening,
                    tanggal_transaksi,
                    COALESCE(SUM(total), 0) AS daily_total
                FROM transaksi_ph
                WHERE tanggal_transaksi > :closing_date
                  AND tanggal_transaksi <= :actual_date
                  AND kode_kantor IN (' . implode(', ', $codeParameters) . ')
                GROUP BY kode_kantor, no_rekening, tanggal_transaksi
            ),
            ranked_payments AS (
                SELECT
                    kode_kantor,
                    no_rekening,
                    tanggal_transaksi,
                    daily_total,
                    SUM(daily_total) OVER (
                        PARTITION BY kode_kantor, no_rekening
                    ) AS amount_call,
                    ROW_NUMBER() OVER (
                        PARTITION BY kode_kantor, no_rekening
                        ORDER BY tanggal_transaksi DESC
                    ) AS payment_rank
                FROM daily_transactions
            )
            SELECT
                CAST(no_rekening AS CHAR) AS no_rekening,
                CAST(kode_kantor AS CHAR) AS kode_kantor,
                CAST(amount_call AS CHAR) AS amount_call,
                DATE_FORMAT(tanggal_transaksi, \'%Y-%m-%d\') AS last_payment_date,
                CAST(daily_total AS CHAR) AS last_payment_total
            FROM ranked_payments
            WHERE payment_rank = 1
            ORDER BY kode_kantor ASC, no_rekening ASC
        ');
        $statement->execute($parameters);

        $items = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $lastPaymentDate = $row['last_payment_date'] ?? null;
            $items[] = [
                'no_rekening' => (string) $row['no_rekening'],
                'kode_kantor' => self::normalizedOfficeCode($row['kode_kantor']),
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
        [$codeParameters, $officeParameters] = self::officeCodeFilter($officeCodes, 'office_code');
        $parameters = $officeParameters + [
            'closing_date' => $closingDate,
            'actual_date' => $actualDate,
        ];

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
            $amountsByOffice[self::normalizedOfficeCode($row['kode_kantor'])] = $row;
        }

        $branchStatement = BankApiDatabase::branch()->prepare(
            'SELECT CAST(kode_kantor AS CHAR) AS kode_kantor, nama_kantor
             FROM kode_kantor
             WHERE kode_kantor IN (' . implode(', ', $codeParameters) . ')'
        );
        $branchStatement->execute($officeParameters);

        $branchesByOffice = [];
        foreach ($branchStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $branchesByOffice[self::normalizedOfficeCode($row['kode_kantor'])] = (string) $row['nama_kantor'];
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

    /**
     * Match both padded and unpadded numeric office codes without wrapping the
     * indexed database column in LPAD/CAST.
     *
     * @param array<int, string> $officeCodes
     * @return array{0:array<int,string>,1:array<string,string>}
     */
    private static function officeCodeFilter(array $officeCodes, string $prefix): array
    {
        $placeholders = [];
        $parameters = [];
        $index = 0;
        foreach ($officeCodes as $officeCode) {
            $variants = [$officeCode];
            if (preg_match('/^0*([0-9]+)$/D', $officeCode, $matches) === 1) {
                $variants[] = $matches[1];
            }

            foreach (array_unique($variants) as $variant) {
                $parameterName = $prefix . '_' . $index++;
                $placeholders[] = ':' . $parameterName;
                $parameters[$parameterName] = $variant;
            }
        }

        return [$placeholders, $parameters];
    }

    private static function normalizedOfficeCode($value): string
    {
        $code = trim((string) $value);

        return preg_match('/^\d{1,3}$/D', $code) === 1
            ? str_pad($code, 3, '0', STR_PAD_LEFT)
            : $code;
    }
}
