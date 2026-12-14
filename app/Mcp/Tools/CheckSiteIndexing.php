<?php

namespace App\Mcp\Tools;

use App\Google\SearchConsole;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Google Search Console URL Inspection for many pages, a batch at a time: one line per page plus counts by verdict, by coverage state (Google\'s reason, such as "Crawled - currently not indexed", "Duplicate, Google chose different canonical than user" or "Page with redirect") and by rich result type and issue. Together these rebuild the Page indexing and Enhancements (Breadcrumbs, FAQ, Article...) reports. source=search checks the addresses Google showed in search over the last 90 days that the sitemap does not list: old, redirected and duplicate copies. Continue with next_offset until it is gone, keeping the same source. Google allows 2,000 inspections a day per site.')]
class CheckSiteIndexing extends GoogleTool
{
    protected string $name = 'check_site_indexing';

    public function handle(Request $request): Response
    {
        return $this->answer(fn () => app(SearchConsole::class)->inspectMany($request->get('urls') ?: null, (int) $request->get('offset', 0), (int) $request->get('limit', 25), (string) $request->get('source', 'sitemap')));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'source' => $schema->string()->description('sitemap (default), search or all'),
            'urls' => $schema->array()->items($schema->string())->description('Paths or full addresses to check instead of a source'),
            'offset' => $schema->integer()->description('Where to start in the list; default 0'),
            'limit' => $schema->integer()->description('Pages in this batch; default 25, up to '.SearchConsole::INSPECT_BATCH),
        ];
    }
}
