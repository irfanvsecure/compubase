<?php

namespace App\Support;

use App\Models\Category;
use App\Models\CategoryCopy;
use App\Models\Course;
use App\Models\Post;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;

/**
 * Reads the course catalogue from the database and shapes it for the views.
 * The catalogue was first imported from config/courses.php and resources/content
 * (php artisan catalog:import); the database is now the source of truth.
 *
 * Each course carries its slug, its main category (the first one that lists it)
 * and every category it belongs to. Inside a category listing, a course is
 * shown under that category instead.
 */
class Catalog
{
    /** The sections of a course document, each a list. 'extra' is optional. */
    public const CONTENT_KEYS = ['overview', 'audience', 'methodology', 'competencies', 'objectivesIntro', 'objectives', 'outline'];

    /** Course columns the listings need; the documents are loaded one at a time. */
    private const LIST_COLUMNS = ['courses.id', 'courses.slug', 'courses.title_en', 'courses.title_ar', 'courses.days', 'courses.summary_en', 'courses.summary_ar', 'courses.photo'];

    private static ?array $categories = null;

    private static ?array $courses = null;

    /** The first course with each title, per language: see titleTwin(). */
    private static array $firstByTitle = [];

    /** Forget the loaded catalogue, so the next read sees the latest changes. */
    public static function flush(): void
    {
        self::$categories = null;
        self::$courses = null;
        self::$firstByTitle = [];
    }

    /** Every category in catalogue order, each with its courses keyed by slug. */
    public static function categories(): array
    {
        if (self::$categories !== null) {
            return self::$categories;
        }

        $rows = Category::query()->orderBy('position')->orderBy('id')
            ->with(['courses' => fn ($query) => $query->select(self::LIST_COLUMNS)])
            ->get();

        $cats = [];
        foreach ($rows as $category) {
            foreach ($category->courses as $course) {
                $cats[$course->slug][] = $category->slug;
            }
        }

        self::$categories = [];
        foreach ($rows as $category) {
            $courses = [];
            foreach ($category->courses as $course) {
                $courses[$course->slug] = self::shape($course, $category, $cats[$course->slug]);
            }
            self::$categories[$category->slug] = ['en' => $category->name_en, 'ar' => $category->name_ar, 'group' => $category->group, 'courses' => $courses];
        }

        return self::$categories;
    }

    /** Every course once, in catalogue order, under its main category. */
    public static function courses(): array
    {
        if (self::$courses === null) {
            $courses = [];
            foreach (self::categories() as $category) {
                foreach ($category['courses'] as $slug => $course) {
                    $courses[$slug] ??= $course;
                }
            }
            self::$courses = array_values($courses);
        }

        return self::$courses;
    }

    /**
     * The earlier course with the same title in this language, when $course repeats one:
     * some courses are entered twice, once in each of two categories.
     */
    public static function titleTwin(array $course, bool $ar = false): ?array
    {
        $lang = $ar ? 'ar' : 'en';
        $key = fn (array $c) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', str_replace("\u{200F}", '', $c[$lang]))));
        if (! isset(self::$firstByTitle[$lang])) {
            self::$firstByTitle[$lang] = [];
            foreach (self::courses() as $other) {
                self::$firstByTitle[$lang][$key($other)] ??= $other;
            }
        }
        $twin = self::$firstByTitle[$lang][$key($course)] ?? null;

        return $twin && $twin['slug'] !== $course['slug'] ? $twin : null;
    }

    /**
     * The course $course duplicates, when it repeats an earlier one (same title in English
     * or Arabic, same length): its canonical address is that course's page.
     */
    public static function duplicateOf(array $course): ?array
    {
        $twin = self::titleTwin($course) ?? self::titleTwin($course, true);

        return $twin && $twin['days'] === $course['days'] ? $twin : null;
    }

    public static function find(string $slug): ?array
    {
        foreach (self::courses() as $course) {
            if ($course['slug'] === $slug) {
                return $course;
            }
        }

        return null;
    }

    /** One course as the views use it, listed under $category. */
    private static function shape(Course $course, Category $category, array $cats): array
    {
        return [
            'en' => $course->title_en,
            'ar' => $course->title_ar,
            'days' => $course->days,
            'summary' => [
                'en' => $course->summary_en ?: self::fileOverview($course->slug, false),
                'ar' => $course->summary_ar ?: self::fileOverview($course->slug, true),
            ],
            'photo' => $course->photo,
            'slug' => $course->slug,
            'cat' => $category->slug,
            'cats' => $cats,
            'catEn' => $category->name_en,
            'catAr' => $category->name_ar,
        ];
    }

    /**
     * The course outline taken from CompuBase's course document, or null when
     * no document has been supplied yet.
     */
    public static function content(array $course, bool $ar = false): ?array
    {
        $content = Course::where('slug', $course['slug'])->value($ar ? 'content_ar' : 'content_en');
        if (! is_array($content)) {
            $content = self::fileDocument($course['slug'], $ar);
        }

        return is_array($content) ? self::normalizeContent($content) : null;
    }

    /** Course document saved beside the app when the database column is still empty. */
    private static function fileDocument(string $slug, bool $ar): ?array
    {
        $path = resource_path('content/'.($ar ? 'ar' : 'en').'/'.$slug.'.json');
        if (! is_file($path)) {
            return null;
        }
        $decoded = json_decode(file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    private static function fileOverview(string $slug, bool $ar): ?string
    {
        $overview = self::fileDocument($slug, $ar)['overview'][0] ?? null;

        return is_string($overview) && $overview !== '' ? $overview : null;
    }

    /** A course document with every section the course page reads, missing ones empty. */
    public static function normalizeContent(array $content): array
    {
        foreach (self::CONTENT_KEYS as $key) {
            $content[$key] = array_values((array) ($content[$key] ?? []));
        }

        return $content;
    }

    /** First sentence of the course overview, or null when there is no document yet. */
    public static function summary(array $course, bool $ar = false): ?string
    {
        return $course['summary'][$ar ? 'ar' : 'en'] ?? null;
    }

    /**
     * The summary as a course card shows it: cut at a word to about the two lines the card has room for.
     * The full text is on the course's own page; repeated on every card it made the lists long and hard to read.
     */
    public static function cardSummary(array $course, bool $ar = false, int $length = 110): ?string
    {
        $summary = trim((string) self::summary($course, $ar));
        if (mb_strlen($summary) <= $length) {
            return $summary ?: null;
        }

        return rtrim(preg_replace('/\s+\S*$/u', '', mb_substr($summary, 0, $length + 1)), ' ,;:–—-.').'…';
    }

    /**
     * The contact form with this course chosen. The course is in the #fragment (read by bootPage() in
     * js/compubase.js), not in ?course=, so search engines see one contact page instead of one per course.
     */
    public static function enquireUrl(array $course, bool $ar = false): string
    {
        return url($ar ? '/ar/contact' : '/contact').'#course='.rawurlencode($course['en']);
    }

    /** URL of the course photo, or null when there is none. */
    public static function photo(array $course): ?string
    {
        $photo = $course['photo'] ?? null;

        return $photo && is_file(base_path($photo)) ? asset($photo) : null;
    }

    /** Up to $count other courses from the same category, following this one. */
    public static function related(array $course, int $count = 3): array
    {
        $siblings = array_values(self::categories()[$course['cat']]['courses']);
        $at = array_search($course['slug'], array_column($siblings, 'slug'));
        $others = array_merge(array_slice($siblings, $at + 1), array_slice($siblings, 0, $at));

        return array_slice($others, 0, $count);
    }

    public static function url(array $course, bool $ar = false): string
    {
        return url(($ar ? 'ar/' : '').'course/'.$course['slug']);
    }

    /** Address of a category page. */
    public static function categoryUrl(string $slug, bool $ar = false): string
    {
        return url(($ar ? 'ar/' : '').'course-category/'.$slug);
    }

    public static function title(array $course, bool $ar = false): string
    {
        return $ar ? $course['ar'] : $course['en'];
    }

    public static function category(array $course, bool $ar = false): string
    {
        return $ar ? $course['catAr'] : $course['catEn'];
    }

    public static function duration(int $days, bool $ar = false): string
    {
        if (! $ar) {
            if ($days >= 30 && $days % 30 === 0) {
                $months = $days / 30;

                return $months.' '.($months === 1 ? 'month' : 'months');
            }

            return $days.' '.($days === 1 ? 'day' : 'days');
        }

        if ($days >= 30 && $days % 30 === 0) {
            $months = $days / 30;

            return match (true) {
                $months === 1 => 'شهر واحد',
                $months === 2 => 'شهران',
                $months <= 10 => $months.' أشهر',
                default => $months.' شهراً',
            };
        }

        return match (true) {
            $days === 1 => 'يوم واحد',
            $days === 2 => 'يومان',
            $days <= 10 => $days.' أيام',
            default => $days.' يوماً',
        };
    }

    /**
     * The written copy of a category page (SEO title, description, sections, picks, FAQ),
     * from resources/content/categories/{en,ar}/{slug}.php, or null when none is written yet.
     */
    public static function categoryContent(string $slug, bool $ar = false): ?array
    {
        // Copy edited through the MCP server (update_category_content) wins over the file.
        try {
            $saved = CategoryCopy::where(['slug' => $slug, 'locale' => $ar ? 'ar' : 'en'])->value('content');
        } catch (QueryException $e) {
            report($e); // e.g. php artisan migrate has not run yet: show the default copy instead of failing
            $saved = null;
        }
        if ($saved !== null) {
            return is_array($saved) ? $saved : json_decode($saved, true);
        }

        return self::categoryContentFile($slug, $ar);
    }

    /** The copy a category page ships with, from resources/content/categories. */
    public static function categoryContentFile(string $slug, bool $ar = false): ?array
    {
        $path = resource_path('content/categories/'.($ar ? 'ar' : 'en').'/'.$slug.'.php');
        $content = is_file($path) ? require $path : null;

        return is_array($content) ? $content : null;
    }

    /** The link markers richText() understands, for tool descriptions. */
    public const LINK_HELP = 'Link with markers: [[course-slug|text]] to a course, [[cat:category-slug|text]] to a category, [[post:post-slug|text]] to a blog post, '
        .'[[page:contact|text]] to a main page (home, about, courses, schedule, corporate, contact, blog), [[/any/path|text]] to any page of this site (e.g. [[/ar/about|…]] or [[/course/pmp#outline|…]]), '
        .'[[#section-id|text]] to a place on the same page, or [[https://example.com|text]] to another website. A marker that points nowhere shows as plain text.';

    /**
     * Escape a line of copy and turn its link markers into links: [[course-slug]] or
     * [[course-slug|text]], [[cat:slug|text]], [[post:slug|text]], [[page:route|text]],
     * [[/path|text]], [[#id|text]] and [[https://…|text]].
     */
    public static function richText(string $text, bool $ar = false): string
    {
        return preg_replace_callback('~\[\[(?:(cat|page|post):([a-z0-9-]+)|([a-z0-9-]+)|(/[^\]|\s]*|#[^\]|\s]+|https?://[^\]|\s]+))(?:\|([^\]]+))?\]\]~', function ($m) use ($ar) {
            [$kind, $target, $label] = [$m[1], $m[2] !== '' ? $m[2] : $m[3], $m[5] ?? ''];
            $address = html_entity_decode($m[4] ?? '', ENT_QUOTES | ENT_HTML5);
            $plain = fn () => $label !== '' ? $label : e($address !== '' ? $address : $target);
            if ($address !== '') {
                $external = str_starts_with($address, 'http') && ! str_starts_with($address, url('/'));
                $href = $address[0] === '/' ? url($address) : $address;

                return '<a href="'.e($href).'"'.($external ? ' target="_blank" rel="noopener"' : '').'>'.$plain().'</a>';
            }
            if ($kind === 'cat') {
                if (! isset(self::categories()[$target])) {
                    return $plain();
                }
                $href = self::categoryUrl($target, $ar);
                $label = $label !== '' ? $label : e(self::categories()[$target][$ar ? 'ar' : 'en']);
            } elseif ($kind === 'page') {
                $route = $ar && $target !== 'home' ? $target.'-ar' : ($ar ? 'home-ar' : $target);
                if (! Route::has($route)) {
                    return $plain();
                }
                $href = route($route);
            } elseif ($kind === 'post') {
                $post = Post::where(['slug' => $target, 'locale' => $ar ? 'ar' : 'en'])->first() ?? Post::where('slug', $target)->first();
                if (! $post?->isLive()) {
                    return $plain();
                }
                $href = $post->url();
                $label = $label !== '' ? $label : e($post->title);
            } else {
                $course = self::find($target);
                if (! $course) {
                    return $label !== '' ? $label : $target;
                }
                $href = self::url($course, $ar);
                $label = $label !== '' ? $label : e(self::title($course, $ar));
            }

            return '<a href="'.e($href).'">'.$label.'</a>';
        }, e($text, false));
    }

    /** The catalogue as the home page script needs it. */
    /** The home course finder list: title, search text, link, category, category slugs and length. */
    public static function forFinder(bool $ar = false): array
    {
        return collect(self::courses())
            ->sortBy(fn ($c) => self::title($c, $ar), SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn ($c) => [
                't' => self::title($c, $ar),
                's' => mb_strtolower($c['en'].' '.$c['ar']),
                'u' => self::url($c, $ar),
                'c' => self::category($c, $ar),
                'k' => $c['cats'],
                'd' => $c['days'],
                'l' => self::duration($c['days'], $ar),
            ])->values()->all();
    }

    public static function forScript(bool $ar = false): array
    {
        return array_map(fn ($c) => [
            'cats' => $c['cats'],
            'catName' => self::category($c, $ar),
            'title' => self::title($c, $ar),
            'dur' => self::duration($c['days'], $ar),
            'summary' => self::cardSummary($c, $ar),
            'url' => self::url($c, $ar),
            'enquire' => self::enquireUrl($c, $ar),
            'photo' => self::photo($c),
            'mark' => mb_strtoupper(mb_substr(preg_replace('/^(the|a|an)\s+/i', '', $c['en']), 0, 1)),
        ], self::courses());
    }
}
