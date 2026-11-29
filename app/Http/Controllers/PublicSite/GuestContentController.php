<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\EducationQuizQuestion;
use App\Models\PublicContent;
use App\Models\TonnageSimulatorSetting;
use App\Services\PublicPageContent;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GuestContentController extends Controller
{
    public function digitalization(PublicPageContent $pageContent): View
    {
        return view('guest_public.pages.digitalization', [
            'pageContent' => $pageContent->forPage('digitalization'),
            'digitalizationCards' => PublicContent::query()
                ->published()
                ->where('type', 'digitalization')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(),
        ]);
    }

    public function education(PublicPageContent $pageContent): View
    {
        return view('guest_public.pages.education', [
            'materials' => $this->materials('education'),
            'pageContent' => $pageContent->forPage('education'),
        ]);
    }

    public function classifications(PublicPageContent $pageContent): View
    {
        return view('guest_public.pages.classification', [
            'materials' => $this->materials('classification'),
            'pageContent' => $pageContent->forPage('classification'),
        ]);
    }

    public function managementGuide(PublicPageContent $pageContent): View
    {
        return view('guest_public.pages.management-guide', [
            'materials' => $this->materials('guide'),
            'pageContent' => $pageContent->forPage('management-guide'),
        ]);
    }

    public function glossary(PublicPageContent $pageContent): View
    {
        return view('guest_public.pages.glossary', [
            'materials' => $this->materials('glossary'),
            'pageContent' => $pageContent->forPage('glossary'),
        ]);
    }

    public function regulations(PublicPageContent $pageContent): View
    {
        return view('guest_public.pages.regulations', [
            'materials' => $this->materials('regulation'),
            'pageContent' => $pageContent->forPage('regulations'),
        ]);
    }

    public function tonnageSimulator(): View
    {
        return view('guest_public.pages.tonnage-simulator', [
            'settings' => TonnageSimulatorSetting::query()->findOrFail(1),
        ]);
    }

    public function quiz(PublicPageContent $pageContent): View
    {
        return view('guest_public.pages.quiz', [
            'questions' => EducationQuizQuestion::query()
                ->published()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(),
            'pageContent' => $pageContent->forPage('quiz'),
        ]);
    }

    public function videos(Request $request, PublicPageContent $pageContent): View
    {
        $search = $this->queryString($request, 'q', 120);
        $category = $this->queryString($request, 'category', 80);
        $videos = PublicContent::query()
            ->published()
            ->where('type', 'video')
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.$search.'%';
                $query->where(function ($query) use ($term): void {
                    $query->where('title', 'like', $term)
                        ->orWhere('summary', 'like', $term)
                        ->orWhere('body', 'like', $term)
                        ->orWhere('category', 'like', $term);
                });
            })
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->orderByDesc('published_at')
            ->paginate(12)
            ->withQueryString();

        $categories = PublicContent::query()
            ->published()
            ->where('type', 'video')
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return view('guest_public.pages.videos', [
            'videos' => $videos,
            'categories' => $categories,
            'searchQuery' => $search,
            'selectedCategory' => $category,
            'pageContent' => $pageContent->forPage('videos'),
        ]);
    }

    public function articles(Request $request, PublicPageContent $pageContent): View
    {
        $search = $this->queryString($request, 'q', 120);
        $category = $this->queryString($request, 'category', 80);
        $articles = PublicContent::query()
            ->published()
            ->where('type', 'article')
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.$search.'%';
                $query->where(function ($query) use ($term): void {
                    $query->where('title', 'like', $term)
                        ->orWhere('summary', 'like', $term)
                        ->orWhere('body', 'like', $term)
                        ->orWhere('category', 'like', $term);
                });
            })
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->orderByDesc('published_at')
            ->paginate(12)
            ->withQueryString();

        $categories = PublicContent::query()
            ->published()
            ->where('type', 'article')
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return view('guest_public.pages.articles', [
            'articles' => $articles,
            'categories' => $categories,
            'searchQuery' => $search,
            'selectedCategory' => $category,
            'pageContent' => $pageContent->forPage('articles'),
        ]);
    }

    public function article(string $slug): View
    {
        $article = PublicContent::query()
            ->published()
            ->where('type', 'article')
            ->where('slug', $slug)
            ->firstOrFail();

        $relatedArticles = PublicContent::query()
            ->published()
            ->where('type', 'article')
            ->where('category', $article->category)
            ->where('id', '!=', $article->getKey())
            ->latest('published_at')
            ->limit(3)
            ->get();

        return view('guest_public.pages.article-detail', compact('article', 'relatedArticles'));
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, PublicContent>
     */
    private function materials(string $type): Collection
    {
        return PublicContent::query()
            ->published()
            ->where('type', $type)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    private function queryString(Request $request, string $key, int $maxLength): string
    {
        $value = $request->query($key);

        return \is_string($value) ? mb_substr(trim($value), 0, $maxLength) : '';
    }
}
