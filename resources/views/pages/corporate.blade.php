@extends('layouts.site')

@section('page', 'corporate')
@section('title', 'Corporate Training — CompuBase Training Center, Abu Dhabi')
@section('description', 'Corporate training from CompuBase in Abu Dhabi: courses for your team, planned around your goals and run at our center or at your offices.')

@section('content')
<div class="page active" id="pg-corporate" lang="en">
<div class="utility">
  <div class="container">
    <div class="left"><span>Abu Dhabi campus</span><span>Weekdays, Monday to Friday</span><span>Morning and evening classes</span></div>
    <div class="right">
      <a href="tel:+97126771117">📞 02 677 1117</a>
      <a href="{{ route('corporate-ar') }}" title="Arabic version" style="font-weight:700">AR</a>
      <span class="status">REGISTRATION OPEN</span>
    </div>
  </div>
</div>
<header class="site">
  <div class="container">
    <a class="logo" href="{{ route('home') }}"><img src="{{ asset('images/logo.png') }}" alt="CompuBase — Innovative Training Solutions" width="720" height="275"></a>
    <nav class="main">
      <ul>
        <li><a href="{{ route('home') }}">Home</a></li>
        @include('partials.nav-courses', ['ar' => false])
        <li><a href="{{ route('corporate') }}">Corporate training</a></li>
        <li><a href="{{ route('partners') }}">Partners</a></li>
        <li><a href="{{ route('schedule') }}">Schedule</a></li>
        <li><a href="{{ route('about') }}">About</a></li>
        <li><a href="{{ route('contact') }}">Contact</a></li>
      </ul>
    </nav>
    <div class="header-actions">
      <a class="lang-btn" href="{{ route('corporate-ar') }}" lang="ar">AR</a>
      <a class="btn btn-outline" href="{{ route('corporate') }}">Enquire</a>
      <a class="btn btn-navy" href="{{ route('contact') }}">Register now</a>
      <button class="menu-toggle" onclick="this.closest('header').classList.toggle('open')">☰</button>
    </div>
  </div>
</header>
<main id="main">

<div class="crumbs"><div class="container"><a href="{{ route('home') }}">Home</a><span>/</span><b style="color:var(--navy)">Corporate training</b></div></div>
<section class="course-hero"><div class="container" style="grid-template-columns:1fr">
  <div><div class="eyebrow on-dark">Corporate and in-house training</div>
  <h1>Train the whole team. At your office, or ours.</h1><p class="lead">Any course on this site can be delivered privately to a single organisation, adapted to your systems, your policies and your sector.</p></div>
</div></section>
<section class="section"><div class="container" style="display:grid;grid-template-columns:1fr 1fr;gap:56px;align-items:start" id="corpGrid">
  <div>
    <div class="eyebrow">How it works</div>
    <h2>Built around your operations.</h2>
    <ul class="corp-points" style="margin-top:24px">
      <li style="color:var(--text)"><b style="color:var(--navy)">Delivered at your premises across the UAE</b><span style="color:#6b7688">Or in a private group at the Abu Dhabi centre, whichever costs your team less time.</span></li>
      <li style="color:var(--text)"><b style="color:var(--navy)">Content mapped to your roles</b><span style="color:#6b7688">Case material, exercises and examples rewritten around the work your people actually do.</span></li>
      <li style="color:var(--text)"><b style="color:var(--navy)">Attendance records and completion certificates</b><span style="color:#6b7688">Documentation your HR and compliance teams can file without chasing us for it.</span></li>
      <li style="color:var(--text)"><b style="color:var(--navy)">Group rates</b><span style="color:#6b7688">Ask an advisor for pricing based on your team size.</span></li>
    </ul>
    <div class="steps-grid" style="margin-top:40px;grid-template-columns:1fr">
      <div class="step"><div class="eyebrow">Step 01</div><h3>Tell us the team and the outcome</h3><p>Six fields on the form — or one WhatsApp message.</p></div>
      <div class="step"><div class="eyebrow">Step 02</div><h3>Receive a written proposal</h3><p>Dates, format, venue and a quote, usually within a few working days.</p></div>
      <div class="step"><div class="eyebrow">Step 03</div><h3>Train on your schedule</h3><p>Sessions timed around shifts, operations and business hours.</p></div>
    </div>
  </div>
  <div class="proposal" style="border:1px solid var(--line)">
    <div class="h3">Request a training proposal</div>
    <p class="sub">Six fields. An advisor replies with dates, format and a written quote.</p>
    @include('partials.enquiry-form', ['type' => 'proposal'])
  </div>
</div></section>
<style>@media(max-width:1024px){#corpGrid{grid-template-columns:1fr!important}}</style>
<section class="closing"><div class="container">
  <div><div class="h2">Faster by phone.</div><p>WhatsApp 056 689 3378 with the course name and team size — we take it from there.</p></div>
  <div class="actions"><a class="btn btn-wa" href="https://wa.me/971566893378">@include('partials.wa-icon')WhatsApp us</a></div>
</div></section></main>
<footer class="site">
  <div class="container">
    <div class="foot-grid">
      <div>
        <div class="foot-logo"><img src="{{ asset('images/logo-light.png') }}" alt="CompuBase — Innovative Training Solutions" width="720" height="275"></div>
        <p style="font-size:15px">Classroom training in personal development, leadership and management, HR, finance, project and quality management, health and safety, IT, cyber security and AI. One campus in Abu Dhabi, morning and evening groups, Monday to Friday.</p>
      </div>
      @include('partials.footer-courses')
      <div><div class="h4">Contact</div>
        <p><b style="color:#fff">CompuBase Training Center</b><br>Abu Dhabi, United Arab Emirates</p>
        <p style="margin-top:10px"><a href="tel:+97126771117">02 677 1117</a><br><a href="mailto:info@compubasetraining.ae">info@compubasetraining.ae</a><br>Monday to Friday</p>
      </div>
    </div>
  </div>
  <div class="foot-bottom">
    <div class="container">
      <span>© <span id="yr"></span> CompuBase Training Center. All rights reserved.</span>
      <span><a href="{{ route('privacy') }}">Privacy notice</a><a href="{{ route('terms') }}">Terms and refunds</a><a href="{{ url('sitemap.xml') }}">Sitemap</a><a href="{{ route('corporate-ar') }}">AR</a></span>
    </div>
  </div>
</footer>
<div class="mobile-bar">
  <a class="btn call" href="tel:+97126771117">📞</a>
  <a class="btn btn-wa" href="https://wa.me/971566893378">@include('partials.wa-icon')WhatsApp</a>
  <a class="btn btn-navy" href="{{ route('contact') }}">Register</a>
</div>

</div>
@endsection
