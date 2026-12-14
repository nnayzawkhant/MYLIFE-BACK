<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->text('description')->nullable();
            $table->boolean('is_all_day')->default(false);
            $table->string('timezone', 64)->nullable();
            $table->foreignId('category_id')
                ->nullable()
                ->constrained('categories')
                ->nullOnDelete();
            $table->json('recurrence_rule')->nullable();
            $table->timestamp('recurrence_end_at')->nullable();
            $table->char('color', 7)->nullable();
            $table->string('status', 20)->default('scheduled');
            $table->softDeletes();
            $table->index(['user_id', 'status', 'starts_at', 'ends_at']);
            $table->index(['user_id', 'category_id', 'starts_at']);
            $table->index(['user_id', 'recurrence_end_at']);
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'status', 'starts_at', 'ends_at']);
            $table->dropIndex(['user_id', 'category_id', 'starts_at']);
            $table->dropIndex(['user_id', 'recurrence_end_at']);
            $table->dropConstrainedForeignId('category_id');
            $table->dropColumn([
                'description',
                'is_all_day',
                'timezone',
                'recurrence_rule',
                'recurrence_end_at',
                'color',
                'status',
                'deleted_at',
            ]);
        });
    }
};
