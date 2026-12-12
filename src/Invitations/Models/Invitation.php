<?php

namespace Sunlit\Foundation\Invitations\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Sunlit\Foundation\Admin\Admins;

/**
 * One single-use invitation. Make them through `Invitations::create()`, not directly.
 */
class Invitation extends Model
{
    protected $table = 'foundation_invitations';

    protected $guarded = [];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'created_account' => 'boolean',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
            'text_pending_at' => 'datetime',
        ];
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(app(Admins::class)->model(), 'inviter_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** Not used, withdrawn or run out. */
    public function scopeUsable(Builder $query): void
    {
        $query->whereNull('accepted_at')->whereNull('revoked_at')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function isUsable(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /** "accepted", "revoked", "expired" or "pending". */
    public function status(): string
    {
        return match (true) {
            $this->accepted_at !== null => 'accepted',
            $this->revoked_at !== null => 'revoked',
            ! $this->isUsable() => 'expired',
            default => 'pending',
        };
    }

    /** The link to share. */
    public function url(): string
    {
        return route('foundation.invite', $this->token);
    }

    public function isForEmail(string $email): bool
    {
        return $this->email === null || mb_strtolower($this->email) === mb_strtolower($email);
    }

    /** An account an admin made, waiting for its owner to choose a password. */
    public function isClaim(): bool
    {
        return $this->account_id !== null;
    }
}
