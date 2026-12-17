<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Redirect;
use App\Models\SeoMeta;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('catalog:import')->assertSuccessful();
    }

    public function test_every_main_page_renders(): void
    {
        foreach (['/', '/about', '/contact', '/courses', '/schedule', '/corporate', '/partners', '/privacy', '/terms', '/blog',
            '/ar', '/ar/about', '/ar/contact', '/ar/courses', '/ar/schedule', '/ar/corporate', '/ar/partners', '/ar/privacy', '/ar/terms', '/ar/blog'] as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_course_pages_render_from_the_database(): void
    {
        $this->get('/course/emotional-intelligence')->assertOk()
            ->assertSee('Emotional Intelligence')
            ->assertSee('The intersection of emotions and reasoning in the workplace');
        $this->get('/ar/course/emotional-intelligence')->assertOk()->assertSee('الذكاء العاطفي');
        $this->get('/course/no-such-course')->assertNotFound();
    }

    public function test_seo_overrides_replace_the_page_defaults(): void
    {
        // By default the site may be indexed.
        $this->get('/about')
            ->assertSee('<meta name="robots" content="index, follow">', false)
            ->assertDontSee('name="googlebot"', false);

        // While the site is noindex, only search engines get it; SEO audit tools may crawl.
        Settings::set('robots', 'noindex, nofollow');
        $this->get('/about')
            ->assertSee('<meta name="googlebot" content="noindex, nofollow">', false)
            ->assertSee('<meta name="bingbot" content="noindex, nofollow">', false);

        SeoMeta::create(['path' => '/about', 'title' => 'About CompuBase & Team', 'description' => 'Custom description', 'robots' => 'noindex, follow']);
        $this->get('/about')
            ->assertSee('<title>About CompuBase &amp; Team</title>', false)
            ->assertSee('<meta name="description" content="Custom description">', false)
            ->assertSee('<meta name="robots" content="noindex, follow">', false);

        Settings::set('robots', 'index, follow');
        $this->get('/contact')
            ->assertSee('<meta name="robots" content="index, follow">', false)
            ->assertDontSee('name="googlebot"', false);
    }

    public function test_page_titles_are_not_double_escaped(): void
    {
        $this->get('/course/emotional-intelligence')->assertSee('<title>Emotional Intelligence — CompuBase Training Center, Abu Dhabi</title>', false);
    }

    public function test_home_links_match_its_canonical_and_saved_texts_follow(): void
    {
        $home = rtrim(url('/'), '/');
        // saved before the addresses changed: both the text looked for and its replacement hold old links
        \App\Models\PageText::create(['path' => '/about', 'find' => '<li><a href="'.$home.'">Home</a></li>', 'replace' => '<li><a href="'.$home.'">Start</a> <a href="https://wa.me/971566893378">Chat</a></li>', 'is_html' => true]);
        $this->get('/about')->assertSee('<li><a href="'.$home.'/">Start</a> <a href="'.route('whatsapp').'">Chat</a></li>', false)
            ->assertDontSee('href="'.$home.'"', false)->assertDontSee('wa.me/');
        $this->get('/sitemap.xml')->assertSee('<loc>'.$home.'/</loc>', false)->assertDontSee('<loc>'.$home.'</loc>', false);
    }

    public function test_course_cards_show_a_short_summary(): void
    {
        $course = collect(\App\Support\Catalog::courses())->first(fn ($c) => mb_strlen((string) \App\Support\Catalog::summary($c)) > 200);
        $short = \App\Support\Catalog::cardSummary($course);
        $this->assertLessThanOrEqual(111, mb_strlen($short));
        $this->assertStringEndsWith('…', $short);
        $this->assertStringStartsWith(mb_substr($short, 0, -1), \App\Support\Catalog::summary($course));
        $this->get('/course-category/'.$course['cats'][0])->assertSee('<p>'.e($short).'</p>', false)->assertDontSee(\App\Support\Catalog::summary($course));
    }

    public function test_the_arabic_home_links_the_courses_the_english_home_features(): void
    {
        foreach (['data-analysis-and-reporting-techniques-using-excel', 'project-management-professional-pmp', 'events-and-conferences-management'] as $slug) {
            $this->get('/ar')->assertSee('href="'.url('/ar/course/'.$slug).'"', false);
        }
    }

    public function test_every_footer_links_the_popular_courses(): void
    {
        foreach (['', '/about', '/categories', '/courses', '/course-category/english-courses', '/course/critical-thinking', '/privacy', '/partners', '/blog'] as $path) {
            $this->get($path ?: '/')->assertSee('href="'.url('/course/data-analysis-and-reporting-techniques-using-excel').'"', false);
            $this->get('/ar'.$path)->assertSee('href="'.url('/ar/course/data-analysis-and-reporting-techniques-using-excel').'"', false);
        }
    }

    public function test_the_all_courses_page_stays_light(): void
    {
        $html = $this->get('/courses')->assertOk()->getContent();
        $this->assertStringContainsString('data-sum="', $html);
        $text = trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('~<(script|style)\b.*?</\1>~s', '', $html))));
        $this->assertGreaterThan(0.11, strlen($text) / strlen($html), 'text to HTML ratio');
    }

    public function test_whatsapp_links_go_through_a_route_crawlers_skip(): void
    {
        $this->get('/')->assertSee('href="'.route('whatsapp').'"', false)->assertDontSee('wa.me/');
        $this->get('/whatsapp')->assertRedirect('https://wa.me/971566893378')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/robots.txt')->assertSee("User-agent: *\nDisallow: /whatsapp", false);

        Settings::set('robots_txt', "User-agent: Googlebot\nAllow: /");
        $this->get('/robots.txt')->assertSee("User-agent: *\nDisallow: /whatsapp", false)->assertSee('User-agent: Googlebot');
    }

    public function test_an_empty_blog_is_not_linked_listed_or_indexed(): void
    {
        $this->get('/about')->assertDontSee('href="'.route('blog').'"', false);
        $this->get('/blog')->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->get('/sitemap.xml')->assertDontSee('<loc>'.url('/blog').'</loc>', false);
        $this->get('/llms.txt')->assertDontSee(url('/blog').')');

        Post::create(['locale' => 'en', 'slug' => 'first', 'title' => 'First', 'body' => 'Text', 'status' => 'published', 'published_at' => now()->subDay()]);
        $this->get('/about')->assertSee('href="'.route('blog').'"', false);
        $this->get('/blog')->assertDontSee('noindex');
        $this->get('/sitemap.xml')->assertSee('<loc>'.url('/blog').'</loc>', false);
        // the Arabic blog is still empty
        $this->get('/ar/about')->assertDontSee('href="'.route('blog-ar').'"', false);
    }

    public function test_blog_shows_only_published_posts_and_previews_drafts(): void
    {
        $live = Post::create(['locale' => 'en', 'slug' => 'live-post', 'title' => 'Live post', 'body' => "## Hello\n\nText with <script>alert(1)</script>", 'status' => 'published', 'published_at' => now()->subDay()]);
        $draft = Post::create(['locale' => 'en', 'slug' => 'draft-post', 'title' => 'Draft post', 'body' => 'Draft', 'status' => 'draft']);
        Post::create(['locale' => 'ar', 'slug' => 'arabic-post', 'title' => 'مقال', 'body' => 'نص', 'status' => 'published', 'published_at' => now()->subDay()]);

        $this->get('/blog')->assertSee('Live post')->assertDontSee('Draft post')->assertDontSee('مقال');
        $this->get('/ar/blog')->assertSee('مقال');
        $this->get('/blog/live-post')->assertOk()->assertSee('<h2>Hello</h2>', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->get('/blog/draft-post')->assertNotFound();
        $this->get(URL::temporarySignedRoute('blog.preview', now()->addHour(), ['post' => $draft->id]))->assertOk()->assertSee('Draft post');
        $this->get('/blog-preview/'.$draft->id)->assertForbidden();
        $this->assertTrue($live->isLive());
    }

    public function test_sitemap_and_robots(): void
    {
        SeoMeta::create(['path' => '/corporate', 'robots' => 'noindex']);

        $this->get('/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee(url('/course/emotional-intelligence'))
            ->assertSee(url('/ar/course/emotional-intelligence'))
            ->assertDontSee(url('/corporate').'<', false);

        $this->get('/robots.txt')->assertOk()->assertSee('User-agent: *')->assertSee('Sitemap: '.url('sitemap.xml'));
        $this->get('/llms.txt')->assertOk()->assertSee('# CompuBase Training Center')->assertSee(url('/course-category/'), false);
    }

    public function test_www_moves_to_the_bare_domain_and_https_gets_hsts(): void
    {
        $this->get('http://www.compubasetraining.ae/about?x=1')->assertStatus(301)->assertRedirect('https://compubasetraining.ae/about?x=1');
        $this->get('http://compubasetraining.ae/about')->assertStatus(301)->assertRedirect('https://compubasetraining.ae/about')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://compubasetraining.ae/about')->assertOk()->assertHeader('Strict-Transport-Security');
        $this->get('http://localhost/about')->assertOk();
    }

    public function test_hreflang_only_on_pages_without_a_query_string(): void
    {
        $this->get('/contact')->assertSee('hreflang="ar"', false);
        $this->get('/contact?course=emotional-intelligence')->assertDontSee('hreflang=', false)->assertSee('<link rel="canonical" href="'.url('/contact').'">', false);
    }

    public function test_enquire_links_add_no_address_per_course(): void
    {
        $course = \App\Support\Catalog::find('emotional-intelligence');
        foreach (['', '/ar'] as $ar) {
            foreach (['/courses', '/course/emotional-intelligence', '/course-category/'.$course['cats'][0]] as $path) {
                $this->get($ar.$path)->assertSee('href="'.url($ar.'/contact').'#course=Emotional%20Intelligence"', false)->assertDontSee('contact?course=', false);
            }
            $this->get($ar.'/contact')->assertSee('<option value="Emotional Intelligence"', false);
        }
        $this->get('/contact?course=emotional-intelligence')->assertSee('<option value="Emotional Intelligence" selected', false);
    }

    public function test_saved_redirects_answer_head_requests_too(): void
    {
        \App\Models\Redirect::create(['from_path' => '/old-page', 'to_path' => '/about', 'status_code' => 301]);
        $this->get('/old-page')->assertStatus(301)->assertRedirect(url('/about'));
        $this->call('HEAD', '/old-page')->assertStatus(301)->assertRedirect(url('/about'));
    }

    public function test_long_titles_lose_the_brand_suffix(): void
    {
        $this->get('/course/accounting-and-finance-policies-and-procedures')
            ->assertSee('<title>Accounting and Finance Policies and Procedures — CompuBase</title>', false);
        // Over 75 even with the short brand: the name is cut at a word, the brand stays.
        $this->get('/course/contract-administration-understanding-and-implementing-contractual-obligations')
            ->assertSee('<title>Contract Administration: Understanding and Implementing… — CompuBase</title>', false);
    }

    public function test_a_course_entered_twice_points_search_engines_at_the_first(): void
    {
        $this->get('/course/certified-information-security-manager-cism-isaca-it-governance')
            ->assertSee('<link rel="canonical" href="'.url('/course/certified-information-security-manager-cism-isaca').'">', false)
            ->assertSee('— IT Governance</title>', false)
            ->assertDontSee('hreflang=', false);
        $this->get('/course/certified-information-security-manager-cism-isaca')
            ->assertSee('<link rel="canonical" href="'.url('/course/certified-information-security-manager-cism-isaca').'">', false);
        $this->get('/sitemap.xml')
            ->assertSee(url('/course/certified-information-security-manager-cism-isaca').'<', false)
            ->assertDontSee(url('/course/certified-information-security-manager-cism-isaca-it-governance'));
    }

    public function test_the_home_page_loads_the_course_list_from_a_cached_script(): void
    {
        $html = $this->get('/')->assertOk()->assertSee('window.COURSE_DATA = [];', false)->getContent();
        $this->assertLessThan(400_000, strlen($html));
        $this->assertSame(1, preg_match('#src="([^"]*course-data\.js[^"]*)"#', $html, $m));

        $this->get(html_entity_decode($m[1]))->assertOk()
            ->assertHeader('Content-Type', 'application/javascript; charset=UTF-8')
            ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public')
            ->assertSee('window.COURSE_DATA=[', false)
            ->assertSee('Emotional Intelligence');
        $this->get('/course-data.js?lang=ar&v=old')->assertHeader('Cache-Control', 'max-age=300, public');
    }

    public function test_main_pages_have_their_own_descriptions(): void
    {
        $descriptions = collect(['/about', '/contact', '/courses', '/schedule', '/corporate', '/ar/about', '/ar/contact', '/ar/courses', '/ar/schedule', '/ar/corporate'])
            ->map(fn ($path) => preg_match('/<meta name="description" content="([^"]*)"/', $this->get($path)->getContent(), $m) ? $m[1] : '');
        $this->assertCount(10, $descriptions->filter()->unique());
    }

    public function test_old_wordpress_addresses_move_to_their_new_pages(): void
    {
        $this->get('/creative-thinking-and-innovation-techniques/')->assertStatus(301)->assertRedirect(url('/course/creative-thinking-and-innovation-techniques'));
        $this->get('/communication-business-writing-skills/')->assertStatus(301)->assertRedirect(url('/courses?go=communication-and-business-writing-skills'));
        $this->get('/shaping-the-future-for-a-strategic-foresight/')->assertStatus(301)->assertRedirect(url('/course/shaping-the-future-for-a-strategic-foresight'));
        $this->get('/happiness-positivity-in-workplace/')->assertStatus(301)->assertRedirect(url('/course/happiness-and-positivity-in-workplace'));

        foreach (['creative-thinking-and-innovation-techniques', 'shaping-the-future-for-a-strategic-foresight', 'happiness-and-positivity-in-workplace'] as $slug) {
            $this->get("/course/{$slug}")->assertOk();
        }
    }

    public function test_saved_redirects_replace_not_found(): void
    {
        Redirect::point('/course/old-name', '/course/emotional-intelligence');

        $this->get('/course/old-name')->assertRedirect(url('/course/emotional-intelligence'))->assertStatus(301);
        $this->get('/totally/unknown')->assertNotFound();
        $this->assertSame(1, Redirect::first()->hits);
    }
}
