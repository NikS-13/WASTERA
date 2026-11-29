<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PublicContent;
use App\Services\AuditTrail;
use App\Services\PublicPageContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PublicContentController extends Controller
{
    private const PAGE_BY_TYPE = [
        'digitalization' => 'digitalization',
        'education' => 'education',
        'classification' => 'classification',
        'video' => 'videos',
        'guide' => 'management-guide',
        'glossary' => 'glossary',
        'regulation' => 'regulations',
    ];

    public function index(Request $request, PublicPageContent $pageContent): View
    {
        $search = $request->query('q');
        $search = \is_string($search) ? mb_substr(trim($search), 0, 120) : '';
        $type = $this->managedType($request);
        $contents = PublicContent::query()
            ->when(\in_array($type, PublicContent::TYPES, true), fn ($query) => $query->where('type', $type))
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.$search.'%';
                $query->where(function ($query) use ($term): void {
                    $query->where('title', 'like', $term)
                        ->orWhere('slug', 'like', $term)
                        ->orWhere('category', 'like', $term);
                });
            })
            ->latest('updated_at')
            ->paginate(15)
            ->withQueryString();
        $pageKey = self::PAGE_BY_TYPE[$type] ?? null;
        $pageDefinition = $pageKey === null ? null : config("public-pages.{$pageKey}");
        $managedPageSections = $pageKey === null ? collect() : $pageContent->managementSections($pageKey);

        return view('admin.public-content.index', [
            'contents' => $contents,
            'types' => PublicContent::TYPES,
            'searchQuery' => $search,
            'managedType' => $type,
            'managedPageKey' => $pageKey,
            'managedPageDefinition' => $pageDefinition,
            'managedPageSections' => $managedPageSections,
            'nextSortOrder' => (int) PublicContent::query()
                ->when($type !== null, fn ($query) => $query->where('type', $type))
                ->max('sort_order') + 1,
        ]);
    }

    public function create(Request $request): View
    {
        $managedType = $this->managedType($request);

        return view('admin.public-content.form', [
            'content' => new PublicContent([
                'type' => $managedType ?? 'article',
                'is_published' => false,
            ]),
            'types' => PublicContent::TYPES,
            'managedType' => $managedType,
        ]);
    }

    public function store(Request $request, AuditTrail $auditTrail): RedirectResponse
    {
        $managedType = $this->managedType($request);
        $data = $this->validatedData($request, null, $managedType);
        $data['sort_order'] = $data['sort_order']
            ?? ((int) PublicContent::query()->where('type', $data['type'])->max('sort_order') + 1);
        $data['is_published'] = $request->boolean('is_published');
        $data['published_at'] = $data['is_published'] ? ($data['published_at'] ?? now()) : null;
        $data['created_by'] = $request->user()->getKey();

        DB::transaction(function () use ($data, $auditTrail): void {
            $content = PublicContent::create($data);
            $auditTrail->record('public_content.created', $content, $this->auditSummary($content));
        });

        return redirect()
            ->route('admin.public-content.index', $managedType ? ['type' => $managedType] : [])
            ->with('status', 'Konten publik berhasil ditambahkan.');
    }

    public function edit(Request $request, PublicContent $publicContent): View
    {
        $managedType = $this->managedType($request);
        $this->assertManagedType($publicContent, $managedType);

        return view('admin.public-content.form', [
            'content' => $publicContent,
            'types' => PublicContent::TYPES,
            'managedType' => $managedType,
        ]);
    }

    public function update(Request $request, PublicContent $publicContent, AuditTrail $auditTrail): RedirectResponse
    {
        $managedType = $this->managedType($request);
        $this->assertManagedType($publicContent, $managedType);
        $data = $this->validatedData($request, $publicContent, $managedType);
        $data['sort_order'] = $data['sort_order'] ?? $publicContent->sort_order;
        $data['is_published'] = $request->boolean('is_published');
        $data['published_at'] = $data['is_published']
            ? ($data['published_at'] ?? $publicContent->published_at ?? now())
            : null;

        DB::transaction(function () use ($publicContent, $data, $auditTrail): void {
            $content = PublicContent::query()->lockForUpdate()->findOrFail($publicContent->getKey());
            $content->update($data);
            $auditTrail->record('public_content.updated', $content, $this->auditSummary($content));
        });

        return redirect()
            ->route('admin.public-content.index', $managedType ? ['type' => $managedType] : [])
            ->with('status', 'Konten publik berhasil diperbarui.');
    }

    public function destroy(Request $request, PublicContent $publicContent, AuditTrail $auditTrail): RedirectResponse
    {
        $managedType = $this->managedType($request);
        $this->assertManagedType($publicContent, $managedType);

        DB::transaction(function () use ($publicContent, $auditTrail): void {
            $auditTrail->record('public_content.deleted', $publicContent, $this->auditSummary($publicContent));
            $publicContent->delete();
        });

        return redirect()
            ->route('admin.public-content.index', $managedType ? ['type' => $managedType] : [])
            ->with('status', 'Konten publik berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?PublicContent $content = null, ?string $managedType = null): array
    {
        $type = $request->input('type');
        $validator = Validator::make($request->all(), [
            'type' => ['required', Rule::in($managedType === null ? PublicContent::TYPES : [$managedType])],
            'title' => ['required', 'string', 'max:180'],
            'slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('public_contents', 'slug')->ignore($content)],
            'category' => ['required', 'string', 'max:80'],
            'summary' => ['required', 'string', 'max:600'],
            'body' => [Rule::requiredIf(! \in_array($type, ['video', 'education', 'classification', 'guide', 'glossary', 'regulation'], true)), 'nullable', 'string', 'max:50000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'youtube_url' => [Rule::requiredIf(\in_array($type, ['video', 'regulation'], true)), 'nullable', 'url:https', 'max:2048'],
            'thumbnail_url' => ['nullable', 'url:https', 'max:2048'],
            'link_url' => [Rule::requiredIf($type === 'digitalization'), 'nullable', 'url:http,https', 'max:2048'],
            'duration' => ['nullable', 'string', 'max:20'],
            'published_at' => ['nullable', 'date'],
            'is_published' => ['sometimes', 'boolean'],
        ]);

        $validator->after(function ($validator) use ($type, $request): void {
            if ($type === 'digitalization' && $validator->errors()->has('link_url')) {
                return;
            }

            if ($validator->errors()->has('youtube_url')) {
                return;
            }

            if ($type === 'digitalization') {
                $url = $request->input('link_url');

                if (! \is_string($url) || strtolower(parse_url($url, PHP_URL_HOST) ?: '') !== strtolower($request->getHost())) {
                    $validator->errors()->add('link_url', 'Gunakan tautan yang berasal dari domain WASTERA.');
                }
            }

            $url = $request->input('youtube_url');

            if ($type === 'video' && (new PublicContent(['youtube_url' => $url]))->youtubeVideoId() === null) {
                $validator->errors()->add('youtube_url', 'Gunakan tautan YouTube yang valid, seperti youtube.com/watch?v= atau youtu.be/.');
            }

            if ($type === 'regulation') {
                $host = strtolower(parse_url($url, PHP_URL_HOST) ?: '');

                if (! str_ends_with($host, '.go.id')) {
                    $validator->errors()->add('youtube_url', 'Untuk materi regulasi, gunakan tautan sumber resmi pemerintah dengan domain .go.id.');
                }
            }
        });

        return $validator->validate();
    }

    private function managedType(Request $request): ?string
    {
        $type = $request->query('type');

        return \is_string($type) && \in_array($type, PublicContent::TYPES, true) ? $type : null;
    }

    private function assertManagedType(PublicContent $content, ?string $managedType): void
    {
        abort_unless($managedType === null || $content->type === $managedType, 404);
    }

    /**
     * @return array{type: string, title: string, slug: string, is_published: bool}
     */
    private function auditSummary(PublicContent $content): array
    {
        return [
            'type' => $content->type,
            'title' => $content->title,
            'slug' => $content->slug,
            'is_published' => $content->is_published,
        ];
    }
}
