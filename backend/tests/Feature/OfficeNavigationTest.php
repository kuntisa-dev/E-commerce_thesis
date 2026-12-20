<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Access;
use App\Services\Permissions;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OfficeNavigationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->admin = User::where('demo_role', 'admin')->firstOrFail();
        $this->member = User::where('demo_role', 'lecturer')->firstOrFail();
    }

    public function test_administrator_sidebar_unifies_access_and_preserves_legacy_pages(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin')->assertOk()
            ->assertSee('Phsar Norton')
            ->assertSee('Back to marketplace')
            ->assertSee($this->admin->name);

        $this->assertSame([
            '/admin' => 'Dashboard',
            '/admin/users' => 'Users',
            '/admin/cases?tab=listings' => 'Listings',
            '/admin/cases?tab=donations' => 'Donations',
            '/admin/cases?tab=reports' => 'Reports',
            '/admin/manage-access' => 'Manage Access',
            '/admin/audit-history' => 'Audit Log',
            '/admin/settings' => 'Settings',
        ], $this->sidebarLinks($response));
        $this->assertSame(['/admin' => 'Dashboard'], $this->sidebarLinks($response, current: true));

        $response = $this->get('/admin/roles')->assertOk();
        $this->assertSame(['/admin/manage-access' => 'Manage Access'], $this->sidebarLinks($response, current: true));
        $this->get('/admin/permissions')->assertOk()->assertSee('/admin/manage-access');
    }

    public function test_reports_link_and_appeals_respect_the_reports_gate(): void
    {
        $reviewer = DB::table('roles')->where('name', 'Report Reviewer')->value('id');
        Access::assign($this->admin, $this->member, $reviewer, 'Cover the report queue');

        $this->actingAs($this->member);
        $response = $this->get('/admin/cases')->assertOk();
        $this->assertSame([
            '/admin' => 'Dashboard',
            '/admin/cases?tab=reports' => 'Reports',
        ], $this->sidebarLinks($response));
        $this->assertSame(['/admin/cases?tab=reports' => 'Reports'], $this->sidebarLinks($response, current: true));

        $this->get('/admin/cases?tab=listings')->assertForbidden();
        $this->get('/admin/cases?tab=donations')->assertForbidden();
        $this->get('/admin/manage-access')->assertForbidden();
        $response = $this->get('/admin/cases?tab=appeals')->assertOk();
        $this->assertSame(['/admin/cases?tab=reports' => 'Reports'], $this->sidebarLinks($response, current: true));
    }

    public function test_donations_filter_preserves_the_existing_listings_queue(): void
    {
        $reviewer = Permissions::define('Listing Reviewer', 'Review listings', ['panel.access', 'moderation.view']);
        Access::assign($this->admin, $this->member, $reviewer, 'Cover the listings queue');

        $this->actingAs($this->member);
        $response = $this->get('/admin/cases')->assertOk()
            ->assertSee('13-inch silver laptop')
            ->assertSee('Python programming books');
        $this->assertSame([
            '/admin' => 'Dashboard',
            '/admin/cases?tab=listings' => 'Listings',
            '/admin/cases?tab=donations' => 'Donations',
        ], $this->sidebarLinks($response));
        $this->assertSame(['/admin/cases?tab=listings' => 'Listings'], $this->sidebarLinks($response, current: true));

        $response = $this->get('/admin/cases?tab=donations')->assertOk()
            ->assertSee('Python programming books')
            ->assertDontSee('13-inch silver laptop')
            ->assertDontSee('Remove listing');
        $this->assertSame(['/admin/cases?tab=donations' => 'Donations'], $this->sidebarLinks($response, current: true));
        $this->get('/admin/cases?tab=reports')->assertForbidden();
        $this->get('/admin/cases?tab=appeals')->assertForbidden();
    }

    public function test_office_navigation_uses_the_selected_language(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin?lang=km')->assertOk()->assertSee('lang="km"', false);
        $this->assertSame('គ្រប់គ្រងសិទ្ធិ', $this->sidebarLinks($response)['/admin/manage-access']);

        $response = $this->get('/admin/cases?tab=donations')->assertOk();
        $this->assertSame(['/admin/cases?tab=donations' => 'ទំនិញបរិច្ចាគ'], $this->sidebarLinks($response, current: true));
    }

    public function test_manage_access_uses_native_mobile_navigation_without_the_topbar(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('class="fi-topbar-ctn"', false);

        $response = $this->get('/admin/manage-access?tab=people')->assertOk()
            ->assertDontSee('class="fi-topbar-ctn"', false)
            ->assertSee('fi-layout-sidebar-toggle-btn')
            ->assertSee('aria-controls="fi-main-sidebar"', false)
            ->assertSee('pn-office-close-navigation');
        $this->assertSame(['/admin/manage-access' => 'Manage Access'], $this->sidebarLinks($response, current: true));
    }

    private function sidebarLinks(TestResponse $response, bool $current = false): array
    {
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $query = '//nav[@class="fi-sidebar-nav"]//a'.($current ? '[@aria-current="page"]' : '');
        $links = [];
        foreach ($xpath->query($query) as $link) {
            $url = parse_url($link->getAttribute('href'));
            $path = $url['path'].(isset($url['query']) ? '?'.$url['query'] : '');
            $links[$path] = trim($link->textContent);
        }

        return $links;
    }
}
