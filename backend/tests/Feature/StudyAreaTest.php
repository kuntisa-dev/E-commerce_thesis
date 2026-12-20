<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudyAreaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->actingAs(User::whereDemoRole('student')->firstOrFail());
    }

    private function offer(string $title): array
    {
        return ['title' => $title, 'category' => 'Other', 'description' => 'Used in class', 'condition' => 'Good',
            'type' => 'sale', 'location' => 'Library', 'price' => '5', 'currency' => 'USD'];
    }

    public function test_area_describes_the_item_and_combines_with_category_and_verified_major(): void
    {
        $this->getJson('/api/options')->assertOk()->assertJsonStructure(['study_areas' => ['Architecture', 'IT & Software', 'Law', 'Electrical', 'Pharmacy']]);
        $response = $this->postJson('/api/listings', $this->offer('Laptop for class'))->assertCreated()
            ->assertJsonPath('study_area', 'IT & Software')->assertJsonPath('owner.major', 'Architecture');
        $query = '/api/listings?study_area='.urlencode('IT & Software');
        $this->getJson($query.'&category=Electronics&q=laptop')->assertJsonCount(1)->assertJsonPath('0.owner.role', 'lecturer');
        $this->getJson($query.'&major=Arch')->assertJsonCount(1)->assertJsonPath('0.id', $response->json('id'));
        $this->getJson($query.'&type=donation')->assertJsonCount(1)->assertJsonPath('0.title', 'Python programming books');
        Listing::whereKey($response->json('id'))->update(['moderation_status' => 'removed']);
        $this->getJson($query.'&major=Arch')->assertJsonCount(0);
    }

    public function test_sellers_can_override_and_return_to_automatic_matching(): void
    {
        $item = $this->postJson('/api/listings', $this->offer('Scissors'))->assertCreated()->assertJsonPath('study_area', 'Architecture');
        $path = '/api/listings/'.$item->json('id');
        $this->patchJson($path, ['title' => 'Digital multimeter'])->assertOk()->assertJsonPath('study_area', 'Electrical');
        $this->patchJson($path, ['study_area' => 'Law'])->assertOk()->assertJsonPath('study_area_manual', true);
        $this->patchJson($path, ['title' => 'Pharmacology notes'])->assertOk()->assertJsonPath('study_area', 'Law');
        $this->patchJson($path, ['study_area' => null])->assertOk()->assertJsonPath('study_area', 'Pharmacy')->assertJsonPath('study_area_manual', false);
        $this->patchJson($path, ['study_area' => 'Arbitrary'])->assertUnprocessable();
        $this->patchJson($path, ['title' => 'Civil law textbook'])->assertOk()->assertJsonPath('study_area', 'Law');
        $this->patchJson($path, ['title' => 'បន្ទាត់'])->assertOk()->assertJsonPath('study_area', 'Architecture');
        $this->patchJson($path, ['title' => 'Travel water bottle'])->assertOk()->assertJsonPath('study_area', 'General');
    }

    public function test_automatic_areas_use_item_context_and_verified_major_without_tagging_unrelated_posts(): void
    {
        $this->getJson('/api/options')->assertJsonPath('profile_area', 'Architecture');
        $item = $this->postJson('/api/listings', $this->offer('Laptop for class'))->assertCreated()
            ->assertJsonPath('study_areas', ['IT & Software', 'Architecture'])->json();
        $this->getJson('/api/listings?study_area=Architecture&q=laptop')->assertJsonFragment(['id' => $item['id']]);
        $path = '/api/listings/'.$item['id'];
        $this->patchJson($path, ['title' => 'Arduino'])->assertJsonPath('study_areas', ['IT & Software', 'Electrical']);
        $this->patchJson($path, ['title' => 'Lab coat'])->assertJsonPath('study_areas', ['Pharmacy', 'Health Sciences']);
        $this->patchJson($path, ['title' => 'Football jersey', 'category' => 'Sports'])->assertJsonPath('study_areas', ['General']);
        $this->patchJson($path, ['title' => 'Lecture notes', 'category' => 'Books'])->assertJsonPath('study_areas', ['Architecture']);
        $this->patchJson($path, ['description' => 'Commercial law'])->assertJsonPath('study_areas', ['Law']);
        $this->patchJson($path, ['description' => 'បន្ទាត់'])->assertJsonPath('study_areas', ['Architecture']);
    }

    public function test_owners_can_confirm_multiple_areas_or_restore_automatic_matching(): void
    {
        $manual = ['Business', 'Design', 'Law'];
        $item = $this->postJson('/api/listings', $this->offer('Ruler') + ['study_areas' => $manual, 'target_year' => 2])
            ->assertCreated()->assertJsonPath('study_areas', $manual)->assertJsonPath('study_area', 'Business')
            ->assertJsonPath('target_year', 2)->assertJsonPath('study_area_manual', true)->json();
        $path = '/api/listings/'.$item['id'];
        foreach ([['Law', 'Law'], ['General', 'Law'], ['Other'], [...$manual, 'Pharmacy'], ['key' => 'Law']] as $bad) {
            $this->patchJson($path, ['study_areas' => $bad])->assertUnprocessable();
        }
        $this->patchJson($path, ['target_year' => 0])->assertUnprocessable();
        $this->patchJson($path, ['study_areas' => ['Law'], 'study_area' => 'Design'])->assertUnprocessable();
        $this->patchJson($path, ['title' => 'Scissors'])->assertJsonPath('study_areas', $manual);
        $this->getJson('/api/listings?study_area=Law&q=Scissors')->assertJsonCount(1);
        $this->patchJson($path, ['study_areas' => null, 'target_year' => null])->assertJsonPath('study_areas', ['Architecture'])
            ->assertJsonPath('study_area_manual', false)->assertJsonPath('target_year', null);
    }

    public function test_recommendations_rank_available_matches_by_viewer_major_and_course_year_before_paging(): void
    {
        $student = User::whereDemoRole('student')->firstOrFail();
        $this->actingAs(User::whereDemoRole('staff')->firstOrFail());
        foreach (['Year match' => 3, 'Any year' => null, 'Different year' => 1] as $label => $year) {
            $this->postJson('/api/listings', $this->offer("Drafting $label") + ['target_year' => $year])->assertCreated();
        }
        foreach (range(1, 26) as $n) {
            $this->postJson('/api/listings', $this->offer("Drafting $n") + ['study_areas' => ['IT & Software']])->assertCreated();
        }
        $this->actingAs($student);
        $this->postJson('/api/listings', $this->offer('Drafting own') + ['target_year' => 3])->assertCreated();
        $query = '/api/listings?sort=for_you&q=Drafting';
        $this->getJson($query)->assertOk()->assertHeader('X-Has-More', '1')->assertJsonCount(24)
            ->assertJsonPath('0.title', 'Drafting Year match')->assertJsonPath('1.title', 'Drafting Any year')
            ->assertJsonPath('2.title', 'Drafting Different year')->assertJsonMissingPath('0.study_area_manual');
        $this->getJson($query.'&page=2')->assertJsonCount(5)->assertJsonMissing(['title' => 'Drafting Year match']);
        $this->getJson($query.'&type=donation')->assertJsonCount(0);
        $student->syncVerifiedStudies('Arch', 1);
        $this->getJson($query)->assertJsonPath('0.title', 'Drafting Different year');
        $student->syncVerifiedStudies('CS', 1);
        $this->getJson($query)->assertJsonPath('0.title', 'Drafting 26');
        $this->getJson('/api/options')->assertJsonPath('profile_area', 'IT & Software');
        $student->syncVerifiedStudies(null, null);
        $this->getJson($query)->assertJsonPath('0.title', 'Drafting 26');
    }
}
