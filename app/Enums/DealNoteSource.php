<?php

namespace App\Enums;

enum DealNoteSource: string
{
    case Agent = 'agent';
    case Manual = 'manual';
    case Gptmaker = 'gptmaker';

    public function label(): string
    {
        return match ($this) {
            self::Agent => 'Agente IA',
            self::Manual => 'Manual',
            self::Gptmaker => 'GPT Maker',
        };
    }
}
