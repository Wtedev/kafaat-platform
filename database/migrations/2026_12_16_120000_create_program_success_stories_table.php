<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A beneficiary's success story and star rating for a program. One per person per
 * program, and public only after staff approve it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_success_stories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('training_program_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->unsignedTinyInteger('rating');
            $table->string('status', 20)->default('pending');
            $table->timestamp('consented_at');
            $table->timestamp('submitted_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['training_program_id', 'user_id']);
            $table->index(['training_program_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_success_stories');
    }
};
