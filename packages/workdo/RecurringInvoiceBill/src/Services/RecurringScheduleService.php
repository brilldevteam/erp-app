<?php

namespace Workdo\RecurringInvoiceBill\Services;

use App\Services\Audit\AuditTrail;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Support\DocumentNumber;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Workdo\RecurringInvoiceBill\Models\RecurringSalesPurchaseInvoice;

/** Saves the repeat schedule of an invoice or bill, and creates the next draft when it is due. */
class RecurringScheduleService
{
    public const UNLIMITED = 9999;

    /** The same rule as the box on the invoice form. */
    public function canUse(int $companyId): bool
    {
        return Module_is_active('RecurringInvoiceBill')
            && Auth::user()->can('manage-recurring-invoice-bill')
            && (getCompanyAllSetting($companyId)['recurring_sales_purchase_invoices'] ?? null) === 'on';
    }

    /** People who do not see the box send no recurring fields: the saved schedule must stay as it is. */
    public function save($request, SalesInvoice|PurchaseInvoice $invoice, string $type): void
    {
        $duration = $request->input('recurring_duration');
        if (!is_string($duration) || !array_key_exists($duration, RecurringSalesPurchaseInvoice::$recurring_types) || !$this->canUse((int) $invoice->created_by)) {
            return;
        }

        $existing = RecurringSalesPurchaseInvoice::where('invoice_id', $invoice->id)
            ->where('invoice_type', $type)
            ->where('created_by', $invoice->created_by)
            ->first();

        if ($duration === 'no') {
            $existing?->delete();

            return;
        }

        if ($duration === 'custom') {
            $count   = $this->between($request->input('count'), 365);
            $dayType = $request->input('day_type');
            $dayType = is_string($dayType) && array_key_exists($dayType, RecurringSalesPurchaseInvoice::$day_types) ? $dayType : 'month';
        } else {
            [$count, $dayType] = explode(' ', $duration);
            $count = (int) $count;
        }
        $cycles = $request->boolean('unlimited_cycles') ? self::UNLIMITED : $this->between($request->input('cycles'), self::UNLIMITED);

        $done      = count($existing?->duplicateIds() ?? []);
        $newPeriod = !$existing || (int) $existing->count !== $count || $existing->day_type !== $dayType;
        $values    = [
            'recurring_duration' => $duration,
            'cycles'             => $cycles,
            'day_type'           => $dayType,
            'count'              => $count,
            'pending_cycle'      => max(0, $cycles - $done),
        ];

        // Once invoices were created, the next date only changes with the period, and never goes back over past periods.
        if ($done === 0 || $newPeriod) {
            [$date, $dueDate] = $this->nextDates($invoice, $invoice->invoice_date, $invoice->due_date, $count, $dayType);
            while ($done > 0 && $date->lte(today())) {
                [$date, $dueDate] = $this->nextDates($invoice, $date, $dueDate, $count, $dayType);
            }
            $values['modify_date']     = $date->format('Y-m-d');
            $values['modify_due_date'] = $dueDate->format('Y-m-d');
        }

        $existing ??= new RecurringSalesPurchaseInvoice([
            'invoice_id'   => $invoice->id,
            'invoice_type' => $type,
            'creator_id'   => Auth::id(),
            'created_by'   => $invoice->created_by,
        ]);
        $existing->fill($values)->save();
    }

    public function forget(SalesInvoice|PurchaseInvoice $invoice, string $type): void
    {
        RecurringSalesPurchaseInvoice::where('invoice_id', $invoice->id)
            ->where('invoice_type', $type)
            ->where('created_by', $invoice->created_by)
            ->delete();
    }

    /** The daily run works only for companies that have the add-on, a valid plan and the switch on. */
    public function companyCanRun(?int $companyId): bool
    {
        $company = $companyId ? User::find($companyId) : null;

        return $company
            && !empty($company->active_plan)
            && !($company->plan_expire_date && now()->gt($company->plan_expire_date))
            && Module_is_active('RecurringInvoiceBill', $companyId)
            && (getCompanyAllSetting($companyId)['recurring_sales_purchase_invoices'] ?? null) === 'on';
    }

    /** Creates the next draft. Everything is saved together, or nothing. */
    public function generate(int $scheduleId): void
    {
        DB::transaction(function () use ($scheduleId) {
            $schedule = RecurringSalesPurchaseInvoice::whereKey($scheduleId)->lockForUpdate()->first();
            if (!$schedule || $schedule->pending_cycle < 1 || $schedule->modify_date->gt(today())) {
                return;
            }

            $sales    = $schedule->invoice_type === 'sales';
            $original = ($sales ? SalesInvoice::query() : PurchaseInvoice::query())
                ->with('items.taxes')
                ->where('created_by', $schedule->created_by)
                ->find($schedule->invoice_id);
            if (!$original) {
                return;
            }

            $new                 = $original->replicate();
            $new->invoice_date   = $schedule->modify_date;
            $new->due_date       = $schedule->modify_due_date;
            $new->status         = 'draft';
            $new->paid_amount    = 0;
            $new->balance_amount = $original->total_amount;
            $new->invoice_number = DocumentNumber::next(
                $original->newQuery()->where('created_by', $original->created_by),
                'invoice_number',
                ($sales ? 'SI-' : 'PI-') . date('Y') . '-' . date('m') . '-',
                3
            );
            if ($sales) {
                $new->quotation_id = null;
            } else {
                // The vendor's own number is different on every bill.
                $new->supplier_invoice_number = null;
                $new->debit_note_applied      = 0;
            }
            app(AuditTrail::class)->created(function () use ($new, $original) {
                $new->save();

                foreach ($original->items as $item) {
                    $newItem             = $item->replicate();
                    $newItem->invoice_id = $new->id;
                    // Shakir #51 (C1a): a copy keeps a project only while it is active and of the same company.
                    if (!empty($newItem->getAttributes()['project_id'] ?? null) && !\Workdo\Account\Models\FinanceProject::query()
                        ->whereKey($newItem->project_id)->where('created_by', $new->created_by)->where('status', 'active')->exists()) {
                        $newItem->project_id = null;
                    }
                    $newItem->save();

                    foreach ($item->taxes as $tax) {
                        $newTax          = $tax->replicate();
                        $newTax->item_id = $newItem->id;
                        $newTax->save();
                    }
                }

                return $new;
            });

            [$date, $dueDate] = $this->nextDates($original, $schedule->modify_date, $schedule->modify_due_date, (int) $schedule->count, $schedule->day_type);
            $schedule->update([
                'pending_cycle'      => $schedule->cycles >= self::UNLIMITED ? $schedule->pending_cycle : $schedule->pending_cycle - 1,
                'modify_date'        => $date->format('Y-m-d'),
                'modify_due_date'    => $dueDate->format('Y-m-d'),
                'duplicate_invoices' => implode(',', [...$schedule->duplicateIds(), $new->id]),
            ]);
        });
    }

    private function nextDates(SalesInvoice|PurchaseInvoice $original, $date, $dueDate, int $count, ?string $dayType): array
    {
        return [
            $this->step(Carbon::parse($date), $original->invoice_date->day, $count, $dayType),
            $this->step(Carbon::parse($dueDate), $original->due_date->day, $count, $dayType),
        ];
    }

    /** The 31st becomes the last day of a short month, and the 31st again after it. */
    private function step(CarbonInterface $date, int $day, int $count, ?string $dayType): Carbon
    {
        $count = max(1, $count);
        $next  = match ($dayType) {
            'day'   => $date->copy()->addDays($count),
            'week'  => $date->copy()->addWeeks($count),
            'year'  => $date->copy()->addYearsNoOverflow($count),
            default => $date->copy()->addMonthsNoOverflow($count),
        };

        return in_array($dayType, ['day', 'week'], true) ? $next : $next->day(min($day, $next->daysInMonth));
    }

    private function between(mixed $value, int $max): int
    {
        return min($max, max(1, is_numeric($value) ? (int) $value : 1));
    }
}
