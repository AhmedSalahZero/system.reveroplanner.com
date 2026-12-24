<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use App\Services\Auth\EmailVerificationService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    // ── Fillable ───────────────────────────────────────────────
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'company_id',
        'language',
        'theme',
        'is_active',
        'phone',
        'job_title',
        'admin_user_limit',
        'created_by',
    ];

    // ── Hidden ────────────────────────────────────────────────
    protected $hidden = [
        'password',
        'remember_token',
    ];

    // ── Casts ─────────────────────────────────────────────────
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password'          => 'hashed',
        'is_active'         => 'boolean',
        'company_id'        => 'integer',
        'admin_user_limit'  => 'integer',
    ];

    // ── Role helpers ─────────────────────────────────────────
    // Three roles: super_admin (platform, no company), company_admin
    // (tied to a company, can create Users), user (tied to a
    // company). company_admin and user have identical project
    // permissions — the only difference is user management.
    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isCompanyAdmin(): bool
    {
        return $this->role === 'company_admin';
    }

    public function isUser(): bool
    {
        return $this->role === 'user';
    }

    /**
     * Can this person manage Users within a company (create/remove them)?
     * True for company_admin always; true for super_admin only while
     * they've opened a company (checked at the controller/policy level
     * via the resolved "active company" context, not here).
     */
    public function canManageCompanyUsers(): bool
    {
        return $this->isCompanyAdmin() || $this->isSuperAdmin();
    }

    // ── Per-Company-Admin user creation limit ────────────────────
    // admin_user_limit is only meaningful when role = company_admin.
    // Null = unlimited (the default). A Super Admin never has a
    // limit, regardless of what's stored on the row.
    public function createdUsers(): HasMany
    {
        return $this->hasMany(User::class, 'created_by');
    }

    public function hasUnlimitedUserCreation(): bool
    {
        return $this->isSuperAdmin() || $this->admin_user_limit === null;
    }

    public function remainingUserSlots(): ?int
    {
        if ($this->hasUnlimitedUserCreation()) {
            return null;
        }

        return max(0, $this->admin_user_limit - $this->createdUsers()->count());
    }

    public function canCreateAnotherUser(): bool
    {
        return $this->hasUnlimitedUserCreation() || $this->remainingUserSlots() > 0;
    }

    /**
     * When AUTH_EMAIL_VERIFICATION_ENABLED=false, treat every user as verified.
     */
    public function hasVerifiedEmail(): bool
    {
        if (! config('auth_verification.enabled')) {
            return true;
        }

        return $this->email_verified_at !== null;
    }

    public function sendEmailVerificationNotification(): void
    {
        app(EmailVerificationService::class)->issueAndSend($this);
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    // ── Relationships ─────────────────────────────────────────
    public function emailVerificationCodes(): HasMany
    {
        return $this->hasMany(EmailVerificationCode::class);
    }

    /**
     * The company this person belongs to. Null for super_admin.
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    // Magic ReveroPlanner domain relationships (projects, etc.) will be
    // added here in Phase 3 once the ProjectLand model exists.
}
