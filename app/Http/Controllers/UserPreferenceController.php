<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The signed-in user's own active status and appearance choices. Never another user's. */
class UserPreferenceController extends Controller
{
    public const STATUSES = ['available', 'away', 'busy'];

    public function status(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(self::STATUSES)]]);
        $user = $request->user();
        $user->forceFill(['presence_status' => $data['status']])->save();

        return response()->json(['status' => $user->presence_status]);
    }

    public function appearance(Request $request): JsonResponse
    {
        $data = $request->validate([
            'themeMode' => ['sometimes', Rule::in(['light', 'dark', 'system'])],
            'themeColor' => ['sometimes', Rule::in(['blue', 'purple', 'pink', 'red', 'orange', 'amber', 'green', 'slate'])],
            'sidebarStyle' => ['sometimes', Rule::in(['plain', 'colored', 'gradient'])],
            'sidebarVariant' => ['sometimes', Rule::in(['floating', 'glass', 'wazely', 'minimal'])],
            'toastPosition' => ['sometimes', Rule::in(['top-center', 'top-right', 'bottom-right'])],
        ]);
        $user = $request->user();
        $user->forceFill(['ui_preferences' => array_merge($user->ui_preferences ?? [], $data)])->save();

        return response()->json(['preferences' => $user->ui_preferences]);
    }

    /** Drop the user's own appearance choices so the company defaults apply again. */
    public function resetAppearance(Request $request): JsonResponse
    {
        $request->user()->forceFill(['ui_preferences' => null])->save();

        return response()->json(['preferences' => null]);
    }
}
