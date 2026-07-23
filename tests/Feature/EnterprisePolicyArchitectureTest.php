<?php

namespace Tests\Feature;

use App\Services\Foundation\InventoryEngine;
use App\Services\Foundation\PolicyEngine;
use App\Services\Foundation\PricingEngine;
use App\Services\Foundation\TaxEngine;
use App\Services\Policy\Contracts\ReadOnlyPolicyAdapter;
use App\Services\Policy\EnterprisePolicyOrchestrator;
use App\Services\Policy\PolicyDecisionGateway;
use ReflectionClass;
use Tests\TestCase;

class EnterprisePolicyArchitectureTest extends TestCase
{
    public function test_gateway_resolves_without_a_circular_dependency(): void
    {
        $gateway = app(PolicyDecisionGateway::class);
        $orchestrator = app(EnterprisePolicyOrchestrator::class);

        $this->assertInstanceOf(PolicyDecisionGateway::class, $gateway);
        $this->assertInstanceOf(EnterprisePolicyOrchestrator::class, $orchestrator);

        foreach ([PolicyEngine::class, PricingEngine::class, TaxEngine::class, InventoryEngine::class] as $legacyClass) {
            $dependencies = $this->constructorDependencies($legacyClass);

            $this->assertNotContains(PolicyDecisionGateway::class, $dependencies);
            $this->assertNotContains(EnterprisePolicyOrchestrator::class, $dependencies);
        }
    }

    public function test_orchestrator_does_not_depend_on_transaction_executors(): void
    {
        $dependencies = $this->constructorDependencies(EnterprisePolicyOrchestrator::class);
        $forbiddenNamespaces = [
            'App\\Services\\Master\\',
            'App\\Services\\Foundation\\InventoryEngine',
            'App\\Services\\Foundation\\FinancialRecordingService',
        ];

        foreach ($dependencies as $dependency) {
            foreach ($forbiddenNamespaces as $forbiddenNamespace) {
                $this->assertFalse(
                    str_starts_with($dependency, $forbiddenNamespace),
                    "{$dependency} creates a forbidden executor dependency."
                );
            }
        }
    }

    public function test_all_policy_adapters_are_marked_read_only_and_contain_no_mutation_call(): void
    {
        $adapterFiles = glob(app_path('Services/Policy/Adapters/*.php')) ?: [];
        $this->assertCount(7, $adapterFiles);
        $forbidden = [
            '->save(',
            '::create(',
            '->update(',
            '->delete(',
            '->increase(',
            '->decrease(',
            '->correct(',
            '->applyToStock(',
            '->markUsed(',
            '->recordSale',
            '->recordPurchase',
        ];

        foreach ($adapterFiles as $file) {
            $source = file_get_contents($file);
            $class = $this->classFromFile($file);

            $this->assertTrue(is_subclass_of($class, ReadOnlyPolicyAdapter::class));
            foreach ($forbidden as $needle) {
                $this->assertStringNotContainsString($needle, $source, basename($file)." contains {$needle}");
            }
        }
    }

    public function test_current_policy_engine_has_no_return_dependency_to_enterprise_policy(): void
    {
        $source = file_get_contents(app_path('Services/Foundation/PolicyEngine.php'));

        $this->assertStringNotContainsString('Services\\Policy', $source);
        $this->assertStringNotContainsString('EnterprisePolicyOrchestrator', $source);
        $this->assertStringNotContainsString('PolicyDecisionGateway', $source);
    }

    public function test_only_the_gateway_invokes_the_orchestrator(): void
    {
        $policyFiles = glob(app_path('Services/Policy/*.php')) ?: [];

        foreach ($policyFiles as $file) {
            if (basename($file) === 'PolicyDecisionGateway.php') {
                continue;
            }

            $source = file_get_contents($file);

            $this->assertStringNotContainsString(
                'EnterprisePolicyOrchestrator $orchestrator',
                $source,
                basename($file).' bypasses the gateway boundary.'
            );
        }
    }

    /**
     * @return list<class-string>
     */
    private function constructorDependencies(string $class): array
    {
        $constructor = (new ReflectionClass($class))->getConstructor();
        if ($constructor === null) {
            return [];
        }

        return collect($constructor->getParameters())
            ->map(fn ($parameter) => $parameter->getType())
            ->filter(fn ($type) => $type !== null && ! $type->isBuiltin())
            ->map(fn ($type): string => $type->getName())
            ->values()
            ->all();
    }

    /**
     * @return class-string
     */
    private function classFromFile(string $file): string
    {
        $name = pathinfo($file, PATHINFO_FILENAME);

        return 'App\\Services\\Policy\\Adapters\\'.$name;
    }
}
