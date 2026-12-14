<?php

namespace App\Mcp\Tools;

use App\Google\SearchConsole;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Google Search Console: clicks, impressions, CTR and average position by page, country, device or date.')]
class GetSearchPerformance extends GoogleTool
{
    protected string $name = 'get_search_performance';

    public function handle(Request $request): Response
    {
        return $this->answer(fn () => app(SearchConsole::class)->performance($this->args($request), (string) $request->get('dimension', 'page')));
    }

    public function schema(JsonSchema $schema): array
    {
        return ['dimension' => $schema->string()->description('page (default), country, device or date')] + $this->dates($schema) + ['limit' => $schema->integer()->description('Rows to return; default 25, up to 1000'),];
    }
}
