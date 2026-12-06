<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annual_recap_metrics', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->string('event', 32);
            $table->unsignedBigInteger('count');
            $table->unique(['year', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('annual_recap_metrics');
    }
};
