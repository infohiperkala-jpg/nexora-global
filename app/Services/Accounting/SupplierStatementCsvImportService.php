<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Supplier;
use App\Models\SupplierStatement;
use App\Models\SupplierStatementImport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class SupplierStatementCsvImportService
{
    private const REQUIRED_HEADERS = ['transaction_date','entry_type','external_reference','description','signed_amount'];
    private const MAX_ROWS = 10000;
    private const MAX_BYTES = 10485760;

    public function import(UploadedFile $file, array $statementData, int $actorId): SupplierStatement
    {
        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'حداکثر حجم فایل CSV ده مگابایت است.']);
        }

        $supplier = Supplier::query()->findOrFail($statementData['supplier_id']);
        $hash = hash_file('sha256', $file->getRealPath());
        if (SupplierStatementImport::query()->where('supplier_id', $supplier->id)->where('sha256', $hash)->exists()) {
            throw ValidationException::withMessages(['file' => 'این فایل قبلاً برای همین تأمین‌کننده وارد شده است.']);
        }

        $rows = $this->parse($file);
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'فایل CSV هیچ ردیف تراکنشی ندارد.']);
        }

        $path = 'supplier-statements/'.$supplier->id.'/'.Str::uuid().'.csv';
        if (! Storage::disk('local')->putFileAs('supplier-statements/'.$supplier->id, $file, basename($path))) {
            throw ValidationException::withMessages(['file' => 'ذخیره امن فایل صورت‌حساب ناموفق بود.']);
        }

        try {
            return DB::transaction(function () use ($statementData, $actorId, $supplier, $hash, $file, $rows, $path): SupplierStatement {
                if (SupplierStatementImport::query()->where('supplier_id', $supplier->id)->where('sha256', $hash)->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages(['file' => 'این فایل قبلاً وارد شده است.']);
                }

                $statement = app(SupplierStatementReconciliationService::class)->createDraft($statementData, $actorId);
                foreach ($rows as $row) {
                    app(SupplierStatementReconciliationService::class)->addLine($statement, $row);
                }

                SupplierStatementImport::query()->create([
                    'supplier_id' => $supplier->id,
                    'supplier_statement_id' => $statement->id,
                    'sha256' => $hash,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime_type' => $file->getMimeType(),
                    'file_size' => $file->getSize(),
                    'storage_path' => $path,
                    'imported_rows' => count($rows),
                    'imported_by' => $actorId,
                ]);

                return $statement->fresh(['supplier','lines','import']);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    private function parse(UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'rb');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'خواندن فایل CSV ممکن نیست.']);
        }

        try {
            $headers = fgetcsv($handle, null, ',', '"', '');
            if (! is_array($headers)) {
                throw ValidationException::withMessages(['file' => 'سرستون‌های CSV معتبر نیستند.']);
            }
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
            $headers = array_map(static fn ($value): string => trim((string) $value), $headers);
            if (count($headers) !== count(self::REQUIRED_HEADERS) || array_diff(self::REQUIRED_HEADERS, $headers) !== []) {
                throw ValidationException::withMessages([
                    'file' => 'ستون‌های لازم: transaction_date, entry_type, external_reference, description, signed_amount',
                ]);
            }

            $positions = array_flip($headers);
            $rows = [];
            $lineNumber = 1;
            while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $lineNumber++;
                if ($values === [null] || $values === []) {
                    continue;
                }
                if (count($rows) >= self::MAX_ROWS) {
                    throw ValidationException::withMessages(['file' => 'حداکثر ۱۰٬۰۰۰ ردیف در هر فایل مجاز است.']);
                }
                if (count($values) !== count($headers)) {
                    throw ValidationException::withMessages(['file' => "تعداد ستون‌های ردیف {$lineNumber} با سرستون‌ها برابر نیست."]);
                }

                $row = [];
                foreach (self::REQUIRED_HEADERS as $header) {
                    $row[$header] = trim((string) $values[$positions[$header]]);
                }
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $row['transaction_date']);
                $dateValid = $date !== false && $date->format('Y-m-d') === $row['transaction_date'];
                $amountValid = preg_match('/^[+-]?\d+(?:\.\d{1,9})?$/D', $row['signed_amount']) === 1;
                $magnitude = ltrim($row['signed_amount'], '+-');
                $amountIsZero = preg_match('/^0(?:\.0{1,9})?$/D', $magnitude) === 1;
                $signValid = $row['entry_type'] === 'invoice'
                    ? ! str_starts_with($row['signed_amount'], '-') && ! $amountIsZero
                    : str_starts_with($row['signed_amount'], '-') && ! $amountIsZero;
                if (! in_array($row['entry_type'], ['invoice','payment'], true)
                    || ! $dateValid || ! $amountValid || ! $signValid
                    || $row['external_reference'] === '') {
                    throw ValidationException::withMessages(['file' => "مقادیر ردیف {$lineNumber} معتبر نیستند؛ تاریخ باید YYYY-MM-DD و فاکتور مثبت و پرداخت منفی باشد."]);
                }
                $rows[] = [
                    'transaction_date' => $row['transaction_date'],
                    'entry_type' => $row['entry_type'],
                    'external_reference' => $row['external_reference'],
                    'description' => $row['description'] !== '' ? $row['description'] : null,
                    'signed_amount' => $row['signed_amount'],
                ];
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }
}
