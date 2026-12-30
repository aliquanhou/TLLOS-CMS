<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContentType extends Model
{
    protected $table = 'content_types';

    protected $fillable = [
        'key', 'label', 'icon', 'description', 'supports',
        'is_builtin', 'has_archive', 'sort', 'status',
    ];

    protected $casts = [
        'supports' => 'array',
        'is_builtin' => 'integer',
        'has_archive' => 'integer',
        'sort' => 'integer',
        'status' => 'integer',
    ];
}
