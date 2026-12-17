<?php

namespace Tests\Smoke;

use App\Models\AuditLog;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\Audit\AuditDocuments;
use App\Services\Audit\AuditMasterRecords;
use App\Services\AuthSessionService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/** Shared by the tests that send real requests and look at the audit records they leave. The test sets COMPANY. */
trait AuditAssertions
{
    private int $lastId;

    private int $lastJournalId;

    /** Where the records must come from. */
    private string $source = 'screen';

    /** Send every write request first with an audit trail that cannot save. Switch off where a test acts only once. */
    private bool $checkFailure = true;

    private bool $auditBroken = false;

    private function signInAsCompany(): void
    {
        AuditLog::creating(fn () => $this->auditBroken ? throw new \RuntimeException('audit broken') : null);
        Mail::fake();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))])->from('/dashboard');
        $this->mark();
    }

    /**
     * Without its audit record an action must change nothing: the same request is sent first with a broken audit trail,
     * the documents, journals, balances and stock are compared, and then the real request is sent. This also finds an
     * action that changes a document without trying to record it.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        if ($this->checkFailure && $method !== 'GET') {
            $session = session()->all();
            $user = auth()->user();
            $before = $this->books();
            $this->auditBroken = true;
            DB::beginTransaction();
            try {
                parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
                $after = $this->books();
            } finally {
                DB::rollBack();
                $this->auditBroken = false;
            }
            $this->assertSame([], array_keys(array_diff_assoc($after, $before)), "{$method} {$uri} changed these tables without an audit record.");
            session()->flush();
            session()->put($session);
            if ($user) {
                // An import signs the user out at its end. The model is read again: the first request may have changed it.
                $this->actingAs(User::findOrFail($user->id));
            }
            if ($files || collect($parameters)->flatten()->contains(fn ($value) => $value instanceof \Illuminate\Http\UploadedFile)) {
                // Uploaded files are not part of the transaction that undoes the request below.
                return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
            }
            [$changed, $message] = $this->inClosedMonth(fn () => parent::call($method, $uri, $parameters, $cookies, $files, $server, $content), $before);
            session()->flush();
            session()->put($session);
            if ($user) {
                $this->actingAs(User::findOrFail($user->id));
            }
            $posted = $this->postedJournals();
            $response = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
            if ($posted !== $this->postedJournals()) {
                $this->assertSame([], $changed, "{$method} {$uri} changed these tables although its month is closed.");
                // An import tells it in its error report, see AuditImportTest.
                if (!str_contains($uri, 'bulk-imports')) {
                    $this->assertStringContainsString('is closed', $message, "{$method} {$uri} did not say that the month is closed.");
                }
            }

            return $response;
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    /**
     * The same request while every month is closed, undone afterwards. Only a request that changes posted journals has to
     * be refused, which the real request tells.
     * @return array{0: string[], 1: string} the tables it changed, and what it said
     */
    private function inClosedMonth(\Closure $send, array $before): array
    {
        DB::beginTransaction();
        try {
            DB::table('accounting_period_locks')->updateOrInsert(['company_id' => self::COMPANY], ['closed_from' => '2000-01-01', 'closed_through' => '2099-12-31']);
            $response = $send();
            $message = session('error') ?: (session('errors')?->first() ?? (string) ($response->isRedirection() ? '' : $response->getContent()));

            return [array_keys(array_diff_assoc($this->books(), $before)), (string) $message];
        } finally {
            DB::rollBack();
        }
    }

    /** A checksum of everything that counts in the books. */
    private function postedJournals(): string
    {
        return (string) DB::table('journal_entries as j')->leftJoin('journal_entry_items as i', 'i.journal_entry_id', '=', 'j.id')
            ->where('j.created_by', self::COMPANY)->where('j.status', 'posted')
            ->selectRaw("CONCAT(COUNT(*), '-', COALESCE(SUM(CRC32(CONCAT_WS('|', j.id, j.journal_date, COALESCE(i.id, 0), COALESCE(i.account_id, 0), COALESCE(i.debit_amount, 0), COALESCE(i.credit_amount, 0)))), 0)) AS sum")
            ->value('sum');
    }

    /** A checksum of every table with audited documents or their lines, and of the balances and stock they move. */
    private function books(): array
    {
        static $queries = null;
        if ($queries === null) {
            $tables = ['bank_accounts', 'bank_transactions', 'chart_of_accounts', 'warehouse_stocks', 'opening_balances', 'settings', 'model_has_roles', 'role_has_permissions'];
            $definitions = (new \ReflectionMethod(AuditDocuments::class, 'definitions'))->invoke(null, new SalesInvoice())
                + AuditMasterRecords::definitions(new User());
            foreach ($definitions as $class => $definition) {
                $tables[] = (new $class())->getTable();
                foreach (array_keys($definition['lines'] ?? []) as $relation) {
                    $tables[] = (new $class())->{$relation}()->getRelated()->getTable();
                }
            }
            foreach (array_unique($tables) as $table) {
                // Opening a page moves the "last seen" columns of a user. Saving the same values again moves only updated_at.
                $columns = array_diff(Schema::getColumnListing($table), match ($table) {
                    'users' => ['updated_at', 'active_status', 'last_seen_at', 'remember_token'],
                    default => ['updated_at'],
                });
                $values = implode(', ', array_map(fn ($column) => "COALESCE(`{$column}`, '~')", $columns));
                $queries[$table] = "SELECT CONCAT(COUNT(*), '-', COALESCE(SUM(CRC32(CONCAT_WS('|', {$values}))), 0)) AS sum FROM `{$table}`"
                    .(in_array('created_by', $columns, true) ? ' WHERE created_by = '.self::COMPANY : '');
            }
        }

        return array_map(fn ($query) => DB::selectOne($query)->sum, $queries);
    }

    private function mark(): void
    {
        $this->lastId = (int) DB::table('audit_logs')->max('id');
        $this->lastJournalId = (int) DB::table('journal_entries')->max('id');
    }

    /**
     * The records since the last call, as "document action". Every new journal must have exactly one "created" record;
     * journal records are only listed when asked for.
     */
    private function recorded(bool $journals = false): array
    {
        $logs = AuditLog::withRestricted()->where('id', '>', $this->lastId)->orderBy('id')->get();
        $this->assertSame([], $logs->where('company_id', '!=', self::COMPANY)->all());
        $this->assertSame([], $logs->where('source', '!=', $this->source)->all());

        $created = $logs->where('document_type', 'journal_entry')->where('action', 'created')->pluck('document_id')->all();
        $this->assertSame(array_unique($created), $created);
        $this->assertSame([], DB::table('journal_entries')->where('id', '>', $this->lastJournalId)->pluck('id')->diff($created)->all(), 'A journal has no record.');
        $this->mark();

        return $logs->filter(fn ($log) => $journals || $log->document_type !== 'journal_entry')
            ->map(fn ($log) => $log->document_type.' '.$log->action)->sort()->values()->all();
    }

    private function last(string $type): AuditLog
    {
        return AuditLog::withRestricted()->where('document_type', $type)->orderByDesc('id')->firstOrFail();
    }

    private function make(string $class, array $values): Model
    {
        $model = (new $class)->forceFill($values + ['creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $model->save();

        return $model;
    }

    private function ok($response)
    {
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');
        $this->forgetMessages();

        return $response;
    }

    /** The messages of one request must not be taken for those of the next. */
    private function forgetMessages(): void
    {
        session()->forget(['success', 'error', 'errors']);
    }
}
