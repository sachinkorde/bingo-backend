<?php

namespace Tests\Feature;

use App\Filament\Resources\Settings\Pages\EditSetting;
use App\Models\Admin;
use App\Models\Setting;
use App\Models\User;
use App\Services\OtpService;
use App\Services\TestPointsService;
use App\Services\WalletService;
use Database\Seeders\SettingsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TestPointsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SettingsSeeder::class);
    }

    private function player(string $mobile, ?int $level = null): User
    {
        $user = User::factory()->create(['mobile' => $mobile, 'referral_code' => 'TRB' . substr($mobile, -5), 'mlm_level' => $level]);
        app(WalletService::class)->getOrCreate($user);

        return $user;
    }

    private function bonus(User $user): string
    {
        return (string) $user->wallet()->first()->bonus;
    }

    private function toggle(string $value): void
    {
        $this->actingAs(Admin::create([
            'name' => 'Super', 'email' => 'super-tp-' . $value . '@x.com', 'password' => 'secret123',
            'role' => 'superadmin', 'status' => 'active',
        ]), 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(EditSetting::class, ['record' => Setting::where('key', 'test_points_enabled')->first()->getRouteKey()])
            ->fillForm(['value' => $value])
            ->call('save')
            ->assertHasNoFormErrors();
    }

    public function test_off_by_default_and_toggle_gives_every_player_points_once(): void
    {
        $a = $this->player('9855555551', 1);
        $b = $this->player('9855555552');
        $this->assertSame('0.00', $this->bonus($a));

        $this->toggle('1');
        $this->assertSame('100000.00', $this->bonus($a));
        $this->assertSame('100000.00', $this->bonus($b));

        app(TestPointsService::class)->sync(); // running again must not double it
        $this->assertSame('100000.00', $this->bonus($a));
    }

    public function test_new_signup_gets_points_while_on(): void
    {
        Setting::put('test_points_enabled', '1');
        $mobile = '9855555553';

        $this->postJson('/api/register', [
            'mobile' => $mobile, 'password' => 'Secret@123', 'confirm_password' => 'Secret@123',
            'otp' => app(OtpService::class)->generate($mobile, 'register'),
        ])->assertOk();

        $this->assertSame('100000.00', $this->bonus(User::where('mobile', $mobile)->firstOrFail()));
    }

    public function test_off_takes_back_only_unused_points_and_keeps_other_bonus(): void
    {
        $user = $this->player('9855555554', 4);
        app(WalletService::class)->creditBonus($user, '100', 'mlm_signup_bonus');

        $this->toggle('1');
        $this->assertSame('100100.00', $this->bonus($user));

        $user->wallet()->update(['balance' => '0.00']);
        app(WalletService::class)->debitForBet($user, '60000'); // played 60000 of the test points

        $this->toggle('0');
        $this->assertSame('100.00', $this->bonus($user));
        $this->assertSame('0.00', (string) $user->wallet()->first()->test_points);
    }
}
