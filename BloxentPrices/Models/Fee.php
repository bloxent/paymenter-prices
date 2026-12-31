<?php

namespace Paymenter\Extensions\Others\BloxentPrices\Models;

use App\Models\Gateway;
use App\Models\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Fee extends Model
{
    protected $table = 'ext_bloxent_prices_fees';

    protected $guarded = [];

    protected $casts = ['percent' => 'float', 'fixed' => 'float', 'least' => 'float', 'most' => 'float', 'off' => 'boolean', 'spare' => 'boolean', 'is_on' => 'boolean'];

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(Gateway::class);
    }
}
