<?php

namespace Tests\Feature;

use App\Models\DatabaseBackup;
use App\Services\System\DatabaseBackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_liveness_endpoint_is_public_and_has_security_headers(): void
    {
        $this->getJson(route('health.live'))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertJsonPath('status', 'ok');
    }

    public function test_readiness_endpoint_checks_runtime_dependencies(): void
    {
        $this->getJson(route('health.ready'))
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('checks.cache.status', 'ok')
            ->assertJsonPath('checks.storage.status', 'ok');
    }

    public function test_login_endpoint_is_rate_limited(): void
    {
        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->postJson(route('login.store'), [
                'email' => 'unknown@example.test',
                'password' => 'wrong-password',
            ])->assertUnprocessable();
        }

        $this->postJson(route('login.store'), [
            'email' => 'unknown@example.test',
            'password' => 'wrong-password',
        ])->assertTooManyRequests();
    }

    public function test_backup_command_creates_verified_backup_file(): void
    {
        Storage::fake('local');

        $this->artisan('system:backup-create')
            ->assertExitCode(0);

        $backup = DatabaseBackup::query()->firstOrFail();

        $this->assertSame('completed', $backup->status);
        $this->assertStringContainsString('Checksum SHA256:', (string) $backup->notes);
        $this->assertTrue(app(DatabaseBackupService::class)->verify($backup));
        Storage::disk('local')->assertExists($backup->path);
    }
}
