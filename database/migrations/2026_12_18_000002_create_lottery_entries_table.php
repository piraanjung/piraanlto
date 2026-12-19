<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lottery_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->string('number', 3);
            $table->enum('bet_type', ['2_top', '2_bottom', '3_top', '3_tod', 'run_top', 'run_bottom']);
            $table->integer('amount');
            $table->timestamps();

            $table->index(['bet_type', 'number']);
            $table->index('number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lottery_entries');
    }
};
