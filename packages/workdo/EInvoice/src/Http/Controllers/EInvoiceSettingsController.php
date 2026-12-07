<?php

namespace Workdo\EInvoice\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Workdo\EInvoice\Http\Requests\EInvoiceSettingsRequest;

class EInvoiceSettingsController extends Controller
{
    public function store(EInvoiceSettingsRequest $request)
    {
        if (Auth::user()->can('edit-einvoice-settings')) {
            // Only the checked E-Invoice fields: any other key would overwrite unrelated company settings.
            $settings = $request->validated()['settings'];
            try {
                foreach ($settings as $key => $value) {
                    setSetting($key, $value, creatorId(),false);
                }

                return redirect()->back()->with('success', __('E-Invoice settings save successfully.'));
            } catch (\Exception $e) {
                report($e);
                return redirect()->back()->with('error', __('Failed to update einvoice settings: '));
            }
        }
        else
        {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }
}
