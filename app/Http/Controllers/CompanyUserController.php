<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\PasswordRules;
use App\Services\ProvisionAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

// ══════════════════════════════════════════════════════════════════
//  CompanyUserController
//
//  Manages Users and Company Admins inside the active company
//  (resolved by ResolveActiveCompany middleware — works the same
//  whether the current person is a real Company Admin or the Super
//  Admin with a company opened).
//
//  Routes are additionally gated by the 'canManageCompanyUsers'
//  check inline below — a plain User cannot reach store().
// ══════════════════════════════════════════════════════════════════

class CompanyUserController extends Controller
{
    public function __construct(
        private readonly ProvisionAccountService $provisionAccount,
    ) {}

    public function index(Request $request): Response
    {
        $company = $request->activeCompany();

        $users = $company->users()
            ->orderBy('role')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id'         => $user->id,
                'name'       => $user->name,
                'email'      => $user->email,
                'role'       => $user->role,
                'is_active'  => $user->is_active,
            ]);

        return Inertia::render('CompanyUsers/Index', [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'users'   => $users,
            'can_manage' => $request->user()->canManageCompanyUsers(),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorizeManagesUsers($request);

        return Inertia::render('CompanyUsers/Create', [
            'company' => ['id' => $request->activeCompany()->id, 'name' => $request->activeCompany()->name],
            'can_set_user_limit' => $request->user()->isSuperAdmin(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManagesUsers($request);

        $data = $request->validate([
            'name'                  => ['required', 'string', 'max:255'],
            'email'                 => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'role'                  => ['required', 'string', 'in:company_admin,user'],
            'phone'                 => ['nullable', 'string', 'max:50'],
            'job_title'             => ['nullable', 'string', 'max:255'],
            'password'              => ['required', 'string', 'confirmed', PasswordRules::defaults()],
            // Only relevant when role === company_admin — validated
            // here regardless so a bad value never reaches storage.
            'admin_user_limit'      => ['nullable', 'integer', 'min:1'],
        ]);

        $actingUser = $request->user();

        // A capped admin must not be able to get around their cap by creating
        // another admin (who could then create people without limit).
        if ($data['role'] === 'company_admin' && ! $actingUser->hasUnlimitedUserCreation()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'role' => __('companies.capped_admin_cannot_create_admin'),
            ]);
        }

        // A Company Admin with their own cap can't create more users
        // than that cap allows. Super Admins (acting inside an opened
        // company) are never capped.
        if (!$actingUser->canCreateAnotherUser()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'name' => __('companies.user_limit_reached'),
            ]);
        }

        $this->provisionAccount->provision(
            company:   $request->activeCompany(),
            name:      $data['name'],
            email:     $data['email'],
            role:      $data['role'],
            extra:     [
                'phone'            => $data['phone'] ?? null,
                'job_title'        => $data['job_title'] ?? null,
                // Only a super admin may set a user limit; everyone else's new admins are uncapped
                // only when the creator is uncapped (a capped creator cannot create admins at all, see above).
                'admin_user_limit' => ($data['role'] === 'company_admin' && $actingUser->isSuperAdmin())
                    ? ($data['admin_user_limit'] ?? null)
                    : null,
            ],
            password:  $data['password'],
            createdBy: $actingUser,
        );

        return redirect()
            ->route('company-users.index')
            ->with('success', __('companies.user_created', ['name' => $data['name']]));
    }

    public function edit(Request $request, User $user): Response
    {
        $this->authorizeManagesUsers($request);
        $this->authorizeSameCompany($request, $user);

        return Inertia::render('CompanyUsers/Edit', [
            'company' => ['id' => $request->activeCompany()->id, 'name' => $request->activeCompany()->name],
            'can_set_user_limit' => $request->user()->isSuperAdmin(),
            'user'    => [
                'id'               => $user->id,
                'name'             => $user->name,
                'email'            => $user->email,
                'role'             => $user->role,
                'phone'            => $user->phone,
                'job_title'        => $user->job_title,
                'is_active'        => $user->is_active,
                'admin_user_limit' => $user->admin_user_limit,
                'users_created'    => $user->isCompanyAdmin() ? $user->createdUsers()->count() : null,
            ],
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorizeManagesUsers($request);
        $this->authorizeSameCompany($request, $user);

        $data = $request->validate([
            'name'             => ['required', 'string', 'max:255'],
            'email'            => ['required', 'string', 'email', 'max:255', 'unique:users,email,' . $user->id],
            'role'             => ['required', 'string', 'in:company_admin,user'],
            'phone'            => ['nullable', 'string', 'max:50'],
            'job_title'        => ['nullable', 'string', 'max:255'],
            'is_active'        => ['required', 'boolean'],
            'admin_user_limit' => ['nullable', 'integer', 'min:1'],
            // Optional on edit — "leave blank to keep the current password",
            // same convention as vero-property's UserForm.
            'password'         => ['nullable', 'string', 'confirmed', PasswordRules::defaults()],
        ]);

        $this->guardRoleAndStatus($request->user(), $user, $data);

        $password = $data['password'] ?? null;
        unset($data['password'], $data['password_confirmation']);

        if ($request->user()->isSuperAdmin()) {
            $data['admin_user_limit'] = $data['role'] === 'company_admin' ? ($data['admin_user_limit'] ?? null) : null;
        } else {
            // Only a super admin may change a user limit. Everyone else keeps what is stored
            // (and it is cleared if the person stops being an admin).
            $data['admin_user_limit'] = $data['role'] === 'company_admin' ? $user->admin_user_limit : null;
        }

        if ($password) {
            $data['password'] = Hash::make($password);
        }

        $user->update($data);

        return redirect()
            ->route('company-users.index')
            ->with('success', __('companies.user_updated', ['name' => $data['name']]));
    }

    /**
     * The rules that also apply when EDITING a person:
     *   • an admin with a user limit cannot make anyone an admin, nor change another admin
     *     (setting that admin's password would be a way around the limit);
     *   • nobody can switch off their own account;
     *   • a company always keeps at least one active admin.
     */
    private function guardRoleAndStatus(User $actor, User $user, array $data): void
    {
        $fail = fn (string $field, string $key) => throw ValidationException::withMessages([$field => __('companies.' . $key)]);

        if (! $actor->hasUnlimitedUserCreation()) {
            if ($data['role'] === 'company_admin' && ! $user->isCompanyAdmin()) {
                $fail('role', 'capped_admin_cannot_create_admin');
            }
            if ($user->isCompanyAdmin() && ! $user->is($actor)) {
                $fail('name', 'capped_admin_cannot_change_admin');
            }
        }

        if ($user->is($actor) && ! $data['is_active']) {
            $fail('is_active', 'cannot_switch_off_yourself');
        }

        $stopsBeingActiveAdmin = $user->isCompanyAdmin() && $user->is_active
            && ($data['role'] !== 'company_admin' || ! $data['is_active']);
        if ($stopsBeingActiveAdmin) {
            $others = User::where('company_id', $user->company_id)->where('role', 'company_admin')
                ->where('is_active', true)->whereKeyNot($user->id)->lockForUpdate()->exists();
            if (! $others) {
                $fail($data['role'] !== 'company_admin' ? 'role' : 'is_active', 'last_admin');
            }
        }
    }

    /**
     * A Company Admin must not be able to edit a user in a different
     * company by guessing an ID in the URL — Super-Admin-with-opened-
     * company is allowed since activeCompany() already resolves to
     * that opened company for them.
     */
    private function authorizeSameCompany(Request $request, User $user): void
    {
        abort_unless($user->company_id === $request->activeCompany()->id, 404);
    }

    private function authorizeManagesUsers(Request $request): void
    {
        abort_unless($request->user()->canManageCompanyUsers(), 403, __('errors.forbidden'));
    }
}
