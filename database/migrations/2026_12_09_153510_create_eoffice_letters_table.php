<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eoffice_letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('letter_template_id')
                ->constrained('eoffice_letter_templates')
                ->restrictOnDelete();
            $table->string('letter_number')->index();
            $table->enum('company_type', ['pt', 'kkp'])->default('pt');
            $table->enum('client_input_type', ['database', 'manual'])->default('database');
            $table->foreignId('client_id')
                ->nullable()
                ->constrained('clients')
                ->nullOnDelete();
            $table->string('client_name');
            $table->string('client_npwp')->nullable();
            $table->text('client_address')->nullable();
            $table->string('letter_city')->default('Sukoharjo');
            $table->date('letter_date');
            $table->string('subject')->nullable();
            $table->json('payload')->nullable();
            $table->json('signatures')->nullable();
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['letter_template_id', 'company_type', 'letter_date'], 'eoffice_letters_template_company_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eoffice_letters');
    }
};
