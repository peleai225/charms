<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolListItem extends Model
{
    protected $fillable = ['school_list_id', 'product_id', 'quantity', 'position'];

    protected $casts = ['quantity' => 'integer', 'position' => 'integer'];

    public function schoolList(): BelongsTo
    {
        return $this->belongsTo(SchoolList::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
