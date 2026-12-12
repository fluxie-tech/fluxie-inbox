<?php

use App\Providers\AppServiceProvider;
use App\Providers\DevCommandsServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    DevCommandsServiceProvider::class,
    FortifyServiceProvider::class,
];
