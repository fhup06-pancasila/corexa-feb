<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Urutan niat peserta; jawaban lama tanpa revisi tetap sah dan dibiarkan kosong. */
    public function up(): void
    {
        Schema::table('student_answers', function (Blueprint $table) {
            $table->unsignedBigInteger('client_revision')->nullable()->after('question_option_id');
        });
    }

    public function down(): void
    {
        Schema::table('student_answers', function (Blueprint $table) {
            $table->dropColumn('client_revision');
        });
    }
};
