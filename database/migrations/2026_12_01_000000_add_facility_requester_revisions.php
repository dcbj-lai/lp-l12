<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('facility_requester_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained('resource_reservations');
            $table->foreignId('access_link_id')->constrained('facility_reservation_access_links');
            $table->json('before');
            $table->json('after');
            $table->text('reason');
            $table->timestamps();
            $table->index(['reservation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_requester_revisions');
    }
};
