<?php

namespace App\Console\Commands;

use App\Models\Accounting\JournalEntry;
use App\Models\Payment;
use App\Models\ProductOrServiceRequest;
use App\Models\PurchaseOrderPayment;
use App\Support\Accounting\Narration;
use Illuminate\Console\Command;

/**
 * Journal narrations used to say "Patient: Unknown" (or "Supplier: Unknown") because the observers read
 * name attributes that do not exist. The record behind each entry is still there, so this names the party
 * properly: patients with their file number, suppliers by company name. Text only: no amount, account,
 * date or status changes. Each change goes through Eloquent, so the audit trail records it.
 */
class FixJournalNarrations extends Command
{
    protected $signature = 'accounting:fix-narrations {--apply : Write the corrections (default is a preview)}';

    protected $description = 'Name the patient (with file number) or supplier in journal narrations that say "Unknown"';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $fixed = 0;
        $unresolved = 0;
        $samples = [];

        JournalEntry::with('lines')->where('description', 'like', '%Unknown%')
            ->whereIn('reference_type', [Payment::class, ProductOrServiceRequest::class, PurchaseOrderPayment::class])
            ->chunkById(500, function ($entries) use ($apply, &$fixed, &$unresolved, &$samples) {
                foreach ($entries as $entry) {
                    $party = $this->partyFor($entry);
                    if ($party === null) {
                        $unresolved++;

                        continue;
                    }
                    $desc = $this->rename($entry->description, $party);
                    if ($desc === $entry->description) {
                        continue;
                    }
                    if (count($samples) < 5) {
                        $samples[] = [$entry->id, $entry->description, $desc];
                    }
                    if ($apply) {
                        $entry->description = $desc;
                        $entry->save();
                        foreach ($entry->lines as $line) {
                            $narration = $this->rename((string) $line->narration, $party);
                            if ($narration !== (string) $line->narration) {
                                $line->narration = mb_substr($narration, 0, 255);
                                $line->save();
                            }
                        }
                    }
                    $fixed++;
                }
            });

        // Credit bills: name who carries the bill (staff member or organisation) on the payment's entry
        $billed = 0;
        \App\Models\StaffBill::with('staffUser')->whereNotNull('payment_id')->chunkById(500, function ($bills) use ($apply, &$billed) {
            foreach ($bills as $b) {
                $billed++;
                if ($apply) {
                    Narration::appendToPaymentJournal($b->payment_id, 'Billed to Staff: ' . Narration::staff($b->staffUser, $b->staff_user_id));
                }
            }
        });
        \App\Models\OrganizationBill::with('organization')->whereNotNull('payment_id')->chunkById(500, function ($bills) use ($apply, &$billed) {
            foreach ($bills as $b) {
                $billed++;
                if ($apply) {
                    Narration::appendToPaymentJournal($b->payment_id, 'Billed to Organisation: ' . ($b->organization?->name ?? ('Organisation #' . $b->organization_id)));
                }
            }
        });
        $this->info(($apply ? 'Named' : 'Would name') . " the staff member or organisation on {$billed} credit-bill payments (skipped where already named).");

        foreach ($samples as [$id, $before, $after]) {
            $this->line("#{$id}");
            $this->line("  before: {$before}");
            $this->line("  after:  {$after}");
        }
        $this->info(($apply ? 'Corrected' : 'Would correct') . " {$fixed} entries" . ($unresolved ? "; {$unresolved} could not be traced to a party" : '') . '.');
        if (!$apply && $fixed) {
            $this->comment('Run again with --apply to write the corrections.');
        }

        return self::SUCCESS;
    }

    protected function partyFor(JournalEntry $entry): ?string
    {
        switch ($entry->reference_type) {
            case Payment::class:
                $p = Payment::with('patient.user')->find($entry->reference_id);

                return $p && $p->patient_id ? Narration::patient($p->patient, $p->patient_id) : null;
            case ProductOrServiceRequest::class:
                $r = ProductOrServiceRequest::with('patient.user')->find($entry->reference_id);

                return $r && $r->user_id ? Narration::patient($r->patient, 'user ' . $r->user_id) : null;
            case PurchaseOrderPayment::class:
                $pay = PurchaseOrderPayment::with('purchaseOrder.supplier')->find($entry->reference_id);
                $po = $pay?->purchaseOrder;

                return $po ? Narration::supplier($po->supplier, $po->supplier_id) : null;
        }

        return null;
    }

    /** Replace the "Unknown" placeholders (and the bare id that followed a patient) with the party's name. */
    protected function rename(string $text, string $party): string
    {
        $text = preg_replace('/Unknown \(ID: \d+\)/', $party, $text);
        $text = preg_replace('/\bUnknown (Supplier|Patient)\b/', $party, $text);

        return preg_replace('/\bUnknown\b/', $party, $text);
    }
}
