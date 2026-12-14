<?php

namespace Tests\Feature;

use App\Google\Analytics;
use App\Google\Credentials;
use App\Google\SearchConsole;
use App\Google\WebVitals;
use Google\Auth\Credentials\InsecureCredentials;
use Google\Auth\FetchAuthTokenInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use App\Mcp\Servers\CompubaseServer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The Google tools against recorded answers: nothing here reaches Google. */
class GoogleToolsTest extends TestCase
{
    use RefreshDatabase;

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.ga4_property_id' => '123456789', 'services.google.gsc_site_url' => 'https://example.com/']);
    }

    /** Calls a tool by its name and returns the answer: [isError, decoded JSON or text]. */
    private function callTool(string $name, array $args): array
    {
        $response = CompubaseServer::actingAs(User::factory()->create())->tool("App\\Mcp\\Tools\\".Str::studly($name), $args);
        $result = (fn () => $this->response->toArray()['result'])->call($response);
        $text = $result['content'][0]['text'] ?? '';

        return [$result['isError'] ?? false, $text];
    }

    /** Calls a tool and returns its decoded result; fails the test if the tool refused. */
    private function tool(string $name, array $args = []): mixed
    {
        [$error, $text] = $this->callTool($name, $args);
        $this->assertFalse($error, "$name refused: $text");

        return json_decode($text, true);
    }

    /** Calls a tool expecting a refusal and returns its message. */
    private function refused(string $name, array $args = []): string
    {
        [$error, $text] = $this->callTool($name, $args);
        $this->assertTrue($error, "$name should have refused");

        return $text;
    }

    /** Both services answer with these responses, in order, and need no key. */
    private function google(Response ...$responses): void
    {
        $this->sent = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->sent));
        $http = new Client(['handler' => $stack]);
        $credentials = new class extends Credentials
        {
            public function fetcher(string $scope): FetchAuthTokenInterface
            {
                return new InsecureCredentials;
            }
        };
        $this->app->bind(Analytics::class, fn () => new Analytics($credentials, $http));
        $this->app->bind(SearchConsole::class, fn () => new SearchConsole($credentials, $http));
    }

    private function answer(array $body, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body));
    }

    private function ga(array $dimensions, array $metrics): Response
    {
        $values = fn (array $list) => array_map(fn ($v) => ['value' => (string) $v], array_values($list));

        return $this->answer([
            'dimensionHeaders' => array_map(fn ($n) => ['name' => $n], array_keys($dimensions)),
            'metricHeaders' => array_map(fn ($n) => ['name' => $n, 'type' => 'TYPE_INTEGER'], array_keys($metrics)),
            'rows' => [['dimensionValues' => $values($dimensions), 'metricValues' => $values($metrics)]],
            'rowCount' => 1,
            'metadata' => ['timeZone' => 'Asia/Dubai'],
        ]);
    }

    private function body(int $i): array
    {
        return json_decode((string) $this->sent[$i]['request']->getBody(), true);
    }

    public function test_analytics_summary(): void
    {
        $this->google(
            $this->ga([], ['activeUsers' => 12, 'newUsers' => 9, 'sessions' => 20, 'screenPageViews' => 41, 'eventCount' => 90, 'engagementRate' => '0.55', 'averageSessionDuration' => '61.5']),
            $this->ga(['date' => '20261130'], ['activeUsers' => 3, 'sessions' => 4, 'screenPageViews' => 8, 'eventCount' => 15]),
        );
        $out = $this->tool('get_analytics_summary', ['days' => 7]);

        $this->assertSame('123456789', $out['property_id']);
        $this->assertSame(12, $out['totals']['activeUsers']);
        $this->assertSame(0.55, $out['totals']['engagementRate']);
        $this->assertSame('20261130', $out['daily'][0]['date']);
        $this->assertSame('Asia/Dubai', $out['time_zone']);
        $this->assertStringContainsString('properties/123456789:runReport', (string) $this->sent[0]['request']->getUri());
        $this->assertSame(['startDate' => '7daysAgo', 'endDate' => 'yesterday'], $this->body(0)['dateRanges'][0]);
    }

    public function test_traffic_pages_and_events(): void
    {
        $cases = [
            'get_traffic_sources' => [['sessionDefaultChannelGroup' => 'Organic Search', 'sessionSource' => 'google', 'sessionMedium' => 'organic'], ['sessions' => 5, 'activeUsers' => 4, 'engagedSessions' => 3, 'engagementRate' => '0.6']],
            'get_top_pages' => [['pagePath' => '/about/', 'pageTitle' => 'About'], ['screenPageViews' => 7, 'activeUsers' => 5, 'userEngagementDuration' => 120]],
            'get_analytics_events' => [['eventName' => 'page_view'], ['eventCount' => 30, 'activeUsers' => 9]],
        ];
        foreach ($cases as $name => [$dimensions, $metrics]) {
            $this->google($this->ga($dimensions, $metrics));
            $out = $this->tool($name, ['start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'limit' => 10]);

            $this->assertSame(array_keys($dimensions + $metrics), array_keys($out['rows'][0]), $name);
            $this->assertSame(['startDate' => '2026-11-01', 'endDate' => '2026-11-30'], $this->body(0)['dateRanges'][0], $name);
            $this->assertEquals(10, $this->body(0)['limit'], $name);
            $this->assertTrue($this->body(0)['orderBys'][0]['desc'], $name);
        }
    }

    public function test_an_empty_property_is_said_to_be_empty(): void
    {
        $this->google($this->answer(['rowCount' => 0]), $this->answer(['rowCount' => 0]));
        $out = $this->tool('get_analytics_summary');

        $this->assertNull($out['totals']);
        $this->assertStringContainsString('no data', $out['note']);
    }

    public function test_analytics_refusals_say_what_to_fix(): void
    {
        $this->google($this->answer(['error' => ['code' => 403, 'message' => 'User does not have sufficient permissions for this property.', 'status' => 'PERMISSION_DENIED']], 403));
        $message = $this->refused('get_top_pages');
        $this->assertStringContainsString('PERMISSION_DENIED', $message);
        $this->assertStringContainsString('as Viewer', $message);

        config(['services.google.ga4_property_id' => 'G-ABC123']);
        $this->assertStringContainsString("property's number", $this->refused('get_traffic_sources'));
        config(['services.google.ga4_property_id' => null]);
        $this->assertStringContainsString('GA4_PROPERTY_ID is not set', $this->refused('get_analytics_events'));
    }

    public function test_search_queries(): void
    {
        $this->google(
            $this->answer(['rows' => [['clicks' => 30, 'impressions' => 900, 'ctr' => 0.033333, 'position' => 11.26]]]),
            $this->answer(['rows' => [['keys' => ['it company uae'], 'clicks' => 8, 'impressions' => 100, 'ctr' => 0.08, 'position' => 4.04]]]),
        );
        $out = $this->tool('get_search_queries', ['start_date' => '2026-11-01', 'end_date' => '2026-11-28', 'limit' => 5]);

        $this->assertSame(['clicks' => 30, 'impressions' => 900, 'ctr' => 0.0333, 'position' => 11.3], $out['totals']);
        $this->assertSame(['query' => 'it company uae', 'clicks' => 8, 'impressions' => 100, 'ctr' => 0.08, 'position' => 4], array_replace($out['rows'][0], ['position' => (int) $out['rows'][0]['position']]));
        $this->assertSame(['query'], $this->body(1)['dimensions']);
        $this->assertSame(5, $this->body(1)['rowLimit']);
        $this->assertSame('2026-11-01', $this->body(1)['startDate']);
        $this->assertStringContainsString('https%3A%2F%2Fexample.com%2F/searchAnalytics/query', (string) $this->sent[1]['request']->getUri());
    }

    public function test_search_performance(): void
    {
        $this->google($this->answer([]), $this->answer([]));
        $out = $this->tool('get_search_performance', ['dimension' => 'country']);

        $this->assertSame([], $out['rows']);
        $this->assertStringContainsString('no data', $out['note']);
        $this->assertSame(['country'], $this->body(1)['dimensions']);
        $this->assertSame(27, (int) \Carbon\CarbonImmutable::parse($out['date_range']['start'])->diffInDays($out['date_range']['end']));
    }

    public function test_search_refusals_say_what_to_fix(): void
    {
        $this->google($this->answer(['error' => ['code' => 403, 'message' => "User does not have sufficient permission for site 'https://example.com/'.", 'errors' => [['message' => "User does not have sufficient permission for site 'https://example.com/'.", 'reason' => 'forbidden']]]], 403));
        $message = $this->refused('get_search_queries');
        $this->assertStringContainsString('HTTP 403', $message);
        $this->assertStringContainsString('Restricted access', $message);

        $this->assertStringContainsString('dimension must be one of', $this->refused('get_search_performance', ['dimension' => 'colour']));
        $this->assertStringContainsString('both start_date and end_date', $this->refused('get_search_queries', ['start_date' => '2026-11-01']));
        $this->assertStringContainsString('real date', $this->refused('get_search_queries', ['start_date' => '2026-02-30', 'end_date' => '2026-03-01']));
        $this->assertStringContainsString('days must be', $this->refused('get_search_queries', ['days' => 0]));
        config(['services.google.gsc_site_url' => 'example.com']);
        $this->assertStringContainsString('as Search Console shows it', $this->refused('get_search_queries'));
        config(['services.google.gsc_site_url' => null]);
        $this->assertStringContainsString('GSC_SITE_URL is not set', $this->refused('get_search_performance'));
    }

    private function inspection(string $verdict, string $coverage): Response
    {
        return $this->answer(['inspectionResult' => [
            'inspectionResultLink' => 'https://search.google.com/search-console/inspect?resource_id=x',
            'indexStatusResult' => ['verdict' => $verdict, 'coverageState' => $coverage, 'robotsTxtState' => 'ALLOWED', 'indexingState' => 'INDEXING_ALLOWED', 'pageFetchState' => 'SUCCESSFUL', 'lastCrawlTime' => '2026-12-01T10:00:00Z', 'googleCanonical' => 'https://example.com/about/', 'userCanonical' => 'https://example.com/about/'],
            'mobileUsabilityResult' => ['verdict' => 'PASS'],
        ]]);
    }

    public function test_check_url_index(): void
    {
        config(['app.site_url' => 'https://example.com']);
        $this->google($this->inspection('PASS', 'Submitted and indexed'));
        $out = $this->tool('check_url_index', ['url' => '/about/']);

        $this->assertSame('https://example.com/about/', $out['url']);
        $this->assertSame('Submitted and indexed', $out['indexStatusResult']['coverageState']);
        $this->assertSame('PASS', $out['mobileUsabilityResult']['verdict']);
        $this->assertStringContainsString('/v1/urlInspection/index:inspect', (string) $this->sent[0]['request']->getUri());
        $this->assertSame(['inspectionUrl' => 'https://example.com/about/', 'languageCode' => 'en-US', 'siteUrl' => 'https://example.com/'], array_intersect_key($this->body(0), array_flip(['inspectionUrl', 'languageCode', 'siteUrl'])));

        $this->assertStringContainsString('is not an address of the Search Console property', $this->refused('check_url_index', ['url' => 'https://other.com/page/']));
        config(['services.google.gsc_site_url' => 'sc-domain:example.com']);
        $this->google($this->inspection('PASS', 'Submitted and indexed'));
        $this->assertSame('https://www.example.com/x/', $this->tool('check_url_index', ['url' => 'https://www.example.com/x/'])['url']);
    }

    public function test_check_site_indexing_counts_and_pages(): void
    {
        config(['app.site_url' => 'https://example.com']);
        $this->google(
            $this->inspection('PASS', 'Submitted and indexed'),
            $this->inspection('NEUTRAL', 'Crawled - currently not indexed'),
            $this->answer(['error' => ['code' => 400, 'message' => 'Invalid URL.']], 400),
        );
        $out = $this->tool('check_site_indexing', ['urls' => ['/a/', '/b/', '/c/', '/d/'], 'limit' => 3]);

        $this->assertSame(['source' => 'urls', 'total' => 4, 'checked' => 3, 'next_offset' => 3], array_intersect_key($out, array_flip(['source', 'total', 'checked', 'next_offset'])));
        $this->assertSame(['PASS' => 1, 'NEUTRAL' => 1, 'ERROR' => 1], $out['by_verdict']);
        $this->assertSame('Crawled - currently not indexed', $out['rows'][1]['coverage_state']);
        $this->assertStringContainsString('HTTP 400', $out['rows'][2]['error']);

        // a quota refusal ends the batch and keeps what was checked
        $this->google($this->inspection('PASS', 'Submitted and indexed'), $this->answer(['error' => ['code' => 429, 'message' => 'Quota exceeded.']], 429));
        $out = $this->tool('check_site_indexing', ['urls' => ['/a/', '/b/', '/c/'], 'offset' => 0]);
        $this->assertSame(1, $out['checked']);
        $this->assertSame(1, $out['next_offset']);
        $this->assertStringContainsString('2,000 a day', $out['stopped']);
    }

    public function test_sitemaps(): void
    {
        config(['app.site_url' => 'https://example.com']);
        $map = ['path' => 'https://example.com/sitemap.xml', 'lastSubmitted' => '2026-12-01T00:00:00Z', 'isPending' => false, 'errors' => '0', 'warnings' => '1', 'contents' => [['type' => 'web', 'submitted' => '106']]];
        $this->google($this->answer(['sitemap' => [$map]]), $this->answer($map), $this->answer([]));

        $this->assertSame('106', $this->tool('list_sitemaps')['sitemaps'][0]['contents'][0]['submitted']);
        $this->assertSame('1', $this->tool('get_sitemap')['warnings']);
        $this->assertStringContainsString('sites/https%3A%2F%2Fexample.com%2F/sitemaps/https%3A%2F%2Fexample.com%2Fsitemap.xml', (string) $this->sent[1]['request']->getUri());
        $out = $this->tool('submit_sitemap');
        $this->assertSame('https://example.com/sitemap.xml', $out['submitted']);
        $this->assertSame('PUT', $this->sent[2]['request']->getMethod());

        $this->google($this->answer([]));
        $this->assertStringContainsString('no sitemap', $this->tool('list_sitemaps')['note']);
        $this->google($this->answer(['error' => ['code' => 403, 'message' => 'User does not have sufficient permission.']], 403));
        $this->assertStringContainsString('needs Full permission', $this->refused('submit_sitemap'));
        $this->assertStringContainsString('is not an address', $this->refused('submit_sitemap', ['url' => 'https://evil.com/sitemap.xml']));
    }

    public function test_site_indexing_from_search_and_rich_results(): void
    {
        config(['app.site_url' => 'https://example.com']);
        $rich = ['verdict' => 'FAIL', 'detectedItems' => [
            ['richResultType' => 'Breadcrumbs', 'items' => [['name' => 'x', 'issues' => [['issueMessage' => 'Missing field "item"', 'severity' => 'ERROR']]]]],
            ['richResultType' => 'FAQ', 'items' => [['name' => 'y']]],
        ]];
        $this->google(
            // pages Google showed in search; the sitemap path is left out, the old copy is checked
            $this->answer(['rows' => [['keys' => ['https://example.com/public/contact/'], 'clicks' => 0, 'impressions' => 6, 'ctr' => 0, 'position' => 9]]]),
            $this->answer(['inspectionResult' => ['indexStatusResult' => ['verdict' => 'NEUTRAL', 'coverageState' => 'Page with redirect'], 'richResultsResult' => $rich]]),
        );
        $out = $this->tool('check_site_indexing', ['source' => 'search']);

        $this->assertSame('search', $out['source']);
        $this->assertSame(1, $out['total']);
        $this->assertSame('https://example.com/public/contact/', $out['rows'][0]['url']);
        $this->assertSame(['Page with redirect' => 1], $out['by_coverage_state']);
        $this->assertSame(['Breadcrumbs' => 1, 'FAQ' => 1], $out['by_rich_result_type']);
        $this->assertSame(['Breadcrumbs: Missing field "item" (ERROR)' => 1], $out['by_rich_result_issue']);
        $this->assertSame(['page'], $this->body(0)['dimensions']);
        $this->assertSame(1000, $this->body(0)['rowLimit']);

        $this->assertStringContainsString('source must be one of', $this->refused('check_site_indexing', ['source' => 'everything']));
    }

    private function vitals(Response ...$responses): void
    {
        $this->sent = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->sent));
        $this->app->bind(WebVitals::class, fn () => new WebVitals(new Client(['handler' => $stack])));
    }

    private function crux(float $lcp, float $inp, float $cls): Response
    {
        $metric = fn ($p75) => ['histogram' => [['density' => 0.8], ['density' => 0.15], ['density' => 0.05]], 'percentiles' => ['p75' => $p75]];

        return $this->answer(['record' => [
            'key' => ['origin' => 'https://example.com', 'formFactor' => 'PHONE'],
            'metrics' => ['largest_contentful_paint' => $metric($lcp), 'interaction_to_next_paint' => $metric($inp), 'cumulative_layout_shift' => $metric((string) $cls)],
            'collectionPeriod' => ['firstDate' => ['year' => 2026, 'month' => 11, 'day' => 6], 'lastDate' => ['year' => 2026, 'month' => 12, 'day' => 3]],
        ]]);
    }

    public function test_core_web_vitals(): void
    {
        config(['app.site_url' => 'https://example.com', 'services.google.crux_api_key' => 'test-key']);
        $this->vitals($this->crux(2100, 180, 0.05));
        $out = $this->tool('get_core_web_vitals');

        $this->assertSame('passed', $out['core_web_vitals']);
        $this->assertEquals(['p75' => 2100, 'unit' => 'ms', 'rating' => 'good', 'good_percent' => 80.0, 'needs_improvement_percent' => 15.0, 'poor_percent' => 5.0], $out['metrics']['largest_contentful_paint']);
        $this->assertSame(['start' => '2026-11-06', 'end' => '2026-12-03'], $out['period']);
        $this->assertSame(['origin' => 'https://example.com', 'formFactor' => 'PHONE'], array_intersect_key($this->body(0), array_flip(['origin', 'formFactor'])));
        $this->assertStringContainsString('key=test-key', (string) $this->sent[0]['request']->getUri());

        // a page without data of its own falls back to the site's figures
        $this->vitals($this->answer(['error' => ['code' => 404, 'message' => 'chrome ux report data not found']], 404), $this->crux(4600, 250, 0.3));
        $out = $this->tool('get_core_web_vitals', ['url' => '/about/', 'device' => 'desktop']);
        $this->assertSame('failed', $out['core_web_vitals']);
        $this->assertSame('poor', $out['metrics']['largest_contentful_paint']['rating']);
        $this->assertSame('needs improvement', $out['metrics']['interaction_to_next_paint']['rating']);
        $this->assertStringContainsString('too few visits', $out['note']);
        $this->assertSame('https://example.com/about/', $this->body(0)['url']);
        $this->assertSame('DESKTOP', $this->body(1)['formFactor']);

        $this->vitals($this->answer(['error' => ['code' => 403, 'message' => 'Chrome UX Report API has not been used in project 1 before or it is disabled.']], 403));
        $message = $this->refused('get_core_web_vitals');
        $this->assertStringContainsString('enable the "Chrome UX Report API"', $message);
        $this->assertStringNotContainsString('test-key', $message);
        $this->assertStringContainsString('not an address', $this->refused('get_core_web_vitals', ['url' => 'https://other.com/']));
        $this->assertStringContainsString('device must be', $this->refused('get_core_web_vitals', ['device' => 'tablet']));
        config(['services.google.crux_api_key' => null]);
        $this->assertStringContainsString('CRUX_API_KEY is not set', $this->refused('get_core_web_vitals'));
    }

    public function test_lab_test_stands_in_when_chrome_has_no_data(): void
    {
        config(['app.site_url' => 'https://example.com', 'services.google.crux_api_key' => 'test-key']);
        $psi = ['id' => 'https://example.com/', 'lighthouseResult' => [
            'finalUrl' => 'https://example.com/',
            'categories' => ['performance' => ['score' => 0.62]],
            'audits' => [
                'largest-contentful-paint' => ['id' => 'largest-contentful-paint', 'score' => 0.3, 'numericValue' => 4210.4],
                'cumulative-layout-shift' => ['id' => 'cumulative-layout-shift', 'score' => 1, 'numericValue' => 0.02],
                'total-blocking-time' => ['id' => 'total-blocking-time', 'score' => 0.7, 'numericValue' => 350],
                'total-byte-weight' => ['id' => 'total-byte-weight', 'score' => 0.5, 'numericValue' => 3145728, 'details' => ['items' => [['url' => 'https://example.com/hero.png', 'totalBytes' => 1048576]]]],
                'largest-contentful-paint-element' => ['id' => 'largest-contentful-paint-element', 'details' => ['type' => 'list', 'items' => [['type' => 'table', 'items' => [['node' => ['snippet' => '<img src="/hero.png">']]]]]]],
                'modern-image-formats' => ['id' => 'modern-image-formats', 'title' => 'Serve images in modern formats', 'score' => 0.2, 'details' => ['type' => 'opportunity', 'overallSavingsMs' => 1200, 'overallSavingsBytes' => 819200]],
                'unused-css-rules' => ['id' => 'unused-css-rules', 'title' => 'Reduce unused CSS', 'score' => 0.5, 'details' => ['type' => 'opportunity', 'overallSavingsMs' => 300, 'overallSavingsBytes' => 40960]],
                'uses-text-compression' => ['id' => 'uses-text-compression', 'title' => 'Enable text compression', 'score' => 1, 'details' => ['type' => 'opportunity', 'overallSavingsMs' => 0]],
            ],
        ]];
        $this->vitals($this->answer(['error' => ['code' => 404, 'message' => 'chrome ux report data not found']], 404), $this->answer($psi));
        $out = $this->tool('get_core_web_vitals');

        $this->assertSame('not enough data', $out['core_web_vitals']);
        $this->assertSame(62, $out['lab']['performance_score']);
        $this->assertSame(['value' => 4210, 'unit' => 'ms', 'rating' => 'poor'], $out['lab']['metrics']['largest_contentful_paint']);
        $this->assertSame('needs improvement', $out['lab']['metrics']['total_blocking_time']['rating']);
        $this->assertSame('<img src="/hero.png">', $out['lab']['largest_contentful_paint_element']);
        $this->assertSame([['issue' => 'Serve images in modern formats', 'saves_ms' => 1200, 'saves_kb' => 800], ['issue' => 'Reduce unused CSS', 'saves_ms' => 300, 'saves_kb' => 40]], $out['lab']['savings']);
        $this->assertSame([['url' => 'https://example.com/hero.png', 'kb' => 1024]], $out['lab']['heaviest_files']);
        $this->assertSame(3072, $out['lab']['total_kb']);
        $query = [];
        parse_str($this->sent[1]['request']->getUri()->getQuery(), $query);
        $this->assertSame(['url' => 'https://example.com/', 'strategy' => 'mobile', 'category' => 'performance', 'key' => 'test-key'], $query);

        // Lighthouse 13 gives the LCP element and its breakdown in lcp-breakdown-insight
        unset($psi['lighthouseResult']['audits']['largest-contentful-paint-element']);
        $psi['lighthouseResult']['audits']['lcp-breakdown-insight'] = ['id' => 'lcp-breakdown-insight', 'details' => ['type' => 'list', 'items' => [
            ['type' => 'table', 'items' => [['label' => 'Time to first byte', 'duration' => 3.197], ['label' => 'Element render delay', 'duration' => 1120.71]]],
            ['type' => 'node', 'snippet' => '<p class="hero-lede">'],
        ]]];
        $this->vitals($this->answer(['error' => ['code' => 404, 'message' => 'not found']], 404), $this->answer($psi));
        $lab = $this->tool('get_core_web_vitals')['lab'];
        $this->assertSame('<p class="hero-lede">', $lab['largest_contentful_paint_element']);
        $this->assertSame(['Time to first byte' => 3, 'Element render delay' => 1121], $lab['largest_contentful_paint_breakdown']);

        // a refused lab test is reported beside the rest, not instead of it
        $this->vitals($this->answer(['error' => ['code' => 404, 'message' => 'not found']], 404), $this->answer(['error' => ['code' => 403, 'message' => 'Permission denied on the service.']], 403));
        $out = $this->tool('get_core_web_vitals');
        $this->assertSame('not enough data', $out['core_web_vitals']);
        $this->assertStringContainsString('allowed to use the PageSpeed Insights API', $out['lab_error']);
    }
}
