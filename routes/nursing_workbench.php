<?php

use App\Http\Controllers\NursingWorkbenchController;
use App\Http\Controllers\ShiftController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Nursing Workbench Routes
|--------------------------------------------------------------------------
|
| These routes handle all nursing workbench functionality including
| patient queue, injections, immunizations, billing, and nursing notes.
|
*/

Route::middleware(['web', 'auth'])->prefix('nursing-workbench')->name('nursing-workbench.')->group(function () {

    // Main workbench view
    Route::get('/', [NursingWorkbenchController::class, 'index'])->name('index');

    // =====================================
    // Patient Search & Queue
    // =====================================
    Route::get('/search-patients', [NursingWorkbenchController::class, 'searchPatients'])->name('search-patients');
    Route::get('/admitted-patients', [NursingWorkbenchController::class, 'getAdmittedPatients'])->name('admitted-patients');
    Route::get('/queue/vitals', [NursingWorkbenchController::class, 'getVitalsQueue'])->name('vitals-queue');
    Route::get('/queue/consulting', [NursingWorkbenchController::class, 'getConsultingQueue'])->name('consulting-queue');
    Route::get('/queue/bed-requests', [NursingWorkbenchController::class, 'getBedRequestsQueue'])->name('bed-requests-queue');
    Route::get('/queue/discharge-requests', [NursingWorkbenchController::class, 'getDischargeQueue'])->name('discharge-queue');
    Route::get('/queue/medication-due', [NursingWorkbenchController::class, 'getMedicationDueQueue'])->name('medication-due');
    Route::get('/deceased-queue', [NursingWorkbenchController::class, 'getDeceasedQueue'])->name('deceased-queue');
    Route::post('/deceased/{recordId}/last-office', [NursingWorkbenchController::class, 'completeLastOffice'])->name('last-office.complete');
    Route::get('/queue-counts', [NursingWorkbenchController::class, 'getQueueCounts'])->name('queue-counts');
    Route::get('/wards', [NursingWorkbenchController::class, 'getWards'])->name('wards');
    Route::get('/clinics', [NursingWorkbenchController::class, 'getClinics'])->name('clinics');

    // =====================================
    // Patient Details & Context
    // =====================================
    Route::get('/patient/{patientId}/details', [NursingWorkbenchController::class, 'getPatientDetails'])->name('patient-details');
    Route::get('/patient/{patientId}/vitals', [NursingWorkbenchController::class, 'getPatientVitals'])->name('patient-vitals');
    Route::get('/patient/{patientId}/vitals-history-dt', [NursingWorkbenchController::class, 'getPatientVitalsDt'])->name('patient-vitals-dt');
    Route::put('/vitals/{vitalId}', [NursingWorkbenchController::class, 'updateVital'])->name('vitals.update');
    Route::get('/patient/{patientId}/orders', [NursingWorkbenchController::class, 'getPatientOrders'])->name('patient-orders');

    // =====================================
    // Injection Service
    // =====================================
    Route::get('/search-injectables', [NursingWorkbenchController::class, 'searchInjectables'])->name('search-injectables');
    Route::get('/patient/{patientId}/injections', [NursingWorkbenchController::class, 'getInjections'])->name('injection.history');
    Route::post('/administer-injection', [NursingWorkbenchController::class, 'administerInjection'])->name('injection.administer');

    // =====================================
    // Immunization Module
    // =====================================
    Route::get('/search-vaccines', [NursingWorkbenchController::class, 'getVaccines'])->name('search-vaccines');
    Route::get('/patient/{patientId}/immunizations', [NursingWorkbenchController::class, 'getImmunizations'])->name('immunization.history');
    Route::get('/patient/{patientId}/immunization-schedule', [NursingWorkbenchController::class, 'getImmunizationSchedule'])->name('immunization.schedule');
    Route::post('/administer-immunization', [NursingWorkbenchController::class, 'administerImmunization'])->name('immunization.administer');
    Route::post('/outreach-tally', [NursingWorkbenchController::class, 'saveOutreachTally'])->name('outreach-tally');
    Route::post('/save-outreach-tally', [NursingWorkbenchController::class, 'saveOutreachTally'])->name('save-outreach-tally');
    Route::get('/outreach-tallies', [NursingWorkbenchController::class, 'getOutreachTallies'])->name('outreach-tallies');
    Route::get('/outreach-reports', [NursingWorkbenchController::class, 'getOutreachSessionsReport'])->name('outreach-reports');
    Route::get('/outreach-sessions-report', [NursingWorkbenchController::class, 'getOutreachSessionsReport'])->name('outreach-sessions-report');
    Route::get('/outreach-session/{sessionId}', [NursingWorkbenchController::class, 'getOutreachSessionDetails'])->name('outreach-session.details');
    Route::get('/outreach-session-details/{sessionId}', [NursingWorkbenchController::class, 'getOutreachSessionDetails'])->name('outreach-session-details');
    Route::get('/outreach-report/print', [NursingWorkbenchController::class, 'printOutreachReport'])->name('outreach-report.print');
    Route::get('/print-outreach-report', [NursingWorkbenchController::class, 'printOutreachReport'])->name('print-outreach-report');
    Route::get('/outreach-store-inventory', [NursingWorkbenchController::class, 'getOutreachStoreInventory'])->name('outreach-store-inventory');

    // =====================================
    // Stock Batch Selection (Store-Based FIFO)
    // =====================================
    Route::get('/product-batches', [NursingWorkbenchController::class, 'getProductBatches'])->name('product-batches');
    Route::get('/batch-fulfillment', [NursingWorkbenchController::class, 'getBatchFulfillmentSuggestion'])->name('batch-fulfillment');
    Route::get('/product-stock/{productId}/store/{storeId}', [NursingWorkbenchController::class, 'getProductStockByStore'])->name('product-stock');

    // =====================================
    // Nurse Billing
    // =====================================
    Route::get('/search-services', [NursingWorkbenchController::class, 'searchServices'])->name('search-services');
    Route::get('/search-products', [NursingWorkbenchController::class, 'searchProducts'])->name('search-products');
    Route::get('/service-categories', [NursingWorkbenchController::class, 'getServiceCategories'])->name('service-categories');
    Route::get('/product-categories', [NursingWorkbenchController::class, 'getProductCategories'])->name('product-categories');
    Route::get('/patient/{patientId}/pending-bills', [NursingWorkbenchController::class, 'getPendingBills'])->name('billing.pending');
    Route::get('/patient/{patientId}/service-requests', [NursingWorkbenchController::class, 'getServiceRequests'])->name('billing.service-requests');
    Route::get('/patient/{patientId}/service-requests-stats', [NursingWorkbenchController::class, 'getServiceRequestsStats'])->name('billing.service-requests-stats');
    Route::post('/add-service-bill', [NursingWorkbenchController::class, 'addServiceBill'])->name('billing.add-service');
    Route::post('/add-consumable-bill', [NursingWorkbenchController::class, 'addConsumableBill'])->name('billing.add-consumable');
    Route::post('/add-lab-bill', [NursingWorkbenchController::class, 'addLabBill'])->name('billing.add-lab-bill');
    Route::post('/add-imaging-bill', [NursingWorkbenchController::class, 'addImagingBill'])->name('billing.add-imaging-bill');
    Route::get('/patient/{patientId}/billing-sheet', [NursingWorkbenchController::class, 'getBillingSheet'])->name('billing.sheet');
    Route::get('/patient/{patientId}/bed-billing-status', [NursingWorkbenchController::class, 'getBedBillingStatus'])->name('billing.bed-status');
    Route::post('/admission/{admissionId}/bed-billing/toggle-pause', [NursingWorkbenchController::class, 'toggleBedBillingPause'])->name('billing.bed-toggle-pause');
    Route::post('/admission/{admissionId}/bed-billing/bill-today', [NursingWorkbenchController::class, 'billBedToday'])->name('billing.bed-bill-today');
    Route::post('/billing/sign-sheet', [NursingWorkbenchController::class, 'signBillingSheet'])->name('billing.sign-sheet');
    Route::post('/billing/sheet-items', [NursingWorkbenchController::class, 'pinSheetItem'])->name('billing.sheet-items.store');
    Route::delete('/billing/sheet-items/{id}', [NursingWorkbenchController::class, 'unpinSheetItem'])->name('billing.sheet-items.destroy');
    Route::delete('/remove-bill/{id}', [NursingWorkbenchController::class, 'removeBillItem'])->name('billing.remove');

    // Nurse Billing URL Aliases (supporting /billing/... sub-path patterns)
    Route::post('/billing/add-service', [NursingWorkbenchController::class, 'addServiceBill'])->name('billing.add-service-alias');
    Route::post('/billing/add-consumable', [NursingWorkbenchController::class, 'addConsumableBill'])->name('billing.add-consumable-alias');
    Route::post('/billing/add-consumable-bill', [NursingWorkbenchController::class, 'addConsumableBill'])->name('billing.add-consumable-bill-alias');
    Route::post('/billing/add-lab-bill', [NursingWorkbenchController::class, 'addLabBill'])->name('billing.add-lab-bill-alias');
    Route::post('/billing/add-imaging-bill', [NursingWorkbenchController::class, 'addImagingBill'])->name('billing.add-imaging-bill-alias');
    Route::delete('/billing/remove-bill/{id}', [NursingWorkbenchController::class, 'removeBillItem'])->name('billing.remove-bill-alias');
    Route::delete('/billing/remove/{id}', [NursingWorkbenchController::class, 'removeBillItem'])->name('billing.remove-alias');

    // =====================================
    // Nursing Notes
    // =====================================
    Route::get('/patient/{patientId}/nursing-notes', [NursingWorkbenchController::class, 'getNursingNotes'])->name('notes.list');
    Route::get('/nursing-note/{noteId}', [NursingWorkbenchController::class, 'getNoteDetails'])->name('notes.show');
    Route::get('/note-types', [NursingWorkbenchController::class, 'getNoteTypes'])->name('note-types');
    Route::post('/nursing-note', [NursingWorkbenchController::class, 'saveNursingNote'])->name('notes.store');
    Route::post('/notes/store', [NursingWorkbenchController::class, 'saveNursingNote'])->name('notes.store-alias');
    Route::put('/nursing-note/{noteId}', [NursingWorkbenchController::class, 'updateNursingNote'])->name('notes.update');

    // =====================================
    // Immunization Schedule System
    // =====================================
    Route::get('/patient/{patientId}/schedule', [NursingWorkbenchController::class, 'getPatientSchedule'])->name('schedule.get');
    Route::post('/patient/{patientId}/generate-schedule', [NursingWorkbenchController::class, 'generatePatientSchedule'])->name('schedule.generate');
    Route::put('/schedule/{scheduleId}/status', [NursingWorkbenchController::class, 'updateScheduleStatus'])->name('schedule.update-status');
    Route::post('/schedule/{scheduleId}/administer', [NursingWorkbenchController::class, 'administerFromSchedule'])->name('schedule.administer');
    Route::post('/administer-from-schedule', [NursingWorkbenchController::class, 'administerFromScheduleNew'])->name('schedule.administer-new');
    Route::get('/schedule-templates', [NursingWorkbenchController::class, 'getScheduleTemplates'])->name('schedule.templates');
    Route::get('/vaccine-products/{vaccineName}', [NursingWorkbenchController::class, 'getVaccineProducts'])->name('vaccine.products');
    Route::get('/patient/{patientId}/immunization-history', [NursingWorkbenchController::class, 'getImmunizationHistory'])->name('immunization.history-data');

    // =====================================
    // Reports
    // =====================================
    Route::get('/shift-summary', [NursingWorkbenchController::class, 'getShiftSummary'])->name('shift-summary');
    Route::get('/handover-summary', [NursingWorkbenchController::class, 'generateHandoverReport'])->name('handover.summary');
    Route::get('/handover-export', [NursingWorkbenchController::class, 'exportHandoverReport'])->name('handover.export');

    // Comprehensive Nursing Reports
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/activity-summary', [NursingWorkbenchController::class, 'getReportsActivitySummary'])->name('activity-summary');
        Route::get('/vitals', [NursingWorkbenchController::class, 'getReportsVitals'])->name('vitals');
        Route::get('/medications', [NursingWorkbenchController::class, 'getReportsMedications'])->name('medications');
        Route::get('/injections', [NursingWorkbenchController::class, 'getReportsInjections'])->name('injections');
        Route::get('/immunizations', [NursingWorkbenchController::class, 'getReportsImmunizations'])->name('immunizations');
        Route::get('/io', [NursingWorkbenchController::class, 'getReportsIO'])->name('io');
        Route::get('/notes', [NursingWorkbenchController::class, 'getReportsNotes'])->name('notes');
        Route::get('/shifts', [NursingWorkbenchController::class, 'getReportsShifts'])->name('shifts');
        Route::get('/occupancy', [NursingWorkbenchController::class, 'getReportsOccupancy'])->name('occupancy');
        Route::get('/nurses', [NursingWorkbenchController::class, 'getReportsNurses'])->name('nurses');
    });

    // =====================================
    // Ward Dashboard
    // =====================================
    Route::get('/ward-dashboard/stats', [NursingWorkbenchController::class, 'getWardDashboardStats'])->name('ward-dashboard.stats');
    Route::get('/ward-dashboard/wards', [NursingWorkbenchController::class, 'getWardDashboardWards'])->name('ward-dashboard.wards');
    Route::get('/ward-dashboard/admission-queue', [NursingWorkbenchController::class, 'getAdmissionQueue'])->name('ward-dashboard.admission-queue');
    Route::get('/ward-dashboard/discharge-queue', [NursingWorkbenchController::class, 'getDischargeQueue'])->name('ward-dashboard.discharge-queue');
    Route::get('/ward-dashboard/available-beds', [NursingWorkbenchController::class, 'getAvailableBeds'])->name('ward-dashboard.available-beds');

    // Bed Management
    Route::get('/bed/{bedId}/details', [NursingWorkbenchController::class, 'getBedDetails'])->name('bed.details');
    Route::post('/bed/{bedId}/maintenance', [NursingWorkbenchController::class, 'setBedMaintenance'])->name('bed.maintenance');
    Route::post('/bed/{bedId}/available', [NursingWorkbenchController::class, 'setBedAvailable'])->name('bed.available');

    // Admission Workflow
    Route::post('/admit-patient', [NursingWorkbenchController::class, 'admitPatient'])->name('admit-patient');
    Route::get('/admission/{admissionId}/details', [NursingWorkbenchController::class, 'getAdmissionDetails'])->name('admission.details');
    Route::get('/admission/{admissionId}/checklist', [NursingWorkbenchController::class, 'getAdmissionChecklist'])->name('admission.checklist');
    Route::post('/admission-checklist/item/{itemId}/complete', [NursingWorkbenchController::class, 'completeAdmissionChecklistItem'])->name('admission-checklist.complete');
    Route::post('/admission-checklist/item/{itemId}/waive', [NursingWorkbenchController::class, 'waiveAdmissionChecklistItem'])->name('admission-checklist.waive');
    Route::post('/admission/{admissionId}/assign-bed', [NursingWorkbenchController::class, 'assignBed'])->name('admission.assign-bed');
    Route::post('/admission/{admissionId}/transfer-ward', [NursingWorkbenchController::class, 'transferWard'])->name('admission.transfer-ward');

    // Discharge Workflow
    Route::get('/admission/{admissionId}/discharge-preview', [NursingWorkbenchController::class, 'getDischargePreview'])->name('admission.discharge-preview');
    Route::get('/admission/{admissionId}/discharge-checklist', [NursingWorkbenchController::class, 'getDischargeChecklist'])->name('discharge.checklist');
    Route::post('/discharge-checklist/item/{itemId}/complete', [NursingWorkbenchController::class, 'completeDischargeChecklistItem'])->name('discharge-checklist.complete');
    Route::post('/discharge-checklist/item/{itemId}/waive', [NursingWorkbenchController::class, 'waiveDischargeChecklistItem'])->name('discharge-checklist.waive');
    Route::post('/admission/{admissionId}/complete-discharge', [NursingWorkbenchController::class, 'completeDischarge'])->name('admission.complete-discharge');

    // =====================================
    // Shift Management
    // =====================================
    Route::get('/shift/check', [ShiftController::class, 'checkActiveShift'])->name('shift.check');
    Route::get('/shift/pending-handovers', [ShiftController::class, 'getPendingHandovers'])->name('shift.pending-handovers');
    Route::post('/shift/start', [ShiftController::class, 'startShift'])->name('shift.start');
    Route::post('/shift/end', [ShiftController::class, 'endShift'])->name('shift.end');
    Route::get('/shift/preview', [ShiftController::class, 'getShiftPreview'])->name('shift.preview');
    Route::get('/shift/actions', [ShiftController::class, 'getShiftActions'])->name('shift.actions');
    Route::get('/shift/wards', [ShiftController::class, 'getWards'])->name('shift.wards');
    Route::get('/shift/calendar', [ShiftController::class, 'getCalendar'])->name('shift.calendar');
    Route::get('/shift/statistics', [ShiftController::class, 'getStatistics'])->name('shift.statistics');

    // =====================================
    // Handovers
    // =====================================
    Route::get('/handovers', [ShiftController::class, 'getHandovers'])->name('handovers.list');
    Route::get('/handover/{id}', [ShiftController::class, 'getHandoverDetails'])->name('handover.details');
    Route::post('/handover/{id}/acknowledge', [ShiftController::class, 'acknowledgeHandover'])->name('handover.acknowledge');
    Route::post('/handovers/acknowledge-multiple', [ShiftController::class, 'acknowledgeMultiple'])->name('handovers.acknowledge-multiple');

    // =====================================
    // Nursing Reports Module
    // =====================================
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/activity-summary', [NursingWorkbenchController::class, 'getReportsActivitySummary'])->name('activity-summary');
        Route::get('/vitals', [NursingWorkbenchController::class, 'getReportsVitals'])->name('vitals');
        Route::get('/medications', [NursingWorkbenchController::class, 'getReportsMedications'])->name('medications');
        Route::get('/injections', [NursingWorkbenchController::class, 'getReportsInjections'])->name('injections');
        Route::get('/immunizations', [NursingWorkbenchController::class, 'getReportsImmunizations'])->name('immunizations');
        Route::get('/io', [NursingWorkbenchController::class, 'getReportsIO'])->name('io');
        Route::get('/notes', [NursingWorkbenchController::class, 'getReportsNotes'])->name('notes');
        Route::get('/shifts', [NursingWorkbenchController::class, 'getReportsShifts'])->name('shifts');
        Route::get('/occupancy', [NursingWorkbenchController::class, 'getReportsOccupancy'])->name('occupancy');
        Route::get('/nurses', [NursingWorkbenchController::class, 'getReportsNurses'])->name('nurses');
    });

    // =====================================
    // Clinical Requests (Nurse-initiated)
    // =====================================
    Route::prefix('clinical-requests')->name('clinical-requests.')->group(function () {
        Route::post('/prescriptions', [NursingWorkbenchController::class, 'saveNursePrescriptions'])->name('prescriptions');
        Route::post('/labs', [NursingWorkbenchController::class, 'saveNurseLabs'])->name('labs');
        Route::post('/imaging', [NursingWorkbenchController::class, 'saveNurseImaging'])->name('imaging');
        Route::post('/procedures', [NursingWorkbenchController::class, 'saveNurseProcedures'])->name('procedures');

        // Single-item add/remove endpoints (auto-save — Plan §3.3)
        Route::post('/add-lab', [NursingWorkbenchController::class, 'nurseAddSingleLab'])->name('addLab');
        Route::delete('/labs/{lab}', [NursingWorkbenchController::class, 'nurseRemoveSingleLab'])->name('removeLab');
        Route::post('/add-imaging', [NursingWorkbenchController::class, 'nurseAddSingleImaging'])->name('addImaging');
        Route::delete('/imaging/{imaging}', [NursingWorkbenchController::class, 'nurseRemoveSingleImaging'])->name('removeImaging');
        Route::post('/add-prescription', [NursingWorkbenchController::class, 'nurseAddSinglePrescription'])->name('addPrescription');
        Route::put('/prescriptions/{prescription}/dose', [NursingWorkbenchController::class, 'nurseUpdatePrescriptionDose'])->name('updatePrescriptionDose');
        Route::put('/labs/{lab}/note', [NursingWorkbenchController::class, 'nurseUpdateLabNote'])->name('updateLabNote');
        Route::put('/imaging/{imaging}/note', [NursingWorkbenchController::class, 'nurseUpdateImagingNote'])->name('updateImagingNote');
        Route::delete('/prescriptions/{prescription}', [NursingWorkbenchController::class, 'nurseRemoveSinglePrescription'])->name('removePrescription');
        Route::post('/add-procedure', [NursingWorkbenchController::class, 'nurseAddSingleProcedure'])->name('addProcedure');
        Route::delete('/procedures/{procedure}', [NursingWorkbenchController::class, 'nurseRemoveSingleProcedure'])->name('removeProcedure');

        // Combo/bundle handling (Phase 1: unified search)
        Route::post('/apply-combo', [NursingWorkbenchController::class, 'nursingApplyCombo'])->name('applyCombo');
        Route::post('/remove-bundle', [NursingWorkbenchController::class, 'removeBundle'])->name('removeBundle');
        Route::post('/remove-bundle-item', [NursingWorkbenchController::class, 'removeBundleItem'])->name('removeBundleItem');

        // Re-prescribe from history (Plan §5.1)
        Route::post('/re-prescribe', [NursingWorkbenchController::class, 'nurseRePrescribe'])->name('rePrescribe');

        // Recent encounters + items for re-prescribe dropdown (Plan §5.3)
        Route::get('/recent-encounters', [NursingWorkbenchController::class, 'nurseRecentEncounters'])->name('recentEncounters');
        Route::get('/encounter-items/{encounterId}', [NursingWorkbenchController::class, 'nurseEncounterItems'])->name('encounterItems');

        // Apply treatment plan (Plan §6.3)
        Route::post('/apply-treatment-plan', [\App\Http\Controllers\TreatmentPlanController::class, 'applyForNurse'])->name('applyTreatmentPlan');
    });
});

// =====================================
// Global Outreach Aliases (Direct Root Fallbacks)
// =====================================
Route::middleware(['web', 'auth'])->group(function () {
    Route::post('/save-outreach-tally', [NursingWorkbenchController::class, 'saveOutreachTally'])->name('global.save-outreach-tally');
    Route::post('/outreach-tally', [NursingWorkbenchController::class, 'saveOutreachTally'])->name('global.outreach-tally');
    Route::get('/outreach-sessions-report', [NursingWorkbenchController::class, 'getOutreachSessionsReport'])->name('global.outreach-sessions-report');
    Route::get('/outreach-reports', [NursingWorkbenchController::class, 'getOutreachSessionsReport'])->name('global.outreach-reports');
    Route::get('/outreach-session-details/{sessionId}', [NursingWorkbenchController::class, 'getOutreachSessionDetails'])->name('global.outreach-session-details');
    Route::get('/outreach-session/{sessionId}', [NursingWorkbenchController::class, 'getOutreachSessionDetails'])->name('global.outreach-session');
    Route::get('/print-outreach-report', [NursingWorkbenchController::class, 'printOutreachReport'])->name('global.print-outreach-report');
    Route::get('/outreach-report/print', [NursingWorkbenchController::class, 'printOutreachReport'])->name('global.outreach-report-print');
    Route::get('/outreach-store-inventory', [NursingWorkbenchController::class, 'getOutreachStoreInventory'])->name('global.outreach-store-inventory');
});
