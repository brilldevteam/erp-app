<?php

namespace Workdo\PettyCashManagement\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashAttachment;
use Workdo\PettyCashManagement\Models\PettyCashRequest;
use Workdo\PettyCashManagement\Models\PettyCashRequestLine;
use Workdo\PettyCashManagement\Services\PettyCashAttachmentService;

class PettyCashAttachmentController extends Controller
{
    /** The request or fund, after checking the permission and that the user may see that record. */
    private function record(string $type, int $id, string $action): Model
    {
        $user = Auth::user();

        // A line of a bulk request: same access as its request; documents change only while it can be edited.
        if ($type === PettyCashAttachment::LINE) {
            $line = PettyCashRequestLine::where('created_by', creatorId())->findOrFail($id);
            $request = $this->pettyCashRequest((int) $line->request_id, $action);
            if ($action !== 'view') {
                abort_unless(in_array((string) $request->status, [PettyCashRequest::DRAFT, PettyCashRequest::RETURNED], true), 403,
                    __('Documents can be changed only while the request is a draft or returned for changes.'));
            }

            return $line;
        }

        if ($type === PettyCashAttachment::REQUEST) {
            $record = $this->pettyCashRequest($id, $action);
            // A bulk request keeps its documents on its lines.
            abort_if($record->is_bulk && $action !== 'view', 403, __('Add documents to the lines of a bulk request.'));

            return $record;
        }

        abort_unless($user->can($action === 'view' ? 'view-petty-cashes' : 'edit-petty-cashes'), 403);
        $record = PettyCash::where('created_by', creatorId())->findOrFail($id);
        if (!$user->can('manage-any-petty-cashes')) {
            abort_unless($user->can('manage-own-petty-cashes') && (int) $record->creator_id === (int) $user->id, 404);
        }

        return $record;
    }

    /**
     * Inside a transaction: lock the request (or fund) the document belongs to, then run every access and
     * status check again on the locked row, so a document cannot change after the request was approved.
     */
    private function lockedRecord(string $type, int $id): Model
    {
        if ($type === PettyCashAttachment::LINE) {
            $requestId = PettyCashRequestLine::where('created_by', creatorId())->whereKey($id)->value('request_id');
            abort_unless($requestId, 404);
            PettyCashRequest::where('created_by', creatorId())->whereKey($requestId)->lockForUpdate()->firstOrFail();
            PettyCashRequestLine::whereKey($id)->lockForUpdate()->firstOrFail();
        } elseif ($type === PettyCashAttachment::REQUEST) {
            PettyCashRequest::where('created_by', creatorId())->whereKey($id)->lockForUpdate()->firstOrFail();
        } else {
            PettyCash::where('created_by', creatorId())->whereKey($id)->lockForUpdate()->firstOrFail();
        }

        return $this->record($type, $id, 'edit');
    }

    private function pettyCashRequest(int $id, string $action): PettyCashRequest
    {
        $user = Auth::user();
        abort_unless($user->can($action === 'view' ? 'view-petty-cash-requests' : 'edit-petty-cash-requests'), 403);
        $record = PettyCashRequest::where('created_by', creatorId())->findOrFail($id);
        if (!$user->can('manage-any-petty-cash-requests')) {
            abort_unless($user->can('manage-own-petty-cash-requests')
                && ((int) $record->creator_id === (int) $user->id || (int) $record->user_id === (int) $user->id), 404);
        }

        return $record;
    }

    public function store(Request $request, string $type, int $id, PettyCashAttachmentService $service)
    {
        $this->record($type, $id, 'edit');
        $request->validate(
            array_merge($service::rules(), ['attachments' => 'required|array|min:1|max:' . $service::MAX_FILES]),
            $service::messages()
        );

        $paths = [];
        try {
            DB::transaction(function () use ($request, $type, $id, $service, &$paths) {
                // Check again with the parent locked: an approval may have happened since the check above.
                $record = $this->lockedRecord($type, $id);
                $service->store($type, $record, $request->file('attachments', []), $paths);
            });
        } catch (\Throwable $e) {
            $service->cleanup($paths);
            throw $e;
        }

        return back()->with('success', __('Supporting documents saved.'));
    }

    public function download(Request $request, PettyCashAttachment $attachment)
    {
        $this->record($attachment->attachable_type, (int) $attachment->attachable_id, 'view');
        abort_unless(Storage::disk('local')->exists($attachment->file_path), 404);

        $inline = $request->boolean('preview') && in_array($attachment->file_type, ['application/pdf', 'image/jpeg', 'image/png'], true);

        return Storage::disk('local')->response($attachment->file_path, $attachment->file_name, [
            'Content-Type' => $attachment->file_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $inline ? 'inline' : 'attachment');
    }

    public function destroy(PettyCashAttachment $attachment, PettyCashAttachmentService $service)
    {
        $this->record($attachment->attachable_type, (int) $attachment->attachable_id, 'edit');

        DB::transaction(function () use ($attachment) {
            // Check again with the parent locked: an approval may have happened since the check above.
            $this->lockedRecord($attachment->attachable_type, (int) $attachment->attachable_id);
            $locked = PettyCashAttachment::whereKey($attachment->id)->lockForUpdate()->first();
            abort_unless($locked, 404);
            $locked->update(['removed_by' => Auth::id()]);
            $locked->delete();
        });
        $service->cleanup([$attachment->file_path]);

        return back()->with('success', __('Supporting document removed.'));
    }
}
