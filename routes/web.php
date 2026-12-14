<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\SeoController;
use App\Support\Catalog;
use Illuminate\Support\Facades\Route;

Route::get('/home', fn () => redirect()->route('home'));

// Admin sign-in, needed when Claude asks for access through OAuth.
Route::get('/login', [LoginController::class, 'show'])->middleware('guest')->name('login');
Route::post('/login', [LoginController::class, 'login'])->middleware(['guest', 'throttle:5,1']);
Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

// Built from the database and the site settings.
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');
// Every WhatsApp button links here. robots.txt keeps crawlers out, so SEO audit tools stop reporting
// wa.me as broken (it answers bots with 429); visitors go straight on to WhatsApp.
Route::get('/whatsapp', fn () => redirect()->away('https://wa.me/971566893378')->header('X-Robots-Tag', 'noindex, nofollow'))->name('whatsapp');
Route::get('/llms.txt', [SeoController::class, 'llms'])->name('llms');
Route::get('/course-data.js', [SeoController::class, 'courseData'])->name('course-data');

// Website forms: saved, then emailed to the enquiry_email setting.
Route::post('/enquiry', [\App\Http\Controllers\EnquiryController::class, 'store'])->middleware('throttle:10,1')->name('enquiry');

// Blog: /blog and /ar/blog. Drafts open only through a signed preview link.
Route::get('/blog', [BlogController::class, 'index'])->name('blog');
Route::get('/blog/{slug}', [BlogController::class, 'show'])->name('blog.post');
Route::get('/ar/blog', fn () => app(BlogController::class)->index('ar'))->name('blog-ar');
Route::get('/ar/blog/{slug}', fn (string $slug) => app(BlogController::class)->show($slug, 'ar'))->name('blog-ar.post');
Route::get('/blog-preview/{post}', [BlogController::class, 'preview'])->middleware('signed')->name('blog.preview');

// English pages
Route::view('/', 'pages.home')->name('home');
Route::view('/about', 'pages.about')->name('about');
Route::view('/contact', 'pages.contact')->name('contact');
Route::view('/courses', 'pages.courses')->name('courses');
Route::view('/categories', 'pages.categories', ['ar' => false])->name('categories');
Route::view('/schedule', 'pages.schedule')->name('schedule');
Route::view('/corporate', 'pages.corporate')->name('corporate');
Route::view('/partners', 'pages.partners', ['ar' => false])->name('partners');
Route::view('/privacy', 'pages.legal', ['doc' => 'privacy', 'ar' => false])->name('privacy');
Route::view('/terms', 'pages.legal', ['doc' => 'terms', 'ar' => false])->name('terms');

// Arabic pages, under /ar/
Route::prefix('ar')->group(function () {
    Route::view('/', 'pages.home-ar')->name('home-ar');
    Route::view('/about', 'pages.about-ar')->name('about-ar');
    Route::view('/contact', 'pages.contact-ar')->name('contact-ar');
    Route::view('/courses', 'pages.courses-ar')->name('courses-ar');
    Route::view('/categories', 'pages.categories', ['ar' => true])->name('categories-ar');
    Route::view('/schedule', 'pages.schedule-ar')->name('schedule-ar');
    Route::view('/corporate', 'pages.corporate-ar')->name('corporate-ar');
    Route::view('/partners', 'pages.partners', ['ar' => true])->name('partners-ar');
    Route::view('/privacy', 'pages.legal', ['doc' => 'privacy', 'ar' => true])->name('privacy-ar');
    Route::view('/terms', 'pages.legal', ['doc' => 'terms', 'ar' => true])->name('terms-ar');
});

// Old Arabic addresses (/home-ar, /about-ar, ...) move permanently to /ar/.
foreach (['home', 'about', 'contact', 'courses', 'schedule', 'corporate'] as $page) {
    Route::get("/{$page}-ar", fn () => redirect()->route("{$page}-ar", request()->query(), 301));
}

// Courses that were retired from the catalogue send visitors to the course list.
foreach (['pmp', 'cia', 'cma', 'cisa', 'ceh', 'cyber', 'ai', 'prompt', 'english', 'ielts', 'arabic', 'office'] as $old) {
    Route::get("/{$old}", fn () => redirect()->route('courses', [], 301));
    Route::get("/{$old}-ar", fn () => redirect()->route('courses-ar', [], 301));
    Route::get("/ar/{$old}", fn () => redirect()->route('courses-ar', [], 301));
}

// Addresses from the old WordPress site at compubasetraining.ae that now live elsewhere.
foreach ([
    'creative-thinking-and-innovation-techniques' => '/course/creative-thinking-and-innovation-techniques',
    'communication-business-writing-skills' => '/courses?go=communication-and-business-writing-skills',
    'shaping-the-future-for-a-strategic-foresight' => '/course/shaping-the-future-for-a-strategic-foresight',
    'happiness-positivity-in-workplace' => '/course/happiness-and-positivity-in-workplace',
] as $old => $new) {
    Route::get("/{$old}", fn () => redirect($new, 301));
}

// Course pages: /course/{course} and /ar/course/{course}.
$coursePage = function (string $view, string $course) {
    $found = Catalog::find($course);
    abort_if($found === null, 404);

    return view($view, ['course' => $found]);
};

// Category pages: /course-category/{category} and /ar/course-category/{category}.
$categoryPage = function (string $category, bool $ar) {
    abort_if(! isset(Catalog::categories()[$category]), 404);

    return view('pages.category', ['slug' => $category, 'ar' => $ar]);
};

Route::get('/ar/course-category/{category}', fn (string $category) => $categoryPage($category, true))->name('category-ar');
Route::get('/course-category/{category}', fn (string $category) => $categoryPage($category, false))->name('category');

// The earlier /courses/{category} addresses move permanently to /course-category/.
Route::get('/ar/courses/{category}', fn (string $category) => redirect('/ar/course-category/'.$category, 301));
Route::get('/courses/{category}', fn (string $category) => redirect('/course-category/'.$category, 301));

Route::get('/ar/course/{course}', fn (string $course) => $coursePage('pages.course-ar', $course))->name('course-ar');
Route::get('/course/{course}', fn (string $course) => $coursePage('pages.course', $course))->name('course');

// The earlier /{category}/{course} addresses move permanently to /course/{course}.
$categories = array_keys(config('courses.categories'));
Route::get('/ar/{category}/{course}', fn (string $category, string $course) => redirect("/ar/course/{$course}", 301))
    ->whereIn('category', $categories);
Route::get('/{category}/{course}', fn (string $category, string $course) => redirect("/course/{$course}", 301))
    ->whereIn('category', $categories);
