<?php

namespace Tests\Feature;

use App\Events\Activity;
use App\Filament\Pages\Cases;
use App\Models\User;
use App\Services\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
    }

    private function login(string $role = 'student'): int
    {
        Auth::forgetGuards();
        Auth::shouldUse('web');

        return $this->postJson('/api/demo-login', ['role' => $role])->assertOk()->json('id');
    }

    private function sale(): array
    {
        return [
            'title' => 'Red headphones', 'type' => 'sale', 'price' => 55, 'currency' => 'USD',
            'category' => 'Electronics', 'location' => 'Room G_102',
            'description' => 'Gently used', 'condition' => 'Like new',
        ];
    }

    private function offer(int $quantity): int
    {
        $this->login('staff');

        return $this->postJson('/api/listings', [
            'title' => 'Extra textbooks', 'type' => 'donation', 'quantity' => $quantity,
            'category' => 'Books', 'location' => 'DCS Room', 'description' => 'Paperbacks',
            'condition' => 'Fair', 'collection_times' => 'Noon', 'instructions' => 'Ask the librarian.',
        ])->assertCreated()->json('id');
    }

    public function test_browse_uses_a_small_private_cover_without_replacing_the_original(): void
    {
        $this->login();
        $result = $this->post('/api/listings', $this->sale() + ['photos' => [UploadedFile::fake()->image('phone.jpg', 1600, 1200)]])->assertCreated();
        $id = $result->json('id');
        $original = $result->json('photos.0');
        $preview = $this->getJson('/api/listings?q=red+headphones')->assertOk()->json('0.photos.0');
        $this->assertNotSame($original, $preview);
        $small = $this->get($preview)->assertOk()->assertHeaderContains('Cache-Control', 'no-store')->streamedContent();
        $large = $this->get($original)->assertOk()->streamedContent();
        $this->assertSame([640, 480], array_slice(getimagesizefromstring($small), 0, 2));
        $this->assertSame([1600, 1200], array_slice(getimagesizefromstring($large), 0, 2));
        $this->assertLessThan(strlen($large), strlen($small));
        $this->getJson("/api/listings/$id")->assertJsonPath('photos.0', $original);
        $this->postJson('/api/logout')->assertSuccessful();
        Auth::forgetGuards();
        $this->get($preview)->assertUnauthorized();
        $this->login();
        $this->post("/api/listings/$id", ['_method' => 'PATCH', 'photos' => [UploadedFile::fake()->image('small.jpg')]])->assertOk();
        $this->get($preview)->assertNotFound();
        $this->assertCount(1, Storage::allFiles('listings'));
    }

    public function test_visitors_cannot_browse_or_fetch_a_photo_after_logout(): void
    {
        $this->getJson('/api/session')->assertExactJson(['user' => null, 'demo' => true, 'category_suggestions' => false]);
        $this->getJson('/api/listings')->assertUnauthorized();
        $this->login();
        $result = $this->post('/api/listings', $this->sale() + ['photos' => [UploadedFile::fake()->image('cover.jpg')]]);
        $photo = $result->assertCreated()->json('photos.0');
        $this->get($photo)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeaderContains('Cache-Control', 'no-store');
        $this->postJson('/api/logout')->assertSuccessful();
        Auth::forgetGuards();
        $this->get($photo)->assertUnauthorized();
        $this->getJson('/api/listings/'.$result->json('id'))->assertUnauthorized();
    }

    public function test_only_verified_active_seed_identities_can_login_or_use_existing_sessions(): void
    {
        $this->postJson('/api/demo-login', ['role' => 'intruder'])->assertUnprocessable();
        $id = $this->login();
        $this->getJson('/api/session')->assertJsonPath('user.role', 'student')->assertJsonPath('user.panel_access', false);
        $this->assertSame($id, $this->login());
        $member = User::findOrFail($id);
        $member->update(['verified_at' => null]);
        $this->actingAs($member, 'web')->getJson('/api/listings')->assertForbidden();
        $this->postJson('/api/demo-login', ['role' => 'student'])->assertForbidden();
        $member->update(['verified_at' => now(), 'suspended_at' => now()]);
        $this->actingAs($member, 'web')->getJson('/api/options')->assertForbidden();
        $this->postJson('/api/demo-login', ['role' => 'student'])->assertForbidden();
    }

    public function test_demo_signin_is_disabled_outside_local_and_testing(): void
    {
        $this->app['env'] = 'production';
        $this->getJson('/api/session')->assertJsonPath('demo', false);
        $this->withSession(['_token' => 'testing'])->postJson('/api/demo-login', ['_token' => 'testing', 'role' => 'admin'])->assertNotFound();
    }

    public function test_listing_rejects_missing_or_invalid_values_and_unsafe_photos(): void
    {
        $this->login();
        foreach ([null, 0, -10, 1.001] as $price) {
            $this->postJson('/api/listings', ['price' => $price] + $this->sale())->assertUnprocessable()->assertJsonValidationErrors('price');
        }
        $this->postJson('/api/listings', ['currency' => 'INVALID'] + $this->sale())->assertUnprocessable();
        foreach ([0, 1.5] as $quantity) {
            $this->postJson('/api/listings', ['type' => 'donation', 'quantity' => $quantity] + $this->sale())->assertUnprocessable()->assertJsonValidationErrors('quantity');
        }
        foreach ([UploadedFile::fake()->create('attack.svg', 2, 'image/svg+xml'), UploadedFile::fake()->image('huge.jpg')->size(5200)] as $image) {
            $this->post('/api/listings', $this->sale() + ['photos' => [$image]], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('photos.0');
        }
    }

    public function test_only_owner_can_edit_set_status_and_withdraw_a_listing(): void
    {
        $this->login('lecturer');
        $id = $this->postJson('/api/listings', $this->sale())->assertCreated()->json('id');
        $path = "/api/listings/$id";
        $this->login();
        $this->patchJson($path, ['title' => 'Stolen'])->assertForbidden();
        $this->deleteJson($path)->assertForbidden();
        $this->patchJson("$path/status", ['status' => 'sold'])->assertForbidden();
        $this->login('lecturer');
        $this->post($path, ['_method' => 'PATCH', 'title' => 'Blue headphones', 'photos' => [UploadedFile::fake()->image('blue.png')]])->assertOk()->assertJsonPath('title', 'Blue headphones')->assertJsonCount(1, 'photos');
        foreach (['reserved', 'available', 'sold'] as $status) {
            $this->patchJson("$path/status", compact('status'))->assertOk()->assertJsonPath('status', $status);
        }
        $this->getJson('/api/listings')->assertJsonMissing(['id' => $id, 'title' => 'Blue headphones']);
        $this->getJson('/api/listings?scope=mine')->assertJsonFragment(['title' => 'Blue headphones']);
        $this->deleteJson($path)->assertSuccessful();
        $this->patchJson("$path/status", ['status' => 'available'])->assertUnprocessable();
    }

    public function test_search_price_sort_and_saves_are_scoped_to_a_member(): void
    {
        $this->login();
        $this->getJson('/api/options')->assertJsonFragment(['DCS Room'])->assertJsonFragment(['Books']);
        $laptop = $this->getJson('/api/listings?q=laptop&category=Electronics&type=sale&condition=Good&location=Room%20G_102&min_price=450&max_price=450')
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.owner.role', 'lecturer')->assertJsonPath('0.price', 450)->json('0.id');
        $this->getJson('/api/listings?q=laptop&max_price=449')->assertJsonCount(0);
        $this->getJson('/api/listings?q=Python&type=donation')->assertJsonPath('0.available_quantity', 3)->assertJsonPath('0.price', null);
        $this->postJson('/api/listings', ['title' => 'More expensive laptop', 'price' => 600] + $this->sale())->assertCreated();
        $this->getJson('/api/listings?q=laptop&sort=price_asc')->assertJsonPath('0.price', 450);
        $this->getJson('/api/listings?q=laptop&sort=price_desc')->assertJsonPath('0.price', 600);
        $this->postJson("/api/listings/$laptop/favorite")->assertSuccessful();
        $this->getJson('/api/listings?scope=saved')->assertJsonCount(1)->assertJsonPath('0.saved', true);
        $this->login('staff');
        $this->getJson('/api/listings?scope=saved')->assertJsonCount(0);
        $this->login();
        $this->deleteJson("/api/listings/$laptop/favorite")->assertSuccessful();
        $this->getJson('/api/listings?scope=saved')->assertJsonCount(0);
    }

    public function test_last_copy_is_exclusive_cancellation_releases_it_and_collection_completes_listing(): void
    {
        $id = $this->offer(1);
        $path = "/api/listings/$id";
        $this->postJson("$path/requests")->assertUnprocessable();
        $this->patchJson("$path/status", ['status' => 'sold'])->assertUnprocessable();
        $this->login();
        $a = $this->postJson("$path/requests")->assertCreated()->assertJsonPath('status', 'pending')->json('id');
        $this->postJson("$path/requests")->assertUnprocessable();
        $this->patchJson("/api/requests/$a", ['action' => 'approve'])->assertForbidden();
        $this->login('lecturer');
        $b = $this->postJson("$path/requests")->assertCreated()->json('id');
        $this->login('staff');
        $this->patchJson("/api/requests/$a", ['action' => 'approve'])->assertOk()->assertJsonPath('listing.available_quantity', 0);
        $this->patchJson("/api/requests/$b", ['action' => 'approve'])->assertUnprocessable();
        $this->login('admin');
        $this->postJson("$path/requests")->assertUnprocessable();
        $this->getJson($path)->assertJsonPath('instructions', null);
        $this->getJson('/api/requests')->assertJsonCount(0);
        $this->login();
        $this->getJson('/api/notifications')->assertJsonPath('0.listing_id', $id);
        $this->getJson('/api/requests')->assertJsonPath('0.listing.instructions', 'Ask the librarian.');
        $this->patchJson("/api/requests/$a", ['action' => 'cancel'])->assertOk()->assertJsonPath('listing.available_quantity', 1);
        $this->getJson($path)->assertJsonPath('instructions', null);
        $this->login('staff');
        $this->patchJson("/api/requests/$b", ['action' => 'approve'])->assertOk();
        $this->patchJson("/api/requests/$b", ['action' => 'collect'])->assertOk()->assertJsonPath('listing.status', 'completed');
        $this->getJson('/api/listings')->assertJsonMissing(['title' => 'Extra textbooks']);
        $this->login('lecturer');
        $this->patchJson("/api/requests/$b", ['action' => 'cancel'])->assertUnprocessable();
    }

    public function test_donor_can_release_a_suspended_requesters_copy_without_withdrawing_the_listing(): void
    {
        $id = $this->offer(1);
        $student = $this->login();
        $request = $this->postJson("/api/listings/$id/requests")->assertCreated()->json('id');
        $this->login('staff');
        $this->patchJson("/api/requests/$request", ['action' => 'approve'])->assertOk();

        $this->login('admin');
        Membership::suspend(auth()->user(), User::findOrFail($student), true, 'Pending review');
        $this->login('staff');
        $this->getJson("/api/listings/$id")->assertJsonPath('available_quantity', 0);
        $this->patchJson("/api/requests/$request", ['action' => 'cancel'])->assertOk()
            ->assertJsonPath('status', 'cancelled')->assertJsonPath('listing.status', 'available')
            ->assertJsonPath('listing.available_quantity', 1);
        $this->getJson('/api/notifications')->assertJsonCount(4);

        $this->login('lecturer');
        $this->postJson("/api/listings/$id/requests")->assertCreated();
        $this->login('admin');
        Membership::suspend(auth()->user(), User::findOrFail($student), false, 'Review completed');
        $this->login();
        $this->getJson('/api/notifications')->assertJsonCount(3)->assertJsonPath('0.listing_id', $id)
            ->assertJsonPath('0.body', fn ($body) => str_contains($body, 'cancelled'));
        $this->getJson("/api/listings/$id")->assertJsonPath('instructions', null);
    }

    public function test_donor_can_cancel_only_approved_reservations_and_outsiders_cannot_cancel(): void
    {
        $id = $this->offer(1);
        $this->login();
        $request = $this->postJson("/api/listings/$id/requests")->assertCreated()->json('id');
        $path = "/api/requests/$request";
        $this->login('staff');
        $this->patchJson($path, ['action' => 'cancel'])->assertForbidden();
        $this->patchJson($path, ['action' => 'approve'])->assertOk();
        $this->login('lecturer');
        $this->patchJson($path, ['action' => 'cancel'])->assertForbidden();
        $this->login('staff');
        $this->patchJson($path, ['action' => 'cancel'])->assertOk()->assertJsonPath('listing.available_quantity', 1);

        $this->login();
        $pending = $this->postJson("/api/listings/$id/requests")->assertCreated()->json('id');
        $this->patchJson("/api/requests/$pending", ['action' => 'cancel'])->assertOk()->assertJsonPath('status', 'cancelled');
        $this->login('staff');
        $this->getJson('/api/notifications')->assertJsonPath('0.body', fn ($body) => str_contains($body, 'cancelled'));
    }

    public function test_declines_do_not_consume_copies_and_allocated_stock_cannot_be_edited_away(): void
    {
        $id = $this->offer(3);
        foreach (['student', 'lecturer', 'admin'] as $role) {
            $this->login($role);
            $requests[$role] = $this->postJson("/api/listings/$id/requests")->assertCreated()->json('id');
        }
        $this->login('staff');
        $this->patchJson('/api/requests/'.$requests['student'], ['action' => 'decline'])->assertOk()->assertJsonPath('listing.available_quantity', 3);
        $this->patchJson('/api/requests/'.$requests['lecturer'], ['action' => 'approve'])->assertOk();
        $this->patchJson('/api/requests/'.$requests['lecturer'], ['action' => 'collect'])->assertOk();
        $this->patchJson('/api/requests/'.$requests['admin'], ['action' => 'approve'])->assertOk()->assertJsonPath('listing.available_quantity', 1);
        $this->patchJson("/api/listings/$id", ['quantity' => 1])->assertUnprocessable();
        $this->patchJson("/api/listings/$id", ['quantity' => 2])->assertOk()->assertJsonPath('available_quantity', 0);
    }

    public function test_conversations_are_private_persistent_and_notify_only_the_recipient(): void
    {
        $student = $this->login();
        $id = $this->getJson('/api/listings?q=laptop')->assertOk()->json('0.id');
        $path = "/api/listings/$id/conversations";
        $chat = $this->postJson($path, ['body' => 'Still available?'])->assertSuccessful()->json('id');
        $history = "/api/conversations/$chat/messages";
        $this->postJson($path, ['body' => 'I can collect today.'])->assertJsonPath('id', $chat);
        $this->getJson('/api/notifications')->assertJsonCount(0);
        $this->login('staff');
        $this->getJson('/api/conversations')->assertJsonCount(0);
        $this->getJson($history)->assertForbidden();
        $this->postJson($history, ['body' => 'I should not be here'])->assertForbidden();
        $this->login('lecturer');
        $this->postJson($path, ['body' => 'Self'])->assertUnprocessable();
        $this->getJson('/api/notifications')->assertJsonCount(2)->assertJsonPath('0.read_at', null)->assertJsonPath('0.conversation_id', $chat);
        $this->postJson('/api/notifications/read')->assertSuccessful();
        $this->assertNotNull($this->getJson('/api/notifications')->json('0.read_at'));
        $this->postJson($history, ['body' => 'Meet at noon'])->assertCreated();
        $this->postJson('/api/logout')->assertSuccessful();
        $this->login();
        $this->getJson('/api/conversations')->assertJsonCount(1)->assertJsonPath('0.last_message', 'Meet at noon');
        $this->getJson($history)->assertJsonCount(3)->assertJsonPath('0.sender_id', $student)->assertJsonPath('2.body', 'Meet at noon');
    }

    public function test_broadcasts_require_a_current_member_and_chat_participation(): void
    {
        $member = $this->login();
        $id = $this->getJson('/api/listings?q=laptop')->assertOk()->json('0.id');
        $chat = $this->postJson("/api/listings/$id/conversations", ['body' => 'Hello'])->json('id');
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'test', 'broadcasting.connections.reverb.secret' => 'fixture', 'broadcasting.connections.reverb.app_id' => '1', 'broadcasting.connections.reverb.options.host' => '127.0.0.1']);
        require base_path('routes/channels.php');
        $subscribe = fn ($channel) => $this->postJson('/api/broadcasting/auth', ['channel_name' => 'private-'.$channel, 'socket_id' => '123.456']);
        $subscribe("members.$member")->assertOk()->assertJsonStructure(['auth'])->assertJsonPath('channel_data', json_encode(['user_id' => (string) $member]));
        $subscribe("conversations.$chat")->assertOk();
        $this->login('staff');
        $subscribe("members.$member")->assertForbidden();
        $subscribe("conversations.$chat")->assertForbidden();
        $student = User::findOrFail($member);
        $student->update(['suspended_at' => now()]);
        $this->actingAs($student, 'web');
        $subscribe("members.$member")->assertForbidden();
    }

    public function test_moderation_requires_operator_access_is_audited_and_removal_is_enforced(): void
    {
        $student = $this->login();
        $laptop = $this->getJson('/api/listings?q=laptop')->assertOk()->json('0');
        $report = $this->postJson('/api/reports', ['target_type' => 'listing', 'target_id' => $laptop['id'], 'reason' => 'False price'])->assertCreated()->json('id');
        $this->postJson('/api/reports', ['target_type' => 'user', 'target_id' => $laptop['owner']['id'], 'reason' => 'Abusive contact'])->assertCreated();
        $this->get('/admin')->assertForbidden();
        $admin = $this->login('admin');
        $this->get('/admin/cases')->assertOk()->assertSee('False price')->assertSee('Abusive contact');
        Livewire::test(Cases::class)->set("reasons.$report", 'Inaccurate details')->call('decide', 'remove', $report)->assertHasNoErrors();
        Membership::suspend(auth()->user(), User::findOrFail($student), true, 'Pending review');
        $this->assertDatabaseHas('moderation_actions', ['action' => 'remove', 'admin_id' => $admin, 'listing_id' => $laptop['id']]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'users.suspend', 'actor_id' => $admin, 'target' => 'User #'.$student]);
        $this->login('lecturer');
        $this->getJson('/api/listings?q=laptop')->assertJsonCount(0);
        $this->patchJson('/api/listings/'.$laptop['id'].'/status', ['status' => 'available'])->assertUnprocessable();
        $this->postJson('/api/demo-login', ['role' => 'student'])->assertForbidden();
    }

    public function test_withdrawing_a_donation_cancels_reservations_and_pending_requests(): void
    {
        $id = $this->offer(2);
        $this->login();
        $a = $this->postJson("/api/listings/$id/requests")->assertCreated()->json('id');
        $this->login('lecturer');
        $this->postJson("/api/listings/$id/requests")->assertCreated();
        $this->login('staff');
        $this->patchJson("/api/requests/$a", ['action' => 'approve'])->assertSuccessful();
        $this->deleteJson("/api/listings/$id")->assertSuccessful();
        $this->getJson('/api/requests')->assertJsonPath('0.status', 'cancelled')->assertJsonPath('1.status', 'cancelled');
        $this->login();
        $this->getJson('/api/requests')->assertJsonPath('0.listing.instructions', null);
        $this->getJson('/api/notifications')->assertJsonPath('0.listing_id', $id);
    }

    public function test_member_activity_contains_no_content_and_only_dispatches_after_commit(): void
    {
        $this->login();
        $laptop = $this->getJson('/api/listings?q=laptop')->assertOk()->json('0');
        $recipient = $laptop['owner']['id'];
        $sent = [];
        Event::listen(Activity::class, function ($activity) use (&$sent) {
            $sent[$activity->broadcastOn()->name] = $activity->broadcastWith();
        });
        DB::beginTransaction();
        $this->postJson('/api/listings/'.$laptop['id'].'/conversations', ['body' => 'Testing'])->assertSuccessful();
        $this->assertSame([], $sent);
        DB::commit();
        $this->assertSame(["private-members.$recipient" => []], $sent);
    }

    public function test_admin_can_review_reports_and_reactivate_a_member_with_an_audit_record(): void
    {
        $student = $this->login();
        $report = $this->postJson('/api/reports', ['target_type' => 'user', 'target_id' => User::whereDemoRole('staff')->value('id'), 'reason' => 'Review this member'])->assertCreated()->json('id');
        $admin = $this->login('admin');
        Livewire::test(Cases::class)->set("reasons.$report", 'Resolved')->call('decide', 'resolve', $report)->assertHasNoErrors()
            ->set('tab', 'listings')->assertSee('13-inch silver laptop');
        Membership::suspend(auth()->user(), User::findOrFail($student), true, 'Check membership');
        Membership::suspend(auth()->user(), User::findOrFail($student), false, 'Review completed');
        $this->get('/admin/users')->assertSee('Dara Sok');
        $this->assertDatabaseHas('moderation_actions', ['action' => 'review', 'report_id' => $report, 'admin_id' => $admin]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'users.reinstate', 'target' => 'User #'.$student, 'actor_id' => $admin]);
        $this->assertSame($student, $this->login());
    }

    public function test_pending_requesters_are_not_left_waiting_after_the_last_copy_is_collected(): void
    {
        $id = $this->offer(1);
        $this->login();
        $a = $this->postJson("/api/listings/$id/requests")->assertCreated()->json('id');
        $this->login('lecturer');
        $this->postJson("/api/listings/$id/requests")->assertCreated();
        $this->login('staff');
        $this->patchJson("/api/requests/$a", ['action' => 'approve'])->assertSuccessful();
        $this->patchJson("/api/requests/$a", ['action' => 'collect'])->assertSuccessful();
        $this->login('lecturer');
        $this->getJson('/api/requests')->assertJsonPath('0.status', 'declined');
        $this->getJson('/api/notifications')->assertJsonPath('0.listing_id', $id);
    }

    public function test_invalid_image_contents_are_rejected_before_storage(): void
    {
        $this->login();
        $bad = UploadedFile::fake()->createWithContent('broken.png', "\x89PNG\r\n\x1A\n".str_repeat("\x00", 4).'IHDR'.str_repeat("\x00", 20));
        $this->post('/api/listings', $this->sale() + ['photos' => [$bad]], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('photos.0');
    }

    public function test_replaced_and_withdrawn_photo_urls_stop_working_and_leave_the_response(): void
    {
        $this->login();
        $original = $this->post('/api/listings', $this->sale() + ['photos' => [UploadedFile::fake()->image('first.jpg')]])->assertCreated();
        $path = '/api/listings/'.$original->json('id');
        $updated = $this->post($path, ['_method' => 'PATCH', 'photos' => [UploadedFile::fake()->image('second.jpg')]])->assertOk();
        $this->get($original->json('photos.0'))->assertNotFound();
        $this->get($updated->json('photos.0'))->assertOk();
        $this->deleteJson($path)->assertSuccessful();
        $this->get($updated->json('photos.0'))->assertNotFound();
        $this->getJson($path)->assertJsonCount(0, 'photos');
    }
}
