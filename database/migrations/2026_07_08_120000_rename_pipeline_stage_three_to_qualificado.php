<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('pipeline_stages')
            ->where('sort_order', 3)
            ->update(['name' => 'Qualificado', 'slug' => 'qualificado', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('pipeline_stages')
            ->where('sort_order', 3)
            ->update(['name' => 'Visita Técnica', 'slug' => 'visita_tecnica', 'updated_at' => now()]);
    }
};
