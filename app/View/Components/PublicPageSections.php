<?php

namespace App\View\Components;

use App\Models\PublicPageSection as Section;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;
use InvalidArgumentException;

class PublicPageSections extends Component
{
    /**
     * @var Collection<int, Section>
     */
    public Collection $sections;

    public function __construct(public string $pageKey, public string $position)
    {
        if (! in_array($position, ['before', 'after'], true)) {
            throw new InvalidArgumentException('Invalid public page section position.');
        }

        $this->sections = Section::query()
            ->published()
            ->forPage($pageKey)
            ->whereNull('section_key')
            ->where('position', $position)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function render(): View
    {
        return view('components.public-page-sections');
    }
}
