<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->text('description')->nullable();
            $table->foreignId('category_id')
                ->nullable()
                ->constrained('categories')
                ->nullOnDelete();
            $table->foreignId('parent_task_id')
                ->nullable()
                ->constrained('tasks')
                ->cascadeOnDelete();
            $table->timestamp('start_at')->nullable();
            $table->unsignedInteger('estimated_minutes')->nullable();
            $table->unsignedInteger('actual_minutes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_pinned')->default(false);
            $table->softDeletes();
            $table->index(['user_id', 'category_id', 'status']);
            $table->index(['user_id', 'parent_task_id', 'sort_order']);
            $table->index(['user_id', 'deleted_at', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'category_id', 'status']);
            $table->dropIndex(['user_id', 'parent_task_id', 'sort_order']);
            $table->dropIndex(['user_id', 'deleted_at', 'due_at']);
            $table->dropConstrainedForeignId('category_id');
            $table->dropConstrainedForeignId('parent_task_id');
            $table->dropColumn([
                'description',
                'start_at',
                'estimated_minutes',
                'actual_minutes',
                'sort_order',
                'is_pinned',
                'deleted_at',
            ]);
        });
    }
};
