<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private function post_image(UploadedFile $file)
    {
        $user = $this->makeUser();
        $category = $this->makeCategory();

        return $this->actingAs($user)->post('/api/v1/listings', $this->listingPayload($category->id) + ['image' => $file], ['Accept' => 'application/json']);
    }

    public function test_a_text_file_renamed_to_jpg_is_rejected(): void
    {
        Storage::fake('public');

        // A real file on disk: its type is read from the CONTENT (a faked file would report image/jpeg from its name).
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, '<?php echo "pwned"; ?>');

        $this->post_image(new UploadedFile($path, 'evil.jpg', null, null, true))
            ->assertStatus(422)->assertJsonValidationErrors('image');

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_php_and_svg_files_are_rejected_even_with_an_image_mime_type(): void
    {
        Storage::fake('public');

        $this->post_image(UploadedFile::fake()->createWithContent('shell.php', '<?php system($_GET["c"]);'))->assertStatus(422);
        $this->post_image(UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'))->assertStatus(422);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_file_over_2_mb_is_rejected(): void
    {
        Storage::fake('public');

        $big = UploadedFile::fake()->createWithContent('big.png', base64_decode(self::PNG) . str_repeat('A', 3 * 1024 * 1024));
        $this->post_image($big)->assertStatus(422)->assertJsonValidationErrors('image');
    }

    public function test_a_real_png_is_accepted_and_stored_under_a_random_name(): void
    {
        Storage::fake('public');

        $this->post_image(UploadedFile::fake()->createWithContent('../../holiday photo.png', base64_decode(self::PNG)))->assertCreated();

        $files = Storage::disk('public')->allFiles();
        $this->assertCount(1, $files);
        $this->assertStringStartsWith('listings/', $files[0]);
        $this->assertStringNotContainsString('holiday', $files[0]);   // the user's file name is never reused
        $this->assertStringNotContainsString('..', $files[0]);
    }
}
