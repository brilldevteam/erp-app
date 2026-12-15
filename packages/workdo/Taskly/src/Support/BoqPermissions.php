<?php

namespace Workdo\Taskly\Support;

/** Permissions of the construction part of Projects (BOQ, progress claims, retention). */
class BoqPermissions
{
    public static function all(): array
    {
        return [
            ['name' => 'manage-project-boq', 'module' => 'project-boq', 'label' => 'View Project BOQ and Claims'],
            ['name' => 'edit-project-boq', 'module' => 'project-boq', 'label' => 'Edit Project BOQ'],
            ['name' => 'create-project-claims', 'module' => 'project-boq', 'label' => 'Create and Edit Progress Claims'],
            ['name' => 'certify-project-claims', 'module' => 'project-boq', 'label' => 'Certify Progress Claims'],
            ['name' => 'approve-project-variations', 'module' => 'project-boq', 'label' => 'Approve Project Variations'],
            ['name' => 'release-project-retention', 'module' => 'project-boq', 'label' => 'Release Project Retention'],
        ];
    }
}
