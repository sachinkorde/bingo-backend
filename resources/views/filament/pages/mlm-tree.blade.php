<x-filament-panels::page>
    <div style="display:flex;flex-direction:column;gap:1.25rem;">
        {{-- Tier KPI Strip --}}
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:0.75rem;">
            @foreach ($this->tierSummary as $tier)
                <div class="fi-section rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:0.5rem;">
                        <span style="font-size:0.8rem;font-weight:700;color:{{ $tier['badge_color'] }};">
                            {{ $tier['label'] }}
                        </span>
                        <span style="font-size:0.72rem;font-weight:600;padding:0.15rem 0.45rem;border-radius:9999px;background:rgba(148,163,184,0.15);">
                            {{ $tier['rate'] }}
                        </span>
                    </div>

                    @if ($tier['users'] !== null)
                        <div style="margin-top:0.5rem;font-size:1.25rem;font-weight:700;">
                            {{ number_format($tier['users']) }} <span style="font-size:0.75rem;font-weight:500;opacity:0.65;">users</span>
                        </div>
                        <div style="margin-top:0.25rem;font-size:0.75rem;opacity:0.8;">
                            Wallet sum: ₹{{ number_format($tier['balance'], 2) }}
                            @if ($tier['negative_count'] > 0)
                                <span style="color:#ef4444;font-weight:700;">({{ $tier['negative_count'] }} neg)</span>
                            @endif
                        </div>
                    @else
                        <div style="margin-top:0.5rem;font-size:1.1rem;font-weight:700;">
                            House Root
                        </div>
                        <div style="margin-top:0.25rem;font-size:0.75rem;opacity:0.7;">
                            Unallocated tiers roll up here
                        </div>
                    @endif

                    <div style="margin-top:0.35rem;font-size:0.78rem;font-weight:600;color:{{ $tier['net_mlm'] >= 0 ? '#10b981' : '#ef4444' }};">
                        MLM Net: {{ $tier['net_mlm'] >= 0 ? '+' : '' }}₹{{ number_format($tier['net_mlm'], 2) }}
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Search & Quick Jump --}}
        <div class="fi-section rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:0.75rem;justify-content:space-between;">
                <div style="flex:1;min-width:240px;">
                    <input
                        type="text"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Search partner or player by mobile, name, or referral code (e.g. TRB12345)..."
                        class="fi-input block w-full rounded-lg border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/10 dark:bg-white/5 dark:text-white"
                    />
                </div>
                <div style="font-size:0.78rem;opacity:0.75;">
                    Click any node's arrow to expand its downline, or click <strong>Inspect</strong> for its full upline &amp; ledger.
                </div>
            </div>

            @if ($this->search !== '')
                <div style="margin-top:0.75rem;display:flex;flex-wrap:wrap;gap:0.5rem;">
                    @forelse ($this->searchResults as $match)
                        <button
                            type="button"
                            wire:click="selectUser({{ $match->id }})"
                            style="padding:0.35rem 0.65rem;border-radius:0.5rem;border:1px solid rgba(148,163,184,0.3);font-size:0.78rem;cursor:pointer;"
                        >
                            <strong>L{{ $match->mlm_level }}</strong> · {{ $match->name ?: 'Player' }} ({{ $match->mobile }}) · <code>{{ $match->referral_code }}</code>
                        </button>
                    @empty
                        <span style="font-size:0.8rem;opacity:0.7;">No MLM users matched "{{ $this->search }}".</span>
                    @endforelse
                </div>
            @endif
        </div>

        {{-- Tree + Detail Inspector Split --}}
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(360px,1fr));gap:1rem;align-items:start;">
            {{-- Hierarchy Tree --}}
            <div class="fi-section rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:0.75rem;">
                    <h3 style="font-size:0.95rem;font-weight:700;">Hierarchy Tree (Admin → L1 → L2 → L3 → L4 → L5)</h3>
                    <span style="font-size:0.75rem;opacity:0.65;">{{ $this->rootNodes->count() }} Level 1 roots</span>
                </div>

                @if ($this->rootNodes->isEmpty())
                    <div style="padding:1.5rem;text-align:center;opacity:0.7;font-size:0.85rem;">
                        No Level 1 Partners yet. Click <strong>Create Level 1 Partner</strong> in the top-right to start your MLM tree.
                    </div>
                @else
                    <div style="display:flex;flex-direction:column;gap:0.5rem;">
                        @foreach ($this->rootNodes as $root)
                            @include('filament.pages.partials.mlm-tree-node', ['node' => $root, 'depth' => 0])
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Selected Node Inspector --}}
            <div class="fi-section rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                @if ($this->selectedUser)
                    @php
                        $sel = $this->selectedUser;
                        $selBal = (float) ($sel->wallet?->balance ?? 0);
                        $selBonus = (float) ($sel->wallet?->bonus ?? 0);
                        $selNet = (float) ($sel->mlm_commissions_sum_amount ?? 0);
                        $shareLink = url('/ref/' . $sel->referral_code);
                    @endphp
                    <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:0.5rem;margin-bottom:0.75rem;">
                        <div>
                            <div style="font-size:0.75rem;font-weight:700;color:#0ea5e9;">
                                LEVEL {{ $sel->mlm_level ?? '—' }} INSPECTOR
                            </div>
                            <h3 style="font-size:1.05rem;font-weight:700;">
                                {{ $sel->name ?: 'Player' }} · {{ $sel->mobile }}
                            </h3>
                        </div>
                        <a
                            href="{{ $this->editUrlFor($sel->id) }}"
                            style="font-size:0.78rem;font-weight:600;color:#f59e0b;text-decoration:underline;"
                        >
                            Edit Player →
                        </a>
                    </div>

                    {{-- Upline Breadcrumb --}}
                    <div style="margin-bottom:0.75rem;padding:0.5rem 0.65rem;border-radius:0.5rem;background:rgba(148,163,184,0.1);font-size:0.75rem;">
                        <span style="opacity:0.7;">Upline Path:</span>
                        <strong>Admin (50%)</strong>
                        @foreach ($this->selectedUserBreadcrumb as $crumb)
                            →
                            <button
                                type="button"
                                wire:click="selectUser({{ $crumb->id }})"
                                style="cursor:pointer;text-decoration:{{ $crumb->id === $sel->id ? 'none' : 'underline' }};font-weight:{{ $crumb->id === $sel->id ? '700' : '500' }};"
                            >
                                L{{ $crumb->mlm_level }} ({{ $crumb->mobile }})
                            </button>
                        @endforeach
                    </div>

                    {{-- Balances & Referral Link --}}
                    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:0.5rem;margin-bottom:0.75rem;">
                        <div style="padding:0.5rem;border-radius:0.5rem;border:1px solid rgba(148,163,184,0.2);">
                            <div style="font-size:0.7rem;opacity:0.7;">Main Balance</div>
                            <div style="font-weight:700;color:{{ $selBal >= 0 ? '#10b981' : '#ef4444' }};">
                                ₹{{ number_format($selBal, 2) }}
                            </div>
                        </div>
                        <div style="padding:0.5rem;border-radius:0.5rem;border:1px solid rgba(148,163,184,0.2);">
                            <div style="font-size:0.7rem;opacity:0.7;">Bonus (Non-W/D)</div>
                            <div style="font-weight:700;">₹{{ number_format($selBonus, 2) }}</div>
                        </div>
                        <div style="padding:0.5rem;border-radius:0.5rem;border:1px solid rgba(148,163,184,0.2);">
                            <div style="font-size:0.7rem;opacity:0.7;">MLM Net</div>
                            <div style="font-weight:700;color:{{ $selNet >= 0 ? '#10b981' : '#ef4444' }};">
                                {{ $selNet >= 0 ? '+' : '' }}₹{{ number_format($selNet, 2) }}
                            </div>
                        </div>
                    </div>

                    <div
                        x-data="{ copied: false }"
                        style="display:flex;align-items:center;justify-content:space-between;gap:0.5rem;padding:0.5rem 0.65rem;border-radius:0.5rem;border:1px dashed rgba(148,163,184,0.4);margin-bottom:1rem;font-size:0.75rem;"
                    >
                        <div style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                            <span style="opacity:0.7;">Referral Link:</span>
                            <code>{{ $shareLink }}</code>
                        </div>
                        <button
                            type="button"
                            x-on:click="navigator.clipboard.writeText('{{ $shareLink }}'); copied = true; setTimeout(() => copied = false, 2000)"
                            style="padding:0.25rem 0.55rem;border-radius:0.35rem;background:#f59e0b;color:#000;font-weight:600;cursor:pointer;flex-shrink:0;"
                        >
                            <span x-show="!copied">Copy</span>
                            <span x-show="copied">Copied!</span>
                        </button>
                    </div>

                    {{-- Recent MLM Ledger for this Node --}}
                    <h4 style="font-size:0.82rem;font-weight:700;margin-bottom:0.5rem;">Recent MLM Activity (As Upline or Player)</h4>
                    <div style="max-height:360px;overflow-y:auto;border:1px solid rgba(148,163,184,0.2);border-radius:0.5rem;">
                        <table style="width:100%;border-collapse:collapse;font-size:0.75rem;">
                            <thead>
                                <tr style="text-align:left;background:rgba(148,163,184,0.1);">
                                    <th style="padding:0.4rem 0.5rem;">Round</th>
                                    <th style="padding:0.4rem 0.5rem;">Actor → Beneficiary</th>
                                    <th style="padding:0.4rem 0.5rem;">%</th>
                                    <th style="padding:0.4rem 0.5rem;text-align:right;">Share</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($this->selectedUserLedger as $row)
                                    <tr style="border-top:1px solid rgba(148,163,184,0.15);">
                                        <td style="padding:0.4rem 0.5rem;">#{{ $row->round?->slot_no ?? $row->round_id }}</td>
                                        <td style="padding:0.4rem 0.5rem;">
                                            L{{ $row->player_level ?? '?' }} {{ $row->player?->mobile }}
                                            →
                                            {{ $row->beneficiary_level === 0 ? 'Admin' : 'L' . $row->beneficiary_level . ' ' . ($row->beneficiary?->mobile ?? '') }}
                                        </td>
                                        <td style="padding:0.4rem 0.5rem;">{{ rtrim(rtrim((string) $row->percentage, '0'), '.') }}%</td>
                                        <td style="padding:0.4rem 0.5rem;text-align:right;font-weight:700;color:{{ (float) $row->amount >= 0 ? '#10b981' : '#ef4444' }};">
                                            {{ (float) $row->amount >= 0 ? '+' : '' }}₹{{ number_format((float) $row->amount, 2) }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" style="padding:0.75rem;text-align:center;opacity:0.65;">
                                            No MLM commission entries yet for this user.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @else
                    <div style="padding:2rem;text-align:center;opacity:0.65;font-size:0.85rem;">
                        Select any partner or player from the tree on the left to view their full upline path, shareable referral link, balance, and commission ledger.
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-filament-panels::page>
