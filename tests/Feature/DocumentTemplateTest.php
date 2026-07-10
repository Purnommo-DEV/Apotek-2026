<?php

namespace Tests\Feature;

use App\Models\DocumentTemplate;
use App\Models\DocumentType;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_document_template_upload_creates_version_and_downloadable_excel(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('document-templates.index'))
            ->assertOk();

        $type = DocumentType::query()->where('code', 'procurement-letter.regular')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->withHeaders(['Accept' => 'application/json'])
            ->post(route('document-templates.store'), [
                'document_type_id' => $type->id,
                'name' => 'Template Surat Pesanan Reguler',
                'template_key' => 'test-surat-pesanan-reguler',
                'category' => 'procurement',
                'paper_size' => 'A4',
                'is_active' => '1',
                'is_default' => '1',
                'mapping' => '{"invoice_number":"B12"}',
                'file' => UploadedFile::fake()->create('template-sp.xlsx', 12, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.is_active', true);

        $template = DocumentTemplate::query()->where('template_key', 'test-surat-pesanan-reguler')->firstOrFail();
        $this->assertDatabaseHas('document_templates', [
            'document_type_id' => $type->id,
            'template_key' => 'test-surat-pesanan-reguler',
            'version' => 1,
            'is_active' => true,
        ]);
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('document-templates.download', $template))
            ->assertOk();
    }

    public function test_document_template_new_upload_deactivates_previous_version_and_preview_pdf_works(): void
    {
        $actor = $this->superAdmin();
        $this->actingAs($actor)->withSession(['auth_last_activity' => now()->timestamp])->get(route('document-templates.index'));
        $type = DocumentType::query()->where('code', 'supplier-return.letter')->firstOrFail();

        $this->uploadTemplate($actor, $type, 'test-surat-retur', 'Template Retur v1');
        $this->uploadTemplate($actor, $type, 'test-surat-retur', 'Template Retur v2');

        $this->assertDatabaseHas('document_templates', ['template_key' => 'test-surat-retur', 'version' => 1, 'is_active' => false]);
        $this->assertDatabaseHas('document_templates', ['template_key' => 'test-surat-retur', 'version' => 2, 'is_active' => true]);

        $latest = DocumentTemplate::query()->where('version', 2)->firstOrFail();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('document-templates.show', $latest))
            ->assertOk()
            ->assertJsonCount(2, 'data.history');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('document-templates.pdf', $latest))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    private function uploadTemplate(User $actor, DocumentType $type, string $key, string $name): void
    {
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->withHeaders(['Accept' => 'application/json'])
            ->post(route('document-templates.store'), [
                'document_type_id' => $type->id,
                'name' => $name,
                'template_key' => $key,
                'category' => 'returns',
                'is_active' => '1',
                'is_default' => '1',
                'file' => UploadedFile::fake()->create($key.'.xlsx', 12, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
            ])
            ->assertCreated();
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    protected function tearDown(): void
    {
        Storage::disk('local')->deleteDirectory('document-templates/procurement-letter-regular/test-surat-pesanan-reguler');
        Storage::disk('local')->deleteDirectory('document-templates/supplier-return-letter/test-surat-retur');

        parent::tearDown();
    }
}
