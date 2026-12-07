<?php

namespace Workdo\Contract\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\SerializesModels;
use Workdo\Contract\Models\ContractRenewal;

class CreateContractRenewal
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Request $request,
        public ContractRenewal $renewal
    ) {}
}
