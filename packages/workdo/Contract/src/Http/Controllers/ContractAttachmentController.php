<?php

namespace Workdo\Contract\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Workdo\Contract\Models\Contract;
use Workdo\Contract\Models\ContractAttachment;

class ContractAttachmentController extends Controller
{
    public function store(Request $request, Contract $contract)
    {
        if (Auth::user()->can('create-contract-attachments')) {
            Contract::visible()->findOrFail($contract->id);

            if (!$request->has('media_paths')) {
                return back()->with('error', __('No media_paths provided'));
            }

            $mediaPaths = $request->input('media_paths');
            if (!is_array($mediaPaths) || empty($mediaPaths)) {
                return back()->with('error', __('Invalid media paths'));
            }

            foreach ($mediaPaths as $mediaPath) {
                if (!empty($mediaPath) && is_string($mediaPath)) {
                    // Only files from this company's own media library
                    $mediaFile = Media::where('file_name', basename($mediaPath))->where('created_by', creatorId())->first();
                    if (!$mediaFile) {
                        return back()->with('error', __('Invalid media paths'));
                    }

                    $attachment = new ContractAttachment();
                    $attachment->contract_id = $contract->id;
                    $attachment->file_name = $mediaFile->name;
                    $attachment->file_path = basename($mediaPath);
                    $attachment->uploaded_by = Auth::id();
                    $attachment->creator_id = Auth::id();
                    $attachment->created_by = creatorId();
                    $attachment->save();
                }
            }

            return back()->with('success', __('The attachment has been uploaded successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(ContractAttachment $attachment)
    {
        if (Auth::user()->can('delete-contract-attachments') && $this->ownsEntry($attachment)) {

            $attachment->delete();
            return back()->with('success', __('The attachment has been deleted.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    /** Same rule as the screen: people change only their own entries, the company owner changes all. */
    private function ownsEntry(ContractAttachment $attachment): bool
    {
        return in_array(Auth::id(), [(int) $attachment->uploaded_by, (int) $attachment->created_by], true);
    }
}
