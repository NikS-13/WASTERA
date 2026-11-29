<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PublicContactMessage;
use App\Models\PublicPageSection;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PublicPageSectionController extends Controller
{
    private const DIGITAL_EDUCATION_PAGE_KEYS = [
        'digitalization',
        'education',
        'classification',
        'videos',
        'management-guide',
        'glossary',
        'regulations',
        'quiz',
    ];

    public function index(string $page): View
    {
        $pageDefinition = $this->pageDefinition($page);
        $savedContent = PublicPageSection::query()
            ->forPage($page)
            ->whereNotNull('section_key')
            ->get()
            ->keyBy('section_key');
        $contentSections = collect($pageDefinition['content'])
            ->map(function (array $definition, string $key) use ($savedContent): array {
                $record = $savedContent->get($key);

                return [
                    'key' => $key,
                    'definition' => $definition,
                    'values' => $this->contentValues($definition, $record),
                    'record' => $record,
                ];
            });

        return view('admin.public-pages.index', [
            'pageKey' => $page,
            'pageDefinition' => $pageDefinition,
            'pages' => $this->pages(),
            'contentSections' => $contentSections,
            'sections' => PublicPageSection::query()
                ->forPage($page)
                ->whereNull('section_key')
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->get(),
            'contactMessages' => $page === 'contact'
                ? PublicContactMessage::query()->latest()->paginate(15)->withQueryString()
                : null,
        ]);
    }

    public function create(string $page): View
    {
        return view('admin.public-pages.form', [
            'pageKey' => $page,
            'pageDefinition' => $this->pageDefinition($page),
            'section' => new PublicPageSection([
                'position' => 'after',
                'sort_order' => 0,
            ]),
        ]);
    }

    public function store(Request $request, string $page, AuditTrail $auditTrail): RedirectResponse
    {
        $this->pageDefinition($page);
        $data = $this->validatedData($request);
        $data['page_key'] = $page;
        $data['is_published'] = $request->boolean('is_published');
        $data['created_by'] = $request->user()->getKey();
        $data['updated_by'] = $request->user()->getKey();

        DB::transaction(function () use ($data, $auditTrail): void {
            $section = PublicPageSection::query()->create($data);
            $auditTrail->record('public_page_section.created', $section, $this->auditSummary($section));
        });

        return redirect()
            ->route('admin.public-pages.index', $page)
            ->with('status', 'Blok halaman publik berhasil ditambahkan.');
    }

    public function edit(string $page, int $section): View
    {
        return view('admin.public-pages.form', [
            'pageKey' => $page,
            'pageDefinition' => $this->pageDefinition($page),
            'section' => $this->sectionForPage($page, $section),
        ]);
    }

    public function update(Request $request, string $page, int $section, AuditTrail $auditTrail): RedirectResponse
    {
        $this->pageDefinition($page);
        $data = $this->validatedData($request);

        DB::transaction(function () use ($request, $page, $section, $data, $auditTrail): void {
            $record = $this->sectionForPage($page, $section, true);
            $record->fill($data + [
                'is_published' => $request->boolean('is_published'),
                'updated_by' => $request->user()->getKey(),
            ])->save();
            $auditTrail->record('public_page_section.updated', $record, $this->auditSummary($record));
        });

        return redirect()
            ->route('admin.public-pages.index', $page)
            ->with('status', 'Blok halaman publik berhasil diperbarui.');
    }

    public function togglePublication(Request $request, string $page, int $section, AuditTrail $auditTrail): RedirectResponse
    {
        $this->pageDefinition($page);

        $isPublished = DB::transaction(function () use ($request, $page, $section, $auditTrail): bool {
            $record = $this->sectionForPage($page, $section, true);
            $record->fill([
                'is_published' => ! $record->is_published,
                'updated_by' => $request->user()->getKey(),
            ])->save();
            $auditTrail->record('public_page_section.publication_toggled', $record, $this->auditSummary($record));

            return $record->is_published;
        });

        return redirect()
            ->route('admin.public-pages.index', $page)
            ->with('status', $isPublished ? 'Blok halaman publik berhasil diaktifkan.' : 'Blok halaman publik berhasil dinonaktifkan.');
    }

    public function destroy(string $page, int $section, AuditTrail $auditTrail): RedirectResponse
    {
        $this->pageDefinition($page);

        DB::transaction(function () use ($page, $section, $auditTrail): void {
            $record = $this->sectionForPage($page, $section, true);
            $auditTrail->record('public_page_section.deleted', $record, $this->auditSummary($record));
            $record->delete();
        });

        return redirect()
            ->route('admin.public-pages.index', $page)
            ->with('status', 'Blok halaman publik berhasil dihapus.');
    }

    public function saveContent(Request $request, string $page, string $sectionKey, AuditTrail $auditTrail): RedirectResponse
    {
        $pageDefinition = $this->pageDefinition($page);
        $definition = $pageDefinition['content'][$sectionKey] ?? null;
        abort_unless(is_array($definition), 404);

        $fields = $definition['fields'];
        $rules = [
            "content.{$sectionKey}" => ['required', 'array:'.implode(',', array_keys($fields))],
        ];

        foreach ($fields as $field => $fieldDefinition) {
            $rules["content.{$sectionKey}.{$field}"] = ($fieldDefinition['type'] ?? 'string') === 'integer'
                ? ['required', 'integer', 'min:'.($fieldDefinition['min'] ?? 0), 'max:'.($fieldDefinition['max'] ?? 65535)]
                : ['required', 'string', 'max:1000'];
        }

        $validated = $request->validate($rules);
        $content = $validated['content'][$sectionKey];

        DB::transaction(function () use ($request, $page, $sectionKey, $definition, $content, $auditTrail): void {
            $record = PublicPageSection::query()
                ->forPage($page)
                ->where('section_key', $sectionKey)
                ->lockForUpdate()
                ->first();

            if ($record === null) {
                $record = new PublicPageSection([
                    'page_key' => $page,
                    'section_key' => $sectionKey,
                    'created_by' => $request->user()->getKey(),
                ]);
            }

            $record->fill([
                'title' => $definition['label'],
                'body' => 'Konten halaman tersimpan.',
                'content' => $content,
                'position' => 'after',
                'sort_order' => 0,
                'is_published' => true,
                'updated_by' => $request->user()->getKey(),
            ])->save();

            $auditTrail->record('public_page_section.content_updated', $record, [
                'page' => $page,
                'section' => $sectionKey,
                'fields' => array_keys($content),
            ]);
        });

        return redirect()
            ->route('admin.public-pages.index', $page)
            ->with('status', 'Konten '.$definition['label'].' berhasil diperbarui.');
    }

    public function resetContent(string $page, string $sectionKey, AuditTrail $auditTrail): RedirectResponse
    {
        $pageDefinition = $this->pageDefinition($page);
        abort_unless(isset($pageDefinition['content'][$sectionKey]), 404);

        DB::transaction(function () use ($page, $sectionKey, $auditTrail): void {
            $record = PublicPageSection::query()
                ->forPage($page)
                ->where('section_key', $sectionKey)
                ->lockForUpdate()
                ->firstOrFail();

            $auditTrail->record('public_page_section.content_reset', $record, [
                'page' => $page,
                'section' => $sectionKey,
            ]);
            $record->delete();
        });

        return redirect()
            ->route('admin.public-pages.index', $page)
            ->with('status', 'Konten dikembalikan ke teks bawaan.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:10000'],
            'link_label' => ['nullable', 'required_with:link_url', 'string', 'max:80'],
            'link_url' => ['nullable', 'required_with:link_label', 'url:http,https', 'max:2048'],
            'position' => ['required', Rule::in(['before', 'after'])],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_published' => ['sometimes', 'boolean'],
        ]);
    }

    /**
     * @return array<string, array{label:string, route:string, content:array<string, array{label:string, fields:array<string, array{label:string, default:string}>}>}>
     */
    private function pages(): array
    {
        return array_diff_key(config('public-pages', []), array_fill_keys(self::DIGITAL_EDUCATION_PAGE_KEYS, true));
    }

    /**
     * @return array<string, array{label:string, route:string, content:array<string, array{label:string, fields:array<string, array{label:string, default:string}>}>}>
     */
    private function allPages(): array
    {
        return config('public-pages', []);
    }

    /**
     * @return array{label:string, route:string, content:array<string, array{label:string, fields:array<string, array{label:string, default:string}>}>}
     */
    private function pageDefinition(string $page): array
    {
        $definition = $this->allPages()[$page] ?? null;
        abort_unless(is_array($definition), 404);

        return $definition;
    }

    /**
     * @param array{label:string, fields:array<string, array{label:string, default:string}>} $definition
     * @return array<string, string>
     */
    private function contentValues(array $definition, ?PublicPageSection $record): array
    {
        $defaults = collect($definition['fields'])
            ->mapWithKeys(fn (array $field, string $key): array => [$key => $field['default']])
            ->all();

        return array_replace($defaults, array_intersect_key($record?->content ?? [], $defaults));
    }

    private function sectionForPage(string $page, int $section, bool $lockForUpdate = false): PublicPageSection
    {
        $query = PublicPageSection::query()->forPage($page)->whereNull('section_key')->whereKey($section);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    /**
     * @return array{page:string, title:string, position:string, sort_order:int, is_published:bool}
     */
    private function auditSummary(PublicPageSection $section): array
    {
        return [
            'page' => $section->page_key,
            'title' => $section->title,
            'position' => $section->position,
            'sort_order' => $section->sort_order,
            'is_published' => $section->is_published,
        ];
    }
}
