<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\BankReconciliation;
use App\Models\BankStatementImport;
use App\Support\DecimalAmount;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class BankStatementImportService
{
    public function import(BankReconciliation $reconciliation, UploadedFile $file, int $actorId): array
    {
        if ($reconciliation->status !== 'draft') {
            throw new RuntimeException('Completed reconciliations cannot accept statement imports.');
        }
        if ($file->getSize() > 5 * 1024 * 1024) {
            throw ValidationException::withMessages(['statement_file' => 'The maximum import file size is 5 MB.']);
        }

        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['csv', 'txt', 'ofx'], true)) {
            throw ValidationException::withMessages(['statement_file' => 'Upload a CSV, TXT or OFX statement file.']);
        }
        $contents = file_get_contents($file->getRealPath());
        if ($contents === false || $contents === '') {
            throw ValidationException::withMessages(['statement_file' => 'The statement file is empty or unreadable.']);
        }

        $rows = $extension === 'ofx' ? $this->parseOfx($contents) : $this->parseCsv($contents);
        if ($rows === []) {
            throw ValidationException::withMessages(['statement_file' => 'No transaction rows were found in the statement file.']);
        }
        if (count($rows) > 5000) {
            throw ValidationException::withMessages(['statement_file' => 'A single import is limited to 5,000 transactions.']);
        }

        foreach ($rows as $index => $row) {
            if ($row['date'] > $reconciliation->statement_date->toDateString()) {
                throw ValidationException::withMessages(['statement_file' => 'Transaction row '.($index + 1).' is later than the reconciliation statement date.']);
            }
        }

        return DB::transaction(function () use ($reconciliation, $file, $extension, $contents, $rows, $actorId): array {
            $locked = BankReconciliation::query()->lockForUpdate()->findOrFail($reconciliation->id);
            if ($locked->status !== 'draft') {
                throw new RuntimeException('Completed reconciliations cannot accept statement imports.');
            }

            $batch = BankStatementImport::query()->create([
                'bank_reconciliation_id' => $locked->id,
                'original_filename' => substr($file->getClientOriginalName(), 0, 255),
                'file_format' => $extension,
                'file_sha256' => hash('sha256', $contents),
                'rows_seen' => count($rows),
                'rows_imported' => 0,
                'rows_duplicated' => 0,
                'imported_by' => $actorId,
            ]);

            $imported = 0;
            $duplicated = 0;
            $occurrences = [];
            foreach ($rows as $row) {
                $reference = strtoupper(trim((string) ($row['reference'] ?? '')));
                $baseIdentity = $reference !== ''
                    ? implode('|', [$row['date'], $reference])
                    : implode('|', [$row['date'], mb_strtolower($row['description']), $this->normalizeAmount($row['amount'])]);
                $occurrences[$baseIdentity] = ($occurrences[$baseIdentity] ?? 0) + 1;
                $fingerprint = hash('sha256', $baseIdentity.'|'.$occurrences[$baseIdentity]);

                $exists = DB::table('bank_statement_lines')
                    ->where('bank_reconciliation_id', $locked->id)
                    ->where('source_fingerprint', $fingerprint)->exists();
                if ($exists) {
                    $duplicated++;
                    continue;
                }

                DB::table('bank_statement_lines')->insert([
                    'bank_reconciliation_id' => $locked->id,
                    'import_batch_id' => $batch->id,
                    'transaction_date' => $row['date'],
                    'bank_reference' => $row['reference'],
                    'description' => $row['description'],
                    'signed_amount' => $row['amount'],
                    'source_fingerprint' => $fingerprint,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $imported++;
            }

            $batch->forceFill(['rows_imported' => $imported, 'rows_duplicated' => $duplicated])->save();

            return ['batch' => $batch->fresh(), 'imported' => $imported, 'duplicated' => $duplicated, 'seen' => count($rows)];
        }, 3);
    }

    private function parseCsv(string $contents): array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        $firstLine = strtok($contents, "\r\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : (substr_count($firstLine, "\t") > substr_count($firstLine, ',') ? "\t" : ',');
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);
        $headers = fgetcsv($stream, 0, $delimiter);
        if (! is_array($headers)) {
            fclose($stream);
            throw ValidationException::withMessages(['statement_file' => 'CSV header row is missing.']);
        }
        $headers = array_map(fn ($value) => strtolower(trim((string) $value)), $headers);
        $aliases = [
            'date' => ['date', 'transaction date', 'booking date', 'posted date', 'dtposted'],
            'description' => ['description', 'name', 'memo', 'details', 'payee', 'transaction'],
            'amount' => ['amount', 'signed amount', 'transaction amount', 'value'],
            'reference' => ['reference', 'bank reference', 'ref', 'fitid', 'transaction id'],
        ];
        $columns = [];
        foreach ($aliases as $field => $names) {
            foreach ($names as $name) {
                $position = array_search($name, $headers, true);
                if ($position !== false) {
                    $columns[$field] = $position;
                    break;
                }
            }
        }
        foreach (['date', 'description', 'amount'] as $required) {
            if (! array_key_exists($required, $columns)) {
                fclose($stream);
                throw ValidationException::withMessages(['statement_file' => 'CSV must contain date, description and amount columns (supported common header aliases are accepted).']);
            }
        }

        $rows = [];
        $line = 1;
        while (($values = fgetcsv($stream, 0, $delimiter)) !== false) {
            $line++;
            if ($values === [null] || $values === []) continue;
            $date = $this->parseDate((string) ($values[$columns['date']] ?? ''));
            $description = trim((string) ($values[$columns['description']] ?? ''));
            $amount = $this->parseAmount((string) ($values[$columns['amount']] ?? ''));
            if ($date === null || $description === '' || $amount === null) {
                fclose($stream);
                throw ValidationException::withMessages(['statement_file' => 'Invalid date, description or amount at CSV row '.$line.'.']);
            }
            $rows[] = [
                'date' => $date,
                'description' => mb_substr($description, 0, 255),
                'amount' => $amount,
                'reference' => isset($columns['reference']) ? mb_substr(trim((string) ($values[$columns['reference']] ?? '')), 0, 120) : null,
            ];
        }
        fclose($stream);

        return $rows;
    }

    private function parseOfx(string $contents): array
    {
        preg_match_all('/<STMTTRN>(.*?)(?=<STMTTRN>|<\/BANKTRANLIST>|$)/is', $contents, $transactions);
        $rows = [];
        foreach ($transactions[1] ?? [] as $index => $transaction) {
            $fields = [];
            preg_match_all('/<(TRNTYPE|DTPOSTED|TRNAMT|FITID|NAME|MEMO)>\s*([^<\r\n]*)/i', $transaction, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) $fields[strtoupper($match[1])] = trim($match[2]);
            $date = $this->parseDate($fields['DTPOSTED'] ?? '');
            $amount = $this->parseAmount($fields['TRNAMT'] ?? '');
            $description = trim(($fields['NAME'] ?? '').' '.($fields['MEMO'] ?? ''));
            if ($date === null || $amount === null || $description === '') {
                throw ValidationException::withMessages(['statement_file' => 'Invalid OFX transaction at entry '.($index + 1).'.']);
            }
            $rows[] = [
                'date' => $date,
                'description' => mb_substr($description, 0, 255),
                'amount' => $amount,
                'reference' => isset($fields['FITID']) ? mb_substr($fields['FITID'], 0, 120) : null,
            ];
        }

        return $rows;
    }

    private function parseDate(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})(\d{2})(\d{2})/', $value, $m)) return $m[1].'-'.$m[2].'-'.$m[3];
        foreach (['!Y-m-d', '!d.m.Y', '!d/m/Y', '!d-m-Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $date->format('Y-m-d');
            }
        }
        return null;
    }

    private function parseAmount(string $value): ?string
    {
        $value = trim(str_replace(["\xc2\xa0", ' '], '', $value));
        if ($value === '') return null;
        $negative = str_starts_with($value, '(') && str_ends_with($value, ')');
        $value = trim($value, '()');
        if (str_contains($value, ',') && str_contains($value, '.')) {
            if (strrpos($value, ',') > strrpos($value, '.')) $value = str_replace('.', '', str_replace(',', '.', $value));
            else $value = str_replace(',', '', $value);
        } elseif (str_contains($value, ',')) {
            $value = str_replace(',', '.', $value);
        }
        if (! preg_match('/^-?\d+(?:\.\d{1,9})?$/', $value)) return null;
        if ($negative) $value = str_starts_with($value, '-') ? substr($value, 1) : '-'.$value;
        if (DecimalAmount::compare(ltrim($value, '-'), '0') === 0) return null;
        return $value;
    }

    private function normalizeAmount(string $amount): string
    {
        $negative = str_starts_with($amount, '-');
        $normalized = DecimalAmount::normalize($negative ? substr($amount, 1) : $amount);
        return $negative ? '-'.$normalized : $normalized;
    }
}
