<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Address extends Model
{
    use HasFactory;
    protected $fillable = [
        'user_id',
        'type',
        'full_name',
        'phone',
        'street_address',
        'complex_unit',
        'suburb',
        'city',
        'province_state',
        'postal_code',
        'country',
        'delivery_instructions',
        'is_default',
    ];
    public function user(){
        return $this->belongsTo(User::class);
    }
}
