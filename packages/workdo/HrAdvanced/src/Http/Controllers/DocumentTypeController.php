<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\HrAdvanced\Http\Requests\DocumentTypeRequest;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentType;

/**
 * Document types. All actions need manage-hra-document-types.
 *
 * index -> Inertia 'HrAdvanced/DocumentTypes/Index'
 *   props: documentTypes: Array<{id, code, name_en, name_ar|null, requires_number: bool, is_core: bool, alert_days: number[],
 *            is_active: bool, documents_count: int}>
 * store body: code (a-z0-9_), name_en, name_ar?, requires_number?, is_core?, alert_days? (int[] days before expiry, default [90,60,30]), is_active?
 * update: same, code cannot change. destroy refused while the type has documents.
 */
class DocumentTypeController extends HrAdvancedController
{
    public function index()
    {
        if (!$this->can('manage-hra-document-types')) {
            return $this->denied();
        }
        $types = HrDocumentType::forCompany($this->cid())->orderBy('name_en')->get()->map(fn (HrDocumentType $t) => [
            'id' => $t->id,
            'code' => $t->code,
            'name_en' => $t->name_en,
            'name_ar' => $t->name_ar,
            'requires_number' => (bool) $t->requires_number,
            'is_core' => (bool) $t->is_core,
            'alert_days' => $t->alert_days ?: [90, 60, 30],
            'is_active' => (bool) $t->is_active,
            'documents_count' => HrDocument::forCompany($this->cid())->where('document_type_id', $t->id)->count(),
        ]);

        return Inertia::render('HrAdvanced/DocumentTypes/Index', ['documentTypes' => $types]);
    }

    public function store(DocumentTypeRequest $request)
    {
        if (!$this->can('manage-hra-document-types')) {
            return $this->denied();
        }
        HrDocumentType::createForCompany($this->cid(), $this->payload($request->validated()), Auth::id());

        return back()->with('success', __('The document type has been created successfully.'));
    }

    public function update(DocumentTypeRequest $request, int $documentType)
    {
        if (!$this->can('manage-hra-document-types')) {
            return $this->denied();
        }
        $model = HrDocumentType::forCompany($this->cid())->findOrFail($documentType);
        $data = $this->payload($request->validated(), $model);
        unset($data['code']);
        $model->update($data);

        return back()->with('success', __('The document type has been updated successfully.'));
    }

    public function destroy(int $documentType)
    {
        if (!$this->can('manage-hra-document-types')) {
            return $this->denied();
        }
        $model = HrDocumentType::forCompany($this->cid())->findOrFail($documentType);
        if (HrDocument::forCompany($this->cid())->where('document_type_id', $model->id)->exists()) {
            return back()->with('error', __('This document type cannot be deleted because it has documents.'));
        }
        $model->delete();

        return back()->with('success', __('The document type has been deleted.'));
    }

    private function payload(array $data, ?HrDocumentType $current = null): array
    {
        $days = collect($data['alert_days'] ?? ($current?->alert_days ?: [90, 60, 30]))->map(fn ($d) => (int) $d)->unique()->sortDesc()->values()->all();

        return [
            'code' => $data['code'] ?? null,
            'name_en' => $data['name_en'],
            'name_ar' => $data['name_ar'] ?? null,
            'requires_number' => $data['requires_number'] ?? ($current?->requires_number ?? true),
            'is_core' => $data['is_core'] ?? ($current?->is_core ?? false),
            'alert_days' => $days,
            'is_active' => $data['is_active'] ?? ($current?->is_active ?? true),
        ];
    }
}
