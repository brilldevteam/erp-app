<?php

namespace Workdo\Account\Exceptions;

use Illuminate\Http\Request;

/** Someone tried to change the books of a closed month. The message is meant for the user. */
class PeriodClosedException extends \RuntimeException
{
    /** Expected, so not an error for the log. */
    public function report(): bool
    {
        return true;
    }

    /** Used where the code around the posting does not show the message itself. */
    public function render(Request $request)
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['success' => false, 'message' => $this->getMessage(), 'errors' => null], 422);
        }

        return back()->with('error', $this->getMessage());
    }
}
