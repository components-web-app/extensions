<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

date_default_timezone_set('UTC');

$loader = require __DIR__ . '/../../../vendor/autoload.php';
require __DIR__ . '/AppKernel.php';

const INSTALL_ENTITY_DIR = __DIR__ . '/../../../../install/api/src/Entity';
if (is_dir(INSTALL_ENTITY_DIR)) {
    $loader->addPsr4('App\\Entity\\', INSTALL_ENTITY_DIR);
}

return $loader;
