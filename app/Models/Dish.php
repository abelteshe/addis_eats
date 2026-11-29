<?php

namespace App\Models;

use App\Enum\OrderStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Dish extends Model
{
    /** @use HasFactory<\Database\Factories\DishFactory> */
    use HasFactory;
    // use SoftDeletes;

    // protected $table = 'dishes';

    // protected $primaryKey = 'id';

    // Which columns may be mass-assigned from a request
    protected $fillable = [
        'name',
        'restaurant',
        'price',
        'is_fasting',
        'area',
    ];
    // PHP types on the way out, database types on the way in
    protected function casts(): array
    {
        return [
            'is_fasting' => 'boolean',
            'price'      => 'integer',
            'status'     => OrderStatus::class,   // yesterday's enum
        ];
    }

    public function phone()
    {
        return 'dsf';
    }
}
