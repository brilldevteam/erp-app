<?php

namespace Workdo\LandingPage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreLandingPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'company_name'    => 'nullable|string|max:255',
            'contact_email'   => 'nullable|email|max:255',
            'contact_phone'   => 'nullable|string|max:255',
            'contact_address' => 'nullable|string',
            'config_sections' => 'nullable|array',
        ];
    }

    // Footer social links and the hero video are checked here rather than as nested rules: nested rules would make
    // validated() keep only those keys and drop every other section from config_sections on save.
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $sectionOrder = data_get($this->input('config_sections'), 'section_order') ?? [];
            $visibility = data_get($this->input('config_sections'), 'section_visibility') ?? [];
            $hasVisibleSection = is_array($sectionOrder) && is_array($visibility) && collect($sectionOrder)
                ->contains(fn ($section) => is_string($section) && ($visibility[$section] ?? true) !== false);

            if (!$hasVisibleSection) {
                $validator->errors()->add(
                    'config_sections.section_visibility',
                    __('At least one landing page section must remain enabled.')
                );
            }

            $hero = data_get($this->input('config_sections'), 'sections.hero') ?? [];
            $url = is_array($hero) ? trim((string) ($hero['video_url'] ?? '')) : '';
            // the hero video is optional; a link that is given must be a YouTube one
            if ($url !== '') {
                $pattern = '/^(?:https?:\/\/)?(?:www\.|m\.)?(?:youtube\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/)|youtu\.be\/)([\w-]{11})(?:[?&#\/].*)?$/i';
                if (!preg_match($pattern, $url)) {
                    $validator->errors()->add('video_url', __('Please enter a valid YouTube video link.'));
                }
            }

            $links = data_get($this->input('config_sections'), 'sections.footer.social_links') ?? [];
            if (!is_array($links)) {
                $validator->errors()->add('social_links', __('Please enter valid social links.'));
                return;
            }
            $platforms = ['facebook', 'x', 'instagram', 'linkedin', 'youtube', 'github', 'dribbble', 'whatsapp', 'website'];
            foreach ($links as $link) {
                if (!in_array($link['platform'] ?? null, $platforms, true)) {
                    $validator->errors()->add('social_links', __('Please select a valid social platform.'));
                    return;
                }
                $url = trim((string) ($link['url'] ?? ''));
                if (strlen($url) > 500 || !preg_match('/^https?:\/\//i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
                    $validator->errors()->add('social_links', __('Please enter a valid social link URL starting with http:// or https://'));
                    return;
                }
            }
        });
    }
}
