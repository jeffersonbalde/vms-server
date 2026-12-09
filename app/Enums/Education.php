<?php

namespace App\Enums;

enum Education: int
{
    case NoFormalEducation = 0;
    case Elementary = 1;
    case HighSchool = 2;
    case College = 3;

    public function label(): string
    {
        return match ($this) {
            self::NoFormalEducation => 'No formal education',
            self::Elementary => 'Elementary',
            self::HighSchool => 'High school',
            self::College => 'College',
        };
    }
}
