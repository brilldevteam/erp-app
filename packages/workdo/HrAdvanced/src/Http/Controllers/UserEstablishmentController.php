<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\HrAdvanced\Http\Requests\UserEstablishmentRequest;
use Workdo\HrAdvanced\Models\HrEstablishment;
use Workdo\HrAdvanced\Models\HrUserEstablishment;

/**
 * Limits a user to some establishments (none assigned = sees all). Needs edit-hra-establishments, and the admin must not be limited
 * themselves (otherwise they could widen their own access).
 *
 * index GET hra.user-establishments.index -> Inertia 'HrAdvanced/UserEstablishments/Index'
 *   props: users: Array<{id, name, email|null, type, establishment_ids: number[]}>, establishments: Array<{id, name_en, name_ar}>
 * update PUT hra.user-establishments.update ({user}) body: establishment_ids: number[] (all must belong to the company; [] = all establishments)
 */
class UserEstablishmentController extends HrAdvancedController
{
    private function allowed(): bool
    {
        return $this->can('edit-hra-establishments') && !$this->restricted();
    }

    private function companyUsers()
    {
        return User::where('created_by', $this->cid())->whereNotIn('type', ['client', 'vendor', 'company', 'superadmin']);
    }

    public function index()
    {
        if (!$this->allowed()) {
            return $this->denied();
        }
        $assigned = DB::table('hra_user_establishments')->where('created_by', $this->cid())->get(['user_id', 'establishment_id'])->groupBy('user_id');

        return Inertia::render('HrAdvanced/UserEstablishments/Index', [
            'users' => $this->companyUsers()->orderBy('name')->get(['id', 'name', 'email', 'type'])->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => str_ends_with(strtolower((string) $u->email), '@import.local') ? null : $u->email,
                'type' => $u->type,
                'establishment_ids' => ($assigned[$u->id] ?? collect())->pluck('establishment_id')->map(fn ($i) => (int) $i)->values()->all(),
            ]),
            'establishments' => HrEstablishment::forCompany($this->cid())->orderBy('name_en')->get(['id', 'name_en', 'name_ar']),
        ]);
    }

    public function update(UserEstablishmentRequest $request, int $user)
    {
        if (!$this->allowed()) {
            return $this->denied();
        }
        $target = $this->companyUsers()->findOrFail($user);
        $ids = array_values(array_unique(array_map('intval', $request->validated()['establishment_ids'])));

        DB::transaction(function () use ($target, $ids) {
            DB::table('hra_user_establishments')->where('user_id', $target->id)->where('created_by', $this->cid())->delete();
            foreach ($ids as $id) {
                HrUserEstablishment::createForCompany($this->cid(), ['user_id' => $target->id, 'establishment_id' => $id], Auth::id());
            }
        });

        return back()->with('success', __('The user establishments have been updated.'));
    }
}
