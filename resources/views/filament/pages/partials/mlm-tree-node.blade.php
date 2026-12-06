@php
    // Unchanged from the original: same data, same expand/select behaviour.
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

    // "r,g,b" for rgba() tints — see the note in mlm-tree.blade.php.
    $lvlRgb  = implode(',', sscanf($levelColor, '#%02x%02x%02x') ?: [100, 116, 139]);
    $initial = strtoupper(mb_substr(trim((string) ($node->name ?: 'P')), 0, 1));
@endphp

<div style="--lvl: {{ $levelColor }}; --lvl-rgb: {{ $lvlRgb }};">
    <div class="mlm-node {{ $isSelected ? 'is-selected' : '' }}">
        <div class="mlm-node-left">
            @if ($hasKids)
                <button
                    type="button"
                    wire:click="toggleExpand({{ $node->id }})"
                    class="mlm-toggle"
                    title="{{ $isExpanded ? 'Collapse downline' : 'Expand downline' }}"
                    aria-expanded="{{ $isExpanded ? 'true' : 'false' }}"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"
                         style="width:.8rem;height:.8rem;transition:transform .18s ease;{{ $isExpanded ? 'transform:rotate(90deg);' : '' }}">
                        <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd" />
                    </svg>
                </button>
            @else
                <span class="mlm-dot">&bull;</span>
            @endif

            <span class="mlm-avatar" title="Level {{ $node->mlm_level }}">{{ $initial }}</span>

            <div class="mlm-ident">
                <span class="mlm-name">
                    <span style="color:{{ $levelColor }};font-weight:800;font-size:.68rem;">L{{ $node->mlm_level }}</span>
                    {{ $node->name ?: 'Player' }}
                </span>
                <span class="mlm-meta">
                    {{ $node->mobile }}
                    <span class="mlm-code">{{ $node->referral_code }}</span>
                </span>
            </div>
        </div>

        <div class="mlm-node-right">
            <span class="mlm-money {{ $bal >= 0 ? 'mlm-pos' : 'mlm-neg' }}" title="Main balance">
                &#8377;{{ number_format($bal, 0) }}
            </span>

            @if ($node->mlm_level <= 4)
                <span class="mlm-money {{ $net >= 0 ? 'mlm-pos' : 'mlm-neg' }}" style="opacity:.8;font-weight:600;" title="MLM net earnings">
                    {{ $net >= 0 ? '+' : '' }}&#8377;{{ number_format($net, 0) }}
                </span>
            @endif

            @if ($hasKids)
                <span class="mlm-sub" title="Direct downline">{{ $node->mlm_children_count }}</span>
            @endif

            <button type="button" wire:click="selectUser({{ $node->id }})" class="mlm-inspect">
                Inspect
            </button>
        </div>
    </div>

    @if ($hasKids && $isExpanded && $depth < 6)
        <div class="mlm-kids">
            @foreach ($this->getChildrenFor($node->id) as $child)
                @include('filament.pages.partials.mlm-tree-node', ['node' => $child, 'depth' => $depth + 1])
            @endforeach
        </div>
    @endif
</div>
