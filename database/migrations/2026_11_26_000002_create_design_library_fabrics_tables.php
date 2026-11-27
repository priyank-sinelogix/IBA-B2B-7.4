<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDesignLibraryFabricsTables extends Migration
{
    public function up()
    {
        Schema::create('design_fabrics', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100)->unique();
            $table->string('name');
            $table->foreignId('category_id')->nullable()->constrained('design_categories')->nullOnDelete();
            $table->string('composition')->nullable();
            $table->unsignedSmallInteger('gsm')->nullable();
            $table->string('width', 50)->nullable();
            $table->string('stretch', 20)->nullable();
            $table->string('garment_categories', 500)->nullable();
            $table->enum('availability', ['in_stock', 'limited', 'made_to_order', 'out_of_stock'])->default('in_stock');
            $table->string('moq', 100)->nullable();
            $table->text('description')->nullable();
            $table->string('thumb_path')->nullable();
            $table->string('image_path')->nullable();
            $table->enum('visibility', ['public', 'restricted', 'exclusive'])->default('public');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('gsm');
            $table->index('availability');
            $table->index(['is_active', 'visibility']);
        });

        Schema::create('design_fabric_colours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('design_fabric_id')->constrained('design_fabrics')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('hex', 7)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
        });

        Schema::create('design_fabric_company', function (Blueprint $table) {
            $table->foreignId('design_fabric_id')->constrained('design_fabrics')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->primary(['design_fabric_id', 'company_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('design_fabric_company');
        Schema::dropIfExists('design_fabric_colours');
        Schema::dropIfExists('design_fabrics');
    }
}
