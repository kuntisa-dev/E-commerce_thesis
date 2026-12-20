<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VoiceMessageTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private Listing $books;

    private string $start;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->student = User::whereDemoRole('student')->firstOrFail();
        $this->books = Listing::whereSeedKey('books')->firstOrFail();
        $this->start = '/api/listings/'.$this->books->id.'/conversations';
        $this->actingAs($this->student, 'web');
    }

    private function wav(int $milliseconds = 1200): string
    {
        $bytes = $milliseconds * 32;

        return 'RIFF'.pack('V', 36 + $bytes).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16)
            .'data'.pack('V', $bytes).str_repeat("\x00\x20", $bytes / 2);
    }

    private function file(?string $content = null): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('clip.wav', $content ?? $this->wav());
    }

    public function test_a_voice_can_open_a_chat_and_only_the_participants_can_listen_and_reply(): void
    {
        $id = $this->postJson($this->start, ['voice' => $this->file()])
            ->assertOk()->assertJsonPath('last_message', 'Voice message')->json('id');
        $path = "/api/conversations/$id/messages";
        $first = $this->getJson($path)->assertOk()
            ->assertJsonPath('0.voice_ms', 1200)
            ->assertJsonCount(40, '0.voice_peaks')
            ->assertJsonMissingPath('0.voice_path')->json('0.id');
        $url = "$path/$first/voice";
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'audio/wav');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertSame($this->wav(), $response->streamedContent());
        auth()->forgetGuards();
        $this->actingAs($this->books->owner, 'web');
        $this->get($url)->assertOk();
        $this->postJson($path, ['voice' => $this->file($this->wav(60000))])
            ->assertCreated()->assertJsonPath('sender_id', $this->books->owner_id)->assertJsonPath('voice_ms', 60000)->assertJsonMissingPath('voice_path');
        $this->getJson('/api/conversations')->assertJsonPath('0.last_message', 'Voice message');
        $text = $this->postJson($path, ['body' => 'Thanks'])->assertCreated()->json('id');
        $this->get("$path/$text/voice")->assertNotFound();

        auth()->forgetGuards();
        $this->actingAs(User::whereDemoRole('admin')->firstOrFail(), 'web');
        $this->getJson($url)->assertForbidden();
        $this->postJson($path, ['voice' => $this->file()])->assertForbidden();
        $another = $this->postJson($this->start, ['body' => 'Hi'])->assertOk()->json('id');
        $this->getJson("/api/conversations/$another/messages/$first/voice")->assertNotFound();
        $this->assertCount(2, Storage::allFiles('voices'));
    }

    public function test_an_invalid_or_mixed_recording_cannot_create_a_message_or_leave_a_file(): void
    {
        $before = Conversation::count();
        foreach ([
            ['voice' => $this->file('not audio')],
            ['voice' => $this->file($this->wav().'extra')],
            ['voice' => $this->file(str_replace('WAVE', 'JUNK', $this->wav()))],
            ['voice' => $this->file($this->wav(60001))],
            ['voice' => $this->file($this->wav(0))],
            ['voice' => $this->file(), 'body' => 'text'],
            ['voice' => 'path.wav'],
        ] as $payload) {
            $this->postJson($this->start, $payload)->assertUnprocessable();
        }
        $this->assertSame($before, Conversation::count());
        $this->assertEmpty(Storage::allFiles('voices'));
    }

    public function test_blocking_prevents_voice_uploads_in_either_direction_and_preserves_history(): void
    {
        $id = $this->postJson($this->start, ['voice' => $this->file()])->assertOk()->json('id');
        $path = "/api/conversations/$id/messages";
        $message = Message::whereConversationId($id)->firstOrFail();
        $this->putJson('/api/blocks/'.$this->books->owner_id)->assertSuccessful();
        $this->postJson($path, ['voice' => $this->file()])->assertForbidden();
        auth()->forgetGuards();
        $this->actingAs($this->books->owner, 'web');
        $this->postJson($path, ['voice' => $this->file()])->assertForbidden();
        $this->get("$path/$message->id/voice")->assertOk();
        $this->assertCount(1, Storage::allFiles('voices'));
    }
}
