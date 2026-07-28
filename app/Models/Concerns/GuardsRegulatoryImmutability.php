<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use LogicException;

trait GuardsRegulatoryImmutability
{
    protected static function bootGuardsRegulatoryImmutability(): void
    {
        static::updating(function (Model $model): void {
            if (! in_array((string) $model->getRawOriginal('status'), $model->immutableStatuses(), true)) {
                return;
            }

            $mutable = [...$model->mutableFieldsAfterLock(), 'updated_at'];
            $changed = array_values(array_diff(array_keys($model->getDirty()), $mutable));

            if ($changed !== []) {
                throw new LogicException(
                    class_basename($model).' immutable fields cannot be changed after activation: '.implode(', ', $changed)
                );
            }
        });

        static::deleting(function (Model $model): void {
            if (in_array((string) $model->getRawOriginal('status'), $model->immutableStatuses(), true)) {
                throw new LogicException(class_basename($model).' cannot be deleted after activation.');
            }
        });
    }

    /**
     * @return list<string>
     */
    protected function immutableStatuses(): array
    {
        return ['active', 'generated', 'issued', 'archived', 'superseded', 'cancelled'];
    }

    /**
     * @return list<string>
     */
    protected function mutableFieldsAfterLock(): array
    {
        return ['status'];
    }
}
