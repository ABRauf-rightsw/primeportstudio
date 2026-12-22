<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\Preset;
use App\Models\TransferMethod;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Meezan Bank', 'Easypaisa', 'JazzCash'] as $name) {
            TransferMethod::firstOrCreate(compact('name'));
        }
        foreach ([['Basic', 0, 1, 3, 8, 1800, 720, false], ['Creator', 1000, 5, 25, 12, 3600, 1080, true], ['Premium', 2500, 15, 100, 30, 7200, 1080, true]] as $i => [$name,$price,$videos,$downloads,$clips,$seconds,$height,$intro]) {
            Plan::firstOrCreate(['id' => $i + 1], compact('name', 'price', 'videos', 'downloads', 'clips', 'seconds', 'height', 'intro') + ['outro' => $intro]);
        }
        foreach (['YouTube Shorts' => 'youtube', 'Instagram Reels' => 'instagram', 'TikTok' => 'tiktok', 'Facebook Reels' => 'facebook'] as $name => $icon) {
            Preset::firstOrCreate(compact('name'), compact('icon') + ['height' => 1080, 'seconds' => $icon === 'facebook' ? 90 : 180]);
        }
        $this->call(AdminSeeder::class);
    }
}
