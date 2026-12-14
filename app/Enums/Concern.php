<?php

namespace App\Enums;

/**
 * What a household needs help with, as a visitor can note it.
 */
enum Concern: string
{
    case Water = 'water';
    case Road = 'road';
    case Livelihood = 'livelihood';
    case Medical = 'medical';
    case Scholarship = 'scholarship';
    case Burial = 'burial';
    case Housing = 'housing';
    case Electricity = 'electricity';
    case PeaceAndOrder = 'peace_and_order';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Water => 'Water',
            self::Road => 'Road',
            self::Livelihood => 'Jobs and livelihood',
            self::Medical => 'Medical help',
            self::Scholarship => 'Scholarship',
            self::Burial => 'Burial help',
            self::Housing => 'Housing',
            self::Electricity => 'Electricity',
            self::PeaceAndOrder => 'Peace and order',
            self::Other => 'Other',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
