<?php

namespace App\Enums;

/**
 * The colors a voter group can be marked with. Gray is left out because it
 * always means neutral.
 */
enum GroupColor: string
{
    case Red = 'red';
    case Orange = 'orange';
    case Blue = 'blue';
    case Green = 'green';
    case Purple = 'purple';
    case Teal = 'teal';
    case Pink = 'pink';
    case Yellow = 'yellow';
    case Brown = 'brown';
    case Navy = 'navy';

    public function label(): string
    {
        return $this->name;
    }

    public function hex(): string
    {
        return match ($this) {
            self::Red => '#d92d20',
            self::Orange => '#f97316',
            self::Blue => '#2563eb',
            self::Green => '#16a34a',
            self::Purple => '#7c3aed',
            self::Teal => '#0d9488',
            self::Pink => '#db2777',
            self::Yellow => '#eab308',
            self::Brown => '#92400e',
            self::Navy => '#1e3a8a',
        };
    }

    public static function fromHex(string $hex): ?self
    {
        foreach (self::cases() as $color) {
            if (strcasecmp($color->hex(), $hex) === 0) {
                return $color;
            }
        }

        return null;
    }

    /**
     * The starting colors of the first and second group.
     *
     * @return array{self, self}
     */
    public static function defaults(): array
    {
        return [self::Red, self::Orange];
    }
}
