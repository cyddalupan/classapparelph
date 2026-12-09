<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * (2026-12-09, Andrew) Collection rules — settings para sa automatic na pagsingil
 * ng DISPATCH/UNPAID orders (7-day bell notify, 14-day 50% rule, atbp).
 *
 * DRAFT LANG ITO: OFF by default (`is_active = 0`), at wala pang anumang
 * automation na tumatakbo. Additive lang: bagong table, walang binabago sa
 * existing tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('collection_rules_settings')) {
            return;
        }

        Schema::create('collection_rules_settings', function (Blueprint $table) {
            $table->id();

            // Master switch — kapag 0, walang gagawin ang system kahit anong rule.
            $table->boolean('is_active')->default(false);
            // Dry-run: ipakita lang ang listahan, walang actual notification/lock.
            $table->boolean('dry_run')->default(true);

            // Araw bago magsimula ang unang reminder (default 7).
            $table->unsignedSmallInteger('notify_after_days')->default(7);
            // Ilang araw ang pagitan ng reminders pagkatapos ng una.
            $table->unsignedSmallInteger('notify_repeat_days')->default(7);
            // Oras ng pagpapadala (0-23, Asia/Manila).
            $table->unsignedTinyInteger('notify_hour')->default(9);

            // Thresholds — listahan ng {day, percent, amount}. Ang mas mataas na
            // `day` ay mas mataas ang antas (hierarchy).
            $table->json('thresholds')->nullable();

            // Basehan ng pagbilang: 'per_order' o 'per_agent_total'.
            $table->string('basis', 20)->default('per_agent_total');
            // Kapag lumabag: 'warn' (notify lang) o 'block' (pigilan ang bagong sale).
            $table->string('enforcement', 20)->default('warn');

            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_rules_settings');
    }
};
