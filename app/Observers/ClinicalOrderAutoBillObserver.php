<?php

namespace App\Observers;

use App\Models\ImagingServiceRequest;
use App\Models\LabServiceRequest;
use App\Models\ProductRequest;
use App\Services\ClinicalOrderBillingService;
use Illuminate\Support\Facades\Auth;

/**
 * When Hospital Config switches a department's "requires billing" off, every new order for it
 * (doctor, nurse, midwife, reception, emergency, procedure, interop, mobile) is billed the moment it
 * is created and skips the billing queue. Prescriptions are billed only when the prescriber set the
 * quantity (ProductRequest::$qtyFromPrescriber). See ClinicalOrderBillingService.
 */
class ClinicalOrderAutoBillObserver
{
    public function created(LabServiceRequest|ImagingServiceRequest|ProductRequest $order): void
    {
        $fromPrescriber = $order instanceof ProductRequest ? (bool) $order->qtyFromPrescriber : false;

        app(ClinicalOrderBillingService::class)->autoBillIfBillingOff($order, Auth::id(), $fromPrescriber);
    }
}
