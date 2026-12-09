<?php

namespace App\Enums;

enum Sex: string
{
    case Male = 'M';
    case Female = 'F';

    public function label(): string
    {
        return $this->name;
    }
}
