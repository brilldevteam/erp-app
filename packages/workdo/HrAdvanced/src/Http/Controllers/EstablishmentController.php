<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\HrAdvanced\Http\Requests\EstablishmentRequest;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrEstablishment;
use Workdo\HrAdvanced\Models\HrMaster;
use Workdo\HrAdvanced\Services\EstablishmentScope;

/**
 * Establishments (sponsor / computer card / CR).
 *
 * index  -> Inertia 'HrAdvanced/Establishments/Index'
 *   props: establishments: Array<{id, name_en, name_ar|null, cr_number|null, computer_card_number|null, sponsor_name|null,
 *            is_active: bool, employees_count: int, work_locations_count: int}>,
 *          permissions: {create: bool, edit: bool, delete: bool}
 * store/update/destroy -> redirect back with flash success|error. Delete is refused while employees or work locations use it.
 * A user limited to some establishments only sees those and cannot create or delete establishments.
 */
class EstablishmentController extends HrAdvancedController
{
    public function index()
    {
        if (!$this->can('view-hra-establishments') && !$this->can('manage-hra-establishments')) {
            return $this->denied();
        }

        $query = HrEstablishment::forCompany($this->cid())->orderBy('name_en');
        EstablishmentScope::apply($query, Auth::user(), $this->cid(), 'hra_establishments.id');

        $establishments = $query->get()->map(fn (HrEstablishment $e) => [
            'id' => $e->id,
            'name_en' => $e->name_en,
            'name_ar' => $e->name_ar,
            'cr_number' => $e->cr_number,
            'computer_card_number' => $e->computer_card_number,
            'sponsor_name' => $e->sponsor_name,
            'is_active' => (bool) $e->is_active,
            'employees_count' => HrEmployeeProfile::forCompany($this->cid())->where('establishment_id', $e->id)->count(),
            'work_locations_count' => HrMaster::forCompany($this->cid())->where('type', 'work_location')->where('establishment_id', $e->id)->count(),
        ]);

        return Inertia::render('HrAdvanced/Establishments/Index', [
            'establishments' => $establishments,
            'permissions' => [
                'create' => $this->can('create-hra-establishments') && !$this->restricted(),
                'edit' => $this->can('edit-hra-establishments'),
                'delete' => $this->can('delete-hra-establishments') && !$this->restricted(),
            ],
        ]);
    }

    public function store(EstablishmentRequest $request)
    {
        if (!$this->can('create-hra-establishments') || $this->restricted()) {
            return $this->denied();
        }
        $data = $request->validated();
        $data['is_active'] = $data['is_active'] ?? true;
        HrEstablishment::createForCompany($this->cid(), $data, Auth::id());

        return back()->with('success', __('The establishment has been created successfully.'));
    }

    public function update(EstablishmentRequest $request, int $establishment)
    {
        if (!$this->can('edit-hra-establishments')) {
            return $this->denied();
        }
        $model = $this->establishmentOrFail($establishment);
        $data = $request->validated();
        $data['is_active'] = $data['is_active'] ?? $model->is_active;
        $model->update($data);

        return back()->with('success', __('The establishment has been updated successfully.'));
    }

    public function destroy(int $establishment)
    {
        if (!$this->can('delete-hra-establishments') || $this->restricted()) {
            return $this->denied();
        }
        $model = $this->establishmentOrFail($establishment);

        $inUse = HrEmployeeProfile::forCompany($this->cid())->where('establishment_id', $model->id)->exists()
            || HrMaster::forCompany($this->cid())->where('establishment_id', $model->id)->exists();
        if ($inUse) {
            return back()->with('error', __('This establishment cannot be deleted because employees or work locations use it.'));
        }

        DB::transaction(function () use ($model) {
            DB::table('hra_user_establishments')->where('establishment_id', $model->id)->delete();
            $model->delete();
        });

        return back()->with('success', __('The establishment has been deleted.'));
    }
}
