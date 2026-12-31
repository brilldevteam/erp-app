<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ControlReports
{
    /** create permission => the approve/post permission that should sit with someone else */
    private const DUTY_PAIRS = [
        'create-expenses' => 'approve-expenses',
        'create-revenues' => 'approve-revenues',
        'create-purchase-orders' => 'approve-purchase-orders',
        'create-purchase-invoices' => 'post-purchase-invoices',
        'create-sales-invoices' => 'post-sales-invoices',
        'create-credit-notes' => 'approve-credit-notes',
        'create-debit-notes' => 'approve-debit-notes',
        'create-petty-cash-requests' => 'approve-petty-cash-requests',
        'create-reimbursements' => 'approve-reimbursements',
        'create-bank-transfers' => 'approve-bank-transfer-requests',
        'create-journal-entries' => 'approve-journal-entries',
    ];

    public function __construct(private PartyNames $parties, private SourceDocuments $sources)
    {
    }

    /** Documents saved but not posted on or before the date: they are not in the books yet. */
    public function unpostedDocuments(array $filters): array
    {
        $asOf = $filters['as_of_date'];
        $sources = [
            [__('Sales Invoice'), 'sales_invoices', 'invoice_number', 'invoice_date', 'total_amount', ['draft'], 'customer'],
            [__('Bill'), 'purchase_invoices', 'invoice_number', 'invoice_date', 'total_amount', ['draft'], 'vendor'],
            [__('Credit Note'), 'credit_notes', 'credit_note_number', 'credit_note_date', 'total_amount', ['draft'], 'customer'],
            [__('Debit Note'), 'debit_notes', 'debit_note_number', 'debit_note_date', 'total_amount', ['draft'], 'vendor'],
            [__('Expense'), 'expenses', 'expense_number', 'expense_date', 'amount', ['draft', 'approved'], null],
            [__('Revenue'), 'revenues', 'revenue_number', 'revenue_date', 'amount', ['draft', 'approved'], null],
            [__('Journal Entry'), 'journal_entries', 'journal_number', 'journal_date', null, ['draft'], null],
        ];

        $documents = [];
        foreach ($sources as [$label, $table, $numberColumn, $dateColumn, $amountColumn, $statuses, $partyType]) {
            $columns = ['id', $numberColumn.' as number', $dateColumn.' as doc_date', 'status', 'creator_id'];
            if ($amountColumn) {
                $columns[] = $amountColumn.' as amount';
            }
            if ($partyType) {
                $columns[] = $partyType.'_id as party_id';
            }
            $rows = DB::table($table)
                ->where('created_by', creatorId())
                ->whereIn('status', $statuses)
                ->where($dateColumn, '<=', $asOf)
                ->get($columns);
            foreach ($rows as $row) {
                $documents[] = ['label' => $label, 'party_type' => $partyType, 'row' => $row, 'table' => $table];
            }
        }

        $journalTotals = DB::table('journal_entry_items')
            ->whereIn('journal_entry_id', collect($documents)->where('table', 'journal_entries')->pluck('row.id')->all() ?: [0])
            ->groupBy('journal_entry_id')
            ->selectRaw('journal_entry_id, SUM(debit_amount) as total')
            ->pluck('total', 'journal_entry_id');

        $customers = $this->parties->customers(collect($documents)->where('party_type', 'customer')->pluck('row.party_id')->all());
        $vendors = $this->parties->vendors(collect($documents)->where('party_type', 'vendor')->pluck('row.party_id')->all());
        $creators = $this->parties->users(collect($documents)->pluck('row.creator_id')->all());

        $rows = [];
        $total = 0.0;
        $asOfDate = Carbon::parse($asOf);
        foreach ($documents as $document) {
            $row = $document['row'];
            $amount = $document['table'] === 'journal_entries' ? (float) ($journalTotals[$row->id] ?? 0) : (float) ($row->amount ?? 0);
            $party = match ($document['party_type']) {
                'customer' => $customers[$row->party_id] ?? '',
                'vendor' => $vendors[$row->party_id] ?? '',
                default => '',
            };
            $rows[] = [
                'type' => $document['label'],
                'number' => $row->number,
                'date' => substr((string) $row->doc_date, 0, 10),
                'party' => $party,
                'status' => ucfirst((string) $row->status),
                'created_by' => $creators[$row->creator_id] ?? '',
                'days' => (int) Carbon::parse($row->doc_date)->diffInDays($asOfDate),
                'amount' => round($amount, 2),
                '_link' => ['number' => $this->sources->url(match ($document['table']) {
                    'sales_invoices' => 'sales_invoice',
                    'purchase_invoices' => 'purchase_invoice',
                    'credit_notes' => 'credit_note',
                    'debit_notes' => 'debit_note',
                    'expenses' => 'expense',
                    'revenues' => 'revenue',
                    default => 'journal',
                }, (int) $row->id, $row->number)],
            ];
            $total += $amount;
        }
        usort($rows, fn ($a, $b) => [$a['type'], $a['date']] <=> [$b['type'], $b['date']]);
        $rows[] = ['type' => __('Total'), 'amount' => round($total, 2), '_style' => 'total'];

        return [
            'columns' => [
                ['key' => 'type', 'label' => __('Document'), 'type' => 'text'],
                ['key' => 'number', 'label' => __('Number'), 'type' => 'text'],
                ['key' => 'date', 'label' => __('Date'), 'type' => 'date'],
                ['key' => 'party', 'label' => __('Customer / Vendor'), 'type' => 'text'],
                ['key' => 'status', 'label' => __('Status'), 'type' => 'text'],
                ['key' => 'created_by', 'label' => __('Created By'), 'type' => 'text'],
                ['key' => 'days', 'label' => __('Days Waiting'), 'type' => 'number'],
                ['key' => 'amount', 'label' => __('Amount'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Unposted Documents'), 'value' => count($rows) - 1, 'type' => 'number', 'warning' => count($rows) > 1],
                ['label' => __('Total Amount'), 'value' => round($total, 2), 'type' => 'money'],
            ],
            'notes' => [__('These documents are dated on or before the date but are not posted, so they are not in the books or the reports.')],
        ];
    }

    /** Staff users, their roles, permissions, last sign-in and duty conflicts (create and approve the same thing). */
    public function userAccess(array $filters): array
    {
        $users = DB::table('users')
            ->where(fn ($q) => $q->where('id', creatorId())->orWhere(fn ($q) => $q->where('created_by', creatorId())->whereNotIn('type', ['client', 'vendor'])))
            ->orderByRaw('id = ? DESC', [creatorId()])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'type', 'is_disable', 'is_enable_login']);

        $userIds = $users->pluck('id')->all();
        $userModel = \App\Models\User::class;

        $roles = DB::table('model_has_roles as mr')
            ->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->where('mr.model_type', $userModel)
            ->whereIn('mr.model_id', $userIds)
            ->get(['mr.model_id', 'r.id as role_id', 'r.name']);

        $rolePermissions = DB::table('role_has_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->whereIn('rp.role_id', $roles->pluck('role_id')->unique()->all() ?: [0])
            ->get(['rp.role_id', 'p.name']);
        $directPermissions = DB::table('model_has_permissions as mp')
            ->join('permissions as p', 'p.id', '=', 'mp.permission_id')
            ->where('mp.model_type', $userModel)
            ->whereIn('mp.model_id', $userIds)
            ->get(['mp.model_id', 'p.name']);

        $lastLogin = DB::table('login_histories')
            ->whereIn('user_id', $userIds)
            ->groupBy('user_id')
            ->selectRaw('user_id, MAX(date) as last_date')
            ->pluck('last_date', 'user_id');

        $permissionsByRole = $rolePermissions->groupBy('role_id')->map(fn ($items) => $items->pluck('name')->all());
        $rows = [];
        $conflictUsers = 0;
        foreach ($users as $user) {
            $userRoles = $roles->where('model_id', $user->id);
            $permissions = $directPermissions->where('model_id', $user->id)->pluck('name')->all();
            foreach ($userRoles as $role) {
                $permissions = array_merge($permissions, $permissionsByRole[$role->role_id] ?? []);
            }
            $permissions = array_flip(array_unique($permissions));
            $isOwner = (int) $user->id === (int) creatorId();

            $conflicts = [];
            if (!$isOwner) {
                foreach (self::DUTY_PAIRS as $create => $approve) {
                    if (isset($permissions[$create], $permissions[$approve])) {
                        $conflicts[] = str_replace('create-', '', $create);
                    }
                }
            }
            if ($conflicts) {
                $conflictUsers++;
            }

            $rows[] = [
                'name' => $user->name,
                'email' => $user->email,
                'type' => $isOwner ? __('Company owner') : ucfirst((string) $user->type),
                'roles' => $userRoles->pluck('name')->implode(', '),
                'permissions' => $isOwner ? __('All') : count($permissions),
                'status' => $user->is_disable ? __('Disabled') : ($user->is_enable_login ? __('Active') : __('Login off')),
                'last_login' => isset($lastLogin[$user->id]) ? substr((string) $lastLogin[$user->id], 0, 10) : __('Never'),
                'conflicts' => $conflicts ? implode(', ', $conflicts) : '',
                '_style' => $conflicts ? 'warning' : null,
            ];
        }

        return [
            'columns' => [
                ['key' => 'name', 'label' => __('User'), 'type' => 'text'],
                ['key' => 'email', 'label' => __('Email'), 'type' => 'text'],
                ['key' => 'type', 'label' => __('Type'), 'type' => 'text'],
                ['key' => 'roles', 'label' => __('Roles'), 'type' => 'text'],
                ['key' => 'permissions', 'label' => __('Permissions'), 'type' => 'text'],
                ['key' => 'status', 'label' => __('Status'), 'type' => 'text'],
                ['key' => 'last_login', 'label' => __('Last Sign-in'), 'type' => 'text'],
                ['key' => 'conflicts', 'label' => __('Can Create and Approve'), 'type' => 'text'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Users'), 'value' => count($rows), 'type' => 'number'],
                ['label' => __('Users with Duty Conflicts'), 'value' => $conflictUsers, 'type' => 'number', 'warning' => $conflictUsers > 0],
            ],
            'notes' => [
                __('A duty conflict = the same person can both create and approve (or post) the same kind of document.'),
                __('Customers and vendors with portal access are not listed.'),
            ],
        ];
    }
}
