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

    public function sitemap(): Response
    {
        $hidden = SeoMeta::where('robots', 'like', '%noindex%')->pluck('path')->flip();
        // A course entered twice has its canonical on the first entry: only that one is listed.
        foreach (Catalog::courses() as $course) {
            if (Catalog::duplicateOf($course)) {
                $hidden['/course/'.$course['slug']] = $hidden['/ar/course/'.$course['slug']] = true;
            }
        }
        $urls = array_filter(self::pages(), fn ($page) => ! isset($hidden[$page['path']]));

        return response()->view('sitemap', ['urls' => $urls])->header('Content-Type', 'application/xml; charset=UTF-8');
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
            $link('Blog', '/blog'),
            $link('Arabic site', '/ar'),
            $link('Sitemap', '/sitemap.xml', 'every course page'),
        ]);

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function robots(): Response
    {
        $body = rtrim(Settings::get('robots_txt'))."\n\nSitemap: ".url('sitemap.xml')."\n";

        return response($body)->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
