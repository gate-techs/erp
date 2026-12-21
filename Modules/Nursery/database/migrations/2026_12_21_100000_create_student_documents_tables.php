<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('student_document_types')) {
            Schema::create('student_document_types', function (Blueprint $table) {
                $table->id();
                $table->string('name_ar');
                $table->string('name_en');
                $table->boolean('is_required')->default(true);
                $table->boolean('has_expiry')->default(false);
                $table->unsignedInteger('sort')->default(0);
                $table->boolean('status')->default(true);
                $table->timestamps();
            });

            $now = now();
            DB::table('student_document_types')->insert([
                ['name_ar' => 'شهادة ميلاد الطفل', 'name_en' => 'Child Birth Certificate', 'is_required' => 1, 'has_expiry' => 0, 'sort' => 1, 'status' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['name_ar' => 'صورة هوية الأب من تطبيق هويتي', 'name_en' => 'Father ID (Hawiyati app)', 'is_required' => 1, 'has_expiry' => 1, 'sort' => 2, 'status' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['name_ar' => 'صورة هوية الأم من تطبيق هويتي', 'name_en' => 'Mother ID (Hawiyati app)', 'is_required' => 1, 'has_expiry' => 1, 'sort' => 3, 'status' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['name_ar' => 'صورة هوية الطفل من تطبيق هويتي', 'name_en' => 'Child ID (Hawiyati app)', 'is_required' => 1, 'has_expiry' => 1, 'sort' => 4, 'status' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['name_ar' => 'شهادة التطعيمات', 'name_en' => 'Vaccination Certificate', 'is_required' => 1, 'has_expiry' => 0, 'sort' => 5, 'status' => 1, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }

        if (! Schema::hasTable('student_documents')) {
            Schema::create('student_documents', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('student_id')->index();
                $table->foreignId('document_type_id')->constrained('student_document_types')->cascadeOnDelete();
                $table->string('file_path');
                $table->string('original_name')->nullable();
                $table->string('status', 20)->default('pending')->index(); // pending | approved | rejected
                $table->date('expiry_date')->nullable();
                $table->string('rejection_reason')->nullable();
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->unique(['student_id', 'document_type_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_documents');
        Schema::dropIfExists('student_document_types');
    }
};
