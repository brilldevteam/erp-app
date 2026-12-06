<?php

namespace Workdo\Account\Listeners;

use App\Events\UpdateUser;
use Workdo\Account\Models\Customer;
use Workdo\Account\Models\Vendor;

class UpdateUserListener
{
    // Keep the customer / vendor contact person in sync with its linked user
    public function handle(UpdateUser $event)
    {
        if (Module_is_active('Account')) {
            $user = $event->user;

            $record = null;
            if ($user->type == 'client') {
                $record = Customer::where('user_id', $user->id)->first();
            } elseif ($user->type == 'vendor') {
                $record = Vendor::where('user_id', $user->id)->first();
            }

            if ($record) {
                $record->contact_person_name = $user->name;
                $record->contact_person_email = $user->email;
                $record->contact_person_mobile = $user->mobile_no;
                $record->save();
            }
        }
    }
}
