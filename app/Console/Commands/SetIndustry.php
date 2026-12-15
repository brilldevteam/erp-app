<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Industry\Industry;
use Illuminate\Console\Command;

class SetIndustry extends Command
{
    protected $signature = 'industry:set {email : Email of the company account} {industry : Profile key from config/industries.php}';

    protected $description = 'Set the industry profile of a company (limits which apps and add-ons it sees)';

    public function handle(): int
    {
        $key = $this->argument('industry');
        if (! in_array($key, Industry::keys(), true)) {
            $this->error('Unknown industry. Use one of: ' . implode(', ', Industry::keys()));

            return self::FAILURE;
        }
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user || $user->type !== 'company') {
            $this->error('No company account with that email.');

            return self::FAILURE;
        }
        Industry::set($user, $key);
        setSetting(Industry::NEEDS_KEY, '', $user->id, false);
        $made = \App\Services\Industry\IndustryDefaults::apply($user, $key);
        $this->info("Company {$user->id} is now: {$key}" . ($made ? " ({$made} starter item categories added)" : ''));

        return self::SUCCESS;
    }
}
