<?php

// filePath: bootstrap/providers.php

use App\Providers\ApplicationServiceProvider;
use App\Providers\BootstrapEnvironmentServiceProvider;
use App\Providers\FcmServiceProvider;
use App\Providers\ScrambleServiceProvider;

return [
    BootstrapEnvironmentServiceProvider::class,
    ApplicationServiceProvider::class,
    ScrambleServiceProvider::class,
    FcmServiceProvider::class,
];
