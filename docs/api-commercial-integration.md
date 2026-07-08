# Integração comercial — API do CRM (Make.com + GPT Maker)

> O **CRM é a fonte da verdade** de leads, deals e pipeline. O GPT Maker é a **camada
> conversacional** (WhatsApp via Z-API) e o Make.com orquestra automações. Nenhum agente ou
> automação inventa preços, prazos, garantias ou diagnósticos — **valores e condições comerciais
> são sempre revisados por um humano** no CRM antes de enviar ao cliente.

Arquitetura V0 do canal WhatsApp: **GPT Maker + Z-API**. EvolutionAPI v2 e a Meta API oficial
ficam como opções futuras (legado desativado por padrão).

## Autenticação

Todos os endpoints abaixo exigem um **Bearer token por tenant** (header
`Authorization: Bearer <token>`) e estão sob rate limit (`throttle:60,1`). O token é gerado no CRM
(Configurações → Integração de API) e resolve o tenant + o responsável (Business Owner). Sem token
válido: `401`.

| Método | Rota | Finalidade |
|---|---|---|
| POST | `/api/leads/inbound` | Cria/atualiza lead + deal (entrada de formulário/site/Make) |
| POST | `/api/gptmaker/event` | Eventos comerciais do GPT Maker (contrato principal) |
| POST | `/api/gptmaker/transfer` | Handoff legado (equivale a `event_type=transfer_to_human`) |
| PATCH | `/api/deals/by-email/stage` | Move o deal do lead (por e-mail) para uma fase |
| PATCH | `/api/deals/{deal}/stage` | Move um deal específico para uma fase |
| POST | `/api/deals/{deal}/notes` | Adiciona nota ao deal (`source`: agent/manual/gptmaker) |

Todas as consultas e escritas são **escopadas ao tenant** do token. Um token do tenant A nunca
acessa dados do tenant B.

## Pipeline canônico (slugs)

`novo_lead` → `contatado` → `qualificado` → `proposta_enviada` → `negociando` →
`fechado_ganho` | `fechado_perdido`

## GPT Maker → CRM: `POST /api/gptmaker/event`

Contrato tolerante: campos ausentes são ignorados. Único obrigatório: `event_type`.

### `event_type` suportados

| event_type | Efeito no CRM |
|---|---|
| `create_lead` | Cria/atualiza lead + deal; avança para `contatado` |
| `qualify_lead` | Avança o deal para `qualificado` |
| `request_proposal` | Avança para `qualificado` e registra a solicitação de proposta (o envio real da proposta e a transição para `proposta_enviada` são feitos por um humano) |
| `transfer_to_human` | Registra nota de handoff (com `handoff_reason`); não muda a fase |
| `register_unanswered_question` | Registra a pergunta sem resposta como nota; não muda a fase |

`proposal_requested: true` em qualquer evento também dispara o comportamento de `request_proposal`.
A movimentação de fase **nunca regride** um deal nem altera deals já encerrados.

### Campos aceitos (todos opcionais, exceto `event_type`)

```
event_type              (obrigatório) create_lead | qualify_lead | request_proposal
                                       | transfer_to_human | register_unanswered_question
name                    string
phone                   string   (normalizado para E.164; usado para casar o lead)
email                   string   (usado para casar o lead)
company                 string
city                    string
state                   string   (UF, 2 letras)
interest                string
service_interest        string
message                 string
conversation_summary    string
source                  string
channel                 string
external_conversation_id string
handoff_reason          string
proposal_requested      boolean
technical_details       string | object
deal_title              string
```

### Resposta (201)

```json
{
  "status": "ok",
  "event_type": "request_proposal",
  "lead_id": 123,
  "deal_id": 456,
  "stage": "qualificado"
}
```

Payload inválido (ex.: `event_type` desconhecido) → `422` com erros de validação.

### Exemplo (create_lead)

```json
{
  "event_type": "create_lead",
  "name": "Maria Souza",
  "phone": "5511988887777",
  "company": "Souza Engenharia",
  "email": "maria@souza.com",
  "interest": "Mapeamento GPR",
  "channel": "whatsapp",
  "external_conversation_id": "conv_abc123"
}
```

## Make.com — payloads mínimos

### Criar/atualizar lead + deal (`POST /api/leads/inbound`)

```json
{
  "name": "João Lima",
  "company": "Construtora Lima",
  "email": "joao@lima.com",
  "phone": "5511977776666",
  "source": "site",
  "deal_title": "Locação de tubulação - Obra Centro"
}
```

Resposta `201`: `{ "lead_id": 1, "deal_id": 2, "stage": "contatado" }`.

### Marcar proposta enviada (`PATCH /api/deals/by-email/stage`)

```json
{
  "email": "joao@lima.com",
  "stage_slug": "proposta_enviada"
}
```

Resposta `200`: `{ "ok": true, "deal_id": 2, "stage": "proposta_enviada" }`.

> **Atenção:** o valor da proposta é definido e revisado por um humano no CRM. O agente/automação
> apenas sinaliza a intenção comercial e move a fase — nunca cria ou envia preços por conta própria.

Alternativa por ID do deal: `PATCH /api/deals/{deal}/stage` com `{ "stage_slug": "proposta_enviada" }`.

## Follow-up automático (pós `proposta_enviada`)

O comando `followup:send` (agendado) envia lembretes em D+2, D+5 e D+10 para deals em
`proposta_enviada`, via **Z-API** (V0). Se o Z-API estiver desativado/sem configuração, o comando
não quebra: registra em log (modo de desenvolvimento). Deals sem telefone são ignorados com
segurança. Cada follow-up é enviado uma única vez (`followup_1/2/3_sent_at`).
