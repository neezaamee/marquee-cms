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
        if (Schema::hasTable('booking_menu_items') && ! Schema::hasColumn('booking_menu_items', 'host_deduction_type')) {
            Schema::table('booking_menu_items', function (Blueprint $table) {
                $table->string('host_deduction_type', 20)->default('flat')->after('managed_by_host'); // flat | per_plate
                $table->decimal('host_deduction_value', 12, 2)->default(0.00)->after('host_deduction_type');
            });
        }

        if (Schema::hasTable('bookings') && ! Schema::hasColumn('bookings', 'host_deduction_amount')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->decimal('host_deduction_amount', 12, 2)->default(0.00)->after('extra_charges');
            });
        }

        if (Schema::hasTable('booking_final_bills') && ! Schema::hasColumn('booking_final_bills', 'host_deduction_amount')) {
            Schema::table('booking_final_bills', function (Blueprint $table) {
                $table->decimal('host_deduction_amount', 12, 2)->default(0.00)->after('vendor_charges');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('booking_menu_items') && Schema::hasColumn('booking_menu_items', 'host_deduction_type')) {
            Schema::table('booking_menu_items', function (Blueprint $table) {
                $table->dropColumn(['host_deduction_type', 'host_deduction_value']);
            });
        }

        if (Schema::hasTable('bookings') && Schema::hasColumn('bookings', 'host_deduction_amount')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->dropColumn('host_deduction_amount');
            });
        }

        if (Schema::hasTable('booking_final_bills') && Schema::hasColumn('booking_final_bills', 'host_deduction_amount')) {
            Schema::table('booking_final_bills', function (Blueprint $table) {
                $table->dropColumn('host_deduction_amount');
            });
        }
    }
};
