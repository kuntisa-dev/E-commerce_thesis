<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ListingDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->actingAs(User::whereDemoRole('lecturer')->firstOrFail());
    }

    public function test_listing_profile_comes_only_from_the_verified_member_and_excludes_private_ids(): void
    {
        $this->getJson('/api/listings?q=headphones')->assertOk()
            ->assertJsonPath('0.owner.name', 'Dara Sok')->assertJsonPath('0.owner.study_year', 3)
            ->assertJsonPath('0.owner.major', 'Architecture')
            ->assertJsonMissingPath('0.owner.university_id')->assertJsonMissingPath('0.owner.demo_role');
        $this->getJson('/api/listings?q=laptop')->assertJsonPath('0.owner.study_year', null)->assertJsonPath('0.owner.major', null);
        $student = User::whereDemoRole('student')->firstOrFail();
        $student->update(['major' => null, 'study_year' => null]);
        $this->getJson('/api/listings?q=headphones')->assertJsonPath('0.owner.major', null)->assertJsonPath('0.owner.study_year', null);
        $laptop = Listing::whereSeedKey('laptop')->firstOrFail();
        $this->patchJson('/api/listings/'.$laptop->id, ['title' => 'Silver laptop', 'study_year' => 4, 'major' => 'Impersonated', 'owner' => ['name' => 'Another person']])
            ->assertOk()->assertJsonPath('owner.name', 'Sopheak Lim')->assertJsonPath('owner.major', null);
    }

    public function test_a_hidden_post_does_not_share_updated_studies_in_request_history(): void
    {
        $lamp = Listing::whereSeedKey('lamp')->firstOrFail();
        $path = "/api/listings/{$lamp->id}";
        $this->postJson("$path/requests")->assertCreated();
        $lamp->owner->syncVerifiedStudies('New major', 4);
        foreach ([['status' => 'withdrawn'], ['status' => 'available', 'moderation_status' => 'removed']] as $change) {
            $lamp->update($change);
            $this->getJson($path)->assertNotFound();
            $this->getJson('/api/requests')->assertOk()->assertJsonPath('0.listing.owner.name', 'Dara Sok')
                ->assertJsonPath('0.listing.owner.major', null)->assertJsonPath('0.listing.owner.study_year', null);
        }
    }

    public function test_study_sync_accepts_partial_records_and_clears_unusable_values(): void
    {
        $student = User::whereDemoRole('student')->firstOrFail();
        $this->actingAs($student);
        $student->syncVerifiedStudies('  Computer Science  ', null);
        $this->getJson('/api/session')->assertJsonPath('user.major', 'Computer Science')->assertJsonPath('user.study_year', null);
        $student->syncVerifiedStudies('  ', 2);
        $this->getJson('/api/session')->assertJsonPath('user.major', null)->assertJsonPath('user.study_year', 2);
        $student->syncVerifiedStudies(str_repeat('a', 256), 32768);
        $this->assertNull($student->fresh()->major);
        $this->assertNull($student->fresh()->study_year);
        $student->update(['verified_at' => null]);
        $student->syncVerifiedStudies('Architecture', 4);
        $this->assertNull($student->fresh()->major);
        $this->assertNull($student->fresh()->study_year);
    }

    public function test_search_and_filters_preserve_visibility_and_saved_scope(): void
    {
        $this->getJson('/api/options')->assertJsonPath('majors', ['Architecture'])->assertJsonPath('study_years', [3]);
        $this->getJson('/api/listings?q=Dara&category=Bags&major=Architecture&study_year=3')
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.title', 'Green canvas backpack');
        $this->getJson('/api/listings?q=architecture&study_year=2')->assertJsonCount(0);
        $this->getJson('/api/listings?q=architecture&scope=mine')->assertJsonCount(0);
        $this->getJson('/api/listings?q=Dara&scope=saved')->assertJsonCount(0);
        $this->getJson('/api/listings?q=demo-student')->assertJsonCount(0);
        $this->getJson('/api/listings?study_year=0')->assertUnprocessable();
        Listing::whereSeedKey('backpack')->update(['moderation_status' => 'removed']);
        $this->getJson('/api/listings?q=Dara&category=Bags')->assertJsonCount(0);
        User::whereDemoRole('student')->update(['suspended_at' => now()]);
        $this->getJson('/api/options')->assertJsonPath('majors', [])->assertJsonPath('study_years', []);
    }

    public function test_major_search_supports_shortcuts_and_keeps_the_public_catalog_separate_from_activity(): void
    {
        $student = User::whereDemoRole('student')->firstOrFail();
        $student->syncVerifiedStudies('Computer Science', 3);
        $options = $this->getJson('/api/options')->assertOk()->assertJsonPath('majors', ['Computer Science']);
        $options->assertJsonPath('major_directory.0.name', 'Computer Science')
            ->assertJsonPath('major_directory.0.available', true)
            ->assertJsonPath('major_directory.1.available', false);
        $this->assertContains('CS', $options->json('major_directory.0.aliases'));
        foreach (['cs', 'Computer Science', 'C.S.', 'វិទ្យាសាស្ត្រកុំព្យូទ័រ'] as $major) {
            $this->getJson('/api/listings?category=Bags&major='.urlencode($major))->assertOk()
                ->assertJsonCount(1)->assertJsonPath('0.owner.major', 'Computer Science');
        }
        $this->getJson('/api/listings?q=CS&category=Bags')->assertJsonCount(1);
        $this->getJson('/api/listings?q=CE&category=Bags')->assertJsonCount(0);
        $this->getJson('/api/listings?major=CS&study_year=2')->assertJsonCount(0);
        $student->syncVerifiedStudies('CS', 3);
        $this->getJson('/api/listings?major=Computer+Science&category=Bags')->assertJsonCount(1);
        $this->getJson('/api/options')->assertJsonPath('major_directory.0.name', 'Computer Science');
        $student->syncVerifiedStudies('New Program', 3);
        $this->getJson('/api/options')->assertJsonPath('major_directory.0.name', 'New Program');
        $this->getJson('/api/listings?major=New+Program&category=Bags')->assertJsonCount(1);
        $student->update(['suspended_at' => now()]);
        $this->getJson('/api/options')->assertJsonMissing(['New Program'])->assertJsonPath('major_directory.0.available', false);
    }

    public function test_directory_sort_orders_students_first_and_keeps_unknown_values_last(): void
    {
        $user = User::create(['name' => 'Abby Lee', 'university_id' => 'fixture-abby', 'role' => 'student',
            'department' => 'Computer Science', 'major' => 'Computer Science', 'study_year' => 1, 'verified_at' => now()]);
        $item = Listing::whereSeedKey('lamp')->firstOrFail();
        $item->update(['owner_id' => $user->id]);
        $this->getJson('/api/listings?sort=category')->assertOk()->assertJsonPath('0.category', 'Bags');
        $this->getJson('/api/listings?sort=poster')->assertOk()->assertJsonPath('0.owner.name', 'Abby Lee');
        $this->getJson('/api/listings?sort=study_year')->assertOk()->assertJsonPath('0.owner.name', 'Abby Lee')
            ->assertJsonPath('1.owner.study_year', 3)->assertJsonPath('11.owner.study_year', null);
        $this->getJson('/api/listings?sort=major')->assertOk()->assertJsonPath('0.owner.major', 'Architecture')
            ->assertJsonPath('11.owner.major', null);
        $this->getJson('/api/listings?sort=university_id')->assertUnprocessable();
    }
}
