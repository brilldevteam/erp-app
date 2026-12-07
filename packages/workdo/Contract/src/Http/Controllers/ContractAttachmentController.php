<?php

namespace Workdo\Contract\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Workdo\Contract\Models\Contract;
use Workdo\Contract\Models\ContractAttachment;

class ContractAttachmentController extends Controller
{
    public function store(Request $request, Contract $contract)
    {
        if (Auth::user()->can('create-contract-attachments')) {
            if (!$request->has('media_paths')) {
                return back()->with('error', __('No media_paths provided'));
            }

            $mediaPaths = $request->input('media_paths');
            if (!is_array($mediaPaths) || empty($mediaPaths)) {
                return back()->with('error', __('Invalid media paths'));
            }

            foreach ($mediaPaths as $mediaPath) {
                if (!empty($mediaPath)) {
                    $cleanPath = ltrim($mediaPath, '/');
                    $mediaFile = Media::where('file_name', basename($mediaPath))->first();

                    $attachment = new ContractAttachment();
                    $attachment->contract_id = $contract->id;
                    $attachment->file_name = $mediaFile ? $mediaFile->name : basename($mediaPath);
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
        if (Auth::user()->can('delete-contract-attachments')) {

            $attachment->delete();
            return back()->with('success', __('The attachment has been deleted.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }
}
