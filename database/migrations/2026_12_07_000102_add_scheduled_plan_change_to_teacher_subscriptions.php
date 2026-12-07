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
            $table->foreignId('scheduled_package_id')->nullable()->constrained('acs_subscription_packages')->restrictOnDelete();
            $table->decimal('scheduled_monthly_price', 10, 2)->nullable();
            $table->enum('plan_change_status', ['scheduled', 'blocked', 'awaiting_payment'])->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('acs_teacher_subscriptions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('scheduled_package_id');
            $table->dropColumn(['scheduled_monthly_price', 'plan_change_status']);
        });
    }
};
