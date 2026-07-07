<?php

namespace App\Services\Master;

use App\Models\Pharmacist;
use App\Models\PharmacistSipHistory;
use App\Models\User;
use App\Services\Foundation\CodeGeneratorService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PharmacistService
{
    public function __construct(private readonly CodeGeneratorService $codeGenerator)
    {
    }

    /**
     * @return Builder<Pharmacist>
     */
    public function query(?string $status = null, ?string $sipNumber = null): Builder
    {
        return Pharmacist::query()
            ->with(['user:id,name,email'])
            ->withCount(['sipHistories', 'documents'])
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($sipNumber !== null && $sipNumber !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($sipNumber): void {
                $query
                    ->where('sip_number', 'like', "%{$sipNumber}%")
                    ->orWhere('str_number', 'like', "%{$sipNumber}%");
            }))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Pharmacist
    {
        return DB::transaction(function () use ($data, $actor): Pharmacist {
            $pharmacist = Pharmacist::query()->create($this->pharmacistAttributes($data));

            $this->syncSipHistories($pharmacist, $data['sip_histories']);
            $this->storeDocuments($pharmacist, $data['documents'] ?? [], $actor);

            return $pharmacist->load(['user', 'sipHistories', 'documents.uploader']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Pharmacist $pharmacist, array $data, User $actor): Pharmacist
    {
        return DB::transaction(function () use ($pharmacist, $data, $actor): Pharmacist {
            $pharmacist->fill($this->pharmacistAttributes($data, $pharmacist))->save();

            $this->syncSipHistories($pharmacist, $data['sip_histories']);
            $this->storeDocuments($pharmacist, $data['documents'] ?? [], $actor);

            return $pharmacist->load(['user', 'sipHistories', 'documents.uploader']);
        });
    }

    public function delete(Pharmacist $pharmacist): void
    {
        $pharmacist->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function pharmacistAttributes(array $data, ?Pharmacist $pharmacist = null): array
    {
        return [
            'user_id' => $data['user_id'] ?? null,
            'code' => $this->codeGenerator->resolve('pharmacist', $data['code'] ?? null, 'pharmacists', 'code', $pharmacist?->id),
            'name' => $data['name'],
            'sip_number' => $data['sip_number'],
            'str_number' => $data['str_number'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $sipHistories
     */
    private function syncSipHistories(Pharmacist $pharmacist, array $sipHistories): void
    {
        $pharmacist->sipHistories()->delete();

        collect($sipHistories)
            ->map(fn (array $history): array => [
                'sip_number' => $history['sip_number'],
                'issued_at' => $history['issued_at'] ?? null,
                'expired_at' => $history['expired_at'] ?? null,
                'is_active' => filter_var($history['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'notes' => $history['notes'] ?? null,
            ])
            ->each(fn (array $history): PharmacistSipHistory => $pharmacist->sipHistories()->create($history));
    }

    /**
     * @param  array<int, UploadedFile>  $documents
     */
    private function storeDocuments(Pharmacist $pharmacist, array $documents, User $actor): void
    {
        foreach ($documents as $document) {
            if (! $document instanceof UploadedFile) {
                continue;
            }

            $fileName = Str::uuid()->toString().'.'.$document->getClientOriginalExtension();
            $path = $document->storeAs("pharmacist-documents/{$pharmacist->id}", $fileName, 'local');

            $pharmacist->documents()->create([
                'uploaded_by' => $actor->id,
                'document_type' => 'legal',
                'file_name' => $fileName,
                'original_name' => $document->getClientOriginalName(),
                'path' => $path,
                'mime_type' => $document->getMimeType(),
                'size' => Storage::disk('local')->size($path),
            ]);
        }
    }
}
