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
        if (! Schema::hasTable('quotations')) {
            Schema::create('quotations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('marquee_id')->constrained('marquees')->onDelete('cascade');
                $table->foreignId('branch_id')->constrained('branches')->onDelete('cascade');
                $table->string('quotation_number', 50);

                // Optional CRM & Customer links
                $table->foreignId('lead_id')->nullable()->constrained('leads')->onDelete('set null');
                $table->foreignId('customer_id')->nullable()->constrained('customers')->onDelete('set null');

                // Client details snapshot (allows quoting prospects before creating a customer profile)
                $table->string('client_name');
                $table->string('client_phone', 50);
                $table->string('client_email')->nullable();
                $table->string('client_city')->nullable()->default('Lahore');

                // Event details
                $table->foreignId('event_type_id')->nullable()->constrained('event_types')->onDelete('set null');
                $table->foreignId('hall_id')->nullable()->constrained('halls')->onDelete('set null');
                $table->foreignId('slot_id')->nullable()->constrained('slots')->onDelete('set null');
                $table->foreignId('package_id')->nullable()->constrained('packages')->onDelete('set null');
                $table->date('event_date');
                $table->string('start_time', 20)->nullable();
                $table->string('end_time', 20)->nullable();
                $table->unsignedInteger('guest_count')->default(100);
                $table->boolean('no_food')->default(false);

                // Commercial figures
                $table->decimal('per_plate_price', 12, 2)->default(0.00);
                $table->decimal('package_amount', 12, 2)->default(0.00);
                $table->decimal('hall_charges', 12, 2)->default(0.00);
                $table->decimal('extra_charges', 12, 2)->default(0.00);
                $table->decimal('discount_amount', 12, 2)->default(0.00);
                $table->decimal('security_deposit', 12, 2)->default(0.00);
                $table->decimal('tax_rate', 5, 2)->default(0.00);
                $table->decimal('tax_amount', 12, 2)->default(0.00);
                $table->decimal('subtotal', 12, 2)->default(0.00);
                $table->decimal('grand_total', 12, 2)->default(0.00);

                // Quotation lifecycle & terms
                $table->date('quotation_date');
                $table->date('valid_until');
                $table->string('status', 30)->default('draft'); // draft, sent, accepted, rejected, expired, converted
                $table->text('notes')->nullable();
                $table->text('terms_and_conditions')->nullable();

                // Conversion linkage
                $table->foreignId('converted_booking_id')->nullable()->constrained('bookings')->onDelete('set null');
                $table->timestamp('converted_at')->nullable();

                // Audit columns
                $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
                $table->foreignId('updated_by')->nullable()->constrained('users')->onDelete('set null');
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['marquee_id', 'quotation_number']);
                $table->index(['marquee_id', 'branch_id', 'status']);
                $table->index(['marquee_id', 'event_date']);
                $table->index(['marquee_id', 'valid_until']);
            });
        }

        if (! Schema::hasTable('quotation_halls')) {
            Schema::create('quotation_halls', function (Blueprint $table) {
                $table->id();
                $table->foreignId('quotation_id')->constrained('quotations')->onDelete('cascade');
                $table->foreignId('hall_id')->constrained('halls')->onDelete('cascade');
                $table->timestamps();

                $table->unique(['quotation_id', 'hall_id']);
            });
        }

        if (! Schema::hasTable('quotation_menu_items')) {
            Schema::create('quotation_menu_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('quotation_id')->constrained('quotations')->onDelete('cascade');
                $table->foreignId('menu_item_id')->constrained('menu_items')->onDelete('cascade');
                $table->string('custom_note')->nullable();
                $table->boolean('managed_by_host')->default(false);
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('quotation_extra_services')) {
            Schema::create('quotation_extra_services', function (Blueprint $table) {
                $table->id();
                $table->foreignId('quotation_id')->constrained('quotations')->onDelete('cascade');
                $table->foreignId('extra_service_id')->nullable()->constrained('extra_services')->onDelete('set null');
                $table->string('service_name');
                $table->decimal('unit_price', 12, 2)->default(0.00);
                $table->unsignedInteger('quantity')->default(1);
                $table->decimal('total_price', 12, 2)->default(0.00);
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quotation_extra_services');
        Schema::dropIfExists('quotation_menu_items');
        Schema::dropIfExists('quotation_halls');
        Schema::dropIfExists('quotations');
    }
};
