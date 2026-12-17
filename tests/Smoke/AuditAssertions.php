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
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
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
                // Opening a page moves the "last seen" columns of a user. Saving the same stock quantity again moves only its time.
                $columns = array_diff(Schema::getColumnListing($table), match ($table) {
                    'users' => ['active_status', 'last_seen_at', 'remember_token', 'updated_at'],
                    'warehouse_stocks' => ['updated_at'],
                    default => [],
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
