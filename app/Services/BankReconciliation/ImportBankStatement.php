<?php

namespace App\Services\BankReconciliation;

use App\Exceptions\DuplicateBankTransactionsException;
use App\Models\BankLedgerEntry;
use App\Models\BankReconciliation;
use App\Models\CashbookBankDeposit;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use Smalot\PdfParser\Parser as PdfParser;
use ZipArchive;

class ImportBankStatement
{
    /** @var array{file_type:string, pdf_text_extracted:bool, pdf_rows_parsed:int} */
    private array $lastResult = [
        'file_type' => 'tabular',
        'pdf_text_extracted' => false,
        'pdf_rows_parsed' => 0,
    ];

    public function __construct(
        private readonly LedgerChannelResolver $channelResolver,
        private readonly ReconciliationPeriodGuard $periodGuard,
        private readonly ReconciliationPeriodService $periods,
        private readonly AutoMatchImportedBankTransactions $autoMatcher,
    ) {}

    public function handle(UploadedFile $file, ?User $user = null, ?BankReconciliation $period = null, bool $preserveReconciled = false): int
    {
        $this->lastResult = [
            'file_type' => strtolower($file->getClientOriginalExtension()) === 'pdf' ? 'pdf' : 'tabular',
            'pdf_text_extracted' => false,
            'pdf_rows_parsed' => 0,
        ];
        $rows = $this->rows($file);

        if ($rows === []) {
            if ($this->lastResult['file_type'] === 'pdf' && ! $this->lastResult['pdf_text_extracted']) {
                return 0;
            }

            throw ValidationException::withMessages(['statement' => 'The bank statement contains no data rows.']);
        }

        $preparedRows = [];
        $duplicates = [];
        $seenStatementIds = [];
        $seenFingerprints = [];

        foreach ($rows as $index => $row) {
            $data = $this->normalize($row, $index + 2);
            $data['bank_account'] = $period?->bank_account ?? config('bank_reconciliation.bank_accounts.0');
            $this->periodGuard->assertMutableDate($data['transaction_date']);
            if ($period !== null && ! Carbon::parse($data['transaction_date'])->betweenIncluded($period->period_start, $period->period_end)) {
                $rowNumber = $index + 2;
                throw ValidationException::withMessages([
                    'statement' => "Transaction on row {$rowNumber} falls outside the selected reconciliation period.",
                ]);
            }

            $statementId = (string) $data['statement_id'];
            $fingerprint = $this->duplicateFingerprint($data);
            $existingByStatement = BankLedgerEntry::query()->where('statement_id', $statementId)->first();
            if ($preserveReconciled && $existingByStatement?->status === 'reconciled') {
                continue;
            }
            $cashbookDeposit = CashbookBankDeposit::query()
                ->where('bank_account', $data['bank_account'])
                ->whereDate('deposit_date', $data['transaction_date'])
                ->where('amount', (float) $data['amount'])
                ->where('reference_number', $data['reference_number'])
                ->first();

            if ($existingByStatement !== null) {
                $duplicates[] = $this->duplicateDetails($data, 'Statement ID already imported.', $existingByStatement, $index + 2);
            } elseif (isset($seenStatementIds[$statementId])) {
                $duplicates[] = $this->duplicateDetails($data, 'Duplicate statement ID in the uploaded statement; matches row '.$seenStatementIds[$statementId].'.', null, $index + 2);
            } elseif ($cashbookDeposit === null && ($existing = $this->findDuplicateEntry($data)) !== null && ! ($preserveReconciled && $existing->status === 'reconciled')) {
                $duplicates[] = $this->duplicateDetails($data, 'Matching transaction already exists with the same type, date, amount, and reference.', $existing, $index + 2);
            } elseif (isset($seenFingerprints[$fingerprint])) {
                $duplicates[] = $this->duplicateDetails($data, 'Duplicate transaction in the uploaded statement; matches row '.$seenFingerprints[$fingerprint].'.', null, $index + 2);
            }

            $preparedRows[] = $data;
            $seenStatementIds[$statementId] ??= $index + 2;
            $seenFingerprints[$fingerprint] ??= $index + 2;
        }

        if ($duplicates !== []) {
            throw DuplicateBankTransactionsException::make($duplicates, count($preparedRows));
        }

        $created = 0;

        $autoMatched = 0;
        DB::transaction(function () use ($preparedRows, &$created, &$autoMatched, $user, $period) {
            $importedEntries = collect();
            foreach ($preparedRows as $data) {
                if (BankLedgerEntry::query()->where('statement_id', $data['statement_id'])->exists()) {
                    throw ValidationException::withMessages([
                        'statement' => "Statement ID {$data['statement_id']} is already imported.",
                    ]);
                }

                $cashbookDeposit = CashbookBankDeposit::query()
                    ->where('bank_account', $data['bank_account'])
                    ->whereDate('deposit_date', $data['transaction_date'])
                    ->where('amount', (float) $data['amount'])
                    ->where('reference_number', $data['reference_number'])
                    ->first();
                if ($cashbookDeposit !== null && ($ledger = $cashbookDeposit->bankLedgerEntry()->lockForUpdate()->first()) !== null) {
                    $ledger->forceFill([
                        'statement_id' => $data['statement_id'], 'description' => $data['description'],
                        'reference_number' => $data['reference_number'], 'payment_method' => $data['payment_method'],
                    ])->save();
                    $importedEntries->push($ledger->fresh());
                    $created++;
                    continue;
                }

                $importedEntries->push(BankLedgerEntry::query()->create($data));
                $created++;
            }

            if ($user !== null && $importedEntries->isNotEmpty()) {
                $autoMatched = $this->autoMatcher->handle($importedEntries, $user);
            }

            BankReconciliation::query()
                ->whereIn('status', ['draft', 'ready_for_review'])
                ->get()
                ->each(fn (BankReconciliation $period) => $this->periods->recalculate($period));

            if ($user !== null) {
                SecurityActivityEvent::query()->create([
                    'actor_id' => $user->id,
                    'action' => 'bank_statement_imported',
                    'summary' => "{$user->name} imported {$created} bank transaction(s) for reconciliation.",
                    'metadata' => [
                        'imported_count' => $created,
                        'auto_matched_count' => $autoMatched,
                        'period_id' => $period?->id,
                    ],
                    'occurred_at' => now(),
                ]);
            }
        });

        return $created;
    }

    /**
     * Return details about the most recent import attempt. This lets the
     * controller distinguish an image-only PDF from a malformed tabular file
     * without changing the existing integer return contract.
     */
    public function result(): array
    {
        return $this->lastResult;
    }

    private function rows(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if ($extension === 'xls') {
            throw ValidationException::withMessages(['statement' => 'Legacy .xls files are not supported. Convert the statement to .xlsx or .csv before uploading.']);
        }

        return match ($extension) {
            'xlsx' => $this->xlsxRows($file->getRealPath()),
            'pdf' => $this->pdfRows($file->getRealPath()),
            default => $this->csvRows($file->getRealPath()),
        };
    }

    /**
     * Parse text-based bank statement rows without OCR. Image-only PDFs return
     * an empty set so the uploaded document can still be used for manual entry.
     */
    private function pdfRows(string $path): array
    {
        try {
            $text = trim((new PdfParser)->parseFile($path)->getText());
        } catch (\Throwable) {
            // Keep malformed or image-only PDFs available as supporting
            // evidence. No transaction is fabricated when text extraction
            // fails; Staff can use the existing manual-entry modal.
            return [];
        }

        if ($text === '') {
            return [];
        }

        $this->lastResult['pdf_text_extracted'] = true;
        $rows = [];
        $lines = preg_split(
            '/\R+|(?<!\d)(?=(?:\d{1,2}-[A-Za-z]{3}-\d{4}|\d{4}-\d{1,2}-\d{1,2}|\d{1,2}[\/-]\d{1,2}[\/-]\d{4})\s+)/',
            $text,
        ) ?: [];
        foreach ($lines as $line) {
            $row = $this->parsePdfTransactionLine($line);
            if ($row !== null) {
                $rows[] = $row;
            }
        }
        $this->lastResult['pdf_rows_parsed'] = count($rows);

        return $rows;
    }

    private function parsePdfTransactionLine(string $line): ?array
    {
        $line = trim(preg_replace('/\s+/', ' ', $line));
        if ($line === '') {
            return null;
        }

        $date = null;
        $remainder = null;
        foreach ([
            '/^(?<date>\d{1,2}-[A-Za-z]{3}-\d{4})\s+(?<rest>.+)$/',
            '/^(?<date>\d{4}-\d{1,2}-\d{1,2})\s+(?<rest>.+)$/',
            '/^(?<date>\d{1,2}[\/-]\d{1,2}[\/-]\d{4})\s+(?<rest>.+)$/',
        ] as $pattern) {
            if (preg_match($pattern, $line, $matches) === 1) {
                $date = $this->parsePdfDate($matches['date']);
                $remainder = trim($matches['rest']);
                break;
            }
        }
        if ($date === null || $remainder === null) {
            return null;
        }

        preg_match_all('/\(?-?\s*(?:₱|PHP)?\s*\d[\d,]*(?:\.\d{2})\)?/', $remainder, $matches, PREG_OFFSET_CAPTURE);
        if (($matches[0] ?? []) === []) {
            return null;
        }

        $firstAmountOffset = $matches[0][0][1];
        $prefix = trim(substr($remainder, 0, $firstAmountOffset));
        $amounts = array_map(fn (array $match) => $this->parsePdfAmount($match[0]), $matches[0]);
        $movementCandidates = count($amounts) > 1 ? array_slice($amounts, 0, -1) : $amounts;
        $lower = strtolower($line);
        $columnType = null;
        if (count($movementCandidates) >= 2) {
            $debit = $movementCandidates[0];
            $credit = $movementCandidates[1];
            if (abs($debit) > 0 && abs($credit) == 0.0) {
                $columnType = 'withdrawal';
            } elseif (abs($credit) > 0 && abs($debit) == 0.0) {
                $columnType = 'deposit';
            }
        }
        $movementRaw = collect($movementCandidates)->reverse()->first(fn (float $amount) => $amount != 0.0);
        if ($movementRaw === null || $movementRaw == 0.0) {
            return null;
        }
        $movement = abs($movementRaw);

        $reference = $this->pdfReference($prefix);
        $description = trim($reference === null ? $prefix : str_replace($reference, '', $prefix));
        $description = $description !== '' ? $description : 'Bank statement transaction';
        $transactionType = $columnType
            ?? (str_contains($lower, 'debit')
            || str_contains($lower, 'withdraw')
            || str_contains($lower, 'check')
            || str_contains($lower, 'cheque')
            || str_contains($lower, 'payment')
            || str_contains($lower, 'charge')
            || str_contains($lower, 'fee')
            || str_contains($lower, 'transfer out')
            || $movementRaw < 0
            ? 'withdrawal'
            : 'deposit');

        return [
            'statement_id' => 'PDF-'.strtoupper(substr(sha1($line), 0, 24)),
            'description' => $description,
            'reference_number' => $reference,
            'amount' => number_format($movement, 2, '.', ''),
            'transaction_date' => $date,
            'transaction_type' => $transactionType,
        ];
    }

    private function parsePdfDate(string $value): ?string
    {
        $value = trim(str_replace(['–', '—', '‑'], '-', $value));
        if (preg_match('/^(?<day>\d{1,2})-(?<month>[A-Za-z]{3})-(?<year>\d{4})$/', $value, $matches) === 1) {
            $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
            $month = $months[strtolower($matches['month'])] ?? null;
            if ($month !== null) {
                return sprintf('%04d-%02d-%02d', (int) $matches['year'], $month, (int) $matches['day']);
            }
        }

        if (preg_match('/^(?<year>\d{4})[\/-](?<month>\d{1,2})[\/-](?<day>\d{1,2})$/', $value, $matches) === 1) {
            return Carbon::create((int) $matches['year'], (int) $matches['month'], (int) $matches['day'])->toDateString();
        }

        if (preg_match('/^(?<day>\d{1,2})[\/-](?<month>\d{1,2})[\/-](?<year>\d{4})$/', $value, $matches) === 1) {
            return Carbon::create((int) $matches['year'], (int) $matches['month'], (int) $matches['day'])->toDateString();
        }

        return null;
    }

    private function parsePdfAmount(string $value): float
    {
        $negative = str_contains($value, '-') || str_contains($value, '(');
        $number = (float) str_replace([',', '₱', 'PHP', '(', ')', ' '], '', $value);

        return $negative ? -abs($number) : abs($number);
    }

    private function pdfReference(string $prefix): ?string
    {
        $tokens = preg_split('/\s+/', trim($prefix), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach (array_reverse($tokens) as $token) {
            $token = trim($token, "\t\n\r\0\x0B,;:");
            if ($token !== '' && preg_match('/^(?=.*\d)[A-Za-z0-9][A-Za-z0-9._\/-]*$/', $token) === 1) {
                return $token;
            }
        }

        return null;
    }

    private function csvRows(string $path): array
    {
        $handle = fopen($path, 'rb');

        try {
            $rawHeaders = fgetcsv($handle);
            if ($rawHeaders === false) {
                return [];
            }
            $headers = $this->headers($rawHeaders);
            $rows = [];

            while (($values = fgetcsv($handle)) !== false) {
                if (count(array_filter($values, fn ($value) => trim((string) $value) !== '')) === 0) {
                    continue;
                }

                $rows[] = $this->combineRow($headers, $values);
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    private function xlsxRows(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['statement' => 'The Excel file could not be opened.']);
        }

        try {
            $sharedStrings = [];
            if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
                foreach ($this->xmlDocument($xml)->si as $string) {
                    $sharedStrings[] = $this->xmlText($string);
                }
            }

            $sheet = $this->xmlDocument($zip->getFromName('xl/worksheets/sheet1.xml'));
            if ($sheet->getName() !== 'worksheet' || ! isset($sheet->sheetData)) {
                throw ValidationException::withMessages(['statement' => 'The Excel file does not contain valid worksheet data.']);
            }
            $rows = [];
            $headers = null;

            foreach ($sheet->sheetData->row as $row) {
                $values = [];
                foreach ($row->c as $cell) {
                    $value = match ((string) $cell['t']) {
                        's' => $sharedStrings[(int) $cell->v] ?? '',
                        'inlineStr' => $this->xmlText($cell->is),
                        default => (string) $cell->v,
                    };
                    $values[$this->columnIndex((string) $cell['r'])] = $value;
                }

                $nonempty = array_filter($values, fn ($value) => trim((string) $value) !== '');
                if ($nonempty === []) {
                    continue;
                }
                $columnCount = max(count($headers ?? []), max(array_keys($nonempty)));
                $values = array_map(fn (int $column) => $values[$column] ?? null, range(1, $columnCount));

                if ($headers === null) {
                    $headers = $this->headers($values);

                    continue;
                }
                $rows[] = $this->combineRow($headers, $values);
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    private function headers(array $headers): array
    {
        $headers = array_map(
            fn ($header) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $header))),
            $headers,
        );
        if (in_array('', $headers, true) || count(array_unique($headers)) !== count($headers)) {
            throw ValidationException::withMessages(['statement' => 'Statement column headers must be nonempty and unique.']);
        }

        return $headers;
    }

    private function combineRow(array $headers, array $values): array
    {
        if (count($values) > count($headers)) {
            throw ValidationException::withMessages(['statement' => 'A statement row has more values than its column headers.']);
        }

        return array_combine($headers, array_pad($values, count($headers), null));
    }

    private function xmlDocument(string|false $xml): SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $document = $xml === false ? false : simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
            if ($document === false) {
                throw ValidationException::withMessages(['statement' => 'The Excel file contains a missing or invalid worksheet or text document.']);
            }

            return $document;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function xmlText(SimpleXMLElement $element): string
    {
        return implode('', array_map('strval', $element->xpath(
            './*[local-name()="t"] | ./*[local-name()="r"]/*[local-name()="t"]',
        )));
    }

    private function columnIndex(string $cellReference): int
    {
        if (preg_match('/^([A-Z]+)/i', $cellReference, $matches) !== 1) {
            throw ValidationException::withMessages(['statement' => 'The Excel file contains an invalid cell reference.']);
        }

        $column = 0;
        foreach (str_split(strtoupper($matches[1])) as $letter) {
            $column = ($column * 26) + ord($letter) - ord('A') + 1;
        }

        return $column;
    }

    private function normalize(array $row, int $line): array
    {
        $row = collect($row)->mapWithKeys(fn ($value, $key) => [strtolower(trim((string) $key)) => is_string($value) ? trim($value) : $value])->all();
        $statementId = $this->value($row, ['statement_id', 'statement id', 'transaction_id', 'transaction id', 'id']);
        $description = $this->value($row, ['description', 'details', 'narration']);
        $amount = $this->value($row, ['amount', 'transaction_amount', 'transaction amount']);
        $date = $this->value($row, ['transaction_date', 'transaction date', 'date', 'value_date']);
        $transactionType = strtolower($this->value($row, ['transaction_type', 'transaction type', 'type']) ?? 'deposit');

        if (blank($statementId) || blank($description) || blank($amount) || blank($date)) {
            throw ValidationException::withMessages(['statement' => "Missing required transaction data on row {$line}."]);
        }

        if (! in_array($transactionType, ['deposit', 'withdrawal'], true)) {
            throw ValidationException::withMessages(['statement' => "Invalid transaction type on row {$line}."]);
        }

        $amount = str_replace(',', '', $amount);
        if (Validator::make(['amount' => $amount], [
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
        ])->fails()) {
            throw ValidationException::withMessages(['statement' => "Invalid amount on row {$line}."]);
        }

        try {
            if (is_numeric($date)) {
                $excelSerial = (float) $date;
                $wholeDays = (int) floor($excelSerial);
                $fractionalSeconds = (int) round(($excelSerial - $wholeDays) * 86400);
                $transactionDate = Carbon::create(1899, 12, 30)
                    ->addDays($wholeDays)
                    ->addSeconds($fractionalSeconds)
                    ->toDateString();
            } else {
                $transactionDate = Carbon::parse($date)->toDateString();
            }
        } catch (\Throwable) {
            throw ValidationException::withMessages(['statement' => "Invalid transaction date on row {$line}."]);
        }

        return [
            'statement_id' => $statementId,
            'description' => $description,
            'reference_number' => $this->value($row, ['reference_number', 'reference number', 'reference', 'transaction_reference']),
            'amount' => $amount,
            'transaction_date' => $transactionDate,
            'payment_method' => $this->value($row, ['payment_method', 'payment method', 'channel'])
                ?? $this->channelResolver->resolve($description),
            'transaction_type' => $transactionType,
            'status' => $transactionType === 'withdrawal' ? 'unreconciled' : 'unmatched',
        ];
    }

    private function value(array $row, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $row) && filled($row[$key])) {
                return (string) $row[$key];
            }
        }

        return null;
    }

    private function isDuplicateEntry(array $data): bool
    {
        return $this->findDuplicateEntry($data) !== null;
    }

    private function findDuplicateEntry(array $data): ?BankLedgerEntry
    {
        $query = BankLedgerEntry::query()
            ->where('transaction_type', $data['transaction_type'])
            ->whereDate('transaction_date', $data['transaction_date'])
            ->where('amount', (float) $data['amount']);

        return filled($data['reference_number'])
            ? $query->where('reference_number', $data['reference_number'])->first()
            : $query->where('description', $data['description'])->first();
    }

    private function duplicateFingerprint(array $data): string
    {
        return implode('|', [
            $data['transaction_type'],
            $data['transaction_date'],
            number_format((float) $data['amount'], 2, '.', ''),
            $data['reference_number'] ?: $data['description'],
        ]);
    }

    private function duplicateDetails(array $data, string $reason, ?BankLedgerEntry $existing, int $rowNumber): array
    {
        return [
            'row' => $rowNumber,
            'transaction_date' => $data['transaction_date'],
            'reference_number' => $data['reference_number'] ?: $data['statement_id'],
            'transaction_type' => $data['transaction_type'],
            'amount' => (float) $data['amount'],
            'reason' => $reason,
            'existing_record' => $existing ? [
                'id' => $existing->id,
                'statement_id' => $existing->statement_id,
                'reference_number' => $existing->reference_number,
                'transaction_date' => $existing->transaction_date?->toDateString(),
                'description' => $existing->description,
            ] : null,
        ];
    }
}
