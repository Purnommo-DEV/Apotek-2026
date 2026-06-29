<?php

namespace App\Services\Master;

use App\Models\DosageForm;
use App\Models\MedicineCategory;
use App\Models\MedicineGroup;
use App\Models\MedicineManufacturer;
use App\Models\MedicineUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class MedicineSupportService
{
    /**
     * @return array<string, array<string, string>>
     */
    public function definitions(): array
    {
        return [
            'categories' => [
                'label' => 'Kategori Obat',
                'model' => MedicineCategory::class,
                'table' => 'medicine_categories',
            ],
            'groups' => [
                'label' => 'Golongan Obat',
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
     * @param  array<string, mixed>  $data
     */
    public function create(string $type, array $data): Model
    {
        /** @var class-string<Model> $model */
        $model = $this->definition($type)['model'];

        return $model::query()->create($this->attributes($type, $data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(string $type, int $id, array $data): Model
    {
        $model = $this->find($type, $id);
        $model->fill($this->attributes($type, $data))->save();

        return $model;
    }

    public function delete(string $type, int $id): void
    {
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
    private function attributes(string $type, array $data): array
    {
        $attributes = [
            'code' => $data['code'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'status' => $data['status'],
        ];

        if ($type === 'groups') {
            $attributes['requires_prescription'] = $data['requires_prescription'] ?? false;
        }

        if ($type === 'units') {
            $attributes['symbol'] = $data['symbol'];
        }

        if ($type === 'manufacturers') {
            $attributes['phone'] = $data['phone'] ?? null;
            $attributes['email'] = $data['email'] ?? null;
            $attributes['address'] = $data['address'] ?? null;
        }

        return $attributes;
    }
}
