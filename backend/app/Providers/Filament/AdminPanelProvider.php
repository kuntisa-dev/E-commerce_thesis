<?php

namespace App\Providers\Filament;

use App\Filament\Pages\AuditHistory;
use App\Filament\Pages\Cases;
use App\Filament\Pages\ManageAccess;
use App\Filament\Pages\Management;
use App\Filament\Pages\Permissions;
use App\Filament\Pages\Roles;
use App\Filament\Pages\Settings;
use App\Filament\Pages\Users;
use App\Http\Middleware\OfficeLanguage;
use App\Http\Middleware\PrivateResponse;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

use function Filament\Support\original_request;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('Phsar Norton')
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('2.25rem')
            ->colors(['primary' => '#0047FF'])
            ->darkMode(false)
            ->userMenu(false)
            ->sidebarWidth('240px')
            ->topbar(fn (): bool => ! original_request()->routeIs(ManageAccess::getRouteName(), Roles::getRouteName(), Permissions::getRouteName()))
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->navigation(fn (NavigationBuilder $navigation): NavigationBuilder => $navigation
                ->items([
                    $this->pageItem('dashboard', 'heroicon-o-squares-2x2', Management::class),
                    $this->pageItem('users', 'heroicon-o-users', Users::class),
                    $this->caseItem('listings', 'heroicon-o-tag'),
                    $this->caseItem('donations', 'heroicon-o-gift'),
                    $this->caseItem('reports', 'heroicon-o-flag'),
                ])
                ->group(__('office.system'), [
                    $this->pageItem('manage_access', 'heroicon-o-shield-check', ManageAccess::class)
                        ->activeWhen(fn (): bool => original_request()->routeIs(
                            ManageAccess::getRouteName(),
                            Roles::getRouteName(),
                            Permissions::getRouteName(),
                        )),
                    $this->pageItem('audit_log', 'heroicon-o-clipboard-document-list', AuditHistory::class),
                    $this->pageItem('settings', 'heroicon-o-cog-6-tooth', Settings::class),
                ], collapsible: false))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.shell'))
            ->renderHook(PanelsRenderHook::TOPBAR_END, fn () => view('filament.office-title'))
            ->renderHook(PanelsRenderHook::SIDEBAR_LOGO_AFTER, fn () => view('filament.close-navigation'))
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn () => view('filament.operator'))
            ->middleware([
                PrivateResponse::class,
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                OfficeLanguage::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ], isPersistent: true);
    }

    /** @param class-string<Page> $page */
    private function pageItem(string $key, string $icon, string $page): NavigationItem
    {
        return NavigationItem::make(__("office.$key"))
            ->key($key)
            ->icon($icon)
            ->visible(fn (): bool => $page::canAccess())
            ->activeWhen(fn (): bool => original_request()->routeIs($page::getRouteName()))
            ->url(fn (): string => $page::getUrl());
    }

    private function caseItem(string $tab, string $icon): NavigationItem
    {
        return NavigationItem::make(__("office.$tab"))
            ->key($tab)
            ->icon($icon)
            ->visible(fn (): bool => Cases::canViewTab($tab))
            ->activeWhen(fn (): bool => original_request()->routeIs(Cases::getRouteName())
                && Cases::navigationTab() === $tab)
            ->url(fn (): string => Cases::getUrl(['tab' => $tab]));
    }
}
