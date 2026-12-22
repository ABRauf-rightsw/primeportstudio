<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_quotas', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->date('day')->index();
            $t->unsignedInteger('videos')->default(0);
            $t->unsignedInteger('downloads')->default(0);
            $t->json('receipts');
        });
        foreach ([1 => ['Basic', 1, 3], 2 => ['Creator', 5, 25], 3 => ['Premium', 15, 100]] as $id => [$name,$videos,$downloads]) {
            $data = compact('videos', 'downloads');
            if ($id === 1) {
                $data['name'] = $name;
            }
            DB::table('plans')->where('id', $id)->update($data);
        }
    }

    public function down(): void
    {
        foreach ([1 => ['Free', 3, 2], 2 => ['Creator', 20, 100], 3 => ['Premium', 70, 2100]] as $id => [$name,$videos,$downloads]) {
            DB::table('plans')->where('id', $id)->update(compact('name', 'videos', 'downloads'));
        }
        Schema::dropIfExists('daily_quotas');
    }
};
