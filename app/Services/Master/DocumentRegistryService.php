<?php

namespace App\Services\Master;

use App\Enums\DocumentRegistryStatus;
use App\Models\DocumentPrintHistory;
use App\Models\DocumentRegistry;
use App\Models\DocumentTemplate;
use App\Models\DocumentType;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\User;
use App\Services\Foundation\AttachmentLifecycleService;
use App\Services\Foundation\DocumentNumberService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class DocumentRegistryService
{
    private bool $numberingDefaultsEnsured = false;

    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly AuditTrailService $auditTrailService,
        private readonly AttachmentLifecycleService $attachmentLifecycleService
    ) {}

    /**
     * @return Builder<DocumentRegistry>
     */
    public function query(array $filters = []): Builder
    {
        $term = trim((string) ($filters['search'] ?? $filters['term'] ?? ''));

        return DocumentRegistry::query()
            ->with(['documentType:id,code,name', 'branch:id,code,name', 'generatedBy:id,name'])
            ->when($term !== '', function (Builder $query) use ($term): void {
                $query->where(function (Builder $nested) use ($term): void {
                    $nested
                        ->where('document_number', 'like', "%{$term}%")
                        ->orWhere('source_number', 'like', "%{$term}%")
                        ->orWhere('document_type', 'like', "%{$term}%")
                        ->orWhere('source_module', 'like', "%{$term}%")
                        ->orWhere('source_key', 'like', "%{$term}%");
                });
            })
            ->when(filled($filters['document_type'] ?? null), fn (Builder $query) => $query->where('document_type', $filters['document_type']))
            ->when(filled($filters['source_module'] ?? null), fn (Builder $query) => $query->where('source_module', $filters['source_module']))
            ->when(filled($filters['status'] ?? null), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(filled($filters['branch_id'] ?? null), fn (Builder $query) => $query->where('branch_id', $filters['branch_id']))
            ->when(filled($filters['from'] ?? null), fn (Builder $query) => $query->whereDate('generated_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn (Builder $query) => $query->whereDate('generated_at', '<=', $filters['to']))
            ->latest('generated_at')
            ->latest('id');
    }

    /**
     * @return Builder<DocumentPrintHistory>
     */
    public function printHistoryQuery(array $filters = []): Builder
    {
        return DocumentPrintHistory::query()
            ->with(['documentRegistry:id,document_number,document_type,source_module,version', 'printedBy:id,name'])
            ->when(filled($filters['document_registry_id'] ?? null), fn (Builder $query) => $query->where('document_registry_id', $filters['document_registry_id']))
            ->when(filled($filters['status'] ?? null), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(filled($filters['printer'] ?? null), fn (Builder $query) => $query->where('printer', $filters['printer']))
            ->when(filled($filters['from'] ?? null), fn (Builder $query) => $query->whereDate('printed_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn (Builder $query) => $query->whereDate('printed_at', '<=', $filters['to']))
            ->latest('printed_at')
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public function ensureFromPrintDocument(array $document, User $actor, array $options = []): DocumentRegistry
    {
        $this->ensureNumberingDefaults();

        return DB::transaction(function () use ($document, $actor, $options): DocumentRegistry {
            $documentType = $this->documentTypeFor($document);
            $source = $document['auditable'] ?? null;
            $actor->authorizeBranch($this->branchId($source instanceof Model ? $source : null));
            $sourceKey = $this->sourceKey($document, $source instanceof Model ? $source : null);
            $contentHash = $this->contentHash($document);
            $current = DocumentRegistry::query()
                ->where('document_type', (string) ($document['type'] ?? $documentType->code))
                ->where('source_key', $sourceKey)
                ->latest('version')
                ->lockForUpdate()
                ->first();

            if ($current instanceof DocumentRegistry && hash_equals($current->content_hash, $contentHash)) {
                $this->syncTemplate($documentType, $document);

                return $current->loadMissing(['documentType', 'branch', 'generatedBy']);
            }

            $version = $current instanceof DocumentRegistry ? ((int) $current->version + 1) : 1;

            if ($current instanceof DocumentRegistry && ! in_array($current->status, [DocumentRegistryStatus::Archived, DocumentRegistryStatus::Voided], true)) {
                $current->forceFill(['status' => DocumentRegistryStatus::Archived])->save();
            }

            $registry = DocumentRegistry::query()->create([
                'document_type_id' => $documentType->id,
                'branch_id' => $this->branchId($source instanceof Model ? $source : null),
                'document_number' => (string) ($document['number'] ?? $this->sourceNumber($document, $source instanceof Model ? $source : null)),
                'document_type' => (string) ($document['type'] ?? $documentType->code),
                'source_module' => $this->sourceModule((string) ($document['type'] ?? $documentType->code)),
                'source_type' => $source instanceof Model ? $source::class : null,
                'source_id' => $source instanceof Model ? $source->getKey() : null,
                'source_key' => $sourceKey,
                'source_number' => $this->sourceNumber($document, $source instanceof Model ? $source : null),
                'version' => $version,
                'generated_by' => $actor?->id,
                'generated_at' => now(),
                'status' => DocumentRegistryStatus::Generated,
                'storage_disk' => 'local',
                'content_hash' => $contentHash,
                'metadata' => $this->metadata($document, $options),
            ]);

            $this->syncTemplate($documentType, $document);
            $this->audit($registry, 'document.generated', 'generated', $actor, null, [
                'document_number' => $registry->document_number,
                'document_type' => $registry->document_type,
                'version' => $registry->version,
                'source_key' => $registry->source_key,
            ], 'Dokumen '.$registry->document_number.' v'.$registry->version.' terdaftar pada Document Registry.');

            return $registry->load(['documentType', 'branch', 'generatedBy']);
        });
    }

    public function storePdf(DocumentRegistry $registry, string $pdfBinary, User $actor): DocumentRegistry
    {
        $actor->authorizeBranch($registry->branch_id);
        $registry = DocumentRegistry::query()->findOrFail($registry->id);
        $disk = $registry->storage_disk ?: 'local';

        if (filled($registry->storage_path) && Storage::disk($disk)->exists($registry->storage_path)) {
            if ($registry->status === DocumentRegistryStatus::Generated) {
                $registry->forceFill([
                    'status' => DocumentRegistryStatus::Published,
                    'published_at' => $registry->published_at ?? now(),
                ])->save();
            }

            return $registry->refresh();
        }

        $pendingFiles = [];
        try {
            $path = $this->storagePath($registry);
            $pendingFiles[] = $this->attachmentLifecycleService->stageContents($pdfBinary, $path, $disk, 'document');
            $result = DB::transaction(function () use ($registry, $disk, $path, &$pendingFiles): DocumentRegistry {
                $registry = DocumentRegistry::query()->lockForUpdate()->findOrFail($registry->id);
                if (filled($registry->storage_path) && Storage::disk($disk)->exists($registry->storage_path)) {
                    return $registry;
                }

                $before = [
                    'status' => $registry->status->value,
                    'storage_path' => $registry->storage_path,
                ];
                $registry->forceFill([
                    'storage_path' => $pendingFiles[0]['temporary_path'],
                    'status' => DocumentRegistryStatus::Published,
                    'published_at' => $registry->published_at ?? now(),
                ])->save();
                $pendingFiles[0] = $this->attachmentLifecycleService->bind($pendingFiles[0], $registry, 'storage_path');

                $this->audit($registry, 'document.published', 'published', null, $before, [
                    'status' => DocumentRegistryStatus::Published->value,
                    'storage_path' => $path,
                ], 'Dokumen '.$registry->document_number.' v'.$registry->version.' dipublikasikan ke storage.');

                return $registry->refresh();
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);

        return $result->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordPrintActivity(DocumentRegistry $registry, User $actor, array $data): DocumentPrintHistory
    {
        $actor->authorizeBranch($registry->branch_id);
        $status = (string) ($data['status'] ?? 'attempt');
        $copyCount = max(1, min(99, (int) ($data['copy_count'] ?? 1)));

        return DB::transaction(function () use ($registry, $actor, $data, $status, $copyCount): DocumentPrintHistory {
            $registry = DocumentRegistry::query()->lockForUpdate()->findOrFail($registry->id);
            $history = DocumentPrintHistory::query()->create([
                'document_registry_id' => $registry->id,
                'printed_by' => $actor?->id,
                'printed_at' => now(),
                'action' => (string) ($data['action'] ?? 'print'),
                'status' => $status,
                'printer' => $data['printer'] ?? null,
                'template' => $data['template'] ?? null,
                'copy_count' => $copyCount,
                'message' => $data['message'] ?? null,
                'error' => $data['error'] ?? null,
                'meta' => $data['meta'] ?? null,
            ]);

            if (in_array($status, ['success', 'sent'], true)) {
                $registry->forceFill([
                    'print_count' => (int) $registry->print_count + $copyCount,
                    'last_printed_at' => now(),
                ])->save();
            }

            $this->audit($registry, 'document.print_activity', $status, $actor, null, [
                'status' => $status,
                'printer' => $data['printer'] ?? null,
                'copy_count' => $copyCount,
                'print_count' => $registry->print_count,
            ], 'Aktivitas print dokumen '.$registry->document_number.' dicatat.');

            return $history->load(['documentRegistry', 'printedBy']);
        });
    }

    public function archive(DocumentRegistry $registry, User $actor, ?string $reason = null): DocumentRegistry
    {
        $actor->authorizeBranch($registry->branch_id);

        return DB::transaction(function () use ($registry, $actor, $reason): DocumentRegistry {
            $registry = DocumentRegistry::query()->lockForUpdate()->findOrFail($registry->id);
            $before = ['status' => $registry->status->value];
            $registry->forceFill(['status' => DocumentRegistryStatus::Archived])->save();

            $this->audit($registry, 'document.archived', 'archived', $actor, $before, [
                'status' => DocumentRegistryStatus::Archived->value,
                'reason' => $reason,
            ], $reason ?: 'Dokumen diarsipkan pada Document Registry.');

            return $registry->refresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboard(?string $branchId = null): array
    {
        $base = DocumentRegistry::query()
            ->when(filled($branchId), fn (Builder $query) => $query->where('branch_id', $branchId));

        $today = now()->toDateString();

        return [
            'cards' => [
                'total_documents' => (clone $base)->count(),
                'published_documents' => (clone $base)->where('status', DocumentRegistryStatus::Published->value)->count(),
                'archived_documents' => (clone $base)->where('status', DocumentRegistryStatus::Archived->value)->count(),
                'generated_today' => (clone $base)->whereDate('generated_at', $today)->count(),
                'total_print_count' => (int) (clone $base)->sum('print_count'),
                'missing_storage' => (clone $base)->whereNull('storage_path')->count(),
                'active_document_types' => DocumentType::query()->where('is_active', true)->count(),
            ],
            'by_status' => (clone $base)
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->orderBy('status')
                ->get()
                ->map(fn ($row): array => [
                    'status' => $row->status instanceof DocumentRegistryStatus ? $row->status->value : (string) $row->status,
                    'total' => (int) $row->total,
                ])
                ->values()
                ->all(),
            'by_type' => (clone $base)
                ->selectRaw('document_type, COUNT(*) as total')
                ->groupBy('document_type')
                ->orderByDesc('total')
                ->limit(8)
                ->get()
                ->map(fn ($row): array => ['document_type' => (string) $row->document_type, 'total' => (int) $row->total])
                ->values()
                ->all(),
            'recent_documents' => (clone $base)
                ->with(['generatedBy:id,name'])
                ->latest('generated_at')
                ->limit(8)
                ->get()
                ->map(fn (DocumentRegistry $registry): array => $this->payload($registry))
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(DocumentRegistry $registry): array
    {
        return [
            'id' => $registry->id,
            'document_number' => $registry->document_number,
            'document_type' => $registry->document_type,
            'document_type_name' => $registry->documentType?->name ?? str($registry->document_type)->replace(['.', '-'], ' ')->title()->toString(),
            'source_module' => $registry->source_module,
            'source_number' => $registry->source_number,
            'version' => $registry->version,
            'generated_by_name' => $registry->generatedBy?->name ?? 'System',
            'generated_at' => $registry->generated_at ? datetime_id($registry->generated_at) : '-',
            'published_at' => $registry->published_at ? datetime_id($registry->published_at) : '-',
            'print_count' => $registry->print_count,
            'status' => $registry->status->value,
            'status_label' => $registry->status->label(),
            'storage_path' => $registry->storage_path,
            'storage_exists' => $registry->storageExists(),
            'metadata' => $registry->metadata ?? [],
        ];
    }

    public function documentTypes(): Collection
    {
        $this->ensureNumberingDefaults();

        return DocumentType::query()->orderBy('name')->get(['id', 'code', 'name', 'source_module', 'is_active']);
    }

    private function ensureNumberingDefaults(): void
    {
        if ($this->numberingDefaultsEnsured) {
            return;
        }

        $this->documentNumberService->ensureDefaults();
        $this->numberingDefaultsEnsured = true;
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function documentTypeFor(array $document): DocumentType
    {
        $type = (string) ($document['type'] ?? 'document');
        $module = $this->sourceModule($type);
        $template = $document['template']['key'] ?? null;

        return DocumentType::query()->updateOrCreate([
            'code' => $type,
        ], [
            'name' => (string) ($document['type_label'] ?? str($type)->replace(['.', '-'], ' ')->title()),
            'source_module' => $module,
            'print_type' => $type,
            'default_template' => $template,
            'is_active' => true,
            'meta' => [
                'registered_from' => 'receipt_service',
                'architecture' => 'document_output_metadata_only',
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function syncTemplate(DocumentType $documentType, array $document): void
    {
        $template = $document['template'] ?? null;
        if (! is_array($template) || empty($template['key'])) {
            return;
        }

        DocumentTemplate::query()->updateOrCreate([
            'document_type_id' => $documentType->id,
            'key' => (string) $template['key'],
        ], [
            'name' => (string) ($template['label'] ?? str((string) $template['key'])->replace('-', ' ')->title()),
            'template_key' => (string) $template['key'],
            'paper_size' => (string) ($template['paper_size'] ?? ''),
            'is_default' => (string) ($documentType->default_template ?? '') === (string) $template['key'],
            'is_active' => true,
            'meta' => [
                'width_mm' => $template['width_mm'] ?? null,
                'font_size' => $template['font_size'] ?? null,
            ],
        ]);
    }

    private function sourceModule(string $type): string
    {
        $prefix = Str::before($type, '.');

        return match ($prefix) {
            'sales' => 'sales',
            'purchases' => 'purchases',
            'returns' => 'returns',
            'cash' => 'cash',
            'prescriptions' => 'prescriptions',
            'stocks' => 'stocks',
            'reports' => 'reports',
            default => str($prefix)->slug('-')->toString() ?: 'documents',
        };
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function sourceKey(array $document, ?Model $source): string
    {
        if ($source instanceof Model) {
            return $source::class.':'.$source->getKey();
        }

        return (string) ($document['type'] ?? 'document').':'.(string) ($document['number'] ?? md5(json_encode($document)));
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function sourceNumber(array $document, ?Model $source): string
    {
        if ($source instanceof Model) {
            foreach (['sale_number', 'purchase_number', 'return_number', 'prescription_number', 'opname_number', 'session_number', 'cash_number', 'credit_note_number'] as $column) {
                if (isset($source->{$column}) && filled($source->{$column})) {
                    return (string) $source->{$column};
                }
            }
        }

        return (string) ($document['number'] ?? '-');
    }

    private function branchId(?Model $source): ?int
    {
        if ($source instanceof Model && isset($source->branch_id)) {
            return (int) $source->branch_id;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function contentHash(array $document): string
    {
        $payload = [
            'type' => $document['type'] ?? null,
            'number' => $document['number'] ?? null,
            'title' => $document['title'] ?? null,
            'meta' => $document['meta'] ?? [],
            'items' => $document['items'] ?? [],
            'totals' => $document['totals'] ?? [],
            'payments' => $document['payments'] ?? [],
            'footer_lines' => $document['footer_lines'] ?? [],
        ];

        foreach ([
            'exchange_items',
            'settlement',
            'approval_rows',
            'inspection_rows',
            'inspection_items',
            'signatures',
        ] as $section) {
            if (! empty($document[$section])) {
                $payload[$section] = $document[$section];
            }
        }

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private function metadata(array $document, array $options): array
    {
        $typeCode = (string) ($document['type'] ?? 'document');
        $printTemplate = (string) ($options['template'] ?? $document['template']['key'] ?? '');
        $managedTypeCode = (string) ($document['template_document_type'] ?? $this->managedTemplateTypeCode($document));
        $requestedManagedTemplate = (string) ($document['template_document_key'] ?? '');
        $managedTemplate = DocumentTemplate::query()
            ->with('documentType:id,code,name')
            ->whereHas('documentType', fn (Builder $query) => $query->where('code', $managedTypeCode !== '' ? $managedTypeCode : $typeCode))
            ->where('is_active', true)
            ->when($requestedManagedTemplate !== '', fn (Builder $query) => $query->where('template_key', $requestedManagedTemplate))
            ->orderByDesc('is_default')
            ->orderByDesc('version')
            ->first();

        return [
            'title' => $document['title'] ?? null,
            'type_label' => $document['type_label'] ?? null,
            'template' => $document['template']['key'] ?? null,
            'print_template' => $printTemplate !== '' ? $printTemplate : null,
            'managed_template_document_type' => $managedTypeCode !== '' ? $managedTypeCode : null,
            'paper_size' => $document['paper_size'] ?? null,
            'preview_url' => $document['actions']['preview_url'] ?? null,
            'pdf_url' => $document['actions']['pdf_url'] ?? null,
            'excel_url' => $document['actions']['excel_url'] ?? null,
            'options' => [
                'template' => $options['template'] ?? null,
                'printer' => $options['printer'] ?? null,
                'copy_count' => $options['copy_count'] ?? null,
            ],
            'active_document_template' => $managedTemplate instanceof DocumentTemplate ? [
                'id' => $managedTemplate->id,
                'template_key' => $managedTemplate->template_key,
                'version' => $managedTemplate->version,
                'source_file' => $managedTemplate->original_filename,
            ] : null,
            'note' => 'Document Registry stores metadata only. Transaction remains single source of truth.',
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function managedTemplateTypeCode(array $document): ?string
    {
        $source = $document['auditable'] ?? null;

        if ($source instanceof PurchaseOrder) {
            $source->loadMissing('procurementLetter');
            $category = str((string) ($source->procurementLetter?->letter_category ?? 'regular'))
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

        if ($source instanceof ReturnOrder) {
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

    private function storagePath(DocumentRegistry $registry): string
    {
        $type = str($registry->document_type)->replace(['\\', '/', '.'], '-')->slug('-')->toString() ?: 'document';
        $number = str($registry->document_number)->replaceMatches('/[^A-Za-z0-9\-_]+/', '-')->trim('-')->lower()->toString() ?: 'document';

        return 'document-registry/'.$type.'/'.$number.'/v'.$registry->version.'.pdf';
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(DocumentRegistry $registry, string $event, string $action, ?User $actor, ?array $before, ?array $after, string $description): void
    {
        $this->auditTrailService->record(
            $event,
            $action,
            $actor?->id,
            'documents',
            $registry,
            $before,
            $after,
            $description
        );
    }
}
