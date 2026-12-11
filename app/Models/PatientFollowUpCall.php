<?php

namespace App\Models;

use App\Traits\ClinicScoped;
use Database\Factories\PatientFollowUpCallFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One call about a follow-up and how it went. Written through `Patient\FollowUps`. */
class PatientFollowUpCall extends Model
{
    /** @use HasFactory<PatientFollowUpCallFactory> */
    use ClinicScoped, HasFactory;

    public const NO_ANSWER = 'no_answer';

    public const WILL_COME = 'will_come';

    public const CALL_LATER = 'call_later';

    public const NOT_COMING = 'not_coming';

    public const WRONG_NUMBER = 'wrong_number';

    public const OUTCOMES = [
        self::NO_ANSWER => 'Did not pick up',
        self::WILL_COME => 'Will come',
        self::CALL_LATER => 'Asked to call later',
        self::NOT_COMING => 'Not coming',
        self::WRONG_NUMBER => 'Wrong number',
    ];

    protected $fillable = ['clinic_id', 'follow_up_id', 'outcome', 'note', 'called_by'];

    public function caller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'called_by');
    }
}
