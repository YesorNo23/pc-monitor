<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GlobalSetting extends Model
{
    protected $fillable = ['id', 'agent_config'];

    protected function casts(): array
    {
        return ['agent_config' => 'array'];
    }
}
