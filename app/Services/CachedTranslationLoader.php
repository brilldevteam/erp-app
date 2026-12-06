<?php

namespace App\Services;

use Illuminate\Translation\FileLoader;

/**
 * Laravel's FileLoader, but the merged JSON translations (main lang folder + every
 * package lang folder) are cached in one PHP file per locale via TranslationCache.
 */
class CachedTranslationLoader extends FileLoader
{
    protected function loadJsonPaths($locale)
    {
        $files = array_map(
            fn ($path) => "{$path}/{$locale}.json",
            array_merge($this->jsonPaths, $this->paths)
        );

        return TranslationCache::remember('json-' . $locale, $files, fn () => parent::loadJsonPaths($locale));
    }
}
