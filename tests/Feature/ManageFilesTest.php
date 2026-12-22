<?php

namespace Tests\Feature;

use App\Models\StoredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ManageFilesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    private function storedFile(array $attributes = []): StoredFile
    {
        $path = 'test/'.uniqid().'.pdf';
        Storage::disk('uploads')->put($path, '%PDF-1.4 test');

        return StoredFile::create(array_merge([
            'original_name' => 'report.pdf',
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size' => 13,
            'expires_at' => now()->addDay(),
        ], $attributes));
    }

    public function test_upload_page_loads(): void
    {
        $this->get(route('files.create'))
            ->assertOk()
            ->assertSee('Upload files')
            ->assertSee('name="csrf-token"', false);
    }

    public function test_list_page_shows_only_active_files(): void
    {
        $this->storedFile(['original_name' => 'active.pdf']);
        $this->storedFile(['original_name' => 'expired.pdf', 'expires_at' => now()->subMinute()]);
        $this->storedFile(['original_name' => 'deleted.pdf'])->delete();

        $this->get(route('files.index'))
            ->assertOk()
            ->assertSee('active.pdf')
            ->assertDontSee('expired.pdf')
            ->assertDontSee('deleted.pdf');
    }

    public function test_list_page_escapes_file_names(): void
    {
        $this->storedFile(['original_name' => '<script>alert(1)</script>.pdf']);

        $this->get(route('files.index'))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;.pdf', false);
    }

    public function test_download_is_an_attachment_with_the_original_name(): void
    {
        $file = $this->storedFile(['original_name' => 'Q3 report.pdf']);

        $response = $this->get(route('files.download', $file))->assertOk();

        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Q3 report.pdf', $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_expired_or_deleted_files_cannot_be_downloaded(): void
    {
        $expired = $this->storedFile(['expires_at' => now()->subSecond()]);
        $deleted = $this->storedFile();
        $deleted->delete();

        $this->get(route('files.download', $expired))->assertNotFound();
        $this->get(route('files.download', $deleted))->assertNotFound();
    }

    public function test_unknown_or_malformed_ids_return_404(): void
    {
        $this->get('/files/01JZZZZZZZZZZZZZZZZZZZZZZZ/download')->assertNotFound();
        $this->get('/files/..%2F..%2F.env/download')->assertNotFound();
    }
}
