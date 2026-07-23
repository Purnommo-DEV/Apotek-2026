<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Master\AuditTrailService;
use App\Services\Master\ReportService;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class AuditTrailController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', AuditLog::class);

        return view('master.audit-trails.index', [
            'eventOptions' => AuditLog::query()
                ->select('event')
                ->distinct()
                ->orderBy('event')
                ->pluck('event')
                ->map(fn (string $event): array => [
                    'value' => $event,
                    'label' => $this->eventLabel($event),
                ]),
            'modules' => AuditLog::query()->select('module')->whereNotNull('module')->distinct()->orderBy('module')->pluck('module'),
            'users' => User::query()->accessibleTo(request()->user())->orderBy('name')->get(['id', 'name', 'email']),
            'today' => now()->toDateString(),
        ]);
    }

    public function datatable(Request $request, AuditTrailService $service, ReportService $reportService): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);
        $reportService->markGenerated('audit.viewer', $request->user());

        return DataTables::eloquent($service->query(
            $request->string('event')->toString(),
            $request->string('module')->toString(),
            $request->string('user_id')->toString(),
            $request->string('from')->toString(),
            $request->string('to')->toString()
        ))
            ->addColumn('created_at_label', fn (AuditLog $auditLog): string => $this->dateTimeValue($auditLog->created_at))
            ->addColumn('user_name', fn (AuditLog $auditLog): string => $auditLog->user?->name ?? 'Sistem')
            ->addColumn('event_label', fn (AuditLog $auditLog): string => $this->eventLabel($auditLog->event))
            ->addColumn('action_label', fn (AuditLog $auditLog): string => $this->actionLabel($auditLog->action))
            ->addColumn('auditable_label', fn (AuditLog $auditLog): string => $auditLog->auditable_type ? class_basename($auditLog->auditable_type).' #'.$auditLog->auditable_id : '-')
            ->addColumn('changes_count', fn (AuditLog $auditLog): int => count($auditLog->after ?? []))
            ->filterColumn('auditable_label', function (Builder $query, string $keyword): void {
                $keyword = trim($keyword);

                if (preg_match('/^(.*?)\s*#\s*(\d+)$/', $keyword, $matches) === 1) {
                    $model = trim($matches[1]);

                    $query
                        ->where('auditable_id', (int) $matches[2])
                        ->when($model !== '', fn (Builder $target) => $target->where('auditable_type', 'like', "%{$model}%"));

                    return;
                }

                if (ctype_digit($keyword)) {
                    $query->where('auditable_id', (int) $keyword);

                    return;
                }

                $query->where('auditable_type', 'like', "%{$keyword}%");
            })
            ->toJson();
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('d/m/Y H:i');
        }

        return '-';
    }

    private function eventLabel(string $event): string
    {
        [$module, $action] = array_pad(explode('.', $event, 2), 2, '');
        $moduleLabel = match ($module) {
            'auth' => 'Autentikasi',
            'model' => 'Data',
            'return' => 'Retur',
            'sale', 'sales' => 'Penjualan',
            'purchase', 'purchases' => 'Pembelian',
            'pricing' => 'Harga',
            'report', 'reports' => 'Laporan',
            'system' => 'Sistem',
            default => $this->actionLabel($module),
        };

        return $action === '' ? $moduleLabel : $moduleLabel.' - '.$this->actionLabel($action);
    }

    private function actionLabel(?string $action): string
    {
        $action = trim((string) $action);
        if ($action === '') {
            return '-';
        }

        $labels = [
            'approved' => 'Disetujui',
            'cancelled' => 'Dibatalkan',
            'completed' => 'Selesai',
            'created' => 'Dibuat',
            'deleted' => 'Dihapus',
            'exported' => 'Diekspor',
            'exported_excel' => 'Diekspor ke Excel',
            'exported_pdf' => 'Diekspor ke PDF',
            'generated' => 'Dihasilkan',
            'login' => 'Masuk',
            'logout' => 'Keluar',
            'paid' => 'Dibayar',
            'previewed' => 'Dipratinjau',
            'printed' => 'Dicetak',
            'rejected' => 'Ditolak',
            'replayed' => 'Diputar Ulang',
            'reprinted' => 'Dicetak Ulang',
            'settled' => 'Diselesaikan',
            'submitted' => 'Diajukan',
            'updated' => 'Diperbarui',
            'verified' => 'Diverifikasi',
            'viewed' => 'Dilihat',
            'voided' => 'Dibatalkan (Void)',
        ];
        if (isset($labels[$action])) {
            return $labels[$action];
        }

        $wordLabels = [
            'approval' => 'persetujuan',
            'customer' => 'pelanggan',
            'document' => 'dokumen',
            'invoice' => 'faktur',
            'payment' => 'pembayaran',
            'return' => 'retur',
            'supplier' => 'supplier',
        ] + $labels;

        return collect(preg_split('/[._-]+/', $action) ?: [])
            ->map(fn (string $word): string => $wordLabels[$word] ?? ucfirst($word))
            ->implode(' ');
    }
}
