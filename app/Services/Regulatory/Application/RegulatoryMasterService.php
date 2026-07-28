<?php

namespace App\Services\Regulatory\Application;

use App\Enums\RegulatoryMasterStatus;
use App\Models\RegulatoryAssignment;
use App\Models\RegulatoryAuthorityAssignment;
use App\Models\RegulatoryCategory;
use App\Models\RegulatoryFacilityProfile;
use App\Models\RegulatoryLegalSource;
use App\Models\RegulatoryProductProfile;
use App\Models\RegulatoryRule;
use App\Models\RegulatorySupplierQualification;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Core\DeclarativeRuleEvaluator;
use App\Services\Regulatory\Exceptions\RegulatoryException;
use App\Services\Regulatory\Ports\RegulatoryAuditPort;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final readonly class RegulatoryMasterService
{
    /** @var array<class-string<Model>, string> */
    private const HASH_FIELDS = [
        RegulatoryLegalSource::class => 'content_hash',
        RegulatoryCategory::class => 'definition_hash',
        RegulatoryProductProfile::class => 'profile_hash',
        RegulatoryAssignment::class => 'assignment_hash',
        RegulatorySupplierQualification::class => 'qualification_hash',
        RegulatoryFacilityProfile::class => 'profile_hash',
        RegulatoryAuthorityAssignment::class => 'authority_hash',
        RegulatoryRule::class => 'rule_hash',
    ];

    public function __construct(
        private RegulatoryAuthorizationService $authorization,
        private RegulatoryAuditPort $audit
    ) {}

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    public function createDraft(
        string $modelClass,
        array $attributes,
        RegulatoryOperationContext $context
    ): Model {
        $this->authorization->authorize($context, permission: 'regulatory.rules.manage');
        $hashField = self::HASH_FIELDS[$modelClass] ?? null;
        if ($hashField === null) {
            throw new RegulatoryException(
                'REG.MASTER.TYPE_UNSUPPORTED',
                'The regulatory master type is not supported.',
                ['model' => $modelClass]
            );
        }

        return DB::transaction(function () use ($modelClass, $attributes, $context, $hashField): Model {
            $attributes['status'] = RegulatoryMasterStatus::Draft->value;
            $attributes = $this->withActorOwnership($modelClass, $attributes, $context);
            $this->validateDefinition($modelClass, $attributes);
            $attributes[$hashField] = $this->definitionHash($attributes, $hashField);

            /** @var TModel $model */
            $model = $modelClass::query()->create($attributes);
            $this->audit->record('regulatory.master.created', 'created', $context, [
                'model' => $modelClass,
                'model_id' => $model->getKey(),
                'definition_hash' => $model->getAttribute($hashField),
            ]);

            return $model;
        });
    }

    public function submitForReview(Model $model, RegulatoryOperationContext $context): Model
    {
        $this->authorization->authorize($context, permission: 'regulatory.rules.manage');
        $this->assertSupported($model);
        if ($model->getAttribute('status') !== RegulatoryMasterStatus::Draft) {
            throw new RegulatoryException(
                'REG.MASTER.INVALID_TRANSITION',
                'Only draft regulatory master records can be submitted for review.',
                ['model' => $model::class, 'model_id' => $model->getKey()]
            );
        }

        $model->forceFill(['status' => RegulatoryMasterStatus::UnderReview])->save();
        $this->audit->record('regulatory.master.review_requested', 'submitted', $context, [
            'model' => $model::class,
            'model_id' => $model->getKey(),
        ]);

        return $model->refresh();
    }

    public function activate(Model $model, RegulatoryOperationContext $context): Model
    {
        $this->authorization->authorize($context, permission: 'regulatory.rules.manage');
        $this->assertSupported($model);
        if (! in_array($model->getAttribute('status'), [
            RegulatoryMasterStatus::Draft,
            RegulatoryMasterStatus::UnderReview,
        ], true)) {
            throw new RegulatoryException(
                'REG.MASTER.INVALID_TRANSITION',
                'The regulatory master record cannot be activated from its current status.',
                ['model' => $model::class, 'model_id' => $model->getKey()]
            );
        }

        return DB::transaction(function () use ($model, $context): Model {
            $locked = $model::query()->lockForUpdate()->findOrFail($model->getKey());
            $this->validateDefinition($locked::class, $locked->getAttributes());
            $this->assertLegalSourceActive($locked);
            $this->assertNoEffectiveOverlap($locked);
            $this->assertSeparationOfDuties($locked, $context);

            $changes = ['status' => RegulatoryMasterStatus::Active];
            if ($locked instanceof RegulatoryRule || $locked instanceof RegulatoryLegalSource) {
                $changes['approved_by'] = $context->actorUserId();
                $changes['approved_at'] = $context->requestedAt;
            }
            if ($locked instanceof RegulatoryAssignment
                || $locked instanceof RegulatoryProductProfile
                || $locked instanceof RegulatorySupplierQualification
                || $locked instanceof RegulatoryFacilityProfile
                || $locked instanceof RegulatoryAuthorityAssignment) {
                $changes['verified_by'] = $context->actorUserId();
                $changes['verified_at'] = $context->requestedAt;
            }

            $locked->forceFill($changes)->save();
            $this->audit->record('regulatory.master.activated', 'activated', $context, [
                'model' => $locked::class,
                'model_id' => $locked->getKey(),
                'version' => $locked->getAttribute('version'),
            ]);

            return $locked->refresh();
        });
    }

    public function suspend(
        Model $model,
        string $reason,
        RegulatoryOperationContext $context
    ): Model {
        $this->authorization->authorize($context, permission: 'regulatory.rules.manage');
        $this->assertSupported($model);
        if ($model->getAttribute('status') !== RegulatoryMasterStatus::Active) {
            throw new RegulatoryException(
                'REG.MASTER.INVALID_TRANSITION',
                'Only active regulatory master records can be suspended.',
                ['model' => $model::class, 'model_id' => $model->getKey()]
            );
        }
        if (trim($reason) === '') {
            throw new RegulatoryException('REG.MASTER.REASON_REQUIRED', 'A suspension reason is required.');
        }

        $model->forceFill(['status' => RegulatoryMasterStatus::Suspended])->save();
        $this->audit->record('regulatory.master.suspended', 'suspended', $context, [
            'model' => $model::class,
            'model_id' => $model->getKey(),
            'reason' => $reason,
        ]);

        return $model->refresh();
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $attributes
     */
    private function validateDefinition(string $modelClass, array $attributes): void
    {
        $from = $attributes['effective_from'] ?? null;
        $until = $attributes['effective_until'] ?? null;
        if ($from === null || ($until !== null && (string) $until < (string) $from)) {
            throw new RegulatoryException(
                'REG.MASTER.EFFECTIVE_PERIOD_INVALID',
                'Regulatory master effective period is invalid.',
                ['effective_from' => $from, 'effective_until' => $until]
            );
        }

        if ($modelClass === RegulatoryRule::class) {
            $predicate = $this->arrayValue($attributes['predicate'] ?? null);
            $groupingFields = $this->arrayValue($attributes['grouping_fields'] ?? null);
            $this->validatePredicate($predicate);
            if ($groupingFields === []) {
                throw new RegulatoryException(
                    'REG.RULE.GROUPING_REQUIRED',
                    'A regulatory rule requires declarative grouping fields.'
                );
            }
        }

        if (in_array($modelClass, [
            RegulatoryAssignment::class,
            RegulatoryProductProfile::class,
            RegulatorySupplierQualification::class,
            RegulatoryFacilityProfile::class,
            RegulatoryAuthorityAssignment::class,
        ], true) && blank($attributes['evidence_reference'] ?? null)) {
            throw new RegulatoryException(
                'REG.MASTER.EVIDENCE_REQUIRED',
                'A verified regulatory master record requires evidence.',
                ['model' => $modelClass]
            );
        }
    }

    /**
     * Eloquent returns JSON columns as raw strings from getAttributes() during
     * locked activation. Normalize them before validating the immutable draft.
     *
     * @return array<string|int, mixed>
     */
    private function arrayValue(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function validatePredicate(array $node): void
    {
        foreach (['all', 'any', 'none'] as $logical) {
            if (! array_key_exists($logical, $node)) {
                continue;
            }

            $children = $node[$logical];
            if (! is_array($children) || $children === []) {
                throw new RegulatoryException(
                    'REG.RULE.PREDICATE_INVALID',
                    'A logical regulatory predicate requires at least one child.'
                );
            }
            foreach ($children as $child) {
                if (! is_array($child)) {
                    throw new RegulatoryException(
                        'REG.RULE.PREDICATE_INVALID',
                        'Every regulatory predicate child must be declarative.'
                    );
                }
                $this->validatePredicate($child);
            }

            return;
        }

        $field = trim((string) ($node['field'] ?? ''));
        $operator = (string) ($node['operator'] ?? '');
        if ($field === '' || ! in_array($operator, DeclarativeRuleEvaluator::allowedOperators(), true)) {
            throw new RegulatoryException(
                'REG.RULE.PREDICATE_INVALID',
                'The regulatory predicate contains an unsupported field or operator.',
                ['field' => $field, 'operator' => $operator]
            );
        }
    }

    private function assertNoEffectiveOverlap(Model $model): void
    {
        $query = $model::query()
            ->whereKeyNot($model->getKey())
            ->where('status', RegulatoryMasterStatus::Active->value)
            ->whereDate('effective_from', '<=', $model->getAttribute('effective_until') ?: '9999-12-31')
            ->where(function (Builder $builder) use ($model): void {
                $builder->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $model->getAttribute('effective_from'));
            });

        match ($model::class) {
            RegulatoryLegalSource::class => $query->where('code', $model->getAttribute('code')),
            RegulatoryCategory::class => $query->where('code', $model->getAttribute('code')),
            RegulatoryProductProfile::class => $query->where('medicine_id', $model->getAttribute('medicine_id')),
            RegulatoryAssignment::class => $query
                ->where('medicine_id', $model->getAttribute('medicine_id'))
                ->when(
                    filled($model->getAttribute('exclusivity_group')),
                    fn (Builder $builder): Builder => $builder->where(
                        'exclusivity_group',
                        $model->getAttribute('exclusivity_group')
                    ),
                    fn (Builder $builder): Builder => $builder->where(
                        'regulatory_category_id',
                        $model->getAttribute('regulatory_category_id')
                    )
                ),
            RegulatorySupplierQualification::class => $query
                ->where('supplier_id', $model->getAttribute('supplier_id'))
                ->where('regulatory_category_id', $model->getAttribute('regulatory_category_id')),
            RegulatoryFacilityProfile::class => $query->where('branch_id', $model->getAttribute('branch_id')),
            RegulatoryAuthorityAssignment::class => $query
                ->where('branch_id', $model->getAttribute('branch_id'))
                ->where('authority_role', $model->getAttribute('authority_role')),
            RegulatoryRule::class => $query->where('rule_code', $model->getAttribute('rule_code')),
        };

        if ($query->exists()) {
            throw new RegulatoryException(
                'REG.MASTER.EFFECTIVE_OVERLAP',
                'An active regulatory master version overlaps the requested effective period.',
                ['model' => $model::class, 'model_id' => $model->getKey()]
            );
        }
    }

    private function assertLegalSourceActive(Model $model): void
    {
        $sourceId = $model->getAttribute('legal_source_id');
        if ($sourceId === null || $model instanceof RegulatoryLegalSource) {
            return;
        }

        if (! RegulatoryLegalSource::query()
            ->whereKey($sourceId)
            ->where('status', RegulatoryMasterStatus::Active->value)
            ->exists()) {
            throw new RegulatoryException(
                'REG.MASTER.LEGAL_SOURCE_INACTIVE',
                'The regulatory master record requires an active legal source.',
                ['legal_source_id' => $sourceId]
            );
        }
    }

    private function assertSeparationOfDuties(
        Model $model,
        RegulatoryOperationContext $context
    ): void {
        $userId = $context->actorUserId();
        if ($userId === null) {
            throw new RegulatoryException(
                'REG.SECURITY.HUMAN_APPROVER_REQUIRED',
                'Regulatory master activation requires an accountable human approver.'
            );
        }

        if (($model instanceof RegulatoryLegalSource || $model instanceof RegulatoryRule)
            && (int) $model->getAttribute('created_by') === $userId) {
            throw new RegulatoryException(
                'REG.SECURITY.SELF_APPROVAL_DENIED',
                'A regulatory rule or legal source author cannot self-approve activation.',
                ['model' => $model::class, 'model_id' => $model->getKey()]
            );
        }
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function withActorOwnership(
        string $modelClass,
        array $attributes,
        RegulatoryOperationContext $context
    ): array {
        if (in_array($modelClass, [RegulatoryLegalSource::class, RegulatoryRule::class], true)) {
            $attributes['created_by'] = $context->actorUserId();
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function definitionHash(array $attributes, string $hashField): string
    {
        return RegulatoryPayloadHasher::hash(Arr::except($attributes, [
            $hashField,
            'status',
            'approved_by',
            'approved_at',
            'verified_by',
            'verified_at',
            'created_at',
            'updated_at',
        ]));
    }

    private function assertSupported(Model $model): void
    {
        if (! array_key_exists($model::class, self::HASH_FIELDS)) {
            throw new RegulatoryException(
                'REG.MASTER.TYPE_UNSUPPORTED',
                'The regulatory master type is not supported.',
                ['model' => $model::class]
            );
        }
    }
}
