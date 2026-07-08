<?php

use App\Models\Deal;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Clientes')] class extends Component {
    use WithPagination;

    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function customers()
    {
        return Deal::query()
            ->whereHas('pipelineStage', fn ($q) => $q->where('is_won', true))
            ->with(['lead', 'owner', 'pipelineStage'])
            ->when($this->search, fn ($q) => $q->where(function ($q) {
                $term = "%{$this->search}%";
                $q->where('title', 'like', $term)
                    ->orWhereHas('lead', fn ($q) => $q
                        ->where('name', 'like', $term)
                        ->orWhere('company', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('phone', 'like', $term));
            }))
            ->latest('updated_at')
            ->paginate(20);
    }

    public function openDeal(int $dealId): void
    {
        $this->dispatch('openDealDetail', dealId: $dealId);
    }
};
?>

<div>
    <livewire:deal-detail />

    {{-- Header bar --}}
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="relative max-w-sm flex-1">
            <svg class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-primary-grey" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
            </svg>
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Buscar por nome, empresa, e-mail, telefone ou negócio…"
                class="w-full rounded-lg border border-outline bg-bg-white py-2 pl-9 pr-4 text-sm text-primary-dark placeholder-primary-grey focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"/>
        </div>
    </div>

    {{-- Table --}}
    <div class="overflow-hidden rounded-xl border border-outline bg-bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-outline bg-bg-light text-left">
                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-primary-grey">Cliente</th>
                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-primary-grey">Empresa</th>
                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-primary-grey">Contato</th>
                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-primary-grey">Negócio</th>
                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-primary-grey">Serviço</th>
                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-primary-grey">Valor</th>
                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-primary-grey">Fechado em</th>
                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-primary-grey">Responsável</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline">
                    @forelse($this->customers as $deal)
                        <tr wire:key="{{ $deal->id }}" class="transition-colors hover:bg-bg-light">
                            <td class="px-4 py-3">
                                <p class="font-medium text-primary-dark">{{ $deal->lead?->name ?? '—' }}</p>
                            </td>
                            <td class="px-4 py-3 text-primary-grey">{{ $deal->lead?->company ?? '—' }}</td>
                            <td class="px-4 py-3">
                                <p class="text-primary-dark">{{ $deal->lead?->email ?? '—' }}</p>
                                <p class="text-xs text-primary-grey">{{ $deal->lead?->phone ?? '—' }}</p>
                            </td>
                            <td class="px-4 py-3 text-primary-grey">{{ $deal->title }}</td>
                            <td class="px-4 py-3 text-primary-grey">{{ $deal->service_type?->label() ?? '—' }}</td>
                            <td class="px-4 py-3 text-primary-grey">
                                {{ $deal->value ? 'R$ '.number_format((float) $deal->value, 2, ',', '.') : '—' }}
                            </td>
                            <td class="px-4 py-3 text-primary-grey">{{ $deal->updated_at->format('d/m/Y') }}</td>
                            <td class="px-4 py-3 text-primary-grey">{{ $deal->owner?->name ?? '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                <button wire:click="openDeal({{ $deal->id }})"
                                    class="text-sm font-medium text-primary hover:underline">
                                    Abrir negócio
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-4 py-12 text-center text-sm text-primary-grey">
                                Nenhum cliente encontrado. Clientes aparecem aqui quando um negócio é marcado como Ganho.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($this->customers->hasPages())
            <div class="border-t border-outline px-4 py-3">
                {{ $this->customers->links() }}
            </div>
        @endif
    </div>
</div>
