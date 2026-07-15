<?php

namespace App\Services\Master;

use App\Models\DocumentTemplate;
use App\Models\DocumentType;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\User;
use App\Services\Foundation\AttachmentLifecycleService;
use DOMDocument;
use DOMElement;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

class DocumentTemplateService
{
    public function __construct(
        private readonly AuditTrailService $auditTrailService,
        private readonly AttachmentLifecycleService $attachmentLifecycleService
    ) {}

    /**
     * @return Builder<DocumentTemplate>
     */
    public function query(array $filters = []): Builder
    {
        $term = trim((string) ($filters['search'] ?? $filters['term'] ?? ''));

        return DocumentTemplate::query()
            ->with(['documentType:id,code,name,source_module,default_template', 'uploadedBy:id,name'])
            ->when(filled($filters['document_type_id'] ?? null), fn (Builder $query) => $query->where('document_type_id', $filters['document_type_id']))
            ->when(filled($filters['category'] ?? null), fn (Builder $query) => $query->where('category', $filters['category']))
            ->when(($filters['active'] ?? null) === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when(($filters['active'] ?? null) === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->when($term !== '', function (Builder $query) use ($term): void {
                $query->where(function (Builder $nested) use ($term): void {
                    $nested
                        ->where('name', 'like', "%{$term}%")
                        ->orWhere('template_key', 'like', "%{$term}%")
                        ->orWhere('category', 'like', "%{$term}%")
                        ->orWhere('original_filename', 'like', "%{$term}%")
                        ->orWhereHas('documentType', fn (Builder $type) => $type->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%"));
                });
            })
            ->orderByDesc('is_active')
            ->orderBy('document_type_id')
            ->orderBy('template_key')
            ->orderByDesc('version')
            ->orderByDesc('id');
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function defaultTypes(): array
    {
        return [
            ['code' => 'procurement-letter.regular', 'name' => 'Surat Pesanan Reguler', 'source_module' => 'procurement', 'category' => 'procurement'],
            ['code' => 'procurement-letter.oot', 'name' => 'Surat Pesanan OOT', 'source_module' => 'procurement', 'category' => 'procurement'],
            ['code' => 'procurement-letter.prekursor', 'name' => 'Surat Pesanan Prekursor', 'source_module' => 'procurement', 'category' => 'procurement'],
            ['code' => 'procurement-letter.alkes-bmhp', 'name' => 'Surat Pesanan Alkes & BMHP', 'source_module' => 'procurement', 'category' => 'procurement'],
            ['code' => 'supplier-return.letter', 'name' => 'Surat Retur', 'source_module' => 'returns', 'category' => 'returns'],
        ];
    }

    public function ensureDefaultTypes(): void
    {
        foreach ($this->defaultTypes() as $type) {
            DocumentType::query()->updateOrCreate([
                'code' => $type['code'],
            ], [
                'name' => $type['name'],
                'source_module' => $type['source_module'],
                'print_type' => $type['code'],
                'description' => 'Managed Excel template. Transaction remains the single source of truth.',
                'is_active' => true,
                'meta' => [
                    'category' => $type['category'],
                    'managed_by' => 'document_template_management',
                    'source_template_format' => 'microsoft_excel',
                ],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function upload(array $data, UploadedFile $file, User $actor): DocumentTemplate
    {
        $this->authorizePermission($actor, 'documents.create');
        $this->validateSpreadsheetFile($file);
        $this->ensureDefaultTypes();

        $pendingFiles = [];
        try {
            $result = DB::transaction(function () use ($data, $file, $actor, &$pendingFiles): DocumentTemplate {
                $documentType = DocumentType::query()->lockForUpdate()->findOrFail((int) $data['document_type_id']);
                $templateKey = $this->templateKey($data['template_key'] ?? $documentType->code);
                $version = ((int) DocumentTemplate::query()
                    ->where('document_type_id', $documentType->id)
                    ->where('template_key', $templateKey)
                    ->max('version')) + 1;
                $pending = $this->storeFile($file, $documentType, $templateKey, $version);
                $pendingFiles[] = $pending;
                $path = $pending['temporary_path'];
                $isActive = (bool) ($data['is_active'] ?? true);
                $isDefault = (bool) ($data['is_default'] ?? $isActive);

                if ($isActive) {
                    $this->deactivateSiblings($documentType, $templateKey);
                }

                if ($isDefault) {
                    DocumentTemplate::query()
                        ->where('document_type_id', $documentType->id)
                        ->update(['is_default' => false]);
                }

                $template = DocumentTemplate::query()->create([
                    'document_type_id' => $documentType->id,
                    'key' => $templateKey.'-v'.$version,
                    'name' => $data['name'] ?? $documentType->name.' v'.$version,
                    'template_key' => $templateKey,
                    'paper_size' => $data['paper_size'] ?? null,
                    'category' => $data['category'] ?? (($documentType->meta ?? [])['category'] ?? null),
                    'version' => $version,
                    'is_default' => $isDefault,
                    'is_active' => $isActive,
                    'storage_disk' => 'local',
                    'storage_path' => $path,
                    'original_filename' => $file->getClientOriginalName(),
                    'mime_type' => $file->getClientMimeType(),
                    'file_size' => $file->getSize(),
                    'uploaded_by' => $actor->id,
                    'uploaded_at' => now(),
                    'notes' => $data['notes'] ?? null,
                    'meta' => [
                        'mapping' => $data['mapping'] ?? [],
                        'source_template' => 'uploaded_excel',
                        'preview' => $this->workbookPreview($path),
                    ],
                ]);
                $pendingFiles[0] = $this->attachmentLifecycleService->bind($pendingFiles[0], $template, 'storage_path');

                if ($isDefault) {
                    $documentType->forceFill(['default_template' => $templateKey])->save();
                }

                $this->auditTrailService->record(
                    'document-template.uploaded',
                    'uploaded',
                    $actor->id,
                    'documents',
                    $template,
                    null,
                    [
                        'document_type' => $documentType->code,
                        'template_key' => $templateKey,
                        'version' => $version,
                        'is_active' => $isActive,
                    ],
                    'Template dokumen Excel diupload sebagai versi baru.'
                );

                return $template->load(['documentType', 'uploadedBy']);
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);

        return $result->refresh()->load(['documentType', 'uploadedBy']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(DocumentTemplate $template, array $data, User $actor): DocumentTemplate
    {
        $this->authorizePermission($actor, 'documents.edit');

        return DB::transaction(function () use ($template, $data, $actor): DocumentTemplate {
            $template = DocumentTemplate::query()->lockForUpdate()->findOrFail($template->id);
            $before = $template->only(['name', 'category', 'paper_size', 'is_active', 'is_default', 'notes', 'meta']);
            $meta = $template->meta ?? [];

            if (array_key_exists('mapping', $data)) {
                $meta['mapping'] = $data['mapping'];
            }

            $isActive = (bool) ($data['is_active'] ?? $template->is_active);
            $isDefault = (bool) ($data['is_default'] ?? $template->is_default);

            if ($isActive) {
                $this->deactivateSiblings($template->documentType, (string) $template->template_key, $template->id);
            }

            if ($isDefault) {
                DocumentTemplate::query()
                    ->where('document_type_id', $template->document_type_id)
                    ->whereKeyNot($template->id)
                    ->update(['is_default' => false]);
                $template->documentType?->forceFill(['default_template' => $template->template_key])->save();
            }

            $template->fill([
                'name' => $data['name'] ?? $template->name,
                'paper_size' => $data['paper_size'] ?? $template->paper_size,
                'category' => $data['category'] ?? $template->category,
                'is_active' => $isActive,
                'is_default' => $isDefault,
                'notes' => $data['notes'] ?? $template->notes,
                'meta' => $meta,
            ])->save();

            $this->auditTrailService->record(
                'document-template.updated',
                'updated',
                $actor->id,
                'documents',
                $template,
                $before,
                $template->only(['name', 'category', 'paper_size', 'is_active', 'is_default', 'notes', 'meta']),
                'Metadata template dokumen diperbarui.'
            );

            return $template->refresh()->load(['documentType', 'uploadedBy']);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(DocumentTemplate $template): array
    {
        $template->loadMissing(['documentType', 'uploadedBy']);

        return [
            'id' => $template->id,
            'document_type_id' => $template->document_type_id,
            'document_type_name' => $template->documentType?->name ?? '-',
            'document_type_code' => $template->documentType?->code ?? '-',
            'name' => $template->name,
            'template_key' => $template->template_key,
            'category' => $template->category,
            'paper_size' => $template->paper_size,
            'version' => $template->version,
            'version_label' => 'v'.$template->version,
            'is_default' => (bool) $template->is_default,
            'is_active' => (bool) $template->is_active,
            'status_label' => $template->is_active ? 'Aktif' : 'Tidak Aktif',
            'default_label' => $template->is_default ? 'Default' : '-',
            'original_filename' => $template->original_filename,
            'file_size_label' => $this->fileSizeLabel((int) ($template->file_size ?? 0)),
            'uploaded_by_name' => $template->uploadedBy?->name ?? 'System',
            'uploaded_at_label' => $template->uploaded_at ? datetime_id($template->uploaded_at) : '-',
            'storage_exists' => $template->storageExists(),
            'notes' => $template->notes,
            'mapping' => $template->meta['mapping'] ?? [],
            'preview' => $template->meta['preview'] ?? [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function preview(DocumentTemplate $template): array
    {
        $payload = $this->payload($template);
        $payload['history'] = DocumentTemplate::query()
            ->with('uploadedBy:id,name')
            ->where('document_type_id', $template->document_type_id)
            ->where('template_key', $template->template_key)
            ->orderByDesc('version')
            ->get()
            ->map(fn (DocumentTemplate $row): array => [
                'id' => $row->id,
                'version_label' => 'v'.$row->version,
                'status_label' => $row->is_active ? 'Aktif' : 'Tidak Aktif',
                'default_label' => $row->is_default ? 'Default' : '-',
                'uploaded_by_name' => $row->uploadedBy?->name ?? 'System',
                'uploaded_at_label' => $row->uploaded_at ? datetime_id($row->uploaded_at) : '-',
                'original_filename' => $row->original_filename,
            ])
            ->values()
            ->all();

        return $payload;
    }

    public function activeTemplateFor(DocumentType|string $documentType, ?string $templateKey = null): ?DocumentTemplate
    {
        $type = $documentType instanceof DocumentType
            ? $documentType
            : DocumentType::query()->where('code', $documentType)->first();

        if (! $type instanceof DocumentType) {
            return null;
        }

        $templateKey ??= $type->default_template;

        return DocumentTemplate::query()
            ->where('document_type_id', $type->id)
            ->when(filled($templateKey), fn (Builder $query) => $query->where('template_key', $templateKey))
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderByDesc('version')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public function activeTemplateForPrintDocument(array $document): ?DocumentTemplate
    {
        $documentType = $document['template_document_type'] ?? $this->managedDocumentTypeCode($document);
        if (! is_string($documentType) || $documentType === '') {
            return null;
        }

        $templateKey = $document['template_document_key'] ?? null;

        return $this->activeTemplateFor($documentType, is_string($templateKey) && $templateKey !== '' ? $templateKey : null);
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array{template: DocumentTemplate, contents: string, filename: string, mime_type: string, filled: bool}
     */
    public function excelFromPrintDocument(array $document): array
    {
        $template = $this->activeTemplateForPrintDocument($document);

        if (! $template instanceof DocumentTemplate) {
            throw ValidationException::withMessages([
                'template' => 'Template Excel aktif belum tersedia untuk jenis dokumen ini.',
            ]);
        }

        if (! $template->storageExists()) {
            throw ValidationException::withMessages([
                'template' => 'File template Excel aktif tidak tersedia di storage.',
            ]);
        }

        $disk = $template->storage_disk ?: 'local';
        $path = Storage::disk($disk)->path((string) $template->storage_path);
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw ValidationException::withMessages([
                'template' => 'File template Excel aktif tidak dapat dibaca.',
            ]);
        }

        $extension = strtolower(pathinfo((string) $template->original_filename, PATHINFO_EXTENSION) ?: 'xlsx');
        $bindings = $this->cellBindings($document, $template->meta['mapping'] ?? []);
        $filled = false;

        if ($extension === 'xlsx' && $bindings !== [] && class_exists(ZipArchive::class)) {
            $filledContents = $this->fillWorkbookCells($path, $bindings);
            if ($filledContents !== null) {
                $contents = $filledContents;
                $filled = true;
            }
        }

        $number = Str::of((string) ($document['number'] ?? $template->template_key ?? 'document'))
            ->replaceMatches('/[^A-Za-z0-9\-_]+/', '-')
            ->trim('-')
            ->lower()
            ->toString() ?: 'document';

        return [
            'template' => $template,
            'contents' => $contents,
            'filename' => $number.'-'.$template->template_key.'-v'.$template->version.'.'.$extension,
            'mime_type' => $template->mime_type ?: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'filled' => $filled,
        ];
    }

    private function templateKey(mixed $value): string
    {
        return Str::of((string) $value)->trim()->lower()->replaceMatches('/[^a-z0-9\-_\.]+/', '-')->trim('-')->toString() ?: 'document-template';
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function managedDocumentTypeCode(array $document): ?string
    {
        $auditable = $document['auditable'] ?? null;

        if ($auditable instanceof PurchaseOrder) {
            return $this->purchaseTemplateTypeCode($auditable);
        }

        if ($auditable instanceof ReturnOrder) {
            $type = (string) ($document['type'] ?? '');

            if (in_array($type, ['returns.customer-return-note', 'returns.exchange-settlement-note'], true)) {
                return $type;
            }

            return 'supplier-return.letter';
        }

        return match ((string) ($document['type'] ?? '')) {
            'purchases.order', 'purchases.receipt' => 'procurement-letter.regular',
            'returns.receipt' => 'supplier-return.letter',
            'returns.customer-return-note' => 'returns.customer-return-note',
            'returns.exchange-settlement-note' => 'returns.exchange-settlement-note',
            default => null,
        };
    }

    private function purchaseTemplateTypeCode(PurchaseOrder $purchase): string
    {
        $purchase->loadMissing('procurementLetter');
        $category = Str::of((string) ($purchase->procurementLetter?->letter_category ?? 'regular'))
            ->lower()
            ->replace('_', '-')
            ->toString();

        return match (true) {
            str_contains($category, 'oot') => 'procurement-letter.oot',
            str_contains($category, 'prekursor') || str_contains($category, 'precursor') => 'procurement-letter.prekursor',
            str_contains($category, 'alkes') || str_contains($category, 'bmhp') => 'procurement-letter.alkes-bmhp',
            default => 'procurement-letter.regular',
        };
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $mapping
     * @return array<string, mixed>
     */
    private function cellBindings(array $document, array $mapping): array
    {
        $bindings = [];

        foreach ($mapping as $key => $target) {
            if (in_array($key, ['items_start_row', 'item_start_row', 'items', 'item_columns'], true)) {
                continue;
            }

            if (is_string($target) && $this->isCellAddress($target)) {
                $bindings[strtoupper($target)] = $this->documentValue($document, (string) $key);

                continue;
            }

            if (is_array($target) && isset($target['cell']) && is_string($target['cell']) && $this->isCellAddress($target['cell'])) {
                $bindings[strtoupper($target['cell'])] = array_key_exists('value', $target)
                    ? $target['value']
                    : $this->documentValue($document, (string) $key);
            }
        }

        $startRow = (int) ($mapping['items_start_row'] ?? $mapping['item_start_row'] ?? 0);
        $itemColumns = $mapping['item_columns'] ?? Arr::get($mapping, 'items.columns', []);
        if ($startRow > 0 && is_array($itemColumns)) {
            foreach (($document['items'] ?? []) as $offset => $item) {
                if (! is_array($item)) {
                    continue;
                }

                foreach ($itemColumns as $field => $column) {
                    if (! is_string($column) || $column === '') {
                        continue;
                    }

                    $cell = $this->isCellAddress($column)
                        ? strtoupper($column)
                        : strtoupper($column).($startRow + (int) $offset);
                    $bindings[$cell] = $item[$field] ?? null;
                }
            }
        }

        return $bindings;
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function documentValue(array $document, string $key): mixed
    {
        $normalized = $this->normalizeMappingKey($key);

        $aliases = [
            'document_number' => 'number',
            'invoice_number' => 'number',
            'nomor' => 'number',
            'no' => 'number',
            'judul' => 'title',
        ];

        $lookupKey = $aliases[$normalized] ?? $key;
        $direct = Arr::get($document, $lookupKey);
        if ($direct !== null) {
            return $direct;
        }

        $meta = collect($document['meta'] ?? [])
            ->filter(fn (mixed $row): bool => is_array($row))
            ->mapWithKeys(fn (array $row): array => [$this->normalizeMappingKey((string) ($row['label'] ?? '')) => $row['value'] ?? null]);
        if ($meta->has($normalized)) {
            return $meta->get($normalized);
        }

        $totals = collect($document['totals'] ?? [])
            ->filter(fn (mixed $row): bool => is_array($row))
            ->mapWithKeys(fn (array $row): array => [$this->normalizeMappingKey((string) ($row['label'] ?? '')) => $row['value'] ?? null]);
        if ($totals->has($normalized)) {
            return $totals->get($normalized);
        }

        return match ($normalized) {
            'number' => $document['number'] ?? null,
            'title' => $document['title'] ?? null,
            'type_label' => $document['type_label'] ?? null,
            'paper_size' => $document['paper_size'] ?? null,
            default => null,
        };
    }

    private function normalizeMappingKey(string $value): string
    {
        return Str::of($value)
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', '_')
            ->trim('_')
            ->toString();
    }

    private function isCellAddress(string $value): bool
    {
        return preg_match('/^[A-Z]{1,3}[1-9][0-9]*$/i', trim($value)) === 1;
    }

    /**
     * @param  array<string, mixed>  $bindings
     */
    private function fillWorkbookCells(string $sourcePath, array $bindings): ?string
    {
        $temp = tempnam(sys_get_temp_dir(), 'dms-xlsx-');
        if ($temp === false || ! copy($sourcePath, $temp)) {
            return null;
        }

        $zip = new ZipArchive;
        if ($zip->open($temp) !== true) {
            @unlink($temp);

            return null;
        }

        $sheetPath = 'xl/worksheets/sheet1.xml';
        $sheet = $zip->getFromName($sheetPath);
        if ($sheet === false) {
            $zip->close();
            @unlink($temp);

            return null;
        }

        $updated = $this->updateWorksheetCells($sheet, $bindings);
        if ($updated === null) {
            $zip->close();
            @unlink($temp);

            return null;
        }

        $zip->addFromString($sheetPath, $updated);
        $zip->close();

        $contents = file_get_contents($temp);
        @unlink($temp);

        return $contents === false ? null : $contents;
    }

    /**
     * @param  array<string, mixed>  $bindings
     */
    private function updateWorksheetCells(string $xml, array $bindings): ?string
    {
        $dom = new DOMDocument;
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = false;

        if (! @$dom->loadXML($xml)) {
            return null;
        }

        $namespace = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('x', $namespace);

        $sheetData = $xpath->query('//x:sheetData')->item(0);
        if (! $sheetData instanceof DOMElement) {
            return null;
        }

        foreach ($bindings as $cell => $value) {
            if (! preg_match('/^([A-Z]+)([1-9][0-9]*)$/', strtoupper($cell), $match)) {
                continue;
            }

            $row = $this->ensureWorksheetRow($dom, $xpath, $sheetData, (int) $match[2], $namespace);
            $cellNode = $this->ensureWorksheetCell($dom, $xpath, $row, strtoupper($cell), $namespace);
            $this->setWorksheetCellValue($dom, $cellNode, $value, $namespace);
        }

        return $dom->saveXML();
    }

    private function ensureWorksheetRow(DOMDocument $dom, \DOMXPath $xpath, DOMElement $sheetData, int $rowIndex, string $namespace): DOMElement
    {
        $row = $xpath->query('./x:row[@r="'.$rowIndex.'"]', $sheetData)->item(0);
        if ($row instanceof DOMElement) {
            return $row;
        }

        $row = $dom->createElementNS($namespace, 'row');
        $row->setAttribute('r', (string) $rowIndex);
        $sheetData->appendChild($row);

        return $row;
    }

    private function ensureWorksheetCell(DOMDocument $dom, \DOMXPath $xpath, DOMElement $row, string $cell, string $namespace): DOMElement
    {
        $cellNode = $xpath->query('./x:c[@r="'.$cell.'"]', $row)->item(0);
        if ($cellNode instanceof DOMElement) {
            return $cellNode;
        }

        $cellNode = $dom->createElementNS($namespace, 'c');
        $cellNode->setAttribute('r', $cell);
        $row->appendChild($cellNode);

        return $cellNode;
    }

    private function setWorksheetCellValue(DOMDocument $dom, DOMElement $cell, mixed $value, string $namespace): void
    {
        while ($cell->firstChild) {
            $cell->removeChild($cell->firstChild);
        }

        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            $cell->removeAttribute('t');
            $cell->appendChild($dom->createElementNS($namespace, 'v', (string) $value));

            return;
        }

        $cell->setAttribute('t', 'inlineStr');
        $inlineString = $dom->createElementNS($namespace, 'is');
        $text = $dom->createElementNS($namespace, 't');
        $text->appendChild($dom->createTextNode((string) ($value ?? '')));
        $inlineString->appendChild($text);
        $cell->appendChild($inlineString);
    }

    private function storeFile(UploadedFile $file, DocumentType $documentType, string $templateKey, int $version): array
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: 'xlsx');
        $type = Str::of($documentType->code)->replaceMatches('/[^A-Za-z0-9\-_]+/', '-')->lower()->toString();

        $directory = 'document-templates/'.$type.'/'.$templateKey;
        $filename = 'v'.$version.'.'.$extension;

        return $this->attachmentLifecycleService->stage(
            $file,
            $directory,
            'local',
            'file',
            $filename
        );
    }

    private function validateSpreadsheetFile(UploadedFile $file): void
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $mimeType = strtolower((string) $file->getMimeType());
        $allowedMimeTypes = [
            'application/octet-stream',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
        ];

        if (! in_array($extension, ['xls', 'xlsx'], true)
            || ! in_array($mimeType, $allowedMimeTypes, true)
            || $file->getSize() > 10 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'file' => 'File template harus berupa spreadsheet XLS/XLSX yang valid dengan ukuran maksimal 10 MB.',
            ]);
        }
    }

    private function authorizePermission(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengelola template dokumen.');
        }
    }

    private function deactivateSiblings(DocumentType $documentType, string $templateKey, ?int $exceptId = null): void
    {
        DocumentTemplate::query()
            ->where('document_type_id', $documentType->id)
            ->where('template_key', $templateKey)
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->update(['is_active' => false]);
    }

    /**
     * @return array<string, mixed>
     */
    private function workbookPreview(string $path): array
    {
        $absolutePath = Storage::disk('local')->path($path);
        $extension = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));

        if ($extension !== 'xlsx' || ! class_exists(ZipArchive::class)) {
            return [
                'type' => $extension ?: 'unknown',
                'sheets' => [],
                'message' => 'Preview metadata tersedia. Rendering workbook penuh membutuhkan aplikasi spreadsheet.',
            ];
        }

        $signature = is_file($absolutePath) ? file_get_contents($absolutePath, false, null, 0, 2) : false;
        if ($signature !== 'PK') {
            return [
                'type' => 'xlsx',
                'sheets' => [],
                'message' => 'File tersimpan sebagai Excel. Preview sheet hanya tersedia untuk workbook XLSX valid.',
            ];
        }

        $zip = new ZipArchive;
        if ($zip->open($absolutePath) !== true) {
            return ['type' => 'xlsx', 'sheets' => [], 'message' => 'Workbook tidak dapat dibaca untuk preview.'];
        }

        $workbook = $zip->getFromName('xl/workbook.xml');
        $zip->close();

        if ($workbook === false) {
            return ['type' => 'xlsx', 'sheets' => [], 'message' => 'Workbook metadata tidak ditemukan.'];
        }

        $xml = @simplexml_load_string($workbook);
        if ($xml === false) {
            return ['type' => 'xlsx', 'sheets' => [], 'message' => 'Workbook metadata tidak valid.'];
        }

        $sheets = [];
        foreach ($xml->sheets->sheet ?? [] as $sheet) {
            $sheets[] = (string) ($sheet['name'] ?? 'Sheet');
        }

        return [
            'type' => 'xlsx',
            'sheets' => $sheets,
            'sheet_count' => count($sheets),
            'message' => 'Preview membaca metadata workbook dari file Excel asli.',
        ];
    }

    private function fileSizeLabel(int $bytes): string
    {
        if ($bytes <= 0) {
            return '-';
        }

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2).' MB';
        }

        return number_format($bytes / 1024, 2).' KB';
    }
}
