<?php

namespace Workdo\EInvoice\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Workdo\Account\Events\CreateCustomer;
use Workdo\Account\Models\Customer;

class CreateCustomerLis
{
    public function handle(CreateCustomer $event)
    {
        if (Module_is_active('EInvoice')) {
            $request = $event->request;
            $customer = $event->customer;
            $newCustomer = Customer::find($customer->id);
            // A form or import without these fields must not empty them.
            foreach (['electronic_address', 'electronic_address_scheme'] as $field) {
                $value = $request->input($field);
                if ($request->has($field) && ($value === null || is_string($value))) {
                    $newCustomer->$field = $value === null ? null : mb_substr($value, 0, 255);
                }
            }
            $newCustomer->save();
        }
    }
}
