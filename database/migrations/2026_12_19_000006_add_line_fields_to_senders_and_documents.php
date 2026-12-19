<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('senders', function (Blueprint $table) {
            $table->string('line_user_id')->nullable()->unique()->after('folder_name');
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->string('source_type', 30)->nullable()->after('original_name');
            $table->index('source_type');
        });
    }

    public function down(): void
    {
        Schema::table('senders', function (Blueprint $table) {
            $table->dropUnique(['line_user_id']);
            $table->dropColumn('line_user_id');
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex(['source_type']);
            $table->dropColumn('source_type');
        });
    }
};
