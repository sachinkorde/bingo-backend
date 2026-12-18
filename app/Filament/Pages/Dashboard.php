<?php

namespace App\Filament\Pages;

use App\Filament\Pages\MlmTree;
use App\Filament\Resources\Gamers\GamerResource;
use App\Filament\Resources\MlmInvites\MlmInviteResource;
use App\Filament\Resources\Settings\SettingResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Withdrawals\WithdrawalResource;
use App\Filament\Resources\Deposits\DepositResource;
use App\Models\Bet;
use App\Models\Deposit;
use App\Models\Gamer;
use App\Models\HouseWallet;
use App\Models\MlmCommission;
use App\Models\Round;
use App\Models\Setting;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\MlmService;
use App\Support\AdminAccess;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Support\Carbon;

/**
 * Home page written for an owner with no finance background: plain words,
 * one number per card, and a sentence under each saying what it means.
 */
class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Home';

    protected static ?string $navigationLabel = 'Home';

    protected string $view = 'filament.pages.dashboard';

    public string $period = 'today';

    public const PERIODS = [
        'today' => 'Today',
        'week'  => 'Last 7 days',
        'month' => 'Last 30 days',
        'all'   => 'All time',
    ];

    /** The page draws its own sections, so the default widgets are not shown. */
    public function getWidgets(): array
    {
        return [];
    }

    public function setPeriod(string $period): void
    {
        if (array_key_exists($period, self::PERIODS)) {
            $this->period = $period;
        }
    }

    private function since(): ?Carbon
    {
        return match ($this->period) {
            'today' => now()->startOfDay(),
            'week'  => now()->subDays(7),
            'month' => now()->subDays(30),
            default => null,
        };
    }

    /** ₹ in the Indian style: ₹1,23,456. */
    public static function inr(float|string|null $amount, bool $sign = false): string
    {
        $value = (float) $amount;
        $formatter = new \NumberFormatter('en_IN', \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, abs($value) < 100 && floor($value) != $value ? 2 : 0);
        $text = '₹' . $formatter->format(abs($value));

        if ($value < 0) {
            return '−' . $text;
        }

        return ($sign && $value > 0 ? '+' : '') . $text;
    }

    protected function getViewData(): array
    {
        $since = $this->since();
        $in = fn ($query, string $column = 'created_at') => $since ? $query->where($column, '>=', $since) : $query;

        $showMoney = AdminAccess::canManageAdmins();
        $showMlm = AdminAccess::canView('mlm_network');

        $data = [
            'periods'   => self::PERIODS,
            'showMoney' => $showMoney,
            'showMlm'   => $showMlm,
            'warnings'  => $this->warnings(),
            'links'     => $this->links(),
        ];

        if ($showMoney) {
            // Real money only: test points are taken out of bets and winnings.
            $bets = $in(Bet::query())
                ->selectRaw('COALESCE(SUM(amount - test_points_used), 0) as played, COALESCE(SUM(COALESCE(payout, 0) - test_payout), 0) as won')
                ->first();

            $rounds = $in(Round::where('status', 'settled'), 'settled_at')
                ->selectRaw('COALESCE(SUM(admin_profit_amount), 0) as admin, COALESCE(SUM(j_pool_contribution), 0) as jpool')
                ->first();

            $data += [
                'moneyIn'  => (float) $in(Deposit::where('status', 'success'))->sum('amount'),
                'moneyOut' => (float) $in(Withdrawal::whereIn('status', ['approved', 'paid']))->sum('amount'),
                'played'   => (float) $bets->played,
                'won'      => (float) $bets->won,
                'team'     => (float) $in(MlmCommission::where('beneficiary_level', '>', 0)->where('wallet_bucket', 'cash'))->sum('amount'),
                'kept'     => (float) $rounds->admin,
                'saved'    => (float) $rounds->jpool,
                'newPlayers' => $in(User::where('role', 'user'))->count(),
                'profitWallet' => (float) (HouseWallet::where('type', 'admin_profit')->value('balance') ?? 0),
                'jWallet'  => (float) (HouseWallet::where('type', 'j_pool')->value('balance') ?? 0),
                'todo'     => [
                    'withdrawals' => [Withdrawal::where('status', 'pending')->count(), (float) Withdrawal::where('status', 'pending')->sum('amount')],
                    'deposits'    => Deposit::where('status', 'pending')->count(),
                    'kyc'         => Gamer::where('kyc_status', 'pending')->whereNotNull('adhar_document')->count(),
                ],
            ];
        }

        if ($showMlm) {
            $data += $this->team($in);
        }

        return $data;
    }

    private function team(callable $in): array
    {
        $mlm = app(MlmService::class);
        $counts = User::whereNotNull('mlm_level')->selectRaw('mlm_level, COUNT(*) as total')->groupBy('mlm_level')->pluck('total', 'mlm_level');
        $earned = $in(MlmCommission::where('wallet_bucket', 'cash')->where('beneficiary_level', '>', 0))
            ->selectRaw('beneficiary_level, SUM(amount) as total')->groupBy('beneficiary_level')->pluck('total', 'beneficiary_level');

        $names = [1 => 'Partner', 2 => 'Sub-partner', 3 => 'Distributor', 4 => 'Player', 5 => 'Player'];
        $levels = [];
        $uplineTotal = 0.0;
        foreach ($names as $level => $name) {
            $pct = (float) $mlm->rateForLevel($level);
            $uplineTotal += $level <= 4 ? $pct : 0;
            $levels[$level] = [
                'name'   => $name,
                'people' => (int) ($counts[$level] ?? 0),
                'pct'    => $pct,
                'earned' => (float) ($earned[$level] ?? 0),
                'joins'  => $level === 1 ? 'Invited by you' : 'Joins from a Level ' . ($level - 1) . ' link',
            ];
        }

        return [
            'levels'     => $levels,
            'adminPct'   => max(0, 100 - $uplineTotal),
            'mlmOn'      => $mlm->isEnabled(),
            'pendingInvites' => \App\Models\MlmInvite::whereNull('used_at')->count(),
        ];
    }

    /** Settings that change how real money moves, shown in plain words. */
    private function warnings(): array
    {
        $on = fn (string $key) => filter_var(Setting::get($key, '0'), FILTER_VALIDATE_BOOLEAN);
        $warnings = [];

        if ($on('test_points_enabled')) {
            $warnings[] = 'Test points are ON: every player has free points to play with. Turn this off before real players join.';
        }
        if ($on('mlm_commission_on_bonus_bets')) {
            $warnings[] = 'Your team is paid real cash even when players lose free bonus points. Turn "mlm_commission_on_bonus_bets" off if you did not mean this.';
        }
        if (! filter_var(Setting::get('mlm_enabled', '1'), FILTER_VALIDATE_BOOLEAN)) {
            $warnings[] = 'MLM is OFF: your team earns nothing until you turn it back on.';
        }

        return $warnings;
    }

    private function links(): array
    {
        $links = [];
        $add = function (bool $allowed, string $label, string $icon, callable $url) use (&$links) {
            if ($allowed) {
                $links[] = ['label' => $label, 'icon' => $icon, 'url' => $url()];
            }
        };

        $add(AdminAccess::canView('mlm_network'), 'Invite a Level 1 partner', '➕', fn () => MlmTree::getUrl());
        $add(AdminAccess::canView('mlm_network'), 'See my team tree', '🌳', fn () => MlmTree::getUrl());
        $add(AdminAccess::canView('withdrawals'), 'Approve cash-outs', '💸', fn () => WithdrawalResource::getUrl());
        $add(AdminAccess::canView('deposits'), 'Check deposits', '💰', fn () => DepositResource::getUrl());
        $add(AdminAccess::canView('users'), 'Find a player', '🔎', fn () => UserResource::getUrl());
        $add(AdminAccess::canView('gamers'), 'Check ID documents (KYC)', '🪪', fn () => GamerResource::getUrl());
        $add(AdminAccess::canView('mlm_network'), 'Level 1 invite links', '✉️', fn () => MlmInviteResource::getUrl());
        $add(AdminAccess::canManageAdmins(), 'Settings', '⚙️', fn () => SettingResource::getUrl());

        return $links;
    }
}
