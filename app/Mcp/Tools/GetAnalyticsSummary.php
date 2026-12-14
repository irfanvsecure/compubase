<?php

namespace App\Mcp\Tools;

use App\Google\Analytics;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Google Analytics 4: active users, new users, sessions, page views, events and engagement for a period, with daily figures.')]
class GetAnalyticsSummary extends GoogleTool
{
    protected string $name = 'get_analytics_summary';

    public function handle(Request $request): Response
    {
        return $this->answer(fn () => app(Analytics::class)->summary($this->args($request)));
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->dates($schema);
    }
}
