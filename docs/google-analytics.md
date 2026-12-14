# Google Analytics 4 and Search Console

The MCP server reads the site's GA4 and Search Console data with a shared Google service account. It only reads, except `submit_sitemap`, which asks Google to read the sitemap again. The code is the same as on the MAIT website (mait.ae), so the same tools and prompts work on both sites.

| | |
|---|---|
| Service account | `storagekeys-analytics@astral-trees-424608-a0.iam.gserviceaccount.com` |
| Google Cloud project | `astral-trees-424608-a0` |
| Packages | `google/analytics-data` (GA4 Data API, REST), `google/apiclient` (Search Console only) |
| Code | `app/Google/`, `app/Mcp/Tools/GoogleTool.php` and the tools below, `config/services.php` (`google`), `config/app.php` (`site_url`) |

Use the existing JSON key. Do not create another key, service account or Cloud project. Never put the key inside the website folder or in Git: the tools refuse a key inside the project.

## Google permissions (set by hand)

1. GA4 > Admin > Property access management: add the service account as **Viewer**.
2. Search Console > Settings > Users and permissions: add it with **Full** access. Restricted is enough for everything except `submit_sitemap`; Owner adds nothing these tools use.
3. In the Cloud project, the **Google Analytics Data API** and **Google Search Console API** must be enabled. For `get_core_web_vitals`, also the **Chrome UX Report API** and **PageSpeed Insights API**.

## `.env`

```
GOOGLE_APPLICATION_CREDENTIALS=/home/CPANEL_USERNAME/google-keys/storagekeys-google.json
GA4_PROPERTY_ID=
GSC_SITE_URL=https://compubasetraining.ae/
CRUX_API_KEY=
```

- `CPANEL_USERNAME`: use this account's own home folder, as printed by `echo $HOME`. Write the full path; `.env` does not expand `$HOME`.
- `GA4_PROPERTY_ID`: the number from GA4 > Admin > Property settings. The site's tag is Google Tag Manager `GTM-5DT8KDRS`, which sends to the GA4 stream `G-FH0T5JPWCB`; use the property that stream belongs to.
- `GSC_SITE_URL`: exactly as Search Console lists the property. compubasetraining.ae was verified with an HTML meta tag, so it is a URL-prefix property: `https://compubasetraining.ae/` with the final slash. If a Domain property is added later, `sc-domain:compubasetraining.ae` works too.
- `CRUX_API_KEY`: for `get_core_web_vitals` only. In Cloud project `astral-trees-424608-a0`: APIs & Services > Library > enable **Chrome UX Report API** and **PageSpeed Insights API**; then Credentials > Create credentials > API key, and under API restrictions allow only those two. It is an API key, not the service account. The MAIT site's key can be reused.
- `SITE_URL`: optional, the live address; default `https://compubasetraining.ae`.

The GA4 tracking tag itself comes from Google Tag Manager (the `google_tag_manager_id` setting), not from `.env`.

## Install on the server

```bash
# 1. the key: upload the existing JSON into this folder with File Manager
mkdir -p ~/google-keys && chmod 700 ~/google-keys
chmod 600 ~/google-keys/storagekeys-google.json
echo "$HOME"

# 2. the code and its packages
cd ~/public_html
git pull origin main
composer install --no-dev --optimize-autoloader

# 3. add the .env lines above, then rebuild the caches
php artisan config:clear
php artisan config:cache

# 4. real API calls
php artisan google:test
```

Cached configuration ignores later `.env` edits, so run `php artisan config:cache` after every change.

## Reading `php artisan google:test`

| Test | Passes when |
|---|---|
| A. Key file | the file is found, readable, outside the project and belongs to the account above |
| B1 / C1. Sign-in | Google accepts the key |
| B2. GA4 data | the property returns `activeUsers` for the last 7 days |
| C2. Search Console data | the property returns the top 5 queries with clicks and impressions |

Sign-in can pass while data fails: that is a missing permission, a wrong property or a disabled API, and the message says which. "API answered, but the property has no data" is not an error, but nothing is being measured yet (check the tracking tag) or the dates are empty.

## MCP tools

| Tool | Returns |
|---|---|
| `get_analytics_summary` | active and new users, sessions, page views, events, engagement, day by day |
| `get_traffic_sources` | sessions and users by channel, source and medium |
| `get_top_pages` | views, users and engagement time per page |
| `get_analytics_events` | events by name |
| `get_search_queries` | top queries with clicks, impressions, CTR and position |
| `get_search_performance` | the same figures by page, country, device or date |
| `check_url_index` | URL Inspection for one page: indexed or not and why, last crawl, robots.txt, Google's canonical against the page's own, mobile and rich results |
| `check_site_indexing` | URL Inspection in batches of up to 50: counts by verdict, coverage state and rich result issue (the Page indexing and Enhancements reports), one line per page; follow `next_offset`. `source`: `sitemap` (default), `search` (addresses Google shows that the sitemap does not list) or `all` |
| `get_core_web_vitals` | LCP, INP and CLS from real Chrome visits (the data of Search Console's Core Web Vitals report), rated and with pass or fail; whole site or one page, phone or desktop. Where Chrome has too few visits, a PageSpeed Insights lab test of the page instead. Needs `CRUX_API_KEY` |
| `list_sitemaps` | every submitted sitemap with its status, errors, warnings and URL counts |
| `get_sitemap` | one sitemap's status, by default `/sitemap.xml` |
| `submit_sitemap` | submits a sitemap of this site, by default `/sitemap.xml` (needs Full) |

The performance tools take `start_date` and `end_date` (YYYY-MM-DD) or `days`. Search Console runs two to three days behind, so its default period ends three days ago. Answers are not cached: each call asks Google.

Google allows 2,000 URL inspections a day and 600 a minute per property. A quota refusal ends a batch early and keeps what was checked; continue later from `next_offset`. The sitemap lists about 900 pages, so a full `check_site_indexing` run takes about 18 batches of 50.

Some Search Console reports have no API at all, whatever the permission: Crawl stats, HTTPS, manual actions, security issues, links, removals and the Request indexing button. Page indexing, Enhancements and Core Web Vitals are rebuilt from URL Inspection and the Chrome UX Report as above. Those stay in the Search Console website.

A claude.ai connector may need to be refreshed before it lists new tools.
