<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ReelTask extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['settings' => 'encrypted:array', 'progress' => 'encrypted:array', 'expires_at' => 'datetime'];

    public function directory(): string
    {
        return storage_path('app/private/reel-transfers/'.$this->id);
    }

    public function purge(): void
    {
        $dir = $this->directory();
        if (is_dir($dir)) {
            File::deleteDirectory($dir);
            clearstatcache(true, $dir);
            abort_if(is_dir($dir), 503, 'Temporary transfer cleanup is pending.');
        }
    }

    public function remove(): void
    {
        $this->purge();
        $this->delete();
    }

    public static function sweep(): void
    {
        DB::transaction(function () {
            foreach (self::where('expires_at', '<=', now())->limit(10)->lockForUpdate()->get() as $task) {
                $task->remove();
            }
        });
    }
}
