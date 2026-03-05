<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryItem extends Model
{
    protected $fillable = [
        'unique_key',
        'product_title',
        'product_description',
        'style_number',
        'sanmar_mainframe_color',
        'size',
        'color_name',
        'piece_price',
        'file_upload_id',
    ];

    protected $casts = [
        'piece_price' => 'decimal:2',  // Auto-format price
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
