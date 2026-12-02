<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateShippingRatesTables extends Migration
{
    public function up()
    {
        // Master lists. Both are fully admin-managed: nothing about countries or
        // services is hard-coded, so a new carrier is just a new row.
        Schema::create('shipping_countries', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shipping_services', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();          // shown exactly as typed ("DHL-ECOMM", "FPO (1)" ...)
            $table->boolean('is_ddp')->default(false);       // true = duties & taxes included in the rate
            $table->string('description', 255)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // One row per saved copy of the whole chart. Customers always see the
        // newest published version whose effective date has arrived; older ones
        // are kept as history. At most one draft exists at a time.
        Schema::create('shipping_rate_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('version_no')->unique();
            $table->enum('status', ['draft', 'published'])->default('draft');
            $table->date('effective_date')->nullable();
            $table->string('notes', 255)->nullable();
            $table->string('source_file')->nullable();
            $table->longText('import_report')->nullable();    // JSON: what the last upload did
            $table->string('pdf_path')->nullable();
            $table->timestamp('pdf_generated_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'effective_date']);
        });

        // The rates themselves: version x country x service x weight slab -> price (USD).
        // A weight slab is the upper limit in grams (e.g. 1050 = "over 1,000 g up to 1,050 g").
        Schema::create('shipping_rates', function (Blueprint $table) {
            $table->foreignId('version_id')->constrained('shipping_rate_versions')->cascadeOnDelete();
            $table->foreignId('country_id')->constrained('shipping_countries');
            $table->foreignId('service_id')->constrained('shipping_services');
            $table->unsignedInteger('weight_g');
            $table->decimal('price', 10, 2);

            $table->primary(['version_id', 'country_id', 'service_id', 'weight_g']);
            $table->index(['version_id', 'service_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('shipping_rates');
        Schema::dropIfExists('shipping_rate_versions');
        Schema::dropIfExists('shipping_services');
        Schema::dropIfExists('shipping_countries');
    }
}
