<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Configuración de Pest
|--------------------------------------------------------------------------
|
| Todas las suites usan el TestCase base del proyecto. Los helpers compartidos
| (fixtures de Git, dobles en memoria, validador de Mermaid) viven en
| tests/Support y se cargan por autoload PSR-4 bajo el namespace Tests\.
|
*/

pest()->extend(Tests\TestCase::class)->in('Unit', 'Integration', 'Architecture', 'Feature');
