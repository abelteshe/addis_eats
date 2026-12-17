<?php

declare(strict_types=1);

namespace App\Enum;

enum OrderStatus: string
{
    case Placed = 'placed';
    case Preparing = 'preparing';
    case OnTheWay = 'on_the_way';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Placed => 'Placed',
            self::Preparing => 'Being prepared',
            self::OnTheWay => 'On the way',
            self::Delivered => 'Delivered',
            self::Cancelled => 'Cancelled',
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Placed => in_array($next, [self::Preparing, self::Cancelled], true),
            self::Preparing => $next === self::OnTheWay,
            self::OnTheWay => $next === self::Delivered,
            self::Delivered, self::Cancelled => false,
        };
    }
}
