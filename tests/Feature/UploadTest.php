<?php

namespace Tests\Feature;

use App\Models\StoredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    /** A real file from tests/fixtures, uploaded under any name we like. */
    private function fixture(string $fixture, ?string $as = null): UploadedFile
    {
        return new UploadedFile(base_path("tests/fixtures/{$fixture}"), $as ?? $fixture, null, null, true);
    }

    /**
     * A real temp file with the given bytes. Unlike UploadedFile::fake(), whose MIME type comes
     * from the file name, this goes through finfo, exactly like a real upload.
     */
    private function realFile(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function upload(UploadedFile $file)
    {
        return $this->postJson(route('files.store'), ['file' => $file]);
    }

    public function test_uploads_a_pdf(): void
    {
        $this->freezeSecond();

        $response = $this->upload($this->fixture('sample.pdf', 'Contract 2026.pdf'))
            ->assertCreated()
            ->assertJsonPath('file.name', 'Contract 2026.pdf')
            ->assertJsonPath('file.mime_type', 'application/pdf');

        $file = StoredFile::findOrFail($response->json('file.id'));

        // Stored under a random name on the private disk; the user's name is metadata only.
        Storage::disk('uploads')->assertExists($file->path);
        $this->assertStringNotContainsString('Contract', $file->path);
        $this->assertStringEndsWith('.pdf', $file->path);
        $this->assertTrue($file->expires_at->equalTo(now()->addMinutes(1440)));
        $this->assertArrayNotHasKey('path', $response->json('file'));
    }

    public function test_uploads_a_docx(): void
    {
        $this->upload($this->fixture('sample.docx'))
            ->assertCreated()
            ->assertJsonPath('file.mime_type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $this->assertDatabaseCount('stored_files', 1);
    }

    public function test_rejects_a_wrong_file_type(): void
    {
        $this->upload($this->realFile('notes.txt', 'just some text'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'Only PDF and DOCX files are allowed.']);

        $this->assertDatabaseCount('stored_files', 0);
    }

    public function test_rejects_an_exe_renamed_to_pdf(): void
    {
        // A Windows executable header ("MZ ... PE") with a .pdf name: content decides, not the name.
        $exe = 'MZ'.str_repeat("\0", 58).pack('V', 64).'PE'."\0\0".str_repeat("\0", 400);

        $this->upload($this->realFile('invoice.pdf', $exe))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'Only PDF and DOCX files are allowed.']);

        $this->assertDatabaseCount('stored_files', 0);
        $this->assertEmpty(Storage::disk('uploads')->allFiles());
    }

    public function test_rejects_a_pdf_renamed_to_docx(): void
    {
        $this->upload($this->fixture('sample.pdf', 'report.docx'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'The file extension does not match its content.']);
    }

    public function test_rejects_a_file_over_10_mb(): void
    {
        $this->upload(UploadedFile::fake()->create('big.pdf', 10 * 1024 + 1, 'application/pdf'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'The file is larger than 10 MB.']);
    }

    public function test_accepts_a_file_of_exactly_10_mb(): void
    {
        $this->upload(UploadedFile::fake()->create('limit.pdf', 10 * 1024, 'application/pdf'))
            ->assertCreated();
    }

    public function test_requires_a_file(): void
    {
        $this->postJson(route('files.store'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'Choose a file to upload.']);
    }

    public function test_strips_path_parts_from_the_original_name(): void
    {
        $this->upload($this->fixture('sample.pdf', '../../etc/passwd.pdf'))
            ->assertCreated()
            ->assertJsonPath('file.name', 'passwd.pdf');
    }
}
