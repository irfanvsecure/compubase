<?php

namespace App\Mcp\Tools;

use App\Google\GoogleError;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;

/**
 * Google Analytics 4, Search Console and Core Web Vitals (app/Google). They only read, except submit_sitemap.
 * Same tools, parameters and answers as the MAIT website's, so the same prompts work on both sites.
 */
abstract class GoogleTool extends SiteTool
{
    /** The answer as JSON, or Google's refusal saying what is missing in the server setup. */
    protected function answer(callable $report): Response
    {
        try {
            return Response::json($report());
        } catch (GoogleError $e) {
            return $this->fail($e->getMessage());
        }
    }

    /** start_date and end_date, or days. */
    protected function dates(JsonSchema $schema): array
    {
        return [
            'start_date' => $schema->string()->description('YYYY-MM-DD; give it with end_date'),
            'end_date' => $schema->string()->description('YYYY-MM-DD'),
            'days' => $schema->integer()->description('The last N days when no dates are given; default 28, up to 480'),
        ];
    }

    /** The parameters that were sent, without empty ones. */
    protected function args(\Laravel\Mcp\Request $request): array
    {
        return array_filter($request->all(), fn ($value) => $value !== null && $value !== '');
    }
}
