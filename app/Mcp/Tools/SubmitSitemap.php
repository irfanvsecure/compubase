<?php

namespace App\Mcp\Tools;

use App\Google\SearchConsole;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
#[Description('Google Search Console: submits (or resubmits) a sitemap of this site so Google reads it again; by default /sitemap.xml. Needs Full permission on the property.')]
class SubmitSitemap extends GoogleTool
{
    protected string $name = 'submit_sitemap';

    public function handle(Request $request): Response
    {
        return $this->answer(fn () => app(SearchConsole::class)->submitSitemap($request->get('url') ?: null));
    }

    public function schema(JsonSchema $schema): array
    {
        return ['url' => $schema->string()->description('The sitemap address; default /sitemap.xml')];
    }
}
