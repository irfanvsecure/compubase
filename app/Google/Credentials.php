<?php

namespace App\Google;

use Google\Auth\Credentials\ServiceAccountCredentials;
use Google\Auth\FetchAuthTokenInterface;

/** The shared service account key: one private file per hosting account, outside the project. */
class Credentials
{
    /** The key file's contents, once it is somewhere safe and belongs to the expected account. */
    public function key(): array
    {
        $path = (string) config('services.google.credentials');
        if ($path === '') {
            throw new GoogleError('GOOGLE_APPLICATION_CREDENTIALS is not set in .env (run php artisan config:cache after setting it).');
        }
        if (! @is_file($path)) {
            throw new GoogleError("No key file at $path. Upload the existing shared service account JSON key there.");
        }
        if (! @is_readable($path)) {
            throw new GoogleError("PHP cannot read $path. Set the folder to 700 and the file to 600, owned by this hosting account.");
        }
        if (self::inside((string) realpath($path), (string) realpath(base_path()))) {
            throw new GoogleError("The key file is inside the project ($path). Move it outside the website folder, for example to \$HOME/google-keys/.");
        }

        $key = json_decode((string) file_get_contents($path), true);
        if (! is_array($key) || ($key['type'] ?? null) !== 'service_account' || empty($key['client_email']) || empty($key['private_key'])) {
            throw new GoogleError("$path is not a service account JSON key.");
        }

        $expected = (string) config('services.google.service_account');
        if ($expected !== '' && $key['client_email'] !== $expected) {
            throw new GoogleError("The key at $path belongs to {$key['client_email']}, not to $expected.");
        }

        return $key;
    }

    public function fetcher(string $scope): FetchAuthTokenInterface
    {
        self::requirePackages();

        return new ServiceAccountCredentials($scope, $this->key());
    }

    /** The site runs without the Google packages; only these reports need them. */
    public static function requirePackages(string $class = ServiceAccountCredentials::class): void
    {
        if (! class_exists($class)) {
            throw new GoogleError('The Google packages are not installed. Run: composer install --no-dev --optimize-autoloader');
        }
    }

    /** An API's own message, shortened and with anything token-shaped removed. */
    public static function clean(string $message): string
    {
        $message = preg_replace(['/ya29\.[\w.\-]+/', '/eyJ[\w\-]+\.[\w\-]+\.[\w\-]+/', '/-----BEGIN[\s\S]*/'], '[removed]', $message);

        return mb_strimwidth(trim((string) $message), 0, 600, '...');
    }

    private static function inside(string $file, string $folder): bool
    {
        $normal = fn (string $path) => rtrim(str_replace('\\', '/', PHP_OS_FAMILY === 'Windows' ? strtolower($path) : $path), '/') . '/';

        return $folder !== '' && str_starts_with($normal($file), $normal($folder));
    }
}
