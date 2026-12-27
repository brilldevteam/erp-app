<?php

namespace Tests\Smoke;

use Illuminate\Support\Facades\DB;
use Workdo\HrAdvanced\Services\Approval\ApprovalSubjectHandler;

/** Subject handler used by the tests: records every call; can be told to fail on the final approval. */
class FakeApprovalSubjectHandler implements ApprovalSubjectHandler
{
    public static array $calls = [];
    public static bool $failOnApproved = false;

    public function onStepApproved($r, $step, $actor, array $payload): void
    {
        self::$calls[] = ['stepApproved', $step->id, $payload];
    }

    public function onApproved($r, $actor, array $payload): void
    {
        self::$calls[] = ['approved', $r->id, DB::transactionLevel()];
        if (self::$failOnApproved) {
            throw new \RuntimeException('posting failed');
        }
    }

    public function onRejected($r, $actor, string $comment): void
    {
        self::$calls[] = ['rejected', $r->id, $comment];
    }

    public function onReturned($r, $actor, string $comment): void
    {
        self::$calls[] = ['returned', $r->id, $comment];
    }

    public function onCancelled($r, $actor, string $reason): void
    {
        self::$calls[] = ['cancelled', $r->id, $reason];
    }

    public function summary($r): array
    {
        return ['title_en' => 'Fake request', 'title_ar' => 'طلب', 'number' => 'FK-' . $r->subject_id, 'url' => '/fake/' . $r->subject_id, 'act_url' => '/fake/' . $r->subject_id . '/act', 'requires_signature' => true];
    }

    public static function count(string $what): int
    {
        return count(array_filter(self::$calls, fn ($c) => $c[0] === $what));
    }
}
