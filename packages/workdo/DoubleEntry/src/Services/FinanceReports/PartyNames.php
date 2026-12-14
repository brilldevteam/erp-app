<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Facades\DB;

/** Display names for customers, vendors and staff, limited to the current company. */
class PartyNames
{
    /** @return array<int,string> user id => company name (or the user's name) */
    public function customers(array $userIds): array
    {
        return $this->names('customers', $userIds);
    }

    /** @return array<int,string> user id => company name (or the user's name) */
    public function vendors(array $userIds): array
    {
        return $this->names('vendors', $userIds);
    }

    /** @return array<int,string> user id => name */
    public function users(array $userIds): array
    {
        $userIds = $this->clean($userIds);
        if (!$userIds) {
            return [];
        }

        return DB::table('users')
            ->whereIn('id', $userIds)
            ->where(fn ($q) => $q->where('created_by', creatorId())->orWhere('id', creatorId()))
            ->pluck('name', 'id')
            ->map(fn ($name) => (string) $name)
            ->all();
    }

    private function names(string $table, array $userIds): array
    {
        $userIds = $this->clean($userIds);
        if (!$userIds) {
            return [];
        }

        $names = $this->users($userIds);
        $companies = DB::table($table)
            ->whereIn('user_id', $userIds)
            ->where('created_by', creatorId())
            ->get(['user_id', 'company_name', 'contact_person_name']);
        foreach ($companies as $row) {
            $name = trim((string) ($row->company_name ?: $row->contact_person_name));
            if ($name !== '') {
                $names[(int) $row->user_id] = $name;
            }
        }

        return $names;
    }

    private function clean(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }
}
