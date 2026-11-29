<?php

namespace App\Services;

use App\Models\PublicPageSection;
use Illuminate\Support\Collection;

class PublicPageContent
{
    /**
     * @return array<string, array<string, string>>
     */
    public function forPage(string $pageKey): array
    {
        $definitions = config("public-pages.{$pageKey}.content", []);

        if (! is_array($definitions)) {
            return [];
        }

        $savedSections = PublicPageSection::query()
            ->forPage($pageKey)
            ->published()
            ->whereNotNull('section_key')
            ->get()
            ->keyBy('section_key');

        $content = [];

        foreach ($definitions as $sectionKey => $definition) {
            $defaults = collect($definition['fields'] ?? [])
                ->mapWithKeys(fn (array $field, string $key): array => [$key => $field['default']])
                ->all();
            $saved = $savedSections->get($sectionKey)?->content ?? [];

            $content[$sectionKey] = array_replace($defaults, array_intersect_key($saved, $defaults));
        }

        return $content;
    }

    /**
     * @return Collection<int, array{key:string, definition:array<string, mixed>, values:array<string, string>, record:PublicPageSection|null}>
     */
    public function managementSections(string $pageKey): Collection
    {
        $definitions = config("public-pages.{$pageKey}.content", []);

        if (! is_array($definitions)) {
            return collect();
        }

        $savedSections = PublicPageSection::query()
            ->forPage($pageKey)
            ->whereNotNull('section_key')
            ->get()
            ->keyBy('section_key');

        return collect($definitions)
            ->map(function (array $definition, string $key) use ($savedSections): array {
                $record = $savedSections->get($key);
                $defaults = collect($definition['fields'] ?? [])
                    ->mapWithKeys(fn (array $field, string $fieldKey): array => [$fieldKey => (string) $field['default']])
                    ->all();

                return [
                    'key' => $key,
                    'definition' => $definition,
                    'values' => array_replace($defaults, array_intersect_key($record?->content ?? [], $defaults)),
                    'record' => $record,
                ];
            })
            ->values();
    }
}
