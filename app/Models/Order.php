<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;
    protected $fillable = [
        'user_id',
        'address_id',
        'status',
        'total',
        'transaction_id',
        'payment_status',
        'payment_reference',
    ];
    public function items(){
        return $this->hasMany(OrderItem::class);
    }
    public function address(){
        return $this->belongsTo(Address::class);
    }
    public function user(){
        return $this->belongsTo(User::class);
    }
}
