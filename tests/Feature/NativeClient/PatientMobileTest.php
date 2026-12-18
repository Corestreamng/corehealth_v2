<?php

namespace Tests\Feature\NativeClient;

use App\Models\ImagingServiceRequest;
use App\Models\LabServiceRequest;
use App\Models\Patient;
use App\Models\Product;
use App\Models\ProductRequest;
use App\Models\Service;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PatientMobileTest extends TestCase
{
    public function test_patient_app_only_sees_approved_results_and_active_prescriptions(): void
    {
        $patient = Patient::query()->whereHas('user')->first();
        $service = Service::query()->first();
        $product = Product::withoutGlobalScope('active')->first();
        $this->assertNotNull($patient);
        $this->assertNotNull($service);
        $this->assertNotNull($product);

        $user = User::find($patient->user_id);
        $this->assertNotNull($user);
        Sanctum::actingAs($user);

        // Unapproved lab (status 5) must NOT expose result body to patient
        $pendingLab = LabServiceRequest::create([
            'patient_id' => $patient->id,
            'service_id' => $service->id,
            'status' => 5,
            'result' => '<p>UNAPPROVED DRAFT LAB</p>',
            'result_date' => now(),
        ]);

        // Approved lab (status 4) MUST expose result + status_label Results Ready
        $approvedLab = LabServiceRequest::create([
            'patient_id' => $patient->id,
            'service_id' => $service->id,
            'status' => 4,
            'result' => '<p>APPROVED LAB OK</p>',
            'result_date' => now(),
        ]);

        // Rejected imaging (status 6) must hide draft result and show status_label Rejected
        $rejectedImg = ImagingServiceRequest::create([
            'patient_id' => $patient->id,
            'service_id' => $service->id,
            'status' => 6,
            'result' => '<p>DRAFT REJECTED IMAGING</p>',
            'rejection_reason' => 'Blurry scan',
        ]);

        $dismissedRx = ProductRequest::create([
            'patient_id' => $patient->id,
            'product_id' => $product->id,
            'status' => 0,
            'dose' => '500mg',
            'qty' => 1,
        ]);

        $activeRx = ProductRequest::create([
            'patient_id' => $patient->id,
            'product_id' => $product->id,
            'status' => 1,
            'dose' => '500mg TDS',
            'qty' => 10,
        ]);

        $labsRes = $this->getJson('/api/mobile/patient/lab-results?per_page=100')->assertStatus(200);
        $labs = collect($labsRes->json('data'));
        $pLab = $labs->firstWhere('id', $pendingLab->id);
        $aLab = $labs->firstWhere('id', $approvedLab->id);
        $this->assertNotNull($pLab);
        $this->assertSame('Pending Approval', $pLab['status_label']);
        $this->assertNull($pLab['result']);
        $this->assertNotNull($aLab);
        $this->assertSame('Results Ready', $aLab['status_label']);
        $this->assertSame('<p>APPROVED LAB OK</p>', $aLab['result']);

        $imgRes = $this->getJson('/api/mobile/patient/imaging-results?per_page=100')->assertStatus(200);
        $imgs = collect($imgRes->json('data'));
        $rImg = $imgs->firstWhere('id', $rejectedImg->id);
        $this->assertNotNull($rImg);
        $this->assertSame('Rejected', $rImg['status_label']);
        $this->assertNull($rImg['result']);
        $this->assertSame('Blurry scan', $rImg['rejection_reason']);

        $rxRes = $this->getJson('/api/mobile/patient/prescriptions?per_page=100')->assertStatus(200);
        $rxs = collect($rxRes->json('data'));
        $this->assertNull($rxs->firstWhere('id', $dismissedRx->id));
        $foundActiveRx = $rxs->firstWhere('id', $activeRx->id);
        $this->assertNotNull($foundActiveRx);
        $this->assertSame('Prescribed', $foundActiveRx['status_label']);
    }
}
