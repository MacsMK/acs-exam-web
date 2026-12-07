<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('acs_teacher_subscriptions', function (Blueprint $table): void {
            $table->text('card_reference')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('acs_teacher_subscriptions', function (Blueprint $table): void {
            $table->dropColumn('card_reference');
        });
    }
};
