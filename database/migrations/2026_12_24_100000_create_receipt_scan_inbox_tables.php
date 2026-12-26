<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Receipts scanned by a phone on their way to the computer (docs/BUSINESS_EXPENSES.md, "Scanning by phone").
 * A link lets a phone without an account add items; an item is ciphertext that only the user's browser opens.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_scan_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
        Schema::create('receipt_scan_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_id');
            $table->longText('sealed');
            $table->unsignedInteger('size');
            $table->timestamp('created_at')->index();
            $table->unique(['user_id', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_scan_items');
        Schema::dropIfExists('receipt_scan_links');
    }
};
