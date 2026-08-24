<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'method',
        'amount',
        'currency',
        'md5',
        'qr_string',
        'status',
        'paid_at',
        'external_ref',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
