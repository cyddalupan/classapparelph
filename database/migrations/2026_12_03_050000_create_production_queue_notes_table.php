<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * (2026-12-03, Andrew) TV Queue slideshow notes — admin writes a short note sa
 * slideshow page, at lumalabas ito bilang huling slide (5/6/9 layout).
 * Additive lang: bagong table, walang binabago sa existing tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('production_queue_notes')) {
            return;
        }

        Schema::create('production_queue_notes', function (Blueprint $table) {
            $table->id();
            $table->text('body');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_queue_notes');
    }
};
