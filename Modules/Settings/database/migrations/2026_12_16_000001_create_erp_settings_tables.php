<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('erp_settings')) {
            Schema::create('erp_settings', function (Blueprint $table) {
                $table->id();

                // Contact Information
                $table->string('email')->nullable();
                $table->string('phone')->nullable();
                $table->string('whatsapp')->nullable();
                $table->string('emergency_phone')->nullable();

                // Branding & Media
                $table->string('logo')->nullable();
                $table->string('favicon')->nullable();
                $table->string('login_image')->nullable();
                $table->string('primary_color', 20)->default('#0b284e');

                // Regional & Financial Settings
                $table->string('currency')->default('KWD');
                $table->string('currency_symbol')->default('د.ك');
                $table->string('timezone')->default('Asia/Kuwait');
                $table->string('default_locale')->default('ar');
                $table->string('tax_number')->nullable();

                // Social Media Links
                $table->string('facebook')->nullable();
                $table->string('instagram')->nullable();
                $table->string('twitter')->nullable();
                $table->string('tiktok')->nullable();
                $table->string('youtube')->nullable();

                $table->timestamps();
            });
        }

        if (! Schema::hasTable('erp_setting_translations')) {
            Schema::create('erp_setting_translations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('setting_id')->constrained('erp_settings')->cascadeOnDelete();
                $table->string('locale', 10)->index();

                $table->string('site_name')->nullable();
                $table->string('slogan')->nullable();
                $table->text('address')->nullable();
                $table->text('footer_text')->nullable();

                $table->unique(['setting_id', 'locale']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_setting_translations');
        Schema::dropIfExists('erp_settings');
    }
};
