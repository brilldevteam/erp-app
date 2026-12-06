# Projects (Taskly)

Code: `packages/workdo/Taskly/src/`.

- Project create needs team members (`user_ids`, staff via `emp()` scope). Clients come from the Customers module.
- Category `property` shows property info: Qatar address (zone/street/building), plot number, property number, map link and QR.
- Contractors are vendors (main contractor + subcontractors with a parent contract). A deleted vendor shows "Vendor removed".
- Sections on the project page (`Project/View.tsx`): overview, milestones, tasks, bugs, contractors, files, activity.

## Milestones

- Statuses: Incomplete, Ongoing, Complete (`UpdateMilestoneRequest`).
- Incomplete forces progress 0, Complete forces 100 (`ProjectController::updateMilestone`); only Ongoing keeps the typed progress, and it must be 1-99 ("Set the progress of an ongoing milestone (1-99%).").
- Edit modal: slider disabled unless Ongoing.
- Permissions: `manage-/create-/edit-/delete-project-milestone`. The Staff role has none by default; the company admin grants them in Roles. Without `manage-project-milestone` the section is hidden.
