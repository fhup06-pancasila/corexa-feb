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
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prodi_id')->constrained('prodis')->cascadeOnDelete();
            $table->foreignId('subject_id')->comment('Topik Soal')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('user_id')->comment('Dosen pembuat')->constrained('users')->cascadeOnDelete();
            $table->string('tik')->nullable();
            $table->text('topic_module')->nullable();
            $table->string('cognitive_level', 10)->nullable();
            $table->string('difficulty_level', 10)->nullable();
            $table->string('question_format', 5);
            $table->text('indicator')->nullable();
            $table->longText('question_text');
            $table->longText('explanation')->nullable();
            $table->timestamps();
        });;
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('questions');
    }
};
