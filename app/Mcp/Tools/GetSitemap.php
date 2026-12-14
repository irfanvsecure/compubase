<?php

namespace App\Mcp\Tools;

use App\Google\SearchConsole;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Google Search Console: the status of one sitemap, by default the site\'s /sitemap.xml.')]
class GetSitemap extends GoogleTool
{
    protected string $name = 'get_sitemap';

    public function handle(Request $request): Response
    {
        return $this->answer(fn () => app(SearchConsole::class)->sitemap($request->get('url') ?: null));
    }

    public function schema(JsonSchema $schema): array
    {
        return ['url' => $schema->string()->description('The sitemap address; default /sitemap.xml')];
    }
}
