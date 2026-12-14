<?php

namespace App\Providers;

use App\Models\Event;
use App\Models\FinanceTransaction;
use App\Models\Memory;
use App\Models\Task;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::morphMap([
            'task' => Task::class,
            'event' => Event::class,
            'memory' => Memory::class,
            'transaction' => FinanceTransaction::class,
        ], merge: true);
    }
}
