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
        if (! Schema::hasTable('whatsapp_settings')) {
            Schema::create('whatsapp_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('marquee_id')->unique()->constrained('marquees')->onDelete('cascade');
                $table->boolean('is_enabled')->default(false);
                $table->string('provider', 30)->default('cloud_api'); // cloud_api, wa_link
                $table->string('phone_number_id')->nullable();
                $table->string('business_account_id')->nullable();
                $table->text('access_token')->nullable();
                $table->string('api_version', 20)->default('v21.0');
                $table->string('default_country_code', 10)->default('92');
                $table->boolean('auto_send_payment_receipt')->default(false);
                $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
                $table->foreignId('updated_by')->nullable()->constrained('users')->onDelete('set null');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('whatsapp_logs')) {
            Schema::create('whatsapp_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('marquee_id')->constrained('marquees')->onDelete('cascade');
                $table->foreignId('branch_id')->nullable()->constrained('branches')->onDelete('set null');
                $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null');
                $table->string('recipient_phone', 50);
                $table->string('recipient_name')->nullable();
                $table->string('document_type', 50); // quotation, booking_invoice, payment_receipt, balance_reminder
                $table->string('reference_type')->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('delivery_mode', 30)->default('wa_link'); // cloud_api, wa_link
                $table->string('status', 30)->default('sent'); // sent, failed, opened_link
                $table->text('message_body');
                $table->string('attachment_name')->nullable();
                $table->string('provider_message_id')->nullable();
                $table->text('error_message')->nullable();
                $table->json('provider_response')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();

                $table->index(['marquee_id', 'document_type', 'created_at']);
                $table->index(['reference_type', 'reference_id']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_logs');
        Schema::dropIfExists('whatsapp_settings');
    }
};
