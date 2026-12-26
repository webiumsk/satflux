<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The link that admitted a receipt decides which company it belongs to. No foreign key: receipts outlive their link. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receipt_scan_items', function (Blueprint $table): void {
            $table->uuid('link_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('receipt_scan_items', function (Blueprint $table): void {
            $table->dropColumn('link_id');
        });
    }
};
