<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_delivery_logs', function (Blueprint $table) {
            $table->id();
            // Tanpa foreign key ke dokumen agar riwayat tetap ada walau dokumennya dihapus permanen.
            $table->string('document_type', 20);
            $table->unsignedBigInteger('document_id');
            $table->string('document_number')->nullable();
            $table->string('client_name')->nullable();
            $table->string('phone', 30);
            $table->string('recipient_name')->nullable();
            $table->boolean('with_signature')->nullable();
            $table->text('message')->nullable();
            $table->boolean('text_sent')->default(false);
            $table->string('status', 20)->default('pending')->index();
            $table->text('error_message')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            // Unik: satu log hanya bisa dikirim ulang satu kali, percobaan berikutnya dari log terbaru.
            $table->foreignId('resend_of_id')->nullable()->unique()
                ->constrained('whatsapp_delivery_logs')->nullOnDelete();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->index(['document_type', 'document_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_delivery_logs');
    }
};
