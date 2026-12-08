<?php

declare(strict_types=1);

namespace App\Modules\Pages\Controllers\Content;

use App\Core\Headless\ContentCache;
use App\Http\Controllers\Controller;
use App\Modules\Pages\Models\Page;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Content · Pages', weight: 31)]
class PageController extends Controller
{
    /**
     * Pages
     *
     * Every published page (title + path), e.g. for the frontend's static paths.
     *
     * @unauthenticated
     */
    public function index(): JsonResponse
    {
        return response()->json(['data' => ContentCache::remember('pages', fn () => Page::query()->originals()->where('status', 'published')
            ->orderBy('title')->get()
            ->map(fn (Page $p) => ['title' => $p->localized()->title, 'slug' => $p->slug, 'path' => $p->is_home ? '/' : '/'.$p->slug, 'is_home' => (bool) $p->is_home])
            ->all())]);
    }

    /**
     * Home page
     *
     * The page marked "home" (or slug "home"), with SEO and all its blocks ready to render.
     *
     * @unauthenticated
     */
    public function home(): JsonResponse
    {
        $data = ContentCache::remember('page.__home', function () {
            $page = Page::query()->originals()->where('status', 'published')->where('is_home', true)->first()
                ?? Page::query()->originals()->where('status', 'published')->where('slug', 'home')->first();

            return $page?->localized()->toContent();
        });
        abort_if($data === null, 404, __('No home page published yet.'));

        return response()->json(['data' => $data]);
    }

    /**
     * Page by slug
     *
     * One published page with SEO and its blocks. Blocks that show other content (services, testimonials,
     * FAQs, latest posts, slides) include that content, so one request renders the whole page.
     *
     * @urlParam slug string required The page slug. Example: about
     *
     * @unauthenticated
     */
    public function show(string $slug): JsonResponse
    {
        $data = ContentCache::remember('page.'.$slug, fn () => Page::query()->originals()
            ->where('status', 'published')->where('slug', $slug)->first()?->localized()->toContent());
        abort_if($data === null, 404, __('Page not found.'));

        return response()->json(['data' => $data]);
    }
}
