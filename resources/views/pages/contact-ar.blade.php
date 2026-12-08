@extends('layouts.site')

@section('page', 'contact-ar')
@section('title', 'اتصل بنا — مركز كمبيوبيس للتدريب، أبوظبي')
@section('lang', 'ar')
@section('description', 'تواصل مع مركز كمبيوبيس للتدريب في أبوظبي. اتصل على 02 677 1117 أو أرسل النموذج للتسجيل في دورة أو للاستفسار عن المواعيد والرسوم والتدريب المؤسسي.')

@section('content')
<div class="page active" id="pg-contact-ar" dir="rtl" lang="ar">

<div class="utility">
  <div class="container">
    <div class="left"><span>مقرّنا في أبوظبي</span><span>من الاثنين إلى الجمعة</span><span>دوام صباحي ومسائي</span></div>
    <div class="right">
      <a href="tel:+97126771117">📞 02 677 1117</a>
      <a href="{{ route('contact') }}" style="font-weight:700">EN</a>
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
      <a class="lang-btn" href="{{ route('contact') }}" lang="en">EN</a>
      <a class="btn btn-outline" href="{{ route('corporate-ar') }}">استفسر الآن</a>
      <a class="btn btn-navy" href="{{ route('contact-ar') }}">سجّل الآن</a>
      <button class="menu-toggle" onclick="this.closest('header').classList.toggle('open')">☰</button>
    </div>
  </div>
</header>
<main id="main">


<div class="crumbs"><div class="container"><a href="{{ route('home-ar') }}">الرئيسية</a><span>/</span><b style="color:var(--navy)">اتصل بنا</b></div></div>

<section class="course-hero"><div class="container" style="grid-template-columns:1fr">
  <div><div class="eyebrow on-dark">التواصل والتسجيل</div>
  <h1>تحدّث إلى مستشار التدريب اليوم.</h1>
  <p class="lead">اتصل أو راسلنا على واتساب أو أرسل النموذج — يردّ عليك المستشار بالمواعيد المتاحة والتوقيتات والرسوم للدورة التي تهمّك.</p></div>
</div></section>

<section class="section"><div class="container" style="display:grid;grid-template-columns:1fr 380px;gap:56px;align-items:start" id="contactGrid">
  <div class="proposal" style="border:1px solid var(--line)">
    <div class="h3">نموذج التسجيل والاستفسار</div>
    <p class="sub">أخبرنا بالدورة والتوقيت المفضل — نردّ عليك بموعد البدء القادم والرسوم.</p>
    @include('partials.enquiry-form', ['type' => 'contact', 'ar' => true])
  </div>
  <aside>
    <div class="side-box">
      <div class="h4">تواصل معنا مباشرة</div>
      <p><b style="color:var(--navy)">الهاتف</b><br><a href="tel:+97126771117" style="color:var(--gold-ink);font-weight:700">02 677 1117</a></p>
      <p style="margin-top:12px"><b style="color:var(--navy)">واتساب</b><br><a href="https://wa.me/971566893378" style="color:var(--gold-ink);font-weight:700">056 689 3378</a></p>
      <p style="margin-top:12px"><b style="color:var(--navy)">البريد الإلكتروني</b><br><a href="mailto:info@compubasetraining.ae">info@compubasetraining.ae</a></p>
      <p style="margin-top:12px"><b style="color:var(--navy)">العنوان</b><br>أبوظبي، الإمارات العربية المتحدة</p>
      <p style="margin-top:12px"><b style="color:var(--navy)">ساعات الدوام</b><br>الاثنين – الجمعة</p>
      <a class="btn btn-wa" style="width:100%;margin-top:16px" href="https://wa.me/971566893378">@include('partials.wa-icon')راسلنا على واتساب الآن</a>
    </div>
    <div class="side-box">
      <div class="h4">كيف تصل إلينا</div>
      <p>مركز كمبيوبيس للتدريب، أبوظبي. اتصل على <a href="tel:+97126771117" style="color:var(--gold-ink);font-weight:700">02 677 1117</a> للحصول على الاتجاهات إلى المقر.</p>
    </div>
  </aside>
</div></section>
<style>@media(max-width:1024px){#contactGrid{grid-template-columns:1fr!important}}</style>

<section class="closing"><div class="container">
  <div><div class="h2">تفضّل الاتصال مباشرة؟</div><p>يجيب المستشار من الاثنين إلى الجمعة خلال ساعات الدوام.</p></div>
  <div class="actions"><a class="btn btn-navy" href="tel:+97126771117">اتصل على 02 677 1117</a></div>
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
      <span><a href="{{ route('privacy-ar') }}">سياسة الخصوصية</a><a href="{{ route('terms-ar') }}">الشروط والاسترداد</a><a href="{{ url('sitemap.xml') }}">خريطة الموقع</a><a href="{{ route('contact') }}">EN</a></span>
    </div>
  </div>
</footer>

<div class="mobile-bar">
  <a class="btn call" href="tel:+97126771117">📞</a>
  <a class="btn btn-wa" href="https://wa.me/971566893378">@include('partials.wa-icon')واتساب</a>
  <a class="btn btn-navy" href="{{ route('contact-ar') }}">سجّل</a>
</div>


</div>
@endsection
