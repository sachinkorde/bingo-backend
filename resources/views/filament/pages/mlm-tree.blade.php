<x-filament-panels::page>
    {{--
        Styling note: these rules are written as plain CSS with a .mlm- prefix
        rather than Tailwind utilities, because a custom Filament page is not
        part of Tailwind's content scan — unseen utility classes are not
        compiled into the panel stylesheet and would silently do nothing.
        Everything here is self-contained and needs no build step.

        Tier and level colours arrive from PHP as hex. Each is also passed as
        an "r,g,b" triple so tints can be built with rgba() instead of
        color-mix(), which keeps older in-app webviews happy.
    --}}
    <style>
        .mlm-wrap { display: flex; flex-direction: column; gap: 1.1rem; }

        /* ── Per-round split under each round row ──────────────────────── */
        .mlm-split-row td { padding-top: 0 !important; border-top: 0 !important; }
        .mlm-split-title { font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; opacity: .6; margin-bottom: .3rem; }
        .mlm-split { display: flex; flex-wrap: wrap; gap: .4rem; }
        .mlm-split-item { display: flex; flex-wrap: wrap; gap: .1rem .45rem; align-items: baseline; padding: .35rem .6rem;
                          border-radius: .5rem; background: rgba(148, 163, 184, .1); font-size: .82rem; }
        .mlm-split-who { font-weight: 700; }
        .mlm-split-row.is-test { opacity: .6; }

        /* ── Tier summary cards ─────────────────────────────────────────── */
        .mlm-tiers {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 168px), 1fr));
            gap: .7rem;
        }
        .mlm-tier {
            position: relative;
            overflow: hidden;
            padding: .85rem .9rem .8rem;
            border-radius: .8rem;
            border: 1px solid rgba(148, 163, 184, .22);
            background: #fff;
            box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
            transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
        }
        .dark .mlm-tier {
            background: rgba(255, 255, 255, .028);
            border-color: rgba(255, 255, 255, .08);
            box-shadow: none;
        }
        .mlm-tier:hover {
            transform: translateY(-2px);
            border-color: rgba(var(--tier-rgb), .55);
            box-shadow: 0 12px 26px -14px rgba(var(--tier-rgb), .75);
        }
        .mlm-tier::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 3px;
            background: var(--tier);
        }
        .mlm-tier::after {
            content: '';
            position: absolute;
            top: -44px; right: -44px;
            width: 108px; height: 108px;
            border-radius: 50%;
            background: var(--tier);
            opacity: .07;
            pointer-events: none;
        }
        .mlm-tier-head {
            display: flex; align-items: center; justify-content: space-between;
            gap: .4rem; margin-bottom: .55rem;
        }
        .mlm-tier-label {
            font-size: .72rem; font-weight: 700; letter-spacing: .02em;
            color: var(--tier); text-transform: uppercase;
        }
        .mlm-rate {
            flex-shrink: 0;
            font-size: .68rem; font-weight: 700;
            padding: .12rem .42rem; border-radius: 9999px;
            color: var(--tier);
            background: rgba(var(--tier-rgb), .14);
            border: 1px solid rgba(var(--tier-rgb), .3);
        }
        .mlm-tier-value { font-size: 1.55rem; font-weight: 800; line-height: 1.1; letter-spacing: -.02em; }
        .mlm-tier-unit { font-size: .72rem; font-weight: 500; opacity: .6; margin-left: .15rem; }
        .mlm-tier-sub { margin-top: .3rem; font-size: .7rem; opacity: .72; }
        .mlm-tier-net { margin-top: .45rem; font-size: .76rem; font-weight: 700; display: flex; align-items: center; gap: .3rem; }

        /* ── Generic panel ──────────────────────────────────────────────── */
        .mlm-card {
            border-radius: .85rem;
            border: 1px solid rgba(148, 163, 184, .22);
            background: #fff;
            box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
        }
        .dark .mlm-card {
            background: rgba(255, 255, 255, .025);
            border-color: rgba(255, 255, 255, .08);
            box-shadow: none;
        }
        .mlm-card-head {
            display: flex; align-items: center; justify-content: space-between;
            gap: .6rem; padding: .8rem 1rem;
            border-bottom: 1px solid rgba(148, 163, 184, .18);
        }
        .dark .mlm-card-head { border-color: rgba(255, 255, 255, .07); }
        .mlm-card-title { font-size: .88rem; font-weight: 700; display: flex; align-items: center; gap: .45rem; }
        .mlm-card-body { padding: .9rem 1rem 1rem; }
        .mlm-pill {
            font-size: .7rem; font-weight: 600; padding: .15rem .5rem;
            border-radius: 9999px; background: rgba(148, 163, 184, .16); opacity: .9;
        }

        /* ── Search ─────────────────────────────────────────────────────── */
        .mlm-search-row { display: flex; flex-wrap: wrap; align-items: center; gap: .7rem; }
        .mlm-search-box { position: relative; flex: 1; min-width: 260px; }
        .mlm-search-box svg {
            position: absolute; left: .7rem; top: 50%; transform: translateY(-50%);
            width: 1rem; height: 1rem; opacity: .45; pointer-events: none;
        }
        .mlm-search-box input {
            width: 100%; padding: .55rem .8rem .55rem 2.15rem;
            font-size: .82rem; border-radius: .6rem;
            border: 1px solid rgba(148, 163, 184, .3);
            background: rgba(148, 163, 184, .06);
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .dark .mlm-search-box input { background: rgba(255, 255, 255, .04); border-color: rgba(255, 255, 255, .1); color: #fff; }
        .mlm-search-box input:focus {
            outline: none;
            border-color: #f59e0b;
            box-shadow: 0 0 0 3px rgba(245, 158, 11, .18);
        }
        .mlm-hint { font-size: .74rem; opacity: .65; }
        .mlm-chips { margin-top: .75rem; display: flex; flex-wrap: wrap; gap: .4rem; }
        .mlm-chip {
            display: inline-flex; align-items: center; gap: .35rem;
            padding: .32rem .6rem; border-radius: .5rem; cursor: pointer;
            font-size: .76rem;
            border: 1px solid rgba(148, 163, 184, .28);
            background: rgba(148, 163, 184, .06);
            transition: border-color .15s ease, background .15s ease;
        }
        .mlm-chip:hover { border-color: #f59e0b; background: rgba(245, 158, 11, .1); }

        /* ── Split layout ───────────────────────────────────────────────── */
        .mlm-split {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 390px), 1fr));
            gap: .9rem; align-items: start;
        }

        /* ── Tree nodes ─────────────────────────────────────────────────── */
        .mlm-kids {
            position: relative;
            margin-top: .4rem; padding-left: 1.2rem;
            display: flex; flex-direction: column; gap: .4rem;
        }
        .mlm-kids::before {
            content: '';
            position: absolute; left: .42rem; top: -.4rem; bottom: 1.1rem;
            width: 1px; background: rgba(148, 163, 184, .32);
        }
        .dark .mlm-kids::before { background: rgba(255, 255, 255, .13); }
        .mlm-kids > div > .mlm-node::before {
            content: '';
            position: absolute; left: -.78rem; top: 50%;
            width: .72rem; height: 1px; background: rgba(148, 163, 184, .32);
        }
        .dark .mlm-kids > div > .mlm-node::before { background: rgba(255, 255, 255, .13); }
        .mlm-node {
            position: relative;
            display: flex; align-items: center; justify-content: space-between;
            gap: .6rem; padding: .5rem .6rem;
            border-radius: .6rem;
            border: 1px solid rgba(148, 163, 184, .2);
            background: rgba(148, 163, 184, .035);
            transition: border-color .15s ease, background .15s ease, transform .15s ease;
        }
        .dark .mlm-node { border-color: rgba(255, 255, 255, .07); background: rgba(255, 255, 255, .018); }
        .mlm-node:hover { border-color: rgba(var(--lvl-rgb), .5); background: rgba(var(--lvl-rgb), .07); }
        .mlm-node.is-selected {
            border-color: var(--lvl);
            background: rgba(var(--lvl-rgb), .12);
            box-shadow: 0 0 0 1px var(--lvl), 0 10px 22px -14px rgba(var(--lvl-rgb), .9);
        }
        .mlm-node-left { display: flex; align-items: center; gap: .45rem; min-width: 0; }
        .mlm-toggle {
            flex-shrink: 0; width: 1.35rem; height: 1.35rem;
            display: inline-flex; align-items: center; justify-content: center;
            border-radius: .35rem; cursor: pointer; font-size: .6rem; line-height: 1;
            background: rgba(148, 163, 184, .18);
            transition: background .15s ease, transform .15s ease;
        }
        .mlm-toggle:hover { background: rgba(var(--lvl-rgb), .35); }
        .mlm-dot { flex-shrink: 0; width: 1.35rem; text-align: center; opacity: .3; font-size: .7rem; }
        .mlm-avatar {
            flex-shrink: 0; width: 1.65rem; height: 1.65rem;
            display: inline-flex; align-items: center; justify-content: center;
            border-radius: .45rem; font-size: .66rem; font-weight: 800; color: #fff;
            background: var(--lvl);
            box-shadow: 0 2px 6px -2px rgba(var(--lvl-rgb), .9);
        }
        .mlm-ident { min-width: 0; line-height: 1.25; }
        .mlm-name { font-size: .81rem; font-weight: 650; display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .mlm-meta { font-size: .7rem; opacity: .62; display: flex; align-items: center; gap: .3rem; }
        .mlm-code {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: .66rem; padding: 0 .25rem; border-radius: .25rem;
            background: rgba(148, 163, 184, .18);
        }
        .mlm-node-right { display: flex; align-items: center; gap: .5rem; flex-shrink: 0; font-size: .74rem; }
        .mlm-money { font-weight: 700; font-variant-numeric: tabular-nums; }
        .mlm-sub {
            font-size: .66rem; font-weight: 600; padding: .1rem .35rem;
            border-radius: 9999px; background: rgba(148, 163, 184, .2); opacity: .85;
        }
        .mlm-inspect {
            padding: .22rem .55rem; border-radius: .4rem; cursor: pointer;
            font-size: .71rem; font-weight: 650;
            border: 1px solid rgba(148, 163, 184, .3);
            background: rgba(148, 163, 184, .12);
            transition: background .15s ease, border-color .15s ease, color .15s ease;
        }
        .mlm-inspect:hover { background: #f59e0b; border-color: #f59e0b; color: #1c1917; }

        /* ── Inspector ──────────────────────────────────────────────────── */
        .mlm-insp-head { display: flex; align-items: flex-start; justify-content: space-between; gap: .6rem; }
        .mlm-eyebrow { font-size: .67rem; font-weight: 800; letter-spacing: .07em; color: var(--lvl); text-transform: uppercase; }
        .mlm-insp-name { font-size: 1.02rem; font-weight: 750; margin-top: .1rem; }
        .mlm-edit { font-size: .75rem; font-weight: 650; color: #f59e0b; flex-shrink: 0; }
        .mlm-edit:hover { text-decoration: underline; }
        .mlm-path {
            margin-top: .8rem; padding: .5rem .65rem; border-radius: .55rem;
            background: rgba(148, 163, 184, .1);
            border: 1px solid rgba(148, 163, 184, .18);
            font-size: .74rem; display: flex; flex-wrap: wrap; align-items: center; gap: .3rem;
        }
        .mlm-crumb { cursor: pointer; padding: .05rem .3rem; border-radius: .3rem; transition: background .15s ease; }
        .mlm-crumb:hover { background: rgba(245, 158, 11, .18); }
        .mlm-crumb.is-current { font-weight: 750; background: rgba(245, 158, 11, .2); cursor: default; }
        .mlm-arrow { opacity: .35; font-size: .7rem; }
        .mlm-stats { margin-top: .7rem; display: grid; grid-template-columns: repeat(3, 1fr); gap: .45rem; }
        .mlm-stat {
            position: relative; overflow: hidden;
            padding: .5rem .55rem; border-radius: .55rem;
            border: 1px solid rgba(148, 163, 184, .22);
            background: rgba(148, 163, 184, .045);
        }
        .mlm-stat::before { content: ''; position: absolute; top: 0; left: 0; bottom: 0; width: 2px; background: var(--c); }
        .mlm-stat-k { font-size: .66rem; opacity: .65; }
        .mlm-stat-v { font-size: .92rem; font-weight: 750; font-variant-numeric: tabular-nums; margin-top: .1rem; }
        .mlm-link {
            margin-top: .7rem;
            display: flex; align-items: center; justify-content: space-between; gap: .5rem;
            padding: .45rem .5rem .45rem .65rem; border-radius: .55rem;
            border: 1px dashed rgba(148, 163, 184, .45);
            font-size: .73rem;
        }
        .mlm-copy {
            flex-shrink: 0; padding: .25rem .6rem; border-radius: .38rem;
            background: #f59e0b; color: #1c1917; font-weight: 700; font-size: .72rem; cursor: pointer;
            transition: filter .15s ease;
        }
        .mlm-copy:hover { filter: brightness(1.08); }
        .mlm-tbl-wrap {
            margin-top: .45rem; max-height: 340px; overflow-y: auto;
            border: 1px solid rgba(148, 163, 184, .2); border-radius: .55rem;
        }
        .mlm-tbl { width: 100%; border-collapse: collapse; font-size: .73rem; }
        .mlm-tbl thead th {
            position: sticky; top: 0; z-index: 1;
            text-align: left; font-weight: 700; font-size: .68rem;
            letter-spacing: .03em; text-transform: uppercase; opacity: .75;
            padding: .45rem .55rem;
            background: #f1f5f9;
            border-bottom: 1px solid rgba(148, 163, 184, .25);
        }
        .dark .mlm-tbl thead th { background: #1e293b; }
        .mlm-tbl tbody td { padding: .42rem .55rem; border-top: 1px solid rgba(148, 163, 184, .14); }
        .mlm-tbl tbody tr:hover td { background: rgba(148, 163, 184, .07); }
        .mlm-num { text-align: right; font-weight: 700; font-variant-numeric: tabular-nums; }

        /* ── Empty states ───────────────────────────────────────────────── */
        .mlm-empty { padding: 2.1rem 1.2rem; text-align: center; }
        .mlm-empty-icon {
            width: 2.6rem; height: 2.6rem; margin: 0 auto .6rem;
            display: flex; align-items: center; justify-content: center;
            border-radius: .7rem; background: rgba(148, 163, 184, .15);
        }
        .mlm-empty-icon svg { width: 1.3rem; height: 1.3rem; opacity: .6; }
        .mlm-empty-title { font-size: .86rem; font-weight: 700; margin-bottom: .22rem; }
        .mlm-empty-text { font-size: .76rem; opacity: .65; max-width: 30rem; margin: 0 auto; line-height: 1.5; }

        .mlm-pos { color: #10b981; }
        .mlm-neg { color: #ef4444; }

        /* ── Tier drill-down ────────────────────────────────────────────── */
        .mlm-tier { cursor: pointer; user-select: none; }
        .mlm-tier:focus-visible { outline: 2px solid var(--tier); outline-offset: 2px; }
        .mlm-tier.is-open {
            border-color: var(--tier);
            box-shadow: 0 0 0 2px rgba(var(--tier-rgb), .3), 0 6px 18px rgba(var(--tier-rgb), .18);
        }
        .mlm-tier-more {
            margin-top: .5rem; font-size: .66rem; font-weight: 650; opacity: .5;
            display: flex; align-items: center; gap: .25rem;
        }
        .mlm-tier-more svg { width: .72rem; height: .72rem; transition: transform .18s ease; }
        .mlm-tier:hover .mlm-tier-more { opacity: .85; }
        .mlm-tier.is-open .mlm-tier-more { opacity: 1; color: var(--tier); }
        .mlm-tier.is-open .mlm-tier-more svg { transform: rotate(180deg); }

        .mlm-tabs { display: flex; gap: .25rem; flex-wrap: wrap; }
        .mlm-tab {
            padding: .3rem .68rem; border-radius: .45rem; font-size: .74rem; font-weight: 650;
            cursor: pointer; border: 1px solid transparent; background: rgba(148, 163, 184, .12);
            transition: background .15s ease, color .15s ease, border-color .15s ease;
        }
        .mlm-tab:hover { background: rgba(148, 163, 184, .22); }
        .mlm-tab.is-on {
            background: rgba(var(--tier-rgb), .16); color: var(--tier);
            border-color: rgba(var(--tier-rgb), .45);
        }
        .mlm-close {
            width: 1.6rem; height: 1.6rem; border-radius: .4rem; cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            background: rgba(148, 163, 184, .12); border: none; font-size: .9rem; line-height: 1; opacity: .7;
        }
        .mlm-close:hover { background: rgba(239, 68, 68, .16); color: #ef4444; opacity: 1; }

        .mlm-kpis {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(135px, 1fr));
            gap: .5rem; margin-bottom: .9rem;
        }
        .mlm-kpi {
            position: relative; overflow: hidden; padding: .55rem .7rem;
            border-radius: .6rem; border: 1px solid rgba(148, 163, 184, .2);
            background: rgba(148, 163, 184, .05);
        }
        .dark .mlm-kpi { background: rgba(255, 255, 255, .03); border-color: rgba(255, 255, 255, .07); }
        .mlm-kpi::before { content: ''; position: absolute; top: 0; left: 0; bottom: 0; width: 2px; background: var(--k, #64748b); }
        .mlm-kpi-k { font-size: .65rem; opacity: .62; }
        .mlm-kpi-v { font-size: 1rem; font-weight: 760; font-variant-numeric: tabular-nums; margin-top: .12rem; }

        .mlm-dir { font-size: .63rem; font-weight: 750; padding: .1rem .4rem; border-radius: .3rem; white-space: nowrap; }
        .mlm-dir-loss { background: rgba(16, 185, 129, .15); color: #10b981; }
        .mlm-dir-win  { background: rgba(239, 68, 68, .15); color: #ef4444; }
        .mlm-win-no {
            display: inline-flex; align-items: center; justify-content: center;
            min-width: 1.35rem; height: 1.35rem; padding: 0 .3rem; border-radius: .35rem;
            font-size: .68rem; font-weight: 800; background: rgba(148, 163, 184, .18);
        }
        .mlm-win-no.is-j { background: rgba(245, 158, 11, .2); color: #f59e0b; }
        .mlm-lvl-tag {
            font-size: .62rem; font-weight: 750; padding: .08rem .32rem;
            border-radius: .28rem; background: rgba(148, 163, 184, .18);
        }
        .mlm-detail-note { font-size: .7rem; opacity: .55; margin-top: .55rem; }
    </style>

    @php
        /** Hex -> "r,g,b" so rgba() tints can be built without color-mix(). */
        $rgb = function (string $hex): string {
            $p = sscanf($hex, '#%02x%02x%02x');
            return implode(',', $p ?: [100, 116, 139]);
        };
    @endphp

    <div class="mlm-wrap">

        {{-- ── Tier summary ──────────────────────────────────────────── --}}
        <div class="mlm-tiers">
            @foreach ($this->tierSummary as $tier)
                <div class="mlm-tier {{ $this->focusLevel === $tier['level'] ? 'is-open' : '' }}"
                     style="--tier: {{ $tier['badge_color'] }}; --tier-rgb: {{ $rgb($tier['badge_color']) }};"
                     role="button" tabindex="0"
                     wire:click="focusTier({{ $tier['level'] }})"
                     wire:key="tier-{{ $tier['level'] }}"
                     title="Click for the full round-by-round breakdown">
                    <div class="mlm-tier-head">
                        <span class="mlm-tier-label">{{ $tier['label'] }}</span>
                        <span class="mlm-rate">{{ $tier['rate'] }}</span>
                    </div>

                    @if ($tier['users'] !== null)
                        <div class="mlm-tier-value">
                            {{ number_format($tier['users']) }}<span class="mlm-tier-unit">{{ $tier['users'] === 1 ? 'user' : 'users' }}</span>
                        </div>
                        <div class="mlm-tier-sub">
                            Wallets &middot; &#8377;{{ number_format($tier['balance'], 2) }}
                            @if ($tier['negative_count'] > 0)
                                <span class="mlm-neg" style="font-weight:700;">&middot; {{ $tier['negative_count'] }} negative</span>
                            @endif
                        </div>
                    @else
                        <div class="mlm-tier-value" style="font-size:1.1rem;">House Root</div>
                        <div class="mlm-tier-sub">Unallocated tiers roll up here</div>
                    @endif

                    <div class="mlm-tier-net {{ $tier['net_mlm'] >= 0 ? 'mlm-pos' : 'mlm-neg' }}">
                        <span style="opacity:.6;font-weight:600;">MLM net</span>
                        {{ $tier['net_mlm'] >= 0 ? '+' : '' }}&#8377;{{ number_format($tier['net_mlm'], 2) }}
                    </div>

                    <div class="mlm-tier-more">
                        {{ $this->focusLevel === $tier['level'] ? 'Hide breakdown' : 'View breakdown' }}
                        <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06z" clip-rule="evenodd"/></svg>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- ── Tier drill-down ──────────────────────────────────────── --}}
        @if ($this->levelMeta)
            @php
                $meta = $this->levelMeta;
                $fmt  = fn ($v) => ($v >= 0 ? '+' : '-') . '&#8377;' . number_format(abs($v), 2);
            @endphp

            <div class="mlm-card" style="--tier: {{ $meta['color'] }}; --tier-rgb: {{ $rgb($meta['color']) }};">
                <div class="mlm-card-head">
                    <div class="mlm-card-title">
                        <span style="width:.6rem;height:.6rem;border-radius:2px;background:{{ $meta['color'] }};"></span>
                        {{ $meta['label'] }} &mdash; full breakdown
                        <span class="mlm-pill">{{ $meta['rate'] }}</span>
                    </div>
                    <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;">
                        <div class="mlm-tabs">
                            <button type="button" class="mlm-tab {{ $this->detailTab === 'rounds' ? 'is-on' : '' }}"
                                    wire:click="setDetailTab('rounds')">By round</button>
                            @if ($meta['level'] > 0)
                                <button type="button" class="mlm-tab {{ $this->detailTab === 'members' ? 'is-on' : '' }}"
                                        wire:click="setDetailTab('members')">Partners</button>
                            @endif
                            <button type="button" class="mlm-tab {{ $this->detailTab === 'ledger' ? 'is-on' : '' }}"
                                    wire:click="setDetailTab('ledger')">Every transaction</button>
                        </div>
                        <button type="button" class="mlm-close" wire:click="focusTier(null)" title="Close">&times;</button>
                    </div>
                </div>

                <div class="mlm-card-body">
                    {{-- headline figures --}}
                    <div class="mlm-kpis">
                        @if ($meta['users'] !== null)
                            <div class="mlm-kpi" style="--k: {{ $meta['color'] }};">
                                <div class="mlm-kpi-k">Partners at this level</div>
                                <div class="mlm-kpi-v">{{ number_format($meta['users']) }}</div>
                            </div>
                        @endif
                        <div class="mlm-kpi" style="--k: #6366f1;">
                            <div class="mlm-kpi-k">Rounds involved</div>
                            <div class="mlm-kpi-v">{{ number_format($meta['rounds_count']) }}</div>
                        </div>
                        <div class="mlm-kpi" style="--k: #10b981;">
                            <div class="mlm-kpi-k">Earned (players lost)</div>
                            <div class="mlm-kpi-v mlm-pos">&#8377;{{ number_format($meta['credited'], 2) }}</div>
                        </div>
                        <div class="mlm-kpi" style="--k: #ef4444;">
                            <div class="mlm-kpi-k">Paid out (players won)</div>
                            <div class="mlm-kpi-v mlm-neg">&#8377;{{ number_format(abs($meta['debited']), 2) }}</div>
                        </div>
                        <div class="mlm-kpi" style="--k: {{ $meta['net'] >= 0 ? '#10b981' : '#ef4444' }};">
                            <div class="mlm-kpi-k">Net</div>
                            <div class="mlm-kpi-v {{ $meta['net'] >= 0 ? 'mlm-pos' : 'mlm-neg' }}">{!! $fmt($meta['net']) !!}</div>
                        </div>
                        <div class="mlm-kpi" style="--k: #64748b;">
                            <div class="mlm-kpi-k">Ledger entries</div>
                            <div class="mlm-kpi-v">{{ number_format($meta['rows_count']) }}</div>
                        </div>
                    </div>

                    {{-- ── Tab: by round ──────────────────────────────── --}}
                    @if ($this->detailTab === 'rounds')
                        @if ($this->levelRounds->isEmpty())
                            <div class="mlm-empty">
                                <div class="mlm-empty-title">No rounds yet for this level</div>
                                <div class="mlm-empty-text">
                                    This level has not taken part in a settled round, so there is nothing to
                                    break down. Level 5 earns 0%, so it never appears here as a beneficiary.
                                </div>
                            </div>
                        @else
                            <div class="mlm-tbl-wrap">
                                <table class="mlm-tbl">
                                    <thead>
                                        <tr>
                                            <th>Round</th>
                                            <th>Settled</th>
                                            <th>Result</th>
                                            <th class="mlm-num">Players</th>
                                            <th class="mlm-num">Earned (loss)</th>
                                            <th class="mlm-num">Paid (win)</th>
                                            <th class="mlm-num">Net</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($this->levelRounds as $r)
                                            <tr wire:key="lr-{{ $r->round_id }}">
                                                <td style="font-weight:700;">#{{ $r->slot_no ?? $r->round_id }}</td>
                                                <td style="opacity:.7;">
                                                    {{ $r->settled_at ? \Illuminate\Support\Carbon::parse($r->settled_at)->format('d M Y, H:i') : '—' }}
                                                </td>
                                                <td>
                                                    <span class="mlm-win-no {{ $r->winning_is_j ? 'is-j' : '' }}">
                                                        {{ $r->winning_is_j ? 'J' : $r->winning_number }}
                                                    </span>
                                                    <span style="opacity:.55;margin-left:.35rem;">
                                                        bet &#8377;{{ number_format((float) $r->total_bet, 0) }}
                                                        &middot; paid &#8377;{{ number_format((float) $r->total_payout, 0) }}
                                                    </span>
                                                </td>
                                                <td class="mlm-num">{{ $r->players_count }}</td>
                                                <td class="mlm-num mlm-pos">
                                                    {!! (float) $r->credited > 0 ? '&#8377;' . number_format((float) $r->credited, 2) : '&mdash;' !!}
                                                </td>
                                                <td class="mlm-num mlm-neg">
                                                    {!! (float) $r->debited < 0 ? '&#8377;' . number_format(abs((float) $r->debited), 2) : '&mdash;' !!}
                                                </td>
                                                <td class="mlm-num {{ (float) $r->net >= 0 ? 'mlm-pos' : 'mlm-neg' }}">
                                                    {!! $fmt((float) $r->net) !!}
                                                </td>
                                            </tr>
                                            @php $split = $this->roundSplits[$r->round_id] ?? []; @endphp
                                            @foreach (['cash' => 'Who got / paid in this round', 'test' => 'Test points (not real money)'] as $bucket => $title)
                                                @if (! empty($split[$bucket]))
                                                    <tr class="mlm-split-row {{ $bucket === 'test' ? 'is-test' : '' }}" wire:key="ls-{{ $r->round_id }}-{{ $bucket }}">
                                                        <td colspan="7">
                                                            <div class="mlm-split-title">{{ $title }}</div>
                                                            <div class="mlm-split">
                                                                @foreach ($split[$bucket] as $lvl => $sides)
                                                                    <div class="mlm-split-item">
                                                                        <span class="mlm-split-who">{{ $lvl === 0 ? 'Admin' : 'Level ' . $lvl }}</span>
                                                                        @isset($sides['got'])
                                                                            <span class="mlm-pos">got &#8377;{{ number_format($sides['got']['amount'], 2) }} ({{ rtrim(rtrim(number_format($sides['got']['pct'], 2), '0'), '.') }}%)</span>
                                                                        @endisset
                                                                        @isset($sides['paid'])
                                                                            <span class="mlm-neg">paid &#8377;{{ number_format($sides['paid']['amount'], 2) }} ({{ rtrim(rtrim(number_format($sides['paid']['pct'], 2), '0'), '.') }}%)</span>
                                                                        @endisset
                                                                    </div>
                                                                @endforeach
                                                            </div>
                                                        </td>
                                                    </tr>
                                                @endif
                                            @endforeach
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <div class="mlm-detail-note">Showing the {{ $this->levelRounds->count() }} most recent rounds for this level. Under each round: what Admin and every level got (players lost) or paid (players won), with the share in brackets. Amounts above count real money only.</div>
                        @endif
                    @endif

                    {{-- ── Tab: partners ──────────────────────────────── --}}
                    @if ($this->detailTab === 'members')
                        @if ($this->levelMembers->isEmpty())
                            <div class="mlm-empty">
                                <div class="mlm-empty-title">No partners at this level</div>
                                <div class="mlm-empty-text">Nobody has been placed at this level yet.</div>
                            </div>
                        @else
                            <div class="mlm-tbl-wrap">
                                <table class="mlm-tbl">
                                    <thead>
                                        <tr>
                                            <th>Partner</th>
                                            <th>Mobile</th>
                                            <th class="mlm-num">Direct downline</th>
                                            <th class="mlm-num">Rounds</th>
                                            <th class="mlm-num">Earned</th>
                                            <th class="mlm-num">Paid out</th>
                                            <th class="mlm-num">Net</th>
                                            <th class="mlm-num">Wallet</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($this->levelMembers as $m)
                                            @php
                                                $mNet = (float) ($m->mlm_commissions_sum_amount ?? 0);
                                                $mCr  = (float) ($m->credited_sum ?? 0);
                                                $mDb  = (float) ($m->debited_sum ?? 0);
                                                $mBal = (float) ($m->wallet->balance ?? 0);
                                            @endphp
                                            <tr wire:key="lm-{{ $m->id }}">
                                                <td style="font-weight:650;">{{ $m->name ?: 'Player' }}</td>
                                                <td style="opacity:.75;">{{ $m->mobile }}</td>
                                                <td class="mlm-num">{{ $m->mlm_children_count }}</td>
                                                <td class="mlm-num">{{ $m->rounds_count }}</td>
                                                <td class="mlm-num mlm-pos">{!! $mCr > 0 ? '&#8377;' . number_format($mCr, 2) : '&mdash;' !!}</td>
                                                <td class="mlm-num mlm-neg">{!! $mDb < 0 ? '&#8377;' . number_format(abs($mDb), 2) : '&mdash;' !!}</td>
                                                <td class="mlm-num {{ $mNet >= 0 ? 'mlm-pos' : 'mlm-neg' }}">{!! $fmt($mNet) !!}</td>
                                                <td class="mlm-num {{ $mBal >= 0 ? '' : 'mlm-neg' }}">&#8377;{{ number_format($mBal, 2) }}</td>
                                                <td class="mlm-num">
                                                    <button type="button" class="mlm-tab" wire:click="selectUser({{ $m->id }})">Inspect</button>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    @endif

                    {{-- ── Tab: every transaction ─────────────────────── --}}
                    @if ($this->detailTab === 'ledger')
                        @if ($this->levelTransactions->isEmpty())
                            <div class="mlm-empty">
                                <div class="mlm-empty-title">No transactions yet</div>
                                <div class="mlm-empty-text">
                                    Nothing has been credited to or deducted from this level.
                                </div>
                            </div>
                        @else
                            <div class="mlm-tbl-wrap">
                                <table class="mlm-tbl">
                                    <thead>
                                        <tr>
                                            <th>Round</th>
                                            <th>Result</th>
                                            <th>Who played</th>
                                            <th>Outcome</th>
                                            <th>Beneficiary</th>
                                            <th class="mlm-num">Base</th>
                                            <th class="mlm-num">%</th>
                                            <th class="mlm-num">Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($this->levelTransactions as $t)
                                            @php $isLoss = $t->direction === 'loss_credit'; @endphp
                                            <tr wire:key="lt-{{ $t->id }}">
                                                <td style="font-weight:700;">#{{ $t->round?->slot_no ?? $t->round_id }}</td>
                                                <td>
                                                    <span class="mlm-win-no {{ $t->round?->winning_is_j ? 'is-j' : '' }}">
                                                        {{ $t->round?->winning_is_j ? 'J' : ($t->round?->winning_number ?? '—') }}
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="mlm-lvl-tag">L{{ $t->player_level ?? $t->player?->mlm_level }}</span>
                                                    {{ $t->player?->name ?: $t->player?->mobile ?? '—' }}
                                                </td>
                                                <td>
                                                    <span class="mlm-dir {{ $isLoss ? 'mlm-dir-loss' : 'mlm-dir-win' }}">
                                                        {{ $isLoss ? 'player lost' : 'player won' }}
                                                    </span>
                                                </td>
                                                <td>
                                                    @if ($t->beneficiary_level === 0)
                                                        <span class="mlm-lvl-tag">ADMIN</span>
                                                    @else
                                                        <span class="mlm-lvl-tag">L{{ $t->beneficiary_level }}</span>
                                                        {{ $t->beneficiary?->name ?: $t->beneficiary?->mobile ?? '—' }}
                                                    @endif
                                                </td>
                                                <td class="mlm-num" style="opacity:.7;">&#8377;{{ number_format((float) $t->base_amount, 2) }}</td>
                                                <td class="mlm-num" style="opacity:.8;">{{ rtrim(rtrim(number_format((float) $t->percentage, 2), '0'), '.') }}%</td>
                                                <td class="mlm-num {{ (float) $t->amount >= 0 ? 'mlm-pos' : 'mlm-neg' }}">
                                                    {!! $fmt((float) $t->amount) !!}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <div class="mlm-detail-note">
                                Showing the {{ $this->levelTransactions->count() }} most recent entries.
                                &ldquo;Player lost&rdquo; credits this level; &ldquo;player won&rdquo; deducts from it.
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        @endif

        {{-- ── Search ────────────────────────────────────────────────── --}}
        <div class="mlm-card">
            <div class="mlm-card-body" style="padding:.85rem 1rem;">
                <div class="mlm-search-row">
                    <div class="mlm-search-box">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                        </svg>
                        <input
                            type="text"
                            wire:model.live.debounce.300ms="search"
                            placeholder="Search by mobile, name or referral code (e.g. TRB12345)"
                        />
                    </div>
                    <div class="mlm-hint">
                        Use the arrow to expand a downline, or <strong>Inspect</strong> for the full upline and ledger.
                    </div>
                </div>

                @if ($this->search !== '')
                    <div class="mlm-chips">
                        @forelse ($this->searchResults as $match)
                            @php $mc = match ((int) $match->mlm_level) { 1 => '#0ea5e9', 2 => '#8b5cf6', 3 => '#f59e0b', 4 => '#10b981', default => '#64748b' }; @endphp
                            <button type="button" wire:click="selectUser({{ $match->id }})" class="mlm-chip">
                                <span style="font-weight:800;color:{{ $mc }};">L{{ $match->mlm_level }}</span>
                                <span>{{ $match->name ?: 'Player' }}</span>
                                <span style="opacity:.6;">{{ $match->mobile }}</span>
                                <span class="mlm-code">{{ $match->referral_code }}</span>
                            </button>
                        @empty
                            <span class="mlm-hint">No MLM users matched &ldquo;{{ $this->search }}&rdquo;.</span>
                        @endforelse
                    </div>
                @endif
            </div>
        </div>

        {{-- ── Tree + inspector ──────────────────────────────────────── --}}
        <div class="mlm-split">

            {{-- Hierarchy --}}
            <div class="mlm-card">
                <div class="mlm-card-head">
                    <span class="mlm-card-title">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" style="width:1rem;height:1rem;opacity:.65;">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 13.5V3.75m0 9.75a1.5 1.5 0 0 1 0 3m0-3a1.5 1.5 0 0 0 0 3m0 3.75V16.5m12-3V3.75m0 9.75a1.5 1.5 0 0 1 0 3m0-3a1.5 1.5 0 0 0 0 3m0 3.75V16.5m-6-15v11.25m0 0a1.5 1.5 0 0 1 0 3m0-3a1.5 1.5 0 0 0 0 3m0 3.75V16.5" />
                        </svg>
                        Hierarchy
                        <span style="font-weight:500;opacity:.5;font-size:.76rem;">Admin &rarr; L1 &rarr; L5</span>
                    </span>
                    <span class="mlm-pill">{{ $this->rootNodes->count() }} L1 {{ \Illuminate\Support\Str::plural('root', $this->rootNodes->count()) }}</span>
                </div>

                <div class="mlm-card-body">
                    @if ($this->rootNodes->isEmpty())
                        <div class="mlm-empty">
                            <div class="mlm-empty-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                </svg>
                            </div>
                            <div class="mlm-empty-title">No Level 1 Partners yet</div>
                            <div class="mlm-empty-text">
                                Use <strong>Create Level 1 Partner</strong> in the top right to add the first partner.
                                Everyone they introduce is placed beneath them automatically.
                            </div>
                        </div>
                    @else
                        <div style="display:flex;flex-direction:column;gap:.4rem;">
                            @foreach ($this->rootNodes as $root)
                                @include('filament.pages.partials.mlm-tree-node', ['node' => $root, 'depth' => 0])
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            {{-- Inspector --}}
            <div class="mlm-card">
                @if ($this->selectedUser)
                    @php
                        $sel       = $this->selectedUser;
                        $selBal    = (float) ($sel->wallet?->balance ?? 0);
                        $selBonus  = (float) ($sel->wallet?->bonus ?? 0);
                        $selNet    = (float) ($sel->mlm_commissions_sum_amount ?? 0);
                        $shareLink = url('/ref/' . $sel->referral_code);
                        $selColor  = match ((int) $sel->mlm_level) { 1 => '#0ea5e9', 2 => '#8b5cf6', 3 => '#f59e0b', 4 => '#10b981', default => '#64748b' };
                    @endphp

                    <div class="mlm-card-body" style="--lvl: {{ $selColor }};">
                        <div class="mlm-insp-head">
                            <div style="min-width:0;">
                                <div class="mlm-eyebrow">Level {{ $sel->mlm_level ?? '—' }} inspector</div>
                                <div class="mlm-insp-name">{{ $sel->name ?: 'Player' }}</div>
                                <div class="mlm-meta" style="margin-top:.15rem;">
                                    {{ $sel->mobile }}
                                    <span class="mlm-code">{{ $sel->referral_code }}</span>
                                </div>
                            </div>
                            <a href="{{ $this->editUrlFor($sel->id) }}" class="mlm-edit">Edit player &rarr;</a>
                        </div>

                        <div class="mlm-path">
                            <span style="opacity:.6;font-weight:600;">Upline</span>
                            <span class="mlm-crumb" style="font-weight:700;">Admin (50%)</span>
                            @foreach ($this->selectedUserBreadcrumb as $crumb)
                                <span class="mlm-arrow">&rarr;</span>
                                <button
                                    type="button"
                                    wire:click="selectUser({{ $crumb->id }})"
                                    class="mlm-crumb {{ $crumb->id === $sel->id ? 'is-current' : '' }}"
                                >
                                    L{{ $crumb->mlm_level }} &middot; {{ $crumb->mobile }}
                                </button>
                            @endforeach
                        </div>

                        <div class="mlm-stats">
                            <div class="mlm-stat" style="--c: {{ $selBal >= 0 ? '#10b981' : '#ef4444' }};">
                                <div class="mlm-stat-k">Main balance</div>
                                <div class="mlm-stat-v {{ $selBal >= 0 ? 'mlm-pos' : 'mlm-neg' }}">&#8377;{{ number_format($selBal, 2) }}</div>
                            </div>
                            <div class="mlm-stat" style="--c: #8b5cf6;">
                                <div class="mlm-stat-k">Bonus (non-W/D)</div>
                                <div class="mlm-stat-v">&#8377;{{ number_format($selBonus, 2) }}</div>
                            </div>
                            <div class="mlm-stat" style="--c: {{ $selNet >= 0 ? '#10b981' : '#ef4444' }};">
                                <div class="mlm-stat-k">MLM net</div>
                                <div class="mlm-stat-v {{ $selNet >= 0 ? 'mlm-pos' : 'mlm-neg' }}">
                                    {{ $selNet >= 0 ? '+' : '' }}&#8377;{{ number_format($selNet, 2) }}
                                </div>
                            </div>
                        </div>

                        <div class="mlm-link" x-data="{ copied: false }">
                            <div style="min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                                <span style="opacity:.6;">Referral link</span>
                                <code style="margin-left:.3rem;">{{ $shareLink }}</code>
                            </div>
                            <button
                                type="button"
                                class="mlm-copy"
                                x-on:click="navigator.clipboard.writeText(@js($shareLink)); copied = true; setTimeout(() => copied = false, 2000)"
                            >
                                <span x-show="!copied">Copy</span>
                                <span x-show="copied" x-cloak>Copied</span>
                            </button>
                        </div>

                        <div class="mlm-card-title" style="margin-top:1rem;font-size:.8rem;">
                            Recent MLM activity
                            <span style="font-weight:500;opacity:.5;font-size:.72rem;">as upline or player</span>
                        </div>

                        <div class="mlm-tbl-wrap">
                            <table class="mlm-tbl">
                                <thead>
                                    <tr>
                                        <th>Round</th>
                                        <th>Actor &rarr; Beneficiary</th>
                                        <th>%</th>
                                        <th style="text-align:right;">Share</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($this->selectedUserLedger as $row)
                                        <tr>
                                            <td style="opacity:.7;">#{{ $row->round?->slot_no ?? $row->round_id }}</td>
                                            <td>
                                                L{{ $row->player_level ?? '?' }} {{ $row->player?->mobile }}
                                                <span class="mlm-arrow">&rarr;</span>
                                                {{ $row->beneficiary_level === 0 ? 'Admin' : 'L' . $row->beneficiary_level . ' ' . ($row->beneficiary?->mobile ?? '') }}
                                            </td>
                                            <td style="opacity:.75;">{{ rtrim(rtrim((string) $row->percentage, '0'), '.') }}%</td>
                                            <td class="mlm-num {{ (float) $row->amount >= 0 ? 'mlm-pos' : 'mlm-neg' }}">
                                                {{ (float) $row->amount >= 0 ? '+' : '' }}&#8377;{{ number_format((float) $row->amount, 2) }}
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" style="padding:1rem;text-align:center;opacity:.6;">
                                                No commission entries yet for this user.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                @else
                    <div class="mlm-empty">
                        <div class="mlm-empty-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                            </svg>
                        </div>
                        <div class="mlm-empty-title">Nothing selected</div>
                        <div class="mlm-empty-text">
                            Pick a partner or player from the tree to see their upline path, balances,
                            shareable referral link and commission ledger.
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-filament-panels::page>
