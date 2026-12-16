{{-- The three course columns of the footer: the first course categories, then the site links; and a full-width row of popular courses under them. --}}
@php
    $ar = $ar ?? false;
    $links = [];
    foreach (array_slice(App\Support\Catalog::categories(), 0, 5, true) as $cat => $category) {
        $links[\App\Support\Catalog::categoryUrl($cat, $ar)] = $ar ? $category['ar'] : $category['en'];
    }
    $links[route($ar ? 'categories-ar' : 'categories')] = $ar ? 'جميع الفئات ←' : 'All categories →';
    $columns = [[$ar ? 'فئات الدورات' : 'Course categories', $links]];
    $columns[] = $ar
        ? ['استكشف', [route('courses-ar') => 'جميع الدورات', route('schedule-ar') => 'جدول الدورات', route('corporate-ar') => 'التدريب المؤسسي']]
        : ['Explore', [route('courses') => 'All courses', route('schedule') => 'Schedule', route('corporate') => 'Corporate training']];
    // The blog is linked once it has an article in this language; an empty blog stays out of search.
    if (App\Models\Post::hasPublished($ar ? 'ar' : 'en')) {
        $columns[1][1][route($ar ? 'blog-ar' : 'blog')] = $ar ? 'المدونة' : 'Blog';
    }
    $columns[] = $ar
        ? ['عن المركز', [route('about-ar') => 'من نحن', route('contact-ar') => 'اتصل بنا', route('partners-ar') => 'شركاؤنا']]
        : ['Company', [route('about') => 'About', route('contact') => 'Contact', route('partners') => 'Partners']];
    // Linked from every page, so these course pages are never left with a single internal link.
    $popular = array_filter(array_map([App\Support\Catalog::class, 'find'], [
        'managing-self-and-leading-others', 'project-management-professional-pmp', 'data-analysis-and-reporting-techniques-using-excel',
        'accounting-for-non-accountants', 'aws-certified-cloud-practitioner', 'events-and-conferences-management',
    ]));
@endphp
@foreach (array_slice($columns, 0, 3) as [$heading, $links])
      <div><div class="h4">{{ $heading }}</div><ul>
        @foreach ($links as $href => $label)<li><a href="{{ $href }}">{{ $label }}</a></li>@endforeach
      </ul></div>
@endforeach
@if ($popular)
      <div class="foot-popular"><div class="h4">{{ $ar ? 'دورات مطلوبة' : 'Popular courses' }}</div><ul>
        @foreach ($popular as $c)<li><a href="{{ App\Support\Catalog::url($c, $ar) }}">{{ App\Support\Catalog::title($c, $ar) }}</a></li>@endforeach
      </ul></div>
@endif
