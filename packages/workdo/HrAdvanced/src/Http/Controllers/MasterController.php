<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\HrAdvanced\Http\Requests\MasterRequest;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrMaster;

/**
 * HR masters (one controller, filtered by `type`): work_location | job_title | id_profession | grade | nationality | airport.
 *
 * index (GET ?type=grade, default grade) -> Inertia 'HrAdvanced/Masters/Index'
 *   props: type: string, types: string[], masters: Array<{id, type, name_en, name_ar|null, code|null, establishment_id|null,
 *            establishment_name|null, is_active: bool, in_use_count: int}>,
 *          establishments: Array<{id, name_en, name_ar}> (for work_location), permissions: {create, edit, delete}
 * store body: type, name_en, name_ar?, code?, establishment_id? (work_location only), is_active?
 * update body: same without type (type cannot change). destroy refused while any employee profile uses the master.
 */
class MasterController extends HrAdvancedController
{
    /** type => profile column that references it (airport is not referenced by profiles yet). */
    private const USAGE = [
        'work_location' => 'work_location_id',
        'job_title' => 'job_title_id',
        'id_profession' => 'id_profession_id',
        'grade' => 'grade_id',
        'nationality' => 'nationality_id',
    ];

    public function index()
    {
        if (!$this->can('view-hra-masters') && !$this->can('manage-hra-masters')) {
            return $this->denied();
        }
        $type = in_array(request('type'), HrMaster::TYPES, true) ? request('type') : HrMaster::TYPES[0];

        $masters = HrMaster::forCompany($this->cid())->ofType($type)->with('establishment:id,name_en')->orderBy('name_en')->get()
            ->map(fn (HrMaster $m) => [
                'id' => $m->id,
                'type' => $m->type,
                'name_en' => $m->name_en,
                'name_ar' => $m->name_ar,
                'code' => $m->code,
                'establishment_id' => $m->establishment_id,
                'establishment_name' => $m->establishment?->name_en,
                'is_active' => (bool) $m->is_active,
                'in_use_count' => $this->usage($m),
            ]);

        return Inertia::render('HrAdvanced/Masters/Index', [
            'type' => $type,
            'types' => HrMaster::TYPES,
            'masters' => $masters,
            'establishments' => $this->establishmentOptions(),
            'permissions' => [
                'create' => $this->can('create-hra-masters'),
                'edit' => $this->can('edit-hra-masters'),
                'delete' => $this->can('delete-hra-masters'),
            ],
        ]);
    }

    public function store(MasterRequest $request)
    {
        if (!$this->can('create-hra-masters')) {
            return $this->denied();
        }
        $data = $request->validated();
        if ($data['type'] !== 'work_location') {
            $data['establishment_id'] = null;
        }
        $data['is_active'] = $data['is_active'] ?? true;
        HrMaster::createForCompany($this->cid(), $data, Auth::id());

        return back()->with('success', __('The item has been created successfully.'));
    }

    public function update(MasterRequest $request, int $master)
    {
        if (!$this->can('edit-hra-masters')) {
            return $this->denied();
        }
        $model = HrMaster::forCompany($this->cid())->findOrFail($master);
        $data = $request->validated();
        unset($data['type']);
        if ($model->type !== 'work_location') {
            $data['establishment_id'] = null;
        }
        $data['is_active'] = $data['is_active'] ?? $model->is_active;
        $model->update($data);

        return back()->with('success', __('The item has been updated successfully.'));
    }

    public function destroy(int $master)
    {
        if (!$this->can('delete-hra-masters')) {
            return $this->denied();
        }
        $model = HrMaster::forCompany($this->cid())->findOrFail($master);
        if ($this->usage($model) > 0) {
            return back()->with('error', __('This item cannot be deleted because employees use it.'));
        }
        $model->delete();

        return back()->with('success', __('The item has been deleted.'));
    }

    private function usage(HrMaster $master): int
    {
        $column = self::USAGE[$master->type] ?? null;

        return $column ? HrEmployeeProfile::forCompany($this->cid())->where($column, $master->id)->count() : 0;
    }
}
