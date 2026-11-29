<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('acs_groups', function (Blueprint $table): void {
            $table->unsignedInteger('edit_version')->default(0);
            $table->char('creation_key', 64)->nullable();
            $table->unique(['teacher_id', 'creation_key']);
        });
    }

    public function down(): void
    {
        Schema::table('acs_groups', function (Blueprint $table): void {
            $table->dropUnique(['teacher_id', 'creation_key']);
            $table->dropColumn(['edit_version', 'creation_key']);
        });
    }
};
