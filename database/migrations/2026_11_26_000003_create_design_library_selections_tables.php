<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDesignLibrarySelectionsTables extends Migration
{
    public function up()
    {
        // What a customer sent to the IBA team from "My Selections".
        Schema::create('design_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 20)->nullable()->unique();
            $table->text('message')->nullable();
            $table->enum('status', ['submitted', 'in_review', 'sampling_requested', 'closed'])->default('submitted');
            $table->text('admin_notes')->nullable();
            // Set when the customer carried the selection forward into a Sample Request.
            $table->foreignId('sample_request_id')->nullable()->constrained('sample_requests')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index('status');
        });

        // A customer's shortlist. design_submission_id NULL = still a draft in
        // "My Selections"; once submitted the rows are attached to the submission
        // and keep a code/name snapshot so they survive later edits or deletes.
        Schema::create('design_selections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('item_type', ['print', 'fabric']);
            $table->unsignedBigInteger('item_id');
            $table->foreignId('fabric_colour_id')->nullable()->constrained('design_fabric_colours')->nullOnDelete();
            $table->string('item_code', 100)->nullable();
            $table->string('item_name')->nullable();
            $table->string('colour_name', 100)->nullable();
            $table->foreignId('design_submission_id')->nullable()->constrained('design_submissions')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'design_submission_id']);
            $table->index(['item_type', 'item_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('design_selections');
        Schema::dropIfExists('design_submissions');
    }
}
