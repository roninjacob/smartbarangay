<?php

namespace App\Enums;

/** Mga klase ng field sa certificate (text, date, number at iba pa). */
enum DocumentFieldType: string
{
    case Text = 'text';
    case Number = 'number';
    case Date = 'date';
    case Dropdown = 'dropdown';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
