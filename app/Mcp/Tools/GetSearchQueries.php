<?php

namespace App\Mcp\Tools;

use App\Google\SearchConsole;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Google Search Console: the top search queries, with clicks, impressions, CTR and average position. Dates default to the last 28 days that have data.')]
class GetSearchQueries extends GoogleTool
{
    protected string $name = 'get_search_queries';

    public function handle(Request $request): Response
    {
        return $this->answer(fn () => app(SearchConsole::class)->performance($this->args($request), 'query'));
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->dates($schema) + ['limit' => $schema->integer()->description('Rows to return; default 25, up to 1000'),];
    }
}
