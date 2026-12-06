<?php

namespace Workdo\Hrm\Http\Controllers;

use App\Models\User;
use Workdo\Hrm\Models\HrmDocument;
use Workdo\Hrm\Http\Requests\StoreHrmDocumentRequest;
use Workdo\Hrm\Http\Requests\UpdateHrmDocumentRequest;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Hrm\Models\DocumentCategory;
use Workdo\Hrm\Events\CreateDocument;
use Workdo\Hrm\Events\DestroyDocument;
use Workdo\Hrm\Events\UpdateDocument;

class HrmDocumentController extends Controller
{
    public function index()
    {
        if(Auth::user()->can('manage-hrm-documents')){
            $documents = HrmDocument::with(['uploadedBy:id,name', 'approvedBy:id,name', 'documentCategory:id,document_type'])
                ->where(function($q) {
                    if(Auth::user()->can('manage-any-hrm-documents')) {
                        $q->where('created_by', creatorId());
                    } elseif(Auth::user()->can('manage-own-hrm-documents')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('title'), function($q) {
                    $q->where('title', 'like', '%' . request('title') . '%');
                })
                ->when(request('document_category_id') && request('document_category_id') !== '', fn($q) => $q->where('document_category_id', request('document_category_id')))
                ->when(request('status') && request('status') !== '', fn($q) => $q->where('status', request('status')))
                ->when(request('sort'), fn($q) => $q->orderBy(request('sort'), request('direction', 'asc')), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            // Company-wide totals for the summary cards, limited exactly like the list above.
            $documentScope = HrmDocument::query()->where(function ($q) {
                if (Auth::user()->can('manage-any-hrm-documents')) {
                    $q->where('created_by', creatorId());
                } elseif (Auth::user()->can('manage-own-hrm-documents')) {
                    $q->where('creator_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            });
            $summary = [
                'total' => (clone $documentScope)->count(),
                'pending' => (clone $documentScope)->where('status', 'pending')->count(),
                'approved' => (clone $documentScope)->where('status', 'approve')->count(),
                'rejected' => (clone $documentScope)->where('status', 'reject')->count(),
            ];

            return Inertia::render('Hrm/HrmDocuments/Index', [
                'documents' => $documents,
                'summary' => $summary,
                'documentcategories' => DocumentCategory::where('status',1)->where('created_by', creatorId())->select('id', 'document_type')->get(),
                'users' => User::where('created_by', creatorId())->select('id', 'name')->get(),
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function folderBrowser(DocumentCategory $documentCategory)
    {
        if ((int) $documentCategory->created_by !== (int) creatorId()) {
            abort(404);
        }
        if(Auth::user()->can('view-hrm-documents') || Auth::user()->can('manage-hrm-documents')){
            $documents = HrmDocument::with(['uploadedBy:id,name,avatar,email', 'approvedBy:id,name,avatar,email', 'documentCategory:id,id,document_type'])
                ->where('document_category_id', $documentCategory->id)
                ->where(function($q) {
                    if(Auth::user()->can('manage-any-hrm-documents')) {
                        $q->where('created_by', creatorId());
                    } elseif(Auth::user()->can('manage-own-hrm-documents') || Auth::user()->can('view-hrm-documents')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->latest()
                ->get();

            $documentCategories = DocumentCategory::where('status', 1)
                ->where('created_by', creatorId())
                ->get();

            return Inertia::render('Hrm/HrmDocuments/FolderBrowser', [
                'documentCategory' => [
                    'id' => $documentCategory->id,
                    'document_type' => $documentCategory->document_type
                ],
                'documents' => [
                    'data' => $documents
                ],
                'documentcategories' => $documentCategories,
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreHrmDocumentRequest $request)
    {
        if(Auth::user()->can('create-hrm-documents')){
            $validated = $request->validated();

            $document = new HrmDocument();
            $document->title = $validated['title'];
            $document->description = $validated['description'];
            $document->document_category_id = $validated['document_category_id'];
            $document->document = basename($validated['document']);
            $document->uploaded_by  = Auth::id();
            $document->creator_id = Auth::id();
            $document->created_by = creatorId();
            $document->save();

            CreateDocument::dispatch($request, $document);

            return redirect()->route('hrm.documents.index')->with('success', __('The document has been created successfully.'));
        }
        else{
            return redirect()->route('hrm.documents.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateHrmDocumentRequest $request, HrmDocument $hrmDocument)
    {
        if(Auth::user()->can('edit-hrm-documents')){
            $validated = $request->validated();

            $hrmDocument->title = $validated['title'];
            $hrmDocument->description = $validated['description'];
            $hrmDocument->document_category_id = $validated['document_category_id'];
            $hrmDocument->document = basename($validated['document']);
            $hrmDocument->save();

            UpdateDocument::dispatch($request, $hrmDocument);

            return redirect()->back()->with('success', __('The document details are updated successfully.'));
        }
        else{
            return redirect()->route('hrm.documents.index')->with('error', __('Permission denied'));
        }
    }

    public function updateStatus(HrmDocument $hrmDocument)
    {
        if(Auth::user()->can('manage-hrm-documents-status')){
            $validated = request()->validate([
                'status' => 'required|in:pending,approve,reject',
            ]);

            $hrmDocument->status = $validated['status'];
            
            if($validated['status'] != 'pending') {
                $hrmDocument->effective_date = now()->toDateString();
                $hrmDocument->approved_by = Auth::id();
            }
            
            $hrmDocument->save();

            return redirect()->back()->with('success', __('The document status has been updated successfully.'));
        }
        else{
            return redirect()->route('hrm.documents.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(HrmDocument $hrmDocument)
    {
        if(Auth::user()->can('delete-hrm-documents')){
            $categoryId = $hrmDocument->document_category_id;
            DestroyDocument::dispatch($hrmDocument);
            $hrmDocument->delete();
            return redirect()->route('hrm.documents.folder-browser', $categoryId)->with('success', __('The document has been deleted.'));
        }
        else{
            return redirect()->route('hrm.documents.index')->with('error', __('Permission denied'));
        }
    }
}
