<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->foreignUuid('approver_2_id')->nullable()->after('approver_id')->index();
            $table->foreignUuid('approver_3_id')->nullable()->after('approver_2_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropIndex(['approver_2_id']);
            $table->dropIndex(['approver_3_id']);
            $table->dropColumn(['approver_2_id', 'approver_3_id']);
        });
    }
};
