<?php

namespace Workdo\Contract\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Workdo\Contract\Models\ContractRenewal;

class DestroyContractRenewal
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ContractRenewal $renewal
    ) {}
}
