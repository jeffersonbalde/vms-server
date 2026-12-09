<?php

namespace App\Enums;

enum IncomeLevel: int
{
    case Low = 0;
    case Middle = 1;
    case High = 2;

    public function label(): string
    {
        return $this->name;
    }
}
