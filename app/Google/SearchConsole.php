<?php

namespace App\Google;

use Carbon\CarbonImmutable;
use Google\Client;
use Google\Service\Exception as ApiError;
use Google\Service\SearchConsole as Api;
use Google\Service\SearchConsole\InspectUrlIndexRequest;
use Google\Service\SearchConsole\SearchAnalyticsQueryRequest;
use GuzzleHttp\ClientInterface;

/**
 * This site's Search Console property: search performance, URL Inspection and sitemaps.
 * Everything reads, except submitting a sitemap, which needs the account's Full permission.
 */
class SearchConsole
{
    public const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    /** Only for submitting a sitemap. */
    public const WRITE_SCOPE = 'https://www.googleapis.com/auth/webmasters';

    /** URL Inspection: Google allows 2,000 a day and 600 a minute per property; one call checks this many at most. */
    public const INSPECT_BATCH = 50;

    public const DIMENSIONS = ['query', 'page', 'country', 'device', 'date'];

    /** Search Console is usually two to three days behind. */
    private const LAG_DAYS = 3;

    public function __construct(private Credentials $credentials, private ?ClientInterface $http = null) {}

    public function siteUrl(): string
    {
        $url = trim((string) config('services.google.gsc_site_url'));
        if ($url === '') {
            throw new GoogleError('GSC_SITE_URL is not set in .env (run php artisan config:cache after setting it).');
        }
        if (! preg_match('#^(https?://.+/|sc-domain:[a-z0-9.\-]+)$#i', $url)) {
            throw new GoogleError("GSC_SITE_URL must be written as Search Console shows it: https://example.com/ (with the final slash) or sc-domain:example.com. It is \"$url\".");
        }

        return $url;
    }

    /**
     * The top rows for one dimension, with the totals of the whole period. Totals come from a
     * request of their own: Google leaves rare queries out of the rows.
     */
    public function performance(array $args, string $dimension = 'query'): array
    {
        if (! in_array($dimension, self::DIMENSIONS, true)) {
            throw new GoogleError('dimension must be one of: ' . implode(', ', self::DIMENSIONS) . '.');
        }
        $dates = DateRange::resolve($args, 28, function (int $days) {
            $end = CarbonImmutable::now('America/Los_Angeles')->subDays(self::LAG_DAYS);

            return [$end->subDays($days - 1)->toDateString(), $end->toDateString()];
        });
        $limit = max(1, min((int) ($args['limit'] ?? 25), 1000));
        $site = $this->siteUrl();

        $totals = $this->query($site, $dates, [], 1);
        // dates come back oldest first; everything else comes back by clicks
        $rows = $this->query($site, $dates, [$dimension], $dimension === 'date' ? 500 : $limit);

        return [
            'site_url' => $site,
            'date_range' => $dates,
            'dimension' => $dimension,
            'totals' => $totals ? array_diff_key($totals[0], ['key' => null]) : null,
            'row_count' => count($rows),
            'rows' => array_map(fn ($row) => [$dimension => $row['key']] + array_diff_key($row, ['key' => null]), $rows),
        ] + ($rows || $totals ? [] : ['note' => 'Search Console answered but has no data for these dates.']);
    }

    /** @return list<array{key: ?string, clicks: int, impressions: int, ctr: float, position: float}> */
    private function query(string $site, array $dates, array $dimensions, int $limit): array
    {
        Credentials::requirePackages(Api::class);
        $body = new SearchAnalyticsQueryRequest;
        $body->setStartDate($dates['start']);
        $body->setEndDate($dates['end']);
        $body->setDimensions($dimensions);
        $body->setRowLimit($limit);

        $response = $this->call(fn (Api $api) => $api->searchanalytics->query($site, $body), $site);

        $rows = [];
        foreach ($response->getRows() ?? [] as $row) {
            $rows[] = [
                'key' => $row->getKeys()[0] ?? null,
                'clicks' => (int) $row->getClicks(),
                'impressions' => (int) $row->getImpressions(),
                'ctr' => round((float) $row->getCtr(), 4),
                'position' => round((float) $row->getPosition(), 1),
            ];
        }

        return $rows;
    }

    /**
     * URL Inspection for one address, as Search Console's own inspection tool shows it: whether Google has indexed
     * it and why not, last crawl, robots.txt, the canonical Google chose, and mobile, AMP and rich results.
     * A path such as /about/ is read as an address of this site.
     */
    public function inspect(string $url): array
    {
        $site = $this->siteUrl();
        $url = $this->address($url, $site);
        Credentials::requirePackages(Api::class);
        $body = new InspectUrlIndexRequest;
        $body->setInspectionUrl($url);
        $body->setSiteUrl($site);
        $body->setLanguageCode('en-US');

        $result = $this->call(fn (Api $api) => $api->urlInspection_index->inspect($body), $site)->getInspectionResult();

        return ['url' => $url] + self::plain($result);
    }

    /** Where check_site_indexing takes its addresses from. */
    public const SOURCES = ['sitemap', 'search', 'all'];

    /**
     * URL Inspection for many addresses, a batch at a time: one line per address and the counts by verdict, by
     * Google's reason and by rich result issue, to rebuild the Page indexing and Enhancements reports.
     * Addresses come from $urls when given, otherwise from $source: the sitemap, the addresses Google showed in
     * search over the last 90 days that the sitemap does not list (old, redirected or duplicate copies), or both.
     *
     * @param  list<string>|null  $urls
     */
    public function inspectMany(?array $urls, int $offset = 0, int $limit = 25, string $source = 'sitemap'): array
    {
        $site = $this->siteUrl();
        if (! in_array($source, self::SOURCES, true)) {
            throw new GoogleError('source must be one of: ' . implode(', ', self::SOURCES) . '.');
        }
        $all = $urls ? array_values(array_unique(array_map(fn ($u) => $this->address((string) $u, $site), $urls))) : $this->addresses($source, $site);
        $offset = max(0, $offset);
        $batch = array_slice($all, $offset, max(1, min($limit, self::INSPECT_BATCH)));

        $rows = [];
        $stopped = null;
        foreach ($batch as $url) {
            try {
                $r = $this->inspect($url);
            } catch (GoogleError $e) {
                // quota, permission and sign-in errors stop the batch; anything else is that address's own answer
                if (preg_match('/HTTP (401|403|429)\b|not set|No key file|cannot read|not installed/', $e->getMessage())) {
                    $stopped = $e->getMessage();
                    break;
                }
                $rows[] = ['url' => $url, 'error' => $e->getMessage()];
                continue;
            }
            $index = $r['indexStatusResult'] ?? [];
            [$types, $issues] = self::richResults($r['richResultsResult'] ?? []);
            $rows[] = array_filter([
                'url' => $url,
                'verdict' => $index['verdict'] ?? null,
                'coverage_state' => $index['coverageState'] ?? null,
                'indexing_state' => $index['indexingState'] ?? null,
                'page_fetch_state' => $index['pageFetchState'] ?? null,
                'robots_txt_state' => $index['robotsTxtState'] ?? null,
                'last_crawl_time' => $index['lastCrawlTime'] ?? null,
                'crawled_as' => $index['crawledAs'] ?? null,
                'google_canonical' => $index['googleCanonical'] ?? null,
                'user_canonical' => $index['userCanonical'] ?? null,
                'rich_results_verdict' => $r['richResultsResult']['verdict'] ?? null,
                'rich_result_types' => $types ?: null,
                'rich_result_issues' => $issues ?: null,
            ], fn ($v) => $v !== null);
        }

        $count = fn (string $key) => array_count_values(array_map(fn ($row) => $row[$key] ?? (isset($row['error']) ? 'ERROR' : 'UNKNOWN'), $rows));
        $tally = fn (string $key) => array_count_values(array_merge([], ...array_map(fn ($row) => $row[$key] ?? [], $rows)));
        $next = $offset + count($rows);

        return array_filter([
            'site_url' => $site,
            'source' => $urls ? 'urls' : $source,
            'total' => count($all),
            'offset' => $offset,
            'checked' => count($rows),
            'next_offset' => $next < count($all) ? $next : null,
            'by_verdict' => $count('verdict'),
            'by_coverage_state' => $count('coverage_state'),
            // pages per rich result type and per issue, as in Search Console's Enhancements reports
            'by_rich_result_type' => $tally('rich_result_types') ?: null,
            'by_rich_result_issue' => $tally('rich_result_issues') ?: null,
            'rows' => $rows,
            'stopped' => $stopped,
        ], fn ($v) => $v !== null);
    }

    /** @return list<string> full addresses, in an order that stays the same between batches */
    private function addresses(string $source, string $site): array
    {
        $base = rtrim((string) config('app.site_url'), '/');
        $sitemap = array_map(fn ($page) => $base . $page['path'], \App\Http\Controllers\SeoController::sitemapPages());
        if ($source === 'sitemap') {
            return $sitemap;
        }

        $end = CarbonImmutable::now('America/Los_Angeles')->subDays(self::LAG_DAYS);
        $seen = array_column($this->query($site, ['start' => $end->subDays(89)->toDateString(), 'end' => $end->toDateString()], ['page'], 1000), 'key');
        $extra = array_values(array_diff(array_unique(array_filter($seen)), $sitemap));
        sort($extra);

        return $source === 'search' ? $extra : array_merge($sitemap, $extra);
    }

    /**
     * The rich result types found on a page, and each issue as "Type: message (severity)".
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    private static function richResults(array $result): array
    {
        $types = [];
        $issues = [];
        foreach ($result['detectedItems'] ?? [] as $detected) {
            $type = (string) ($detected['richResultType'] ?? 'Unknown');
            $types[] = $type;
            foreach ($detected['items'] ?? [] as $item) {
                foreach ($item['issues'] ?? [] as $issue) {
                    $issues[] = $type . ': ' . ($issue['issueMessage'] ?? 'issue') . ' (' . ($issue['severity'] ?? 'UNKNOWN') . ')';
                }
            }
        }

        return [array_values(array_unique($types)), array_values(array_unique($issues))];
    }
    /** Every sitemap Search Console knows for this property, with its status, errors and counts. */
    public function sitemaps(): array
    {
        $site = $this->siteUrl();
        Credentials::requirePackages(Api::class);
        $list = $this->call(fn (Api $api) => $api->sitemaps->listSitemaps($site), $site)->getSitemap() ?? [];

        return ['site_url' => $site, 'sitemaps' => array_map(self::plain(...), $list)]
            + ($list ? [] : ['note' => 'Search Console has no sitemap for this property. Submit ' . self::defaultSitemap() . ' with submit_sitemap.']);
    }

    /** One sitemap's status; by default this site's own /sitemap.xml. */
    public function sitemap(?string $feed = null): array
    {
        $site = $this->siteUrl();
        $feed = $this->address($feed ?: self::defaultSitemap(), $site);
        Credentials::requirePackages(Api::class);

        return ['site_url' => $site] + self::plain($this->call(fn (Api $api) => $api->sitemaps->get($site, $feed), $site));
    }

    /** Asks Google to read a sitemap of this site again (or for the first time); by default /sitemap.xml. */
    public function submitSitemap(?string $feed = null): array
    {
        $site = $this->siteUrl();
        $feed = $this->address($feed ?: self::defaultSitemap(), $site);
        Credentials::requirePackages(Api::class);
        $this->call(fn (Api $api) => $api->sitemaps->submit($site, $feed), $site, self::WRITE_SCOPE);

        return ['site_url' => $site, 'submitted' => $feed, 'note' => 'Google has the sitemap. It reads it within hours to days; get_sitemap shows when it was last downloaded.'];
    }

    private static function defaultSitemap(): string
    {
        return rtrim((string) config('app.site_url'), '/') . '/sitemap.xml';
    }

    /** A full address of this property: a path is read as one of this site's, any other site is refused. */
    private function address(string $url, string $site): string
    {
        $url = trim($url);
        if ($url === '') {
            throw new GoogleError('Give a page address, such as /about or https://compubasetraining.ae/about.');
        }
        if (str_starts_with($url, '/')) {
            $url = rtrim((string) config('app.site_url'), '/') . $url;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $inside = str_starts_with(strtolower($site), 'sc-domain:')
            ? ($host === ($domain = strtolower(substr($site, 10))) || str_ends_with($host, '.' . $domain))
            : str_starts_with(strtolower($url), strtolower($site));
        if (! preg_match('#^https?://#i', $url) || ! $inside) {
            throw new GoogleError("$url is not an address of the Search Console property $site.");
        }

        return $url;
    }

    /** A Google answer as plain arrays, without empty fields. */
    private static function plain(?object $model): array
    {
        return $model ? (array) json_decode((string) json_encode($model->toSimpleObject()), true) : [];
    }

    /** One Search Console request, with Google's refusals turned into messages that say what to fix. */
    private function call(callable $request, string $site, string $scope = self::SCOPE): mixed
    {
        try {
            return $request(new Api($this->client($scope)));
        } catch (GoogleError $e) {
            throw $e;
        } catch (ApiError $e) {
            $message = Credentials::clean((string) ($e->getErrors()[0]['message'] ?? $e->getMessage()));
            throw new GoogleError("Search Console API: HTTP {$e->getCode()}: $message" . $this->hint((int) $e->getCode(), $message, $site, $scope), 0, $e);
        } catch (\Throwable $e) {
            throw new GoogleError('Search Console request failed: ' . Credentials::clean($e->getMessage()), 0, $e);
        }
    }

    private function client(string $scope = self::SCOPE): Client
    {
        $client = new Client(['credentials' => $this->credentials->fetcher($scope)]);
        if ($this->http) {
            $client->setHttpClient($this->http);
        }

        return $client;
    }

    private function hint(int $code, string $message, string $site, string $scope = self::SCOPE): string
    {
        $account = config('services.google.service_account');

        return match (true) {
            str_contains($message, 'has not been used') || str_contains($message, 'is disabled') => ' | Fix: enable the "Google Search Console API" in Google Cloud project astral-trees-424608-a0.',
            $code === 429 || str_contains($message, 'Quota exceeded') => ' | Google\'s limit for URL Inspection is 2,000 a day and 600 a minute per property. Wait and continue from the same offset.',
            $code === 403 && $scope === self::WRITE_SCOPE => " | Fix: submitting a sitemap needs Full permission. In Search Console property $site > Settings > Users and permissions, give $account Full.",
            $code === 403 => " | Fix: in Search Console property $site > Settings > Users and permissions, add $account with Restricted access, and check GSC_SITE_URL matches that property exactly.",
            $code === 404 => ' | Fix: check GSC_SITE_URL.',
            default => '',
        };
    }
}
