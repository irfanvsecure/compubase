<?php

namespace App\Mcp\Tools;

use App\Google\WebVitals;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Core Web Vitals from real Chrome visits (Chrome UX Report), the data Search Console\'s Core Web Vitals report uses: LCP, INP and CLS at the 75th percentile over the last 28 days, each rated good, needs improvement or poor, whether the page passes, plus FCP and TTFB. The whole site by default, or one page; a page with too few visits gets the site\'s figures with a note. When Chrome has no real-visitor data at all, a PageSpeed Insights lab test (Lighthouse) of the page comes back instead: performance score, LCP, CLS, Total Blocking Time, the biggest savings and the heaviest files. A lab test takes 10 to 40 seconds.')]
class GetCoreWebVitals extends GoogleTool
{
    protected string $name = 'get_core_web_vitals';

    public function handle(Request $request): Response
    {
        return $this->answer(fn () => app(WebVitals::class)->report($request->get('url') ?: null, (string) $request->get('device', 'PHONE'), (bool) $request->get('lab', false)));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'url' => $schema->string()->description('A path such as /about/; leave out for the whole site (the lab test then loads the home page)'),
            'device' => $schema->string()->description('PHONE (default, what Google ranks on), DESKTOP or ALL'),
            'lab' => $schema->boolean()->description('Also run the lab test when real-visitor data exists'),
        ];
    }
}
