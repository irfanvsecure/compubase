<?php

namespace App\Google;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\RequestException;

/**
 * Core Web Vitals from real Chrome visits (the Chrome UX Report), the same data Search Console's
 * Core Web Vitals report is built from: the 75th percentile of the last 28 days, rated as Google rates it. Where Chrome has too few visits for that, a
 * PageSpeed Insights lab test (Lighthouse) of the page stands in: one simulated load, with what slows it down.
 */
class WebVitals
{
    private const ENDPOINT = 'https://chromeuxreport.googleapis.com/v1/records:queryRecord';

    private const PAGESPEED = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    /** Lighthouse audit => [name in the answer, good up to, poor above, unit]; Lighthouse's own thresholds */
    private const LAB = [
        'largest-contentful-paint' => ['largest_contentful_paint', 2500, 4000, 'ms'],
        'cumulative-layout-shift' => ['cumulative_layout_shift', 0.1, 0.25, ''],
        'total-blocking-time' => ['total_blocking_time', 200, 600, 'ms'],
        'first-contentful-paint' => ['first_contentful_paint', 1800, 3000, 'ms'],
        'speed-index' => ['speed_index', 3400, 5800, 'ms'],
        'server-response-time' => ['server_response_time', 800, 1800, 'ms'],
    ];

    /** metric => [good up to, poor above, unit]; Google's own thresholds */
    public const METRICS = [
        'largest_contentful_paint' => [2500, 4000, 'ms'],
        'interaction_to_next_paint' => [200, 500, 'ms'],
        'cumulative_layout_shift' => [0.1, 0.25, ''],
        'first_contentful_paint' => [1800, 3000, 'ms'],
        'experimental_time_to_first_byte' => [800, 1800, 'ms'],
    ];

    /** The three that decide whether a page passes Core Web Vitals. */
    private const CORE = ['largest_contentful_paint', 'interaction_to_next_paint', 'cumulative_layout_shift'];

    public function __construct(private ?ClientInterface $http = null) {}

    /**
     * The whole site (origin) or one page, for phones, desktops or both. A page with too few Chrome visits has no
     * data of its own; the answer then says so and gives the site's figures, as Search Console groups such pages.
     */
    public function report(?string $url = null, string $device = 'PHONE', bool $lab = false): array
    {
        $device = strtoupper($device ?: 'PHONE');
        if (! in_array($device, ['PHONE', 'DESKTOP', 'ALL'], true)) {
            throw new GoogleError('device must be PHONE, DESKTOP or ALL.');
        }
        $site = rtrim((string) config('app.site_url'), '/');
        $target = $url ? (str_starts_with($url, '/') ? $site . $url : $url) : $site;
        if (parse_url($target, PHP_URL_HOST) !== parse_url($site, PHP_URL_HOST)) {
            throw new GoogleError("$target is not an address of $site.");
        }

        $answer = $this->query($url ? ['url' => $target] : ['origin' => $site], $device);
        $note = null;
        if ($answer === null && $url) {
            $note = "Chrome has too few visits to $target for figures of its own, so these are the whole site's. Search Console groups such pages with similar ones the same way.";
            $answer = $this->query(['origin' => $site], $device);
        }
        if ($answer === null) {
            return ['target' => $target, 'device' => $device, 'core_web_vitals' => 'not enough data',
                'note' => 'Chrome has too few visits to this site for real-visitor Core Web Vitals yet (Search Console says "Not enough usage data" for the same reason). The lab test below is one simulated load of the page instead.',
            ] + $this->labOrError($url ? $target : $site . '/', $device);
        }

        $metrics = [];
        foreach ($answer['record']['metrics'] ?? [] as $name => $data) {
            if (! isset(self::METRICS[$name])) {
                continue;
            }
            [$good, $poor, $unit] = self::METRICS[$name];
            $p75 = (float) ($data['percentiles']['p75'] ?? 0);
            $share = array_map(fn ($bin) => round((float) ($bin['density'] ?? 0) * 100, 1), $data['histogram'] ?? []);
            $metrics[$name] = [
                'p75' => $unit === 'ms' ? (int) round($p75) : round($p75, 3),
                'unit' => $unit ?: 'score',
                'rating' => $p75 <= $good ? 'good' : ($p75 <= $poor ? 'needs improvement' : 'poor'),
                'good_percent' => $share[0] ?? null,
                'needs_improvement_percent' => $share[1] ?? null,
                'poor_percent' => $share[2] ?? null,
            ];
        }
        $core = array_intersect_key($metrics, array_flip(self::CORE));
        $period = $answer['record']['collectionPeriod'] ?? [];
        $date = fn ($d) => isset($d['year']) ? sprintf('%04d-%02d-%02d', $d['year'], $d['month'], $d['day']) : null;

        return array_filter([
            'target' => $answer['record']['key']['url'] ?? $answer['record']['key']['origin'] ?? $target,
            'device' => $device,
            'period' => ['start' => $date($period['firstDate'] ?? []), 'end' => $date($period['lastDate'] ?? [])],
            // a page passes when each of the three is good; a missing INP (no interactions) does not fail it
            'core_web_vitals' => ! isset($core['largest_contentful_paint'], $core['cumulative_layout_shift']) ? 'not enough data'
                : (collect($core)->every(fn ($m) => $m['rating'] === 'good') ? 'passed' : 'failed'),
            'metrics' => $metrics,
            'note' => $note,
        ], fn ($v) => $v !== null) + ($lab ? $this->labOrError($url ? $target : $site . '/', $device) : []);
    }

    /**
     * The HTML of the element that is the Largest Contentful Paint. Lighthouse 13 gives it in lcp-breakdown-insight
     * as a node item; older versions in largest-contentful-paint-element, as a node inside a table row.
     */
    private static function lcpElement(array $audits): ?string
    {
        $find = function (array $items) use (&$find): ?string {
            foreach ($items as $item) {
                $snippet = ($item['type'] ?? null) === 'node' ? ($item['snippet'] ?? null) : ($item['node']['snippet'] ?? null);
                if (is_string($snippet) && $snippet !== '') {
                    return $snippet;
                }
                if (is_array($item['items'] ?? null) && ($found = $find($item['items'])) !== null) {
                    return $found;
                }
            }

            return null;
        };
        foreach (['lcp-breakdown-insight', 'largest-contentful-paint-element'] as $audit) {
            if ($found = $find($audits[$audit]['details']['items'] ?? [])) {
                return $found;
            }
        }

        return null;
    }

    /** Where the LCP time goes, such as "Time to first byte" and "Element render delay", in ms. */
    private static function lcpBreakdown(array $audits): array
    {
        $out = [];
        foreach ($audits['lcp-breakdown-insight']['details']['items'] ?? [] as $part) {
            foreach (($part['type'] ?? null) === 'table' ? $part['items'] ?? [] : [] as $row) {
                if (isset($row['label'], $row['duration'])) {
                    $out[(string) $row['label']] = (int) round((float) $row['duration']);
                }
            }
        }

        return $out;
    }

    /** ['lab' => ...], or ['lab_error' => ...] so a failed lab test does not hide the rest of the answer. */
    private function labOrError(string $url, string $device): array
    {
        try {
            return ['lab' => $this->lab($url, $device)];
        } catch (GoogleError $e) {
            return ['lab_error' => $e->getMessage()];
        }
    }

    /**
     * A PageSpeed Insights lab test: the Lighthouse performance score and metrics, rated, the biggest savings it
     * suggests, and the heaviest files the page loads.
     */
    public function lab(string $url, string $device = 'PHONE'): array
    {
        $data = $this->get(self::PAGESPEED, ['url' => $url, 'strategy' => $device === 'DESKTOP' ? 'desktop' : 'mobile', 'category' => 'performance'], 'PageSpeed Insights API', 90);
        $audits = $data['lighthouseResult']['audits'] ?? [];

        $metrics = [];
        foreach (self::LAB as $audit => [$name, $good, $poor, $unit]) {
            if (! isset($audits[$audit]['numericValue'])) {
                continue;
            }
            $value = (float) $audits[$audit]['numericValue'];
            $metrics[$name] = [
                'value' => $unit === 'ms' ? (int) round($value) : round($value, 3),
                'unit' => $unit ?: 'score',
                'rating' => $value <= $good ? 'good' : ($value <= $poor ? 'needs improvement' : 'poor'),
            ];
        }

        // what Lighthouse says would save the most time, biggest first
        $savings = [];
        foreach ($audits as $audit) {
            $ms = (float) ($audit['details']['overallSavingsMs'] ?? 0);
            $bytes = (float) ($audit['details']['overallSavingsBytes'] ?? 0);
            if (($audit['score'] ?? 1) < 0.9 && ($ms >= 100 || $bytes >= 20480)) {
                $savings[] = array_filter(['issue' => $audit['title'] ?? $audit['id'] ?? '', 'saves_ms' => $ms ? (int) round($ms) : null, 'saves_kb' => $bytes ? (int) round($bytes / 1024) : null]);
            }
        }
        usort($savings, fn ($a, $b) => [$b['saves_ms'] ?? 0, $b['saves_kb'] ?? 0] <=> [$a['saves_ms'] ?? 0, $a['saves_kb'] ?? 0]);

        $heaviest = array_map(fn ($item) => ['url' => (string) ($item['url'] ?? ''), 'kb' => (int) round(((float) ($item['totalBytes'] ?? 0)) / 1024)],
            array_slice($audits['total-byte-weight']['details']['items'] ?? [], 0, 10));
        $score = $data['lighthouseResult']['categories']['performance']['score'] ?? null;

        return array_filter([
            'url' => $data['lighthouseResult']['finalUrl'] ?? $data['id'] ?? $url,
            'device' => $device === 'DESKTOP' ? 'DESKTOP' : 'PHONE',
            'performance_score' => $score === null ? null : (int) round($score * 100),
            'metrics' => $metrics,
            'total_kb' => isset($audits['total-byte-weight']['numericValue']) ? (int) round($audits['total-byte-weight']['numericValue'] / 1024) : null,
            'largest_contentful_paint_element' => self::lcpElement($audits),
            'largest_contentful_paint_breakdown' => self::lcpBreakdown($audits) ?: null,
            'savings' => array_slice($savings, 0, 8) ?: null,
            'heaviest_files' => $heaviest ?: null,
            'note' => 'A lab test is one simulated load on Google\'s servers (a mid-range phone on a slow 4G connection for PHONE), not what real visitors got. INP needs real visits; Total Blocking Time is its lab stand-in.',
        ], fn ($v) => $v !== null);
    }

    /** One CrUX record, or null when Chrome has too little data for it. */
    private function query(array $key, string $device): ?array
    {
        $apiKey = $this->key();
        $body = $key + ['metrics' => array_keys(self::METRICS)];
        if ($device !== 'ALL') {
            $body['formFactor'] = $device;
        }

        return $this->send('POST', self::ENDPOINT, ['query' => ['key' => $apiKey], 'json' => $body], 'Chrome UX Report API', 20, $apiKey, allowMissing: true);
    }

    private function get(string $endpoint, array $query, string $api, int $timeout): array
    {
        $apiKey = $this->key();

        return $this->send('GET', $endpoint, ['query' => $query + ['key' => $apiKey]], $api, $timeout, $apiKey) ?? [];
    }

    private function key(): string
    {
        $apiKey = trim((string) config('services.google.crux_api_key'));
        if ($apiKey === '') {
            throw new GoogleError('CRUX_API_KEY is not set in .env. In Google Cloud project astral-trees-424608-a0, enable the "Chrome UX Report API" and the "PageSpeed Insights API", create an API key restricted to them, add CRUX_API_KEY=... to .env and run php artisan config:cache.');
        }

        return $apiKey;
    }

    /** One request to a Google API with an API key; null for a 404 when $allowMissing (CrUX: no data). */
    private function send(string $method, string $endpoint, array $options, string $api, int $timeout, string $apiKey, bool $allowMissing = false): ?array
    {
        try {
            $response = ($this->http ?? new Client(['timeout' => $timeout]))->request($method, $endpoint, $options);
        } catch (RequestException $e) {
            $status = $e->getResponse()?->getStatusCode();
            if ($status === 404 && $allowMissing) {
                return null;
            }
            $error = json_decode((string) $e->getResponse()?->getBody(), true)['error']['message'] ?? $e->getMessage();
            $message = Credentials::clean(str_replace($apiKey, '[key]', (string) $error));
            $hint = match (true) {
                str_contains($message, 'has not been used') || str_contains($message, 'is disabled') => " | Fix: enable the \"$api\" in Google Cloud project astral-trees-424608-a0.",
                ($status === 400 && str_contains($message, 'API key')) || $status === 403 => " | Fix: check CRUX_API_KEY, and that the key is allowed to use the $api.",
                $status === 429 => ' | Too many requests to Google; wait a minute.',
                default => '',
            };
            throw new GoogleError("$api: HTTP $status: $message$hint", 0, $e);
        } catch (\Throwable $e) {
            throw new GoogleError("$api request failed: " . Credentials::clean(str_replace($apiKey, '[key]', $e->getMessage())), 0, $e);
        }

        return json_decode((string) $response->getBody(), true);
    }
}
