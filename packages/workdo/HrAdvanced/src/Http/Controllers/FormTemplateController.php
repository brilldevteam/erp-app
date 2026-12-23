<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\HrAdvanced\Http\Requests\FormTemplateSaveRequest;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrFormTemplate;
use Workdo\HrAdvanced\Models\HrFormTemplateVersion;
use Workdo\HrAdvanced\Services\Forms\FormPostingService;
use Workdo\HrAdvanced\Services\Forms\FormTemplateService;

/**
 * Form designer. All routes need manage-hra-form-templates. {template} is hra_form_templates.id.
 * A template has numbered revisions. A published revision never changes; editing works on one DRAFT revision (created on the first save) and publishing
 * makes it the current revision. Forms already created keep the revision they were created under (and signed forms keep it for ever).
 * What can be edited: the format box (format number, issue date, revision date), section titles, field labels (EN/AR), checklist items (add, rename, remove
 * - except the items the posting rules read: protected_items), the conditions text (page 2) and the distribution list.
 * Not editable: fields, field types, required flags and sections (they drive posting and the approval chain steps).
 * The format box starts as a PLACEHOLDER (HR-F-01 ... HR-F-11, no dates): format_is_placeholder stays true until the designer saves with format_confirmed = true.
 *
 * VersionPayload: {id, revision, status: draft|published, format_no|null, issue_date|null, revision_date|null, format_is_placeholder, conditions_en|null,
 *   conditions_ar|null, distribution: {to: Array<{en,ar}>, cc: Array<{en,ar}>}, schema: {sections: Section[]} (see FormRequestController docblock), published_at|null}
 *
 * index GET hra.forms.templates.index -> 'HrAdvanced/Forms/Templates/Index'
 *   props: templates: Array<{id, code, name_en, name_ar, number_prefix, chain_code, is_active, current_revision: int|null, format_no|null,
 *            format_is_placeholder: bool, has_draft: bool, draft_revision: int|null, forms_count: int}>
 * edit GET hra.forms.templates.edit ({template}) -> 'HrAdvanced/Forms/Templates/Edit'
 *   props: template: {id, code, name_en, name_ar, number_prefix, chain_code},
 *          current: VersionPayload|null (the published revision in use),
 *          draft: VersionPayload|null (null until the first save: edit a copy of `current`),
 *          revisions: Array<{id, revision, status, format_no, published_at|null}>,
 *          protected_items: {sectionKey: string[]} (checklist item keys that cannot be removed)
 * save PUT hra.forms.templates.update ({template}) body: format_no?, issue_date?, revision_date? ('Y-m-d'), format_confirmed? (bool), conditions_en?, conditions_ar?,
 *   distribution?: {to: [{en,ar}], cc: [{en,ar}]}, sections?: [{key, title_en?, title_ar?, fields?: [{key, label_en?, label_ar?}],
 *   items?: [{key? (omit for a new item), label_en, label_ar}] (the FULL item list of that checklist section)}]. Creates the draft revision when needed.
 *   Redirects back with flash success. Errors: sections.<i>.items (item cannot be removed / empty), label, format_no.
 * publish POST hra.forms.templates.publish ({template}) publishes the draft revision (needs a format number). Redirects back.
 */
class FormTemplateController extends HrAdvancedController
{
    public function __construct(private FormTemplateService $templates)
    {
    }

    public function index()
    {
        if (!$this->can('manage-hra-form-templates')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $rows = HrFormTemplate::forCompany($cid)->orderBy('id')->get();
        $versions = HrFormTemplateVersion::forCompany($cid)->whereIn('template_id', $rows->pluck('id'))->get();
        $counts = HrFormRequest::forCompany($cid)->selectRaw('template_id, count(*) as c')->groupBy('template_id')->pluck('c', 'template_id');

        return Inertia::render('HrAdvanced/Forms/Templates/Index', [
            'templates' => $rows->map(function (HrFormTemplate $t) use ($versions, $counts) {
                $mine = $versions->where('template_id', $t->id);
                $current = $mine->firstWhere('id', $t->current_version_id);
                $draft = $mine->where('status', 'draft')->sortByDesc('revision')->first();

                return [
                    'id' => $t->id, 'code' => $t->code, 'name_en' => $t->name_en, 'name_ar' => $t->name_ar, 'number_prefix' => $t->number_prefix,
                    'chain_code' => $t->chain_code, 'is_active' => (bool) $t->is_active, 'current_revision' => $current?->revision, 'format_no' => $current?->format_no,
                    'format_is_placeholder' => (bool) ($current?->format_is_placeholder ?? true), 'has_draft' => (bool) $draft, 'draft_revision' => $draft?->revision,
                    'forms_count' => (int) ($counts[$t->id] ?? 0),
                ];
            })->values(),
        ]);
    }

    public function edit(int $template)
    {
        if (!$this->can('manage-hra-form-templates')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $model = HrFormTemplate::forCompany($cid)->findOrFail($template);
        $versions = HrFormTemplateVersion::forCompany($cid)->where('template_id', $model->id)->orderByDesc('revision')->get();
        $current = $versions->firstWhere('id', $model->current_version_id);
        $draft = $versions->where('status', 'draft')->first();

        return Inertia::render('HrAdvanced/Forms/Templates/Edit', [
            'template' => ['id' => $model->id, 'code' => $model->code, 'name_en' => $model->name_en, 'name_ar' => $model->name_ar, 'number_prefix' => $model->number_prefix, 'chain_code' => $model->chain_code],
            'current' => $current ? $this->payload($current) : null,
            'draft' => $draft ? $this->payload($draft) : null,
            'revisions' => $versions->map(fn ($v) => ['id' => $v->id, 'revision' => $v->revision, 'status' => $v->status, 'format_no' => $v->format_no, 'published_at' => $v->published_at?->format('Y-m-d H:i')])->values(),
            'protected_items' => FormPostingService::PROTECTED_ITEMS[$model->code] ?? (object) [],
        ]);
    }

    public function update(FormTemplateSaveRequest $request, int $template)
    {
        if (!$this->can('manage-hra-form-templates')) {
            return $this->denied();
        }
        $model = HrFormTemplate::forCompany($this->cid())->findOrFail($template);
        $this->templates->saveDraft($this->cid(), Auth::user(), $model, $request->validated());

        return back()->with('success', __('The draft revision has been saved.'));
    }

    public function publish(int $template)
    {
        if (!$this->can('manage-hra-form-templates')) {
            return $this->denied();
        }
        $model = HrFormTemplate::forCompany($this->cid())->findOrFail($template);
        $this->templates->publish($this->cid(), Auth::user(), $model);

        return back()->with('success', __('The new revision has been published.'));
    }

    private function payload(HrFormTemplateVersion $v): array
    {
        return [
            'id' => $v->id, 'revision' => $v->revision, 'status' => $v->status, 'format_no' => $v->format_no,
            'issue_date' => $v->issue_date?->format('Y-m-d'), 'revision_date' => $v->revision_date?->format('Y-m-d'),
            'format_is_placeholder' => (bool) $v->format_is_placeholder, 'conditions_en' => $v->conditions_en, 'conditions_ar' => $v->conditions_ar,
            'distribution' => $v->distribution ?? ['to' => [], 'cc' => []], 'schema' => $v->schema, 'published_at' => $v->published_at?->format('Y-m-d H:i'),
        ];
    }
}
