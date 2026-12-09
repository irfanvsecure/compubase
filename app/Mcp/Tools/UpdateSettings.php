<?php

namespace App\Mcp\Tools;

use App\Support\Activity;
use App\Support\Settings;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Change site-wide settings. "robots" is the robots meta tag of every page without its own: "noindex, nofollow" (the default) keeps search engines from listing the site (SEO audit tools may still crawl it); "index, follow" lets them list it — confirm with the owner before changing it. Only the settings you send change.')]
class UpdateSettings extends SiteTool
{
    protected string $name = 'update_settings';

    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'robots' => ['sometimes', 'string', 'max:100', 'regex:/^[a-z\-, :0-9]+$/'],
            'robots_txt' => 'sometimes|nullable|string|max:5000',
            'google_site_verification' => ['sometimes', 'nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-]*$/'],
            'google_tag_manager_id' => ['sometimes', 'nullable', 'string', 'regex:/^(GTM-[A-Z0-9]{4,12})?$/'],
            'google_analytics_id' => ['sometimes', 'nullable', 'string', 'regex:/^(G-[A-Z0-9]{4,20})?$/'],
            'enquiry_email' => 'sometimes|nullable|email|max:160',
        ], ['google_analytics_id.regex' => 'The Google Analytics ID looks like G-ABC123XYZ.', 'google_tag_manager_id.regex' => 'The Google Tag Manager ID looks like GTM-ABC1234.']);

        foreach ($data as $key => $value) {
            Settings::set($key, (string) $value);
        }
        Activity::log('update_settings', 'settings', 'Updated settings: '.implode(', ', array_keys($data)), $data);

        return $this->result(['settings' => Settings::all()]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'robots' => $schema->string()->description('"index, follow" lets search engines list the site; "noindex, nofollow" hides it.'),
            'robots_txt' => $schema->string()->description('Full robots.txt text. The Sitemap line is added automatically.'),
            'google_site_verification' => $schema->string()->description('The content value of Google Search Console\'s HTML-tag verification.'),
            'google_tag_manager_id' => $schema->string()->description('Google Tag Manager container ID, e.g. GTM-ABC1234. Empty string removes Tag Manager.'),
            'google_analytics_id' => $schema->string()->description('Google Analytics 4 measurement ID, e.g. G-ABC123XYZ. Empty string removes analytics.'),
            'enquiry_email' => $schema->string()->description('Email address that receives the website forms. Empty string: forms are only saved (list_enquiries).'),
        ];
    }
}
