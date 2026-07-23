<?php

namespace Tests\Unit;

use App\Enums\PolicyDecisionState;
use App\Enums\PolicyEvaluationMode;
use App\Enums\PolicyEvaluationResult;
use App\Services\Policy\Contracts\PolicyCandidate;
use App\Services\Policy\Contracts\PolicyContext;
use App\Services\Policy\Contracts\PolicyDecisionSnapshot;
use App\Services\Policy\Contracts\PolicyEvaluationRequest;
use App\Services\Policy\Contracts\PolicyReason;
use App\Services\Policy\Contracts\PolicyVersion;
use App\Services\Policy\PolicyDecisionGateway;
use App\Services\Policy\PolicyResolver;
use App\Services\Policy\PolicyShadowComparator;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class EnterprisePolicyContractTest extends TestCase
{
    public function test_policy_evaluation_request_preserves_the_approved_contract(): void
    {
        $request = $this->request();
        $payload = $request->toArray();

        $this->assertSame([
            'schema_version',
            'request_id',
            'correlation_id',
            'idempotency_key',
            'mode',
            'intent',
            'requested_at',
            'effective_at',
            'actor',
            'scope',
            'source_context',
            'parties',
            'lines',
            'operational_context',
            'fact_evidence',
            'client_expectation',
        ], array_keys($payload));

        $restored = PolicyEvaluationRequest::fromArray($payload);

        $this->assertSame($payload, $restored->toArray());
        $this->assertSame(PolicyEvaluationMode::Preview, $restored->mode);
    }

    public function test_replay_and_reversal_cannot_enter_the_evaluation_contract(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PolicyEvaluationRequest(
            schemaVersion: '1.0',
            requestId: 'PER-REPLAY',
            correlationId: 'CORR-REPLAY',
            idempotencyKey: 'IDEMP-REPLAY',
            mode: PolicyEvaluationMode::Replay,
            intent: 'sale',
            requestedAt: CarbonImmutable::parse('2026-07-17 10:00:00'),
            effectiveAt: CarbonImmutable::parse('2026-07-17 10:00:00'),
            actor: ['id' => 1],
            scope: ['branch_id' => 1]
        );
    }

    public function test_resolver_is_deterministic_and_denial_dominates(): void
    {
        $request = $this->request(PolicyEvaluationMode::Commit);
        $context = PolicyContext::fromRequest($request);
        $resolver = app(PolicyResolver::class);
        $allowed = $this->candidate(
            evaluator: 'pricing',
            domain: 'pricing',
            priority: 40,
            result: PolicyEvaluationResult::Allowed,
            effects: ['pricing_decision' => ['grand_total' => 10000]]
        );
        $denied = $this->candidate(
            evaluator: 'eligibility',
            domain: 'eligibility',
            priority: 10,
            result: PolicyEvaluationResult::Denied,
            effects: ['eligibility' => ['result' => 'denied']]
        );

        $first = $resolver->resolve($context, [$allowed, $denied]);
        $second = $resolver->resolve($context, [$denied, $allowed]);

        $this->assertSame($first->decisionId, $second->decisionId);
        $this->assertSame(PolicyEvaluationResult::Denied, $first->outcome);
        $this->assertSame(PolicyDecisionState::NonCommittable, $first->state);
        $this->assertSame(10000, $first->pricingDecision['grand_total']);
        $this->assertSame($first->policySetHash, $second->policySetHash);
    }

    public function test_retry_time_does_not_change_business_context_or_decision_identity(): void
    {
        $request = $this->request(PolicyEvaluationMode::Commit);
        $retryPayload = $request->toArray();
        $retryPayload['requested_at'] = '2026-07-17T10:05:00+07:00';
        $retry = PolicyEvaluationRequest::fromArray($retryPayload);
        $firstContext = PolicyContext::fromRequest($request);
        $retryContext = PolicyContext::fromRequest($retry);
        $resolver = app(PolicyResolver::class);
        $candidate = $this->candidate();

        $first = $resolver->resolve($firstContext, [$candidate]);
        $second = $resolver->resolve($retryContext, [$candidate]);

        $this->assertSame($firstContext->contextHash, $retryContext->contextHash);
        $this->assertSame($firstContext->factFingerprint, $retryContext->factFingerprint);
        $this->assertSame($first->decisionId, $second->decisionId);
    }

    public function test_snapshot_replay_is_read_only_and_does_not_reevaluate(): void
    {
        $request = $this->request(PolicyEvaluationMode::Commit);
        $decision = app(PolicyResolver::class)->resolve(
            PolicyContext::fromRequest($request),
            [$this->candidate()]
        );
        $snapshot = PolicyDecisionSnapshot::capture($decision);
        $replay = $snapshot->replay();

        $this->assertTrue($snapshot->verify());
        $this->assertSame($decision->decisionId, $replay->decisionId);
        $this->assertSame(PolicyEvaluationMode::Replay, $replay->mode);
        $this->assertSame(PolicyDecisionState::NonCommittable, $replay->state);
        $this->assertFalse($replay->explanation['replay']['reevaluated']);
        $this->assertSame('in_memory', $snapshot->toArray()['persistence']);
    }

    public function test_reversal_contract_remains_an_explicit_stub(): void
    {
        $decision = app(PolicyResolver::class)->resolve(
            PolicyContext::fromRequest($this->request(PolicyEvaluationMode::Commit)),
            [$this->candidate()]
        );
        $snapshot = PolicyDecisionSnapshot::capture($decision);

        $this->expectException(LogicException::class);
        app(PolicyDecisionGateway::class)->reversal($snapshot);
    }

    public function test_shadow_comparator_reports_a_material_mismatch(): void
    {
        $request = $this->request();
        $context = PolicyContext::fromRequest($request);
        $resolver = app(PolicyResolver::class);
        $legacy = $resolver->resolve($context, [
            $this->candidate(effects: [
                'pricing_decision' => ['grand_total' => 10000],
                'financial_decision' => ['grand_total' => 10000],
            ]),
        ]);
        $enterprise = $resolver->resolve($context, [
            $this->candidate(effects: [
                'pricing_decision' => ['grand_total' => 11000],
                'financial_decision' => ['grand_total' => 11000],
            ]),
        ]);

        $comparison = app(PolicyShadowComparator::class)->compare($legacy, $enterprise);

        $this->assertFalse($comparison->matches);
        $this->assertContains('pricing.grand_total', array_column($comparison->differences, 'path'));
        $this->assertContains('financial.grand_total', array_column($comparison->differences, 'path'));
    }

    private function request(PolicyEvaluationMode $mode = PolicyEvaluationMode::Preview): PolicyEvaluationRequest
    {
        return new PolicyEvaluationRequest(
            schemaVersion: '1.0',
            requestId: 'PER-CONTRACT-001',
            correlationId: 'CORR-CONTRACT-001',
            idempotencyKey: 'IDEMP-CONTRACT-001',
            mode: $mode,
            intent: 'sale',
            requestedAt: CarbonImmutable::parse('2026-07-17 10:00:00'),
            effectiveAt: CarbonImmutable::parse('2026-07-17 10:00:00'),
            actor: ['id' => 1, 'permissions' => []],
            scope: ['branch_id' => 1, 'currency' => 'IDR'],
            sourceContext: ['source_type' => 'test'],
            parties: ['customer_id' => null],
            lines: [],
            operationalContext: ['promotion_id' => null],
            factEvidence: ['fixture' => true],
            clientExpectation: []
        );
    }

    /**
     * @param  array<string, mixed>  $effects
     */
    private function candidate(
        string $evaluator = 'eligibility',
        string $domain = 'eligibility',
        int $priority = 10,
        PolicyEvaluationResult $result = PolicyEvaluationResult::Allowed,
        array $effects = []
    ): PolicyCandidate {
        return new PolicyCandidate(
            evaluator: $evaluator,
            domain: $domain,
            priority: $priority,
            result: $result,
            effects: $effects,
            reasons: [
                new PolicyReason(
                    code: strtoupper($domain).'.TEST',
                    severity: 'info',
                    blocking: false,
                    messageKey: 'policy.test',
                    policyId: 'TEST.'.$domain,
                    policyVersion: '1'
                ),
            ],
            versions: [PolicyVersion::compatibility($domain)]
        );
    }
}
