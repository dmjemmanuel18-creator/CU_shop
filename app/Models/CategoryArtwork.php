<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CategoryArtwork extends Model
{
    protected $fillable = [
        'category',
        'image_path',
    ];
}
