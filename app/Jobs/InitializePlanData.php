<?php

namespace App\Jobs;

use App\Events\DefaultData;
use App\Events\GivePermissionToRole;
use App\Models\User;
use App\Services\Audit\CompanySetupAudit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class InitializePlanData implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 3;

    public function __construct(
        public int $userId,
        public string $modules,
        public ?int $clientRoleId = null,
        public ?int $staffRoleId = null,
        public ?int $actorId = null,
    ) {}

    public function handle(CompanySetupAudit $audit): void
    {
        // A job queued before actorId existed does not have it.
        $audit->run($this->userId, fn () => $this->addData(), ['modules' => $this->modules], User::find($this->actorId ?? null));
    }

    private function addData(): void
    {
        DefaultData::dispatch($this->userId, $this->modules);

        if ($this->clientRoleId) {
            GivePermissionToRole::dispatch($this->clientRoleId, 'client', $this->modules);
        }

        if ($this->staffRoleId) {
            GivePermissionToRole::dispatch($this->staffRoleId, 'staff', $this->modules);
        }
    }
}
