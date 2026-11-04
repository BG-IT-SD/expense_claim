<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('map_places')) {
            return;
        }

        Schema::table('map_places', function (Blueprint $table): void {
            if (!Schema::hasColumn('map_places', 'attribution')) {
                $table->string('attribution')->nullable();
            }

            if (!Schema::hasColumn('map_places', 'attribution_url')) {
                $table->string('attribution_url', 2048)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('map_places')) {
            return;
        }

        Schema::table('map_places', function (Blueprint $table): void {
            $columns = [];

            if (Schema::hasColumn('map_places', 'attribution')) {
                $columns[] = 'attribution';
            }

            if (Schema::hasColumn('map_places', 'attribution_url')) {
                $columns[] = 'attribution_url';
            }

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
