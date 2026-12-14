<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memories', function (Blueprint $table): void {
            $table->id();
            $table->uuid()->unique();
            $table->uuid('client_uuid');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->string('memory_type', 20)->default('text');
            $table->timestamp('memory_date')->nullable();
            $table->boolean('is_favorite')->default(false);
            $table->boolean('is_archived')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['user_id', 'client_uuid']);
            $table->index(['user_id', 'memory_date']);
            $table->index(['user_id', 'is_archived', 'is_favorite']);
            $table->index(['user_id', 'deleted_at', 'updated_at']);
        });

        Schema::table('wallets', function (Blueprint $table): void {
            $table->uuid('client_uuid')->nullable()->after('uuid');
            $table->softDeletes();
            $table->unique(['user_id', 'client_uuid']);
        });

        Schema::table('transactions', function (Blueprint $table): void {
            $table->uuid('client_uuid')->nullable()->after('uuid');
            $table->foreignId('category_id')->nullable()->after('wallet_id')
                ->constrained('categories')->nullOnDelete();
            $table->softDeletes();
            $table->unique(['user_id', 'client_uuid']);
            $table->index(['user_id', 'type', 'occurred_at', 'deleted_at']);
        });

        Schema::create('memory_attachments', function (Blueprint $table): void {
            $table->id();
            $table->uuid()->unique();
            $table->uuid('client_uuid');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('memory_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('attachment_type', 20);
            $table->string('original_name', 255);
            $table->string('storage_path', 500);
            $table->string('mime_type', 150);
            $table->unsignedBigInteger('file_size');
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->char('checksum', 64);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['user_id', 'client_uuid']);
            $table->index(['user_id', 'memory_id', 'deleted_at']);
            $table->index(['user_id', 'transaction_id', 'deleted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memory_attachments');

        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'type', 'occurred_at', 'deleted_at']);
            $table->dropUnique(['user_id', 'client_uuid']);
            $table->dropConstrainedForeignId('category_id');
            $table->dropColumn(['client_uuid', 'deleted_at']);
        });

        Schema::table('wallets', function (Blueprint $table): void {
            $table->dropUnique(['user_id', 'client_uuid']);
            $table->dropColumn(['client_uuid', 'deleted_at']);
        });

        Schema::dropIfExists('memories');
    }
};
