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
        Schema::create('seller_verification_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('seller_verification_id')->constrained('seller_verifications')->cascadeOnDelete();
            $table->string('document_type', 40);
            $table->string('private_path');
            $table->string('original_name');
            $table->timestamps();

            $table->index(['seller_verification_id']);
            $table->index(['document_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('seller_verification_documents');
    }
};
