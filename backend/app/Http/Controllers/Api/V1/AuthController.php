<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', 'unique:users,email'],
            'phone' => ['required', 'regex:/^\+?[0-9]{10,15}$/', 'unique:users,phone'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
            'marketing_opt_in' => ['sometimes', 'boolean'],
        ]);

        $user = User::create($data + ['role' => User::ROLE_CUSTOMER]);
        $this->audit->log('auth.registered', $user);

        return response()->json(['data' => $this->tokenPayload($user, 'customer-web')], 201);
    }

    /** `portal` = customer | admin. Back-office accounts can only sign in to the admin portal and vice-versa. */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'portal' => ['required', 'in:customer,admin'],
        ]);

        $user = User::where('email', strtolower($data['email']))->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }
        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'Your account has been deactivated. Please contact support.']);
        }
        $allowed = $data['portal'] === 'admin' ? $user->isBackoffice() : $user->isCustomer();
        if (! $allowed) {
            throw ValidationException::withMessages(['email' => $data['portal'] === 'admin'
                ? 'This account does not have back-office access.'
                : 'Please sign in through the Carvexa admin portal.']);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit->log('auth.login', $user, [], ['portal' => $data['portal']]);

        return response()->json(['data' => $this->tokenPayload($user, $data['portal'].'-web')]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Signed out.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->userPayload($request->user())]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink($request->only('email'));

        // Same response whether or not the account exists (prevents account enumeration).
        return response()->json(['message' => 'If an account exists for that email, a reset link has been sent.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            $user->tokens()->delete();
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return response()->json(['message' => 'Password updated. Please sign in.']);
    }

    private function tokenPayload(User $user, string $tokenName): array
    {
        return [
            'token' => $user->createToken($tokenName, ['*'], now()->addDays(30))->plainTextToken,
            'user' => $this->userPayload($user),
        ];
    }

    public static function userPayload(User $user): array
    {
        $user->loadMissing('insurancePartner');

        return $user->only(['id', 'name', 'email', 'phone', 'role', 'address_line', 'city', 'state', 'postal_code',
            'marketing_opt_in', 'created_at']) + [
                'insurance_partner' => $user->insurancePartner?->only(['id', 'name', 'is_authorised']),
                'can_issue_insurance' => $user->isAuthorisedInsurancePartner(),
            ];
    }
}
