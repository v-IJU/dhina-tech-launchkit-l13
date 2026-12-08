<?php

declare(strict_types=1);

namespace App\Modules\Blog\Controllers\Content;

use App\Core\Headless\ContentCache;
use App\Http\Controllers\Controller;
use App\Modules\Blog\Models\Category;
use App\Modules\Blog\Models\Post;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

#[Group('Content · Blog', weight: 32)]
class BlogController extends Controller
{
    /**
     * Blog posts
     *
     * Published posts, newest first, 12 per page. Filter with category, tag, featured or q (search).
     *
     * @queryParam page integer Page number. Example: 1
     * @queryParam per_page integer 1-48. Example: 12
     * @queryParam category string Category slug. Example: news
     * @queryParam tag string Example: laravel
     * @queryParam featured boolean Only featured posts. Example: 1
     * @queryParam q string Search in titles. Example: docker
     *
     * @unauthenticated
     */
    public function posts(Request $request): JsonResponse
    {
        $filters = $request->only(['page', 'per_page', 'category', 'tag', 'featured', 'q']);
        ksort($filters);

        return response()->json(ContentCache::remember('blog.posts.'.md5((string) json_encode($filters)), function () use ($request) {
            $paginator = Post::query()->published()->with(['category', 'author', 'translations'])
                ->when($request->string('category')->toString(), fn ($q, $slug) => $q->whereHas('category', fn ($c) => $c->where('slug', $slug)))
                ->when($request->string('tag')->toString(), fn ($q, $tag) => $q->whereJsonContains('tags', $tag))
                ->when($request->boolean('featured'), fn ($q) => $q->where('is_featured', true))
                ->when($request->string('q')->toString(), fn ($q, $term) => $q->where('title', 'like', '%'.addcslashes($term, '%_').'%'))
                ->latest('published_at')
                ->paginate(max(1, min(48, $request->integer('per_page', 12))));

            return [
                'data' => collect($paginator->items())->map(fn (Post $p) => $p->localized()->toContent())->all(),
                'meta' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total()],
            ];
        }));
    }

    /**
     * Blog post
     *
     * One published post with the full article (HTML), SEO and 3 related posts from the same category.
     *
     * @urlParam slug string required Example: hello-world
     *
     * @unauthenticated
     */
    public function post(string $slug): JsonResponse
    {
        $data = ContentCache::remember('blog.post.'.$slug, function () use ($slug) {
            $post = Post::query()->published()->with(['category', 'author', 'translations'])->where('slug', $slug)->first();
            if ($post === null) {
                return null;
            }
            $related = Post::query()->published()->with(['category', 'author', 'translations'])
                ->whereKeyNot($post->id)->where('category_id', $post->category_id)->latest('published_at')->limit(3)->get();

            return $post->localized()->toContent(full: true) + ['related' => $related->map(fn (Post $p) => $p->localized()->toContent())->all()];
        });
        abort_if($data === null, 404, __('Post not found.'));

        return response()->json(['data' => $data]);
    }

    /**
     * Blog categories
     *
     * Active categories with their number of published posts.
     *
     * @unauthenticated
     */
    public function categories(): JsonResponse
    {
        return response()->json(['data' => ContentCache::remember('blog.categories', fn () => Category::query()->where('is_active', true)
            ->withCount(['posts' => fn ($q) => $q->published()])->orderBy('name')->get()
            ->map(fn (Category $c) => $c->toContent() + ['posts' => (int) $c->getAttribute('posts_count')])->all())]);
    }
}
