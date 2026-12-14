<?php

namespace App\Mcp\Tools;

use App\Google\SearchConsole;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Google Search Console: every sitemap submitted for the site, with last submitted and downloaded times, pending state, error and warning counts, and submitted URLs per content type.')]
class ListSitemaps extends GoogleTool
{
    protected string $name = 'list_sitemaps';

    public function handle(Request $request): Response
    {
        return $this->answer(fn () => app(SearchConsole::class)->sitemaps());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
