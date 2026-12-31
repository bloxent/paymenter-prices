<?php

namespace Paymenter\Extensions\Others\BloxentPrices\Models;

use App\Models\Model;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Change extends Model
{
    protected $table = 'ext_bloxent_prices_changes';

    protected $guarded = [];

    protected $casts = ['rule' => 'array', 'undone_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
