<?php

declare(strict_types=1);

// Standalone tests of the WordPress-free classes.
// Run: php tests/run-tests.php   or without native PHP: node tests/php-wasm/run.mjs tests/run-tests.php

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/unit-tests.php';

require __DIR__ . '/offline-tests.php';

require __DIR__ . '/resource-packages-tests.php';

exit(TestRun::finish());
