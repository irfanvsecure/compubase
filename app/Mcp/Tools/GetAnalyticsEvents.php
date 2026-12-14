<?php

namespace App\Mcp\Tools;

use App\Google\Analytics;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Google Analytics 4: events by name, with counts and users.')]
class GetAnalyticsEvents extends GoogleTool
{
    protected string $name = 'get_analytics_events';

    public function handle(Request $request): Response
    {
        return $this->answer(fn () => app(Analytics::class)->events($this->args($request)));
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->dates($schema) + ['limit' => $schema->integer()->description('Rows to return; default 25, up to 250'),];
    }
}
