<?php

namespace App\Google;

use Google\Analytics\Data\V1beta\Client\BetaAnalyticsDataClient;
use Google\Analytics\Data\V1beta\DateRange as ReportDates;
use Google\Analytics\Data\V1beta\Dimension;
use Google\Analytics\Data\V1beta\Metric;
use Google\Analytics\Data\V1beta\OrderBy;
use Google\Analytics\Data\V1beta\OrderBy\DimensionOrderBy;
use Google\Analytics\Data\V1beta\OrderBy\MetricOrderBy;
use Google\Analytics\Data\V1beta\RunReportRequest;
use Google\ApiCore\ApiException;
use Google\Auth\HttpHandler\HttpHandlerFactory;
use GuzzleHttp\ClientInterface;

/** Read-only reports from this site's GA4 property, through the Google Analytics Data API (v1beta, over REST). */
class Analytics
{
    public const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';

    private const SUMMARY = ['activeUsers', 'newUsers', 'sessions', 'screenPageViews', 'eventCount', 'engagementRate', 'averageSessionDuration'];

    public function __construct(private Credentials $credentials, private ?ClientInterface $http = null) {}

    public function propertyId(): string
    {
        $id = preg_replace('#^properties/#', '', trim((string) config('services.google.ga4_property_id')));
        if ($id === '') {
            throw new GoogleError('GA4_PROPERTY_ID is not set in .env (run php artisan config:cache after setting it).');
        }
        if (! ctype_digit($id)) {
            throw new GoogleError("GA4_PROPERTY_ID must be the property's number (GA4 > Admin > Property settings), not \"$id\".");
        }

        return $id;
    }

    /** Totals for the period, and the same numbers day by day. */
    public function summary(array $args): array
    {
        $dates = $this->dates($args);
        $totals = $this->report(self::SUMMARY, [], $dates);
        $daily = $this->report(['activeUsers', 'sessions', 'screenPageViews', 'eventCount'], ['date'], $dates, 500, 'date', true);

        return [
            'property_id' => $totals['property_id'],
            'date_range' => $totals['date_range'],
            'time_zone' => $totals['time_zone'],
            'totals' => $totals['rows'][0] ?? null,
            'daily' => $daily['rows'],
        ] + ($totals['rows'] ? [] : ['note' => 'The property answered but has no data for these dates.']);
    }

    /** Where visitors come from. */
    public function trafficSources(array $args): array
    {
        return $this->report(['sessions', 'activeUsers', 'engagedSessions', 'engagementRate'], ['sessionDefaultChannelGroup', 'sessionSource', 'sessionMedium'], $this->dates($args), $this->limit($args), 'sessions');
    }

    public function topPages(array $args): array
    {
        return $this->report(['screenPageViews', 'activeUsers', 'userEngagementDuration'], ['pagePath', 'pageTitle'], $this->dates($args), $this->limit($args), 'screenPageViews');
    }

    public function events(array $args): array
    {
        return $this->report(['eventCount', 'activeUsers'], ['eventName'], $this->dates($args), $this->limit($args), 'eventCount');
    }

    /**
     * @param  array{start: string, end: string}  $dates  YYYY-MM-DD, or GA4's relative words such as 7daysAgo
     */
    public function report(array $metrics, array $dimensions, array $dates, int $limit = 25, ?string $orderBy = null, bool $ascending = false): array
    {
        $property = $this->propertyId();
        Credentials::requirePackages(RunReportRequest::class);
        $request = (new RunReportRequest)
            ->setProperty("properties/$property")
            ->setDateRanges([new ReportDates(['start_date' => $dates['start'], 'end_date' => $dates['end']])])
            ->setMetrics(array_map(fn ($name) => new Metric(['name' => $name]), $metrics))
            ->setDimensions(array_map(fn ($name) => new Dimension(['name' => $name]), $dimensions))
            ->setLimit($limit);
        if ($orderBy !== null) {
            $by = in_array($orderBy, $dimensions, true)
                ? ['dimension' => new DimensionOrderBy(['dimension_name' => $orderBy])]
                : ['metric' => new MetricOrderBy(['metric_name' => $orderBy])];
            $request->setOrderBys([new OrderBy($by + ['desc' => ! $ascending])]);
        }

        try {
            $response = $this->client()->runReport($request);
        } catch (GoogleError $e) {
            throw $e;
        } catch (ApiException $e) {
            $message = Credentials::clean((string) ($e->getBasicMessage() ?: $e->getMessage()));
            throw new GoogleError("GA4 Data API: {$e->getStatus()}: $message" . $this->hint((string) $e->getStatus(), $message, $property), 0, $e);
        } catch (\Throwable $e) {
            throw new GoogleError('GA4 request failed: ' . Credentials::clean($e->getMessage()), 0, $e);
        }

        $rows = [];
        foreach ($response->getRows() as $row) {
            $out = [];
            foreach ($row->getDimensionValues() as $i => $value) {
                $out[$dimensions[$i]] = $value->getValue();
            }
            foreach ($row->getMetricValues() as $i => $value) {
                $number = $value->getValue();
                $out[$metrics[$i]] = str_contains($number, '.') ? round((float) $number, 4) : (int) $number;
            }
            $rows[] = $out;
        }

        return [
            'property_id' => $property,
            'date_range' => $dates,
            'time_zone' => $response->getMetadata()?->getTimeZone() ?: null,
            'row_count' => $response->getRowCount(),
            'rows' => $rows,
        ];
    }

    private function dates(array $args): array
    {
        // relative words, so GA4 counts the days in the property's own time zone
        return DateRange::resolve($args, 28, fn (int $days) => ["{$days}daysAgo", 'yesterday']);
    }

    private function limit(array $args): int
    {
        return max(1, min((int) ($args['limit'] ?? 25), 250));
    }

    private function client(): BetaAnalyticsDataClient
    {
        $options = ['credentials' => $this->credentials->fetcher(self::SCOPE), 'transport' => 'rest'];
        if ($this->http) {
            $options['transportConfig'] = ['rest' => ['httpHandler' => [HttpHandlerFactory::build($this->http), 'async']]];
        }

        return new BetaAnalyticsDataClient($options);
    }

    private function hint(string $status, string $message, string $property): string
    {
        $account = config('services.google.service_account');

        return match (true) {
            str_contains($message, 'has not been used') || str_contains($message, 'is disabled') => ' | Fix: enable the "Google Analytics Data API" in Google Cloud project astral-trees-424608-a0.',
            $status === 'PERMISSION_DENIED' => " | Fix: in GA4 property $property > Admin > Property access management, add $account as Viewer.",
            $status === 'NOT_FOUND' || ($status === 'INVALID_ARGUMENT' && str_contains($message, 'property')) => ' | Fix: check GA4_PROPERTY_ID.',
            default => '',
        };
    }
}
