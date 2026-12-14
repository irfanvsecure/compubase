<?php

namespace App\Mcp\Tools;

use App\Google\SearchConsole;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Google Search Console URL Inspection for one page: whether Google has indexed it and, if not, why (coverageState), last crawl time, page fetch and robots.txt state, the canonical Google chose against the one the page declares, and mobile, AMP and rich result findings.')]
class CheckUrlIndex extends GoogleTool
{
    protected string $name = 'check_url_index';

    public function handle(Request $request): Response
    {
        if (trim((string) $request->get('url')) === '') {
            return $this->fail('Missing required parameter: url');
        }

        return $this->answer(fn () => app(SearchConsole::class)->inspect((string) $request->get('url')));
    }

    public function schema(JsonSchema $schema): array
    {
        return ['url' => $schema->string()->description('A path such as /about/, or a full address of this site')->required()];
    }
}
