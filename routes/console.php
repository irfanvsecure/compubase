<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Run once on the server after a deploy: uploads/ lives only there. New uploads get
// their copy when they are saved; images/ copies come with the code.
Artisan::command('images:webp {--force : Remake copies that are already up to date}', function () {
    $made = $skipped = 0;
    foreach (['images', 'uploads'] as $dir) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dir), FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (preg_match('/\.(jpe?g|png)$/i', $file->getFilename())) {
                App\Support\Images::webp($file->getPathname(), (bool) $this->option('force')) ? $made++ : $skipped++;
            }
        }
    }
    $this->info("WebP copies: {$made}. Kept as they are (a copy would not be smaller): {$skipped}.");
})->purpose('Make the WebP copies of every JPEG and PNG in images/ and uploads/');
