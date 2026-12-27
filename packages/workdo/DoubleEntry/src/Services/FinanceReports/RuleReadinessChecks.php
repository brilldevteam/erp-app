<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Read-only lists of missing data that the rules still waiting for Shakir's answers will need
 * (see docs/plans/shakir-part-c-and-step-5-plan.md, section 4). Nothing here applies a rule,
 * posts, values or blocks anything: it only says which records lack which field, never the values.
 */
class RuleReadinessChecks
{
    public function __construct(private SourceDocuments $sources, private PartyNames $parties)
    {
    }

    public function dataGaps(array $filters): array
    {
        $company = creatorId();
        $rows = [];
        $summary = [];
        $notes = [
            __('Lists records with fields missing that the pending rules will need. It applies no rule and shows no values, only which field is empty.'),
            __('"Waits for" names the question to Shakir (plan section 4) that the field is needed for.'),
        ];

        // Q4 and Q5: stock items without a purchase price cannot be valued for a count or an adjustment.
        $items = DB::table('product_service_items')
            ->where('created_by', $company)->where('type', 'product')
            ->where(fn ($q) => $q->whereNull('purchase_price')->orWhere('purchase_price', '<=', 0))
            ->orderBy('name')->get(['id', 'name', 'sku']);
        $itemLink = Route::has('product-service.items.edit') && Auth::user()->can('edit-product-service-item');
        $this->section($rows, __('Stock items without a purchase price'), $items->count());
        foreach ($items as $item) {
            $rows[] = [
                'area' => __('Stock item'),
                'record' => $item->sku ? $item->name.' ('.$item->sku.')' : $item->name,
                'missing' => __('Purchase price'),
                'waits_for' => $this->questions([4, 5]),
                '_link' => $itemLink ? ['record' => route('product-service.items.edit', $item->id)] : [],
            ];
        }
        $summary[] = ['label' => __('Stock Items without a Purchase Price'), 'value' => $items->count(), 'type' => 'number', 'warning' => $items->count() > 0];

        // Q1 to Q3: bills that name a purchase order but have no line linked to it cannot be matched.
        $bills = DB::table('purchase_invoices as pi')
            ->where('pi.created_by', $company)
            ->whereNotNull('pi.purchase_order_reference')->where('pi.purchase_order_reference', '!=', '')
            ->whereNotExists(fn ($q) => $q->from('purchase_order_invoice_items as link')->whereColumn('link.purchase_invoice_id', 'pi.id'))
            ->orderBy('pi.invoice_date')->orderBy('pi.id')
            ->get(['pi.id', 'pi.invoice_number', 'pi.invoice_date', 'pi.purchase_order_reference']);
        $this->section($rows, __('Bills naming a purchase order without a linked line'), $bills->count());
        foreach ($bills as $bill) {
            $url = $this->sources->url('purchase_invoice', (int) $bill->id, $bill->invoice_number);
            $rows[] = [
                'area' => __('Bill'),
                'record' => $bill->invoice_number.' ('.$bill->invoice_date.')',
                'missing' => __('Link to purchase order lines (reference: :reference)', ['reference' => $bill->purchase_order_reference]),
                'waits_for' => $this->questions([1, 2, 3]),
                '_link' => $url ? ['record' => $url] : [],
            ];
        }
        $summary[] = ['label' => __('Bills Naming a PO but Not Linked'), 'value' => $bills->count(), 'type' => 'number', 'warning' => $bills->count() > 0];

        // Q6 to Q8: employee fields any gratuity, pension or WPS rule will need. Only for users who may see employees.
        $user = Auth::user();
        if (Route::has('hrm.employees.index') && $user->can('manage-employees')
            && ($user->can('manage-any-employees') || $user->can('manage-own-employees'))) {
            $fields = [
                'date_of_joining' => [__('Date of joining'), [6]],
                'basic_salary' => [__('Basic salary'), [6, 7]],
                'employment_type' => [__('Employment type'), [6]],
                'nationality_code' => [__('Nationality'), [7]],
                'qid_number' => [__('QID number'), [8]],
                'bank_name' => [__('Bank name'), [8]],
                'account_number' => [__('Bank account number'), [8]],
                'bank_identifier_code' => [__('Bank identifier code'), [8]],
            ];
            $employees = DB::table('employees as e')
                ->leftJoin('users as u', 'u.id', '=', 'e.user_id')
                ->where('e.created_by', $company)
                ->when(!$user->can('manage-any-employees'), fn ($q) => $q->where(fn ($w) => $w->where('e.creator_id', $user->id)->orWhere('e.user_id', $user->id)))
                ->orderBy('u.name')->orderBy('e.id')
                ->get(array_merge(['e.id', 'e.employee_id', 'u.name'], array_map(fn ($f) => 'e.'.$f, array_keys($fields))));
            $employeeLink = Route::has('hrm.employees.edit') && $user->can('edit-employees');
            $gaps = [];
            foreach ($employees as $employee) {
                $missing = [];
                $questions = [];
                foreach ($fields as $field => [$label, $numbers]) {
                    $value = $employee->{$field};
                    if ($value === null || trim((string) $value) === '' || ($field === 'basic_salary' && (float) $value <= 0)) {
                        $missing[] = $label;
                        $questions = array_merge($questions, $numbers);
                    }
                }
                if ($missing !== []) {
                    $gaps[] = [
                        'area' => __('Employee'),
                        'record' => trim(($employee->name ?? '').' '.($employee->employee_id ? '('.$employee->employee_id.')' : '')),
                        'missing' => implode(', ', $missing),
                        'waits_for' => $this->questions($questions),
                        '_link' => $employeeLink ? ['record' => route('hrm.employees.edit', $employee->id)] : [],
                    ];
                }
            }
            $this->section($rows, __('Employees with fields missing'), count($gaps));
            array_push($rows, ...$gaps);
            $summary[] = ['label' => __('Employees Checked'), 'value' => $employees->count(), 'type' => 'number'];
            $summary[] = ['label' => __('Employees with Fields Missing'), 'value' => count($gaps), 'type' => 'number', 'warning' => $gaps !== []];
            $notes[] = __('Nationality is entered by hand on the employee record; it is never taken from the address, the passport or the QID. Employees without it cannot be placed in or out of the pension scope (question 7).');
        } else {
            $notes[] = __('Employee checks are not shown: you do not have permission to see employees.');
        }

        return [
            'columns' => [
                ['key' => 'area', 'label' => __('Area'), 'type' => 'text'],
                ['key' => 'record', 'label' => __('Record'), 'type' => 'text'],
                ['key' => 'missing', 'label' => __('Missing'), 'type' => 'text'],
                ['key' => 'waits_for', 'label' => __('Waits for'), 'type' => 'text'],
            ],
            'rows' => $rows,
            'summary' => $summary,
            'notes' => $notes,
        ];
    }

    /**
     * Question 10: open invoices and bills in a currency other than the company's, at the rate saved on each
     * document. No current rate is used and nothing is revalued; the revaluation rule waits for Shakir.
     */
    public function foreignCurrencyOpenBalances(array $filters): array
    {
        $company = creatorId();
        $default = (string) (company_setting('defaultCurrency') ?: 'QAR');
        $columns = ['id', 'invoice_number', 'invoice_date', 'due_date', 'status', 'currency_code', 'base_currency_code', 'exchange_rate', 'balance_amount'];
        $sets = [
            ['sales_invoice', __('Sales Invoice'), 'customer_id', \Workdo\Account\Services\OutstandingDocumentService::apply(DB::table('sales_invoices')->where('created_by', $company))],
            ['purchase_invoice', __('Bill'), 'vendor_id', \Workdo\Account\Services\OutstandingDocumentService::apply(DB::table('purchase_invoices')->where('created_by', $company))],
        ];

        $rows = [];
        $byCurrency = [];
        $rateOne = 0;
        foreach ($sets as [$type, $label, $partyColumn, $query]) {
            $documents = $query
                ->whereRaw('currency_code IS NOT NULL AND currency_code <> COALESCE(NULLIF(base_currency_code, \'\'), ?)', [$default])
                ->orderBy('currency_code')->orderBy('invoice_date')->orderBy('id')
                ->get(array_merge($columns, [$partyColumn.' as party_id']));
            $names = $type === 'sales_invoice'
                ? $this->parties->customers($documents->pluck('party_id')->all())
                : $this->parties->vendors($documents->pluck('party_id')->all());
            $sectionTotal = 0.0;
            $rows[] = ['type' => $label.' ('.$documents->count().')', '_style' => 'section'];
            foreach ($documents as $document) {
                $rate = (float) $document->exchange_rate;
                $base = $document->base_currency_code ?: $default;
                $open = round((float) $document->balance_amount, 2);
                $atSavedRate = $rate > 0 ? round($open * $rate, 2) : null;
                $check = [];
                if ($rate <= 0) {
                    $check[] = __('No rate saved');
                } elseif (abs($rate - 1) < 0.0000001) {
                    $rateOne++;
                    $check[] = __('Rate is 1 between two currencies: check it');
                }
                $sectionTotal += (float) $atSavedRate;
                $byCurrency[$document->currency_code] = ($byCurrency[$document->currency_code] ?? 0) + $open;
                $url = $this->sources->url($type, (int) $document->id, $document->invoice_number);
                $rows[] = [
                    'type' => $label,
                    'number' => $document->invoice_number,
                    'party' => $names[$document->party_id] ?? '',
                    'date' => substr((string) $document->invoice_date, 0, 10),
                    'due' => $document->due_date ? substr((string) $document->due_date, 0, 10) : '',
                    'currency' => $document->currency_code.' / '.$base,
                    'open' => $open,
                    'rate' => $rate > 0 ? rtrim(rtrim(number_format($rate, 6, '.', ''), '0'), '.') : '',
                    'base' => $atSavedRate,
                    'check' => implode('; ', $check),
                    'level' => 1,
                    '_style' => $check !== [] ? 'warning' : null,
                    '_link' => $url ? ['number' => $url] : [],
                ];
            }
            if ($documents->isEmpty()) {
                $rows[] = ['type' => __('None found'), 'level' => 1];
            } else {
                $rows[] = ['type' => __('Total at the saved rates'), 'base' => round($sectionTotal, 2), '_style' => 'subtotal'];
            }
        }

        $summary = [];
        ksort($byCurrency);
        foreach ($byCurrency as $currency => $amount) {
            $summary[] = ['label' => __('Open in :currency', ['currency' => $currency]), 'value' => number_format($amount, 2), 'type' => 'text'];
        }
        if ($byCurrency === []) {
            $summary[] = ['label' => __('Open Foreign-Currency Documents'), 'value' => 0, 'type' => 'number'];
        }
        $summary[] = ['label' => __('Documents with Rate 1'), 'value' => $rateOne, 'type' => 'number', 'warning' => $rateOne > 0];

        return [
            'columns' => [
                ['key' => 'type', 'label' => __('Type'), 'type' => 'text'],
                ['key' => 'number', 'label' => __('Number'), 'type' => 'text'],
                ['key' => 'party', 'label' => __('Customer / Vendor'), 'type' => 'text'],
                ['key' => 'date', 'label' => __('Date'), 'type' => 'date'],
                ['key' => 'due', 'label' => __('Due Date'), 'type' => 'date'],
                ['key' => 'currency', 'label' => __('Currency / Base'), 'type' => 'text'],
                ['key' => 'open', 'label' => __('Open in Document Currency'), 'type' => 'number'],
                ['key' => 'rate', 'label' => __('Saved Rate'), 'type' => 'text'],
                ['key' => 'base', 'label' => __('Open at Saved Rate'), 'type' => 'money'],
                ['key' => 'check', 'label' => __('Check'), 'type' => 'text'],
            ],
            'rows' => $rows,
            'summary' => $summary,
            'notes' => [
                __('Open posted invoices and bills in a currency other than the base currency, at the rate saved on each document.'),
                __('No current rate is used and nothing is revalued. Revaluing these balances needs a rule from Shakir (question 10).'),
                __('A rate of 1 between two different currencies is shown for checking; the report does not change it.'),
            ],
        ];
    }

    /** "Question 8" or "Questions 6, 7 and 8". */
    private function questions(array $numbers): string
    {
        $numbers = array_values(array_unique($numbers));
        sort($numbers);
        if (count($numbers) === 1) {
            return __('Question :number', ['number' => $numbers[0]]);
        }
        $last = array_pop($numbers);

        return __('Questions :list and :last', ['list' => implode(', ', $numbers), 'last' => $last]);
    }

    private function section(array &$rows, string $title, int $count): void
    {
        $rows[] = ['area' => $title.' ('.$count.')', '_style' => 'section'];
        if ($count === 0) {
            $rows[] = ['area' => __('None found'), 'level' => 1];
        }
    }
}
