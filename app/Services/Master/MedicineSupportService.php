<?php

namespace App\Services\Master;

use App\Models\DosageForm;
use App\Models\MedicineCategory;
use App\Models\MedicineGroup;
use App\Models\MedicineManufacturer;
use App\Models\MedicineUnit;
use App\Models\User;
use App\Services\Foundation\CodeGeneratorService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class MedicineSupportService
{
    public function __construct(private readonly CodeGeneratorService $codeGenerator) {}

    /**
     * @return array<string, array<string, string>>
     */
    public function definitions(): array
    {
        return [
            'categories' => [
                'label' => 'Kategori Produk',
                'model' => MedicineCategory::class,
                'table' => 'medicine_categories',
            ],
            'groups' => [
                'label' => 'Golongan Produk',
                'model' => MedicineGroup::class,
                'table' => 'medicine_groups',
            ],
            'dosage-forms' => [
                'label' => 'Bentuk Sediaan',
                'model' => DosageForm::class,
                'table' => 'dosage_forms',
            ],
            'units' => [
                'label' => 'Satuan',
                'model' => MedicineUnit::class,
                'table' => 'medicine_units',
            ],
            'manufacturers' => [
                'label' => 'Produsen',
                'model' => MedicineManufacturer::class,
                'table' => 'medicine_manufacturers',
            ],
        ];
    }

    /**
     * @return Builder<Model>
     */
    public function query(string $type, ?string $status = null): Builder
    {
        /** @var class-string<Model> $model */
        $model = $this->definition($type)['model'];

        return $model::query()
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->latest('id');
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function options(string $type): Collection
    {
        /** @var class-string<Model> $model */
        $model = $this->definition($type)['model'];

        return $model::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get()
            ->map(fn (Model $row): array => [
                'id' => $row->getKey(),
                'code' => $row->getAttribute('code'),
                'name' => $row->getAttribute('name'),
                'symbol' => $row->getAttribute('symbol'),
                'requires_prescription' => (bool) $row->getAttribute('requires_prescription'),
            ])
            ->values();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(string $type, array $data, User $actor): Model
    {
        $this->authorizePermission($actor, 'medicines.create');
        /** @var class-string<Model> $model */
        $model = $this->definition($type)['model'];

        return $model::query()->create($this->attributes($type, $data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(string $type, int $id, array $data, User $actor): Model
    {
        $this->authorizePermission($actor, 'medicines.edit');
        $model = $this->find($type, $id);
        $model->fill($this->attributes($type, $data, $model))->save();

        return $model;
    }

    public function delete(string $type, int $id, User $actor): void
    {
        $this->authorizePermission($actor, 'medicines.delete');
        $this->find($type, $id)->delete();
    }

    public function find(string $type, int $id): Model
    {
        /** @var class-string<Model> $model */
        $model = $this->definition($type)['model'];

        return $model::query()->findOrFail($id);
    }

    /**
     * @return array<string, string>
     */
    public function definition(string $type): array
    {
        $definitions = $this->definitions();

        if (! isset($definitions[$type])) {
            throw ValidationException::withMessages([
                'type' => 'Tipe master pendukung tidak valid.',
            ]);
        }

        return $definitions[$type];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(string $type, array $data, ?Model $model = null): array
    {
        $definition = $this->definition($type);

        $attributes = [
            'code' => $this->codeGenerator->resolve(
                $this->codeEntity($type),
                $data['code'] ?? null,
                $definition['table'],
                'code',
                $model?->getKey()
            ),
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'status' => $data['status'],
        ];

        if ($type === 'groups') {
            $attributes['requires_prescription'] = $data['requires_prescription'] ?? false;
        }

        if ($type === 'units') {
            $attributes['symbol'] = $data['symbol'];
            $attributes['is_smallest'] = $data['is_smallest'] ?? false;
            $attributes['sort_order'] = $data['sort_order'] ?? 0;
        }

        if ($type === 'manufacturers') {
            $attributes['phone'] = $data['phone'] ?? null;
            $attributes['email'] = $data['email'] ?? null;
            $attributes['address'] = $data['address'] ?? null;
        }

        return $attributes;
    }

    private function codeEntity(string $type): string
    {
        return match ($type) {
            'categories' => 'category',
            'groups' => 'group',
            'dosage-forms' => 'dosage-form',
            'units' => 'unit',
            'manufacturers' => 'manufacturer',
            default => $type,
        };
    }

    private function authorizePermission(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengelola master pendukung obat.');
        }
    }
}
