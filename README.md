# Filament 5 Starter

The admin panel I start new sites from. Laravel 13 and Filament 5 with users, roles, site texts, settings and an activity log already in place, in English, Russian and Uzbek.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/sardor-abdusattorov/filament-5-starter/main/.github/images/activity-log-dark.png">
  <img src="https://raw.githubusercontent.com/sardor-abdusattorov/filament-5-starter/main/.github/images/activity-log-light.png" alt="Activity log page with statistics and charts">
</picture>

## What is inside

- **Users and roles.** Permissions for every page and resource through [Filament Shield](https://github.com/bezhanSalleh/filament-shield), a profile page with avatar, password and browser sessions.
- **Activity log.** Its own page with five widgets, ready-made tabs, filters and a before/after view of every change.
- **Site translations.** Texts for the public site, edited in three languages side by side.
- **Site settings.** Phone numbers, links and other single values, plus a page for SEO and analytics counters.
- **Form fields.** `ImageUpload`, `DocumentUpload`, `MediaUpload` and `TextEditor` with the same limits everywhere.
- **Three languages** in the panel, light and dark theme.

## Requirements

- PHP 8.3 or newer, Composer
- Node.js 20.19+ or 22.12+
- MySQL or MariaDB. For a quick try SQLite is enough

## Installation

```bash
git clone https://github.com/sardor-abdusattorov/filament-5-starter.git my-site
cd my-site
composer install
npm ci
cp .env.example .env
php artisan key:generate
```

Set the database and the first administrator in `.env`:

```dotenv
APP_URL=http://localhost:8000

DB_DATABASE=my_site
DB_USERNAME=root
DB_PASSWORD=

ADMIN_EMAIL=you@example.com
ADMIN_PASSWORD=
```

If `ADMIN_PASSWORD` is empty, a random password is created and printed in the console. For SQLite set `DB_CONNECTION=sqlite` and delete the other `DB_` lines.

```bash
npm run build
php artisan storage:link
php artisan project:init
php artisan serve
```

The panel opens at http://localhost:8000/admin. While developing, `composer run dev` starts the server, the queue and Vite together.

> [!WARNING]
> `project:init` drops every table in the database. Run it on a new project only.

## Commands

| Command | What it does |
| --- | --- |
| `php artisan project:init` | Recreates the tables, generates permissions and creates the administrator. Does not touch the tables when `APP_ENV=production`. |
| `php artisan project:update` | Runs new migrations and adds permissions for new resources. In production it only migrates. |
| `php artisan project:cache` | Clears and rebuilds all caches. |
| `php artisan test` | Runs the tests on an in-memory SQLite database. |

## Texts and settings on the site

Everything editors change in the panel is available through helpers. Values are cached, and the cache is cleared when a record is saved.

```blade
{{ translator('header', 'menu_about') }}
{{ site_setting('phone') }}
```

`translator()` takes the category and the key, returns the text in the current language and falls back to the key when there is no such text.

## Form fields

```php
use App\Filament\Support\ImageUpload;
use App\Filament\Support\TextEditor;

ImageUpload::make('news'),            // stored in uploads/news/2026/12
TextEditor::make('content'),
```

## Activity log

The log is built on [mradder/filament-logger](https://github.com/MrAdder/filament-logger). It records changes made in the panel, sign-ins, failed sign-ins and sent notifications. The page is in `app/Filament/Resources/Activities`, the texts are in `lang/vendor/filament-logger`.

To log a model that is changed outside the panel, add it to `config/filament-logger.php`:

```php
'models' => [
    'register' => [
        App\Models\Order::class,
    ],
],
```

Access is controlled by the `ViewAny:Activity` and `View:Activity` permissions. `ViewSensitiveData:Activity` adds search by the old and new values.

## Your logo

The logo and the icons are placeholders. Replace `public/images/logo.svg`, which is shown in both the light and the dark theme, and the files in `public/images/favicon`. The picture on the sign-in page is `public/images/background.jpg`.

## Adding a language

1. Copy `lang/en`, the `en` folders inside `lang/vendor` and `lang/ru.json`, then translate the copies.
2. Add the language to `configureLanguageSwitch()` and `configureTranslatableTabs()` in `app/Providers/AppServiceProvider.php`.
