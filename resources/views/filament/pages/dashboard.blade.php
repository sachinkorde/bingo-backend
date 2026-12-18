@php($inr = fn ($v, $sign = false) => \App\Filament\Pages\Dashboard::inr($v, $sign))
<x-filament-panels::page>
    {{-- Plain CSS with an .sd- prefix: custom pages are outside Tailwind's scan. --}}
    <style>
        .sd { display: flex; flex-direction: column; gap: 1.25rem; font-size: 15px; }
        .sd h2 { font-size: 1.05rem; font-weight: 700; margin: 0 0 .15rem; }
        .sd .sd-sub { margin: 0 0 .7rem; color: #64748b; font-size: .88rem; line-height: 1.4; }
        .dark .sd .sd-sub { color: #94a3b8; }

        .sd-box { border: 1px solid rgba(148,163,184,.25); border-radius: 14px; padding: 1rem; background: #fff; }
        .dark .sd-box { background: rgba(255,255,255,.03); border-color: rgba(255,255,255,.08); }

        .sd-tabs { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .35rem; max-width: 560px; }
        .sd-tab { min-height: 44px; padding: 0 .3rem; border-radius: 999px; font-weight: 600; font-size: .85rem; line-height: 1.1;
                  border: 1px solid rgba(148,163,184,.35); background: transparent; color: inherit; cursor: pointer; }
        .sd-tab.on { background: #f59e0b; border-color: #f59e0b; color: #111827; }

        .sd-warn { display: flex; gap: .6rem; padding: .8rem .9rem; border-radius: 12px; line-height: 1.4;
                   background: rgba(245,158,11,.12); border: 1px solid rgba(245,158,11,.45); }

        .sd-grid { display: grid; gap: .7rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        @media (min-width: 900px) { .sd-grid.four { grid-template-columns: repeat(4, minmax(0, 1fr)); }
                                    .sd-grid.three { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 340px) { .sd-grid { grid-template-columns: 1fr; } }
        @media (max-width: 480px) { .sd-card { padding: .7rem; } .sd-card .v { font-size: 1.2rem; } .sd-box { padding: .85rem; } }

        .sd-card { border-radius: 12px; padding: .85rem; background: rgba(148,163,184,.08); min-width: 0; }
        .sd-card .k { font-size: .82rem; font-weight: 600; color: #64748b; }
        .dark .sd-card .k { color: #94a3b8; }
        .sd-card .v { font-size: 1.45rem; font-weight: 800; margin: .15rem 0; overflow-wrap: anywhere; }
        .sd-card .h { font-size: .8rem; line-height: 1.35; color: #64748b; }
        .dark .sd-card .h { color: #94a3b8; }
        .sd-card.good .v { color: #059669; } .sd-card.bad .v { color: #e11d48; }
        .dark .sd-card.good .v { color: #34d399; } .dark .sd-card.bad .v { color: #fb7185; }

        .sd-todo { display: flex; align-items: center; justify-content: space-between; gap: .8rem; padding: .8rem 0;
                   border-top: 1px solid rgba(148,163,184,.2); }
        .sd-todo:first-of-type { border-top: 0; }
        .sd-todo b { font-size: 1.2rem; }
        .sd-btn { flex: 0 0 auto; display: inline-flex; align-items: center; min-height: 42px; padding: 0 1rem;
                  border-radius: 10px; background: #f59e0b; color: #111827; font-weight: 700; text-decoration: none; }
        .sd-btn.quiet { background: rgba(148,163,184,.15); color: inherit; }

        .sd-flow { display: flex; flex-direction: column; gap: .55rem; }
        .sd-row { display: flex; justify-content: space-between; gap: .8rem; line-height: 1.35; }
        .sd-row span:last-child { font-weight: 700; white-space: nowrap; }

        .sd-levels { display: flex; flex-direction: column; gap: .55rem; }
        .sd-level { display: grid; grid-template-columns: 2.6rem 1fr auto; gap: .7rem; align-items: center;
                    padding: .7rem; border-radius: 12px; background: rgba(148,163,184,.08); }
        .sd-badge { width: 2.6rem; height: 2.6rem; border-radius: 50%; display: grid; place-items: center;
                    font-weight: 800; color: #fff; }
        .sd-level small { display: block; color: #64748b; font-size: .8rem; }
        .dark .sd-level small { color: #94a3b8; }
        .sd-level .amt { text-align: right; font-weight: 700; }

        .sd-example { display: grid; gap: .7rem; grid-template-columns: 1fr; }
        @media (min-width: 700px) { .sd-example { grid-template-columns: 1fr 1fr; } }
        .sd-example table { width: 100%; border-collapse: collapse; font-size: .9rem; }
        .sd-example td { padding: .4rem 0; border-top: 1px solid rgba(148,163,184,.2); }
        .sd-example td:last-child { text-align: right; font-weight: 700; }

        .sd-links { display: grid; gap: .55rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        @media (min-width: 900px) { .sd-links { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        .sd-link { display: flex; align-items: center; gap: .55rem; min-height: 54px; padding: .6rem .75rem; border-radius: 12px;
                   background: rgba(148,163,184,.1); color: inherit; text-decoration: none; font-weight: 600; line-height: 1.25; }
        .sd-link:hover { background: rgba(245,158,11,.18); }
        .sd-link i { font-style: normal; font-size: 1.25rem; }

        .sd details { border-top: 1px solid rgba(148,163,184,.2); padding: .75rem 0; }
        .sd details:first-of-type { border-top: 0; }
        .sd summary { cursor: pointer; font-weight: 700; min-height: 28px; }
        .sd details p { margin: .45rem 0 0; line-height: 1.5; color: #475569; }
        .dark .sd details p { color: #cbd5e1; }
        .good-t { color: #059669; } .bad-t { color: #e11d48; }
        .dark .good-t { color: #34d399; } .dark .bad-t { color: #fb7185; }
    </style>

    <div class="sd">
        {{-- Period --}}
        <div class="sd-tabs" role="tablist">
            @foreach ($periods as $key => $label)
                <button type="button" class="sd-tab {{ $period === $key ? 'on' : '' }}" wire:click="setPeriod('{{ $key }}')">{{ $label }}</button>
            @endforeach
        </div>

        @foreach ($warnings as $warning)
            <div class="sd-warn"><span>⚠️</span><span>{{ $warning }}</span></div>
        @endforeach

        @if ($showMoney)
            {{-- 1. Money --}}
            <section class="sd-box">
                <h2>💰 Money — {{ strtolower($periods[$period]) }}</h2>
                <p class="sd-sub">Real money only. Free bonus and test points are not counted.</p>
                <div class="sd-grid four">
                    <div class="sd-card">
                        <div class="k">Players added</div>
                        <div class="v">{{ $inr($moneyIn) }}</div>
                        <div class="h">Money players put into the app.</div>
                    </div>
                    <div class="sd-card">
                        <div class="k">Players took out</div>
                        <div class="v">{{ $inr($moneyOut) }}</div>
                        <div class="h">Cash-outs you approved.</div>
                    </div>
                    <div class="sd-card {{ $kept >= 0 ? 'good' : 'bad' }}">
                        <div class="k">You earned</div>
                        <div class="v">{{ $inr($kept, true) }}</div>
                        <div class="h">Your share from games, after paying your team.</div>
                    </div>
                    <div class="sd-card">
                        <div class="k">New players</div>
                        <div class="v">{{ number_format($newPlayers) }}</div>
                        <div class="h">People who signed up.</div>
                    </div>
                </div>
            </section>

            {{-- 2. Things to do --}}
            <section class="sd-box">
                <h2>✅ Waiting for you</h2>
                <p class="sd-sub">Players are waiting on these. Tap to open.</p>
                @php([$wCount, $wAmount] = $todo['withdrawals'])
                <div class="sd-todo">
                    <div><b>{{ $wCount }}</b> cash-out {{ $wCount === 1 ? 'request' : 'requests' }}
                        @if ($wCount) <br><small>{{ $inr($wAmount) }} in total</small> @endif</div>
                    <a class="sd-btn {{ $wCount ? '' : 'quiet' }}" href="{{ \App\Filament\Resources\Withdrawals\WithdrawalResource::getUrl() }}">Open</a>
                </div>
                <div class="sd-todo">
                    <div><b>{{ $todo['deposits'] }}</b> deposit{{ $todo['deposits'] === 1 ? '' : 's' }} not confirmed yet</div>
                    <a class="sd-btn {{ $todo['deposits'] ? '' : 'quiet' }}" href="{{ \App\Filament\Resources\Deposits\DepositResource::getUrl() }}">Open</a>
                </div>
                <div class="sd-todo">
                    <div><b>{{ $todo['kyc'] }}</b> ID document{{ $todo['kyc'] === 1 ? '' : 's' }} to check (KYC)</div>
                    <a class="sd-btn {{ $todo['kyc'] ? '' : 'quiet' }}" href="{{ \App\Filament\Resources\Gamers\GamerResource::getUrl() }}">Open</a>
                </div>
            </section>

            {{-- 3. Where the money went --}}
            <section class="sd-box">
                <h2>🔄 Where the game money went</h2>
                <p class="sd-sub">What players bet, and who got it — {{ strtolower($periods[$period]) }}.</p>
                <div class="sd-flow">
                    <div class="sd-row"><span>🎲 Players bet</span><span>{{ $inr($played) }}</span></div>
                    <div class="sd-row"><span>🏆 Players won back</span><span>{{ $inr($won) }}</span></div>
                    <div class="sd-row"><span>👥 Your team earned <small>(MLM)</small></span><span class="{{ $team >= 0 ? 'good-t' : 'bad-t' }}">{{ $inr($team, true) }}</span></div>
                    <div class="sd-row"><span>🃏 Saved for Joker prizes <small>(J-Pool)</small></span><span>{{ $inr($saved, true) }}</span></div>
                    <div class="sd-row"><span>🏦 You kept</span><span class="{{ $kept >= 0 ? 'good-t' : 'bad-t' }}">{{ $inr($kept, true) }}</span></div>
                </div>
            </section>

            {{-- 4. Wallets --}}
            <section class="sd-box">
                <h2>🏦 Your money right now</h2>
                <div class="sd-grid">
                    <div class="sd-card {{ $profitWallet >= 0 ? 'good' : 'bad' }}">
                        <div class="k">Your profit</div>
                        <div class="v">{{ $inr($profitWallet) }}</div>
                        <div class="h">{{ $profitWallet >= 0 ? 'Everything you have earned so far.' : 'Below zero: players won more than they lost.' }}</div>
                    </div>
                    <div class="sd-card {{ $jWallet > 0 ? '' : 'bad' }}">
                        <div class="k">Joker prize money (J-Pool)</div>
                        <div class="v">{{ $inr($jWallet) }}</div>
                        <div class="h">Kept aside to pay players when Joker (J) wins.</div>
                    </div>
                </div>
            </section>
        @endif

        @if ($showMlm)
            {{-- 5. Team --}}
            <section class="sd-box">
                <h2>👥 Your team (MLM)</h2>
                <p class="sd-sub">Each level brings in the next one with their share link. Earnings are real cash — {{ strtolower($periods[$period]) }}.
                    @if ($pendingInvites) {{ $pendingInvites }} Level 1 invite{{ $pendingInvites === 1 ? '' : 's' }} not used yet. @endif</p>
                @php($colors = [1 => '#0ea5e9', 2 => '#f59e0b', 3 => '#8b5cf6', 4 => '#10b981', 5 => '#64748b'])
                <div class="sd-levels">
                    @foreach ($levels as $level => $row)
                        <div class="sd-level">
                            <div class="sd-badge" style="background: {{ $colors[$level] }}">L{{ $level }}</div>
                            <div>
                                <strong>{{ $row['name'] }}</strong> · {{ $row['people'] }} {{ $row['people'] === 1 ? 'person' : 'people' }}
                                <small>{{ $row['joins'] }} · gets {{ rtrim(rtrim(number_format($row['pct'], 2), '0'), '.') }}% of their team's games</small>
                            </div>
                            <div class="amt {{ $row['earned'] >= 0 ? 'good-t' : 'bad-t' }}">{{ $inr($row['earned'], true) }}</div>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- 6. Example --}}
            <section class="sd-box">
                <h2>📘 How team money works</h2>
                <p class="sd-sub">Example: a Level 5 player with a full team above them. Uses your current settings.</p>
                <div class="sd-example">
                    <div>
                        <strong class="good-t">If the player LOSES ₹100</strong>
                        <table>
                            @foreach ([4, 3, 2, 1] as $l)
                                <tr><td>Level {{ $l }} gets</td><td class="good-t">{{ $inr($levels[$l]['pct'], true) }}</td></tr>
                            @endforeach
                            <tr><td>You get</td><td class="good-t">{{ $inr($adminPct, true) }}</td></tr>
                        </table>
                    </div>
                    <div>
                        <strong class="bad-t">If the player WINS ₹100</strong>
                        <table>
                            @foreach ([4, 3, 2, 1] as $l)
                                <tr><td>Level {{ $l }} pays</td><td class="bad-t">{{ $inr(-$levels[$l]['pct']) }}</td></tr>
                            @endforeach
                            <tr><td>You pay</td><td class="bad-t">{{ $inr(-$adminPct) }}</td></tr>
                        </table>
                    </div>
                </div>
                <p class="sd-sub" style="margin-top:.7rem">In short: <b>player loses → team earns</b>, <b>player wins → team pays</b>. If a level is missing above the player, you get that share. Joker (J) wins cost the team nothing.</p>
            </section>
        @endif

        {{-- 7. Shortcuts --}}
        @if ($links)
            <section class="sd-box">
                <h2>⚡ Quick actions</h2>
                <div class="sd-links">
                    @foreach ($links as $link)
                        <a class="sd-link" href="{{ $link['url'] }}"><i>{{ $link['icon'] }}</i><span>{{ $link['label'] }}</span></a>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- 8. Words --}}
        <section class="sd-box">
            <h2>❓ What do these words mean?</h2>
            <details><summary>Cash</summary><p>Real money. Players add it with a deposit and can take it out (cash-out).</p></details>
            <details><summary>Bonus points</summary><p>Free points to play with. They can never be taken out as cash. Level 4 and 5 players get 100 when they sign up.</p></details>
            <details><summary>Test points</summary><p>Free points only for testing. Winnings stay as points. When you switch test points off, the unused ones are removed.</p></details>
            <details><summary>J-Pool (Joker)</summary><p>A small part of your earnings kept aside. When Joker (J) wins a round, the prize is paid from here, not from you or your team.</p></details>
            <details><summary>Level and team</summary><p>You invite Level 1. People who join from a Level 1 link become Level 2, and so on down to Level 5. Each level earns a share when players below them lose, and pays a share when they win.</p></details>
            <details><summary>KYC</summary><p>Checking a player's ID (Aadhaar / PAN) before they can take money out.</p></details>
        </section>
    </div>
</x-filament-panels::page>
