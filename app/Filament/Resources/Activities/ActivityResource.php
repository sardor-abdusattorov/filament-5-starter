<?php

namespace App\Filament\Resources\Activities;

use App\Filament\Resources\Activities\Pages\ListActivities;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use MrAdder\FilamentLogger\Resources\ActivityResource as BaseResource;
use MrAdder\FilamentLogger\Resources\ActivityResource\Support\ActivityResourceTableOptions;
use MrAdder\FilamentLogger\Support\ActivityDatePreset;
use MrAdder\FilamentLogger\Support\ActivityDisplay;

class ActivityResource extends BaseResource
{
    protected static bool $hasTitleCaseModelLabel = false;

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::query()->count();
    }

    /**
     * The package builds its links with the query names of older Filament versions.
     *
     * @param  array<mixed>  $parameters
     */
    public static function getUrl(?string $name = null, array $parameters = [], bool $isAbsolute = true, ?string $panel = null, ?Model $tenant = null, bool $shouldGuessMissingParameters = false, ?string $configuration = null): string
    {
        foreach (['activeTab' => 'tab', 'tableFilters' => 'filters'] as $old => $current) {
            if (array_key_exists($old, $parameters)) {
                $parameters[$current] = Arr::pull($parameters, $old);
            }
        }

        return parent::getUrl($name, $parameters, $isAbsolute, $panel, $tenant, $shouldGuessMissingParameters, $configuration);
    }

    /**
     * @return array<int, TextColumn>
     */
    protected static function getTableColumns(): array
    {
        return [
            TextColumn::make('log_name')
                ->badge()
                ->colors(ActivityResourceTableOptions::logNameColors())
                ->label(static::resourceLabel('type'))
                ->formatStateUsing(fn (?string $state): string => static::translateState('log_name', $state))
                ->sortable(),

            TextColumn::make('event')
                ->label(static::resourceLabel('event'))
                ->formatStateUsing(fn (?string $state): string => static::translateState('event', $state))
                ->sortable(),

            TextColumn::make('properties.risk')
                ->label(static::resourceLabel('risk'))
                ->badge()
                ->toggleable()
                ->color(fn (?string $state): string => match ($state) {
                    'high' => 'danger',
                    'medium' => 'warning',
                    default => 'gray',
                })
                ->formatStateUsing(fn (?string $state): string => static::translateState('risk', $state)),

            TextColumn::make('description')
                ->label(static::resourceLabel('description'))
                ->formatStateUsing(fn (?string $state, Model $record): string => static::formatDescription($state, $record))
                ->toggleable()
                ->toggledHiddenByDefault()
                ->wrap(),

            TextColumn::make('subject_type')
                ->label(static::resourceLabel('subject'))
                ->formatStateUsing(fn ($state, Model $record): string => static::formatSubjectState($state, $record)),

            TextColumn::make('causer.name')
                ->label(static::resourceLabel('user')),

            TextColumn::make('created_at')
                ->label(static::resourceLabel('logged_at'))
                ->dateTime(static::defaultDateTimeFormat())
                ->sortable(),
        ];
    }

    /**
     * @return array<int, SelectFilter|Filter>
     */
    protected static function defaultTableFilters(): array
    {
        return collect(parent::defaultTableFilters())
            ->map(fn (SelectFilter|Filter $filter): SelectFilter|Filter => match ($filter->getName()) {
                'log_name' => $filter->options(fn (): array => collect(ActivityResourceTableOptions::logNames())
                    ->mapWithKeys(fn (string $label, string $value): array => [$value => static::translateState('log_name', $value)])
                    ->all()),
                'subject_type' => $filter->options(fn (): array => collect(ActivityResourceTableOptions::subjectTypes())
                    ->mapWithKeys(fn (string $label, string $class): array => [$class => static::subjectLabel($class)])
                    ->all()),
                'properties->old' => static::valueFilter('old', 'old'),
                'properties->attributes' => static::valueFilter('new', 'attributes'),
                'created_at' => static::dateFilter(),
                default => $filter,
            })
            ->all();
    }

    /**
     * @return array<int, mixed>
     */
    protected static function defaultInfolistEntries(): array
    {
        return [
            TextEntry::make('causer.name')
                ->label(static::resourceLabel('user'))
                ->placeholder('-')
                ->formatStateUsing(fn ($state, Model $record): string => static::formatCauserState($state, $record)),

            TextEntry::make('subject_type')
                ->label(static::resourceLabel('subject'))
                ->formatStateUsing(fn ($state, Model $record): string => static::formatSubjectState($state, $record)),

            TextEntry::make('description')
                ->label(static::resourceLabel('description'))
                ->formatStateUsing(fn (?string $state, Model $record): string => static::formatDescription($state, $record))
                ->columnSpanFull()
                ->copyable()
                ->prose(),

            static::makeBadgeTextEntry('log_name', 'type'),

            static::makeBadgeTextEntry('event', 'event'),

            TextEntry::make('created_at')
                ->label(static::resourceLabel('logged_at'))
                ->dateTime(static::defaultDateTimeFormat()),
        ];
    }

    protected static function makeBadgeTextEntry(string $name, string $labelKey): TextEntry
    {
        return TextEntry::make($name)
            ->label(static::resourceLabel($labelKey))
            ->badge()
            ->formatStateUsing(fn (?string $state): string => static::translateState($name, $state));
    }

    protected static function formatSubjectState(?string $state, Model $record): string
    {
        $custom = ActivityDisplay::resolveSubjectLabel($state, $record->getAttribute('subject_id'), $record);

        if ($custom !== null) {
            return $custom;
        }

        if (blank($state)) {
            return '-';
        }

        return static::subjectLabel($state).' #'.$record->getAttribute('subject_id');
    }

    protected static function formatDescription(?string $state, Model $record): string
    {
        $state = (string) $state;
        $causer = $record->getRelationValue('causer');
        $user = $causer ? (string) ($causer->getAttribute('name') ?? $causer->getKey()) : null;

        return match ($record->getAttribute('log_name')) {
            'Resource', 'Model' => static::describeChange($state, $record, $user),
            'Access' => static::describeAccess($state, (string) $record->getAttribute('event'), $user),
            'Notification' => static::describeNotification($state),
            default => $state,
        };
    }

    protected static function describeChange(string $state, Model $record, ?string $user): string
    {
        $subject = $record->getAttribute('subject_type');
        $event = $record->getAttribute('event');

        if (blank($subject) && preg_match('/^(?<model>.+?) (?<event>Created|Updated|Deleted|Force Deleted|Restored|Replicated)(?: by (?<user>.+))?$/', $state, $match)) {
            $subject = 'App\\Models\\'.Str::studly($match['model']);
            $event = $match['event'];
            $user ??= $match['user'] ?? null;
        }

        if (blank($subject) || blank($event)) {
            return $state;
        }

        $description = __('filament-logger::filament-logger.display.change', [
            'model' => static::subjectLabel($subject),
            'event' => Str::lower(static::translateState('event', $event)),
        ]);

        return blank($user)
            ? $description
            : __('filament-logger::filament-logger.display.by', ['description' => $description, 'user' => $user]);
    }

    protected static function describeAccess(string $state, string $event, ?string $user): string
    {
        $key = 'filament-logger::filament-logger.display.access.'.Str::snake(Str::lower($event)).($user === null ? '_anonymous' : '');

        return Lang::has($key) ? __($key, ['user' => $user]) : $state;
    }

    protected static function describeNotification(string $state): string
    {
        if (! preg_match('/^(?<notification>\w+) Notification (?<status>sent|failed)(?: to (?<recipient>.+))?$/', $state, $match)) {
            return $state;
        }

        return __('filament-logger::filament-logger.display.notification_'.$match['status'].(filled($match['recipient'] ?? null) ? '_to' : ''), [
            'notification' => Str::headline($match['notification']),
            'recipient' => $match['recipient'] ?? '',
        ]);
    }

    public static function fieldLabel(string $field): string
    {
        $key = Str::snake(Str::afterLast($field, '.'));

        foreach (["app.label.{$key}", "filament-logger::filament-logger.property.{$key}", "filament-logger::filament-logger.resource.label.{$key}"] as $translation) {
            if (Lang::has($translation) && is_string(__($translation))) {
                return __($translation);
            }
        }

        return Str::headline($key);
    }

    protected static function subjectLabel(string $class): string
    {
        $resource = class_exists($class) ? Filament::getModelResource($class) : null;

        return $resource
            ? Str::ucfirst($resource::getModelLabel())
            : (string) Str::of(class_basename($class))->headline();
    }

    protected static function valueFilter(string $field, string $property): Filter
    {
        return static::configureFilterFields(
            Filter::make($field)
                ->query(fn (Builder $query, array $data): Builder => $query->when(
                    $data['value'] ?? null,
                    fn (Builder $query, string $value): Builder => $query->where("properties->{$property}", 'like', "%{$value}%"),
                ))
                ->indicateUsing(fn (array $data): ?string => filled($data['value'] ?? null)
                    ? static::resourceLabel("{$field}_attributes").$data['value']
                    : null),
            [
                TextInput::make('value')
                    ->label(static::resourceLabel($field))
                    ->hint(static::resourceLabel('properties_hint')),
            ],
        );
    }

    protected static function dateFilter(): Filter
    {
        return static::configureFilterFields(
            Filter::make('created_at')
                ->query(function (Builder $query, array $data): Builder {
                    $query->when(
                        $data['logged_at'] ?? null,
                        fn (Builder $query, $date): Builder => $query->whereDate('created_at', $date),
                    );

                    return ActivityDatePreset::apply($query, $data['preset'] ?? null);
                }),
            [
                DatePicker::make('logged_at')
                    ->label(static::resourceLabel('logged_at'))
                    ->displayFormat(config('filament-logger.date_format', 'd/m/Y')),
                Select::make('preset')
                    ->label(static::resourceLabel('date_preset'))
                    ->options(fn (): array => collect(ActivityDatePreset::options())
                        ->mapWithKeys(fn (string $label, string $key): array => [$key => static::translateState('date_preset', $key, $label)])
                        ->all()),
            ],
        );
    }

    protected static function getListActivitiesPage(): string
    {
        return ListActivities::class;
    }

    public static function translateState(string $group, ?string $state, ?string $fallback = null): string
    {
        if (blank($state)) {
            return '-';
        }

        $key = "filament-logger::filament-logger.{$group}.".Str::lower(str_replace([' ', '-'], '_', $state));
        $translation = __($key);

        return is_string($translation) && $translation !== $key
            ? $translation
            : ($fallback ?? Str::headline($state));
    }
}
