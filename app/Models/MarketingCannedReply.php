<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved reply a rep can drop into the inbox composer.
 *
 * Shared with the team when `user_id` is null, otherwise one person's own.
 */
class MarketingCannedReply extends Model
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'user_id',
        'title',
        'body',
        'uses',
    ];

    protected $casts = [
        'uses' => 'integer',
    ];

    /**
     * Every reply this person may use: the team's, and their own.
     *
     * A head-office user has no organisation of their own and works as the provider
     * organisation, so the scope reads the resolved one — not the raw column, which
     * is null for them and would have matched nothing.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query
            ->where('organization_id', $user->resolveOrganizationId())
            ->where(fn (Builder $q) => $q->whereNull('user_id')->orWhere('user_id', $user->id));
    }

    public function isShared(): bool
    {
        return $this->user_id === null;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
