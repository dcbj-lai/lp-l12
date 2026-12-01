<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('resource_reservations', function (Blueprint $table) {
            $table->timestamp('room_terms_accepted_at')->nullable();
            $table->string('room_terms_version', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('resource_reservations', fn (Blueprint $table) => $table->dropColumn(['room_terms_accepted_at', 'room_terms_version']));
    }
};
