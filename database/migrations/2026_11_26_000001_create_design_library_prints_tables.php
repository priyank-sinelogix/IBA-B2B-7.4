<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDesignLibraryPrintsTables extends Migration
{
    public function up()
    {
        // Shared by both libraries: "type" says whether it groups prints (floral, paisley...)
        // or fabrics (cotton, rayon & viscose...).
        Schema::create('design_categories', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['print', 'fabric']);
            $table->string('name', 100);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['type', 'name']);
        });

        Schema::create('design_prints', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100)->unique();
            $table->string('name')->nullable();
            $table->foreignId('category_id')->nullable()->constrained('design_categories')->nullOnDelete();
            $table->string('colour_family', 30)->nullable();
            $table->enum('print_scale', ['small', 'medium', 'large'])->nullable();
            $table->string('tags', 500)->nullable();
            // Only the lightweight WebP variants live on the public disk. The
            // original high-resolution artwork is on the private disk and is
            // never reachable by customers.
            $table->string('thumb_path')->nullable();
            $table->string('preview_path')->nullable();
            $table->string('original_path')->nullable();
            $table->enum('visibility', ['public', 'restricted', 'exclusive'])->default('public');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('colour_family');
            $table->index('print_scale');
            $table->index(['is_active', 'visibility']);
        });

        Schema::create('design_print_company', function (Blueprint $table) {
            $table->foreignId('design_print_id')->constrained('design_prints')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->primary(['design_print_id', 'company_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('design_print_company');
        Schema::dropIfExists('design_prints');
        Schema::dropIfExists('design_categories');
    }
}
