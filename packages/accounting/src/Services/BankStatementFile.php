<?php

namespace Sledeci\Accounting\Services;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Sledeci\Accounting\Exceptions\LedgerException;

/**
 * Reads the CSV or Excel statement a bank or M-Pesa lets you download.
 *
 * Banks name and order their columns differently, so columns are found by their headings.
 * Rows without a date (totals, opening balance) are skipped: BankReconciliation::import() checks
 * the result against the statement's balances, so a row that was missed can't go unnoticed.
 */
class BankStatementFile
{
    /** Headings in order of preference, lower case letters only and without the currency. */
    private const HEADINGS = [
        'date' => ['transactiondate', 'trandate', 'txndate', 'transdate', 'date', 'completiontime', 'postingdate', 'postdate', 'bookingdate', 'valuedate'],
        'description' => ['description', 'narrative', 'narration', 'particulars', 'transactiondetails', 'transactiondescription', 'details', 'remarks'],
        'reference' => ['reference', 'referenceno', 'referencenumber', 'refno', 'ref', 'transactionreference', 'receiptno', 'transactionid', 'chequeno', 'chequenumber'],
        'out' => ['debit', 'debits', 'debitamount', 'withdrawal', 'withdrawals', 'withdrawn', 'moneyout', 'paidout', 'dr'],
        'in' => ['credit', 'credits', 'creditamount', 'deposit', 'deposits', 'moneyin', 'paidin', 'cr'],
        'amount' => ['amount', 'transactionamount'],
        'side' => ['drcr', 'crdr', 'debitcredit', 'creditdebit', 'dc', 'type', 'transactiontype'],
    ];

    /** Day before month, as in Kenya; month first only when the file can't be read otherwise. */
    private const DATE_FORMATS = [
        'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d', 'Y/m/d', 'd-M-Y', 'd M Y', 'd/M/Y', 'd-M-y', 'd M y', 'd/M/y',
        'd/m/y', 'd-m-y', 'd.m.y', 'M d, Y', 'm/d/Y', 'm-d-Y', 'm/d/y',
    ];

    /** @return list<array{date: string, description: string, reference: ?string, cents: int}> money in is positive */
    public function read(string $path): array
    {
        try {
            $reader = IOFactory::createReaderForFile($path, [IOFactory::READER_XLSX, IOFactory::READER_XLS, IOFactory::READER_CSV]);
            $reader->setReadDataOnly(true);
            $rows = $reader->load($path)->getActiveSheet()->toArray(null, false, false, false);
        } catch (\Throwable $e) {
            throw new LedgerException('The file could not be read. Download the statement from your bank as CSV or Excel.', previous: $e);
        }

        [$header, $columns] = $this->findColumns($rows);
        $cell = fn (array $row, string $column) => isset($columns[$column]) ? $row[$columns[$column]] ?? null : null;

        $found = [];
        foreach (array_slice($rows, $header + 1, null, true) as $index => $row) {
            $cents = isset($columns['amount'])
                ? $this->signed($this->cents($cell($row, 'amount')), $cell($row, 'side'))
                : abs($this->cents($cell($row, 'in'))) - abs($this->cents($cell($row, 'out')));

            if ($cents !== 0 && preg_match('/\d/', (string) $cell($row, 'date'))) {
                $found[$index + 1] = [
                    'date' => $cell($row, 'date'),
                    'description' => mb_substr(trim(preg_replace('/\s+/', ' ', (string) $cell($row, 'description'))), 0, 500),
                    'reference' => mb_substr(trim((string) $cell($row, 'reference')), 0, 255) ?: null,
                    'cents' => $cents,
                ];
            }
        }

        return $this->withDates($found);
    }

    /** @return array{0: int, 1: array<string, int>} header row index and column positions */
    private function findColumns(array $rows): array
    {
        // Banks put the account name, address and period above the table.
        foreach (array_slice($rows, 0, 60, true) as $index => $row) {
            $headings = array_map(
                fn ($cell) => preg_replace('/(kes|kshs?)$/', '', preg_replace('/[^a-z]/', '', strtolower((string) $cell))),
                $row,
            );

            $columns = [];
            foreach (self::HEADINGS as $column => $names) {
                foreach ($names as $name) {
                    if (($position = array_search($name, $headings, true)) !== false) {
                        $columns[$column] = $position;
                        break;
                    }
                }
            }

            if (isset($columns['in'], $columns['out'])) {
                unset($columns['amount']);
            }
            if (isset($columns['date']) && (isset($columns['amount']) || isset($columns['in'], $columns['out']))) {
                return [$index, $columns];
            }
        }

        throw new LedgerException('No transactions table was found in the file. It needs a heading row with a date, and either money in and money out or an amount.');
    }

    private function cents(mixed $value): int
    {
        if (is_int($value) || is_float($value)) {
            return (int) round($value * 100);
        }

        $text = strtoupper(trim((string) $value));
        if (! preg_match('/\d[\d,]*(\.\d+)?/', $text, $number)) {
            return 0;
        }

        $cents = (int) round((float) str_replace(',', '', $number[0]) * 100);

        return preg_match('/^\(|^[^\d]*-|-$|DR\.?$/', $text) ? -$cents : $cents;
    }

    /** Some banks give one amount column without signs, and a second one that says DR or CR. */
    private function signed(int $cents, mixed $side): int
    {
        return match (true) {
            (bool) preg_match('/^(d|dr|debit)$/i', trim((string) $side)) => -abs($cents),
            (bool) preg_match('/^(c|cr|credit)$/i', trim((string) $side)) => abs($cents),
            default => $cents,
        };
    }

    /** A file uses one date format throughout, so take the one that reads the most rows. */
    private function withDates(array $rows): array
    {
        $best = [];
        foreach (self::DATE_FORMATS as $format) {
            $dates = array_filter(array_map(fn ($row) => $this->date($row['date'], $format), $rows));
            if (count($dates) > count($best)) {
                $best = $dates;
            }
        }

        if ($unread = array_diff_key($rows, $best)) {
            $row = array_key_first($unread);
            throw new LedgerException("The date in row {$row} (\"{$unread[$row]['date']}\") could not be read.");
        }

        return array_values(array_map(fn ($row, $date) => ['date' => $date] + $row, $rows, $best));
    }

    private function date(mixed $value, string $format): ?string
    {
        if (is_int($value) || is_float($value)) {
            return $value > 36526 && $value < 73051 ? ExcelDate::excelToDateTimeObject($value)->format('Y-m-d') : null; // years 2000 to 2099
        }

        $text = trim(preg_replace('/[T\s]+\d{1,2}:\d{2}.*$/', '', trim((string) $value)));
        $date = \DateTimeImmutable::createFromFormat("!{$format}", $text);

        // PHP reads 31/02 as 3 March and 26 as the year 26.
        return $date && ! \DateTimeImmutable::getLastErrors() && $date->format('Y') >= 2000 ? $date->format('Y-m-d') : null;
    }
}
