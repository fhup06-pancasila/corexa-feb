<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Salinan kunci jawaban per soal pada saat soal dibagikan ke attempt.
 * Penilaian memakai salinan ini sehingga perubahan kunci di bank soal setelahnya
 * (termasuk perubahan langsung di database) tidak mengubah skor attempt tersebut.
 * Baris lama dibiarkan NULL dan tetap dinilai dengan kunci yang tersimpan di bank soal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attempt_question', function (Blueprint $table) {
            $table->unsignedBigInteger('correct_option_id')->nullable()->after('order');
            $table->boolean('key_valid')->nullable()->after('correct_option_id')
                ->comment('NULL = belum ada salinan kunci (data lama); false = kunci tidak tunggal saat dibagikan');
        });
    }

    public function down(): void
    {
        Schema::table('attempt_question', function (Blueprint $table) {
            $table->dropColumn(['correct_option_id', 'key_valid']);
        });
    }
};
