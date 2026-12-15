<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('anonymous_registrations', function (Blueprint $table): void {
            $table->dropIndex(['anonymous_ticket_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('anonymous_registrations', function (Blueprint $table): void {
            $table->index('anonymous_ticket_id');
        });
    }
};
