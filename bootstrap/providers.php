<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Tenancy\TenancyServiceProvider;

return [
    AppServiceProvider::class,
    TenancyServiceProvider::class,
];
