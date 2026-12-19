<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogCapacityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->actingAs(User::whereDemoRole('lecturer')->firstOrFail());
    }

    public function test_bursts_are_limited_by_account_without_sharing_budgets_across_campus(): void
    {
        config(['marketplace.reads_per_minute' => 2, 'marketplace.writes_per_minute' => 1]);
        $listing = Listing::whereSeedKey('lamp')->firstOrFail();
        $this->getJson('/api/options')->assertOk();
        $this->getJson('/api/listings')->assertOk();
        $this->getJson('/api/listings?q=test')->assertTooManyRequests()->assertHeader('Retry-After');
        $this->postJson("/api/listings/{$listing->id}/favorite")->assertNoContent();
        $this->deleteJson("/api/listings/{$listing->id}/favorite")->assertTooManyRequests();
        $this->getJson('/api/session')->assertOk();
        $this->getJson('/api/photos/'.$listing->photos->first()->id)->assertOk();
        $this->actingAs(User::whereDemoRole('staff')->firstOrFail());
        $this->getJson('/api/listings')->assertOk();
        $this->postJson("/api/listings/{$listing->id}/favorite")->assertNoContent();
        $this->travel(61)->seconds();
        $this->actingAs(User::whereDemoRole('lecturer')->firstOrFail());
        $this->getJson('/api/listings')->assertOk();
        $this->deleteJson("/api/listings/{$listing->id}/favorite")->assertNoContent();
    }

    public function test_pages_are_bounded_stable_and_filtered_before_slicing(): void
    {
        $original = Listing::whereSeedKey('backpack')->firstOrFail();
        $ids = [];
        for ($i = 0; $i < 49; $i++) {
            $item = $original->replicate(['seed_key']);
            $item->title = "Field bag $i";
            $item->created_at = now()->startOfDay();
            $item->save();
            $ids[] = $item->id;
        }
        $item->update(['moderation_status' => 'removed']);
        array_pop($ids);
        $this->getJson('/api/listings?per_page=50000')->assertOk()->assertJsonCount(24)
            ->assertHeader('X-Has-More', '1');
        foreach (['newest', 'poster', 'study_year', 'major', 'category', 'price_asc', 'price_desc'] as $sort) {
            $path = "/api/listings?sort=$sort&q=Field+bag&major=Arch&study_year=3";
            $first = $this->getJson($path)->assertOk()->assertJsonCount(24)->assertHeader('X-Has-More', '1');
            $second = $this->getJson($path.'&page=2')->assertOk()->assertJsonCount(24)->assertHeader('X-Has-More', '0');
            $this->assertSame(array_reverse($ids), array_column([...$first->json(), ...$second->json()], 'id'));
        }
        $this->getJson($path.'&page=3')->assertJsonCount(0)->assertHeader('X-Has-More', '0');
        $this->getJson($path.'&scope=mine')->assertJsonCount(0);
        $this->getJson($path.'&scope=saved')->assertJsonCount(0);
        foreach (['0', '-2', '1.5', 'abc', '9999999999999999'] as $page) {
            $this->getJson("/api/listings?page=$page")->assertUnprocessable();
        }
    }
}
