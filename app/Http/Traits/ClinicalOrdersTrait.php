<?php

namespace App\Http\Traits;

use App\Helpers\HmoHelper;
use App\Models\AdmissionRequest;
use App\Models\Encounter;
use App\Models\ImagingServiceRequest;
use App\Models\LabServiceRequest;
use App\Models\Patient;
use App\Models\Procedure;
use App\Models\Product;
use App\Models\ProductOrServiceRequest;
use App\Models\ProductRequest;
use App\Models\Service;
use App\Models\ServicePrice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

trait ClinicalOrdersTrait
{
    /* ═══════════════════════════════════════════
       LABORATORY (LabServiceRequest model)
       ═══════════════════════════════════════════ */

    /**
     * Create a single lab service request.
     *
     * @param int         $serviceId    services.id
     * @param string|null $note         clinical note
     * @param int         $patientId    patients.id
     * @param int|null    $encounterId  encounters.id (null for nurse)
     * @param array       $extra        Extra fields (service_request_id, status, etc)
     * @return LabServiceRequest
     */
    protected function addSingleLab($serviceId, ?string $note, int $patientId, ?int $encounterId, array $extra = []): LabServiceRequest
    {
        $lab = new LabServiceRequest();
        if (strpos((string)$serviceId, 'FF_') === 0) {
            $lab->is_free_form = true;
            $lab->free_form_name = substr((string)$serviceId, 3);
            $lab->service_id = null;
        } else {
            $lab->service_id = $serviceId;
        }
        $lab->note = $note;
        $lab->patient_id = $patientId;
        $lab->encounter_id = $encounterId; // null for nurse
        $lab->doctor_id = Auth::id();

        if (isset($extra['service_request_id'])) {
            $lab->service_request_id = $extra['service_request_id'];
        }
        if (isset($extra['status'])) {
            $lab->status = $extra['status'];
        }
        if (isset($extra['billed_by'])) {
            $lab->billed_by = $extra['billed_by'];
        }
        if (isset($extra['billed_date'])) {
            $lab->billed_date = $extra['billed_date'];
        }
        if (isset($extra['treatment_plan_id'])) {
            $lab->treatment_plan_id = $extra['treatment_plan_id'];
            $lab->treatment_plan_name = $extra['treatment_plan_name'] ?? null;
        }

        $lab->save();

        // Billed here already when "Lab requests require billing" is off (ClinicalOrderAutoBillObserver).
        return $lab->refresh();
    }

    /**
     * Update a single lab's clinical note (debounced auto-save).
     */
    protected function updateSingleLabNote(int $id, ?string $note): LabServiceRequest
    {
        $lab = LabServiceRequest::findOrFail($id);
        $lab->note = $note;
        $lab->save();

        return $lab;
    }

    /**
     * Remove a single lab service request (validated + soft-delete with audit).
     *
     * @param int         $id
     * @param string|null $reason  Optional deletion reason
     * @throws \RuntimeException when deletion is not allowed
     */
    protected function removeSingleLab(int $id, ?string $reason = null): void
    {
        $lab = LabServiceRequest::findOrFail($id);
        $check = $this->canDeleteClinicalRequest('lab', $lab);

        if (!$check['allowed']) {
            throw new \RuntimeException($check['reason']);
        }

        if ($lab->service_request_id) {
            $posr = ProductOrServiceRequest::find($lab->service_request_id);
            if ($posr && $posr->is_bundle_item) {
                $this->removeServiceComboItem($posr->id, $reason);

                return;
            }
        }

        $lab->deleted_by = Auth::id();
        $lab->deletion_reason = $reason ?? 'Removed by requester';
        $lab->save();
        $lab->delete();
    }

    /* ═══════════════════════════════════════════
       IMAGING  (ImagingServiceRequest model)
       ═══════════════════════════════════════════ */

    /**
     * Create a single imaging service request.
     *
     * @param int         $serviceId    services.id
     * @param string|null $note         clinical note
     * @param int         $patientId    patients.id
     * @param int|null    $encounterId  encounters.id (null for nurse)
     * @param array       $extra        Extra fields
     * @return ImagingServiceRequest
     */
    protected function addSingleImaging($serviceId, ?string $note, int $patientId, ?int $encounterId, array $extra = []): ImagingServiceRequest
    {
        $imaging = new ImagingServiceRequest();
        if (strpos((string)$serviceId, 'FF_') === 0) {
            $imaging->is_free_form = true;
            $imaging->free_form_name = substr((string)$serviceId, 3);
            $imaging->service_id = null;
        } else {
            $imaging->service_id = $serviceId;
        }
        $imaging->note = $note;
        $imaging->patient_id = $patientId;
        $imaging->encounter_id = $encounterId;
        $imaging->doctor_id = Auth::id();

        if (isset($extra['service_request_id'])) {
            $imaging->service_request_id = $extra['service_request_id'];
        }
        if (isset($extra['status'])) {
            $imaging->status = $extra['status'];
        }
        if (isset($extra['billed_by'])) {
            $imaging->billed_by = $extra['billed_by'];
        }
        if (isset($extra['billed_date'])) {
            $imaging->billed_date = $extra['billed_date'];
        }
        if (isset($extra['treatment_plan_id'])) {
            $imaging->treatment_plan_id = $extra['treatment_plan_id'];
            $imaging->treatment_plan_name = $extra['treatment_plan_name'] ?? null;
        }

        $imaging->save();

        // Billed here already when "Imaging requests require billing" is off (ClinicalOrderAutoBillObserver).
        return $imaging->refresh();
    }

    /**
     * Update a single imaging's clinical note (debounced auto-save).
     */
    protected function updateSingleImagingNote(int $id, ?string $note): ImagingServiceRequest
    {
        $imaging = ImagingServiceRequest::findOrFail($id);
        $imaging->note = $note;
        $imaging->save();

        return $imaging;
    }

    /**
     * Remove a single imaging service request (validated + soft-delete with audit).
     *
     * @param int         $id
     * @param string|null $reason  Optional deletion reason
     * @throws \RuntimeException when deletion is not allowed
     */
    protected function removeSingleImaging(int $id, ?string $reason = null): void
    {
        $imaging = ImagingServiceRequest::findOrFail($id);
        $check = $this->canDeleteClinicalRequest('imaging', $imaging);

        if (!$check['allowed']) {
            throw new \RuntimeException($check['reason']);
        }

        if ($imaging->service_request_id) {
            $posr = ProductOrServiceRequest::find($imaging->service_request_id);
            if ($posr && $posr->is_bundle_item) {
                $this->removeServiceComboItem($posr->id, $reason);

                return;
            }
        }

        $imaging->deleted_by = Auth::id();
        $imaging->deletion_reason = $reason ?? 'Removed by requester';
        $imaging->save();
        $imaging->delete();
    }

    /* ═══════════════════════════════════════════
       PRESCRIPTIONS  (ProductRequest model)
       ═══════════════════════════════════════════ */

    /**
     * Create a single prescription (product request).
     *
     * @param int         $productId    products.id
     * @param string      $dose         pipe-delimited dose or empty
     * @param int         $patientId    patients.id
     * @param int|null    $encounterId  encounters.id (null for nurse)
     * @param array       $extra        Extra fields
     * @return ProductRequest
     */
    protected function addSinglePrescription($productId, ?string $dose, int $patientId, ?int $encounterId, array $extra = []): ProductRequest
    {
        $presc = new ProductRequest();
        if (strpos((string)$productId, 'FF_') === 0) {
            $presc->is_free_form = true;
            $presc->free_form_name = substr((string)$productId, 3);
            $presc->product_id = null;
        } else {
            $presc->product_id = $productId;
        }
        $presc->dose = $dose ?? '';
        $presc->patient_id = $patientId;
        $presc->encounter_id = $encounterId;
        $presc->doctor_id = Auth::id();

        if (isset($extra['status'])) {
            $presc->status = $extra['status'];
        }
        if (isset($extra['billed_by'])) {
            $presc->billed_by = $extra['billed_by'];
        }
        if (isset($extra['billed_date'])) {
            $presc->billed_date = $extra['billed_date'];
        }
        if (isset($extra['product_request_id'])) {
            $presc->product_request_id = $extra['product_request_id'];
        }
        if (isset($extra['treatment_plan_id'])) {
            $presc->treatment_plan_id = $extra['treatment_plan_id'];
            $presc->treatment_plan_name = $extra['treatment_plan_name'] ?? null;
        }

        // Quantity set by the prescriber: a pack breakdown (preferred) or a plain base-unit qty.
        $presc->qtyFromPrescriber = $this->applyPrescribedQuantity($presc, $extra);

        // Billed on save when "Prescriptions require billing" is off (ClinicalOrderAutoBillObserver).
        $presc->save();

        return $presc->refresh();
    }

    /**
     * Hospital Config "Default Pharmacy Quantity to 1" (on unless explicitly switched off).
     * The dose string may carry a calculated Qty; the real dispense quantity defaults to 1
     * unless the prescriber or pharmacist explicitly sets packs/quantity.
     */
    protected function pharmacyDefaultQtyToOne(): bool
    {
        $value = appsettings('pharmacy_default_qty_to_one');

        return $value === null || $value === '' ? true : (bool) $value;
    }

    /**
     * With Hospital Config "Prescriptions require billing" off, the prescriber's quantity is what the
     * patient is billed for, so it is required — unless "Default Pharmacy Quantity to 1" supplies the
     * default real quantity of 1. Returns an error message, or null when the order may go ahead.
     */
    protected function missingPrescriberQuantity($productId, array $qtyInput): ?string
    {
        if ($this->pharmacyDefaultQtyToOne()) {
            return null;
        }
        if (\App\Services\ClinicalOrderBillingService::requiresBilling('pharmacy')) {
            return null;
        }
        if (strpos((string) $productId, 'FF_') === 0) {
            return null; // free-form items are not billed
        }
        $breakdown = $qtyInput['packaging_breakdown'] ?? null;
        if (is_string($breakdown)) {
            $breakdown = json_decode($breakdown, true);
        }
        if (is_array($breakdown) && \App\Services\ClinicalOrderBillingService::resolvePackQuantity($productId, $breakdown)) {
            return null;
        }
        if (isset($qtyInput['qty']) && is_numeric($qtyInput['qty']) && (float) $qtyInput['qty'] > 0) {
            return null;
        }

        return 'Set the quantity to dispense: prescriptions are billed when ordered.';
    }

    /**
     * Pick the prescriber's quantity fields out of request input (a Request or one row array).
     */
    protected function prescribedQuantityInput($source): array
    {
        $get = fn ($k) => is_array($source) ? ($source[$k] ?? null) : $source->input($k);
        $out = [];
        if ($get('packaging_breakdown') !== null && $get('packaging_breakdown') !== '') {
            $out['packaging_breakdown'] = $get('packaging_breakdown');
        }
        if ($get('qty') !== null && $get('qty') !== '') {
            $out['qty'] = $get('qty');
        }

        return $out;
    }

    /**
     * Set qty / packaging on a prescription from request data.
     * $extra['packaging_breakdown'] = [['packaging_id' => int|null, 'count' => n], ...] or $extra['qty'] (base units).
     * Returns true when the prescriber supplied a quantity (or the default-to-1 setting supplied one).
     */
    protected function applyPrescribedQuantity(ProductRequest $presc, array $extra): bool
    {
        if ($presc->is_free_form || !$presc->product_id) {
            return false;
        }
        $breakdown = $extra['packaging_breakdown'] ?? null;
        if (is_string($breakdown)) {
            $breakdown = json_decode($breakdown, true);
        }
        if (is_array($breakdown)) {
            $resolved = \App\Services\ClinicalOrderBillingService::resolvePackQuantity($presc->product_id, $breakdown);
            if ($resolved) {
                $presc->qty = $resolved['qty'];
                $presc->packaging_id = $resolved['packaging_id'];
                $presc->packaging_qty = $resolved['packaging_qty'];
                $presc->packaging_breakdown = $resolved['breakdown'];

                return true;
            }
        }
        if (isset($extra['qty']) && is_numeric($extra['qty']) && (float) $extra['qty'] > 0) {
            $presc->qty = (int) ceil((float) $extra['qty']);

            return true;
        }

        // Default Pharmacy Quantity to 1: the dose string may have calculated a Qty, but the real
        // dispense quantity starts at 1 until an explicit pack/unit quantity is supplied.
        if ($this->pharmacyDefaultQtyToOne()) {
            $presc->qty = 1;

            return true;
        }

        return false;
    }

    /**
     * Update a single prescription's dose (debounced auto-save).
     */
    protected function updateSinglePrescriptionDose(int $id, ?string $dose, array $qtyInput = []): ProductRequest
    {
        $presc = ProductRequest::findOrFail($id);
        $presc->dose = $dose ?? '';

        // Pack quantity from the prescriber (sent with the debounced dose save).
        $billing = app(\App\Services\ClinicalOrderBillingService::class);
        if (!empty($qtyInput) && $billing->quantityEditable($presc)) {
            $before = (int) $presc->qty;
            $hadQty = (bool) $presc->packaging_breakdown;
            $set = $this->applyPrescribedQuantity($presc, $qtyInput);
            $presc->save();
            if ($set) {
                if ((int) $presc->status === 1) {
                    // "Prescriptions require billing" off: the first quantity bills it (straight to Dispense)
                    $billing->autoBillIfBillingOff($presc, Auth::id(), true);
                } elseif ((int) $presc->status === 2 && ($before !== (int) $presc->qty || !$hadQty)) {
                    $billing->repriceUnpaidPrescription($presc);
                }
            }

            return $presc->refresh();
        }

        $presc->save();

        return $presc;
    }

    /**
     * Remove a single prescription (validated + soft-delete with audit).
     */
    protected function removeSinglePrescription(int $id, ?string $reason = null): void
    {
        $presc = ProductRequest::findOrFail($id);
        $check = $this->canDeleteClinicalRequest('prescription', $presc);

        if (!$check['allowed']) {
            throw new \RuntimeException($check['reason']);
        }

        if ($presc->product_request_id) {
            $posr = ProductOrServiceRequest::find($presc->product_request_id);
            if ($posr && $posr->is_bundle_item) {
                $this->removeServiceComboItem($posr->id, $reason);

                return;
            }
        }

        $presc->deleted_by = Auth::id();
        $presc->deletion_reason = $reason ?? 'Removed by requester';
        $presc->save();
        $presc->delete();
    }

    /* ═══════════════════════════════════════════
       PROCEDURES (Procedure model)
       ═══════════════════════════════════════════ */

    /**
     * Add a single procedure and its billing entry.
     *
     * @param array       $data
     * @param int         $patientId
     * @param int|null    $encounterId
     * @param int|null    $admissionRequestId
     * @param array       $extra        Extra billing fields (is_bundle_item, parent_id)
     * @return Procedure
     */
    protected function addSingleProcedure(array $data, int $patientId, ?int $encounterId, ?int $admissionRequestId = null, array $extra = []): Procedure
    {
        $serviceId = $data['service_id'];
        $isFreeForm = strpos((string)$serviceId, 'FF_') === 0;

        if ($isFreeForm) {
            $freeFormName = str_replace(' [Free-form]', '', substr((string)$serviceId, 3));

            $procedure = new Procedure();
            $procedure->is_free_form = true;
            $procedure->free_form_name = $freeFormName;
            $procedure->patient_id = $patientId;
            $procedure->encounter_id = $encounterId;
            $procedure->requested_by = \Illuminate\Support\Facades\Auth::id();
            $procedure->requested_on = now();
            $procedure->priority = $data['priority'] ?? 'routine';
            $procedure->procedure_status = Procedure::STATUS_REQUESTED;
            $procedure->pre_notes = $data['pre_notes'] ?? null;
            $procedure->pre_notes_by = !empty($data['pre_notes']) ? \Illuminate\Support\Facades\Auth::id() : null;

            if (!empty($data['scheduled_date'])) {
                $procedure->scheduled_date = $data['scheduled_date'];
                $procedure->procedure_status = Procedure::STATUS_SCHEDULED;
            }

            $procedure->save();

            // Skip billing entry for free form procedures
            return $procedure;
        }

        $service = Service::with('price', 'procedureDefinition')->find($serviceId);

        if (!$service) {
            throw new \InvalidArgumentException('Service not found: ' . $data['service_id']);
        }

        // 1. Create Procedure record
        $procedure = new Procedure();
        $procedure->service_id = $service->id;
        $procedure->patient_id = $patientId;
        $procedure->encounter_id = $encounterId;         // null for nurse
        $procedure->requested_by = Auth::id();
        $procedure->requested_on = now();
        $procedure->priority = $data['priority'] ?? 'routine';
        $procedure->procedure_status = Procedure::STATUS_REQUESTED;

        // Extract and decode prep details
        $prepDetails = $data['prep_details'] ?? ($extra['prep_details'] ?? null);
        if (is_string($prepDetails)) {
            $prepDetails = json_decode($prepDetails, true) ?: null;
        }
        $procedure->prep_details = $prepDetails;

        // Structured Pre-Op / Pre-Procedure Note Formatting
        $isSurgical = (bool) ($service->procedureDefinition?->is_surgical ?? false);
        $rawNotes = trim($data['pre_notes'] ?? '');

        if (!empty($prepDetails)) {
            $headerTitle = $isSurgical ? '[PRE-OPERATIVE PREPARATION]' : '[PROCEDURE PREPARATION]';
            $lines = [$headerTitle];
            if (!empty($prepDetails['npo_status'])) {
                $lines[] = '• Fasting (NPO): ' . ucwords(str_replace('_', ' ', $prepDetails['npo_status']));
            }
            if (!empty($prepDetails['anesthesia_type'])) {
                $lines[] = '• Anesthesia Plan: ' . ucwords(str_replace('_', ' ', $prepDetails['anesthesia_type']));
            }
            if (!empty($prepDetails['procedure_pack'])) {
                $lines[] = '• Procedure Pack: ' . ucwords(str_replace('_', ' ', $prepDetails['procedure_pack']));
            }
            if (!empty($prepDetails['consent_req'])) {
                $lines[] = '• Consent: ' . ucwords(str_replace('_', ' ', $prepDetails['consent_req']));
            }
            if (!empty($prepDetails['blood_required'])) {
                $lines[] = '• Blood Products: G&X Required (Blood on standby)';
            }
            if (!empty($prepDetails['observation_plan'])) {
                $lines[] = '• Observation: ' . ucwords(str_replace('_', ' ', $prepDetails['observation_plan']));
            }
            if (!empty($prepDetails['operating_room']) || !empty($data['operating_room'])) {
                $room = $data['operating_room'] ?? $prepDetails['operating_room'];
                $lines[] = ($isSurgical ? '• Theatre: ' : '• Room: ') . $room;
            }
            if (!empty($prepDetails['prep_notes'])) {
                $lines[] = '• Prep Instructions: ' . $prepDetails['prep_notes'];
            }
            if (!empty($rawNotes)) {
                $lines[] = '';
                $lines[] = '[CLINICAL INDICATIONS]';
                $lines[] = $rawNotes;
            }
            $procedure->pre_notes = implode("\n", $lines);
        } else {
            $procedure->pre_notes = $rawNotes ?: null;
        }

        $procedure->pre_notes_by = !empty($procedure->pre_notes) ? Auth::id() : null;

        if (!empty($data['scheduled_date'])) {
            $procedure->scheduled_date = $data['scheduled_date'];
            $procedure->procedure_status = Procedure::STATUS_SCHEDULED;
        }

        if (!empty($data['scheduled_time'])) {
            $procedure->scheduled_time = $data['scheduled_time'];
        }

        $room = $data['operating_room'] ?? ($prepDetails['operating_room'] ?? null);
        if (!empty($room)) {
            $procedure->operating_room = $room;
        }

        // Set consent status if specified
        if (!empty($prepDetails['consent_req'])) {
            if ($prepDetails['consent_req'] === 'already_signed') {
                $procedure->consent_status = Procedure::CONSENT_OBTAINED;
                $procedure->consent_marked_by = Auth::id();
                $procedure->consent_marked_at = now();
            } elseif ($prepDetails['consent_req'] === 'not_required') {
                $procedure->consent_status = Procedure::CONSENT_NOT_REQUIRED;
            } else {
                $procedure->consent_status = Procedure::CONSENT_PENDING;
            }
        }

        if ($service->procedureDefinition) {
            $procedure->procedure_definition_id = $service->procedureDefinition->id;
        }

        if (isset($extra['treatment_plan_id'])) {
            $procedure->treatment_plan_id = $extra['treatment_plan_id'];
            $procedure->treatment_plan_name = $extra['treatment_plan_name'] ?? null;
        }

        $procedure->save();

        // 2. Check if custom procedure pricing mode or deferred billing is active
        $appStatus = \App\Models\ApplicationStatu::first();
        $allowDoctorSetPrice = $appStatus && $appStatus->allow_doctor_set_procedure_price;
        $deferBilling = !empty($data['defer_billing']) || !empty($extra['defer_billing']);

        if ($allowDoctorSetPrice) {
            $hasExplicitCustomPrice = (isset($data['payable_amount']) && (float)$data['payable_amount'] > 0)
                || (isset($data['claims_amount']) && (float)$data['claims_amount'] > 0)
                || (isset($data['custom_price']) && (float)$data['custom_price'] > 0);

            if (!$hasExplicitCustomPrice || $deferBilling) {
                // Defer procedure base fee billing: procedure record exists, bill will be generated in Procedure Workbench
                return $procedure;
            }
        }

        $patient = Patient::find($patientId);

        // 3. Create billing entry (ProductOrServiceRequest)
        $billing = new ProductOrServiceRequest();
        $billing->type = 'service';
        $billing->service_id = $service->id;
        $billing->user_id = $patient->user_id;
        $billing->staff_user_id = Auth::id();
        $billing->created_by = Auth::id();
        $billing->order_date = now();

        if ($encounterId) {
            $billing->encounter_id = $encounterId;
            $billing->admission_request_id = $admissionRequestId;
        }

        if ($extra['is_bundle_item'] ?? false) {
            $billing->payable_amount = 0;
            $billing->claims_amount = 0;
            $billing->coverage_mode = $extra['coverage_mode'] ?? 'none';
            $billing->parent_id = $extra['parent_id'] ?? null;
            $billing->is_bundle_item = true;
        } elseif ($allowDoctorSetPrice && (isset($data['payable_amount']) || isset($data['claims_amount']) || isset($data['custom_price']))) {
            // Doctor/Surgeon custom pricing provided at booking
            $covMode = $data['coverage_mode'] ?? ($patient->hmo_id ? 'primary' : 'cash');
            $billing->coverage_mode = $covMode;
            $billing->payable_amount = isset($data['payable_amount']) ? (float)$data['payable_amount'] : (float)($data['custom_price'] ?? 0);
            $billing->claims_amount = isset($data['claims_amount']) ? (float)$data['claims_amount'] : 0;
            if ($covMode !== 'cash' && !\App\Helpers\HmoHelper::isPrivateHmo($patient->hmo_id)) {
                $billing->hmo_id = $patient->hmo_id;
                $billing->validation_status = ($covMode === 'express') ? 'approved' : 'pending';
                if (!empty($data['auth_code'])) {
                    $billing->auth_code = $data['auth_code'];
                }
            } else {
                $billing->coverage_mode = 'cash';
                $billing->hmo_id = null;
                $billing->validation_status = null;
                $billing->claims_amount = 0;
            }
        } else {
            // Standard billing pipeline
            $basePrice = optional($service->price)->sale_price ?? 0;
            $coverage = null;

            try {
                $coverage = HmoHelper::applyHmoTariff($patientId, null, $service->id);
            } catch (\Exception $e) {
                Log::warning('HmoHelper::applyHmoTariff failed: ' . $e->getMessage());
                $coverage = null;
            }

            if ($coverage) {
                $billing->payable_amount = $coverage['payable_amount'];
                $billing->claims_amount = $coverage['claims_amount'];
                $billing->coverage_mode = $coverage['coverage_mode'] ?? 'primary';
                $billing->hmo_id = $patient->hmo_id;
                $billing->validation_status = $coverage['validation_status'] ?? (($billing->coverage_mode === 'express') ? 'approved' : 'pending');
            } else {
                $billing->payable_amount = $basePrice;
                $billing->claims_amount = 0;
                $billing->coverage_mode = 'cash';
            }
        }

        $billing->save();

        // 4. Link billing to procedure
        $procedure->product_or_service_request_id = $billing->id;
        $procedure->billed_by = Auth::id();
        $procedure->billed_on = now();
        $procedure->save();

        return $procedure;
    }

    /**
     * Remove a single procedure + its billing entry (validated + soft-delete with audit).
     */
    protected function removeSingleProcedure(int $id, ?string $reason = null): void
    {
        $procedure = Procedure::findOrFail($id);
        $check = $this->canDeleteClinicalRequest('procedure', $procedure);

        if (!$check['allowed']) {
            throw new \RuntimeException($check['reason']);
        }

        if ($procedure->product_or_service_request_id) {
            $billing = ProductOrServiceRequest::find($procedure->product_or_service_request_id);
            if ($billing && $billing->is_bundle_item) {
                $this->removeServiceComboItem($billing->id, $reason);

                return;
            }
            if ($billing && !$billing->payment_id) {
                $billing->delete();
            }
        }

        $procedure->cancellation_reason = $reason ?? 'Removed by requester';
        $procedure->cancelled_by = Auth::id();
        $procedure->cancelled_at = now();
        $procedure->procedure_status = Procedure::STATUS_CANCELLED;
        $procedure->save();
        $procedure->delete();
    }

    /* ═══════════════════════════════════════════
       UTILITIES
       ═══════════════════════════════════════════ */

    /**
     * Check if a clinical request can be deleted.
     */
    protected function canDeleteClinicalRequest(string $type, $model): array
    {
        $editWindowMinutes = appsettings('note_edit_window', 30);
        $withinWindow = $model->created_at && now()->diffInMinutes($model->created_at) <= $editWindowMinutes;
        $isAuthor = Auth::id() == ($model->doctor_id ?? $model->requested_by);

        if (!$isAuthor) {
            return ['allowed' => false, 'reason' => 'You are not the author of this request.'];
        }

        if (!$withinWindow) {
            return ['allowed' => false, 'reason' => 'The edit/delete window has expired.'];
        }

        // Check if billed (except for procedures which have linked billing already, and unpaid combo items)
        if ($type !== 'procedure') {
            $isUnpaidCombo = false;
            $billingId = $model->service_request_id ?? $model->product_request_id ?? null;
            if ($billingId) {
                $posr = ProductOrServiceRequest::find($billingId);
                if ($posr && $posr->is_bundle_item && $posr->parent && empty($posr->parent->payment_id)) {
                    $isUnpaidCombo = true;
                }
            }
            if (!$isUnpaidCombo && ($model->service_request_id || $model->product_request_id || $model->billed_by)) {
                return ['allowed' => false, 'reason' => 'This request has already been billed.'];
            }
        } else {
            // For procedures, check if payment exists
            $billing = ProductOrServiceRequest::find($model->product_or_service_request_id);
            if ($billing && $billing->payment_id) {
                return ['allowed' => false, 'reason' => 'The billing entry for this procedure has been paid.'];
            }
        }

        return ['allowed' => true];
    }

    /* ═══════════════════════════════════════════
       NON-PHARMACOLOGICAL (NonPharmOrder model)
       ═══════════════════════════════════════════ */

    /**
     * Create a single non-pharmacological order.
     *
     * @param array       $data         Order data (category, instructions, etc.)
     * @param int         $patientId
     * @param int|null    $encounterId
     * @param array       $extra        Extra fields (treatment_plan_id, etc.)
     * @return \App\Models\NonPharmOrder
     */
    protected function addSingleNonPharm(array $data, int $patientId, ?int $encounterId, array $extra = []): \App\Models\NonPharmOrder
    {
        $order = new \App\Models\NonPharmOrder();
        $order->patient_id = $patientId;
        $order->encounter_id = $encounterId;
        $order->requested_by = Auth::id();
        $order->category = $data['category'] ?? 'general';
        $order->target_executor = $data['target_executor'] ?? 'nurse';
        $order->instructions = $data['instructions'] ?? null;
        $order->frequency = $data['frequency'] ?? null;
        $order->duration = $data['duration'] ?? null;
        $order->status = 'active';

        if (isset($extra['treatment_plan_id'])) {
            $order->treatment_plan_id = $extra['treatment_plan_id'];
            $order->treatment_plan_name = $extra['treatment_plan_name'] ?? null;
        }

        $order->save();

        return $order;
    }

    /* ═══════════════════════════════════════════
       REFERRALS (SpecialistReferral model)
       ═══════════════════════════════════════════ */

    /**
     * Create a single specialist referral.
     *
     * @param array       $data         Referral data
     * @param int         $patientId
     * @param int|null    $encounterId
     * @param array       $extra        Extra fields (treatment_plan_id, etc.)
     * @return \App\Models\SpecialistReferral
     */
    protected function addSingleReferral(array $data, int $patientId, ?int $encounterId, array $extra = []): \App\Models\SpecialistReferral
    {
        $referral = new \App\Models\SpecialistReferral();
        $referral->patient_id = $patientId;
        $referral->encounter_id = $encounterId;
        $referral->referring_doctor_id = Auth::id();
        $referral->referral_type = $data['referral_type'] ?? 'internal';
        $referral->reason = $data['reason'] ?? null;
        $referral->clinical_summary = $data['clinical_summary'] ?? null;
        $referral->urgency = $data['urgency'] ?? 'routine';
        $referral->status = 'pending';

        if (isset($data['target_specialization_id'])) {
            $referral->target_specialization_id = $data['target_specialization_id'];
        }

        if (isset($extra['treatment_plan_id'])) {
            $referral->treatment_plan_id = $extra['treatment_plan_id'];
            $referral->treatment_plan_name = $extra['treatment_plan_name'] ?? null;
        }

        $referral->save();

        return $referral;
    }

    /* ═══════════════════════════════════════════
       ADMISSIONS (AdmissionRequest model)
       ═══════════════════════════════════════════ */

    /**
     * Create a single admission request.
     *
     * @param array       $data         Admission data
     * @param int         $patientId
     * @param int|null    $encounterId
     * @param array       $extra        Extra fields (treatment_plan_id, etc.)
     * @return \App\Models\AdmissionRequest
     */
    protected function addSingleAdmission(array $data, int $patientId, ?int $encounterId, array $extra = []): \App\Models\AdmissionRequest
    {
        $admission = new \App\Models\AdmissionRequest();
        $admission->patient_id = $patientId;
        $admission->encounter_id = $encounterId;
        $admission->doctor_id = Auth::id();
        $admission->admission_reason = $data['admission_reason'] ?? null;
        $admission->note = $data['note'] ?? null;
        $admission->priority = $data['priority'] ?? 'routine';
        $admission->admission_status = \App\Models\AdmissionRequest::STATUS_PENDING_CHECKLIST;

        if (isset($extra['treatment_plan_id'])) {
            $admission->treatment_plan_id = $extra['treatment_plan_id'];
            $admission->treatment_plan_name = $extra['treatment_plan_name'] ?? null;
        }

        $admission->save();

        return $admission;
    }

    /* ═══════════════════════════════════════════
       TREATMENT PLAN APPLICATION
       ═══════════════════════════════════════════ */

    /**
     * Apply a treatment plan — creates orders from the plan's items and stamps
     * each created record with the plan's ID for traceability.
     *
     * @param \App\Models\TreatmentPlan|int $plan The plan (or its id)
     * @param array<int> $selectedItemIds When given, only these plan items are applied
     */
    protected function applyTreatmentPlan($plan, int $patientId, ?int $encounterId, array $selectedItemIds = []): \Illuminate\Support\Collection
    {
        $planId = $plan instanceof \App\Models\TreatmentPlan ? $plan->id : (int) $plan;
        $selected = array_map('intval', $selectedItemIds);

        return DB::transaction(function () use ($planId, $patientId, $encounterId, $selected) {
            $plan = \App\Models\TreatmentPlan::with('items')->findOrFail($planId);
            $planExtra = [
                'treatment_plan_id' => $plan->id,
                'treatment_plan_name' => $plan->name,
            ];

            $results = [
                'labs' => [],
                'imaging' => [],
                'prescriptions' => [],
                'procedures' => [],
                'non_pharm' => [],
                'referrals' => [],
                'admissions' => [],
            ];

            foreach ($plan->items as $item) {
                if (!empty($selected) && !in_array((int) $item->id, $selected, true)) {
                    continue;
                }

                switch ($item->item_type) {
                    case 'lab':
                        $results['labs'][] = $this->addSingleLab(
                            $item->reference_id,
                            $item->note,
                            $patientId,
                            $encounterId,
                            $planExtra
                        );

                        break;
                    case 'imaging':
                        $results['imaging'][] = $this->addSingleImaging(
                            $item->reference_id,
                            $item->note,
                            $patientId,
                            $encounterId,
                            $planExtra
                        );

                        break;
                    case 'medication':
                    case 'product':
                        $results['prescriptions'][] = $this->addSinglePrescription(
                            $item->reference_id,
                            $item->dose,
                            $patientId,
                            $encounterId,
                            $planExtra
                        );

                        break;
                    case 'procedure':
                        $results['procedures'][] = $this->addSingleProcedure([
                            'service_id' => $item->reference_id,
                            'priority' => $item->priority ?? 'routine',
                            'pre_notes' => $item->note,
                        ], $patientId, $encounterId, null, $planExtra);

                        break;
                    case 'non_pharm':
                        $results['non_pharm'][] = $this->addSingleNonPharm([
                            'instructions' => $item->note,
                            'category' => 'general',
                        ], $patientId, $encounterId, $planExtra);

                        break;
                    case 'referral':
                        $results['referrals'][] = $this->addSingleReferral([
                            'reason' => $item->note,
                        ], $patientId, $encounterId, $planExtra);

                        break;
                    case 'admission':
                        $results['admissions'][] = $this->addSingleAdmission([
                            'admission_reason' => $item->note,
                        ], $patientId, $encounterId, $planExtra);

                        break;
                    case 'encounter_note':
                        // Notes are associated at save-time via the notes widget,
                        // not created as new records.
                        break;
                }
            }

            return collect($results);
        });
    }

    /**
     * Get all items from a specific encounter, grouped by type.
     * Used for "Re-prescribe all from encounter" feature.
     *
     * @param int $encounterId
     * @return array  ['labs' => [...], 'imaging' => [...], 'prescriptions' => [...], 'procedures' => [...]]
     */
    protected function getEncounterItems(int $encounterId): array
    {
        $labs = LabServiceRequest::where('encounter_id', $encounterId)
            ->with('service:id,service_name,service_code')
            ->get(['id', 'service_id', 'note']);

        $imaging = ImagingServiceRequest::where('encounter_id', $encounterId)
            ->with('service:id,service_name,service_code')
            ->get(['id', 'service_id', 'note']);

        $prescriptions = ProductRequest::where('encounter_id', $encounterId)
            ->with('product:id,product_name')
            ->get(['id', 'product_id', 'dose']);

        $procedures = Procedure::where('encounter_id', $encounterId)
            ->get(['id', 'service_id', 'priority', 'pre_notes']);

        return [
            'labs' => $labs->map(fn ($l) => [
                'id' => $l->id,
                'service_id' => $l->service_id,
                'name' => optional($l->service)->service_name ?? 'Unknown',
                'note' => $l->note,
            ])->toArray(),
            'imaging' => $imaging->map(fn ($i) => [
                'id' => $i->id,
                'service_id' => $i->service_id,
                'name' => optional($i->service)->service_name ?? 'Unknown',
                'note' => $i->note,
            ])->toArray(),
            'prescriptions' => $prescriptions->map(fn ($p) => [
                'id' => $p->id,
                'product_id' => $p->product_id,
                'name' => optional($p->product)->product_name ?? 'Unknown',
                'dose' => $p->dose,
            ])->toArray(),
            'procedures' => $procedures->map(function ($proc) {
                $svc = Service::find($proc->service_id);

                return [
                    'id' => $proc->id,
                    'service_id' => $proc->service_id,
                    'name' => optional($svc)->service_name ?? 'Unknown',
                    'priority' => $proc->priority,
                    'note' => $proc->pre_notes,
                ];
            })->toArray(),
        ];
    }

    /**
     * Re-order items of an earlier encounter for the given patient (and encounter, when there is one).
     * Shared by the doctor, nursing and maternity "re-prescribe" actions.
     *
     * @param string $sourceType labs | imaging | prescriptions | procedures
     * @param array<int> $sourceIds Ids of the earlier requests
     * @param array<int|string,string> $adjustDoses Prescription id => dose to use instead of the original
     * @return \Illuminate\Support\Collection The newly created requests
     */
    protected function rePrescribeItems(string $sourceType, array $sourceIds, int $patientId, ?int $encounterId, array $adjustDoses = []): \Illuminate\Support\Collection
    {
        $created = collect();

        DB::transaction(function () use ($sourceType, $sourceIds, $patientId, $encounterId, $adjustDoses, &$created) {
            switch ($sourceType) {
                case 'labs':
                    foreach (LabServiceRequest::whereIn('id', $sourceIds)->get() as $src) {
                        $created->push($this->addSingleLab($src->service_id, $src->note, $patientId, $encounterId));
                    }

                    break;
                case 'imaging':
                    foreach (ImagingServiceRequest::whereIn('id', $sourceIds)->get() as $src) {
                        $created->push($this->addSingleImaging($src->service_id, $src->note, $patientId, $encounterId));
                    }

                    break;
                case 'prescriptions':
                    foreach (ProductRequest::whereIn('id', $sourceIds)->get() as $src) {
                        $dose = $adjustDoses[$src->id] ?? $src->dose;
                        $created->push($this->addSinglePrescription($src->product_id, $dose, $patientId, $encounterId));
                    }

                    break;
                case 'procedures':
                    foreach (Procedure::whereIn('id', $sourceIds)->get() as $src) {
                        $created->push($this->addSingleProcedure([
                            'service_id' => $src->service_id,
                            'priority' => $src->priority ?? 'routine',
                            'pre_notes' => $src->pre_notes,
                        ], $patientId, $encounterId));
                    }

                    break;
            }
        });

        return $created;
    }

    /**
     * Fetch the last N encounters for a patient.
     */
    protected function recentEncountersForPatient(int $patientId, int $limit = 5, ?int $exceptId = null): \Illuminate\Support\Collection
    {
        $encounters = Encounter::where('patient_id', $patientId)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();

        return $encounters->map(function ($enc) {
            return [
                'id' => $enc->id,
                'date' => $enc->created_at->format('d M Y, h:i A'),
                'doctor' => $enc->doctor_id ? userfullname($enc->doctor_id) : 'N/A',
                'lab_count' => LabServiceRequest::where('encounter_id', $enc->id)->count(),
                'imaging_count' => ImagingServiceRequest::where('encounter_id', $enc->id)->count(),
                'rx_count' => ProductRequest::where('encounter_id', $enc->id)->count(),
                'proc_count' => Procedure::where('encounter_id', $enc->id)->count(),
            ];
        });
    }

    /**
     * Apply a service combo.
     */
    protected function applyServiceCombo(Service $combo, int $patientId, ?int $encounterId, array $extra = []): array
    {
        return DB::transaction(function () use ($combo, $patientId, $encounterId, $extra) {
            $patient = Patient::findOrFail($patientId);
            $staffId = Auth::id();

            // 1. Create Parent Billing Request
            $parentRequest = new ProductOrServiceRequest();
            $parentRequest->user_id = $patient->user_id;
            $parentRequest->staff_user_id = $staffId;
            $parentRequest->created_by = $staffId;
            $parentRequest->service_id = $combo->id;
            $parentRequest->qty = 1;
            $parentRequest->encounter_id = $encounterId;
            $parentRequest->order_date = now();

            try {
                $hmoData = HmoHelper::applyHmoTariff($patientId, null, $combo->id);
                if ($hmoData) {
                    $parentRequest->payable_amount = $hmoData['payable_amount'];
                    $parentRequest->claims_amount = $hmoData['claims_amount'];
                    $parentRequest->coverage_mode = $hmoData['coverage_mode'];
                    $parentRequest->validation_status = $hmoData['validation_status'];
                }
            } catch (\Exception $e) {
                $price = ServicePrice::where('service_id', $combo->id)->value('sale_price') ?? 0;
                $parentRequest->payable_amount = $price;
                $parentRequest->coverage_mode = 'cash';
            }
            $parentRequest->save();

            $results = ['parent' => $parentRequest, 'items' => []];

            foreach ($combo->bundleItems as $bundleItem) {
                $childRequest = null;
                $clinicalRecord = null;

                if ($bundleItem->item_type === 'service') {
                    $service = Service::find($bundleItem->item_id);
                    if (!$service) {
                        continue;
                    }

                    $childRequest = new ProductOrServiceRequest();
                    $childRequest->user_id = $patient->user_id;
                    $childRequest->staff_user_id = $staffId;
                    $childRequest->created_by = $staffId;
                    $childRequest->service_id = $service->id;
                    $childRequest->qty = $bundleItem->qty;
                    $childRequest->encounter_id = $encounterId;
                    $childRequest->payable_amount = 0;
                    $childRequest->claims_amount = 0;
                    $childRequest->coverage_mode = $parentRequest->coverage_mode;
                    $childRequest->parent_id = $parentRequest->id;
                    $childRequest->is_bundle_item = true;
                    $childRequest->save();

                    if ($service->isLab()) {
                        $clinicalRecord = $this->addSingleLab($service->id, $bundleItem->note, $patientId, $encounterId, array_merge([
                            'service_request_id' => $childRequest->id,
                            'status' => 2,
                            'billed_by' => $staffId,
                            'billed_date' => now(),
                        ], $extra));
                    } elseif ($service->isImaging()) {
                        $clinicalRecord = $this->addSingleImaging($service->id, $bundleItem->note, $patientId, $encounterId, array_merge([
                            'service_request_id' => $childRequest->id,
                            'status' => 2,
                            'billed_by' => $staffId,
                            'billed_date' => now(),
                        ], $extra));
                    } elseif ($service->isProcedure()) {
                        $clinicalRecord = $this->addSingleProcedure([
                            'service_id' => $service->id,
                            'priority' => 'routine',
                            'pre_notes' => $bundleItem->note,
                        ], $patientId, $encounterId, null, array_merge([
                            'is_bundle_item' => true,
                            'parent_id' => $parentRequest->id,
                            'coverage_mode' => $parentRequest->coverage_mode,
                        ], $extra));
                    }
                } elseif ($bundleItem->item_type === 'product') {
                    $product = Product::find($bundleItem->item_id);
                    if (!$product) {
                        continue;
                    }

                    $childRequest = new ProductOrServiceRequest();
                    $childRequest->user_id = $patient->user_id;
                    $childRequest->staff_user_id = $staffId;
                    $childRequest->created_by = $staffId;
                    $childRequest->product_id = $product->id;
                    $childRequest->qty = $bundleItem->qty;
                    $childRequest->encounter_id = $encounterId;
                    $childRequest->payable_amount = 0;
                    $childRequest->claims_amount = 0;
                    $childRequest->coverage_mode = $parentRequest->coverage_mode;
                    $childRequest->parent_id = $parentRequest->id;
                    $childRequest->is_bundle_item = true;
                    $childRequest->save();

                    $clinicalRecord = $this->addSinglePrescription($product->id, $bundleItem->dose, $patientId, $encounterId, array_merge([
                        'status' => 2,
                        'billed_by' => $staffId,
                        'billed_date' => now(),
                        'product_request_id' => $childRequest->id,
                    ], $extra));
                }

                $results['items'][] = ['billing' => $childRequest, 'clinical' => $clinicalRecord];
            }

            return $results;
        });
    }

    /**
     * Remove a service combo (bundle) and mark items as removed
     * Only works if bundle hasn't been paid and items not delivered
     */
    protected function removeServiceCombo(int $parentRequestId): array
    {
        return DB::transaction(function () use ($parentRequestId) {
            $parent = ProductOrServiceRequest::findOrFail($parentRequestId);

            // Check if combo was already paid (payment_id not null means payment has been recorded)
            if ($parent->payment_id !== null) {
                return [
                    'success' => false,
                    'message' => 'Cannot remove paid combo. Contact billing for refund requests.',
                ];
            }

            $staffId = Auth::id();
            $removedAt = now();

            // Mark parent as removed
            $parent->update([
                'removed_by' => $staffId,
                'removed_at' => $removedAt,
            ]);

            $childIds = ProductOrServiceRequest::where('parent_id', $parent->id)->pluck('id');

            // Mark all child billing rows as removed
            $childCount = ProductOrServiceRequest::whereIn('id', $childIds)
                ->update([
                    'removed_by' => $staffId,
                    'removed_at' => $removedAt,
                ]);

            // Soft-delete linked clinical rows so they disappear from workbench/history tables
            if ($childIds->isNotEmpty()) {
                $deletionReason = 'Removed as part of combo removal';

                LabServiceRequest::whereIn('service_request_id', $childIds)
                    ->update(['deleted_by' => $staffId, 'deletion_reason' => $deletionReason]);
                LabServiceRequest::whereIn('service_request_id', $childIds)->delete();

                ImagingServiceRequest::whereIn('service_request_id', $childIds)
                    ->update(['deleted_by' => $staffId, 'deletion_reason' => $deletionReason]);
                ImagingServiceRequest::whereIn('service_request_id', $childIds)->delete();

                ProductRequest::whereIn('product_request_id', $childIds)
                    ->update(['deleted_by' => $staffId, 'deletion_reason' => $deletionReason]);
                ProductRequest::whereIn('product_request_id', $childIds)->delete();

                Procedure::whereIn('product_or_service_request_id', $childIds)
                    ->update(['cancelled_by' => $staffId, 'cancellation_reason' => $deletionReason, 'cancelled_at' => $removedAt]);
                Procedure::whereIn('product_or_service_request_id', $childIds)->delete();
            }

            return [
                'success' => true,
                'message' => "Combo removed successfully. {$childCount} items removed.",
                'parentRequestId' => $parent->id,
            ];
        });
    }

    /**
     * Remove an individual item from a service combo.
     *
     * @param int $childRequestId ID of child ProductOrServiceRequest
     * @param string|null $reason
     * @param int|null $userId
     * @return array
     */
    protected function removeServiceComboItem(int $childRequestId, ?string $reason = null, ?int $userId = null): array
    {
        return DB::transaction(function () use ($childRequestId, $reason, $userId) {
            $child = ProductOrServiceRequest::find($childRequestId);

            if (!$child) {
                return [
                    'success' => false,
                    'message' => 'Combo item request not found.',
                ];
            }

            if (!$child->parent_id || !$child->is_bundle_item) {
                return [
                    'success' => false,
                    'message' => 'The specified item is not part of a service combo.',
                ];
            }

            if ($child->removed_at !== null) {
                return [
                    'success' => false,
                    'message' => 'This combo item has already been removed.',
                ];
            }

            $parent = ProductOrServiceRequest::find($child->parent_id);
            if ($parent && $parent->payment_id !== null) {
                return [
                    'success' => false,
                    'message' => 'Cannot remove item: the combo has already been paid.',
                ];
            }

            // Check clinical fulfillment
            $lab = LabServiceRequest::where('service_request_id', $child->id)->first();
            if ($lab && ($lab->status > 2 || !empty($lab->result))) {
                return [
                    'success' => false,
                    'message' => 'Cannot remove item: Lab results have already been entered.',
                ];
            }

            $img = ImagingServiceRequest::where('service_request_id', $child->id)->first();
            if ($img && ($img->status > 2 || !empty($img->result))) {
                return [
                    'success' => false,
                    'message' => 'Cannot remove item: Imaging results have already been entered.',
                ];
            }

            $pr = ProductRequest::where('product_request_id', $child->id)->first();
            if ($pr && ($pr->status > 2 || $pr->dispensed == 1 || !empty($pr->dispensed_by))) {
                return [
                    'success' => false,
                    'message' => 'Cannot remove item: Medication has already been dispensed.',
                ];
            }

            $proc = Procedure::where('product_or_service_request_id', $child->id)->first();
            if ($proc && in_array($proc->procedure_status, [Procedure::STATUS_COMPLETED, Procedure::STATUS_IN_PROGRESS])) {
                return [
                    'success' => false,
                    'message' => 'Cannot remove item: Procedure has already commenced or completed.',
                ];
            }

            $staffId = $userId ?: Auth::id();
            $removedAt = now();
            $deletionReason = $reason ?? 'Removed individually from combo';

            // Mark child billing request as removed
            $child->update([
                'removed_by' => $staffId,
                'removed_at' => $removedAt,
            ]);

            // Soft-delete corresponding clinical record
            if ($lab) {
                $lab->update(['deleted_by' => $staffId, 'deletion_reason' => $deletionReason]);
                $lab->delete();
            }
            if ($img) {
                $img->update(['deleted_by' => $staffId, 'deletion_reason' => $deletionReason]);
                $img->delete();
            }
            if ($pr) {
                $pr->update(['deleted_by' => $staffId, 'deletion_reason' => $deletionReason]);
                $pr->delete();
            }
            if ($proc) {
                $proc->update([
                    'cancelled_by' => $staffId,
                    'cancellation_reason' => $deletionReason,
                    'cancelled_at' => $removedAt,
                    'procedure_status' => Procedure::STATUS_CANCELLED,
                ]);
                $proc->delete();
            }

            // Check remaining active children for parent combo
            $remainingCount = 0;
            $comboFullyRemoved = false;
            if ($parent) {
                $remainingCount = ProductOrServiceRequest::where('parent_id', $parent->id)
                    ->whereNull('removed_at')
                    ->count();

                if ($remainingCount === 0) {
                    $parent->update([
                        'removed_by' => $staffId,
                        'removed_at' => $removedAt,
                    ]);
                    $comboFullyRemoved = true;
                }
            }

            return [
                'success' => true,
                'message' => $comboFullyRemoved
                    ? 'Combo item removed. All items removed, combo cancelled.'
                    : 'Combo item removed successfully.',
                'combo_fully_removed' => $comboFullyRemoved,
                'remaining_count' => $remainingCount,
                'child_request_id' => $child->id,
                'parent_request_id' => $parent ? $parent->id : null,
            ];
        });
    }
}
