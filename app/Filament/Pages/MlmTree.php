<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\MlmCommission;
use App\Models\MlmInvite;
use App\Models\User;
use App\Services\MlmService;
use App\Support\AdminAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MlmTree extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShare;

    protected static string|\UnitEnum|null $navigationGroup = 'MLM Network';

    protected static ?string $navigationLabel = 'MLM Tree & Partners';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'MLM Network Tree & Partners';

    protected string $view = 'filament.pages.mlm-tree';

    public string $search = '';

    /** @var array<int, bool> */
    public array $expanded = [];

    public ?int $selectedUserId = null;

    /** Tier card currently drilled into: 0 = Admin, 1..5 = level, null = closed. */
    public ?int $focusLevel = null;

    /** Which pane of the drill-down is showing: rounds | members | ledger. */
    public string $detailTab = 'rounds';

    public static function canAccess(): bool
    {
        return AdminAccess::canView('mlm_network');
    }

    public function mount(): void
    {
        // Auto-expand Level 1 nodes when there are only a few roots for instant visibility.
        $l1Ids = User::where('mlm_level', 1)->limit(15)->pluck('id')->all();
        foreach ($l1Ids as $id) {
            $this->expanded[$id] = true;
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createLevel1')
                ->label('Invite Level 1 Partner')
                ->icon(Heroicon::OutlinedUserPlus)
                ->color('primary')
                ->modalDescription('The partner signs up from the link with this mobile number and sets their own password.')
                ->form([
                    TextInput::make('name')
                        ->label('Partner Name')
                        ->required()
                        ->maxLength(80),
                    TextInput::make('mobile')
                        ->label('Mobile Number (10 digits)')
                        ->required()
                        ->regex('/^[6-9]\d{9}$/')
                        ->unique('users', 'mobile')
                        ->unique('mlm_invites', 'mobile'),
                    Select::make('state')
                        ->required()
                        ->searchable()
                        ->options(MlmInvite::stateOptions())
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('district', null)),
                    Select::make('district')
                        ->required()
                        ->searchable()
                        ->options(fn (Get $get) => MlmInvite::districtOptions($get('state')))
                        ->in(fn (Get $get) => array_keys(MlmInvite::districtOptions($get('state'))))
                        ->disabled(fn (Get $get) => blank($get('state')))
                        ->placeholder(fn (Get $get) => blank($get('state')) ? 'Select a state first' : 'Select a district')
                        ->live(),
                    TextInput::make('district_other')
                        ->label('District name')
                        ->required()
                        ->maxLength(80)
                        ->visible(fn (Get $get) => $get('district') === MlmInvite::OTHER_DISTRICT),
                ])
                ->action(function (array $data) {
                    if ($data['district'] === MlmInvite::OTHER_DISTRICT) {
                        $data['district'] = trim($data['district_other']);
                    }
                    unset($data['district_other']);

                    $invite = MlmInvite::create($data + ['code' => MlmInvite::generateCode()]);

                    Notification::make()
                        ->title('Level 1 invite created')
                        ->body('Send this link to ' . $invite->name . ': ' . $invite->link()
                            . ' — it also appears under MLM Network → Level 1 Invites.')
                        ->success()
                        ->persistent()
                        ->send();
                }),
        ];
    }

    public function toggleExpand(int $userId): void
    {
        if (! empty($this->expanded[$userId])) {
            unset($this->expanded[$userId]);
        } else {
            $this->expanded[$userId] = true;
        }
    }

    public function selectUser(?int $userId): void
    {
        $this->selectedUserId = $userId;
    }

    public function updatedSearch(): void
    {
        $term = trim($this->search);
        if ($term === '') {
            return;
        }

        // Expand upline paths of matching nodes so search results are immediately visible in the tree.
        $matches = $this->findMatchingUsers($term)->take(20);
        foreach ($matches as $match) {
            $this->expandAncestorsOf($match);
        }
        if ($matches->count() === 1) {
            $this->selectedUserId = $matches->first()->id;
        }
    }

    /**
     * Summary stats for Admin + Levels 1..5.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTierSummaryProperty(): array
    {
        $mlm = app(MlmService::class);

        $counts = User::whereNotNull('mlm_level')
            ->selectRaw('mlm_level, COUNT(*) as total')
            ->groupBy('mlm_level')
            ->pluck('total', 'mlm_level');

        $balances = User::join('wallets', 'wallets.user_id', '=', 'users.id')
            ->whereNotNull('users.mlm_level')
            ->selectRaw('users.mlm_level, SUM(wallets.balance) as total_balance, SUM(CASE WHEN wallets.balance < 0 THEN 1 ELSE 0 END) as negative_count')
            ->groupBy('users.mlm_level')
            ->get()
            ->keyBy('mlm_level');

        $commissions = MlmCommission::selectRaw('beneficiary_level, SUM(amount) as net_amount')
            ->groupBy('beneficiary_level')
            ->pluck('net_amount', 'beneficiary_level');

        $rows = [
            [
                'level'          => 0,
                'label'          => 'Admin (House)',
                'rate'           => '50%+ base',
                'users'          => null,
                'balance'        => null,
                'negative_count' => 0,
                'net_mlm'        => (float) ($commissions[0] ?? 0),
                'badge_color'    => '#6366f1',
            ],
        ];

        for ($lvl = 1; $lvl <= 5; $lvl++) {
            $balRow = $balances->get($lvl);
            $rows[] = [
                'level'          => $lvl,
                'label'          => "Level {$lvl}" . ($lvl >= 4 ? ' (Player)' : ' (Partner)'),
                'rate'           => $mlm->rateForLevel($lvl) . '%',
                'users'          => (int) ($counts[$lvl] ?? 0),
                'balance'        => (float) ($balRow->total_balance ?? 0),
                'negative_count' => (int) ($balRow->negative_count ?? 0),
                'net_mlm'        => (float) ($commissions[$lvl] ?? 0),
                'badge_color'    => match ($lvl) {
                    1 => '#0ea5e9',
                    2 => '#8b5cf6',
                    3 => '#f59e0b',
                    4 => '#10b981',
                    default => '#64748b',
                },
            ];
        }

        return $rows;
    }

    /** Root Level 1 nodes (or matching search results when searching). */
    public function getRootNodesProperty(): Collection
    {
        return User::query()
            ->where('mlm_level', 1)
            ->whereNull('mlm_parent_id')
            ->with(['wallet'])
            ->withCount('mlmChildren')
            ->withSum('mlmCommissions', 'amount')
            ->orderByDesc('id')
            ->get();
    }

    public function getSearchResultsProperty(): Collection
    {
        $term = trim($this->search);
        if ($term === '') {
            return collect();
        }

        return $this->findMatchingUsers($term)->take(12);
    }

    public function getChildrenFor(int $parentId): Collection
    {
        return User::query()
            ->where('mlm_parent_id', $parentId)
            ->with(['wallet'])
            ->withCount('mlmChildren')
            ->withSum('mlmCommissions', 'amount')
            ->orderBy('mlm_level')
            ->orderByDesc('id')
            ->get();
    }

    public function getSelectedUserProperty(): ?User
    {
        if (! $this->selectedUserId) {
            return null;
        }

        return User::with(['wallet', 'mlmParent'])
            ->withCount('mlmChildren')
            ->withSum('mlmCommissions', 'amount')
            ->find($this->selectedUserId);
    }

    public function getSelectedUserBreadcrumbProperty(): array
    {
        $user = $this->selectedUser;
        if (! $user) {
            return [];
        }

        $chain = [];
        $current = $user;
        $depth = 0;
        while ($current && $depth < 10) {
            array_unshift($chain, $current);
            $current = $current->mlmParent;
            $depth++;
        }

        return $chain;
    }

    public function getSelectedUserLedgerProperty(): Collection
    {
        if (! $this->selectedUserId) {
            return collect();
        }

        return MlmCommission::with(['round:id,slot_no', 'player:id,name,mobile,mlm_level', 'beneficiary:id,name,mobile,mlm_level'])
            ->where(function ($q) {
                $q->where('beneficiary_user_id', $this->selectedUserId)
                    ->orWhere('player_id', $this->selectedUserId);
            })
            ->latest('id')
            ->take(20)
            ->get();
    }

    /* ───────────────── Tier drill-down ───────────────── */

    public function focusTier(?int $level): void
    {
        $this->focusLevel = ($this->focusLevel === $level) ? null : $level;
        $this->detailTab = 'rounds';
    }

    public function setDetailTab(string $tab): void
    {
        $this->detailTab = $tab;
    }

    /** Headline figures for the tier currently opened. */
    public function getLevelMetaProperty(): ?array
    {
        if ($this->focusLevel === null) {
            return null;
        }

        $lvl = $this->focusLevel;

        $agg = MlmCommission::where('beneficiary_level', $lvl)
            ->selectRaw("
                COUNT(*) as rows_count,
                COUNT(DISTINCT round_id) as rounds_count,
                COUNT(DISTINCT player_id) as players_count,
                COALESCE(SUM(CASE WHEN direction = 'loss_credit' AND wallet_bucket = 'cash' THEN amount ELSE 0 END), 0) as credited,
                COALESCE(SUM(CASE WHEN direction = 'win_debit' AND wallet_bucket = 'cash' THEN amount ELSE 0 END), 0) as debited,
                COALESCE(SUM(CASE WHEN wallet_bucket = 'cash' THEN amount ELSE 0 END), 0) as net
            ")->first();

        $tier = collect($this->tierSummary)->firstWhere('level', $lvl);

        return [
            'level'         => $lvl,
            'label'         => $tier['label'] ?? "Level {$lvl}",
            'rate'          => $tier['rate'] ?? '',
            'color'         => $tier['badge_color'] ?? '#64748b',
            'users'         => $tier['users'] ?? null,
            'balance'       => $tier['balance'] ?? null,
            'rows_count'    => (int) ($agg->rows_count ?? 0),
            'rounds_count'  => (int) ($agg->rounds_count ?? 0),
            'players_count' => (int) ($agg->players_count ?? 0),
            'credited'      => (float) ($agg->credited ?? 0),
            'debited'       => (float) ($agg->debited ?? 0),
            'net'           => (float) ($agg->net ?? 0),
        ];
    }

    /** Round-by-round win/loss roll-up for the opened tier. */
    public function getLevelRoundsProperty(): Collection
    {
        if ($this->focusLevel === null) {
            return collect();
        }

        return MlmCommission::query()
            ->leftJoin('rounds', 'rounds.id', '=', 'mlm_commissions.round_id')
            ->where('mlm_commissions.beneficiary_level', $this->focusLevel)
            ->selectRaw("
                mlm_commissions.round_id as round_id,
                rounds.slot_no as slot_no,
                rounds.winning_number as winning_number,
                rounds.winning_is_j as winning_is_j,
                rounds.total_bet as total_bet,
                rounds.total_payout as total_payout,
                rounds.settled_at as settled_at,
                COUNT(*) as rows_count,
                COUNT(DISTINCT mlm_commissions.player_id) as players_count,
                COALESCE(SUM(CASE WHEN mlm_commissions.direction = 'loss_credit' AND mlm_commissions.wallet_bucket = 'cash' THEN mlm_commissions.amount ELSE 0 END), 0) as credited,
                COALESCE(SUM(CASE WHEN mlm_commissions.direction = 'win_debit' AND mlm_commissions.wallet_bucket = 'cash' THEN mlm_commissions.amount ELSE 0 END), 0) as debited,
                COALESCE(SUM(CASE WHEN mlm_commissions.wallet_bucket = 'cash' THEN mlm_commissions.amount ELSE 0 END), 0) as net
            ")
            ->groupBy(
                'mlm_commissions.round_id', 'rounds.slot_no', 'rounds.winning_number',
                'rounds.winning_is_j', 'rounds.total_bet', 'rounds.total_payout', 'rounds.settled_at'
            )
            ->orderByDesc('mlm_commissions.round_id')
            ->limit(60)
            ->get();
    }

    /**
     * For each round in the opened tier's list: what Admin and every level got
     * and paid, with the share of the players' loss or win it was.
     *
     * @return array<int, array{cash: array, test: array}> keyed by round id, then level (0 = Admin)
     */
    public function getRoundSplitsProperty(): array
    {
        $roundIds = $this->levelRounds->pluck('round_id')->all();
        if (! $roundIds) {
            return [];
        }

        $rows = MlmCommission::whereIn('round_id', $roundIds)
            ->selectRaw('round_id, wallet_bucket, beneficiary_level, direction, SUM(amount) as amount, SUM(base_amount) as base')
            ->groupBy('round_id', 'wallet_bucket', 'beneficiary_level', 'direction')
            ->get();

        $splits = [];
        foreach ($rows as $row) {
            $bucket = $row->wallet_bucket === 'test' ? 'test' : 'cash';
            $side = $row->direction === 'loss_credit' ? 'got' : 'paid';
            $amount = abs((float) $row->amount);
            $base = (float) $row->base;

            $splits[$row->round_id][$bucket][(int) $row->beneficiary_level][$side] = [
                'amount' => $amount,
                'pct'    => $base > 0 ? round($amount / $base * 100, 2) : 0,
            ];
        }

        foreach ($splits as &$buckets) {
            foreach ($buckets as &$levels) {
                ksort($levels); // Admin first, then Level 1, 2, ...
            }
        }

        return $splits;
    }

    /** Every partner sitting at the opened tier, with their own win/loss split. */
    public function getLevelMembersProperty(): Collection
    {
        if (! $this->focusLevel) {          // Admin (0) has no member rows
            return collect();
        }

        return User::query()
            ->where('mlm_level', $this->focusLevel)
            ->with(['wallet'])
            ->withCount('mlmChildren')
            ->withSum('mlmCommissions', 'amount')
            ->withSum(['mlmCommissions as credited_sum' => fn ($q) => $q->where('direction', 'loss_credit')], 'amount')
            ->withSum(['mlmCommissions as debited_sum'  => fn ($q) => $q->where('direction', 'win_debit')], 'amount')
            ->withCount(['mlmCommissions as rounds_count' => fn ($q) => $q->select(DB::raw('COUNT(DISTINCT round_id)'))])
            ->orderByDesc('mlm_commissions_sum_amount')
            ->get();
    }

    /** Individual ledger lines for the opened tier. */
    public function getLevelTransactionsProperty(): Collection
    {
        if ($this->focusLevel === null) {
            return collect();
        }

        return MlmCommission::query()
            ->with([
                'round:id,slot_no,winning_number,winning_is_j',
                'player:id,name,mobile,mlm_level',
                'beneficiary:id,name,mobile,mlm_level',
            ])
            ->where('beneficiary_level', $this->focusLevel)
            ->latest('id')
            ->limit(150)
            ->get();
    }

    public function editUrlFor(int $userId): string
    {
        return UserResource::getUrl('edit', ['record' => $userId]);
    }

    private function findMatchingUsers(string $term): Collection
    {
        return User::query()
            ->whereNotNull('mlm_level')
            ->where(function ($q) use ($term) {
                $q->where('mobile', 'like', "%{$term}%")
                    ->orWhere('name', 'like', "%{$term}%")
                    ->orWhere('referral_code', 'like', "%{$term}%");
            })
            ->with(['wallet', 'mlmParent'])
            ->withCount('mlmChildren')
            ->withSum('mlmCommissions', 'amount')
            ->orderBy('mlm_level')
            ->get();
    }

    private function expandAncestorsOf(User $user): void
    {
        $current = $user;
        $depth = 0;
        while ($current->mlm_parent_id && $depth < 10) {
            $this->expanded[$current->mlm_parent_id] = true;
            $current = $current->mlmParent;
            if (! $current) {
                break;
            }
            $depth++;
        }
    }
}
