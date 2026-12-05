<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyAnnouncement extends Model
{
    use HasFactory;

    protected $table = 'company_announcements';

    protected $fillable = ['title', 'body', 'pinned', 'expires_on', 'published_by'];

    protected function casts(): array
    {
        return ['pinned' => 'boolean', 'expires_on' => 'date'];
    }

    /**
     * What staff should still be reading: unexpired, pinned first.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->where(fn (Builder $inner) => $inner->whereNull('expires_on')->orWhereDate('expires_on', '>=', now()->toDateString()))
            ->orderByDesc('pinned')
            ->orderByDesc('id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
