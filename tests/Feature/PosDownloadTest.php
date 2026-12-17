<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PosDownloadTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = storage_path('framework/testing-public-'.uniqid());
        File::ensureDirectoryExists($this->directory.'/downloads/pos');
        $this->app->usePublicPath($this->directory);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    private function publish(string $manifest, string $version): void
    {
        $file = "Bookli-POS-Setup-$version-x64.exe";
        file_put_contents($this->directory."/downloads/pos/$file", 'installer');
        file_put_contents($this->directory."/downloads/pos/$manifest",
            json_encode(['version' => $version, 'file' => $file, 'sha256' => str_repeat('A', 64), 'size' => 9]));
    }

    public function test_download_offers_the_chosen_version_not_the_update(): void
    {
        $this->publish('latest.json', '1.0.2.0');
        $this->publish('download.json', '1.0.0.0');

        $this->get('/download/pos')->assertRedirect('/downloads/pos/Bookli-POS-Setup-1.0.0.0-x64.exe');
        $this->get('/')->assertOk()->assertSee('1.0.0.0')->assertSee(route('pos.download'), false);
    }

    public function test_download_falls_back_to_latest_release(): void
    {
        $this->publish('latest.json', '1.0.2.0');

        $this->get('/download/pos')->assertRedirect('/downloads/pos/Bookli-POS-Setup-1.0.2.0-x64.exe');
    }

    public function test_missing_or_unsafe_release_is_not_offered(): void
    {
        $this->get('/download/pos')->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee(route('pos.download'), false);

        file_put_contents($this->directory.'/downloads/pos/latest.json',
            json_encode(['version' => '1.0.2.0', 'file' => '../../.env', 'size' => 1]));
        $this->get('/download/pos')->assertNotFound();
    }
}
