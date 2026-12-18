<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MlmInvite;
use App\Models\User;
use App\Services\MlmService;
use App\Services\OtpService;
use App\Services\TestPointsService;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Send OTP for a module (register | forgot_password).
     * The OTP is NOT returned — it is logged (dev) / SMS'd (prod).
     */
    public function sendOtp(Request $request, OtpService $otp)
    {
        $data = $request->validate([
            'mobile' => ['required', 'string', 'regex:/^[6-9]\d{9}$/'],
            'module' => ['required', 'in:register,forgot_password'],
        ]);

        $exists = User::where('mobile', $data['mobile'])->exists();

        if ($data['module'] === 'forgot_password' && ! $exists) {
            return $this->fail('Mobile number not registered or invalid!', 422);
        }
        if ($data['module'] === 'register' && $exists) {
            return $this->fail('Mobile number already registered.', 422);
        }

        $code = $otp->generate($data['mobile'], $data['module']);

        // DEV CONVENIENCE: return the OTP in non-production so testers don't have
        // to read the log. In PRODUCTION this is null — the OTP is never exposed,
        // UNLESS OTP_DEBUG_EXPOSE=true is set to allow testing on a deployed
        // server that has no SMS provider yet. See config/game.php for the
        // warning that goes with that flag.
        $expose = ! app()->environment('production') || config('game.otp_debug_expose');

        $payload = $expose ? (int) $code : null;

        return $this->ok($payload, 'OTP sent successfully!');
    }

    /**
     * Register a new player (requires a valid 'register' OTP).
     */
    public function register(Request $request, OtpService $otp, WalletService $wallets, MlmService $mlm)
    {
        $data = $request->validate([
            'username' => ['nullable', 'string', 'min:3', 'max:30', 'regex:/^[a-zA-Z0-9_]+$/', 'unique:users,username'],
            'mobile' => ['required', 'string', 'regex:/^[6-9]\d{9}$/', 'unique:users,mobile'],
            'email' => ['nullable', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'confirm_password' => ['required', 'same:password'],
            'otp' => ['required', 'string'],
            'agent_id' => ['nullable', 'string'],
            'referral' => ['nullable', 'string'],
        ], [
            'username.min' => 'Username must be at least 3 characters.',
            'username.max' => 'Username cannot exceed 30 characters.',
            'username.regex' => 'Username may only contain letters, numbers, and underscores.',
            'username.unique' => 'This username is already taken.',
            'mobile.required' => 'Please enter your mobile number.',
            'mobile.regex' => 'Enter a valid 10-digit mobile number.',
            'mobile.unique' => 'This mobile number is already registered.',
            'email.email' => 'Enter a valid email address.',
            'email.unique' => 'This email is already registered.',
            'password.min' => 'Password must be at least 6 characters.',
            'confirm_password.same' => 'Passwords do not match.',
            'otp.required' => 'Please enter the OTP.',
        ]);

        $agentId = $data['agent_id'] ?? $data['referral'] ?? $request->input('ref') ?? null;

        // A Level 1 invite only works for the mobile number the admin entered,
        // which the OTP below proves belongs to this person.
        $invite = empty($agentId) ? null : MlmInvite::where('code', $agentId)->first();
        if ($invite && $invite->used_at) {
            return $this->fail('This invite link has already been used.', 422);
        }
        if ($invite && $invite->mobile !== $data['mobile']) {
            return $this->fail('This invite link is for a different mobile number.', 422);
        }

        if (! $otp->verify($data['mobile'], 'register', $data['otp'])) {
            return $this->fail('Invalid or expired OTP.', 422);
        }

        $referrer = null;
        if (! $invite && ! empty($agentId)) {
            $referrer = User::where('referral_code', $agentId)
                ->orWhere('username', $agentId)
                ->first();
        }
        $referredBy = $referrer?->referral_code;
        $hierarchy  = $invite
            ? ['mlm_level' => 1, 'mlm_parent_id' => null]
            : $mlm->resolveRegistrationHierarchy($referrer);

        $user = DB::transaction(function () use ($data, $referredBy, $hierarchy, $invite, $wallets, $mlm) {
            // Claim the invite atomically, so two signups cannot both use it.
            if ($invite && MlmInvite::whereKey($invite->id)->whereNull('used_at')->update(['used_at' => now()]) === 0) {
                return null;
            }

            $user = User::create([
                'name' => $invite?->name,
                'state' => $invite?->state,
                'district' => $invite?->district,
                'username' => $data['username'] ?? null,
                'mobile' => $data['mobile'],
                'email' => $data['email'] ?? null,
                'password' => $data['password'], // 'hashed' cast handles bcrypt
                'referral_code' => $this->generateReferralCode(),
                'referred_by' => $referredBy,
                'mlm_level' => $hierarchy['mlm_level'],
                'mlm_parent_id' => $hierarchy['mlm_parent_id'],
            ]);

            $user->gamer()->create(['name' => $invite?->name, 'kyc_status' => 'pending']);
            $invite?->update(['user_id' => $user->id]);
            $wallets->getOrCreate($user);
            $mlm->assignSignupBonus($user);
            app(TestPointsService::class)->grant($user);

            return $user;
        });

        if (! $user) {
            return $this->fail('This invite link has already been used.', 422);
        }

        $token = $user->createToken('app')->plainTextToken;

        return $this->ok(['token' => $token], 'Registration successful!');
    }

    /**
     * Login with mobile, email or username + password.
     */
    public function login(Request $request)
    {
        $data = $request->validate([
            'credential' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('mobile', $data['credential'])
            ->orWhere('email', $data['credential'])
            ->orWhere('username', $data['credential'])
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return $this->fail('Invalid credentials.', 401);
        }

        if ($user->status !== 'active') {
            return $this->fail('Account is disabled.', 403);
        }

        $token = $user->createToken('app')->plainTextToken;

        return $this->ok(['token' => $token], 'Login successful!');
    }

    /**
     * Forgot password — verify OTP, return a short-lived token the client
     * uses to authorize the reset-password call.
     */
    public function forgotPassword(Request $request, OtpService $otp)
    {
        $data = $request->validate([
            'mobile' => ['required', 'string'],
            'otp' => ['required', 'string'],
        ]);

        if (! $otp->verify($data['mobile'], 'forgot_password', $data['otp'])) {
            return $this->fail('Invalid or expired OTP.', 422);
        }

        $user = User::where('mobile', $data['mobile'])->first();
        if (! $user) {
            return $this->fail('Mobile number not registered.', 422);
        }

        $token = $user->createToken('password-reset', ['reset-password'])->plainTextToken;

        return $this->ok(['token' => $token], 'OTP verified!');
    }

    /**
     * Reset password (authorized by the token from forgotPassword, or a
     * logged-in session). Revokes the token afterwards.
     */
    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:6'],
            'confirm_password' => ['required', 'same:password'],
        ]);

        $user = $request->user();
        $user->password = $data['password'];
        $user->save();

        $request->user()->currentAccessToken()->delete();

        return $this->ok(null, 'Password reset successful!');
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return $this->ok(null, 'Logged out successfully!');
    }

    public function logoutAll(Request $request)
    {
        $request->user()->tokens()->delete();

        return $this->ok(null, 'Logged out from all devices!');
    }

    private function generateReferralCode(): string
    {
        do {
            $code = 'TRB' . random_int(10000, 99999);
        } while (User::where('referral_code', $code)->exists());

        return $code;
    }

    public function checkUsername(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string'],
        ]);

        $user = User::where('username', $data['username'])->first();
        if ($user) {
            return $this->fail('Username already exists.', 422);
        }

        return $this->ok(null, 'Username available!');
    }
}
