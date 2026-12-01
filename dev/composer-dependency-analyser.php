<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

return (new Configuration())
    // The bridge is shipped in src/, while Class Discovery remains an opt-in
    // require-dev + suggest dependency for consumers that select this loader.
    ->ignoreErrorsOnPackage(
        'romanfedorskij/class-discovery',
        [ErrorType::DEV_DEPENDENCY_IN_PROD],
    );
