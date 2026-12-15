<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A second counter per document type for local-first companies.
 *
 * Until now a company had one allocator sequence per document type (the
 * default one). A local-first company may number some documents in a
 * separate series - Bitcoin invoices - which needs its own gapless counter.
 * Such a sequence is addressed by the id of the series in the client's
 * local database; the default sequence keeps a null reference.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_document_sequences', function (Blueprint $table) {
            $table->string('client_series_ref', 64)->nullable()->after('is_default');
            // What the client series is for ("bitcoin"). The server reads it
            // to refuse an e-faktura send of a document numbered in it.
            $table->string('client_series_purpose', 32)->nullable()->after('client_series_ref');
            // One sequence per client series. Null references (default and
            // legacy sequences) are distinct in a unique index and unaffected.
            $table->unique(
                ['company_id', 'document_type', 'client_series_ref'],
                'company_document_sequences_client_ref_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('company_document_sequences', function (Blueprint $table) {
            $table->dropUnique('company_document_sequences_client_ref_unique');
            $table->dropColumn(['client_series_ref', 'client_series_purpose']);
        });
    }
};
