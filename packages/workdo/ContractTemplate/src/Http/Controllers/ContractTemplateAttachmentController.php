<?php

namespace Workdo\ContractTemplate\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Workdo\Contract\Models\Contract;
use Workdo\Contract\Models\ContractAttachment;
use Illuminate\Http\Request;

class ContractTemplateAttachmentController extends Controller
{
    public function store(Request $request, Contract $contractTemplate)
    {
        if (Auth::user()->can('create-contract-template-attachments') && Contract::visibleTemplates()->whereKey($contractTemplate->id)->exists()) {
            $validated = $request->validate([
                'media_paths' => 'required|array',
                'media_paths.*' => 'required|string'
            ]);

            foreach ($validated['media_paths'] as $mediaPath) {
                // Only files from this company's own media library
                $mediaFile = Media::where('file_name', basename($mediaPath))->where('created_by', creatorId())->first();
                if (!$mediaFile) {
                    return back()->with('error', __('Invalid media paths'));
                }

                $contractTemplate->attachments()->create([
                    'file_name' => $mediaFile->name,
                    'file_path' => basename($mediaPath),
                    'uploaded_by' => Auth::id(),
                    'creator_id' => Auth::id(),
                    'created_by' => creatorId(),
                ]);
            }

            return back()->with('success', __('The attachments have been uploaded successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(ContractAttachment $attachment)
    {
        if (
            Auth::user()->can('delete-contract-template-attachments') &&
            Contract::visibleTemplates()->whereKey($attachment->contract_id)->exists() &&
            in_array(Auth::id(), [(int) $attachment->uploaded_by, (int) $attachment->created_by], true)
        ) {
            $attachment->delete();
            return back()->with('success', __('The attachment has been deleted.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }
}
