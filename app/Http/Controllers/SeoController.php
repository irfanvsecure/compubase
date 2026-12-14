<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\SeoMeta;
use App\Support\Catalog;
use App\Support\Settings;
use Illuminate\Http\Response;

class SeoController extends Controller
{
    /** Every public page except those whose SEO settings say noindex. */
    public static function pages(): array
    {
        $pages = [];
        foreach (['', 'about', 'contact', 'courses', 'categories', 'schedule', 'corporate', 'partners', 'privacy', 'terms', 'blog'] as $page) {
            $pages[] = ['path' => '/'.$page, 'title' => ucfirst($page ?: 'home')];
            $pages[] = ['path' => '/ar'.($page ? '/'.$page : ''), 'title' => ucfirst($page ?: 'home').' (Arabic)'];
        }
        foreach (Catalog::categories() as $slug => $category) {
            $pages[] = ['path' => '/course-category/'.$slug, 'title' => $category['en']];
            $pages[] = ['path' => '/ar/course-category/'.$slug, 'title' => $category['ar']];
        }
        foreach (Catalog::courses() as $course) {
            $pages[] = ['path' => '/course/'.$course['slug'], 'title' => $course['en']];
            $pages[] = ['path' => '/ar/course/'.$course['slug'], 'title' => $course['ar']];
        }
        foreach (Post::published()->get(['locale', 'slug', 'title', 'updated_at']) as $post) {
            $pages[] = ['path' => ($post->locale === 'ar' ? '/ar' : '').'/blog/'.$post->slug, 'title' => $post->title, 'updated' => $post->updated_at];
        }

        return $pages;
    }

    /** The pages /sitemap.xml lists: every public page except noindex ones and duplicate courses. */
    public static function sitemapPages(): array
    {
        $hidden = SeoMeta::where('robots', 'like', '%noindex%')->pluck('path')->flip();
        // A course entered twice has its canonical on the first entry: only that one is listed.
        foreach (Catalog::courses() as $course) {
            if (Catalog::duplicateOf($course)) {
                $hidden['/course/'.$course['slug']] = $hidden['/ar/course/'.$course['slug']] = true;
            }
        }
        // An empty blog is noindex (pages/blog.blade.php), so it is not listed either.
        foreach (['en' => '/blog', 'ar' => '/ar/blog'] as $locale => $path) {
            if (! Post::hasPublished($locale)) {
                $hidden[$path] = true;
            }
        }

        return array_values(array_filter(self::pages(), fn ($page) => ! isset($hidden[$page['path']])));
    }

    public function sitemap(): Response
    {
        return response()->view('sitemap', ['urls' => self::sitemapPages()])->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /** The course lists the home page's cards and course finder use, kept out of the page's HTML. */
    public static function courseDataScript(bool $ar): string
    {
        $json = fn (array $data) => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);

        return 'window.COURSE_DATA='.$json(Catalog::forScript($ar)).';window.FINDER_DATA='.$json(Catalog::forFinder($ar)).';';
    }

    /** Address of the course list script; ?v changes with the list, so browsers may keep it a year. */
    public static function courseDataUrl(bool $ar): string
    {
        return route('course-data', ['lang' => $ar ? 'ar' : 'en', 'v' => substr(md5(self::courseDataScript($ar)), 0, 10)]);
    }

    public function courseData(\Illuminate\Http\Request $request): Response
    {
        $ar = $request->query('lang') === 'ar';
        $script = self::courseDataScript($ar);
        $current = substr(md5($script), 0, 10) === $request->query('v');

        return response($script)
            ->header('Content-Type', 'application/javascript; charset=UTF-8')
            // An old ?v gets today's list, but only for a short while.
            ->header('Cache-Control', $current ? 'public, max-age=31536000, immutable' : 'public, max-age=300');
    }

    /** llms.txt (llmstxt.org): a short Markdown guide to the site for AI assistants. */
    public function llms(): Response
    {
        $link = fn (string $title, string $path, string $note = '') => '- ['.$title.']('.url($path).')'.($note ? ': '.$note : '');

        $lines = [
            '# CompuBase Training Center',
            '',
            '> Professional training center in Abu Dhabi, UAE. More than 500 instructor-led courses in English and Arabic: management and leadership, HR, finance and accounting, project management, IT, cyber security, AI and languages. Morning and evening classes, Monday to Friday, plus corporate training for companies.',
            '',
            'Every page has an Arabic version under /ar. Phone: +971 2 677 1117.',
            '',
            '## Main pages',
            '',
            $link('All courses', '/courses', 'searchable catalog of every course'),
            $link('Course categories', '/categories'),
            $link('Course schedule', '/schedule', 'upcoming course dates'),
            $link('Corporate training', '/corporate', 'in-house training for organizations'),
            $link('Partners and accreditations', '/partners'),
            $link('About us', '/about'),
            $link('Contact', '/contact', 'register for a course or ask a question'),
            '',
            '## Course categories',
            '',
        ];
        foreach (Catalog::categories() as $slug => $category) {
            $lines[] = $link($category['en'], '/course-category/'.$slug);
        }
        $lines = array_merge($lines, [
            '',
            '## Optional',
            '',
            ...(Post::hasPublished('en') ? [$link('Blog', '/blog')] : []),
            $link('Arabic site', '/ar'),
            $link('Sitemap', '/sitemap.xml', 'every course page'),
        ]);

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function robots(): Response
    {
        // /whatsapp only forwards to wa.me: crawlers have nothing to read there.
        $rules = rtrim(Settings::get('robots_txt'));
        $rules = preg_match('/^User-agent:\s*\*\s*$/mi', $rules)
            ? preg_replace('/^(User-agent:\s*\*\s*)$/mi', "$1\nDisallow: /whatsapp", $rules, 1)
            : $rules."\n\nUser-agent: *\nDisallow: /whatsapp";
        $body = $rules."\n\nSitemap: ".url('sitemap.xml')."\n";

        return response($body)->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
