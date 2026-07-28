<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use LogicException;

trait GuardsDocumentPlatformImmutability
{
    protected static function bootGuardsDocumentPlatformImmutability(): void
    {
        static::updating(function (Model $model): void {
            if (! in_array((string) $model->getRawOriginal('status'), $model->immutablePlatformStatuses(), true)) {
                return;
            }

            $allowed = [...$model->mutablePlatformFieldsAfterLock(), 'updated_at'];
            $changed = array_values(array_diff(array_keys($model->getDirty()), $allowed));

            if ($changed !== []) {
                throw new LogicException(
                    class_basename($model).' content is immutable after lifecycle lock: '.implode(', ', $changed)
                );
            }
        });

        static::deleting(function (Model $model): void {
            if (in_array((string) $model->getRawOriginal('status'), $model->immutablePlatformStatuses(), true)) {
                throw new LogicException(class_basename($model).' cannot be deleted after lifecycle lock.');
            }
        });
    }

    /** @return list<string> */
    protected function immutablePlatformStatuses(): array
    {
        return ['generated', 'in_review', 'approved', 'issued', 'archived', 'superseded', 'cancelled', 'active'];
    }

    /** @return list<string> */
    protected function mutablePlatformFieldsAfterLock(): array
    {
        return ['status'];
    }
}
