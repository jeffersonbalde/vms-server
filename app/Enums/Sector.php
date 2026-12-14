<?php

namespace App\Enums;

/**
 * A group of people who may need special attention when visiting. Senior
 * citizens are worked out from the age; the others are ticked on the record.
 */
enum Sector: string
{
    case Senior = 'senior';
    case Pwd = 'pwd';
    case SoloParent = 'solo_parent';
    case Indigenous = 'indigenous';
    case Farmer = 'farmer';
    case Fisherfolk = 'fisherfolk';

    /** The age from which a person counts as a senior citizen. */
    public const SENIOR_AGE = 60;

    public function label(): string
    {
        return match ($this) {
            self::Senior => 'Senior citizen',
            self::Pwd => 'PWD',
            self::SoloParent => 'Solo parent',
            self::Indigenous => 'Indigenous people',
            self::Farmer => 'Farmer',
            self::Fisherfolk => 'Fisherfolk',
        };
    }

    /**
     * The sectors that are written on a record. A senior is never stored,
     * because the age already says it.
     *
     * @return list<self>
     */
    public static function stored(): array
    {
        return array_values(array_filter(self::cases(), fn (self $sector): bool => $sector !== self::Senior));
    }

    /**
     * @return list<string>
     */
    public static function storedValues(): array
    {
        return array_map(fn (self $sector): string => $sector->value, self::stored());
    }

    /**
     * What the record form lets a person tick.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $sector): array => ['value' => $sector->value, 'label' => $sector->label()], self::stored());
    }

    /**
     * Every sector a list can be narrowed to.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function filters(): array
    {
        return array_map(fn (self $sector): array => ['value' => $sector->value, 'label' => $sector->label()], self::cases());
    }

    /**
     * What is written on a record: one of each, in the order above, or nothing.
     *
     * @param  array<int, mixed>|null  $values
     * @return list<string>|null
     */
    public static function normalize(?array $values): ?array
    {
        $kept = array_values(array_filter(self::storedValues(), fn (string $value): bool => in_array($value, $values ?? [], true)));

        return $kept === [] ? null : $kept;
    }
}
