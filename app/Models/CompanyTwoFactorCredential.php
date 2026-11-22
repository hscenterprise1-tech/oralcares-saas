<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company user's authenticator-app secret and recovery codes.
 *
 * Company portal only: clinic sign-in does not use it.
 */
class CompanyTwoFactorCredential extends Model
{
    /** @var list<string> */
    protected $fillable = ['user_id', 'secret', 'confirmed_at', 'last_used_step', 'recovery_codes'];

    /** @var list<string> */
    protected $hidden = ['secret', 'recovery_codes'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'confirmed_at' => 'datetime',
            'last_used_step' => 'integer',
            'recovery_codes' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }
}
