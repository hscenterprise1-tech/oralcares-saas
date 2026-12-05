<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompanyAsset extends Model
{
    use HasFactory;

    protected $table = 'company_assets';

    protected $fillable = ['asset_code', 'name', 'category', 'serial_number', 'purchased_on', 'cost', 'status', 'employee_id', 'assigned_on', 'notes'];

    protected function casts(): array
    {
        return ['purchased_on' => 'date', 'assigned_on' => 'date', 'cost' => 'decimal:2'];
    }

    /** @var list<string> */
    public const CATEGORIES = ['laptop', 'phone', 'sim', 'monitor', 'accessory', 'software', 'furniture', 'other'];

    /** @var list<string> */
    public const STATUSES = ['available', 'assigned', 'repair', 'retired'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(CompanyEmployee::class, 'employee_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(CompanyAssetEvent::class, 'asset_id')->latest('id');
    }
}
