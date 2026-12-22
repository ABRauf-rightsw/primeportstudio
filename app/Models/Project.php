<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['settings' => 'array'];

    public function clips()
    {
        return $this->hasMany(Clip::class);
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }
}
