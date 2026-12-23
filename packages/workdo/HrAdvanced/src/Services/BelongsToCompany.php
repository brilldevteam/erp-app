<?php

namespace Workdo\HrAdvanced\Services;

/**
 * created_by / creator_id are never mass-assignable. Controllers and seeders create tenant rows through
 * createForCompany() so the company id always comes from the server, never from request input.
 */
trait BelongsToCompany
{
    public static function createForCompany(int $companyId, array $attributes, ?int $creatorId = null): static
    {
        $model = new static();
        $model->fill($attributes);
        $model->forceFill(['created_by' => $companyId, 'creator_id' => $creatorId ?? $companyId])->save();

        return $model;
    }
}
