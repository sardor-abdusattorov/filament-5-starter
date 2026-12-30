<?php

use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\Activities\Pages\ListActivities;
use App\Filament\Resources\Activities\Widgets\ActivityOverviewWidget;
use App\Filament\Resources\Activities\Widgets\ActivityTrendChartWidget;
use App\Filament\Resources\Activities\Widgets\HighRiskActionsChartWidget;
use App\Filament\Resources\Activities\Widgets\TopEventsChartWidget;
use App\Filament\Resources\Activities\Widgets\TopUsersChartWidget;
use App\Models\SiteSettings;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use MrAdder\FilamentLogger\Support\ActivityReviewLink;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

beforeEach(function (): void {
    $this->withoutVite();
    Filament::setCurrentPanel('admin');
});

function activityViewer(): User
{
    $user = User::factory()->create();
    $user->givePermissionTo([
        Permission::findOrCreate('ViewAny:Activity', 'web'),
        Permission::findOrCreate('View:Activity', 'web'),
    ]);

    return $user->refresh();
}

it('shows the activity log with its widgets', function (): void {
    $this->actingAs(activityViewer())
        ->get(ActivityResource::getUrl())
        ->assertOk()
        ->assertSeeLivewire(ActivityOverviewWidget::class)
        ->assertSeeLivewire(ActivityTrendChartWidget::class)
        ->assertSeeLivewire(TopUsersChartWidget::class)
        ->assertSeeLivewire(TopEventsChartWidget::class)
        ->assertSeeLivewire(HighRiskActionsChartWidget::class);
});

it('is closed to users without the permission', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(ActivityResource::getUrl())
        ->assertForbidden();
});

it('is translated', function (string $locale, string $title, string $tab, string $widget): void {
    $this->actingAs(activityViewer())
        ->withSession(['locale' => $locale])
        ->get(ActivityResource::getUrl())
        ->assertOk()
        ->assertSee($title)
        ->assertSee($tab)
        ->assertDontSee('All Activity');

    app()->setLocale($locale);

    expect(__('filament-logger::filament-logger.widget.overview.heading'))->toBe($widget);
})->with([
    'ru' => ['ru', 'Журнал активности', 'Вся активность', 'Обзор активности'],
    'uz' => ['uz', 'Faoliyat jurnali', 'Barcha faoliyat', 'Faoliyat sharhi'],
]);

it('has the same keys in every language', function (): void {
    $keys = fn (string $locale): array => array_keys(require lang_path("vendor/filament-logger/{$locale}/filament-logger.php"));
    $stored = ['log.description', 'log.description_by'];

    foreach (['ru', 'uz'] as $locale) {
        expect(array_values(array_diff($keys('en'), $keys($locale), $stored)))->toBe([]);
    }
});

it('links to a tab and a period Filament understands', function (): void {
    parse_str(parse_url(ActivityReviewLink::toPlaybook('high_risk_incidents'), PHP_URL_QUERY), $query);

    expect($query)->toBe(['tab' => 'high_risk', 'filters' => ['created_at' => ['preset' => 'last_30_days']]]);
});

it('filters by the old and the new value', function (): void {
    $this->actingAs(activityViewer());

    $setting = SiteSettings::query()->create(['name' => 'phone', 'value' => '100', 'is_published' => true]);
    $log = fn (string $old, string $new): Activity => activity('Resource')
        ->performedOn($setting)
        ->event('Updated')
        ->withProperties(['old' => ['value' => $old], 'attributes' => ['value' => $new]])
        ->log('Updated');

    $first = $log('100', '200');
    $second = $log('200', '300');

    Livewire::test(ListActivities::class)
        ->filterTable('old', ['value' => '100'])
        ->assertCanSeeTableRecords([$first])
        ->assertCanNotSeeTableRecords([$second])
        ->resetTableFilters()
        ->filterTable('new', ['value' => '300'])
        ->assertCanSeeTableRecords([$second])
        ->assertCanNotSeeTableRecords([$first]);
});
