<?php

namespace Tests\Feature;

use App\Filament\Pages\MlmTree;
use App\Models\Admin;
use App\Models\MlmInvite;
use App\Models\User;
use App\Services\OtpService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MlmInviteTest extends TestCase
{
    use RefreshDatabase;

    private function invite(string $mobile = '9811111111'): MlmInvite
    {
        return MlmInvite::create([
            'code' => MlmInvite::generateCode(),
            'name' => 'Ravi Patil',
            'mobile' => $mobile,
            'state' => 'Maharashtra',
            'district' => 'Pune',
        ]);
    }

    private function register(string $mobile, ?string $referral)
    {
        return $this->postJson('/api/register', array_filter([
            'mobile' => $mobile,
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'otp' => app(OtpService::class)->generate($mobile, 'register'),
            'referral' => $referral,
        ]));
    }

    public function test_admin_creates_an_invite_not_a_user(): void
    {
        $this->actingAs(Admin::create([
            'name' => 'Super', 'email' => 'super-invite@x.com', 'password' => 'secret123',
            'role' => 'superadmin', 'status' => 'active',
        ]), 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(MlmTree::class)
            ->callAction('createLevel1', [
                'name' => 'Ravi Patil', 'mobile' => '9811111111',
                'state' => 'Maharashtra', 'district' => 'Pune',
            ])
            ->assertHasNoActionErrors();

        $invite = MlmInvite::where('mobile', '9811111111')->firstOrFail();
        $this->assertStringStartsWith('INV', $invite->code);
        $this->assertSame('Pune', $invite->district);
        $this->assertSame(0, User::count());
    }

    public function test_district_must_belong_to_the_state_or_be_typed_as_other(): void
    {
        $this->actingAs(Admin::create([
            'name' => 'Super', 'email' => 'super-district@x.com', 'password' => 'secret123',
            'role' => 'superadmin', 'status' => 'active',
        ]), 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->assertContains('Pune', MlmInvite::districtOptions('Maharashtra'));
        $this->assertNotContains('Pune', MlmInvite::districtOptions('Kerala'));

        Livewire::test(MlmTree::class)
            ->callAction('createLevel1', [
                'name' => 'Asha', 'mobile' => '9844444444', 'state' => 'Kerala', 'district' => 'Pune',
            ])
            ->assertHasActionErrors(['district']);

        Livewire::test(MlmTree::class)
            ->callAction('createLevel1', [
                'name' => 'Asha', 'mobile' => '9844444444', 'state' => 'Goa',
                'district' => MlmInvite::OTHER_DISTRICT, 'district_other' => ' Kushavati ',
            ])
            ->assertHasNoActionErrors();

        $this->assertSame('Kushavati', MlmInvite::where('mobile', '9844444444')->value('district'));
    }

    public function test_invited_partner_signs_up_as_level_1_with_own_password(): void
    {
        $invite = $this->invite();

        $this->register('9811111111', $invite->code)->assertOk();

        $user = User::where('mobile', '9811111111')->firstOrFail();
        $this->assertSame(1, $user->mlm_level);
        $this->assertNull($user->mlm_parent_id);
        $this->assertSame(['Ravi Patil', 'Maharashtra', 'Pune'], [$user->name, $user->state, $user->district]);
        $this->assertSame($user->id, $invite->fresh()->user_id);
        $this->assertNotNull($invite->fresh()->used_at);

        $this->postJson('/api/login', ['credential' => '9811111111', 'password' => 'Secret@123'])->assertOk();

        // Their own referrals continue the chain.
        $this->register('9822222222', $user->referral_code)->assertOk();
        $this->assertSame(2, User::where('mobile', '9822222222')->value('mlm_level'));
    }

    public function test_invite_rejects_another_mobile_and_a_second_use(): void
    {
        $invite = $this->invite();

        $this->register('9833333333', $invite->code)
            ->assertStatus(422)
            ->assertJsonPath('message', 'This invite link is for a different mobile number.');
        $this->assertSame(0, User::count());

        $this->register('9811111111', $invite->code)->assertOk();
        User::where('mobile', '9811111111')->delete();

        $this->register('9811111111', $invite->code)
            ->assertStatus(422)
            ->assertJsonPath('message', 'This invite link has already been used.');
    }
}
