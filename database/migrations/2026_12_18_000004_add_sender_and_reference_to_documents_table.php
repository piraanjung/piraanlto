<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->foreignId('sender_id')
                ->nullable()
                ->after('id')
                ->constrained('senders')
                ->nullOnDelete();
            $table->boolean('is_reference')->default(false)->after('status');
            $table->json('reference_json')->nullable()->after('raw_ai_json');

            $table->index(['sender_id', 'is_reference']);
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex(['sender_id', 'is_reference']);
            $table->dropConstrainedForeignId('sender_id');
            $table->dropColumn(['is_reference', 'reference_json']);
        });
    }
};
