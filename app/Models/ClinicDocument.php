<?php

namespace App\Models;

use App\Traits\ClinicScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One of the clinic's own papers (registration, licence, agreement, blank
 * form), kept on the private disk. Removing one hides it; the file stays.
 */
class ClinicDocument extends Model
{
    use ClinicScoped, SoftDeletes;

    public const CATEGORIES = [
        'licence' => 'Licences & registration',
        'agreement' => 'Agreements',
        'insurance' => 'Insurance',
        'equipment' => 'Equipment & warranty',
        'form' => 'Forms & templates',
        'other' => 'Other',
    ];

    /** How many days before it runs out the owner is told. */
    public const EXPIRY_NOTICE_DAYS = 30;

    protected $fillable = [
        'clinic_id', 'title', 'category', 'file_path', 'file_name', 'mime_type', 'file_size_bytes', 'file_sha256', 'expires_on', 'staff_visible', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return ['expires_on' => 'date', 'staff_visible' => 'boolean'];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
