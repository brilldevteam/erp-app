<?php

namespace Workdo\HrAdvanced\Services\Forms;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Workdo\HrAdvanced\Models\HrFormTemplate;
use Workdo\HrAdvanced\Models\HrFormTemplateVersion;

/**
 * The form designer: labels, format box, conditions text, checklist items and the distribution list.
 *
 * Editing never touches a published revision: it works on ONE draft revision (created from the current published one) and
 * publishing makes that draft the template's current version. Forms already created keep the revision they were created under.
 * Not editable here: field keys, types, which sections exist, required flags (they drive posting and the approval chain).
 * Checklist items can be added, renamed and removed, except the keys the posting rules read (FormPostingService::PROTECTED_ITEMS).
 */
class FormTemplateService
{
    /** The draft revision of a template: the existing draft, or a new one copied from the current published revision. */
    public function draftFor(int $companyId, HrFormTemplate $template, ?User $actor = null): HrFormTemplateVersion
    {
        return DB::transaction(function () use ($companyId, $template, $actor) {
            $template = HrFormTemplate::forCompany($companyId)->lockForUpdate()->findOrFail($template->id);
            $draft = HrFormTemplateVersion::forCompany($companyId)->where('template_id', $template->id)->where('status', 'draft')->orderByDesc('revision')->first();
            if ($draft) {
                return $draft;
            }
            $current = $template->current_version_id ? HrFormTemplateVersion::forCompany($companyId)->find($template->current_version_id) : null;
            $next = (int) HrFormTemplateVersion::forCompany($companyId)->where('template_id', $template->id)->max('revision') + 1;

            return HrFormTemplateVersion::createForCompany($companyId, [
                'template_id' => $template->id, 'revision' => $next,
                'format_no' => $current?->format_no, 'issue_date' => $current?->issue_date, 'revision_date' => $current?->revision_date,
                'format_is_placeholder' => $current?->format_is_placeholder ?? true,
                'schema' => $current?->schema ?? ['sections' => []],
                'conditions_en' => $current?->conditions_en, 'conditions_ar' => $current?->conditions_ar,
                'distribution' => $current?->distribution ?? ['to' => [], 'cc' => []], 'status' => 'draft',
            ], $actor?->id);
        });
    }

    /**
     * Saves the editable parts into the draft revision.
     * @param array $input format_no?, issue_date?, revision_date?, format_confirmed? (bool), conditions_en?, conditions_ar?,
     *   distribution?: {to: [{en,ar}], cc: [{en,ar}]}, sections?: [{key, title_en?, title_ar?, fields?: [{key, label_en?, label_ar?}],
     *   items?: [{key?, label_en, label_ar}]}] (items: the full list for that section, new items have no key)
     */
    public function saveDraft(int $companyId, User $actor, HrFormTemplate $template, array $input): HrFormTemplateVersion
    {
        $draft = $this->draftFor($companyId, $template, $actor);

        return DB::transaction(function () use ($companyId, $draft, $input) {
            $draft = HrFormTemplateVersion::forCompany($companyId)->lockForUpdate()->findOrFail($draft->id);
            if ($draft->status !== 'draft') {
                throw ValidationException::withMessages(['version' => __('This revision is already published and cannot be changed.')]);
            }
            $schema = $draft->schema ?? ['sections' => []];
            $errors = [];

            foreach (($input['sections'] ?? []) as $i => $edit) {
                $key = (string) ($edit['key'] ?? '');
                $index = $this->sectionIndex($schema, $key);
                if ($index === null) {
                    $errors["sections.$i.key"] = __('Unknown section.');
                    continue;
                }
                $section = &$schema['sections'][$index];
                foreach (['title_en', 'title_ar'] as $label) {
                    if (array_key_exists($label, $edit)) {
                        $section[$label] = $this->label($edit[$label], $label === 'title_en');
                    }
                }
                foreach (($edit['fields'] ?? []) as $fieldEdit) {
                    foreach ($section['fields'] as &$field) {
                        if ($field['key'] === ($fieldEdit['key'] ?? null)) {
                            foreach (['label_en', 'label_ar'] as $label) {
                                if (array_key_exists($label, $fieldEdit)) {
                                    $field[$label] = $this->label($fieldEdit[$label], $label === 'label_en');
                                }
                            }
                        }
                    }
                    unset($field);
                }
                if (array_key_exists('items', $edit) && !empty($section['items'])) {
                    $result = $this->mergeItems($section, (array) $edit['items'], $draft->template->code ?? '');
                    if (isset($result['error'])) {
                        $errors["sections.$i.items"] = $result['error'];
                    } else {
                        $section['items'] = $result['items'];
                    }
                }
                unset($section);
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            $draft->schema = $schema;
            foreach (['conditions_en', 'conditions_ar'] as $text) {
                if (array_key_exists($text, $input)) {
                    $draft->{$text} = $input[$text] === null ? null : mb_substr((string) $input[$text], 0, 8000);
                }
            }
            foreach (['format_no' => 40] as $col => $max) {
                if (array_key_exists($col, $input)) {
                    $draft->{$col} = $input[$col] === null || trim((string) $input[$col]) === '' ? null : mb_substr(trim((string) $input[$col]), 0, $max);
                }
            }
            foreach (['issue_date', 'revision_date'] as $col) {
                if (array_key_exists($col, $input)) {
                    $draft->{$col} = $input[$col] ?: null;
                }
            }
            if (array_key_exists('format_confirmed', $input)) {
                $draft->format_is_placeholder = !filter_var($input['format_confirmed'], FILTER_VALIDATE_BOOLEAN);
            }
            if (array_key_exists('distribution', $input)) {
                $draft->distribution = $this->distribution((array) $input['distribution']);
            }
            $draft->save();

            return $draft->fresh();
        });
    }

    /** Publishes the draft: it becomes the template's current version. Earlier revisions stay for the forms that use them. */
    public function publish(int $companyId, User $actor, HrFormTemplate $template): HrFormTemplateVersion
    {
        return DB::transaction(function () use ($companyId, $actor, $template) {
            $template = HrFormTemplate::forCompany($companyId)->lockForUpdate()->findOrFail($template->id);
            $draft = HrFormTemplateVersion::forCompany($companyId)->where('template_id', $template->id)->where('status', 'draft')->orderByDesc('revision')->lockForUpdate()->first();
            if (!$draft) {
                throw ValidationException::withMessages(['version' => __('There is no draft revision to publish.')]);
            }
            if (!$draft->format_no) {
                throw ValidationException::withMessages(['format_no' => __('Enter the format number before publishing.')]);
            }
            $draft->forceFill(['status' => 'published', 'published_at' => now(), 'published_by' => $actor->id])->save();
            $template->forceFill(['current_version_id' => $draft->id])->save();

            return $draft->fresh();
        });
    }

    // ------------------------------------------------------------ internals

    private function sectionIndex(array $schema, string $key): ?int
    {
        foreach ($schema['sections'] ?? [] as $i => $section) {
            if (($section['key'] ?? null) === $key) {
                return $i;
            }
        }

        return null;
    }

    private function label(mixed $value, bool $required): string
    {
        $text = mb_substr(trim((string) $value), 0, 250);
        if ($text === '' && $required) {
            throw ValidationException::withMessages(['label' => __('The English label cannot be empty.')]);
        }

        return $text;
    }

    /** @return array{items?: array, error?: string} */
    private function mergeItems(array $section, array $edited, string $code): array
    {
        $current = collect($section['items'])->keyBy('key');
        $protected = FormPostingService::PROTECTED_ITEMS[$code][$section['key']] ?? [];
        $out = [];
        $kept = [];
        foreach ($edited as $row) {
            $en = trim((string) ($row['label_en'] ?? ''));
            if ($en === '') {
                return ['error' => __('Every checklist item needs an English label.')];
            }
            $key = (string) ($row['key'] ?? '');
            if ($key !== '' && $current->has($key)) {
                $kept[] = $key;
            } else {
                // New item: a stable generated key.
                $base = 'custom_' . Str::slug(mb_substr($en, 0, 20), '_');
                $key = $base ?: 'custom';
                $n = 1;
                while ($current->has($key) || in_array($key, array_column($out, 'key'), true)) {
                    $key = $base . '_' . (++$n);
                }
            }
            $out[] = ['key' => $key, 'label_en' => mb_substr($en, 0, 250), 'label_ar' => mb_substr(trim((string) ($row['label_ar'] ?? '')), 0, 250)];
        }
        foreach ($current->keys() as $key) {
            if (!in_array($key, $kept, true) && in_array($key, $protected, true)) {
                return ['error' => __('The checklist item ":item" is used when the form is posted and cannot be removed.', ['item' => $current[$key]['label_en']])];
            }
        }
        if ($out === []) {
            return ['error' => __('A checklist needs at least one item.')];
        }

        return ['items' => $out];
    }

    private function distribution(array $input): array
    {
        $clean = fn ($list) => array_values(array_filter(array_map(function ($row) {
            $en = trim((string) (is_array($row) ? ($row['en'] ?? '') : $row));
            $ar = trim((string) (is_array($row) ? ($row['ar'] ?? '') : ''));

            return $en === '' && $ar === '' ? null : ['en' => mb_substr($en, 0, 100), 'ar' => mb_substr($ar, 0, 100)];
        }, array_slice((array) $list, 0, 20))));

        return ['to' => $clean($input['to'] ?? []), 'cc' => $clean($input['cc'] ?? [])];
    }
}
