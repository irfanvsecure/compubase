<!DOCTYPE html>
<html lang="@yield('lang', 'en')" @if (View::getSection('lang') === 'ar') dir="rtl" translate="no" class="notranslate" @endif>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
@if (View::getSection('lang') === 'ar')
{{-- Dedicated AR pages — block Chrome/Edge auto-translate (it flips labels to EN while keeping RTL and breaks the header buttons). --}}
<meta name="google" content="notranslate">
@endif
@php
    // Each page sets its own title and description; SEO overrides saved for the page win.
    $seo = App\Support\Seo::current();
    $section = fn (string $name, string $default = '') => html_entity_decode(trim(View::yieldContent($name, $default)), ENT_QUOTES | ENT_HTML5);
    $metaTitle = $seo?->title ?: $section('title', 'CompuBase Training Center — Professional Training Courses in Abu Dhabi');
    // Search engines cut titles over about 70 characters. A long "Name — suffix" title gets the
    // short brand; if it is still over 75, the name is cut at a word with "…". The suffix stays,
    // so the title never just repeats the page's H1. SEO override titles are used as written.
    if (! $seo?->title && mb_strlen($metaTitle) > 70) {
        $metaTitle = preg_replace(['/ — CompuBase Training Center(, Abu Dhabi)?$/u', '/ — مركز كمبيوبيس للتدريب(، أبوظبي)?$/u'], [' — CompuBase', ' — كمبيوبيس'], $metaTitle);
        if (mb_strlen($metaTitle) > 75 && ($cut = mb_strrpos($metaTitle, ' — ')) !== false) {
            $tail = mb_substr($metaTitle, $cut);
            $name = mb_substr($metaTitle, 0, max(20, 75 - mb_strlen($tail) - 1));
            $name = rtrim(preg_replace('/\s+\S*$/u', '', $name), " \t-–—:,;(+&");
            $metaTitle = $name.'…'.$tail;
        }
    }
    $metaDescription = $seo?->description ?: $section('description', 'CompuBase Training Center in Abu Dhabi. Professional certification, IT, and language courses.');
    $metaImage = $seo?->og_image ?: $section('og_image') ?: asset('images/logo.png');
    $analyticsId = App\Support\Settings::get('google_analytics_id');
    $tagManagerId = App\Support\Settings::get('google_tag_manager_id');
@endphp
@php
    $pageRobots = $seo?->robots ?: $section('robots');
    $siteRobots = App\Support\Settings::get('robots');
    // While the whole site is kept out of search engines, only the search engines get the
    // noindex (through their own tags), so SEO audit tools can still crawl the site.
    $crawlOnly = ! $pageRobots && preg_match('/noindex|nofollow|none/', $siteRobots);
@endphp
@if ($crawlOnly)
<meta name="robots" content="index, follow">
@foreach (['googlebot', 'bingbot', 'yandex', 'baiduspider', 'applebot'] as $bot)
<meta name="{{ $bot }}" content="{{ $siteRobots }}">
@endforeach
@else
<meta name="robots" content="{{ $pageRobots ?: $siteRobots }}">
@endif
<title>{{ $metaTitle }}</title>
<meta name="description" content="{{ $metaDescription }}">
@if ($seo?->keywords)<meta name="keywords" content="{{ $seo->keywords }}">@endif
@php
    // Every page has an English and an Arabic twin (/x and /ar/x). Blog posts are written
    // per language with their own slugs, so they get no language alternates. Neither do
    // addresses with a query string (?course=, ?category=, ?go=): their canonical is the
    // plain page, and hreflang belongs on the canonical page only.
    $hreflangPath = trim(request()->path(), '/');
    $hreflangPath = $hreflangPath === 'ar' ? '' : (Str::startsWith($hreflangPath, 'ar/') ? substr($hreflangPath, 3) : $hreflangPath);
    $pageCanonical = $seo?->canonical ?: $section('canonical');
    $hreflangOn = ! request()->routeIs('blog.post', 'blog-ar.post', 'blog.preview') && request()->getQueryString() === null && ! $pageCanonical;
    $hreflangEn = rtrim(url('/'), '/').($hreflangPath === '' ? '/' : '/'.$hreflangPath);
    $hreflangAr = rtrim(url('/'), '/').'/ar'.($hreflangPath === '' ? '' : '/'.$hreflangPath);
    $hreflangSelf = request()->is('ar', 'ar/*') ? $hreflangAr : $hreflangEn;
@endphp
<link rel="canonical" href="{{ $pageCanonical ?: $hreflangSelf }}">
@if ($hreflangOn)
<link rel="alternate" hreflang="en" href="{{ $hreflangEn }}">
<link rel="alternate" hreflang="ar" href="{{ $hreflangAr }}">
<link rel="alternate" hreflang="x-default" href="{{ $hreflangEn }}">
@endif
<meta property="og:type" content="{{ $section('og_type', 'website') }}">
<meta property="og:site_name" content="CompuBase Training Center">
<meta property="og:title" content="{{ $metaTitle }}">
<meta property="og:description" content="{{ $metaDescription }}">
<meta property="og:url" content="{{ url()->current() }}">
<meta property="og:image" content="{{ Str::startsWith($metaImage, ['http://', 'https://']) ? $metaImage : asset($metaImage) }}">
<meta name="twitter:card" content="summary_large_image">
@if ($verification = App\Support\Settings::get('google_site_verification'))<meta name="google-site-verification" content="{{ $verification }}">@endif
@if ($tagManagerId)
{{-- Tag Manager loads on the first scroll, touch, click or key press, or 7 seconds after the page has
     loaded, so its 180 KB do not compete with the page itself (PageSpeed: LCP and Total Blocking Time). --}}
<script>(function(w,d,i){w.dataLayer=w.dataLayer||[];var done=0,ev=['scroll','pointerdown','touchstart','keydown','mousemove'];function go(){if(done)return;done=1;ev.forEach(function(e){w.removeEventListener(e,go)});w.dataLayer.push({'gtm.start':new Date().getTime(),event:'gtm.js'});var j=d.createElement('script');j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i;d.head.appendChild(j)}ev.forEach(function(e){w.addEventListener(e,go,{passive:true})});w.addEventListener('load',function(){setTimeout(go,7000)})})(window,document,@json($tagManagerId));</script>
@endif
@if ($analyticsId)
<script async src="https://www.googletagmanager.com/gtag/js?id={{ $analyticsId }}"></script>
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config',@json($analyticsId));</script>
@endif
<link rel="icon" href="{{ asset('images/favicon.ico') }}" sizes="any">
<link rel="icon" type="image/png" href="{{ asset('images/favicon-32.png') }}" sizes="32x32">
<link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
{{-- Tajawal is served from this site (css/fonts.css, fonts/). The body and heading weights of
     the page's language are fetched first, so text rarely has to swap fonts after it shows. --}}
@php($fontSubset = View::getSection('lang') === 'ar' ? 'arabic' : 'latin')
<link rel="preload" as="font" type="font/woff2" href="{{ asset('fonts/tajawal-800-'.$fontSubset.'.woff2') }}" crossorigin>
<link rel="preload" as="font" type="font/woff2" href="{{ asset('fonts/tajawal-400-'.$fontSubset.'.woff2') }}" crossorigin>
<link rel="preload" as="font" type="font/woff2" href="{{ asset('fonts/tajawal-700-'.$fontSubset.'.woff2') }}" crossorigin>
<style>{!! str_replace('../fonts/', asset('fonts').'/', file_get_contents(base_path('css/fonts.css'))) !!}</style>
<link rel="stylesheet" href="{{ asset('css/compubase.css') }}?v={{ filemtime(base_path('css/compubase.css')) }}">
{{-- Page stylesheets (@push('head')), so the browser finds them before it starts drawing. --}}
@stack('head')
</head>
<body data-page="@yield('page', 'home')">
@if ($tagManagerId)<noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ $tagManagerId }}" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>@endif
@yield('content')
<button type="button" class="to-top" id="toTop" aria-label="{{ View::getSection('lang') === 'ar' ? 'العودة إلى الأعلى' : 'Back to top' }}" hidden>
  <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path fill="currentColor" d="M12 5.5 5.5 12H10v6.5h4V12h4.5L12 5.5Z"/></svg>
</button>
<a class="wa-float" href="https://wa.me/971566893378" target="_blank" rel="noopener" aria-label="{{ View::getSection('lang') === 'ar' ? 'راسلنا على واتساب' : 'Chat with us on WhatsApp' }}"><svg viewBox="0 0 32 32" width="30" height="30" aria-hidden="true"><path fill="currentColor" d="M16.04 3C8.86 3 3.02 8.83 3.02 16c0 2.3.6 4.54 1.75 6.52L3 29l6.65-1.74A13 13 0 0 0 16.04 29C23.2 29 29.05 23.17 29.05 16S23.2 3 16.04 3Zm0 23.8c-1.96 0-3.88-.53-5.56-1.52l-.4-.24-3.95 1.03 1.05-3.84-.26-.4A10.76 10.76 0 0 1 5.26 16c0-5.95 4.84-10.78 10.78-10.78S26.82 10.05 26.82 16 21.98 26.8 16.04 26.8Zm5.92-8.07c-.32-.16-1.92-.95-2.22-1.06-.3-.11-.51-.16-.73.16-.22.32-.84 1.06-1.03 1.27-.19.22-.38.24-.7.08-.32-.16-1.37-.5-2.6-1.6-.96-.86-1.61-1.92-1.8-2.24-.19-.32-.02-.5.14-.66.15-.14.32-.38.48-.57.16-.19.22-.32.32-.54.11-.22.05-.4-.03-.57-.08-.16-.73-1.75-1-2.4-.26-.63-.53-.54-.73-.55h-.62c-.22 0-.57.08-.86.4-.3.32-1.13 1.1-1.13 2.7 0 1.58 1.16 3.12 1.32 3.33.16.22 2.28 3.48 5.53 4.88.77.33 1.37.53 1.84.68.77.25 1.48.21 2.03.13.62-.09 1.92-.78 2.19-1.54.27-.76.27-1.4.19-1.54-.08-.13-.3-.21-.62-.37Z"/></svg></a>
<script>
window.INITIAL_PAGE = document.body.dataset.page || 'home';
window.APP_BASE = @json(rtrim(url('/'), '/'));
window.COURSE_DATA = [];
// Lock horizontal page drag on RTL/LTR (partner strip / tables must not pan the document).
// Do not call window.scrollTo here — it cancels smooth vertical scrolls (back-to-top).
(function () {
  var root = document.documentElement;
  function lock() {
    if (root.scrollLeft) root.scrollLeft = 0;
    if (document.body.scrollLeft) document.body.scrollLeft = 0;
  }
  lock();
  addEventListener('scroll', lock, { passive: true });
  addEventListener('resize', lock);
})();
</script>
@if (in_array(View::getSection('page'), ['home', 'home-ar']))
{{-- The course list is a separate, long-cached file instead of ~250 KB inside every home page. --}}
<script src="{{ App\Http\Controllers\SeoController::courseDataUrl(View::getSection('page') === 'home-ar') }}"></script>
@endif
<script src="{{ asset('js/compubase.js') }}?v={{ filemtime(base_path('js/compubase.js')) }}"></script>
</body>
</html>
