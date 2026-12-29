<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChatAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private Listing $listing;

    private string $start;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->listing = Listing::whereSeedKey('books')->firstOrFail();
        $this->start = '/api/listings/'.$this->listing->id.'/conversations';
        $this->actingAs(User::whereDemoRole('student')->firstOrFail(), 'web');
    }

    public function test_private_photo_and_text_files_are_scoped_to_the_chat(): void
    {
        $photo = UploadedFile::fake()->image('camera.jpg', 2400, 1200);
        $chat = $this->postJson($this->start, ['attachment' => $photo])
            ->assertOk()->assertJsonPath('last_message', 'Photo')->json('id');
        $messages = "/api/conversations/$chat/messages";
        $id = $this->getJson($messages)->assertOk()->assertJsonMissingPath('0.attachment_path')
            ->assertJsonPath('0.attachment.name', 'camera.webp')->assertJsonPath('0.attachment.type', 'photo')->json('0.id');
        $url = "$messages/$id/attachment";
        auth()->forgetGuards();
        $this->actingAs($this->listing->owner, 'web');
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertSame([2048, 1024, IMAGETYPE_WEBP], array_slice(getimagesizefromstring($response->streamedContent()), 0, 3));

        $text = "Meet by the library\nសួស្តី";
        $reply = $this->postJson($messages, ['attachment' => UploadedFile::fake()->createWithContent('notes.txt', $text)])
            ->assertCreated()->assertJsonMissingPath('attachment_path')->assertJsonPath('attachment.name', 'notes.txt')
            ->assertJsonPath('attachment.size', strlen($text))->json('id');
        $download = "$messages/$reply/attachment";
        $this->assertSame($text, $this->get($download)->assertDownload('notes.txt')->streamedContent());
        $this->get("$messages/$reply/voice")->assertNotFound();
        auth()->forgetGuards();
        $this->actingAs(User::whereDemoRole('admin')->firstOrFail(), 'web');
        $this->getJson($url)->assertForbidden();
        $this->getJson($download)->assertForbidden();
        $other = $this->postJson($this->start, ['body' => 'Hi'])->assertOk()->json('id');
        $this->getJson("/api/conversations/$other/messages/$reply/attachment")->assertNotFound();
    }

    public function test_disallowed_and_disguised_files_never_reach_storage(): void
    {
        $zip = "PK\x03\x04\0\0archive";
        $png = UploadedFile::fake()->image('a.png')->get();
        foreach ([
            ['archive.zip', $zip], ['archive.txt', $zip], ['archive.jpg', $zip],
            ['fake.png', 'not a photo'], ['wrong.jpg', $png], ['bad.png', substr($png, 0, 35)],
            ['extra.png', $png.$zip], ['app.exe', 'text'], ['app.exe.txt', 'text'],
            ['script.svg', '<svg/>'], ['script.txt', '<script>alert(1)</script>'],
            ['page.txt', '<?php echo 1;'], ['data.txt', "a\0b"], ['empty.txt', ''],
            ['big.txt', str_repeat('x', 262145)],
        ] as [$name, $bytes]) {
            $this->postJson($this->start, ['attachment' => UploadedFile::fake()->createWithContent($name, $bytes)])
                ->assertUnprocessable()->assertJsonValidationErrors('attachment');
        }
        $file = UploadedFile::fake()->image('pic.png');
        $this->postJson($this->start, ['attachment' => $file->size(5121)])->assertUnprocessable();
        $this->postJson($this->start, ['attachment' => [$file]])->assertUnprocessable();
        $this->postJson($this->start, ['attachment' => UploadedFile::fake()->image('pic.png'), 'voice' => $file])->assertUnprocessable();
        $this->assertDatabaseCount('messages', 0);
        $this->assertEmpty(Storage::allFiles('attachments'));
    }

    public function test_only_reencoded_pixels_are_available_for_download(): void
    {
        $jpeg = UploadedFile::fake()->image('photo.jpeg')->get();
        $comment = 'Private camera location';
        $jpeg = substr($jpeg, 0, 2)."\xff\xfe".pack('n', strlen($comment) + 2).$comment.substr($jpeg, 2);
        $chat = $this->postJson($this->start, ['attachment' => UploadedFile::fake()->createWithContent('photo.jpeg', $jpeg)])
            ->assertOk()->json('id');
        $messages = "/api/conversations/$chat/messages";
        $id = $this->getJson($messages)->json('0.id');
        $download = $this->get("$messages/$id/attachment?download=1")->assertDownload('photo.webp');
        $this->assertStringNotContainsString($comment, $download->streamedContent());
        $this->postJson($messages, ['attachment' => UploadedFile::fake()->image('notes.webp')])
            ->assertCreated()->assertJsonPath('attachment.type', 'photo');
        $this->assertCount(2, Storage::allFiles('attachments'));
    }

    public function test_blocked_sends_leave_no_private_attachment(): void
    {
        $this->putJson('/api/blocks/'.$this->listing->owner_id)->assertNoContent();
        $this->postJson($this->start, ['attachment' => UploadedFile::fake()->image('pic.png')])->assertForbidden();
        $this->assertEmpty(Storage::allFiles('attachments'));
        $this->assertDatabaseCount('messages', 0);
    }
}
