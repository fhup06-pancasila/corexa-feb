<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Pelaku dan ID permintaan untuk mencocokkan riwayat attempt dengan log server. */
    public function up(): void
    {
        Schema::table('exam_attempt_events', function (Blueprint $table) {
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('request_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('exam_attempt_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('actor_id');
            $table->dropIndex(['request_id']);
            $table->dropColumn('request_id');
        });
    }
};
