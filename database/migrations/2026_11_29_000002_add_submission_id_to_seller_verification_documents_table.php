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
        Schema::table('seller_verification_documents', function (Blueprint $table): void {
            $table->foreignId('seller_verification_submission_id')
                ->nullable()
                ->after('seller_verification_id')
                ->constrained('seller_verification_submissions')
                ->nullOnDelete();

            $table->index(['seller_verification_submission_id'], 'seller_verification_documents_submission_id_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('seller_verification_documents', function (Blueprint $table): void {
            $table->dropForeign(['seller_verification_submission_id']);
            $table->dropIndex('seller_verification_documents_submission_id_index');
            $table->dropColumn('seller_verification_submission_id');
        });
    }
};
