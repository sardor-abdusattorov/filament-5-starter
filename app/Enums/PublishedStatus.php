<?php

declare(strict_types=1);

namespace App\Enums;

enum PublishedStatus: int
{
    case Unpublished = 0;
    case Published = 1;

    /**
     * @return array<int, string>
     */
    public static function getStatusOptions(): array
    {
        return [
            self::Published->value => __('app.label.published'),
            self::Unpublished->value => __('app.label.unpublished'),
        ];
    }
}
