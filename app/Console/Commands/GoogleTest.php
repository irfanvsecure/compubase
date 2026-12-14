<?php

namespace App\Console\Commands;

use App\Google\Analytics;
use App\Google\Credentials;
use App\Google\GoogleError;
use App\Google\SearchConsole;
use Illuminate\Console\Command;

/**
 * Proves the Google integration against the real APIs. Signing in and reading data are
 * reported separately, because the first can work while the second is refused.
 */
class GoogleTest extends Command
{
    protected $signature = 'google:test';

    protected $description = 'Check the Google key file, then fetch live GA4 and Search Console data';

    /** @var array<string, string> */
    private array $results = [];

    public function handle(Credentials $credentials, Analytics $analytics, SearchConsole $searchConsole): int
    {
        $this->line('Credentials file: ' . (config('services.google.credentials') ?: '(not set)'));

        $this->step('A. Key file', function () use ($credentials) {
            $key = $credentials->key();
            $this->line('  Service account: ' . $key['client_email'] . ' (matches)');
            $this->permissions((string) config('services.google.credentials'));

            return 'loaded';
        });

        $this->step('B1. GA4 sign-in', fn () => $this->signIn($credentials, Analytics::SCOPE));
        $this->step('B2. GA4 data (activeUsers, last 7 days)', function () use ($analytics) {
            $report = $analytics->report(['activeUsers'], [], ['start' => '7daysAgo', 'end' => 'yesterday']);
            $this->line('  Property: ' . $report['property_id'] . ($report['time_zone'] ? ' (' . $report['time_zone'] . ')' : ''));
            if (! $report['rows']) {
                return 'API answered, but the property has no data for these days (is the tracking tag on the site?)';
            }
            $this->line('  activeUsers: ' . $report['rows'][0]['activeUsers']);

            return 'data received';
        });

        $this->step('C1. Search Console sign-in', fn () => $this->signIn($credentials, SearchConsole::SCOPE));
        $this->step('C2. Search Console data (top 5 queries)', function () use ($searchConsole) {
            $report = $searchConsole->performance(['limit' => 5], 'query');
            $this->line("  Property: {$report['site_url']}");
            $this->line("  Dates: {$report['date_range']['start']} to {$report['date_range']['end']}");
            if ($totals = $report['totals']) {
                $this->line("  Total clicks: {$totals['clicks']}, impressions: {$totals['impressions']}");
            }
            if (! $report['rows']) {
                return 'API answered, but returned no queries for these dates';
            }
            $this->table(['Query', 'Clicks', 'Impressions', 'CTR', 'Position'], array_map(
                fn ($row) => [$row['query'], $row['clicks'], $row['impressions'], round($row['ctr'] * 100, 2) . '%', $row['position']],
                $report['rows'],
            ));

            return 'data received';
        });

        $this->newLine();
        $this->table(['Test', 'Result'], collect($this->results)->map(fn ($result, $name) => [$name, $result])->values()->all());

        return collect($this->results)->contains(fn ($result) => str_starts_with($result, 'FAILED')) ? self::FAILURE : self::SUCCESS;
    }

    private function step(string $name, callable $test): void
    {
        $this->newLine();
        $this->info($name);
        try {
            $this->results[$name] = $test();
            $this->line('  OK: ' . $this->results[$name]);
        } catch (\Throwable $e) {
            $message = $e instanceof GoogleError ? $e->getMessage() : Credentials::clean($e->getMessage());
            $this->results[$name] = 'FAILED';
            $this->error('  ' . $message);
        }
    }

    private function signIn(Credentials $credentials, string $scope): string
    {
        try {
            $token = $credentials->fetcher($scope)->fetchAuthToken();
        } catch (GoogleError $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new GoogleError('Google refused the key: ' . Credentials::clean($e->getMessage()), 0, $e);
        }
        if (empty($token['access_token'])) {
            throw new GoogleError('Google returned no access token.');
        }

        return 'signed in';
    }

    /** Recommends 700 for the folder and 600 for the file; Windows has no such modes. */
    private function permissions(string $path): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return;
        }
        foreach ([[dirname($path), '700'], [$path, '600']] as [$item, $wanted]) {
            $mode = substr(sprintf('%o', (int) @fileperms($item)), -3);
            $mode === $wanted
                ? $this->line("  Permissions $mode: $item")
                : $this->warn("  Permissions are $mode, should be $wanted: chmod $wanted $item");
        }
    }
}
