<?php

use App\Models\SiteSettings;
use App\Models\SiteTranslation;

it('serves settings and translations through the helpers', function (): void {
    $setting = SiteSettings::query()->create(['name' => 'phone', 'value' => '100', 'is_published' => true]);
    SiteTranslation::query()->create([
        'category' => 'header',
        'key' => 'menu_about',
        'value' => ['en' => 'About', 'ru' => 'О нас', 'uz' => 'Biz haqimizda'],
        'is_published' => true,
    ]);

    expect(site_setting('phone'))->toBe('100')
        ->and(translator('header', 'menu_about', locale: 'ru'))->toBe('О нас');

    $setting->update(['value' => '200']);

    expect(site_setting('phone'))->toBe('200');
});
