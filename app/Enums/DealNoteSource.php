<?php

namespace App\Enums;

enum DealNoteSource: string
{
    case Agent = 'agent';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Agent => 'Agente IA',
            self::Manual => 'Manual',
        };
    }
}
