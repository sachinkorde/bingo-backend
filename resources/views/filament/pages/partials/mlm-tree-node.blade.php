@php
    $isExpanded = ! empty($this->expanded[$node->id]);
    $isSelected = $this->selectedUserId === $node->id;
    $bal        = (float) ($node->wallet?->balance ?? 0);
    $net        = (float) ($node->mlm_commissions_sum_amount ?? 0);
    $hasKids    = ($node->mlm_children_count ?? 0) > 0;
    $levelColor = match ((int) $node->mlm_level) {
        1 => '#0ea5e9',
        2 => '#8b5cf6',
        3 => '#f59e0b',
        4 => '#10b981',
        default => '#64748b',
    };
@endphp

<div style="margin-left:{{ $depth > 0 ? '1.25rem' : '0' }};border-left:{{ $depth > 0 ? '2px solid rgba(148,163,184,0.25)' : 'none' }};padding-left:{{ $depth > 0 ? '0.65rem' : '0' }};">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:0.5rem;padding:0.45rem 0.6rem;border-radius:0.5rem;border:1px solid {{ $isSelected ? '#f59e0b' : 'rgba(148,163,184,0.22)' }};background:{{ $isSelected ? 'rgba(245,158,11,0.08)' : 'transparent' }};">
        <div style="display:flex;align-items:center;gap:0.45rem;min-width:0;">
            @if ($hasKids)
                <button
                    type="button"
                    wire:click="toggleExpand({{ $node->id }})"
                    style="width:1.4rem;height:1.4rem;display:inline-flex;align-items:center;justify-content:center;border-radius:0.35rem;background:rgba(148,163,184,0.16);font-size:0.75rem;cursor:pointer;flex-shrink:0;"
                >
                    {{ $isExpanded ? '▾' : '▸' }}
                </button>
            @else
                <span style="width:1.4rem;text-align:center;opacity:0.35;font-size:0.7rem;flex-shrink:0;">•</span>
            @endif

            <span style="font-size:0.7rem;font-weight:700;padding:0.1rem 0.4rem;border-radius:9999px;background:{{ $levelColor }};color:#fff;flex-shrink:0;">
                L{{ $node->mlm_level }}
            </span>

            <div style="min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                <span style="font-size:0.82rem;font-weight:600;">{{ $node->name ?: 'Player' }}</span>
                <span style="font-size:0.74rem;opacity:0.7;">· {{ $node->mobile }}</span>
                <code style="font-size:0.7rem;opacity:0.65;margin-left:0.25rem;">{{ $node->referral_code }}</code>
            </div>
        </div>

        <div style="display:flex;align-items:center;gap:0.6rem;flex-shrink:0;font-size:0.74rem;">
            <span title="Main Balance" style="font-weight:700;color:{{ $bal >= 0 ? '#10b981' : '#ef4444' }};">
                ₹{{ number_format($bal, 0) }}
            </span>

            @if ($node->mlm_level <= 4)
                <span title="MLM Net Earnings" style="font-weight:600;opacity:0.85;color:{{ $net >= 0 ? '#10b981' : '#ef4444' }};">
                    ({{ $net >= 0 ? '+' : '' }}₹{{ number_format($net, 0) }})
                </span>
            @endif

            @if ($hasKids)
                <span style="font-size:0.7rem;opacity:0.65;">{{ $node->mlm_children_count }} sub</span>
            @endif

            <button
                type="button"
                wire:click="selectUser({{ $node->id }})"
                style="padding:0.2rem 0.5rem;border-radius:0.35rem;background:rgba(148,163,184,0.18);font-size:0.72rem;font-weight:600;cursor:pointer;"
            >
                Inspect
            </button>
        </div>
    </div>

    @if ($hasKids && $isExpanded && $depth < 6)
        <div style="display:flex;flex-direction:column;gap:0.35rem;margin-top:0.35rem;">
            @foreach ($this->getChildrenFor($node->id) as $child)
                @include('filament.pages.partials.mlm-tree-node', ['node' => $child, 'depth' => $depth + 1])
            @endforeach
        </div>
    @endif
</div>
