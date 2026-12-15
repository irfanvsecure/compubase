@extends('layouts.site')

@section('page', 'courses-ar')
@section('title', 'جميع الدورات — مركز كمبيوبيس للتدريب، أبوظبي')
@section('lang', 'ar')
@section('description', 'تصفّح أكثر من 500 دورة تدريبية في مركز كمبيوبيس بأبوظبي: الإدارة والموارد البشرية والمالية وإدارة المشاريع وتقنية المعلومات والأمن السيبراني والذكاء الاصطناعي واللغات.')

@section('content')
<div class="page active" id="pg-courses-ar" dir="rtl" lang="ar">

<div class="utility">
  <div class="container">
    <div class="left"><span>مقرّنا في أبوظبي</span><span>من الاثنين إلى الجمعة</span><span>دوام صباحي ومسائي</span></div>
    <div class="right">
      <a href="tel:+97126771117">📞 02 677 1117</a>
      <a href="{{ route('courses') }}" style="font-weight:700">EN</a>
      <span class="status">التسجيل مفتوح</span>
    </div>
  </div>
</div>

<header class="site">
  <div class="container">
    <a class="logo" href="{{ route('home-ar') }}"><img src="{{ asset('images/logo.png') }}" alt="كمبيوبيس — حلول تدريبية مبتكرة" width="720" height="275"></a>
    <nav class="main">
      <ul>
        <li><a href="{{ route('home-ar') }}">الرئيسية</a></li>
        @include('partials.nav-courses', ['ar' => true])
        <li><a href="{{ route('corporate-ar') }}">التدريب المؤسسي</a></li>
        <li><a href="{{ route('partners-ar') }}">شركاؤنا</a></li>
        <li><a href="{{ route('schedule-ar') }}">جدول الدورات</a></li>
        <li><a href="{{ route('about-ar') }}">من نحن</a></li>
        <li><a href="{{ route('contact-ar') }}">اتصل بنا</a></li>
      </ul>
    </nav>
    <div class="header-actions">
      <a class="lang-btn" href="{{ route('courses') }}" lang="en">EN</a>
      <a class="btn btn-outline" href="{{ route('corporate-ar') }}">استفسر الآن</a>
      <a class="btn btn-navy" href="{{ route('contact-ar') }}">سجّل الآن</a>
      <button class="menu-toggle" onclick="this.closest('header').classList.toggle('open')">☰</button>
    </div>
  </div>
</header>
<main id="main">


<div class="crumbs"><div class="container"><a href="{{ route('home-ar') }}">الرئيسية</a><span>/</span><b style="color:var(--navy)">جميع الدورات</b></div></div>

<section class="course-hero"><div class="container" style="grid-template-columns:1fr">
  <div><div class="eyebrow on-dark">دليل الدورات</div>
  <h1>جميع دورات كمبيوبيس، حسب الفئة.</h1>
  <p class="lead">كل دورة من الاثنين إلى الجمعة في أبوظبي، بمجموعات صباحية ومسائية.</p></div>
</div></section>

@use('App\Support\Catalog')
<section class="section featured catalog" id="catalog" data-per-page="15" data-initial="{{ request('go') }}" data-clear="مسح البحث" data-days-short="حتى 3 أيام" data-days-week="4 – 5 أيام" data-days-long="أكثر من أسبوع"
  data-showing="عرض {from}–{to} من {total} دورة"><div class="container">
  @include('partials.cat-filter', ['ar' => true, 'label' => 'تصفّح الدورات حسب الفئة'])
  <p class="catalog-count" aria-live="polite"></p>
  <div class="course-grid">
  @foreach (Catalog::courses() as $course)
    @include('partials.course-card', ['ar' => true, 'lazySummary' => true])
  @endforeach
  </div>
  <nav class="pager" aria-label="صفحات الدورات" hidden>
    <button type="button" class="pager-prev">→ السابق</button>
    <span class="pager-pages"></span>
    <button type="button" class="pager-next">التالي ←</button>
  </nav>
  <p class="foot">لست متأكداً أيّ دورة تناسبك؟ اتصل بمستشار التدريب على <a href="tel:+97126771117">02 677 1117</a></p>
</div></section>

<section class="closing"><div class="container">
  <div><div class="h2">التسجيل مفتوح الآن.</div><p>حصص صباحية ومسائية متاحة.</p></div>
  <div class="actions"><a class="btn btn-navy" href="{{ route('contact-ar') }}">سجّل الآن</a><a class="btn btn-wa" href="{{ route('whatsapp') }}">@include('partials.wa-icon')واتساب</a></div>
</div></section>
<!-- FOOTER -->
</main>
<footer class="site">
  <div class="container">
    <div class="foot-grid">
      <div>
        <div class="foot-logo"><img src="{{ asset('images/logo-light.png') }}" alt="كمبيوبيس — حلول تدريبية مبتكرة" width="720" height="275"></div>
        <p style="font-size:15px">تدريب صفّي في تطوير الذات، والقيادة والإدارة، والموارد البشرية، والمالية، وإدارة المشاريع والجودة، والصحة والسلامة، وتقنية المعلومات، والأمن السيبراني، والذكاء الاصطناعي. مقرّ واحد في أبوظبي، مجموعات صباحية ومسائية، من الاثنين إلى الجمعة.</p>
      </div>
      @include('partials.footer-courses', ['ar' => true])
      <div><div class="h4">اتصل بنا</div>
        <p><b style="color:#fff">مركز كمبيوبيس للتدريب</b><br>أبوظبي، الإمارات العربية المتحدة</p>
        <p style="margin-top:10px"><a href="tel:+97126771117">02 677 1117</a><br><a href="mailto:info@compubasetraining.ae">info@compubasetraining.ae</a><br>الاثنين – الجمعة</p>
      </div>
    </div>
  </div>
  <div class="foot-bottom">
    <div class="container">
      <span>© <span id="yr"></span> مركز كمبيوبيس للتدريب. جميع الحقوق محفوظة.</span>
      <span><a href="{{ route('privacy-ar') }}">سياسة الخصوصية</a><a href="{{ route('terms-ar') }}">الشروط والاسترداد</a><a href="{{ url('sitemap.xml') }}">خريطة الموقع</a><a href="{{ route('courses') }}">EN</a></span>
    </div>
  </div>
</footer>

<div class="mobile-bar">
  <a class="btn call" href="tel:+97126771117">📞</a>
  <a class="btn btn-wa" href="{{ route('whatsapp') }}">@include('partials.wa-icon')واتساب</a>
  <a class="btn btn-navy" href="{{ route('contact-ar') }}">سجّل</a>
</div>


</div>
@endsection
