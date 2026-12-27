<?php

namespace Workdo\DoubleEntry\Services;

use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Finance phase 2 E2a (PROVISIONAL, Shakir #9): intercompany balances, read-only, plus confirmed document links
 * (plan 14.8). Nothing is written to another company's tables and no journal is made.
 *
 * Access: another company is read only when it is selected on the Group Reporting page AND has an active grant to
 * this company (GroupReporting::available). This is resolved again on every call, including inside the link
 * transaction, so a revoked grant hides the company, its documents and its links at once.
 *
 * Balances are the CURRENT open balance of posted documents (balance_amount x the document's exchange rate), not a
 * dated rebuild; the report says so. Each side is in its own base currency; a pair with different base currencies
 * is shown but not compared. Documents follow the group-company tag kept on them when they were posted.
 */
class IntercompanyBalances
{
    private const OPEN = ['draft', 'cancelled', 'paid', 'void', 'rejected'];
    private const BOOKED = ['draft', 'cancelled', 'void', 'rejected'];
    /** Each home document type and the member document type that mirrors it. */
    public const PAIRS = ['sales_invoice' => 'purchase_invoice', 'purchase_invoice' => 'sales_invoice', 'credit_note' => 'debit_note', 'debit_note' => 'credit_note'];
    private const TABLES = [
        'sales_invoice' => ['sales_invoices', 'invoice_number', 'invoice_date'],
        'purchase_invoice' => ['purchase_invoices', 'invoice_number', 'invoice_date'],
        'credit_note' => ['credit_notes', 'credit_note_number', 'credit_note_date'],
        'debit_note' => ['debit_notes', 'debit_note_number', 'debit_note_date'],
    ];

    public function __construct(private GroupReporting $group)
    {
    }

    public static function ready(): bool
    {
        return Schema::hasTable('intercompany_document_links');
    }

    /** Members this company may read now: selected, with an active grant to this company, not itself. [id => name] */
    public function members(int $home): array
    {
        if (!self::ready() || !GroupReporting::enabled($home) || !Auth::user()?->can('manage-group-reporting')) {
            return [];
        }
        $available = $this->group->available($home);
        $out = [];
        foreach (GroupReporting::selection($home) as $id) {
            if ($id !== $home && isset($available[$id])) {
                $out[$id] = $available[$id];
            }
        }

        return $out;
    }

    private function member(int $home, int $member): string
    {
        $members = $this->members($home);
        if (!isset($members[$member])) {
            abort(404);
        }

        return $members[$member];
    }

    /** Base-currency amount of a document column. */
    private static function base(string $column): string
    {
        return "ROUND($column * COALESCE(NULLIF(exchange_rate, 0), 1), 2)";
    }

    /** One company's figures with one counterparty. */
    private function figures(int $company, int $counterparty, string $from, string $to): array
    {
        $open = fn (string $type) => (float) DB::table(self::TABLES[$type][0])->where('created_by', $company)->where('counterparty_company_id', $counterparty)
            ->whereNotIn('status', self::OPEN)->where('balance_amount', '>', 0)->selectRaw('COALESCE(SUM('.self::base('balance_amount').'), 0) as v')->value('v');
        $booked = fn (string $type) => (float) DB::table(self::TABLES[$type][0])->where('created_by', $company)->where('counterparty_company_id', $counterparty)
            ->whereNotIn('status', self::BOOKED)->whereBetween(self::TABLES[$type][2], [$from, $to])
            ->selectRaw('COALESCE(SUM('.self::base('total_amount').'), 0) as v')->value('v');
        $manual = (float) DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', $company)->where('j.status', 'posted')->where('j.journal_date', '<=', $to)->where('i.counterparty_company_id', $counterparty)
            ->selectRaw('COALESCE(SUM(i.debit_amount) - SUM(i.credit_amount), 0) as v')->value('v');

        return [
            'receivable' => round($open('sales_invoice') - $open('credit_note'), 2),
            'payable' => round($open('purchase_invoice') - $open('debit_note'), 2),
            'sales' => round($booked('sales_invoice') - $booked('credit_note'), 2),
            'purchases' => round($booked('purchase_invoice') - $booked('debit_note'), 2),
            'manual' => round($manual, 2),
        ];
    }

    /** Finance report "Intercompany Balances (Provisional)". */
    public function report(array $filters): array
    {
        $home = creatorId();
        $from = $filters['from_date'];
        $to = $filters['to_date'];
        $columns = [
            ['key' => 'item', 'label' => __('Item'), 'type' => 'text'],
            ['key' => 'home', 'label' => __('This company'), 'type' => 'number'],
            ['key' => 'member', 'label' => __('Group company'), 'type' => 'number'],
            ['key' => 'difference', 'label' => __('Difference'), 'type' => 'number'],
        ];
        $notes = [
            __('Provisional (Shakir #9): read-only. Nothing is posted and no company\'s books change. Eliminations are not made here.'),
            __('Only companies selected on the Group Reporting page that have granted this company access are shown. Revoking a grant removes that company at once.'),
            __('Open balances are the current open balance of posted documents (today), not a balance as of the end date. Period figures use the dates above.'),
            __('Documents count when their customer or vendor is marked as the group company; the mark is kept on each document when it is posted.'),
            __('Each side is shown in its own company currency. A pair with different currencies is not compared.'),
            __('Confirm which documents belong together on the Intercompany documents page; matching is never made by amount alone.'),
        ];
        if (!self::ready() || !GroupReporting::enabled($home)) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('Group reporting is switched off for this company. A user with the right to manage group reporting can switch it on on the Group Reporting page.')]];
        }
        if (!Auth::user()?->can('manage-group-reporting')) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('You do not have the right to see the group report.')]];
        }
        $homeCurrency = GroupReporting::currency($home);
        $rows = [];
        $differences = 0;
        foreach ($this->members($home) as $member => $name) {
            $currency = GroupReporting::currency($member);
            $same = $currency !== null && $homeCurrency !== null && $currency === $homeCurrency;
            $h = $this->figures($home, $member, $from, $to);
            $m = $this->figures($member, $home, $from, $to);
            $diff = function (float $a, float $b) use ($same, &$differences) {
                if (!$same) {
                    return null;
                }
                $d = round($a - $b, 2);
                $differences += abs($d) >= 0.01 ? 1 : 0;

                return $d;
            };
            $links = $this->linkCounts($home, $member);
            $rows[] = ['item' => $name.' ('.($currency ?? __('currency not set')).')'.($same ? '' : ' - '.__('different currency, not compared')), '_style' => 'subtotal'];
            $rows[] = ['item' => __('We sell to them: our receivable / their payable'), 'home' => $h['receivable'], 'member' => $m['payable'], 'difference' => $diff($h['receivable'], $m['payable'])];
            $rows[] = ['item' => __('They sell to us: their receivable / our payable'), 'home' => $h['payable'], 'member' => $m['receivable'], 'difference' => $diff($h['payable'], $m['receivable'])];
            $rows[] = ['item' => __('Period: our sales to them / their purchases from us'), 'home' => $h['sales'], 'member' => $m['purchases'], 'difference' => $diff($h['sales'], $m['purchases'])];
            $rows[] = ['item' => __('Period: our purchases from them / their sales to us'), 'home' => $h['purchases'], 'member' => $m['sales'], 'difference' => $diff($h['purchases'], $m['sales'])];
            // Manual intercompany lines mirror each other: ours plus theirs should net to zero.
            $rows[] = ['item' => __('Intercompany account lines (debit +): ours / theirs; the difference column shows the net, which should be 0'), 'home' => $h['manual'], 'member' => $m['manual'],
                'difference' => $same ? round($h['manual'] + $m['manual'], 2) : null];
            if ($same && abs($h['manual'] + $m['manual']) >= 0.01) {
                $differences++;
            }
            $rows[] = ['item' => __('Confirmed document links / our documents not linked / their documents not linked / possible matches by reference'),
                'home' => $links['confirmed'], 'member' => $links['home_unlinked'].' / '.$links['member_unlinked'], 'difference' => $links['candidates']];
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => __('Group companies shown'), 'value' => count($this->members($home)), 'type' => 'number'],
                ['label' => __('Differences to explain'), 'value' => $differences, 'type' => 'number', 'warning' => $differences > 0],
            ],
            'notes' => $notes,
        ];
    }

    /** Posted documents of one company tagged with the other, with their active link if any. */
    private function documentsOf(int $company, int $counterparty, int $home, int $member): array
    {
        $out = [];
        foreach (self::TABLES as $type => [$table, $number, $date]) {
            $rows = DB::table($table)->where('created_by', $company)->where('counterparty_company_id', $counterparty)->whereNotIn('status', self::BOOKED)
                ->orderByDesc($date)->orderByDesc('id')->limit(500)
                ->get(array_merge(['id', $number.' as number', $date.' as date', 'currency_code', 'total_amount', 'balance_amount', 'status'],
                    $table === 'purchase_invoices' ? ['supplier_invoice_number as reference'] : []));
            foreach ($rows as $row) {
                $out[] = ['type' => $type, 'id' => (int) $row->id, 'number' => (string) $row->number, 'date' => substr((string) $row->date, 0, 10),
                    'currency' => $row->currency_code, 'total' => round((float) $row->total_amount, 2), 'balance' => round((float) $row->balance_amount, 2),
                    'status' => $row->status, 'reference' => $row->reference ?? null];
            }
        }
        $links = DB::table('intercompany_document_links')->where('created_by', $home)->where('member_company_id', $member)->where('active', true)->get();
        $side = $company === $home ? 'home' : 'member';
        $byDoc = $links->keyBy(fn ($l) => $l->{$side.'_type'}.':'.$l->{$side.'_id'});

        return array_map(fn ($d) => $d + ['link_id' => isset($byDoc[$d['type'].':'.$d['id']]) ? (int) $byDoc[$d['type'].':'.$d['id']]->id : null], $out);
    }

    /** Data for the Intercompany documents page of one member (the group drill-down). */
    public function documents(int $member): array
    {
        $home = creatorId();
        $name = $this->member($home, $member);
        $ours = $this->documentsOf($home, $member, $home, $member);
        $theirs = $this->documentsOf($member, $home, $home, $member);
        // Possible matches: our invoice number as their bill's supplier reference, or their invoice number as ours.
        $candidates = [];
        foreach ($ours as $o) {
            foreach ($theirs as $t) {
                if ($o['link_id'] || $t['link_id'] || self::PAIRS[$o['type']] !== $t['type']) {
                    continue;
                }
                $ref = fn ($bill, $invoice) => $bill['reference'] && strcasecmp(trim((string) $bill['reference']), trim($invoice['number'])) === 0;
                if (($t['type'] === 'purchase_invoice' && $ref($t, $o)) || ($o['type'] === 'purchase_invoice' && $ref($o, $t))) {
                    $candidates[] = ['home_type' => $o['type'], 'home_id' => $o['id'], 'member_type' => $t['type'], 'member_id' => $t['id']];
                }
            }
        }

        return ['member' => ['id' => $member, 'name' => $name, 'currency' => GroupReporting::currency($member)], 'homeCurrency' => GroupReporting::currency($home),
            'ours' => $ours, 'theirs' => $theirs, 'candidates' => $candidates,
            'links' => DB::table('intercompany_document_links')->where('created_by', $home)->where('member_company_id', $member)->orderByDesc('id')->limit(200)->get()];
    }

    private function linkCounts(int $home, int $member): array
    {
        $d = $this->documents($member);

        return ['confirmed' => collect($d['links'])->where('status', 'confirmed')->count(),
            'home_unlinked' => collect($d['ours'])->whereNull('link_id')->count(), 'member_unlinked' => collect($d['theirs'])->whereNull('link_id')->count(),
            'candidates' => count($d['candidates'])];
    }

    /** Confirm that a document of ours and one of theirs are the same transaction. Rechecked under lock. */
    public function confirm(int $member, string $homeType, int $homeId, string $memberType, int $memberId): int
    {
        $home = creatorId();

        return DB::transaction(function () use ($home, $member, $homeType, $homeId, $memberType, $memberId) {
            $this->member($home, $member);   // grant and selection checked inside the transaction
            if (!isset(self::PAIRS[$homeType]) || self::PAIRS[$homeType] !== $memberType) {
                throw ValidationException::withMessages(['link' => __('These two kinds of document do not belong together.')]);
            }
            $ours = $this->lockDoc($homeType, $homeId, $home, $member);
            $theirs = $this->lockDoc($memberType, $memberId, $member, $home);
            if (strtoupper((string) $ours->currency_code) !== strtoupper((string) $theirs->currency_code)) {
                throw ValidationException::withMessages(['link' => __('The two documents are in different currencies, so they cannot be linked.')]);
            }
            try {
                $id = DB::table('intercompany_document_links')->insertGetId([
                    'created_by' => $home, 'home_type' => $homeType, 'home_id' => $homeId, 'member_company_id' => $member, 'member_type' => $memberType,
                    'member_id' => $memberId, 'currency_code' => $ours->currency_code, 'home_amount' => round((float) $ours->total_amount, 2),
                    'member_amount' => round((float) $theirs->total_amount, 2), 'status' => 'confirmed', 'active' => true, 'confirmed_by' => Auth::id(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['link' => __('One of these documents is already linked.')]);
            }
            app(AuditTrail::class)->summary('intercompany_link', $home, $id, (string) $ours->number, 'created', [
                'member_company_id' => $member, 'member_document' => $memberType.' '.$theirs->number,
                'home_amount' => round((float) $ours->total_amount, 2), 'member_amount' => round((float) $theirs->total_amount, 2),
            ]);

            return $id;
        });
    }

    public function cancel(int $member, int $linkId, string $reason): void
    {
        $home = creatorId();
        DB::transaction(function () use ($home, $member, $linkId, $reason) {
            $this->member($home, $member);
            $link = DB::table('intercompany_document_links')->where('id', $linkId)->where('created_by', $home)->where('member_company_id', $member)->lockForUpdate()->first();
            if (!$link || $link->status !== 'confirmed') {
                throw ValidationException::withMessages(['link' => __('This link is not active.')]);
            }
            DB::table('intercompany_document_links')->where('id', $linkId)->update(['status' => 'cancelled', 'active' => null, 'cancelled_by' => Auth::id(),
                'cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 500), 'updated_at' => now()]);
            app(AuditTrail::class)->summary('intercompany_link', $home, $linkId, $link->home_type.' '.$link->home_id, 'cancelled', ['reason' => $reason]);
        });
    }

    private function lockDoc(string $type, int $id, int $company, int $counterparty): object
    {
        [$table, $number] = self::TABLES[$type];
        $doc = DB::table($table)->where('id', $id)->where('created_by', $company)->lockForUpdate()
            ->first(['id', $number.' as number', 'currency_code', 'total_amount', 'status', 'counterparty_company_id']);
        if (!$doc || in_array($doc->status, self::BOOKED, true) || (int) $doc->counterparty_company_id !== $counterparty) {
            throw ValidationException::withMessages(['link' => __('The document is not a posted document marked for this group company.')]);
        }

        return $doc;
    }
}
