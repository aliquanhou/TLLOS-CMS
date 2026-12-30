<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 小工具（页面组件块）
 *
 * @property int $id
 * @property string $area
 * @property string $type
 * @property string|null $title
 * @property array|null $settings
 * @property int $sort
 * @property int $status
 */
class Widget extends Model
{
    protected $table = 'widgets';

    protected $fillable = ['area', 'type', 'title', 'settings', 'sort', 'status'];

    protected $casts = [
        'settings' => 'array',
        'sort' => 'integer',
        'status' => 'integer',
    ];
}
