<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE branding_assets MODIFY status ENUM('pending', 'approved', 'revision_requested', 'pending_customer_approval', 'replied') NOT NULL DEFAULT 'pending'");
    }

    public function down(): void
    {
        DB::statement("UPDATE branding_assets SET status = 'pending_customer_approval' WHERE status = 'replied'");
        DB::statement("ALTER TABLE branding_assets MODIFY status ENUM('pending', 'approved', 'revision_requested', 'pending_customer_approval') NOT NULL DEFAULT 'pending'");
    }
};
