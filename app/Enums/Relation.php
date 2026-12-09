<?php

namespace App\Enums;

/**
 * What the added person is to the person being viewed.
 */
enum Relation: string
{
    case Father = 'father';
    case Mother = 'mother';
    case Spouse = 'spouse';
    case Son = 'son';
    case Daughter = 'daughter';
    case Brother = 'brother';
    case Sister = 'sister';

    public function requiredSex(): ?Sex
    {
        return match ($this) {
            self::Father, self::Son, self::Brother => Sex::Male,
            self::Mother, self::Daughter, self::Sister => Sex::Female,
            self::Spouse => null,
        };
    }
}
