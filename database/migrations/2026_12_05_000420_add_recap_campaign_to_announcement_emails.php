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
        Schema::table('announcements', function (Blueprint $table) {
            $table->boolean('is_recap_email_campaign')->default(false);
            $table->boolean('recap_email_scheduled')->default(false);
            $table->timestamp('recap_email_last_run_at')->nullable();
            $table->timestamp('recap_email_resume_at')->nullable();
            $table->string('recap_email_wait_reason')->nullable();
        });

        Schema::table('announcement_email_deliveries', function (Blueprint $table) {
            $table->string('recipient_locale', 2)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('announcement_email_deliveries', function (Blueprint $table) {
            $table->dropColumn('recipient_locale');
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn(['is_recap_email_campaign', 'recap_email_scheduled', 'recap_email_last_run_at', 'recap_email_resume_at', 'recap_email_wait_reason']);
        });
    }
};
