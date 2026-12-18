<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $duplicateUserIds = DB::table('anonymous_registrations')
            ->select('user_id')
            ->whereNotNull('user_id')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('user_id');

        foreach ($duplicateUserIds as $userId) {
            $keepId = DB::table('anonymous_registrations')
                ->where('user_id', $userId)
                ->orderByRaw('CASE WHEN confirmed_at IS NOT NULL THEN 0 ELSE 1 END ASC')
                ->orderBy('id')
                ->value('id');

            if ($keepId !== null) {
                DB::table('anonymous_registrations')
                    ->where('user_id', $userId)
                    ->where('id', '!=', $keepId)
                    ->delete();
            }
        }

        Schema::table('anonymous_registrations', function (Blueprint $table): void {
            $table->dropIndex(['user_id']);
            $table->unique('user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('anonymous_registrations', function (Blueprint $table): void {
            $table->dropUnique(['user_id']);
            $table->index('user_id');
        });
    }
};
