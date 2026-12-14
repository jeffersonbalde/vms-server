<?php

namespace App\Enums;

/**
 * How a visit went. Only a meeting counts the person as visited.
 */
enum VisitResult: string
{
    case Met = 'met';
    case NotHome = 'not_home';
    case Moved = 'moved';
    case Refused = 'refused';

    public function label(): string
    {
        return match ($this) {
            self::Met => 'Met the person',
            self::NotHome => 'Not home',
            self::Moved => 'Moved away',
            self::Refused => 'Did not want to talk',
        };
    }

    public function countsAsVisited(): bool
    {
        return $this === self::Met;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
