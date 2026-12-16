<?php

namespace Tests\Smoke;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Shared by the tests that send real requests and look at the audit records they leave. The test sets COMPANY. */
trait AuditAssertions
{
    private int $lastId;

    private int $lastJournalId;

    /** Where the records must come from. */
    private string $source = 'screen';

    private function signInAsCompany(): void
    {
        Mail::fake();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))])->from('/dashboard');
        $this->mark();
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
