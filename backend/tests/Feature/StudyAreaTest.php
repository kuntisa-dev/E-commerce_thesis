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
}
