<?php

namespace App\Providers\Filament;

use App\Filament\Resources\CashReferenceResource;
use App\Filament\Resources\ClientResource;
use App\Filament\Resources\CoaResource;
use App\Filament\Resources\InvoiceMemoResource;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\MouResource;
use App\Filament\Resources\PayrollResource;
use App\Filament\Resources\PermissionResource;
use App\Filament\Resources\RoleResource;
use App\Filament\Resources\StaffResource;
use App\Filament\Resources\UserResource;
use App\Filament\Widgets\ApprovedMouMonthlyChartWidget;
use App\Filament\Widgets\ClientStats;
use App\Filament\Widgets\CreatedInvoiceMonthlyChartWidget;
use App\Filament\Widgets\NewClientMonthlyChartWidget;
use App\Filament\Widgets\InvoiceStats;
use App\Filament\Widgets\MouStats;
use App\Http\Middleware\AdminAccessMiddleware;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->favicon(asset('images/favicon.png'))
            ->sidebarCollapsibleOnDesktop()
            ->id('admin')
            ->path('admin')
            ->authGuard('web')
            ->default()
            ->brandName('Rafatax Admin')
            ->colors([
                'primary' => Color::Amber,
                'indigo' => Color::Indigo,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Pages\Dashboard::class,
            ])
            ->widgets([
                InvoiceStats::class,
                MouStats::class,
                ApprovedMouMonthlyChartWidget::class,
                CreatedInvoiceMonthlyChartWidget::class,
                ClientStats::class,
                NewClientMonthlyChartWidget::class,
                \App\Filament\Widgets\PiutangCategoryMouOverviewWidget::class,
                \App\Filament\Widgets\FinancialKpiOverviewWidget::class,
                \App\Filament\Widgets\FinancialComparisonChartWidget::class,
                \App\Filament\Widgets\ExpenseStructureChartWidget::class,
                \App\Filament\Widgets\FinancialTrendChartWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                AdminAccessMiddleware::class, // Middleware untuk cek role admin
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->navigationGroups([
                NavigationGroup::make()
                    ->label('Laporan Keuangan PT')
                    ->icon('heroicon-o-building-office-2')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Laporan Keuangan KKP')
                    ->icon('heroicon-o-building-library')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Laporan Konsolidasi')
                    ->icon('heroicon-o-chart-bar-square')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Analisis Eksekutif')
                    ->icon('heroicon-o-presentation-chart-line')
                    ->collapsed(false),
                NavigationGroup::make()
                    ->label('Bagian Keuangan')
                    ->icon('heroicon-o-currency-dollar')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Bagian HRD')
                    ->icon('heroicon-o-users')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('E-Office')
                    ->icon('heroicon-o-envelope-open')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Referensi')
                    ->icon('heroicon-o-rectangle-stack')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Histori Data')
                    ->icon('heroicon-o-archive-box')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('System')
                    ->icon('heroicon-o-cog')
                    ->collapsed(),
            ])
            ->resources([
                UserResource::class,
                RoleResource::class,
                PermissionResource::class,
                ClientResource::class,
                CoaResource::class,
                CashReferenceResource::class,
                MouResource::class,
                InvoiceResource::class,
                InvoiceMemoResource::class,
                StaffResource::class,
                PayrollResource::class,
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => '<style>
                    /* Globally limit table height to allow vertical scrolling */
                    .fi-ta-content { max-height: 75vh; overflow: auto !important; }
                    /* Make all table headers sticky */
                    .fi-ta-table thead { position: sticky; top: 0; z-index: 4; }
                    /* Ensure overlapping body content is hidden behind header */
                    .fi-ta-table thead th { background-color: #f9fafb; }
                    .dark .fi-ta-table thead th { background-color: #18181b; }
                    /* Ensure dropdown panels (sidebar popover, filter, actions) appear above sticky table headers */
                    .fi-dropdown-panel { z-index: 30 !important; }
                    /* Ensure sidebar and its navigation appear above sticky table headers on desktop */
                    @media (min-width: 1024px) {
                        .fi-sidebar { z-index: 30 !important; }
                    }
                </style>'
            )
            ->maxContentWidth('full');
    }
}
