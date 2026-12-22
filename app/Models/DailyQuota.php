<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyQuota extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['receipts' => 'array'];

    public static function todayKey(): string
    {
        return now('Asia/Karachi')->toDateString();
    }

    public static function current(User $user): self
    {
        $quota = self::firstOrNew(['user_id' => $user->id]);
        if ($quota->day !== self::todayKey()) {
            $quota->fill(['day' => self::todayKey(), 'videos' => 0, 'downloads' => 0, 'receipts' => []]);
        }

        return $quota;
    }
}

