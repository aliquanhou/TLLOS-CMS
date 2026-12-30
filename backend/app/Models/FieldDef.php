<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FieldDef extends Model
{
    protected $table = 'field_defs';

    protected $fillable = [
        'post_type', 'key', 'label', 'type', 'options', 'formula',
        'default_value', 'required', 'show_in_front', 'filterable', 'sortable', 'searchable', 'sort', 'status',
    ];

    protected $casts = [
        'options' => 'array',
        'required' => 'integer',
        'show_in_front' => 'integer',
        'filterable' => 'integer',
        'sortable' => 'integer',
        'searchable' => 'integer',
        'sort' => 'integer',
        'status' => 'integer',
    ];
}
