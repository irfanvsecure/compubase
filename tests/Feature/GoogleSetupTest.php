<?php

namespace Tests\Feature;

use App\Google\Credentials;
use App\Google\GoogleError;
use Tests\TestCase;

class GoogleSetupTest extends TestCase
{
    private const ACCOUNT = 'storagekeys-analytics@astral-trees-424608-a0.iam.gserviceaccount.com';

    private array $files = [];

    protected function tearDown(): void
    {
        array_map(fn ($file) => @unlink($file), $this->files);
        parent::tearDown();
    }

    private function keyFile(array $key, ?string $folder = null): string
    {
        $path = ($folder ?? sys_get_temp_dir()) . '/test-key-' . bin2hex(random_bytes(6)) . '-google.json';
        file_put_contents($path, json_encode($key));
        config(['services.google.credentials' => $path]);

        return $this->files[] = $path;
    }

    /** Shaped like a key, with nothing secret in it. */
    private function key(string $email = self::ACCOUNT): array
    {
        return ['type' => 'service_account', 'client_email' => $email, 'private_key' => 'not-a-real-key'];
    }

    private function refusal(): string
    {
        try {
            (new Credentials)->key();
        } catch (GoogleError $e) {
            return $e->getMessage();
        }
        $this->fail('The key should have been refused.');
    }

    public function test_the_expected_key_is_accepted(): void
    {
        $this->keyFile($this->key());
        $this->assertSame(self::ACCOUNT, (new Credentials)->key()['client_email']);
    }

    public function test_unusable_keys_are_refused(): void
    {
        config(['services.google.credentials' => null]);
        $this->assertStringContainsString('is not set', $this->refusal());

        config(['services.google.credentials' => sys_get_temp_dir() . '/no-such-google.json']);
        $this->assertStringContainsString('No key file', $this->refusal());

        $this->keyFile(['type' => 'authorized_user']);
        $this->assertStringContainsString('not a service account', $this->refusal());

        $this->keyFile($this->key('someone@else.iam.gserviceaccount.com'));
        $this->assertStringContainsString('not to ' . self::ACCOUNT, $this->refusal());
        $this->assertStringNotContainsString('not-a-real-key', $this->refusal());

        $this->keyFile($this->key(), storage_path('framework'));
        $this->assertStringContainsString('inside the project', $this->refusal());
    }

    public function test_the_check_command_fails_without_setup_and_prints_no_key(): void
    {
        $this->keyFile($this->key('someone@else.iam.gserviceaccount.com'));
        $this->artisan('google:test')
            ->expectsOutputToContain('belongs to someone@else')
            ->doesntExpectOutputToContain('not-a-real-key')
            ->assertFailed();
    }

    public function test_error_text_loses_anything_token_shaped(): void
    {
        $clean = Credentials::clean('bad ya29.abc-DEF_1 and eyJhbG.eyJpc3.c2ln then -----BEGIN PRIVATE KEY----- xyz');
        $this->assertSame('bad [removed] and [removed] then [removed]', $clean);
    }

}
