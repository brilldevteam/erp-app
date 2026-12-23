<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\HrAdvanced\Http\Requests\FormSignatureRequest;
use Workdo\HrAdvanced\Services\Forms\SignatureService;

/**
 * The signed-in user's own stored signature (used for one-tap approval from the inbox). Any signed-in company user may keep one; nobody can see
 * or change another user's. The image lives on the private disk and is only served to its owner through the image route.
 *
 * show GET hra.forms.signature -> 'HrAdvanced/Forms/Signature'
 *   props: signature: {has_signature: bool, image_url|null, updated_at|null 'Y-m-d H:i'}, limits: {max_kb: 300, max_width: 2000, max_height: 1000}
 * image GET hra.forms.signature.image -> the user's stored image (private, no-store) or 404
 * save POST hra.forms.signature.save   body: signature_data (PNG data URL drawn on screen) OR image (PNG/JPG file, 300 KB at most); replaces the stored one.
 *   Errors: signature_data / image ("not valid", "too large"). Redirects back with flash success.
 * destroy DELETE hra.forms.signature.destroy -> removes the stored signature (forms already signed keep their own copy of the image).
 */
class SignatureController extends HrAdvancedController
{
    public function __construct(private SignatureService $signatures)
    {
    }

    public function show()
    {
        $row = $this->signatures->stored(Auth::user(), $this->cid());

        return Inertia::render('HrAdvanced/Forms/Signature', [
            'signature' => [
                'has_signature' => $row !== null, 'image_url' => $row ? route('hra.forms.signature.image') : null,
                'updated_at' => $row?->updated_at?->format('Y-m-d H:i'),
            ],
            'limits' => ['max_kb' => 300, 'max_width' => 2000, 'max_height' => 1000],
        ]);
    }

    public function image()
    {
        $row = $this->signatures->stored(Auth::user(), $this->cid());
        $binary = $row ? $this->signatures->storedBinary($row) : null;
        abort_unless($binary !== null, 404);
        $info = @getimagesizefromstring($binary);

        return response($binary, 200, ['Content-Type' => $info['mime'] ?? 'image/png', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function save(FormSignatureRequest $request)
    {
        $this->signatures->saveStored(Auth::user(), $this->cid(), $request->input('signature_data'), $request->file('image'));

        return back()->with('success', __('Your signature has been saved.'));
    }

    public function destroy()
    {
        $this->signatures->deleteStored(Auth::user(), $this->cid());

        return back()->with('success', __('Your stored signature has been removed.'));
    }
}
