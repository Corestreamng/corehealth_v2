<?php

namespace Tests\Feature\Services;

use App\Models\ImagingServiceRequest;
use App\Models\LabServiceRequest;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Models\V1ResultTemplate;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceAndV1ResultTemplateTest extends TestCase
{
    protected function actingAsSuperAdmin(): User
    {
        $user = User::whereHas('roles', fn ($q) => $q->where('name', 'SUPERADMIN'))->first()
            ?? User::factory()->create(['status' => 1, 'is_admin' => 1]);

        if (!$user->hasRole('SUPERADMIN')) {
            $role = Role::where('name', 'SUPERADMIN')->where('guard_name', 'web')->first();
            if ($role) {
                $user->assignRole($role);
            }
        }

        $this->actingAs($user);

        return $user;
    }

    public function test_v1_result_template_edit_and_toggle_take_effect_in_lab_and_imaging_endpoints(): void
    {
        $user = $this->actingAsSuperAdmin();

        $this->get(route('v1-result-templates.index'))->assertStatus(200);

        $template = V1ResultTemplate::create([
            'name' => 'Initial Doppler Report ' . uniqid(),
            'description' => 'Initial description',
            'content' => '<table class="table table-bordered"><tr><td>Initial Content</td></tr></table>',
            'category' => 'Ultrasound',
            'template_type' => 'imaging',
            'sort_order' => 1,
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        // Edit via admin endpoint including clearing category/description to empty strings
        $updatedContent = '<table class="table table-bordered"><tr><td>Updated Doppler Findings</td></tr></table>';
        $this->putJson(route('v1-result-templates.update', $template->id), [
            'name' => 'Updated Both Report',
            'description' => '',
            'content' => $updatedContent,
            'category' => '',
            'template_type' => 'both',
            'sort_order' => '',
            'is_active' => 1,
        ])->assertStatus(200)->assertJson(['success' => true]);

        // Both Lab and Imaging result windows query this endpoint when modal opens
        foreach (['lab', 'imaging'] as $context) {
            $listResponse = $this->getJson(route('v1-result-templates.list', ['type' => $context]))
                ->assertStatus(200)
                ->assertJson(['success' => true]);

            $found = collect($listResponse->json('groups'))
                ->flatMap(fn ($group) => $group['templates'])
                ->firstWhere('id', $template->id);

            $this->assertNotNull($found, "Updated 'both' template should appear in {$context} context.");
            $this->assertSame('Updated Both Report', $found['name']);
            $this->assertSame($updatedContent, $found['content']);
        }

        // Toggling inactive immediately hides it from both contexts
        $this->postJson(route('v1-result-templates.toggle', $template->id))
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        foreach (['lab', 'imaging'] as $context) {
            $listResponse = $this->getJson(route('v1-result-templates.list', ['type' => $context]))
                ->assertStatus(200);

            $found = collect($listResponse->json('groups'))
                ->flatMap(fn ($group) => $group['templates'])
                ->firstWhere('id', $template->id);

            $this->assertNull($found, "Deactivated template should disappear from {$context} context.");
        }
        // DataTable endpoint renders cleanly including Linked Services column
        $this->getJson(route('v1-result-templates.data'))
            ->assertStatus(200)
            ->assertJsonStructure(['data']);
    }

    public function test_build_template_supports_both_v1_and_v2_and_v1_syncs_strictly_from_source_of_truth(): void
    {
        $user = $this->actingAsSuperAdmin();
        $patient = Patient::first() ?? Patient::factory()->create();

        // Pick or create a Lab service (category_id = 2) and Imaging service (category_id = 6)
        $labService = Service::where('category_id', 2)->first() ?? Service::create([
            'user_id' => $user->id,
            'category_id' => 2,
            'service_name' => 'Test Lab Panel',
            'service_code' => 'TLAB' . mt_rand(100, 999),
            'price_assign' => 1,
            'status' => 1,
        ]);

        $imagingService = Service::where('category_id', 6)->find(801)
            ?? Service::where('category_id', 6)->first()
            ?? Service::create([
                'user_id' => $user->id,
                'category_id' => 6,
                'service_name' => 'DOPPLER - UltraSound Test',
                'service_code' => 'TIMG' . mt_rand(100, 999),
                'price_assign' => 1,
                'status' => 1,
            ]);

        $labRequest = LabServiceRequest::create([
            'service_id' => $labService->id,
            'patient_id' => $patient->id,
            'doctor_id' => $user->id,
            'status' => 3,
        ]);

        $imagingRequest = ImagingServiceRequest::create([
            'service_id' => $imagingService->id,
            'patient_id' => $patient->id,
            'doctor_id' => $user->id,
            'status' => 3,
        ]);

        // 1. Page renders for Imaging showing linked V1 selector + V2 builder and NO row-level HTML editor
        $this->get(route('services.build-template', $imagingService->id))
            ->assertStatus(200)
            ->assertSee('V1 Template (Linked Source of Truth)', false)
            ->assertSee('Linked V1 Result Template', false)
            ->assertSee('V2 Template (Structured Parameters)', false)
            ->assertSee('Default Result Entry Mode', false)
            ->assertDontSee('name="template_v1"', false);

        // 2. Direct edits to services.template (without a link) or raw template_v1 POSTs are stripped/ignored
        $imagingService->v1_result_template_id = null;
        $imagingService->template = '<p>Unlinked direct HTML hack</p>';
        $imagingService->save();
        $this->assertNull($imagingService->fresh()->template);

        $this->postJson(route('services.save-template', $imagingService->id), [
            'template_v1' => '<p>Bypass HTML</p>',
            'v1_result_template_id' => null,
            'template_v2' => null,
            'default_version' => 1,
        ])->assertStatus(200)->assertJson([
            'success' => true,
            'has_v1' => false,
            'has_v2' => false,
        ]);
        $this->assertNull($imagingService->fresh()->template);

        // 3. Link a central V1ResultTemplate -> services.template auto-syncs & Imaging modal receives it
        $v1HtmlV1 = '<table class="table table-bordered"><tbody><tr><td>Doppler Flow</td><td>Initial</td></tr></tbody></table>';
        $imgTemplate = V1ResultTemplate::create([
            'name' => 'Test Doppler Master ' . uniqid(),
            'description' => 'Linked source of truth',
            'content' => $v1HtmlV1,
            'category' => 'Ultrasound',
            'template_type' => 'imaging',
            'sort_order' => 1,
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $this->postJson(route('services.save-template', $imagingService->id), [
            'v1_result_template_id' => $imgTemplate->id,
            'template_v2' => null,
            'default_version' => 1,
        ])->assertStatus(200)->assertJson([
            'success' => true,
            'v1_result_template_id' => $imgTemplate->id,
            'has_v1' => true,
            'has_v2' => false,
            'default_version' => 1,
        ]);

        $this->assertSame($v1HtmlV1, $imagingService->fresh()->template);

        $imgFetch = $this->getJson("/imaging-workbench/imaging-service-requests/{$imagingRequest->id}")
            ->assertStatus(200);
        $this->assertSame(1, $imgFetch->json('service.template_version'));
        $this->assertSame($v1HtmlV1, $imgFetch->json('service.template_body'));
        $this->assertNull($imgFetch->json('service.template_structure'));

        // Even while linked, direct model writes to services.template snap right back to V1ResultTemplate
        $imagingService = $imagingService->fresh();
        $imagingService->template = '<p>Drifted Row HTML</p>';
        $imagingService->save();
        $this->assertSame($v1HtmlV1, $imagingService->fresh()->template);

        // 4. Editing the template at /v1-result-templates/manage immediately propagates to linked service & result modal
        $v1HtmlUpdated = '<table class="table table-bordered"><tbody><tr><td>Doppler Flow</td><td>Updated From Manage</td></tr></tbody></table>';
        $this->putJson(route('v1-result-templates.update', $imgTemplate->id), [
            'name' => $imgTemplate->name,
            'description' => 'Updated master',
            'content' => $v1HtmlUpdated,
            'category' => 'Ultrasound',
            'template_type' => 'imaging',
            'sort_order' => 1,
            'is_active' => 1,
        ])->assertStatus(200)->assertJson([
            'success' => true,
            'synced_services_count' => 1,
        ]);

        $this->assertSame($v1HtmlUpdated, $imagingService->fresh()->template);
        $imgFetchAfterEdit = $this->getJson("/imaging-workbench/imaging-service-requests/{$imagingRequest->id}")
            ->assertStatus(200);
        $this->assertSame($v1HtmlUpdated, $imgFetchAfterEdit->json('service.template_body'));

        // Toggling inactive clears synced template on linked services; toggling active restores it
        $this->postJson(route('v1-result-templates.toggle', $imgTemplate->id))
            ->assertStatus(200)
            ->assertJson(['success' => true, 'synced_services_count' => 1]);
        $this->assertNull($imagingService->fresh()->template);

        $this->postJson(route('v1-result-templates.toggle', $imgTemplate->id))
            ->assertStatus(200)
            ->assertJson(['success' => true, 'synced_services_count' => 1]);
        $this->assertSame($v1HtmlUpdated, $imagingService->fresh()->template);

        // 5. Save BOTH linked V1 and V2 with default_version = 1 on Lab service -> Lab window opens V1 by default while providing V2 structure
        $labV1Html = '<p><strong>Lab V1 Body</strong></p>';
        $labMaster = V1ResultTemplate::create([
            'name' => 'Test Lab Master ' . uniqid(),
            'description' => 'Lab dual template',
            'content' => $labV1Html,
            'category' => 'Hematology',
            'template_type' => 'lab',
            'sort_order' => 1,
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $v2Payload = [
            'template_name' => 'Dual Panel',
            'parameters' => [
                [
                    'id' => 'param_1',
                    'name' => 'Hemoglobin',
                    'code' => 'HGB',
                    'type' => 'float',
                    'unit' => 'g/dL',
                    'required' => true,
                    'show_in_report' => true,
                    'order' => 1,
                    'reference_range' => ['min' => 12.0, 'max' => 16.5],
                ],
            ],
        ];

        $this->postJson(route('services.save-template', $labService->id), [
            'v1_result_template_id' => $labMaster->id,
            'template_v2' => $v2Payload,
            'default_version' => 1,
        ])->assertStatus(200)->assertJson([
            'success' => true,
            'v1_result_template_id' => $labMaster->id,
            'has_v1' => true,
            'has_v2' => true,
            'default_version' => 1,
        ]);

        $labFetch = $this->getJson("/lab-workbench/lab-service-requests/{$labRequest->id}")
            ->assertStatus(200);
        $this->assertSame(1, $labFetch->json('service.template_version'));
        $this->assertSame($labV1Html, $labFetch->json('service.template_body'));
        $this->assertSame('Dual Panel', $labFetch->json('service.template_structure.template_name'));
        $this->assertTrue($labFetch->json('service.has_v1_template'));
        $this->assertTrue($labFetch->json('service.has_v2_template'));

        // 6. Switch default_version to 2 -> Lab window defaults to V2 while retaining linked V1 body for toggle switching
        $this->postJson(route('services.save-template', $labService->id), [
            'v1_result_template_id' => $labMaster->id,
            'template_v2' => $v2Payload,
            'default_version' => 2,
        ])->assertStatus(200)->assertJson([
            'success' => true,
            'default_version' => 2,
        ]);

        $labFetchV2 = $this->getJson("/lab-workbench/lab-service-requests/{$labRequest->id}")
            ->assertStatus(200);
        $this->assertSame(2, $labFetchV2->json('service.template_version'));
        $this->assertSame($labV1Html, $labFetchV2->json('service.template_body'));

        // 7. Services list reflects V1 + V2 badge
        $listRes = $this->getJson(route('services-list', ['category' => 2]))->assertStatus(200);
        $serviceRow = collect($listRes->json('data'))->firstWhere('id', $labService->id);
        if ($serviceRow) {
            $this->assertStringContainsString('V1 + V2 Template', $serviceRow['service_info']);
        }
    }

    public function test_sync_service_result_template_links_command_matches_legacy_services_by_name(): void
    {
        $user = $this->actingAsSuperAdmin();
        $uniqueName = 'Unique Cardiac Echo ' . uniqid();
        $editedMasterHtml = '<p><strong>CARDIAC ECHO REPORT</strong> - Updated in V1 Manage</p>';

        $master = V1ResultTemplate::create([
            'name' => $uniqueName,
            'description' => 'Echo report template',
            'content' => $editedMasterHtml,
            'category' => 'Ultrasound',
            'template_type' => 'imaging',
            'sort_order' => 1,
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $service = Service::create([
            'user_id' => $user->id,
            'category_id' => 6,
            'service_name' => $uniqueName,
            'service_code' => 'ECHO' . mt_rand(100, 999),
            'price_assign' => 1,
            'status' => 1,
        ]);

        // Simulate legacy pre-migration dumped HTML on services.template with no link yet
        DB::table('services')->where('id', $service->id)->update([
            'v1_result_template_id' => null,
            'template' => '<p>Old Dumped HTML before /v1-result-templates/manage edit</p>',
        ]);

        $this->artisan('templates:sync-service-links')->assertExitCode(0);

        $synced = $service->fresh();
        $this->assertSame($master->id, (int) $synced->v1_result_template_id);
        $this->assertSame($editedMasterHtml, $synced->template);
    }

    public function test_lab_and_imaging_workbenches_include_live_v1_template_and_bulk_scripts(): void
    {
        $this->actingAsSuperAdmin();

        $labHtml = $this->get(route('lab.workbench'))->assertStatus(200)->getContent();
        $this->assertStringNotContainsString('if (_v1TemplatesLoaded) return;', $labHtml);
        $this->assertStringNotContainsString('if (_bulkV1TemplatesLoaded) return;', $labHtml);

        $imagingHtml = $this->get(route('imaging.workbench'))->assertStatus(200)->getContent();
        $this->assertStringNotContainsString('if (_v1TemplatesLoaded) return;', $imagingHtml);
        $this->assertStringContainsString('openBulkResultEntry', $imagingHtml);
        $this->assertStringContainsString('?type=imaging', $imagingHtml);
    }

    /**
     * The migration's backfill: a service still holding an old copy of a template gets the version
     * edited at /v1-result-templates/manage, and is linked so later edits keep reaching it.
     */
    public function test_migration_backfill_uses_the_version_edited_in_manage(): void
    {
        $user = $this->actingAsSuperAdmin();
        $name = 'Zz Migration Lipid Profile ' . uniqid();
        $edited = '<table class="table"><tr><td>Lipid profile (edited in manage)</td></tr></table>';

        $master = V1ResultTemplate::create([
            'name' => $name, 'description' => 'Lipids', 'content' => $edited, 'category' => 'Chemistry',
            'template_type' => 'lab', 'sort_order' => 1, 'is_active' => true, 'created_by' => $user->id,
        ]);
        $service = Service::create([
            'user_id' => $user->id, 'category_id' => 2, 'service_name' => $name,
            'service_code' => 'LIP' . mt_rand(100, 999), 'price_assign' => 1, 'status' => 1,
        ]);
        DB::table('services')->where('id', $service->id)->update([
            'v1_result_template_id' => null,
            'template' => '<table class="table"><tr><td>Lipid profile (old copy)</td></tr></table>',
        ]);

        $migration = require database_path('migrations/2026_12_03_000002_add_v1_result_template_id_to_services_table.php');
        $migration->up();

        $service = $service->fresh();
        $this->assertSame($master->id, (int) $service->v1_result_template_id);
        $this->assertSame($edited, $service->template);

        // and an edit made afterwards at /v1-result-templates/manage reaches the row
        $this->putJson(route('v1-result-templates.update', $master->id), [
            'name' => $name, 'description' => 'Lipids', 'content' => '<p>Lipids v2</p>',
            'category' => 'Chemistry', 'template_type' => 'lab', 'sort_order' => 1, 'is_active' => 1,
        ])->assertOk();
        $this->assertSame('<p>Lipids v2</p>', $service->fresh()->template);
    }

    /**
     * A legacy template that matched no shared template is kept (unused) when the service is saved for
     * another reason, so the sync command can still link it later; it cannot be edited directly.
     */
    public function test_an_unlinked_legacy_template_survives_unrelated_saves(): void
    {
        $user = $this->actingAsSuperAdmin();
        $legacy = '<p>Legacy HTML no shared template matches</p>';
        $service = Service::create([
            'user_id' => $user->id, 'category_id' => 2, 'service_name' => 'Zz Unmatched ' . uniqid(),
            'service_code' => 'UNM' . mt_rand(100, 999), 'price_assign' => 1, 'status' => 1,
        ]);
        DB::table('services')->where('id', $service->id)->update(['v1_result_template_id' => null, 'template' => $legacy]);

        $service = $service->fresh();
        $service->service_name = $service->service_name . ' renamed';
        $service->save();
        $this->assertSame($legacy, $service->fresh()->template, 'An unrelated save keeps the legacy HTML');
        $this->assertSame('', $service->fresh()->resolveV1TemplateHtml(), 'Result entry does not use unlinked HTML');

        $service->template = '<p>typed directly</p>';
        $service->save();
        $this->assertSame($legacy, $service->fresh()->template, 'Row-level HTML cannot be edited directly');

        // Linking then unlinking on purpose clears it
        $shared = V1ResultTemplate::create([
            'name' => 'Zz Shared ' . uniqid(), 'description' => '', 'content' => '<p>Shared</p>', 'category' => 'General',
            'template_type' => 'lab', 'sort_order' => 1, 'is_active' => true, 'created_by' => $user->id,
        ]);
        $service->v1_result_template_id = $shared->id;
        $service->save();
        $this->assertSame('<p>Shared</p>', $service->fresh()->template);
        $service->v1_result_template_id = null;
        $service->save();
        $this->assertNull($service->fresh()->template);
    }
}
