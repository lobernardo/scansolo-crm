<?php

namespace App\Enums;

enum GptmakerEventType: string
{
    case CreateLead = 'create_lead';
    case QualifyLead = 'qualify_lead';
    case RequestProposal = 'request_proposal';
    case TransferToHuman = 'transfer_to_human';
    case RegisterUnansweredQuestion = 'register_unanswered_question';

    public function label(): string
    {
        return match ($this) {
            self::CreateLead => 'Novo lead',
            self::QualifyLead => 'Lead qualificado',
            self::RequestProposal => 'Proposta solicitada',
            self::TransferToHuman => 'Atendimento humano solicitado',
            self::RegisterUnansweredQuestion => 'Pergunta sem resposta',
        };
    }
}
