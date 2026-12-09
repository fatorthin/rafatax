<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eoffice_letter_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('document_title');
            $table->string('form_type')->default('rich_text');
            $table->enum('company_type', ['pt', 'kkp', 'both'])->default('both');
            $table->string('number_pattern_pt')->nullable();
            $table->string('number_pattern_kkp')->nullable();
            $table->string('default_city')->default('Sukoharjo');
            $table->longText('body_template')->nullable();
            $table->json('default_signatures')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eoffice_letter_templates');
    }
};
