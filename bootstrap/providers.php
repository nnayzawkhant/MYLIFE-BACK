<?php

use App\Providers\AppServiceProvider;
use App\Providers\AuthRepositoryServiceProvider;
use App\Providers\DashboardRepositoryServiceProvider;
use App\Providers\ProfileRepositoryServiceProvider;

return [
    AppServiceProvider::class,
    AuthRepositoryServiceProvider::class,
    DashboardRepositoryServiceProvider::class,
    ProfileRepositoryServiceProvider::class,
];
